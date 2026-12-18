<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Statement;

class MakerFinances
{
    public function __construct(
        private MarketplaceStripePlatform $platform,
        private MakerStripeOnboarding $onboarding,
        private MarketplaceOrders $orders,
        private MarketplaceMakerSettlements $settlements,
    ) {}

    public function summary(Maker $maker, Identity $owner): array
    {
        $test = $this->platform->enabled() && ! $this->platform->live();
        $entries = LedgerEntry::forMaker($maker->id, $test)->select('id');
        $statements = Statement::where('maker_id', $maker->id)->where('status', '!=', 'released')
            ->when($test, fn ($query) => $query->whereHas('entries'))
            ->whereDoesntHave('entries', fn ($query) => $query->whereNotIn('id', $entries))
            ->with(['entries' => fn ($query) => $query->selectRaw('statement_id, kind, sum(amount_cents) as total')
                ->groupBy('statement_id', 'kind')])
            ->latest('id')->simplePaginate(12)->appends(['tab' => 'earnings']);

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

        return [
            'history' => $history,
            'statements' => $statements,
            'balance' => $this->orders->unassignedEarnings($maker->id, $test),
            'setup' => $this->onboarding->status($maker, $owner),
            'sandbox' => $test,
            'automatic' => $this->settlements->enabled(),
            'holdDays' => $this->settlements->initialHoldDays(),
        ];
    }
}
