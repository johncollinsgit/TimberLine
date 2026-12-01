<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\CashForecast;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Allocations fund accounts. They never count as additional expenses, income, or bank transfers. */
class CashForecastFunding
{
    public function context(Space $space): string
    {
        $versions = Record::where('space_id', $space->id)->where('kind', 'budget')->where('active', true)
            ->orderBy('id')->pluck('version', 'id');

        return hash('sha256', json_encode([$space->id, $versions], JSON_THROW_ON_ERROR));
    }

    public function selected(Space $space, Collection $records, string $month): ?array
    {
        if ($space->kind !== 'business') {
            return null;
        }
        foreach ($records as $record) {
            if ((int) $record->space_id !== (int) $space->id || $record->kind !== 'budget' || ! $record->active) {
                continue;
            }
            $data = $record->data;
            if (($data['purpose'] ?? null) === 'cash_funding' && ($data['effective_on'] ?? null) === $month.'-01') {
                return ['record_id' => $record->id, ...$data];
            }
        }

        return null;
    }

    /** Called inside the locked space transaction. One native budget target per month; reapplying changes no bank data. */
    public function apply(Space $space, CashForecast $forecast): array
    {
        $records = Record::where('space_id', $space->id)->where('kind', 'budget')->where('active', true)->get()
            ->filter(fn (Record $record) => ($record->data['purpose'] ?? null) === 'cash_funding')
            ->keyBy(fn (Record $record) => $record->data['effective_on']);
        $inputs = $forecast->inputs;
        $accounts = collect($inputs['accounts']);
        $income = $accounts->firstWhere('role', 'income');
        $destinations = $accounts->where('role', '!=', 'income')->values();
        $opening = $this->cents($income['opening']);
        $floor = $this->cents($income['floor'] ?? 0);
        $ids = [];
        foreach ($inputs['months'] as $month) {
            $from = $month['month'].'-01';
            $receipts = $this->cents($month['receipts']);
            $posted = $this->cents($month['alreadyReceived'] ?? 0);
            $available = $opening + $receipts - $posted;
            $sweep = max(0, $available - $floor);
            $opening = $available - $sweep;
            $cashCogs = isset($inputs['cashCogsRate'])
                ? max(0, $this->percentage($receipts, $inputs['cashCogsRate']) - $this->cents($month['cogsPaid'] ?? 0))
                : $this->cents($month['cogs'] ?? 0);
            $bookCogs = isset($inputs['bookCogsRate']) ? $this->percentage($receipts, $inputs['bookCogsRate'])
                : (isset($month['bookCogs']) ? $this->cents($month['bookCogs']) : null);
            $data = ['purpose' => 'cash_funding', 'category' => 'cash_funding', 'reviewed' => true, 'month_only' => true,
                'effective_on' => $from, 'ends_on' => CarbonImmutable::parse($from)->endOfMonth()->toDateString(),
                'scenario_id' => $forecast->id, 'scenario_version' => $forecast->version, 'scenario_name' => $forecast->name,
                'currency' => $space->currency, 'basis' => 'remaining_settled_receipts_above_income_floor',
                'receipts_cents' => $receipts, 'already_received_cents' => $posted, 'monthly_cents' => $sweep,
                'cogs_cents' => $cashCogs, 'book_cogs_cents' => $bookCogs,
                'accounts' => $this->allocate($destinations, $sweep, $month)];
            $record = $records->get($from);
            if (! $record) {
                $record = Record::create(['space_id' => $space->id, 'kind' => 'budget', 'name' => 'Cash funding '.$month['month'], 'data' => $data, 'active' => true, 'version' => 1]);
            } elseif ($record->data !== $data) {
                $record->update(['data' => $data, 'version' => $record->version + 1]);
            }
            $ids[$month['month']] = $record->id;
        }

        return $ids;
    }

    /** Assign whole cents by largest remainder; ties follow the saved account order. */
    private function allocate(Collection $destinations, int $sweep, array $month): array
    {
        $rows = [];
        $remainders = [];
        $remaining = $sweep;
        foreach ($destinations as $index => $account) {
            $bps = $this->cents($account['allocation']);
            $numerator = $sweep * $bps;
            $amount = intdiv($numerator, 10000);
            $remaining -= $amount;
            $remainders[$index] = $numerator % 10000;
            $rows[$index] = ['id' => $account['id'], 'name' => $account['name'], 'role' => $account['role'],
                'account_id' => isset($account['sourceAccountId']) ? (int) $account['sourceAccountId'] : null,
                'rate_bps' => $bps, 'allocation_cents' => $amount, 'planned_spending_cents' => $this->cents($month['spending'][$account['id']] ?? 0)];
        }
        arsort($remainders, SORT_NUMERIC);
        foreach (array_slice(array_keys($remainders), 0, $remaining) as $index) {
            $rows[$index]['allocation_cents']++;
        }

        return $rows;
    }

    private function percentage(int $cents, int|float $rate): int
    {
        return intdiv($cents * $this->cents($rate) + 5000, 10000);
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
