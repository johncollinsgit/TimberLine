<?php

namespace App\Services\Trajectory;

use App\Services\FieldService\QuickBooksReportingSnapshotService;
use Carbon\CarbonImmutable;

class CashForecastProfitLoss
{
    public function __construct(private QuickBooksReportingSnapshotService $reports) {}

    public function preview(array $payload, string $from, string $through, string $basis, string $currency): array
    {
        $header = $payload['Header'] ?? [];
        abort_unless(($header['ReportName'] ?? null) === 'ProfitAndLoss' && ($header['SummarizeColumnsBy'] ?? null) === 'Month'
            && ($header['StartPeriod'] ?? null) === $from && ($header['EndPeriod'] ?? null) === $through
            && ($header['Currency'] ?? null) === $currency && strtolower($header['ReportBasis'] ?? '') === $basis,
            422, 'QuickBooks returned a different report, period, currency or accounting basis.');
        $options = array_column($header['Option'] ?? [], 'Value', 'Name');
        abort_if(strtolower((string) ($options['NoReportData'] ?? '')) === 'true', 422, 'QuickBooks has no P&L activity for this period.');
        $columns = data_get($payload, 'Columns.Column', []);
        abort_unless(data_get($columns, '0.ColType') === 'Account', 422, 'Expected QuickBooks account columns.');
        $periods = [];
        for ($date = CarbonImmutable::parse($from); $date->toDateString() <= $through; $date = $date->addMonth()) {
            $periods[$date->toDateString()] = $date->endOfMonth()->toDateString();
        }
        $months = [];
        foreach (array_slice($columns, 1, null, true) as $column => $definition) {
            $meta = array_column($definition['MetaData'] ?? [], 'Value', 'Name');
            $start = $meta['StartDate'] ?? '';
            $end = $meta['EndDate'] ?? '';
            if (strtolower($meta['ColKey'] ?? '') === 'total' || strtolower($definition['ColTitle'] ?? '') === 'total' || ($start === $from && $end === $through)) {
                continue;
            }
            abort_unless(($definition['ColType'] ?? null) === 'Money' && isset($periods[$start]) && $periods[$start] === $end && ! isset($months[$start]), 422, 'QuickBooks returned an unrecognized or duplicate month.');
            $sections = $this->reports->accountSections($payload, $column);
            $month = ['month' => substr($start, 0, 7), 'income' => null, 'bookCogs' => null, 'expenses' => [], 'incomplete' => []];
            foreach ($sections as $section) {
                $group = $section['group'];
                if ($group === 'Income' || $group === 'COGS') {
                    $month[$group === 'Income' ? 'income' : 'bookCogs'] = $this->cents($section['amount']);
                }
                if (in_array($group, ['Expenses', 'OtherExpenses'], true)) {
                    $lines = [];
                    $this->expenseLines($section['children'], $group, $lines);
                    if ($section['amount'] !== null && array_sum(array_column($lines, 'cents')) === $this->cents($section['amount'])) {
                        array_push($month['expenses'], ...$lines);
                    } else {
                        $month['incomplete'][] = $section['label'] ?: $group;
                    }
                }
            }
            $months[$start] = $month;
        }
        abort_if(! $months, 422, 'QuickBooks returned no identifiable calendar months.');
        ksort($months);

        return ['from' => $from, 'through' => $through, 'basis' => $basis, 'currency' => $currency, 'months' => array_values($months)];
    }

    private function expenseLines(array $nodes, string $path, array &$lines): void
    {
        foreach ($nodes as $node) {
            $label = $node['label'];
            $name = $path.' / '.$label;
            if ($node['children']) {
                $this->expenseLines($node['children'], $name, $lines);
            } elseif ($label !== '' && $node['amount'] !== null) {
                $lines[] = ['key' => hash('sha256', $node['id'] ?? $name), 'label' => $name, 'cents' => $this->cents($node['amount'])];
            }
        }
    }

    private function cents(?float $amount): ?int
    {
        return $amount === null ? null : (int) round($amount * 100);
    }
}
