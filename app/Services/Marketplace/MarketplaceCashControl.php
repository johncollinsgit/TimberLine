<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use App\Models\TenantPaymentAccount;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Ramsey\Uuid\Uuid;
use Throwable;

/** The only money-out path here is the existing, independently verified maker settlement. */
class MarketplaceCashControl
{
    private const KIND = 'mm_funds_check';

    // Limit the pilot exception to a small, independently verified Stripe Tax debit.
    private const MAX_TAX_DEBIT_CENTS = 100;

    private const SETUP = 'Connect a dedicated Markets & Makers Stripe account.';

    private const REVIEW = 'Check Stripe and reconcile marketplace funds before resuming sales and payouts.';

    private const STALE = 'Run a new funds check before resuming sales and payouts.';

    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MarketplaceTransferFunds $funds,
        private MarketplaceAccounting $accounting,
    ) {}

    public function required(): bool
    {
        return $this->platform->live() || app(WebsiteStripeService::class)->live()
            || filled(config('marketplace.treasury.account_id'));
    }

    private function binding(): ?string
    {
        $id = $this->platform->accountId();
        $operating = config('marketplace.treasury.operating_account_id');
        $billing = config('services.stripe.account_id');
        if (! $this->platform->enabled() || $id !== config('marketplace.treasury.account_id')
            || ! preg_match('/^acct_[A-Za-z0-9]+$/D', (string) $operating)
            || ! preg_match('/^acct_[A-Za-z0-9]+$/D', (string) $billing)
            || in_array($id, [$operating, $billing], true)
            || $this->funds->reserveCents() === null) {
            return null;
        }

        $store = app(MarketplaceAccess::class)->store();
        // Check for a second owner without returning another tenant's account data.
        if (! $store || TenantPaymentAccount::withoutGlobalScopes()->where('provider_account_id', $id)
            ->where('tenant_id', '!=', $store->tenant_id)->exists()) {
            return null;
        }

        return Uuid::uuid5(Uuid::NAMESPACE_URL, implode('|', [self::KIND, $this->platform->fingerprint(),
            $operating, $billing, $store->tenant_id, $store->id, $this->funds->reserveCents()]))->toString();
    }

    private function result(string $state, string $message, array $amounts = []): array
    {
        return ['state' => $state, 'separate' => $state !== 'setup', 'message' => $message,
            'checked_at' => null, 'available_cents' => null, 'reserve_cents' => null,
            'shortfall_cents' => null, 'stripe_fees_cents' => null, 'refund_pending_cents' => null,
            'refund_target_cents' => null, ...$amounts];
    }

    private function digest(array $report): string
    {
        return hash('sha256', json_encode($report, JSON_THROW_ON_ERROR));
    }

    /** Read encrypted, account-bound evidence only. Page loads never contact Stripe. */
    public function status(?array $report = null): array
    {
        try {
            if (! ($key = $this->binding())) {
                return $this->result('setup', self::SETUP);
            }
            $check = Operation::where('uuid', $key)->where('kind', self::KIND)->first();
            $result = $check?->result;
            $at = $result['checked_at'] ?? null;
            if (! $at || $check->payload['binding'] !== $key || $check->status !== $result['state']
                || $at < now()->subMinutes(30)->utc()->toIso8601String() || $at > now()->utc()->toIso8601String()
                || ($check->payload['digest'] !== null && $check->payload['digest'] !== $this->digest($report ?? $this->accounting->report()))) {
                return $this->result('stale', self::STALE, ['checked_at' => $at]);
            }

            return $result;
        } catch (Throwable) {
            return $this->result('review', self::REVIEW);
        }
    }

    /** Reconcile under a short lease, never hold a database transaction across Stripe calls. */
    public function refresh(): array
    {
        if (! ($key = $this->binding())) {
            return $this->result('setup', self::SETUP);
        }

        return Cache::lock('mm:funds:'.$key, 300)->get(function () use ($key) {
            $start = now()->utc();
            $digest = null;
            $result = $this->result('review', self::REVIEW);
            try {
                $report = $this->accounting->report();
                if ($report['ok']) {
                    $digest = $this->digest($report);
                    $client = $this->platform->client();
                    $audit = app(MarketplaceChargeAudit::class);
                    $charges = $audit->inspect($client, $report);
                    $result = $this->coverage($client, $report['totals']['protected_cents'], $charges);
                    abort_unless($this->binding() === $key && $digest === $this->digest($this->accounting->report())
                        && $start->gt(now()->subMinutes(4)), 409);
                    $digest = $this->digest($audit->recordFees($report, $charges['matched']));
                } else {
                    $result = $this->result('review', 'Resolve the order differences shown in Marketplace funds.');
                }
            } catch (Throwable) {
                // Never persist the provider response, request headers or buyer information.
                $result = $this->result('review', self::REVIEW);
            }
            $result['checked_at'] = $start->toIso8601String();
            Operation::updateOrCreate(['uuid' => $key, 'kind' => self::KIND], [
                'subject_id' => app(MarketplaceAccess::class)->store()?->id, 'status' => $result['state'],
                'payload' => ['binding' => $key, 'digest' => $digest], 'result' => $result,
            ]);

            return $result;
        }) ?: $this->result('stale', self::STALE);
    }

    private function coverage(PendingRequest $client, int $protected, array $charges): array
    {
        $settings = $client->get(MarketplaceSupplierTransfers::API.'balance_settings');
        abort_unless($settings->successful() && $settings->json('object') === 'balance_settings', 409);
        if ($settings->json('payouts.schedule.interval') !== 'manual'
            || $settings->json('payouts.status') !== 'enabled') {
            return $this->result('review', 'Set the marketplace platform to manual bank payouts. Keep maker deposits automatic.');
        }
        $balance = $client->get(MarketplaceSupplierTransfers::API.'balance');
        abort_unless($balance->successful() && $balance->json('object') === 'balance'
            && $balance->json('livemode') === $this->platform->live(), 409);
        $available = $this->usd($balance->json('available'));
        $prefunding = $balance->json('refund_and_dispute_prefunding');
        abort_unless($prefunding === null || is_array($prefunding), 409);
        $reserve = $this->usd($prefunding['available'] ?? [], 0);
        $refundPending = $this->usd($prefunding['pending'] ?? [], 0);
        $target = $this->funds->reserveCents();
        abort_unless($target !== null && $protected >= 0 && $reserve >= 0, 409);
        // Restricted refund cash can never make up a shortfall in maker, tax or organizer funds.
        $pending = $charges['pending'];
        if ($pending > 0) {
            abort_unless($this->usd($balance->json('pending')) >= $pending, 409);
        }
        $ordersGap = max(0, $protected - $pending - $available);
        $reserveGap = max(0, $target - $reserve);
        $gap = $ordersGap + $reserveGap;
        $waitingForReserve = $ordersGap === 0 && $reserveGap > 0 && $refundPending >= $reserveGap;
        $amounts = ['available_cents' => $available, 'reserve_cents' => $reserve, 'shortfall_cents' => $gap,
            'stripe_fees_cents' => $charges['fees'], 'pending_cents' => $pending, 'waiting' => $charges['waiting'],
            'refund_pending_cents' => $refundPending, 'refund_target_cents' => $target, 'waiting_for_reserve' => $waitingForReserve];

        if ($waitingForReserve) {
            return $this->result('review', 'Check again after Stripe settles the deposit.', $amounts);
        }

        if ($reserveGap === 0 && $protected === 0 && $pending === 0 && ! $charges['waiting']
            && $available < 0 && $available >= -self::MAX_TAX_DEBIT_CENTS
            && ! Operation::where('kind', MarketplaceMakerSettlements::KIND)->where('status', 'sending')->exists()
            && $this->matchesTaxFees($client, -$available)) {
            return $this->result('sales_only', 'Payments allowed. Cover the Stripe Tax fees before paying makers.', $amounts);
        }

        return $gap ? $this->result('review', 'Cover the shortfall before resuming sales and payouts.', $amounts)
            : $this->result('protected', 'Order balances and the refund reserve are covered.', $amounts);
    }

    /** Only consecutive settled tax calculation fees on the verified Payments account qualify. */
    private function matchesTaxFees(PendingRequest $client, int $debit): bool
    {
        $response = $client->get(MarketplaceSupplierTransfers::API.'balance_transactions', ['currency' => 'usd', 'limit' => 20]);
        $rows = $response->json('data');
        if (! $response->successful() || $response->json('object') !== 'list' || ! is_array($rows) || ! array_is_list($rows)) {
            return false;
        }

        $seen = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $net = $row['net'] ?? null;
            if (! is_string($id) || ! str_starts_with($id, 'txn_') || isset($seen[$id])
                || ($row['object'] ?? null) !== 'balance_transaction' || ($row['balance_type'] ?? null) !== 'payments'
                || ($row['type'] ?? null) !== 'stripe_fee' || ($row['currency'] ?? null) !== 'usd'
                || ($row['status'] ?? null) !== 'available' || ! is_int($net) || $net >= 0
                || ($row['amount'] ?? null) !== $net || ($row['fee'] ?? null) !== 0
                || ! preg_match('/^Tax Api Calculation \(\d{4}-\d{2}-\d{2}\)$/D', (string) ($row['description'] ?? ''))) {
                return false;
            }
            $seen[$id] = true;
            $debit += $net;
            if ($debit <= 0) {
                return $debit === 0;
            }
        }

        return false;
    }

    public function acceptsPayments(?array $status = null): bool
    {
        return in_array(($status ?? $this->status())['state'], ['protected', 'sales_only'], true);
    }

    private function usd(mixed $rows, ?int $empty = null): int
    {
        abort_unless(is_array($rows) && array_is_list($rows), 409);
        $usd = array_values(array_filter($rows, fn ($row) => ($row['currency'] ?? '') === 'usd'));
        if (! $usd && $empty !== null) {
            return $empty;
        }
        abort_unless(count($usd) === 1 && is_int($usd[0]['amount'] ?? null), 409);

        return $usd[0]['amount'];
    }

    public function configured(): bool
    {
        return config('marketplace.stripe_platform.manual_cards') && $this->binding() !== null;
    }

    public function assertSale(string $provider): void
    {
        if (! $this->required()) {
            return;
        }
        abort_unless($provider === 'stripe' && $this->configured(), 423);
        $report = $this->accounting->report();
        $status = $this->status($report);
        if ($status['state'] === 'stale' || ! empty($status['waiting'])) {
            abort_unless($this->acceptsPayments($this->refresh()), 423);

            return;
        }
        abort_unless($report['ok'] && $this->acceptsPayments($status), 423);
        $charges = ['pending' => $status['pending_cents'], 'fees' => $status['stripe_fees_cents'], 'waiting' => $status['waiting']];
        $current = $this->coverage($this->platform->client(), $report['totals']['protected_cents'], $charges);
        abort_unless($this->acceptsPayments($current), 423);
    }

    public function beforeTransfer(string $destination, int $amount, array $balance, array $orders): ?string
    {
        if (! $this->required()) {
            return null;
        }
        abort_if(in_array($destination, [$this->platform->accountId(), config('marketplace.treasury.operating_account_id'),
            config('services.stripe.account_id')], true), 409);
        $result = $this->refresh();
        abort_unless($result['state'] === 'protected', 409, $result['message']);
        $report = $this->accounting->report();
        $protected = $report['totals']['protected_cents'];
        abort_unless($this->status($report)['state'] === 'protected' && $report['ok'] && $amount > 0
            && $amount <= $report['totals']['eligible_cents'] && $amount <= $protected
            && $orders && ! array_diff($orders, array_column($report['rows'], 'order_id'))
            && ! array_intersect($orders, $result['waiting'])
            && $balance['available_cents'] >= $protected - $result['pending_cents']
            && $result['available_cents'] >= $amount, 409, self::REVIEW);

        return $this->digest($report);
    }

    /** Recheck the ledger under the existing settings lock immediately before the claim. */
    public function assertUnchanged(?string $digest): void
    {
        if ($digest !== null || $this->required()) {
            $current = $this->accounting->report();
            abort_unless($digest === $this->digest($current) && $this->status($current)['state'] === 'protected', 409, self::REVIEW);
        }
    }
}
