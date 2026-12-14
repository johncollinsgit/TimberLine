<?php

namespace App\Services\Marketplace;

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

    private function connection(int $marketId, Identity $identity, array $binding): object
    {
        abort_unless(self::enabled() && $binding['identity_id'] === $identity->id
            && $this->invoices->authorizedBinding($marketId, $binding)
            && $binding['runtime'] === app(PosStore::class)->runtime(), 403);
        $connection = $this->square->connection($binding['tenant_id'], $binding['connection_id']);
        abort_unless($connection->environment === 'sandbox' && $connection->active && $connection->verified_at
            && $connection->merchant_id === $binding['merchant'] && $connection->provider_location_id === $binding['location'], 409);
        $this->square->verify($connection, false);
        $token = $this->square->post($connection, '/oauth2/token/status', []);
        abort_unless(($token['merchant_id'] ?? null) === $connection->merchant_id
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

    public function pay(int $marketId, Identity $identity, int $vendorId, int $revision): void
    {
        abort_unless(self::enabled(), 403);
        $intent = DB::transaction(function () use ($marketId, $identity, $vendorId, $revision) {
            $market = app(MarketApplications::class)->managed($marketId, $identity, true);
            $vendor = VendorAccount::where('market_id', $marketId)->lockForUpdate()->findOrFail($vendorId);
            $binding = $this->invoices->binding($marketId)?->payload;
            abort_unless($binding && $binding['identity_id'] === $identity->id
                && $this->invoices->authorizedBinding($marketId, $binding), 403);
            $plan = Operation::where(['kind' => 'event_pilot', 'subject_id' => $marketId, 'status' => 'enrolled'])->firstOrFail();
            abort_unless($market->status === 'published' && ($plan->payload['terms'] ?? null) === 'pilot-2'
                && $plan->payload['identity_id'] === $identity->id && $vendor->revision === $revision
                && $vendor->active() && $vendor->accepted_at && ! $vendor->hold_until?->isPast()
                && ! $vendor->paid_cents && $vendor->fee_cents > 0
                && ($vendor->details['event'] ?? null) === app(MarketApplications::class)->eventVersion($market), 409);
            $parts = BoothFees::charge($plan->payload, $vendor->fee_cents, true);
            $total = $vendor->fee_cents + $parts['vendor'];
            $fee = array_sum($parts);
            abort_unless($fee > 0 && $fee * 10 <= $total * 9, 409);
            $payload = ['market' => $marketId, 'plan' => $plan->id, 'binding' => $binding, 'revision' => $revision,
                'booth' => $vendor->fee_cents, 'total' => $total, 'fee' => $fee] + $parts;
            $previous = Operation::where(['kind' => 'booth_sandbox_payment', 'subject_id' => $vendorId])->lockForUpdate()->first();
            if ($previous) {
                abort_unless(in_array($previous->status, ['pending', 'review'], true) && $previous->created_at->gt(now()->subHour())
                    && $previous->payload === $payload, 409, 'Check the original sandbox payment.');

                return $previous;
            }
            $this->invoices->assertChangeAllowed($vendor);

            return Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_sandbox_payment', 'subject_id' => $vendorId,
                'status' => 'pending', 'payload' => $payload]);
        }, 3);

        $data = $intent->payload;
        try {
            $connection = $this->connection($marketId, $identity, $data['binding']);
            $response = $this->square->post($connection, '/v2/payments', [
                'source_id' => 'cnon:card-nonce-ok', 'idempotency_key' => $intent->uuid, 'reference_id' => $intent->uuid,
                'amount_money' => self::money($data['total']), 'app_fee_money' => self::money($data['fee']),
                'location_id' => $data['binding']['location'], 'autocomplete' => true,
            ]);
            $id = $response['payment']['id'] ?? null;
            abort_unless(is_string($id) && filled($id), 409);
            $record = $this->square->get($connection, '/v2/payments/'.rawurlencode($id))['payment'] ?? [];
            abort_unless(($record['id'] ?? null) === $id && ($record['reference_id'] ?? null) === $intent->uuid
                && ($record['location_id'] ?? null) === $data['binding']['location'] && ($record['status'] ?? null) === 'COMPLETED'
                && self::matches($record, 'amount_money', $data['total']) && self::matches($record, 'app_fee_money', $data['fee'])
                && ! ($record['refunded_money']['amount'] ?? 0), 409, 'The test payment needs review.');
            DB::transaction(function () use ($intent, $marketId, $vendorId, $id, $data) {
                Market::lockForUpdate()->findOrFail($marketId);
                $vendor = VendorAccount::where('market_id', $marketId)->lockForUpdate()->findOrFail($vendorId);
                $locked = Operation::lockForUpdate()->findOrFail($intent->id);
                if ($locked->status === 'paid') {
                    return;
                }
                abort_unless($vendor->revision === $data['revision'] && $vendor->active() && $vendor->balanceCents() === $data['booth'], 409);
                app(VendorDesk::class)->recordSquarePayment($vendor, $intent->uuid, $data['booth']);
                $locked->update(['status' => 'paid', 'result' => ['payment_id' => $id, 'app_fee_cents' => $data['fee']]]);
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
            if (! $amount || isset($committed[$payment->id]) || $payment->payload['market'] !== $marketId
                || $payment->payload['plan'] !== $closeout->payload['plan_id'] || $row['vendor'] !== $payment->payload['vendor']
                || $row['booth'] !== $payment->payload['booth'] || $payment->result['app_fee_cents'] < $amount) {
                continue;
            }
            Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_sandbox_credit', 'subject_id' => $marketId,
                'status' => 'queued', 'payload' => ['payment' => $payment->id, 'closeout' => $closeout->id,
                    'vendor_id' => $payment->subject_id, 'cents' => $amount]]);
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
                && ($credit->status === 'queued' || (in_array($credit->status, ['pending', 'review'], true) && $credit->updated_at->gt(now()->subHour()))), 409);
            $credit->update(['status' => 'pending']);

            return [$credit, $payment];
        }, 3);
        try {
            $connection = $this->connection($marketId, $identity, $payment->payload['binding']);
            $amount = $credit->payload['cents'];
            $response = $this->square->post($connection, '/v2/refunds', [
                'idempotency_key' => $credit->uuid, 'payment_id' => $payment->result['payment_id'],
                'amount_money' => self::money($amount), 'app_fee_money' => self::money($amount),
                'reason' => 'Sandbox event booking cap credit',
            ]);
            $id = $response['refund']['id'] ?? null;
            abort_unless(is_string($id) && filled($id), 409);
            $record = $this->square->get($connection, '/v2/refunds/'.rawurlencode($id))['refund'] ?? [];
            abort_unless(($record['id'] ?? null) === $id && ($record['payment_id'] ?? null) === $payment->result['payment_id']
                && ($record['status'] ?? null) === 'COMPLETED' && ($record['location_id'] ?? null) === $payment->payload['binding']['location']
                && self::matches($record, 'amount_money', $amount) && self::matches($record, 'app_fee_money', $amount), 409, 'Check the original test refund.');
            $credit->update(['status' => 'refunded', 'result' => ['refund_id' => $id, 'cents' => $amount]]);
        } catch (\Throwable $e) {
            Operation::whereKey($credit->id)->where('status', 'pending')->update(['status' => 'review']);
            throw $e;
        }
    }
}
