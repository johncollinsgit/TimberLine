<?php

use App\Services\Trajectory\AnnualCashProjection;

test('a lower seasonal income and changed split cover the tightest month without counting historical transfers twice', function () {
    $months = ['2027-01', '2027-02'];
    $row = fn (int $amount) => array_fill_keys($months, ['remaining' => $amount, 'actual' => 0, 'expected' => $amount]);
    $accounts = [
        ['id' => 1, 'name' => 'Income', 'balance' => 0, 'rows' => ['income' => $row(10000), 'transfer' => $row(-3000), 'movement' => $row(0), 'cost/other' => $row(0)]],
        ['id' => 2, 'name' => 'Payroll', 'balance' => 1000, 'rows' => ['income' => $row(0), 'transfer' => $row(3000), 'movement' => $row(0), 'cost/payroll' => $row(5000)]],
    ];
    $engine = new AnnualCashProjection;
    $base = $engine->calculate($accounts, $months, []);
    expect($base['accounts'][1]['closing'])->toBe(['2027-01' => -1000, '2027-02' => -3000])
        ->and($base['recommendation'][2]['required'])->toBe(4500);
    $changed = $engine->calculate($accounts, $months, ['growth' => -1000, 'split' => true, 'shares' => [2 => 5000]]);
    expect($changed['accounts'][1]['closing'])->toBe(['2027-01' => 500, '2027-02' => 0])
        ->and($changed['accounts'][1]['delta']['2027-02'])->toBe(3000)
        ->and($changed['recommendation'][2]['binding'])->toBe('2027-02')
        ->and($changed['recommendation'][2]['required'])->toBe(5000)
        ->and($changed['accounts'][0]['funding']['2027-01'])->toBe(4500)
        ->and($changed['accounts'][1]['funding']['2027-01'])->toBe(4500);
});
