<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CashForecastHistoryService
{
    public function priorYear(Space $space, string $firstMonth): array
    {
        $start = CarbonImmutable::parse($firstMonth.'-01', $space->timezone)->subYear();
        $today = CarbonImmutable::today($space->timezone);
        $currency = strtoupper($space->currency ?? 'USD');
        $cash = Account::with('connection')->where('space_id', $space->id)->where('kind', 'cash')->get();
        $eligible = $cash->filter(fn ($account) => strtoupper($account->currency ?? '') === $currency);

        // Account cash evidence comes from the business's own posted statement lines.
        // Keep other businesses' shared allocations and credit-card purchase dates out of this cash history.
        $entries = DB::table('trajectory_transactions as t')->where('t.space_id', $space->id)
            ->whereIn('t.account_id', $eligible->modelKeys())->where('t.pending', false)->where('t.removed', false)
            ->whereBetween('t.posted_on', [$start->toDateString(), $start->addYear()->subDay()->min($today)->toDateString()])
            ->get(['t.posted_on', 't.account_id', 't.reviewed', 't.flow', 't.category', 't.amount_cents'])
            ->groupBy(fn ($row) => substr($row->posted_on, 0, 7));

        $months = [];
        for ($offset = 0; $offset < 12; $offset++) {
            $date = $start->addMonths($offset);
            $month = $date->format('Y-m');
            $rows = $entries->get($month, collect());
            $known = $rows->where('reviewed', true);
            $income = $known->where('flow', 'income')->whereNotIn('category', ['gold_and_silver', 'metals_sales', 'asset_sale', 'asset_sales']);
            $expenses = $known->whereIn('flow', ['expense', 'refund', 'owner_distribution', 'owner_wages', 'sales_tax_remittance'])
                ->reject(fn ($row) => $row->amount_cents > 0 && in_array($row->flow, ['owner_distribution', 'owner_wages'], true));
            $complete = $date->endOfMonth()->lt($today) && $eligible->count() === $cash->count()
                && $known->count() === $rows->count()
                && ! $rows->contains('flow', 'unclassified_deposit')
                && app(BudgetEnvelopeService::class)->historyCovers($eligible, $date, $date->endOfMonth());
            $debtActivity = app(DebtActivityService::class)->totals($known->map(fn ($row) => (array) $row), $eligible, $currency);
            $months[] = [
                'debt_activity' => $debtActivity,
                'month' => $month,
                'receipts_cents' => $income->isNotEmpty() || $complete ? (int) $income->sum('amount_cents') : null,
                'spending_by_account_cents' => (object) $expenses->groupBy('account_id')->map(fn ($group) => -(int) $group->sum('amount_cents'))->all(),
                'spending_by_account_category_cents' => (object) $expenses->groupBy('account_id')
                    ->map(fn ($group) => (object) $group->groupBy('category')->map(fn ($lines) => -(int) $lines->sum('amount_cents'))->all())->all(),
                'costs_by_category_cents' => (object) $expenses->groupBy('category')->map(fn ($group) => -(int) $group->sum('amount_cents'))->all(),
                'partial' => ! $complete,
            ];
        }

        return ['currency' => $currency, 'months' => $months,
            'basis' => 'Reviewed cash-account receipts and net outflows. Transfers, credit-card payments and debt payments are excluded. Add card-funded costs or loan terms separately. Categories follow the posted bank line.'];
    }
}
