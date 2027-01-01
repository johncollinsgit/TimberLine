<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HouseholdRunwayService
{
    public function businesses(Space $household, User $viewer): Collection
    {
        $links = DB::table('trajectory_links')->where('household_id', $household->id)->pluck('business_id');

        return Space::query()->whereIn('id', $links)->where('kind', 'business')->get()
            ->filter(fn (Space $space) => app(FinanceAccess::class)->allows($viewer, $space))->values();
    }

    public function loanDraws(Space $household, Collection $businesses): Builder
    {
        return Transaction::query()->whereIn('space_id', [$household->id, ...$businesses->pluck('id')->all()])
            ->where('flow', 'loan_draw')->where('amount_cents', '>', 0)->where('pending', false)->where('removed', false);
    }

    public function publicConfig(array $settings, Collection $businesses): array
    {
        $id = $settings['business_space_id'] ?? null;
        $business = $businesses->get($id);
        $contributions = collect($settings['contributions'] ?? [])->filter(fn ($row) => $businesses->has((int) $row['business_space_id']))->values();

        return [...$settings, 'business_space_id' => $business?->id, 'business_name' => $business?->name,
            'version' => $settings['version'] ?? 0, 'reserve_months' => 1,
            'share_bps' => $settings['share_bps'] ?? 0, 'pay_lag_months' => $settings['pay_lag_months'] ?? 0,
            'use_report_income' => $settings['use_report_income'] ?? false,
            'revenue_basis' => $settings['revenue_basis'] ?? 'accrual',
            'contributions' => $contributions->all()];
    }

    public function build(Space $space, User $viewer, Collection $accounts, Collection $records, Collection $ledger, array $household, array $baseline, CarbonImmutable $today): array
    {
        $businesses = $this->businesses($space, $viewer)->keyBy('id');
        $stored = $space->settings['household_runway'] ?? [];
        $config = $this->publicConfig($stored, $businesses);
        $business = $businesses->get($config['business_space_id']);
        $year = $config['year'] ?? ($today->month === 12 ? $today->year + 1 : $today->year);
        $revenue = app(RunwayRevenueService::class);
        $reports = $config['use_report_income'] && $business && $business->currency === $space->currency
            ? $revenue->history($business, $today, $config['revenue_basis'], $space->settings['household_runway_sales'] ?? []) : collect();
        $loanCandidates = $this->loanDraws($space, $businesses)->where('posted_on', '>=', $today->subYears(2)->startOfYear()->toDateString())
            ->latest('posted_on')->limit(50)->get(['id', 'merchant', 'posted_on', 'amount_cents']);
        $excludedIds = $this->loanDraws($space, $businesses)->whereIn('id', $stored['excluded_loan_ids'] ?? [])->pluck('id')->all();
        $config['excluded_loan_ids'] = $excludedIds;
        $config['year'] = $year;
        $issues = [];
        if (($stored['business_space_id'] ?? null) && ! $business) {
            $issues[] = 'The linked business is unavailable for this plan.';
        }
        if ($business && $reports->isEmpty()) {
            $issues[] = $config['use_report_income'] ? 'Comparable monthly gross sales reports are unavailable.' : 'Confirm the business gross sales source to forecast its share.';
        }
        if ($household['cash']['available_cents'] === null) {
            $issues[] = 'Current balances are needed for a cash runway.';
        }
        if ($household['monthly']['status'] !== 'estimated') {
            $issues[] = 'Confirm any missing spending history, bills or debt payments.';
        }
        // Posted cash is already reflected in the observed opening balance. Remove
        // mapped business receipts from the regular-income estimate before adding its share.
        $fundingAccounts = collect($household['cash']['accounts'])->pluck('id');
        $postedIncome = $ledger->where('editable', true)->where('reviewed', true)->whereIn('account_id', $fundingAccounts)
            ->whereIn('flow', ['income', 'owner_wages', 'owner_distribution'])
            ->whereNotIn('category', ['gold_and_silver', 'metals_sales', 'asset_sale', 'asset_sales'])
            ->where('amount_cents', '>', 0)->unique('id');
        $companyReceipts = $business ? $this->companyReceipts($space, $business, $records, $postedIncome, $businesses, $today) : collect();
        $priorIncome = $postedIncome->whereNotIn('id', $companyReceipts->pluck('id'))
            ->whereNotIn('id', $excludedIds)->where('date', '>=', $today->startOfMonth()->subMonths(3)->toDateString())
            ->where('date', '<', $today->startOfMonth()->toDateString());
        $coverage = $accounts->whereIn('id', $fundingAccounts);
        $hasHistory = $coverage->isNotEmpty() && $coverage->every(fn ($account) => $account->history_start?->lte($today->startOfMonth()->subMonths(3)));
        $inferredIncome = $hasHistory || $priorIncome->isNotEmpty() ? Money::ratio((int) $priorIncome->sum('amount_cents'), 1, 3) : null;
        if ($business && $companyReceipts->isEmpty() && $priorIncome->contains(fn ($r) => in_array($r['flow'], ['owner_wages', 'owner_distribution'], true))) {
            $issues[] = 'Confirm company deposits before combining the sales share with other pay.';
            $inferredIncome = null;
        }
        $otherIncome = $config['income_override_cents'] ?? $inferredIncome;
        $prePlanIncome = $hasHistory ? Money::ratio((int) $postedIncome
            ->whereBetween('date', [$today->startOfMonth()->subMonths(3)->toDateString(), $today->startOfMonth()->subDay()->toDateString()])->sum('amount_cents'), 1, 3) : null;
        $monthStart = $today->startOfMonth();
        $targetStart = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $today->timezone);
        $targetEnd = $targetStart->endOfYear();
        $forecastConfig = [...$config, 'contributions' => $this->outstandingContributions($space, $config['contributions'], $ledger, $fundingAccounts, $today)];
        $months = [];
        $bridge = [];
        $bankReserve = $household['cash']['medical_reserved_cents'];
        $cashDays = collect($baseline['daily'])->map(function ($row) use (&$bankReserve) {
            $release = max(0, $bankReserve - $row['medical_reserve_cents']);
            $bankReserve = $row['medical_reserve_cents'];
            $row['outflow_cents'] = max(0, $row['outflow_cents'] - $release);

            return $row;
        });
        $byMonth = $cashDays->groupBy(fn ($row) => substr($row['date'], 0, 7));
        $monthlyCost = $household['monthly']['sustainable_cents'];
        $opening = $household['cash']['available_cents'];
        $pledged = (int) $records->where('kind', 'goal')->filter(fn (Record $r) => ($r->data['goal_type'] ?? 'savings') === 'savings')
            ->sum(fn (Record $r) => $r->data['saved_cents'] ?? 0);
        $opening = $opening === null ? null : $opening - $pledged;

        if ($targetStart->gt($monthStart->addYear())) {
            $issues[] = 'Choose this year or the next year to forecast from current cash.';
        } else {
            for ($month = $monthStart; $month->lte($targetEnd); $month = $month->addMonth()) {
                $isBridge = $month->lt($targetStart);
                if ($isBridge) {
                    $bridge[] = $this->month($month, $today, [...$forecastConfig, 'share_bps' => 0], $byMonth, $monthlyCost, $postedIncome, collect(), $prePlanIncome, collect(), $revenue);
                } else {
                    $months[] = $this->month($month, $today, $forecastConfig, $byMonth, $monthlyCost, $postedIncome, $companyReceipts, $otherIncome, $reports, $revenue);
                }
            }
        }
        $assets = collect($household['assets'])->where('kind', 'metal')->keyBy('id');
        $metals = $records->where('kind', 'metal')->whereIn('id', $assets->keys())->map(function (Record $record) use ($assets) {
            $asset = $assets[$record->id];

            return ['id' => $record->id, 'name' => $record->name, 'metal' => $record->data['metal'],
                'fine_ounces' => (string) MetalsService::fineOunces($record->data), 'estimated_net_cents' => $asset['value_cents'],
                'quote_at' => $asset['quote_at'] ?? $asset['observed_on'], 'status' => $asset['status']];
        })->values()->all();

        return ['year' => $year, 'as_of' => $today->toDateString(), 'currency' => $space->currency, 'available_cents' => $opening,
            'pledged_cents' => $pledged,
            'monthly_cost_cents' => $monthlyCost, 'accounts' => $household['cash']['accounts'], 'months' => $months, 'bridge' => $bridge,
            'config' => $config, 'businesses' => $businesses->map->only(['id', 'name'])->values()->all(),
            'excluded_loan_candidates' => $loanCandidates->map(fn ($loan) => ['id' => $loan->id, 'date' => $loan->posted_on->toDateString(), 'amount_cents' => $loan->amount_cents, 'label' => $loan->merchant])->all(),
            'can_edit' => $space->owner_user_id === $viewer->id, 'metals' => $metals, 'issues' => array_values(array_unique($issues)),
            'debt_forecast' => ($baseline['complete_debt_balances'] ?? false)
                ? $this->debtForecast($months, $byMonth, $ledger, $excludedIds, $fundingAccounts) : []];
    }

    private function outstandingContributions(Space $space, array $planned, Collection $ledger, Collection $fundingAccounts, CarbonImmutable $today): array
    {
        $future = collect($planned)->where('date', '>', $today->toDateString())->values();
        if ($future->isEmpty()) {
            return [];
        }
        $posted = $ledger->where('editable', true)->where('reviewed', true)->whereIn('account_id', $fundingAccounts)
            ->where('flow', 'transfer')->where('amount_cents', '<', 0)->where('date', '>=', $today->subDays(5)->toDateString())->unique('id');
        $matched = app(ReconciliationService::class)->matchedHouseholdContributions($space, $future->pluck('business_space_id')->unique()->all(), $posted->pluck('id')->all());
        foreach ($posted as $transfer) {
            $business = $matched[$transfer['id']] ?? null;
            if (! $business) {
                continue;
            }
            $ends = CarbonImmutable::parse($transfer['date'], $today->timezone)->addDays(5)->toDateString();
            $candidates = $future->where('business_space_id', $business)
                ->where('amount_cents', -$transfer['amount_cents'])->where('date', '<=', $ends);
            if ($candidates->count() === 1) {
                $future->forget($candidates->keys()->first());
            }
        }

        return $future->values()->all();
    }

    private function debtForecast(array $months, Collection $daily, Collection $ledger, array $excludedIds, Collection $fundingAccounts): array
    {
        $borrowing = $ledger->where('editable', true)->where('reviewed', true)->whereIn('account_id', $fundingAccounts)
            ->where('flow', 'loan_draw')->where('amount_cents', '>', 0)->whereNotIn('id', $excludedIds)->unique('id')
            ->groupBy(fn ($row) => substr($row['date'], 0, 7));
        $repeat = 0;
        $rows = [];
        foreach ($months as $month) {
            $model = $daily->get($month['month'])?->last();
            if (! isset($model['debt_cents'])) {
                continue;
            }
            $prior = CarbonImmutable::parse($month['month'].'-01')->subYear()->format('Y-m');
            $repeat += (int) ($borrowing->get($prior)?->sum('amount_cents') ?? 0);
            $rows[] = ['month' => $month['month'], 'balance_cents' => $model['debt_cents'], 'with_prior_borrowing_cents' => $model['debt_cents'] + $repeat];
        }

        return $rows;
    }

    private function companyReceipts(Space $household, Space $business, Collection $records, Collection $income, Collection $businesses, CarbonImmutable $today): Collection
    {
        $recent = $income->where('date', '>=', $today->startOfMonth()->subMonths(3)->toDateString());
        $mapped = app(SupportReceiptService::class)->build($household, $recent, $records, $businesses->keys()->all());
        $ids = collect($mapped['business_totals'])->firstWhere('business_space_id', $business->id)['evidence_ids'] ?? [];
        $paired = app(ReconciliationService::class)->matchedOwnerReceipts($household, $business, $recent->pluck('id')->all());

        return $recent->whereIn('id', [...$ids, ...$paired]);
    }

    private function month(CarbonImmutable $month, CarbonImmutable $today, array $config, Collection $baseline, ?int $monthlyCost, Collection $postedIncome, Collection $companyReceipts, ?int $otherIncome, Collection $reports, RunwayRevenueService $revenue): array
    {
        $key = $month->format('Y-m');
        $start = $month->toDateString();
        $end = $month->endOfMonth()->toDateString();
        $daily = $baseline->get($key, collect());
        $daysLeft = $month->isSameMonth($today) ? $today->daysInMonth - $today->day : $month->daysInMonth;
        $cost = $monthlyCost === null ? null : ($daysLeft === 0 ? 0 : ($daily->isEmpty() ? null : (int) $daily->sum('outflow_cents')));
        $salesMonth = $month->subMonthsNoOverflow($config['pay_lag_months']);
        $sales = $revenue->month($salesMonth, $today, $reports);
        $paid = (int) $companyReceipts->whereBetween('date', [$start, $end])->sum('amount_cents');
        $companyExpected = $config['share_bps'] === 0 ? 0 : ($sales['amount_cents'] === null ? null : Money::ratio(max(0, $sales['amount_cents']), $config['share_bps'], 10000));
        $otherPaid = $postedIncome->whereBetween('date', [$start, $end])->whereNotIn('id', $companyReceipts->pluck('id'))->sum('amount_cents');
        $support = collect($config['contributions'])->whereBetween('date', [$start, $end])->where('date', '>', $today->toDateString())->sum('amount_cents');

        return ['month' => $key, 'cost_cents' => $cost, 'paid_cents' => $paid,
            'forecast_gross_cents' => $sales['amount_cents'],
            'expected_pay_cents' => $daysLeft === 0 ? 0 : ($companyExpected === null ? null : max(0, $companyExpected - $paid)),
            'other_income_cents' => $daysLeft === 0 ? 0 : ($otherIncome === null ? null : max(0, $otherIncome - $otherPaid)),
            'planned_support_cents' => (int) $support, 'actual_through' => $sales['actual_through'],
            'status' => $cost === null || $companyExpected === null || $otherIncome === null || $sales['status'] === 'partial' ? 'partial' : 'estimated'];
    }
}
