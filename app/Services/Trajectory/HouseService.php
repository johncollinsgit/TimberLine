<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class HouseService
{
    public function build(Space $space, ?int $accountId = null): array
    {
        abort_unless($space->kind === 'household', 404);
        $today = CarbonImmutable::now($space->timezone)->startOfDay();
        $on = $today->toDateString();
        $accounts = Account::where('space_id', $space->id)->get()->keyBy('id');
        abort_if($accountId !== null && ! $accounts->has($accountId), 404);
        $records = Record::where('space_id', $space->id)->where('active', true)
            ->whereIn('kind', ['asset', 'debt', 'debt_balance_observation'])->orderBy('id')->get();
        app(HouseholdDebtPlanService::class)->applyBalanceEvidence($accounts, $records, $today);
        $properties = $records->where('kind', 'asset')->filter(fn ($record) => ($record->data['asset_type'] ?? null) === 'property')->keyBy('id');
        $terms = $records->where('kind', 'debt');
        $linkedAccounts = $terms->map(fn ($r) => $r->data['account_id'] ?? null)->filter()->countBy();
        $liens = collect();
        $unassigned = [];
        foreach ($terms as $debt) {
            $data = $debt->data;
            $id = $data['account_id'] ?? null;
            if ($accountId !== null && $id !== $accountId) {
                continue;
            }
            $account = $accounts->get($id);
            $propertyId = $data['secured_property_id'] ?? null;
            $explicit = $properties->has($propertyId) && in_array($data['home_lien_type'] ?? null, ['mortgage', 'heloc', 'other_lien'], true);
            if (! $explicit && ! $propertyId && ($data['kind'] ?? null) !== 'mortgage' && ! $this->mentionsHousing($debt->name.' '.$account?->name)) {
                continue;
            }
            $ambiguous = $id !== null && ($linkedAccounts->get($id, 0) > 1 || ! $account);
            $row = $this->loan($debt, $account, $on, $space->currency, $ambiguous);
            if ($explicit) {
                $liens->push([...$row, 'property_id' => $propertyId]);
            } else {
                $unassigned[] = $row;
            }
        }
        // Some accounts have a dated lender balance before the owner has entered loan terms.
        foreach ($accounts->whereIn('kind', ['credit', 'loan']) as $account) {
            if (($accountId === null || $account->id === $accountId) && ! $linkedAccounts->has($account->id) && $this->mentionsHousing($account->name)) {
                $unassigned[] = $this->loan(null, $account, $on, $space->currency, false);
            }
        }
        $homes = [];
        foreach ($properties as $property) {
            $rows = $liens->where('property_id', $property->id)->values();
            if ($accountId !== null && $rows->isEmpty()) {
                continue;
            }
            $homes[] = $this->home($property, $rows, $on, $accountId);
        }

        return ['space_id' => $space->id, 'space_kind' => 'household', 'account_id' => $accountId, 'as_of' => $on,
            'currency' => $space->currency, 'homes' => $homes, 'unassigned_loans' => $unassigned];
    }

    /** The dated inventory includes exactly the links confirmed by the owner, under the space write lock. */
    public function currentInventory(Space $space, ?int $propertyId): array
    {
        if ($propertyId === null) {
            return [];
        }

        return Record::where('space_id', $space->id)->where('active', true)->where('kind', 'debt')->orderBy('id')->get()
            ->filter(fn ($record) => ($record->data['secured_property_id'] ?? null) === $propertyId)
            ->map(fn ($record) => [$record->id, $record->data['account_id'] ?? null, $record->data['home_lien_type'] ?? null])->values()->all();
    }

    private function mentionsHousing(string $name): bool
    {
        // A label helps find a record for the owner to link. It establishes no collateral.
        return preg_match('/\b(mortgage|heloc|home equity)\b/i', $name) === 1;
    }

    private function loan(?Record $debt, ?Account $account, string $today, string $currency, bool $ambiguous): array
    {
        $data = $debt?->data ?? [];
        $date = $account ? $account->observed_at?->toDateString() : ($data['observed_on'] ?? null);
        $balance = $account ? $account->balance_cents : ($data['balance_cents'] ?? null);
        $status = match (true) {
            $ambiguous, (bool) $account?->balance_conflict => 'conflict',
            $account && $account->currency !== $currency => 'currency',
            ! $date, $date > $today, ! is_int($balance), $balance < 0 => 'unavailable',
            default => 'recorded',
        };
        $balance = $status === 'recorded' ? $balance : null;
        $limitOn = $data['home_credit_limit_on'] ?? null;
        $limit = ($data['home_lien_type'] ?? null) === 'heloc' && $limitOn && $limitOn <= $today
            ? ($data['home_credit_limit_cents'] ?? null) : null;
        $typedMortgage = ($data['kind'] ?? null) === 'mortgage';

        return ['record_id' => $debt?->id, 'account_id' => $account?->id, 'name' => $account?->name ?? $debt?->name,
            'type' => $data['home_lien_type'] ?? ($typedMortgage ? 'mortgage' : 'unclassified'),
            'balance_cents' => $balance, 'balance_on' => $date, 'balance_status' => $status,
            'balance_source' => $account ? 'Recorded account or reviewed balance observation' : 'Saved debt terms',
            'rate_millis' => $data['rate_millis'] ?? (isset($data['apr_bps']) ? $data['apr_bps'] * 10 : null),
            'terms_reviewed' => (bool) ($data['confirmed'] ?? false), 'terms_on' => $data['observed_on'] ?? null,
            'payment_cents' => $data['payment_cents'] ?? null, 'payment_cadence' => $data['payment_cadence'] ?? 'monthly',
            'escrow_cents' => $data['escrow_cents'] ?? null, 'fees_cents' => $data['fees_cents'] ?? null,
            'maturity_on' => $data['maturity_on'] ?? null, 'credit_limit_cents' => $limit, 'credit_limit_on' => $limitOn,
            'unused_limit_cents' => $limit !== null && $balance !== null ? max(0, $limit - $balance) : null,
            'credit_utilization_bps' => $this->share($balance, $limit)];
    }

    private function home(Record $property, Collection $liens, string $today, ?int $accountId): array
    {
        $data = $property->data;
        $valuationDate = $data['observed_on'] ?? null;
        $value = $valuationDate && $valuationDate <= $today ? ($data['value_cents'] ?? null) : null;
        $reviewedOn = $data['liens_reviewed_on'] ?? null;
        $inventory = $liens->map(fn ($row) => [$row['record_id'], $row['account_id'], $row['type']])->all();
        $reviewed = $reviewedOn && $reviewedOn <= $today && ($data['reviewed_lien_inventory'] ?? null) === $inventory;
        $known = $liens->whereNotNull('balance_cents');
        $outstanding = $known->isNotEmpty() ? (int) $known->sum('balance_cents') : null;
        $complete = $accountId === null && $reviewed && $known->count() === $liens->count();
        if ($complete && $liens->isEmpty()) {
            $outstanding = 0;
        }
        $equity = $value !== null && $complete ? $value - $outstanding : null;

        return ['record_id' => $property->id, 'name' => $property->name, 'value_cents' => $value, 'valuation_on' => $valuationDate,
            'valuation_source' => $data['valuation_source'] ?? 'Saved property valuation', 'liens_reviewed_on' => $reviewedOn,
            'inventory_current' => (bool) $reviewed, 'secured_balance_complete' => $complete, 'known_secured_cents' => $outstanding, 'equity_cents' => $equity,
            'equity_share_bps' => $this->share($equity, $value), 'loan_to_value_bps' => $complete ? $this->share($outstanding, $value) : null,
            'liens' => $liens->map(fn ($row) => [...$row, 'share_of_value_bps' => $this->share($row['balance_cents'], $value)])->all()];
    }

    private function share(?int $amount, ?int $denominator): ?int
    {
        return $amount !== null && $denominator > 0 ? Money::ratio($amount, 10000, $denominator) : null;
    }
}
