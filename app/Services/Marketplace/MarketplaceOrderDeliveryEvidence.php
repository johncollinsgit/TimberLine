<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class MarketplaceOrderDeliveryEvidence
{
    public const ARGUMENT = 'marketplace_order_delivery';

    public const EVENT = 'mm_order_delivery_event';

    public const SUPPRESSION = 'mm_order_email_suppression';

    private const RANK = ['processed' => 0, 'deferred' => 1, 'delivered' => 2, 'bounce' => 3, 'dropped' => 3, 'spamreport' => 4];

    public function attempt(Operation $row): array
    {
        $token = (string) Str::uuid();
        $mailer = (array) config('mail.mailers.'.$row->payload['mailer'], []);
        $host = filled($mailer['url'] ?? null) ? parse_url($mailer['url'], PHP_URL_HOST) : ($mailer['host'] ?? '');

        return ['token' => $token, 'reference' => Crypt::encryptString($row->id.':'.$token),
            'started_at' => now()->timestamp,
            'provider' => ($mailer['transport'] ?? null) === 'smtp' && strtolower((string) $host) === 'smtp.sendgrid.net' ? 'sendgrid' : null];
    }

    /** Called only by the authenticated SendGrid event receiver. */
    public function receive(array $event): void
    {
        $kind = $event['event'] ?? null;
        $reference = $event[self::ARGUMENT] ?? null;
        $email = $event['email'] ?? null;
        $at = $event['timestamp'] ?? null;
        $id = $event['sg_event_id'] ?? null;
        if ((! app()->environment('production') && ! config('marketing.messaging.responses.verify_sendgrid_event_signature'))
            || ! filled(config('marketing.messaging.responses.sendgrid_event_public_key'))
            || ($event['provider'] ?? null) !== 'sendgrid' || ! is_string($kind) || ! isset(self::RANK[$kind])
            || ! is_string($reference) || strlen($reference) > 512
            || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || (! is_int($at) && (! is_string($at) || ! ctype_digit($at) || strlen($at) > 10))
            || (int) $at < 1 || (int) $at > now()->timestamp + 300
            || ! is_string($id) || $id === '' || strlen($id) > 512) {
            return;
        }
        try {
            $locator = Crypt::decryptString($reference);
        } catch (DecryptException) {
            return;
        }
        if (! preg_match('/^([1-9][0-9]{0,17}):([a-f0-9-]{36})$/D', $locator, $parts)) {
            return;
        }
        DB::transaction(function () use ($parts, $kind, $email, $at, $id, $event): void {
            $row = Operation::lockForUpdate()->find((int) $parts[1]);
            if (! $row || $row->kind !== OrderUpdateEmails::KIND
                || ! in_array($row->status, ['sending', 'sent', 'unknown', 'suppressed'], true)) {
                return;
            }
            $p = $row->payload;
            $r = $row->result ?? [];
            $attempt = $r['attempt'] ?? [];
            $store = Store::find($p['store']);
            $order = Order::with('checkout')->find($row->subject_id);
            $smtpId = $event['smtp-id'] ?? null;
            if (($attempt['provider'] ?? null) !== 'sendgrid' || ($attempt['token'] ?? null) !== $parts[2]
                || (int) $at < ($attempt['started_at'] ?? PHP_INT_MAX)
                || strcasecmp($p['to'], $email) !== 0
                || ($smtpId !== null && (! is_string($smtpId) || trim($smtpId, '<>') !== $row->uuid.'@'.$p['host']))
                || ! $store || (int) $store->tenant_id !== $p['tenant'] || ! $order || $order->test_mode
                || (int) $order->id !== $p['order'] || ! OrderEmailPayment::matches($order, $store, $p['kind'], $p['payment_provider'] ?? 'stripe')
                || (int) data_get($order->checkout?->snapshot, 'merchant.store_id') !== $p['store']
                || (int) data_get($order->checkout?->snapshot, 'merchant.tenant_id') !== $p['tenant']
                || data_get($order->checkout?->snapshot, 'merchant.livemode') !== true) {
                return;
            }
            $facts = ['delivery' => $row->uuid, 'kind' => $kind, 'at' => (int) $at,
                'tenant' => $p['tenant'], 'store' => $p['store']];
            $receipt = Operation::firstOrCreate(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL,
                'mm-order-mail-event:'.$row->uuid.':'.$id)->toString()],
                ['kind' => self::EVENT, 'subject_id' => $row->id, 'status' => $kind, 'payload' => $facts]);
            if (! $receipt->wasRecentlyCreated) {
                if ($receipt->kind !== self::EVENT || $receipt->payload !== $facts) {
                    $row->update(['status' => 'held', 'result' => [...$r, 'reason' => 'conflicting_delivery_event']]);
                }

                return;
            }
            $previous = $r['delivery'] ?? [];
            if ([self::RANK[$kind], (int) $at] <= [self::RANK[$previous['kind'] ?? ''] ?? -1, $previous['at'] ?? 0]) {
                return;
            }
            $delivery = ['kind' => $kind, 'at' => (int) $at, 'event_id' => $id];
            if (self::RANK[$kind] >= 3) {
                $this->suppress($p, $kind, $row->uuid, (int) $at);
            }
            $row->update(['status' => self::RANK[$kind] >= 3 ? 'suppressed' : 'sent',
                'result' => [...$r, 'delivery' => $delivery]]);
        }, 3);
    }

    public function suppressed(array $payload): bool
    {
        $row = Operation::where('uuid', $this->suppressionKey($payload))->where('kind', self::SUPPRESSION)->where('status', 'active')->first();

        return $row && $row->payload['tenant'] === $payload['tenant'] && $row->payload['store'] === $payload['store']
            && strcasecmp($row->payload['to'], $payload['to']) === 0;
    }

    private function suppress(array $payload, string $kind, string $delivery, int $at): void
    {
        Operation::firstOrCreate(['uuid' => $this->suppressionKey($payload)], ['kind' => self::SUPPRESSION,
            'subject_id' => $payload['store'], 'status' => 'active',
            'payload' => ['store' => $payload['store'], 'tenant' => $payload['tenant'], 'to' => $payload['to'],
                'kind' => $kind, 'delivery' => $delivery, 'at' => $at]]);
    }

    private function suppressionKey(array $payload): string
    {
        $hash = hash_hmac('sha256', strtolower($payload['to']), (string) config('app.key'));

        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-order-mail-suppression:'.$payload['store'].':'.$payload['tenant'].':'.$hash)->toString();
    }
}
