<?php

namespace App\Services\Trajectory;

use App\Models\IntegrationConnection;
use App\Models\QuickBooksReportingSnapshot;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class RunwayRevenueService
{
    public function history(Space $business, CarbonImmutable $today, string $basis, array $import = []): Collection
    {
        $connections = IntegrationConnection::query()->forTenantId($business->tenant_id)->where('provider', 'quickbooks')->pluck('id');
        $reports = QuickBooksReportingSnapshot::query()->forTenantId($business->tenant_id)
            ->whereIn('integration_connection_id', $connections)
            ->where('period_start', '>=', $today->startOfYear()->subYears(4)->toDateString())
            ->where('period_end', '<=', $today->toDateString())
            ->orderByDesc('observed_at')->orderByDesc('id')->get();

        $savedConnection = ($import['basis'] ?? null) === $basis && ($import['business_space_id'] ?? null) === $business->id
            && $connections->containsStrict($import['connection'] ?? null) ? $import['connection'] : null;
        $saved = $savedConnection ? collect($import['rows']) : collect();

        return $reports->map(function ($report) use ($business, $basis) {
            $header = $report->metrics['source_report'] ?? [];
            $start = $report->period_start->toDateString();
            $end = $report->period_end->toDateString();
            $income = $report->metrics['total_income'] ?? null;
            if ($report->period_start->day !== 1 || ! $report->period_start->isSameMonth($report->period_end)
                || ($header['ReportName'] ?? null) !== 'ProfitAndLoss'
                || ($header['Currency'] ?? null) !== $business->currency
                || ($header['StartPeriod'] ?? null) !== $start || ($header['EndPeriod'] ?? null) !== $end
                || ($header['SummarizeColumnsBy'] ?? 'Total') !== 'Total'
                || strtolower($header['ReportBasis'] ?? '') !== $basis
                || strtolower($report->metrics['accounting_method'] ?? $basis) !== $basis
                || ! is_numeric($income) || ! is_finite((float) $income)) {
                return null;
            }

            return ['connection' => $report->integration_connection_id, 'start' => $start, 'end' => $end,
                'amount_cents' => Money::cents($income)];
        })->filter()->concat($saved)->pipe(function (Collection $rows) use ($savedConnection) {
            // Avoid combining companies or changing report connections in the middle of a forecast.
            $connection = $savedConnection ?? $rows->sortByDesc('end')->first()['connection'] ?? null;

            return $rows->where('connection', $connection)->unique(fn ($row) => $row['start'].'/'.$row['end'])->values();
        });
    }

    public function month(CarbonImmutable $month, CarbonImmutable $today, Collection $reports): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->toDateString();
        $actual = $reports->where('start', $start->toDateString())->sortByDesc('end')->first();
        if ($actual && $actual['end'] === $end) {
            return ['amount_cents' => $actual['amount_cents'], 'actual_through' => $end, 'status' => 'recorded'];
        }

        $history = $reports->filter(function (array $row) use ($start, $today) {
            $date = CarbonImmutable::parse($row['start'], $today->timezone);

            return $date->month === $start->month && $date->year < $start->year
                && $row['end'] === $date->endOfMonth()->toDateString();
        })->sortByDesc('start')->take(3)->values();
        if ($history->isEmpty() || ($start->endOfMonth()->lt($today->startOfMonth()) && ! $actual)) {
            return ['amount_cents' => null, 'actual_through' => $actual['end'] ?? null, 'status' => 'unavailable'];
        }

        $trend = $this->trend($today, $reports);
        if (! $actual) {
            $baseline = Money::ratio((int) $history->sum('amount_cents'), 1, $history->count());

            return ['amount_cents' => Money::ratio($baseline, $trend, 10000), 'actual_through' => null, 'status' => 'estimated'];
        }

        $lastDay = CarbonImmutable::parse($actual['end'], $today->timezone)->day;
        $remainders = $history->map(function (array $row) use ($lastDay, $reports, $today) {
            $priorMonth = CarbonImmutable::parse($row['start'], $today->timezone);
            $matchingEnd = $priorMonth->addDays(min($lastDay, $priorMonth->daysInMonth) - 1)->toDateString();
            $matching = $reports->first(fn ($p) => $p['start'] === $row['start'] && $p['end'] === $matchingEnd);

            return $matching === null ? null : $row['amount_cents'] - $matching['amount_cents'];
        })->filter(fn ($amount) => $amount !== null);
        $estimate = $remainders->isNotEmpty()
            ? Money::ratio((int) $remainders->sum(), $trend, $remainders->count() * 10000)
            : Money::ratio((int) $history->sum('amount_cents'), ($start->daysInMonth - $lastDay) * $trend, $history->count() * $start->daysInMonth * 10000);

        return ['amount_cents' => $actual['amount_cents'] + $estimate, 'actual_through' => $actual['end'],
            'status' => $remainders->isEmpty() ? 'partial' : 'estimated'];
    }

    private function trend(CarbonImmutable $today, Collection $reports): int
    {
        $current = $prior = 0;
        for ($i = 0; $i < 4; $i++) {
            $month = $today->startOfMonth()->subMonths($i);
            $latest = $reports->where('start', $month->toDateString())->sortByDesc('end')->first();
            if (! $latest || $latest['amount_cents'] < 0) {
                continue;
            }
            $previous = $month->subYearNoOverflow();
            $through = CarbonImmutable::parse($latest['end'], $today->timezone);
            $previousEnd = $through->day === $month->daysInMonth ? $previous->endOfMonth() : $through->subYearNoOverflow();
            $comparison = $reports->first(fn ($row) => $row['start'] === $previous->toDateString() && $row['end'] === $previousEnd->toDateString());
            if ($comparison && $comparison['amount_cents'] > 0) {
                $current += $latest['amount_cents'];
                $prior += $comparison['amount_cents'];
            }
        }

        return $prior > 0 ? max(5000, min(20000, Money::ratio($current, 10000, $prior))) : 10000;
    }
}
