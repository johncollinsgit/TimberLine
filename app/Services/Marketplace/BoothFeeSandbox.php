<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Services\Pos\PosStore;
use App\Services\Pos\SquareClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opt-in rehearsal for fictional reservations. No live mode or caller-supplied payment source.
 * The organizer receives the booth principal. Application fees and cap refunds stay separate.
 */
final class BoothFeeSandbox
{
    public function __construct(private BoothInvoices $invoices, private SquareClient $square) {}

    public static function enabled(): bool
    {
        return config('marketplace.enabled') && config('marketplace.booth_sandbox_fees')
            && config('pos_live.enabled') && config('pos_live.square_environment') === 'sandbox'
            && ! config('enterprise.runtime') && app()->environment(['local', 'testing']);
    }

    private function connection(int $marketId, array $binding): object
    {
        abort_unless(self::enabled() && filled(config('pos_live.square_application_id'))
            && $this->invoices->authorizedBinding($marketId, $binding)
            && $binding['runtime'] === app(PosStore::class)->runtime(), 403);
        $connection = $this->square->connection($binding['tenant_id'], $binding['connection_id']);
        abort_unless($connection->environment === 'sandbox' && $connection->active && $connection->verified_at
            && $connection->merchant_id === $binding['merchant'] && $connection->provider_location_id === $binding['location'], 409);
        $this->square->verify($connection, false);
        $token = $this->square->post($connection, '/oauth2/token/status', []);
        abort_unless(($token['merchant_id'] ?? null) === $connection->merchant_id
            && ($token['client_id'] ?? null) === config('pos_live.square_application_id')
            && ! array_diff(['PAYMENTS_READ', 'PAYMENTS_WRITE', 'PAYMENTS_WRITE_ADDITIONAL_RECIPIENTS'], $token['scopes'] ?? []),
            409, 'Reconnect the sandbox merchant with application fee permissions.');

        return $connection;
    }

    private static function money(int $cents): array
    {
        return ['amount' => $cents, 'currency' => 'USD'];
    }

    private static function matches(array $record, string $key, int $cents): bool
    {
        return ($record[$key]['amount'] ?? null) === $cents && ($record[$key]['currency'] ?? null) === 'USD';
    }

    /** GET only reads the reservation and the previously verified organizer binding. */
    private function terms(VendorAccount $vendor, ?Identity $identity, ?string $key): ?array
    {
        if (! self::enabled() || ! filled(config('pos_live.square_application_id')) || ! $vendor->accepted_at || $vendor->needsBoothAgreement()
            || $vendor->hold_until?->isPast() || $vendor->paid_cents || $vendor->fee_cents <= 0) {
            return null;
        }
        app(VendorDesk::class)->authorizeVendor($vendor, $identity, $key);
        $market = $vendor->market;
        $binding = $this->invoices->binding($market->id)?->payload;
        $plan = Operation::where(['kind' => 'event_pilot', 'subject_id' => $market->id, 'status' => 'enrolled'])->first();
        $terms = $plan?->payload;
        if (! $binding || ($terms['terms'] ?? null) !== 'pilot-2' || $terms['identity_id'] !== $binding['identity_id']
            || ($terms['key'] !== 'workspace-'.$binding['tenant_id'] && $terms['key'] !== 'organizer-'.$binding['identity_id'])
            || ! $this->invoices->authorizedBinding($market->id, $binding)
            || ($vendor->details['event'] ?? null) !== app(MarketApplications::class)->eventVersion($market)
            || BoothInvoice::where('open_vendor', $vendor->id)->exists()) {
            return null;
        }
        $parts = BoothFees::charge($terms, $vendor->fee_cents, true);
        $total = $vendor->fee_cents + $parts['vendor'];
        $fee = array_sum($parts);
        if ($fee <= 0 || $fee * 10 > $total * 9) {
            return null;
        }

        return ['market' => $market->id, 'account' => $vendor->id, 'revision' => $vendor->revision,
            'plan' => $plan->id, 'version' => $terms['version'], 'payer' => $terms['payer'], 'cap' => $terms['cap'],
            'binding' => $binding, 'app_id' => config('pos_live.square_application_id'), 'event' => $vendor->details['event'],
            'maker_id' => $vendor->maker_id, 'vendor_identity_id' => $vendor->maker_id ? $identity->id : null,
            'booth' => $vendor->fee_cents, 'total' => $total, 'fee' => $fee, 'currency' => 'USD'] + $parts;
    }

    private static function signature(array $terms): string
    {
        return hash_hmac('sha256', json_encode($terms, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    public function offer(VendorAccount $vendor, ?Identity $identity, ?string $key): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        $prior = Operation::where(['kind' => 'booth_sandbox_payment', 'subject_id' => $vendor->id])->first();
        if ($prior?->status === 'paid') {
            app(VendorDesk::class)->authorizeVendor($vendor, $identity, $key);
            $paid = $prior->payload;
            if ($paid['market'] !== $vendor->market_id || ($paid['maker_id'] ?? null) !== $vendor->maker_id
                || ! isset($paid['consent_signature']) || $vendor->paid_cents !== $paid['booth']) {
                return null;
            }

            return ['paid' => true, 'total' => $paid['total'], 'fee' => $paid['vendor'],
                'location' => substr($paid['binding']['location'], -4), 'receipt' => $prior->uuid];
        }
        $terms = $this->terms($vendor, $identity, $key);
        if (! $terms) {
            return null;
        }

        return ['paid' => false, 'retry' => (bool) $prior, 'fee' => $terms['vendor'], 'total' => $terms['total'], 'cap' => $terms['cap'],
            'location' => substr($terms['binding']['location'], -4), 'signature' => self::signature($terms)];
    }

    /** A known provider ID is polled, never submitted again. Lost responses retain the same key. */
    private function verifiedResource(Operation $intent, object $connection, string $type, array $request): array
    {
        $path = '/v2/'.$type.'s';
        $id = $intent->result['provider_id'] ?? null;
        if (! $id) {
            $response = $this->square->post($connection, $path, ['idempotency_key' => $intent->uuid] + $request);
            $id = $response[$type]['id'] ?? null;
            abort_unless(is_string($id) && filled($id), 409);
            DB::transaction(function () use ($intent, $id) {
                $row = Operation::lockForUpdate()->findOrFail($intent->id);
                abort_unless(($row->result['provider_id'] ?? $id) === $id, 409);
                if (! isset($row->result['provider_id'])) {
                    $row->update(['result' => ['provider_id' => $id] + ($row->result ?? [])]);
                }
            });
        }
        $record = $this->square->get($connection, $path.'/'.rawurlencode($id))[$type] ?? [];
        abort_unless(($record['id'] ?? null) === $id && ($record['status'] ?? null) === 'COMPLETED'
            && ($record['location_id'] ?? null) === $connection->provider_location_id, 409, 'Check the original sandbox transaction.');

        return $record;
    }

    private function verifyPayment(array $record, Operation $intent): void
    {
        $data = $intent->payload;
        abort_unless(($record['reference_id'] ?? null) === $intent->uuid
            && ($record['location_id'] ?? null) === $data['binding']['location'] && ($record['status'] ?? null) === 'COMPLETED'
            && ($record['application_details']['application_id'] ?? null) === $data['app_id']
            && ($record['source_type'] ?? null) === 'CARD'
            && self::matches($record, 'amount_money', $data['total']) && self::matches($record, 'total_money', $data['total'])
            && self::matches($record, 'app_fee_money', $data['fee']) && ! ($record['refunded_money']['amount'] ?? 0),
            409, 'The test payment needs review.');
    }

    public function pay(VendorAccount $account, ?Identity $identity, ?string $key, int $revision, string $signature): void
    {
        abort_unless(self::enabled(), 403);
        $marketId = $account->market_id;
        $vendorId = $account->id;
        $offer = $this->terms($account, $identity, $key);
        abort_unless($offer && $account->revision === $revision && hash_equals(self::signature($offer), $signature),
            409, 'The booth offer changed. Review the total again.');
        // Recheck merchant, location and app permissions before reserving the booth for payment.
        $connection = $this->connection($marketId, $offer['binding']);
        $intent = DB::transaction(function () use ($marketId, $identity, $vendorId, $key, $offer, $signature) {
            $market = Market::lockForUpdate()->findOrFail($marketId);
            $vendor = VendorAccount::where('market_id', $marketId)->lockForUpdate()->findOrFail($vendorId);
            $vendor->setRelation('market', $market);
            abort_unless($this->terms($vendor, $identity, $key) === $offer, 409, 'Review the current offer before paying.');
            $previous = Operation::where(['kind' => 'booth_sandbox_payment', 'subject_id' => $vendorId])->lockForUpdate()->first();
            if ($previous) {
                abort_unless(in_array($previous->status, ['pending', 'review'], true)
                    && (isset($previous->result['provider_id']) || $previous->created_at->gt(now()->subHour()))
                    && ($previous->payload['consent_signature'] ?? null) === $signature, 409, 'Check the original sandbox payment.');

                return $previous;
            }
            $this->invoices->assertChangeAllowed($vendor);
            $row = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_sandbox_payment', 'subject_id' => $vendorId,
                'status' => 'pending', 'payload' => ['consent_signature' => $signature, 'consented_at' => now()->toISOString()] + $offer]);
            Audit::create(['identity_id' => $offer['vendor_identity_id'], 'action' => 'market.booking_consent', 'subject_id' => $row->id,
                'details' => ['vendor_id' => $vendorId, 'total_cents' => $offer['total'], 'booking_cents' => $offer['vendor'], 'sandbox' => true]]);

            return $row;
        }, 3);

        $data = $intent->payload;
        try {
            $record = $this->verifiedResource($intent, $connection, 'payment', [
                'source_id' => 'cnon:card-nonce-ok', 'reference_id' => $intent->uuid,
                'amount_money' => self::money($data['total']), 'app_fee_money' => self::money($data['fee']),
                'location_id' => $data['binding']['location'], 'autocomplete' => true,
            ]);
            $this->verifyPayment($record, $intent);
            $id = $record['id'];
            DB::transaction(function () use ($intent, $marketId, $vendorId, $id, $data) {
                Market::lockForUpdate()->findOrFail($marketId);
                $vendor = VendorAccount::where('market_id', $marketId)->lockForUpdate()->findOrFail($vendorId);
                $locked = Operation::lockForUpdate()->findOrFail($intent->id);
                if ($locked->status === 'paid') {
                    return;
                }
                abort_unless($vendor->revision === $data['revision'] && $vendor->active() && $vendor->balanceCents() === $data['booth'], 409);
                app(VendorDesk::class)->recordSquarePayment($vendor, $intent->uuid, $data['booth']);
                $locked->update(['status' => 'paid', 'result' => ['provider_id' => $id, 'payment_id' => $id,
                    'app_fee_cents' => $data['fee'], 'organizer_before_processing_cents' => $data['total'] - $data['fee']]]);
            }, 3);
        } catch (\Throwable $e) {
            Operation::whereKey($intent->id)->where('status', 'pending')->update(['status' => 'review']);
            throw $e;
        }
    }

    /** Only verified sandbox app fees generate refund work. Ordinary Square invoices never do. */
    public static function queueCredits(Operation $closeout): void
    {
        if (! self::enabled()) {
            return;
        }
        $marketId = $closeout->subject_id;
        $rows = $closeout->result['rows'];
        $organizer = [];
        Operation::where(['kind' => 'booth_sandbox_organizer_credit', 'subject_id' => $marketId, 'status' => 'review'])
            ->update(['status' => 'superseded']);
        $credits = Operation::where(['kind' => 'booth_sandbox_credit', 'subject_id' => $marketId])->lockForUpdate()->get();
        $committed = $credits->whereIn('status', ['pending', 'review', 'refunded'])->keyBy(fn ($op) => $op->payload['payment']);
        foreach ($credits->where('status', 'queued') as $queued) {
            $queued->update(['status' => 'superseded']);
        }
        $payments = Operation::where(['kind' => 'booth_sandbox_payment', 'status' => 'paid'])
            ->whereIn('subject_id', array_keys($rows))->get();
        foreach ($payments as $payment) {
            $row = $rows[$payment->subject_id];
            $amount = $row['vendor_credit'];
            if ($payment->payload['market'] !== $marketId || ! isset($payment->payload['consent_signature'])
                || $payment->payload['plan'] !== $closeout->payload['plan_id'] || $row['vendor'] !== $payment->payload['vendor']
                || $row['organizer'] !== $payment->payload['organizer'] || $row['booth'] !== $payment->payload['booth']
                || $payment->result['app_fee_cents'] < $amount + $row['organizer_credit']) {
                continue;
            }
            // A card refund would send the organizer's money to the vendor. Keep those amounts separate.
            if ($row['organizer_credit']) {
                $organizer[$payment->id] = $row['organizer_credit'];
            }
            if (! $amount || isset($committed[$payment->id])) {
                continue;
            }
            Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_sandbox_credit', 'subject_id' => $marketId,
                'status' => 'queued', 'payload' => ['payment' => $payment->id, 'closeout' => $closeout->id,
                    'vendor_id' => $payment->subject_id, 'cents' => $amount]]);
        }
        if ($organizer) {
            Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_sandbox_organizer_credit', 'subject_id' => $marketId,
                'status' => 'review', 'payload' => ['closeout' => $closeout->id, 'payments' => $organizer, 'cents' => array_sum($organizer)]]);
        }
    }

    public function refund(int $marketId, Identity $identity, int $creditId): void
    {
        abort_unless(self::enabled(), 403);
        [$credit, $payment] = DB::transaction(function () use ($marketId, $identity, $creditId) {
            $market = Market::lockForUpdate()->findOrFail($marketId);
            app(MarketApplications::class)->managed($marketId, $identity);
            abort_unless($market->ends_at->isPast() && $market->status === 'published', 409);
            $credit = Operation::where(['kind' => 'booth_sandbox_credit', 'subject_id' => $marketId])->lockForUpdate()->findOrFail($creditId);
            $details = $credit->payload;
            $payment = Operation::where(['kind' => 'booth_sandbox_payment', 'status' => 'paid', 'subject_id' => $details['vendor_id']])->findOrFail($details['payment']);
            abort_unless($payment->payload['binding']['identity_id'] === $identity->id && $payment->payload['market'] === $marketId, 403);
            $closeout = Operation::where(['kind' => 'booth_fee_closeout', 'subject_id' => $marketId, 'status' => 'estimated'])->findOrFail($details['closeout']);
            $plan = Operation::where(['kind' => 'event_pilot', 'subject_id' => $marketId, 'status' => 'enrolled'])->findOrFail($payment->payload['plan']);
            $current = BoothFees::estimate($plan->payload, BoothFees::paidBooths()->where('market_id', $marketId)->lockForUpdate()->get());
            abort_unless($closeout->result === $current && $details['cents'] > 0
                && ($current['rows'][$details['vendor_id']]['vendor_credit'] ?? null) === $details['cents']
                && ($credit->status === 'queued' || (in_array($credit->status, ['pending', 'review'], true) && (isset($credit->result['provider_id']) || $credit->updated_at->gt(now()->subHour())))), 409);
            $credit->update(['status' => 'pending']);

            return [$credit, $payment];
        }, 3);
        try {
            abort_unless(($payment->payload['app_id'] ?? null) === config('pos_live.square_application_id'), 409);
            $connection = $this->connection($marketId, $payment->payload['binding']);
            $amount = $credit->payload['cents'];
            if (! isset($credit->result['provider_id'])) {
                $original = $this->square->get($connection, '/v2/payments/'.rawurlencode($payment->result['payment_id']))['payment'] ?? [];
                abort_unless(($original['id'] ?? null) === $payment->result['payment_id'], 409);
                $this->verifyPayment($original, $payment);
            }
            $record = $this->verifiedResource($credit, $connection, 'refund', [
                'payment_id' => $payment->result['payment_id'],
                'amount_money' => self::money($amount), 'app_fee_money' => self::money($amount),
                'reason' => 'Sandbox event booking cap credit',
            ]);
            abort_unless(($record['payment_id'] ?? null) === $payment->result['payment_id']
                && self::matches($record, 'amount_money', $amount) && self::matches($record, 'app_fee_money', $amount), 409, 'Check the original test refund.');
            $credit->update(['status' => 'refunded', 'result' => ['provider_id' => $record['id'], 'refund_id' => $record['id'], 'cents' => $amount]]);
        } catch (\Throwable $e) {
            Operation::whereKey($credit->id)->where('status', 'pending')->update(['status' => 'review']);
            throw $e;
        }
    }
}
