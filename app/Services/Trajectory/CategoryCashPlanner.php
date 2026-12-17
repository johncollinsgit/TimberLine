<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CategoryCashPlanner
{
    public function history(Space $space, array $bookedInterest = []): array
    {
        $today = CarbonImmutable::today($space->timezone);
        $first = $today->startOfMonth();
        $current = $first->format('Y-m');
        $accounts = Account::with('connection')->where('space_id', $space->id)->where('currency', $space->currency)
            ->whereIn('kind', ['cash', 'credit', 'loan', 'mortgage'])->get()->keyBy('id');
        $sources = app(CashBalanceSourceService::class);
        $replaced = $sources->excluded($space, $accounts);
        $start = $first->subYear()->toDateString();
        $through = $today->toDateString();
        $cardPayments = $cardSources = $debtActivity = [];
        $debt = app(DebtActivityService::class);
        $hasCardPurchases = false;
        $activity = $income = $outflows = $categories = $destinations = $observed = [];
        $periods = DB::table('trajectory_transactions')->where('space_id', $space->id)->whereIn('account_id', $accounts->keys())
            ->whereBetween('posted_on', [$start, $through])->where('pending', false)->where('removed', false)
            ->selectRaw('distinct account_id, substr(posted_on,1,7) as period')->get();
        foreach ($periods as $period) {
            $observed[$period->account_id][$period->period] = true;
        }

        foreach ($this->entries($space, $start, $through) as $entry) {
            $accountId = $entry['account_id'];
            $account = $accounts->get($accountId);
            $month = substr($entry['date'], 0, 7);
            if (($accountId !== null && ! $account) || isset($observed[$replaced[$accountId] ?? -1][$month]) || $entry['flow'] === 'duplicate') {
                continue;
            }
            if ($measure = $debt->measure($entry, $account?->kind)) {
                [$metric, $value] = $measure;
                $debtActivity[$month][$metric] = ($debtActivity[$month][$metric] ?? 0) + $value;
            }
            // Liability statements supply charges and lender-side evidence, never new cash receipts.
            if (in_array($account?->kind, ['loan', 'mortgage'], true)) {
                continue;
            }
            $activity[$month] = true;
            $amount = $entry['amount_cents'];
            $flow = ! empty($entry['company_credit_funded']) ? 'loan_draw' : $entry['flow'];
            $key = $entry['category'] ?: 'uncategorized';
            $cash = $account?->kind === 'cash';
            $ownerPay = in_array($flow, ['owner_wages', 'owner_distribution'], true);
            if (($flow === 'income' || ($ownerPay && $space->kind === 'household' && $amount > 0))
                && ! in_array($key, ['gold_and_silver', 'metals_sales', 'asset_sale', 'asset_sales'], true)) {
                $income[$month] = ($income[$month] ?? 0) + $amount;

                continue;
            }
            $cost = in_array($flow, HistoryService::SPENDING, true) || $flow === 'sales_tax_remittance'
                || ($cash && $amount < 0 && ($ownerPay || $flow === 'debt_payment'));
            if ($cash && ($cost || $flow === 'card_payment')) {
                $outflows[$month] = ($outflows[$month] ?? 0) - $amount;
            }
            if ($cash && $flow === 'card_payment') {
                $cardPayments[$month] = ($cardPayments[$month] ?? 0) - $amount;
                $cardSources[$month][$account->name] = ($cardSources[$month][$account->name] ?? 0) - $amount;
            }
            if (! $cost) {
                continue;
            }
            $hasCardPurchases = $hasCardPurchases || $account?->kind === 'credit';
            if ($key === 'uncategorized' && ! in_array($flow, ['expense', 'refund'], true)) {
                $key = $flow;
            }
            $categories[$key][$month] = ($categories[$key][$month] ?? 0) - $amount;
            $destination = $entry['budget_account_name'] ?? $accounts->get($replaced[$accountId] ?? $accountId)?->name ?? 'Shared spending';
            $destinations[$key][$month][$destination] = ($destinations[$key][$month][$destination] ?? 0) - $amount;
        }

        if (! $hasCardPurchases && $cardPayments) {
            $categories['card_payments_without_purchase_history'] = $cardPayments;
            $destinations['card_payments_without_purchase_history'] = $cardSources;
        }

        foreach ($bookedInterest as $month => $amount) {
            $debtActivity[$month]['booked'] = $amount;
        }
        ksort($debtActivity);
        $months = [];
        $priorMonths = [];
        for ($i = 0; $i < 12; $i++) {
            $date = $first->addMonths($i);
            $months[] = $date->format('Y-m');
            $prior = $date->subYear();
            $period = $prior->format('Y-m');
            if (isset($activity[$period]) || $accounts->whereIn('kind', ['cash', 'credit'])->contains(fn ($a) => $a->history_start?->lte($prior) && $a->observed_at?->gte($prior->endOfMonth()->startOfDay()))) {
                $priorMonths[$period] = true;
            }
        }
        $sample = $priorMonths ?: array_intersect_key($activity, [$current => true]);
        $average = static fn ($series) => $sample ? (int) round(array_sum(array_intersect_key($series, $sample)) / count($sample)) : 0;
        $forecast = static function ($series) use ($months, $priorMonths, $average) {
            $monthly = [];
            foreach ($months as $month) {
                $prior = CarbonImmutable::parse($month.'-01')->subYear()->format('Y-m');
                $monthly[$month] = isset($priorMonths[$prior]) ? ($series[$prior] ?? 0) : $average($series);
            }

            return $monthly;
        };
        $interestByMonth = [];
        foreach ($debtActivity as $month => $figures) {
            if (isset($figures['booked']) || isset($figures['interest'])) {
                $interestByMonth[$month] = $figures['booked'] ?? $figures['interest'];
            }
        }
        $interestForecast = $interestByMonth ? $forecast($interestByMonth) : [];
        foreach ($months as $i => $month) {
            $priorMonth = $first->addMonths($i)->subYear()->format('Y-m');
            if (isset($interestByMonth[$priorMonth])) {
                $interestForecast[$month] = $interestByMonth[$priorMonth];
            }
        }
        $catalog = collect(app(AnalysisCategoryService::class)->definitions($space))->keyBy('key');
        $rows = [];
        foreach ($categories as $key => $series) {
            $estimates = array_map(fn ($n) => max(0, $n), $forecast($series));
            $estimates[$current] = max($estimates[$current], $series[$current] ?? 0);
            if (! array_sum($estimates)) {
                continue;
            }
            $weights = [];
            foreach (array_intersect_key(($destinations[$key] ?? []), $sample) ?: ($destinations[$key] ?? []) as $group) {
                foreach ($group as $name => $cents) {
                    $weights[$name] = ($weights[$name] ?? 0) + $cents;
                }
            }
            $rows[$key] = ['label' => $key === 'debt_payment' ? 'Debt payments' : ($catalog->get($key)['label'] ?? ucfirst(str_replace('_', ' ', $key))),
                'average' => $average($series), 'spend' => $estimates, 'accounts' => array_filter($weights, fn ($n) => $n > 0)];
        }
        uasort($rows, fn ($a, $b) => array_sum($b['spend']) <=> array_sum($a['spend']) ?: strcmp($a['label'], $b['label']));
        $expected = $forecast($income);
        $applied = [];
        if ($space->kind === 'business') {
            $budgets = Record::where('space_id', $space->id)->where('kind', 'budget')->where('active', true)->get();
            foreach ($months as $month) {
                $budget = app(CashForecastFunding::class)->selected($space, $budgets, $month);
                if (isset($budget['receipts_cents']) && ($budget['currency'] ?? null) === $space->currency) {
                    $expected[$month] = $budget['receipts_cents'];
                    $applied[] = $month;
                }
            }
        }
        $expected[$current] = max($expected[$current], $income[$current] ?? 0);

        return ['today' => $through, 'months' => $months, 'categories' => $rows, 'income' => $expected, 'cash_cost' => $forecast($outflows),
            'interest_forecast' => $interestForecast, 'debt_activity' => $debtActivity, 'booked_interest' => $bookedInterest, 'received' => $income[$current] ?? 0, 'paid' => $outflows[$current] ?? 0,
            'opening' => $sources->currentCash($space, $accounts), 'applied' => $applied, 'count' => count($priorMonths), 'evidence' => count($activity),
            'currency' => $space->currency];
    }

    private function entries(Space $space, string $start, string $through): iterable
    {
        $posted = DB::table('trajectory_transactions as t')
            ->join('trajectory_accounts as bank', 'bank.id', '=', 't.account_id')
            ->where('bank.currency', $space->currency)->where('t.pending', false)->where('t.removed', false)
            ->whereBetween('t.posted_on', [$start, $through]);

        // Earlier imports can predate workspace allocations. Never fall back to the gross amount on a split.
        $legacy = (clone $posted)->where('t.space_id', $space->id)->whereNotExists(fn ($q) => $q
            ->selectRaw('1')->from('trajectory_allocations as a')->whereColumn('a.transaction_id', 't.id'))
            ->select('t.id', 't.posted_on as date', 't.account_id', 't.category', 't.flow', 't.amount_cents', 't.merchant', 'bank.kind as account_kind');
        foreach ($legacy->lazyById(500, 't.id', 'id') as $row) {
            $entry = (array) $row;
            $entry['merchant'] = in_array($row->account_kind, ['loan', 'mortgage'], true) && $row->flow === 'transfer' && $row->amount_cents > 0 ? decrypt($row->merchant, false) : '';
            yield $entry;
        }
        $ids = $posted->join('trajectory_allocations as a', 'a.transaction_id', '=', 't.id')
            ->where('a.space_id', $space->id)->select('t.id')->distinct()->lazyById(500, 't.id', 'id');
        foreach ($ids->chunk(500) as $chunk) {
            $entries = app(LedgerService::class)->entries($space, ids: $chunk->pluck('id')->all());
            yield from app(AttributionService::class)->expandEntries($space, $entries);
        }
    }

    public function project(array $history, int $growth, array $shares): array
    {
        $income = [];
        $cash = $history['opening'];
        $closing = [];
        foreach ($history['months'] as $i => $month) {
            $received = $i === 0 ? $history['received'] : 0;
            $paid = $i === 0 ? $history['paid'] : 0;
            $remaining = max(0, $history['income'][$month] - $received);
            $income[$month] = $received + (int) round($remaining * (1 + $growth / 10000));
            if ($cash !== null) {
                $cash += $income[$month] - $received - max(0, $history['cash_cost'][$month] - $paid);
            }
            $closing[$month] = $cash;
        }
        $annual = array_sum($income);
        $totalCost = array_sum(array_map(fn ($row) => array_sum($row['spend']), $history['categories']));
        $rows = $history['categories'];
        $shares = array_intersect_key($shares, $rows);
        $availableShare = max(0, 10000 - array_sum($shares));
        $autoCost = array_sum(array_map(fn ($row) => array_sum($row['spend']), array_diff_key($rows, $shares)));
        $targets = $accountFunding = [];
        foreach ($rows as $key => &$row) {
            $cost = array_sum($row['spend']);
            $row['needed'] = $annual > 0 ? (int) ceil($cost * 10000 / $annual) : null;
            $row['share'] = $shares[$key] ?? ($annual > 0 && $autoCost > 0
                ? (int) floor(min($cost * 10000 / $annual, $cost / $autoCost * $availableShare)) : 0);
            foreach ($income as $month => $amount) {
                $funded = (int) floor(max(0, $amount) * $row['share'] / 10000);
                $targets[$month][$key] = $funded;
                $row['funded'][$month] = $funded;
                $left = $funded;
                $weight = array_sum($row['accounts']);
                foreach ($row['accounts'] as $account => $value) {
                    $part = (int) round($left * $value / $weight);
                    $accountFunding[$account][$month] = ($accountFunding[$account][$month] ?? 0) + $part;
                    $left -= $part;
                    $weight -= $value;
                }
            }
        }
        unset($row);

        return compact('rows', 'income', 'closing', 'targets', 'accountFunding', 'totalCost', 'annual');
    }
}
