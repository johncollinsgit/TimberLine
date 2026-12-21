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
use Symfony\Component\HttpKernel\Exception\HttpException;

/** One immutable claim per maker and release period. Preserve the historical operation kind for reconciliation. */
class MarketplaceMakerSettlements
{
    public const KIND = 'mm_weekly_transfer';

    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MakerStripeOnboarding $onboarding,
        private MarketplaceOrders $orders,
        private MarketplaceTransferFunds $funds,
    ) {}

    public function enabled(?int $makerId = null): bool
    {
        return config('marketplace.stripe_platform.automatic_payouts')
            && MarketplacePilotParticipants::permitsPayout($makerId, $this->platform->live())
            && $this->platform->enabled()
            && $this->platform->webhookSecret() && $this->platform->paymentVerified() && $this->funds->reserveCents() !== null
            && ($this->platform->live() ? config('marketplace.stripe_live_verified') : app()->environment('local', 'testing'));
    }

    private function claimKey(int $makerId): string
    {
        $mode = $this->platform->live() ? 'live' : 'test';
        $period = now(MarketplacePayoutCalendar::ZONE)->format(MarketplacePayoutCalendar::businessDays() ? 'Y-m-d' : 'o-W');

        return Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:settlement:{$mode}:{$this->platform->accountId()}:{$makerId}:{$period}")->toString();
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
        if ($checkout->snapshot['manual_card'] ?? false) {
            $tax = $checkout->provider_cart['tax_record'] ?? [];
            abort_unless($checkout->provider_session_ref === $checkout->provider_payment_ref
                && $order->provider_order_gid === $checkout->provider_payment_ref
                && preg_match('/^tax_[A-Za-z0-9]+$/D', $tax['id'] ?? '')
                && ($tax['total'] ?? null) === $order->total_cents && ($tax['tax'] ?? null) === $order->tax_cents,
                409, 'Verify the final captured order and sales tax before payout.');
        }
    }

    private function verifyFulfillment(int $makerId, Collection $entries): Collection
    {
        $lines = OrderLine::where('maker_id', $makerId)->whereIn('id', $entries->pluck('order_line_id'))
            ->with('order.checkout')->get();
        abort_unless($lines->count() === $entries->pluck('order_line_id')->unique()->count(), 409);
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

    private function confirmedDeposit(int $makerId, ?string $destination): ?Operation
    {
        if (! $destination) {
            return null;
        }

        $paid = Statement::where('maker_id', $makerId)->where('status', 'paid')->whereNotNull('paid_at');

        return Operation::where('kind', self::KIND)->where('status', 'deposited')
            ->whereIn('subject_id', (clone $paid)->select('id'))->lazyByIdDesc()
            ->first(function (Operation $operation) use ($makerId, $destination, $paid) {
                $payload = $operation->payload;
                $result = $operation->result;
                $statement = (clone $paid)->find($operation->subject_id);

                return $statement && MarketplacePayoutReconciliation::matchesStatement($operation, $statement)
                    && ($payload['source'] ?? null) === $this->platform->accountId()
                    && ($payload['live'] ?? null) === $this->platform->live()
                    && ($payload['maker_id'] ?? null) === $makerId
                    && ($payload['request']['destination'] ?? null) === $destination
                    && preg_match('/^po_[a-zA-Z0-9]+$/D', $result['payout_id'] ?? '')
                    && ! in_array($result['payout_id'], $result['failed_payout_ids'] ?? [], true);
            });
    }

    /** Hold each positive sale line independently. Apply net debits even during the first-deposit hold. */
    private function earnings(int $makerId, ?string $destination, bool $lock = false): array
    {
        $now = now();
        $all = LedgerEntry::forMaker($makerId, ! $this->platform->live())->whereNull('statement_id')->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        [$entries, $pending] = $all->partition(fn ($entry) => $entry->eligible_at?->lte($now));
        $unresolved = $pending->groupBy('order_line_id')->contains(fn ($rows) => $rows->sum('amount_cents') < 0);
        $deposit = $this->confirmedDeposit($makerId, $destination);
        $until = null;
        $holdDates = [];
        if ($entries->isNotEmpty()) {
            $groups = $entries->groupBy('order_line_id');
            $lines = OrderLine::where('maker_id', $makerId)->whereIn('id', $groups->keys())
                ->with(['order:id,checkout_id,provider', 'order.checkout:id,paid_at'])->get(['id', 'order_id']);
            $held = [];
            foreach ($lines as $line) {
                $paid = $line->order?->checkout?->paid_at;
                if (! $paid && $line->order?->provider === 'stripe') {
                    $held[$line->id] = true;
                    $unresolved = true;
                }
                if (! $paid || $groups[$line->id]->sum('amount_cents') <= 0) {
                    continue;
                }
                $date = MarketplacePayoutCalendar::eligibleAt($paid, $deposit ? 0 : $this->initialHoldDays());
                if ($date->gt($now)) {
                    $held[$line->id] = true;
                    $holdDates[$line->id] = $date;
                    $until = $until === null || $date->lt($until) ? $date : $until;
                }
            }
            $entries = $entries->reject(fn ($entry) => isset($held[$entry->order_line_id]));
        }
        $eligible = (int) $entries->sum('amount_cents');

        return ['entries' => $entries, 'deposit' => $deposit, 'eligible' => $eligible,
            'pending' => (int) $all->sum('amount_cents') - $eligible, 'unresolved' => $unresolved, 'hold_until' => $until,
            'hold_dates' => $holdDates];
    }

    private function assertReady(int $makerId, bool $lock = false): void
    {
        $this->orders->assertSupplierReady($makerId, ! $this->platform->live());
        $returns = MakerReturn::whereIn('order_line_id', OrderLine::where('maker_id', $makerId)
            ->whereHas('order', fn ($q) => $q->where('test_mode', ! $this->platform->live()))->select('id'))
            ->where('status', '!=', 'declined')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        abort_if($returns->contains(fn ($return) => ! $return->refundConfirmed()), 409, 'Resolve pending returns before payout.');
    }

    /** The maker dashboard uses the same payment dates as the scheduler. No Stripe requests. */
    public function balance(int $makerId, bool $test = false, bool $includeEntryStatus = false): array
    {
        if (! $this->platform->enabled() || $test === $this->platform->live()) {
            return [...$this->orders->unassignedEarnings($makerId, $test),
                'initial_hold' => false, 'hold_until' => null, 'paused' => false];
        }
        $earnings = $this->earnings($makerId, $this->onboarding->destination($makerId));
        $paused = $earnings['unresolved'] || $earnings['eligible'] < 0 || $this->openStatement($makerId);
        if (! $paused && ($earnings['eligible'] > 0 || $earnings['hold_until'])) {
            try {
                $this->assertReady($makerId);
            } catch (HttpException $e) {
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }
                $paused = true;
            }
        }

        return ['pending' => $earnings['pending'], 'eligible' => $earnings['eligible'], 'paused' => $paused,
            'claimed_today' => MarketplacePayoutCalendar::businessDays() && $earnings['eligible'] > 0
                && Operation::where('uuid', $this->claimKey($makerId))->exists(),
            'initial_hold' => ! $earnings['deposit'], 'hold_until' => $earnings['hold_until']]
            + ($includeEntryStatus ? ['eligible_ids' => array_fill_keys($earnings['entries']->modelKeys(), true),
                'hold_dates' => $earnings['hold_dates']] : []);
    }

    /** Offline payment review cannot advance the first payout of a platform sale. */
    public function assertManualEligible(Statement $statement): void
    {
        $platformOrders = Order::where('provider', 'stripe')->whereHas('lines', fn ($q) => $q->whereIn('id',
            $statement->entries()->select('order_line_id')))->with('checkout')->get()
            ->filter(fn ($order) => ($order->checkout?->snapshot['merchant']['stripe_platform'] ?? null) === true);
        if ($platformOrders->isEmpty()) {
            return;
        }
        // The caller rolls back the manual claim and entry assignments together.
        abort_if(app(MarketplaceCashControl::class)->required(), 409, 'Use scheduled maker payouts for marketplace card orders.');
        $makerId = $statement->maker_id;
        abort_if(Statement::where('maker_id', $makerId)->whereIn('status', ['sending', 'transferred', 'stopped', 'payout_failed'])
            ->exists(), 409, 'Resolve the original maker transfer first.');
        $deposit = $this->confirmedDeposit($makerId, $this->onboarding->destination($makerId));
        foreach ($platformOrders as $order) {
            $this->verifySource($order);
            $release = MarketplacePayoutCalendar::eligibleAt($order->checkout->paid_at, $deposit ? 0 : $this->initialHoldDays());
            abort_if($release->gt(now()), 409, 'Wait until each sale completes its payout hold.');
        }
    }

    public function settle(int $makerId): ?Statement
    {
        if (! $this->enabled($makerId) || $this->openStatement($makerId) || Operation::where('uuid', $this->claimKey($makerId))->exists()) {
            return null;
        }
        if (MarketplacePayoutCalendar::businessDays() && ! MarketplacePayoutCalendar::runsOn(now())) {
            return null;
        }
        $claimKey = $this->claimKey($makerId);
        $destination = $this->onboarding->destination($makerId);
        if (! $destination || ! Maker::whereKey($makerId)->where('status', 'approved')->exists()) {
            return null;
        }
        $earnings = $this->earnings($makerId, $destination);
        $entries = $earnings['entries'];
        $amount = $earnings['eligible'];
        abort_if($earnings['unresolved'], 409, 'Review unresolved earnings before payout.');
        if ($amount <= 0) {
            return null;
        }
        $orders = $this->verifyFulfillment($makerId, $entries);
        // With daily releases, a newer success can mask a late return on an older deposit.
        $recent = Operation::where('kind', self::KIND)->where('status', 'deposited')
            ->where('updated_at', '>=', now()->subDays(14))
            ->whereIn('subject_id', Statement::where('maker_id', $makerId)->where('status', 'paid')->select('id'));
        foreach ($recent->lazyById() as $deposit) {
            if ($deposit->payload['source'] !== $this->platform->accountId() || $deposit->payload['live'] !== $this->platform->live()) {
                continue;
            }
            abort_unless($deposit->payload['maker_id'] === $makerId, 409);
            app(MarketplacePayoutReconciliation::class)->reconcile($deposit);
            abort_unless($deposit->fresh()->status === 'deposited', 409, 'Resolve the prior bank payout first.');
        }

        // A webhook can be delayed. Check refunds and disputes before locking the exact batch.
        foreach ($orders as $order) {
            app(MarketplaceCardDisputes::class)->beforeTransfer($order, $makerId);
        }
        $client = $this->platform->client();
        $this->onboarding->verifyDestination($client, $makerId, $destination);
        $check = $this->funds->check($client, $amount);
        $check['ledger_digest'] = app(MarketplaceCashControl::class)->beforeTransfer($destination, $amount, $check, $orders->pluck('id')->all());

        // The claim must outlive a crash, timeout or concurrent scheduler run.
        abort_if(DB::transactionLevel() && ! app()->runningUnitTests(), 409);
        $attempt = DB::transaction(function () use ($makerId, $destination, $entries, $amount, $check, $claimKey) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            abort_unless($claimKey === $this->claimKey($makerId) && ! Operation::where('uuid', $claimKey)->exists(), 409);
            $this->funds->assertCurrent($check);
            Maker::whereKey($makerId)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            abort_unless($this->enabled($makerId) && $this->onboarding->destination($makerId) === $destination
                && ! $this->openStatement($makerId), 409);
            $this->assertReady($makerId, true);
            app(MarketplaceCashControl::class)->assertUnchanged($check['ledger_digest']);
            $fresh = $this->earnings($makerId, $destination, true);
            $current = $fresh['entries'];
            abort_unless(! $fresh['unresolved'] && $entries->toArray() === $current->toArray(), 409, 'Review updated earnings before payout.');
            $this->verifyFulfillment($makerId, $current);

            $statement = Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $makerId,
                'amount_cents' => $amount, 'status' => 'sending', 'approved_at' => now()]);
            LedgerEntry::whereKey($current->modelKeys())->update(['statement_id' => $statement->id]);
            $attempt = Operation::create([
                'kind' => self::KIND, 'uuid' => $claimKey, 'subject_id' => $statement->id, 'status' => 'sending',
                'payload' => ['maker_id' => $makerId, 'source' => $this->platform->accountId(), 'live' => $this->platform->live(),
                    'request' => ['amount' => $amount, 'currency' => 'usd', 'destination' => $destination,
                        'transfer_group' => 'mm_statement_'.$statement->uuid]],
            ]);
            Audit::create(['action' => 'statement.automatic_transfer_requested', 'subject_id' => $statement->id,
                'details' => ['amount_cents' => $amount, 'operation' => $attempt->uuid, 'live' => $this->platform->live(), 'balance_check' => $check]]);

            return $attempt;
        });

        $transfer = app(MarketplaceSupplierTransfers::class)->confirmTransfer($client, $attempt, $this->platform->live());

        return app(MarketplacePayoutReconciliation::class)->recordTransfer($attempt, $transfer);
    }
}
