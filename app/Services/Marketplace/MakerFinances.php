<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Statement;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class MakerFinances
{
    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MakerStripeOnboarding $onboarding,
        private MarketplaceMakerSettlements $settlements,
        private MakerPayoutStatements $payouts,
        private MarketplaceOrders $orders,
    ) {}

    public function summary(Maker $maker, Identity $owner): array
    {
        $test = $this->platform->enabled() && ! $this->platform->live();
        $statementsForMode = $this->payouts->forMaker($maker->id, $test);
        $statements = (clone $statementsForMode)
            ->with(['entries' => fn ($query) => $query->selectRaw('statement_id, kind, sum(amount_cents) as total')
                ->groupBy('statement_id', 'kind')])
            ->latest('id')->simplePaginate(12)->appends(['tab' => 'earnings'])->fragment('payout-history');

        $history = $statements->map(fn (Statement $statement) => $this->payouts->describe($statement, $test) + [
            'items' => $statement->entries->pluck('total', 'kind'),
            'complete' => $statement->entries->isNotEmpty() && (int) $statement->entries->sum('total') === $statement->amount_cents,
        ]);

        $balance = $this->settlements->balance($maker->id, $test, true);
        $setup = $this->onboarding->status($maker, $owner);
        if ($setup === 'ready' && ! $this->onboarding->destination($maker->id)) {
            $setup = 'support';
        }
        $automatic = $this->settlements->enabled($maker->id);
        $activity = $this->activity($maker->id, $test, $balance, $setup, $automatic);
        unset($balance['eligible_ids'], $balance['hold_dates']);

        return [
            'history' => $history,
            'statements' => $statements,
            'activity' => $activity,
            'balance' => $balance,
            'openStatement' => $balance['paused'] ? $statementsForMode->where('status', '!=', 'paid')->latest('id')->value('status') : null,
            'nextPayout' => $automatic && $setup === 'ready' ? $this->nextPayout($balance) : null,
            'setup' => $setup,
            'payoutSupportReference' => $setup === 'platform_blocked' ? $this->onboarding->supportReference($maker, $owner) : null,
            'sandbox' => $test,
            'automatic' => $automatic,
            'holdDays' => $this->settlements->initialHoldDays(),
            'businessDays' => MarketplacePayoutCalendar::businessDays(),
        ];
    }

    /** Estimate the next transfer, never the day the bank will post it. */
    private function nextPayout(array $balance): ?string
    {
        if ($balance['paused'] || $balance['eligible'] < 0) {
            return null;
        }
        $now = now(MarketplacePayoutCalendar::ZONE);
        $after = $balance['eligible'] > 0 ? $now : $balance['hold_until'];
        if (! $after || ($balance['eligible'] === 0 && $balance['pending'] <= 0)) {
            return null;
        }
        $run = MarketplacePayoutCalendar::nextRun($after, $now, $balance['claimed_today'] ?? false);

        return $run->format($run->year === $now->year ? 'D, M j' : 'D, M j, Y');
    }

    /** Fetch all entries in this statement, excluding later refunds and other shops' portions of the same order. */
    public function statement(Maker $maker, string $uuid): array
    {
        $test = $this->platform->enabled() && ! $this->platform->live();
        $statement = $this->payouts->forMaker($maker->id, $test)->where('uuid', $uuid)->whereHas('entries')->firstOrFail();
        $entries = LedgerEntry::forMaker($maker->id, $test)->where('statement_id', $statement->id)->orderBy('id')->get();
        abort_unless($entries->isNotEmpty() && $entries->sum('amount_cents') === $statement->amount_cents, 409);

        return [
            'sandbox' => $test,
            'payout' => $this->payouts->describe($statement, $test),
            'orders' => $this->groupOrders($maker->id, $test, $entries),
        ];
    }

    /** Page by order so adjustments never get stranded on a different page from the original sale. */
    private function activity(int $makerId, bool $test, array $balance, string $setup, bool $automatic): Paginator
    {
        $query = LedgerEntry::forMaker($makerId, $test);
        $activity = OrderLine::query()->joinSub((clone $query)->select('id', 'order_line_id'), 'activity',
            'activity.order_line_id', '=', 'marketplace_order_lines.id')
            ->groupBy('order_id')->orderByRaw('MAX(activity.id) DESC')->simplePaginate(6, ['order_id'], 'activity')
            ->appends(['tab' => 'earnings'])->fragment('finance-activity');
        if ($activity->isEmpty()) {
            return $activity;
        }
        $entries = $query->whereIn('order_line_id', OrderLine::whereIn('order_id', $activity->pluck('order_id'))->select('id'))
            ->orderBy('id')->get();
        $payouts = $this->payouts->forMaker($makerId, $test)->whereIn('id', $entries->pluck('statement_id')->filter()->unique())
            ->withSum('entries', 'amount_cents')->get()
            ->filter(fn ($statement) => (int) $statement->entries_sum_amount_cents === $statement->amount_cents)
            ->mapWithKeys(fn ($statement) => [$statement->id => $this->payouts->describe($statement, $test)]);
        $reviews = [];
        $orders = $this->groupOrders($makerId, $test, $entries, function (LedgerEntry $entry, OrderLine $line) use ($payouts, $balance, $setup, $automatic, &$reviews) {
            if ($entry->statement_id) {
                $payout = $payouts->get($entry->statement_id);

                return ['state' => $payout['activity'] ?? 'In review', 'payout' => $payout['uuid'] ?? null,
                    'payout_date' => $payout['date'] ?? null];
            }
            $reviews[$line->order_id] ??= $this->orders->financialReviewPending($line->order);
            $hold = $balance['hold_dates'][$line->id] ?? null;
            $state = match (true) {
                $line->order->status !== 'paid', $reviews[$line->order_id] => 'Payment in review',
                ! $line->fulfilled_at && $line->quantity > $line->refunded_quantity => 'Needs fulfillment',
                ! $entry->eligible_at => 'Pending review',
                $hold !== null => 'Held until '.$hold->copy()->timezone(MarketplacePayoutCalendar::ZONE)->format('M j, Y'),
                $balance['paused'] => 'Payout paused',
                ! isset($balance['eligible_ids'][$entry->id]), ! $automatic => 'Awaiting review',
                $setup !== 'ready' => 'Payout setup pending',
                default => 'Eligible for transfer',
            };

            return compact('state');
        });

        return $activity->through(fn ($line) => $orders->get($line->order_id));
    }

    private function groupOrders(int $makerId, bool $test, Collection $entries, ?callable $status = null): Collection
    {
        $lines = OrderLine::where('maker_id', $makerId)->whereIn('id', $entries->pluck('order_line_id')->unique())
            ->whereHas('order', fn ($query) => $query->where('test_mode', $test))
            ->with(['order:id,number,checkout_id,status,review_required,fulfillment_details,shipping_refunds,shipping_allocated_at',
                'order.checkout:id,snapshot,provider_cart'])->get()->keyBy('id');
        $rows = $entries->map(function (LedgerEntry $entry) use ($lines, $status) {
            $line = $lines->get($entry->order_line_id);
            abort_unless($line && $line->order, 409);

            return [
                'date' => $entry->created_at->timezone(MarketplacePayoutCalendar::ZONE)->format('M j, Y'),
                'order_id' => $line->order_id,
                'number' => $line->order->number,
                'line' => $line->id,
                'title' => $line->title,
                'amount' => $entry->amount_cents,
                'label' => MakerPayoutStatements::LABELS[$entry->kind] ?? 'Adjustment',
                'sale' => $entry->kind === 'merchandise' && $entry->amount_cents === $line->makerTotalCents()
                    ? $this->saleDetails($line) : null,
            ] + ($status ? $status($entry, $line) : []);
        });

        return $rows->groupBy('order_id')->map(function ($rows) {
            $states = $rows->pluck('state')->filter()->unique();
            $titles = $rows->unique('line');

            return [
                'number' => $rows->first()['number'],
                'date' => $rows->last()['date'],
                'title' => $titles->count() > 1 ? $titles->count().' items' : $titles->first()['title'],
                'amount' => $rows->sum('amount'),
                'state' => $states->count() > 1 ? $states->take(2)->implode(' · ') : $states->first(),
                'multiple' => $titles->count() > 1,
                'rows' => $rows,
            ];
        });
    }

    /** The current fee schedule and quantity-based unit rounding cannot reconstruct old orders. */
    private function saleDetails(OrderLine $line): array
    {
        $gross = $line->unit_price_cents * $line->quantity;
        $deducted = $gross - $line->makerTotalCents();
        $snapshot = collect($line->order->checkout?->snapshot['lines'] ?? [])->first(fn ($item) => ($item['maker_id'] ?? null) === $line->maker_id && ($item['listing_id'] ?? null) === $line->listing_id);
        $fees = $snapshot['fees'] ?? [];
        $detail = ['Merchandise' => $gross];
        if (! isset($fees['marketplace_cents'], $fees['processing_cents'], $fees['sold_item_cents'])
            || $deducted !== $fees['marketplace_cents'] + $fees['processing_cents'] + $fees['sold_item_cents']) {
            return $detail + ['Agreed seller fees' => -$deducted];
        }
        $detail['Marketplace fee'] = -$fees['marketplace_cents'];
        $detail['Payment processing'] = -$fees['processing_cents'];
        if ($fees['sold_item_cents'] > 0) {
            $detail['Sold-item fees'] = -$fees['sold_item_cents'];
        }

        return $detail;
    }
}
