<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerReturn;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/** One immutable transfer claim per enrolled maker and US marketplace week. */
class MarketplaceMakerSettlements
{
    public const KIND = 'mm_weekly_transfer';

    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MakerStripeOnboarding $onboarding,
        private MarketplaceOrders $orders,
    ) {}

    public function enabled(): bool
    {
        return config('marketplace.stripe_platform.automatic_payouts') && $this->platform->enabled()
            && $this->platform->webhookSecret() && $this->platform->paymentVerified()
            && ($this->platform->live() ? config('marketplace.stripe_live_verified') : app()->environment('local', 'testing'));
    }

    private function claimKey(int $makerId): string
    {
        $mode = $this->platform->live() ? 'live' : 'test';
        $week = now('America/New_York')->format('o-W');

        return Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:settlement:{$mode}:{$this->platform->accountId()}:{$makerId}:{$week}")->toString();
    }

    private function eligible(int $makerId, bool $lock = false): Collection
    {
        return LedgerEntry::forMaker($makerId, ! $this->platform->live())
            ->whereNull('statement_id')->whereNotNull('eligible_at')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    private function openStatement(int $makerId): bool
    {
        return Statement::where('maker_id', $makerId)->whereNotIn('status', ['paid', 'released'])->exists();
    }

    private function verifySource(Order $order): void
    {
        $store = app(MarketplaceAccess::class)->store();
        $checkout = $order->checkout;
        $merchant = $checkout?->snapshot['merchant'] ?? [];
        abort_unless($store && $order->provider === 'stripe' && $order->status === 'paid'
            && $order->currency === 'USD' && $order->test_mode === ! $this->platform->live()
            && $checkout?->provider === 'stripe' && $checkout->status === 'paid' && $checkout->paid_at
            && filled($checkout->provider_payment_ref) && $checkout->provider_payment_ref === ($checkout->provider_cart['payment_intent_id'] ?? null)
            && ($merchant['stripe_platform'] ?? false) === true && ($merchant['account_id'] ?? null) === $this->platform->accountId()
            && ($merchant['platform_fingerprint'] ?? null) === $this->platform->fingerprint()
            && ($merchant['livemode'] ?? null) === $this->platform->live()
            && ($merchant['store_id'] ?? null) === $store->id && ($merchant['tenant_id'] ?? null) === $store->tenant_id,
            409, 'Review this statement against its original payment account.');
    }

    private function verifyFulfillment(int $makerId, Collection $entries): Collection
    {
        $lines = OrderLine::where('maker_id', $makerId)->whereIn('id', $entries->pluck('order_line_id'))
            ->with('order.checkout')->get();
        foreach ($lines as $line) {
            $this->verifySource($line->order);
            // A canceled line and its refund can net to zero. They cannot fund a transfer.
            if (! $line->fulfilled_at || $line->fulfillment_status !== 'fulfilled') {
                abort_unless($line->quantity === $line->refunded_quantity
                    && $entries->where('order_line_id', $line->id)->sum('amount_cents') <= 0, 409);
            }
        }

        return $lines->pluck('order')->unique('id');
    }

    public function initialHoldDays(): int
    {
        return max($this->platform->live() ? 14 : 0, (int) config('marketplace.stripe_platform.initial_hold_days', 14));
    }

    private function initialHold(int $makerId, Collection $orders): bool
    {
        $days = $this->initialHoldDays();
        if ($orders->contains(fn ($order) => $order->checkout->paid_at->lte(now()->subDays($days)))) {
            return false;
        }

        return ! Operation::where('kind', self::KIND)->where('status', 'deposited')
            ->whereIn('subject_id', Statement::where('maker_id', $makerId)->where('status', 'paid')->select('id'))
            ->lazyById()->contains(fn ($op) => $op->payload['source'] === $this->platform->accountId()
                && $op->payload['live'] === $this->platform->live());
    }

    public function settle(int $makerId): ?Statement
    {
        if (! $this->enabled() || $this->openStatement($makerId) || Operation::where('uuid', $this->claimKey($makerId))->exists()) {
            return null;
        }
        $destination = $this->onboarding->destination($makerId);
        if (! $destination || ! Maker::whereKey($makerId)->where('status', 'approved')->exists()) {
            return null;
        }
        $entries = $this->eligible($makerId);
        $amount = (int) $entries->sum('amount_cents');
        if ($amount <= 0) {
            return null;
        }
        $orders = $this->verifyFulfillment($makerId, $entries);
        if ($this->initialHold($makerId, $orders)) {
            return null;
        }

        // A webhook can be delayed. Check refunds and disputes before locking the exact batch.
        foreach ($orders as $order) {
            app(MarketplaceCardDisputes::class)->beforeTransfer($order);
        }
        $client = $this->platform->client();
        $this->onboarding->verifyDestination($client, $makerId, $destination);
        $balance = $client->get(MarketplaceSupplierTransfers::API.'balance');
        $available = collect($balance->json('available', []))->firstWhere('currency', 'usd');
        abort_unless($balance->successful() && $balance->json('livemode') === $this->platform->live()
            && is_int($available['amount'] ?? null) && $available['amount'] >= $amount,
            409, 'Verify available marketplace funds before transferring earnings.');

        // The claim must outlive a crash, timeout or concurrent scheduler run.
        abort_if(DB::transactionLevel() && ! app()->runningUnitTests(), 409);
        $attempt = DB::transaction(function () use ($makerId, $destination, $entries, $amount) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            Maker::whereKey($makerId)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            abort_unless($this->enabled() && $this->onboarding->destination($makerId) === $destination
                && ! $this->openStatement($makerId), 409);
            $this->orders->assertSupplierReady($makerId, ! $this->platform->live());
            $current = $this->eligible($makerId, true);
            abort_unless($entries->toArray() === $current->toArray(), 409, 'Review updated earnings before payout.');
            $this->verifyFulfillment($makerId, $current);
            $returns = MakerReturn::whereIn('order_line_id', OrderLine::where('maker_id', $makerId)
                ->whereHas('order', fn ($q) => $q->where('test_mode', ! $this->platform->live()))->select('id'))
                ->where('status', '!=', 'declined')->lockForUpdate()->get();
            abort_if($returns->contains(fn ($return) => ! $return->refundConfirmed()), 409, 'Resolve pending returns before payout.');

            $statement = Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $makerId,
                'amount_cents' => $amount, 'status' => 'sending', 'approved_at' => now()]);
            LedgerEntry::whereKey($current->modelKeys())->update(['statement_id' => $statement->id]);
            $attempt = Operation::create([
                'kind' => self::KIND, 'uuid' => $this->claimKey($makerId), 'subject_id' => $statement->id, 'status' => 'sending',
                'payload' => ['maker_id' => $makerId, 'source' => $this->platform->accountId(), 'live' => $this->platform->live(),
                    'request' => ['amount' => $amount, 'currency' => 'usd', 'destination' => $destination,
                        'transfer_group' => 'mm_statement_'.$statement->uuid]],
            ]);
            Audit::create(['action' => 'statement.automatic_transfer_requested', 'subject_id' => $statement->id,
                'details' => ['amount_cents' => $amount, 'operation' => $attempt->uuid, 'live' => $this->platform->live()]]);

            return $attempt;
        });

        $transfer = app(MarketplaceSupplierTransfers::class)->confirmTransfer($client, $attempt, $this->platform->live());

        return app(MarketplacePayoutReconciliation::class)->recordTransfer($attempt, $transfer);
    }
}
