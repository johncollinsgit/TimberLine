<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class HouseholdFundingService
{
    /** A borrowing trail describes the source of cash while preserving the reviewed transfer or distribution. */
    public function decorate(Space $space, array $entries): array
    {
        if ($space->kind !== 'household' || ! $entries) {
            return $entries;
        }
        $receipts = Record::where('space_id', $space->id)->where('kind', 'company_credit_receipt')->where('active', true)
            ->get()->pluck('data')->keyBy('transaction_id');
        foreach ($entries as &$entry) {
            $receipt = $receipts->get($entry['id']);
            if ($receipt && $entry['editable'] && $entry['reviewed'] && $entry['amount_cents'] > 0
                && in_array($entry['flow'], ['transfer', 'owner_distribution'], true)
                && $receipt['version'] === $entry['version'] && $receipt['date'] === $entry['date']
                && $receipt['account_id'] === $entry['account_id'] && $receipt['amount_cents'] === $entry['amount_cents']) {
                $entry['company_credit_funded'] = true;
            }
        }

        return $entries;
    }

    public function years(Collection $entries, Collection $accounts, string $currency, CarbonImmutable $today): array
    {
        $cash = $accounts->where('kind', 'cash')->where('currency', $currency)->pluck('id');
        $rows = $entries->whereIn('account_id', $cash)->where('date', '<=', $today->toDateString())
            ->where('flow', '!=', 'duplicate')->groupBy(fn ($row) => substr($row['date'], 0, 4));
        $years = [];
        foreach ([$today->year - 1, $today->year] as $year) {
            $yearRows = $rows->get($year, collect());
            $income = app(IncomeSourceService::class)->summarize($yearRows);
            $loans = $yearRows->where('flow', 'loan_draw')->where('reviewed', true)->where('amount_cents', '>', 0);
            $company = $yearRows->where('company_credit_funded', true);
            $years[] = ['year' => $year, 'through' => $year === $today->year ? $today->toDateString() : $year.'-12-31',
                'has_activity' => $yearRows->isNotEmpty(), 'income_cents' => $income['earned_income_cents'],
                'direct_cents' => (int) $loans->sum('amount_cents'), 'company_cents' => (int) $company->sum('amount_cents'),
                'unclassified_cents' => collect($income['sources'])->firstWhere('key', 'deposits-needing-purpose')['amount_cents'] ?? 0,
                'ids' => $loans->concat($company)->pluck('id')->unique()->values()->all()];
        }

        return $years;
    }
}
