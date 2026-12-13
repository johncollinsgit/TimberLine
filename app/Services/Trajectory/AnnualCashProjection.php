<?php

namespace App\Services\Trajectory;

/** Project monthly cash in cents. Shares use basis points, with unassigned income retained where received. */
class AnnualCashProjection
{
    public function calculate(array $accounts, array $months, array $scenario): array
    {
        $scenario += ['growth' => 0, 'split' => false, 'shares' => []];
        $states = [];
        foreach ($accounts as $a) {
            $states[$a['id']] = ['cash' => $a['balance'], 'baseline' => $a['balance'], 'budget' => $a['balance'],
                'before_income' => $a['balance'], 'required' => 0, 'binding' => null, 'first_gap' => null, 'peak_gap' => 0, 'incomplete' => false, 'no_receipts' => false];
        }
        $cumulative = 0;
        $targets = [];
        foreach ($months as $month) {
            $income = [];
            foreach ($accounts as $a) {
                $amount = $a['rows']['income'][$month]['remaining'];
                $income[$a['id']] = $amount === null ? null : (int) round(max(0, $amount) * (1 + $scenario['growth'] / 10000));
            }
            $pool = in_array(null, $income, true) ? null : array_sum($income);
            $cumulative = $pool === null || $cumulative === null ? null : $cumulative + $pool;
            $funding = $income;
            if ($scenario['split']) {
                if ($pool === null) {
                    $funding = array_fill_keys(array_keys($income), null);
                } else {
                    $shares = array_intersect_key($scenario['shares'], $income);
                    $allocated = (int) round($pool * array_sum($shares) / 10000);
                    $assigned = $this->divide($allocated, $shares);
                    $retained = $this->divide($pool - $allocated, $income);
                    foreach ($income as $id => $amount) {
                        $funding[$id] = ($assigned[$id] ?? 0) + $retained[$id];
                    }
                }
            }
            foreach ($accounts as &$a) {
                $id = $a['id'];
                $s = &$states[$id];
                $receipts = $a['rows']['income'][$month];
                $a['income'][$month] = $income[$id] === null ? null : $receipts['actual'] + $income[$id] + min(0, $receipts['remaining']);
                $a['funding'][$month] = $funding[$id];
                $needs = [];
                foreach ($a['rows'] as $key => $cells) {
                    if (str_starts_with($key, 'cost/')) {
                        $needs[$key] = $cells[$month]['remaining'];
                    }
                }
                $cost = in_array(null, $needs, true) ? null : array_sum($needs);
                $transfer = $a['rows']['transfer'][$month]['remaining'];
                $other = $a['rows']['movement'][$month]['remaining'];
                $reverse = $receipts['remaining'] === null ? null : min(0, $receipts['remaining']);
                $pre = $this->total([$s['before_income'], $other, $reverse, $cost === null ? null : -$cost]);
                $s['before_income'] = $pre;
                if ($pre === null || $cumulative === null) {
                    $s['incomplete'] = true;
                } elseif ($pre < 0 && $cumulative === 0) {
                    $s['no_receipts'] = true;
                    $s['binding'] ??= $month;
                } elseif ($pre < 0) {
                    $required = (int) ceil(-$pre * 10000 / $cumulative);
                    if ($required > $s['required']) {
                        $s['required'] = $required;
                        $s['binding'] = $month;
                    }
                }
                $flows = $this->total([$funding[$id], $other, $reverse, $scenario['split'] ? 0 : $transfer]);
                $s['cash'] = $this->total([$s['cash'], $flows, $cost === null ? null : -$cost]);
                $s['baseline'] = $this->total([$s['baseline'], $receipts['remaining'], $transfer, $other, $cost === null ? null : -$cost]);
                $a['closing'][$month] = $s['cash'];
                $a['delta'][$month] = $s['cash'] === null || $s['baseline'] === null ? null : $s['cash'] - $s['baseline'];
                if ($s['cash'] !== null && $s['cash'] < 0) {
                    $s['first_gap'] ??= $month;
                    $s['peak_gap'] = max($s['peak_gap'], -$s['cash']);
                }
                $positive = array_map(fn ($n) => max(0, $n ?? 0), $needs);
                $cash = $this->total([$s['budget'], $flows, $cost === null ? null : array_sum($positive) - $cost]);
                $spend = $cash === null ? null : min(array_sum($positive), max(0, $cash));
                $s['budget'] = $cash === null ? null : $cash - $spend;
                $allowed = $spend === null ? [] : $this->divide($spend, $positive);
                foreach ($needs as $key => $n) {
                    $cell = &$a['rows'][$key][$month];
                    $cell['gap'] = $spend === null ? null : $positive[$key] - $allowed[$key];
                    $cell['budget'] = $spend === null ? null : max(0, $cell['actual'] + $allowed[$key]);
                    $targets[$month][$id]['name'] = $a['name'];
                    $targets[$month][$id]['targets'][substr($key, 5)] = $cell['budget'];
                    unset($cell);
                }
                unset($s);
            }
            unset($a);
        }

        return ['accounts' => $accounts, 'scenario' => $scenario, 'recommendation' => $states, 'targets' => $targets];
    }

    private function total(array $terms): ?int
    {
        return in_array(null, $terms, true) ? null : array_sum($terms);
    }

    private function divide(int $cents, array $weights): array
    {
        $left = array_sum($weights);
        $result = [];
        foreach ($weights as $key => $weight) {
            $share = $left > 0 ? (int) round($cents * ($weight / $left)) : 0;
            $result[$key] = $share;
            $left -= $weight;
            $cents -= $share;
        }

        return $result;
    }
}
