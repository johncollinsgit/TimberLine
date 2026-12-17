<?php

namespace App\Services\Trajectory;

use App\Models\IntegrationConnection;
use App\Models\Trajectory\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class PlannerInterestReport
{
    /** Monthly expense accounts only. A missing or incomplete accounting month falls back to bank evidence. */
    public function months(Space $space, User $viewer): array
    {
        if (! ProfitLossRefreshService::available($space)) {
            return [];
        }
        $connections = IntegrationConnection::query()->forTenantId($space->tenant_id)->where('provider', 'quickbooks')
            ->where('status', IntegrationConnection::STATUS_CONNECTED)->get();
        if ($connections->count() !== 1) {
            return [];
        }
        $connection = $connections->first();
        $month = CarbonImmutable::today($space->timezone)->format('Y-m');
        $key = 'trajectory-booked-interest:'.hash('sha256', json_encode([$space->id, $viewer->id, $connection->id,
            $connection->external_account_id, data_get($connection->metadata, 'realm_id'), $space->currency, $month]));
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }
        try {
            $report = app(ProfitLossRefreshService::class)->forecast($viewer, $space, $month, 'accrual');
            $result = $this->interest($report['months']);
            Cache::put($key, $result, now()->addHours(6));

            return $result;
        } catch (\Exception $exception) {
            report($exception);
            Cache::put($key, [], now()->addMinutes(5));

            return [];
        }
    }

    public function period(Space $space, ?User $viewer, string $from, string $through): array
    {
        $start = CarbonImmutable::parse($from, $space->timezone);
        $end = CarbonImmutable::parse($through, $space->timezone);
        $current = CarbonImmutable::today($space->timezone)->startOfMonth();
        if (! $viewer || $space->kind !== 'business' || $start->day !== 1 || $end->day !== $end->daysInMonth
            || $start->lt($current->subYear()) || $end->gte($current) || $end->lt($start)) {
            return [];
        }
        $months = $this->months($space, $viewer);
        $amount = 0;
        for ($date = $start; $date->lte($end); $date = $date->addMonth()) {
            $key = $date->format('Y-m');
            if (! array_key_exists($key, $months)) {
                return [];
            }
            $amount += $months[$key];
        }

        return ['booked' => $amount];
    }

    public function interest(array $months): array
    {
        $result = [];
        $completeMonths = [];
        foreach ($months as $month) {
            if ($month['incomplete']) {
                continue;
            }
            if ($month['expenses']) {
                $completeMonths[$month['month']] = 0;
            }
            foreach ($month['expenses'] as $line) {
                $path = explode(' / ', $line['label']);
                if (preg_match('/^(?:\d+[\s:-]+)?(?:interest(?: expense| paid)?|loan interest|credit card interest)$/iD', trim(end($path)))) {
                    $key = $month['month'];
                    $result[$key] = ($result[$key] ?? 0) + $line['cents'];
                }
            }
        }

        // A reconciled month can omit a zero line for an interest account present elsewhere in the report.
        return $result ? array_replace($completeMonths, $result) : [];
    }
}
