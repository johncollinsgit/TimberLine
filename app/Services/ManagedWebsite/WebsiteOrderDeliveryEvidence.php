<?php

namespace App\Services\ManagedWebsite;

use App\Models\WebsiteOrderNotification;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class WebsiteOrderDeliveryEvidence
{
    public const ARGUMENT = 'everbranch_order_attempt';

    private const STATES = ['delivered' => 1, 'dropped' => 2, 'bounce' => 3];

    /** Save the attempt before handing the message to SMTP. */
    public function snapshotForAttempt(WebsiteOrderNotification $row, string $token): ?array
    {
        $snapshot = $row->snapshot;
        $mailer = config('mail.mailers.'.$snapshot['mailer'], []);
        $host = filled($mailer['url'] ?? null)
            ? parse_url($mailer['url'], PHP_URL_HOST)
            : ($mailer['host'] ?? '');
        if ($this->enabled($row->tenant_id) && ($mailer['transport'] ?? null) === 'smtp'
            && strtolower((string) $host) === 'smtp.sendgrid.net'
            && filled(config('marketing.messaging.responses.sendgrid_event_public_key'))) {
            return Arr::except($snapshot, ['sendgrid_evidence', 'sendgrid_attempt', 'sendgrid_reviewed_retry']) + [
                'sendgrid_attempt' => ['token' => $token, 'started_at' => now()->timestamp],
            ];
        }

        return array_key_exists('sendgrid_attempt', $snapshot)
            ? Arr::except($snapshot, ['sendgrid_attempt', 'sendgrid_evidence', 'sendgrid_reviewed_retry']) : null;
    }

    public function argument(WebsiteOrderNotification $row): ?string
    {
        $token = data_get($row->snapshot, 'sendgrid_attempt.token');
        if (! is_string($token) || $token !== $row->lease_token || $row->status !== 'processing') {
            return null;
        }

        return Crypt::encryptString($row->id.':'.$token);
    }

    public function receive(array $event): void
    {
        $type = $event['event'] ?? '';
        $reference = $event[self::ARGUMENT] ?? null;
        $recipient = $event['email'] ?? null;
        $time = $event['timestamp'] ?? null;
        if (! is_string($type) || ! isset(self::STATES[$type]) || ! is_string($reference) || strlen($reference) > 512
            || ! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || (! is_int($time) && (! is_string($time) || ! ctype_digit($time) || strlen($time) > 10))
            || (int) $time < 1 || (int) $time > now()->timestamp + 300) {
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

        DB::transaction(function () use ($parts, $type, $recipient, $time): void {
            $row = WebsiteOrderNotification::query()->lockForUpdate()->find((int) $parts[1]);
            if (! $row || ! $this->enabled($row->tenant_id)) {
                return;
            }
            $snapshot = $row->snapshot;
            $reviewedRetry = ($snapshot['sendgrid_reviewed_retry'] ?? false) === true
                && in_array($row->status, ['pending', 'queued', 'retry', 'blocked'], true);
            if (! in_array($row->status, ['processing', 'accepted', 'unknown'], true)
                && ! ($row->status === 'blocked' && $row->failure_code === 'operator_confirmed_not_accepted')
                && ! $reviewedRetry) {
                return;
            }
            if (! hash_equals((string) data_get($snapshot, 'sendgrid_attempt.token'), $parts[2])
                || strcasecmp($snapshot['recipient'], $recipient) !== 0
                || (int) $time < (int) data_get($snapshot, 'sendgrid_attempt.started_at')) {
                return;
            }
            $previous = $snapshot['sendgrid_evidence'] ?? [];
            $ordering = [(int) $time, self::STATES[$type]];
            if ($ordering <= [($previous['at'] ?? 0), (self::STATES[$previous['type'] ?? ''] ?? 0)]) {
                return;
            }

            // Keep only authenticated delivery evidence. Transport, queue
            // and retry state remain controlled by the outbox.
            $snapshot['sendgrid_evidence'] = ['type' => $type, 'at' => (int) $time];
            $row->update(['snapshot' => $snapshot]);
        }, 3);
    }

    private function enabled(int $tenantId): bool
    {
        return in_array($tenantId, (array) config('website_order_delivery.sendgrid_tenant_ids', []), true);
    }
}
