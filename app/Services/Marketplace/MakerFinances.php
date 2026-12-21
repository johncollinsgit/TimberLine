<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Statement;
use Illuminate\Pagination\Paginator;

class MakerFinances
{
    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MakerStripeOnboarding $onboarding,
        private MarketplaceMakerSettlements $settlements,
    ) {}

    public function summary(Maker $maker, Identity $owner): array
    {
        $test = $this->platform->enabled() && ! $this->platform->live();
        $entries = LedgerEntry::forMaker($maker->id, $test)->select('id');
        $statementsForMode = Statement::where('maker_id', $maker->id)->where('status', '!=', 'released')
            ->when($test, fn ($query) => $query->whereHas('entries'))
            ->whereDoesntHave('entries', fn ($query) => $query->whereNotIn('id', $entries));
        $statements = (clone $statementsForMode)
            ->with(['entries' => fn ($query) => $query->selectRaw('statement_id, kind, sum(amount_cents) as total')
                ->groupBy('statement_id', 'kind')])
            ->latest('id')->simplePaginate(12)->appends(['tab' => 'earnings'])->fragment('payout-history');

        $history = $statements->map(function (Statement $statement) {
            $status = MarketplaceSupplierTransfers::depositStatus($statement);

            return [
                'date' => $statement->created_at->timezone('America/New_York')->format('M j, Y'),
                'amount' => $statement->amount_cents,
                'reference' => $status === 'paid' ? $statement->bank_reference : null,
                'status' => match ($status) {
                    'deposited' => 'Deposited',
                    'processing' => 'On the way',
                    'pending' => 'Transfer pending',
                    'failed' => 'Deposit failed',
                    'paid' => 'Paid by bank',
                    default => 'In review',
                },
                'items' => $statement->entries->pluck('total', 'kind'),
            ];
        });

        $balance = $this->settlements->balance($maker->id, $test);
        $setup = $this->onboarding->status($maker, $owner);
        if ($setup === 'ready' && ! $this->onboarding->destination($maker->id)) {
            $setup = 'support';
        }
        $automatic = $this->settlements->enabled($maker->id);

        return [
            'history' => $history,
            'statements' => $statements,
            'activity' => $this->activity($maker->id, $test),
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

    /** Include adjustments even when the original sale has already been paid out. */
    private function activity(int $makerId, bool $test): Paginator
    {
        $activity = LedgerEntry::forMaker($makerId, $test)->latest('id')
            ->simplePaginate(6, ['id', 'order_line_id', 'kind', 'amount_cents', 'created_at'], 'activity')
            ->appends(['tab' => 'earnings'])->fragment('finance-activity');
        $lines = OrderLine::where('maker_id', $makerId)->whereIn('id', $activity->pluck('order_line_id'))
            ->whereHas('order', fn ($query) => $query->where('test_mode', $test))
            ->with(['order:id,number,checkout_id', 'order.checkout:id,snapshot'])->get()->keyBy('id');

        return $activity->through(function (LedgerEntry $entry) use ($lines) {
            $line = $lines->get($entry->order_line_id);

            return [
                'date' => $entry->created_at->timezone('America/New_York')->format('M j, Y'),
                'number' => $line?->order?->number,
                'title' => $line?->title,
                'amount' => $entry->amount_cents,
                'kind' => $entry->kind,
                'sale' => $line && $entry->kind === 'merchandise' && $entry->amount_cents === $line->makerTotalCents()
                    ? $this->saleDetails($line) : null,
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
