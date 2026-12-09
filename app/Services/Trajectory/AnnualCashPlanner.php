<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AnnualCashPlanner
{
    public function sheet(Space $space, array $edits): array
    {
        $today = CarbonImmutable::today($space->timezone);
        $first = $today->startOfMonth();
        $months = array_map(fn ($i) => $first->addMonths($i)->format('Y-m'), range(0, 11));
        $accounts = Account::with('connection')->where('space_id', $space->id)->where('kind', 'cash')->orderBy('name')->get();
        $excluded = app(CashBalanceSourceService::class)->excluded($space, $accounts);
        $eligible = $accounts->where('currency', $space->currency);
        $history = DB::table('trajectory_transactions')->where('space_id', $space->id)->whereIn('account_id', $eligible->modelKeys())
            ->where('pending', false)->where('removed', false)->whereBetween('posted_on', [$first->subYear()->toDateString(), $today->toDateString()])
            ->selectRaw('account_id, substr(posted_on,1,7) as period, flow, category, reviewed, sum(amount_cents) as amount')
            ->groupByRaw('account_id, substr(posted_on,1,7), flow, category, reviewed')->get();
        $values = [];
        $unreviewed = [];
        $sourceMonths = [];
        foreach ($history as $entry) {
            $sourceMonths[$entry->account_id][$entry->period] = true;
        }
        foreach ($history as $entry) {
            $id = $excluded[$entry->account_id] ?? $entry->account_id;
            if (isset($excluded[$entry->account_id], $sourceMonths[$id][$entry->period])) {
                // The same cash can appear on a replaced account and its connected feed.
                $unreviewed[$id][$entry->period] = true;

                continue;
            }
            if (! $entry->reviewed) {
                $unreviewed[$id][$entry->period] = true;

                continue;
            }
            if ($entry->flow === 'duplicate') {
                continue;
            }
            $flow = $entry->flow;
            $amount = (int) $entry->amount;
            $key = match (true) {
                $flow === 'income' && ! in_array($entry->category, ['gold_and_silver', 'metals_sales', 'asset_sale', 'asset_sales'], true) => 'income',
                in_array($flow, ['owner_wages', 'owner_distribution'], true) && $space->kind === 'household' && $amount > 0 => 'income',
                in_array($flow, ['expense', 'refund'], true) => 'cost/'.($entry->category ?: 'uncategorized'),
                in_array($flow, ['card_payment', 'debt_payment', 'sales_tax_remittance', 'owner_wages', 'owner_distribution'], true) && $amount < 0 => 'cost/'.$flow,
                default => 'movement',
            };
            $values[$id][$key][$entry->period] = ($values[$id][$key][$entry->period] ?? 0) + ($this->cost($key) ? -$amount : $amount);
        }
        $sheets = [];
        $published = [];
        $valid = [];
        foreach ($eligible as $account) {
            if (isset($excluded[$account->id])) {
                continue;
            }
            $id = $account->id;
            $savedKeys = [];
            foreach (array_intersect_key($edits, array_flip($months)) as $overrides) {
                foreach (array_keys($overrides) as $field) {
                    if (str_starts_with($field, $id.'|cost/')) {
                        $savedKeys[] = substr($field, strlen($id.'|'));
                    }
                }
            }
            $keys = array_unique(['income', 'movement', ...array_keys($values[$id] ?? []), ...$savedKeys, 'cost/other']);
            sort($keys);
            $rows = [];
            $closing = $account->balance_cents;
            $budgetClosing = $closing;
            $ends = [];
            $partial = [];
            foreach ($months as $i => $month) {
                $prior = $first->addMonths($i)->subYear();
                $source = $prior->format('Y-m');
                $complete = empty($unreviewed[$id][$source]) && app(BudgetEnvelopeService::class)->historyCovers(collect([$account]), $prior, $prior->endOfMonth());
                $partial[$month] = ! $complete;
                $available = $closing;
                $budgetAvailable = $budgetClosing;
                $needs = [];
                foreach ($keys as $key) {
                    $field = $id.'|'.$key;
                    $valid[$field] = true;
                    $base = $values[$id][$key][$source] ?? ($complete || $key === 'movement' || $key === 'cost/other' ? 0 : null);
                    $actual = $i === 0 ? ($values[$id][$key][$month] ?? 0) : 0;
                    $expected = $edits[$month][$field] ?? $base;
                    // Net refunds can produce negative historical costs. Carry the signed evidence into the projection.
                    $remaining = $expected === null ? null : ($expected >= 0 ? max(0, $expected - $actual) : min(0, $expected - $actual));
                    $rows[$key][$month] = ['history' => $base, 'actual' => $actual, 'expected' => $expected, 'edited' => isset($edits[$month][$field])];
                    if ($this->cost($key)) {
                        $needs[$key] = $remaining;
                    } else {
                        $available = $available === null || $remaining === null ? null : $available + $remaining;
                        $budgetAvailable = $budgetAvailable === null || $remaining === null ? null : $budgetAvailable + $remaining;
                    }
                }
                $known = $available !== null && ! in_array(null, $needs, true);
                $closing = $known ? $available - array_sum($needs) : null;
                $ends[$month] = $closing;
                $total = array_sum(array_map(fn ($n) => max(0, $n ?? 0), $needs));
                $afterRefunds = $known ? $budgetAvailable + array_sum(array_map(fn ($n) => max(0, -$n), $needs)) : null;
                $pool = $known ? min($total, max(0, $afterRefunds)) : null;
                $budgetClosing = $known ? $afterRefunds - $pool : null;
                $left = $total;
                foreach ($needs as $key => $need) {
                    $positive = max(0, $need ?? 0);
                    $share = $known ? ($left > 0 ? (int) round($pool * ($positive / $left)) : 0) : null;
                    if ($known) {
                        $pool -= $share;
                    }
                    $left -= $positive;
                    $rows[$key][$month]['gap'] = $known ? $positive - $share : null;
                    $target = $known ? max(0, $share + ($i === 0 ? $rows[$key][$month]['actual'] : 0)) : null;
                    $rows[$key][$month]['budget'] = $target;
                    $published[$month][$id]['name'] = $account->name;
                    $published[$month][$id]['targets'][substr($key, 5)] = $target;
                }
            }
            $sheets[] = ['id' => $id, 'name' => $account->name, 'balance' => $account->balance_cents, 'observed' => $account->observed_at?->toIso8601String(),
                'rows' => $rows, 'closing' => $ends, 'partial' => $partial];
        }

        $summary = [];
        foreach ($months as $month) {
            $totals = ['income' => [], 'costs' => [], 'closing' => [], 'gap' => []];
            foreach ($sheets as $account) {
                $totals['closing'][] = $account['closing'][$month];
                $totals['income'][] = $account['rows']['income'][$month]['expected'];
                foreach ($account['rows'] as $key => $cells) {
                    if ($this->cost($key)) {
                        $totals['costs'][] = $cells[$month]['expected'];
                        $totals['gap'][] = $cells[$month]['gap'];
                    }
                }
            }
            foreach ($totals as $key => $amounts) {
                $summary[$key][$month] = $amounts && ! in_array(null, $amounts, true) ? array_sum($amounts) : null;
            }
        }

        return ['months' => $months, 'accounts' => $sheets, 'summary' => $summary, 'targets' => $published, 'fields' => $valid,
            'currency' => $space->currency, 'excluded_currency' => $accounts->count() - $eligible->count(), 'today' => $today->toDateString()];
    }

    private function cost(string $key): bool
    {
        return str_starts_with($key, 'cost/');
    }
}
