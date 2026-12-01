<?php

namespace App\Models\Trajectory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CashForecast extends Model
{
    protected $table = 'trajectory_cash_forecasts';

    protected $fillable = ['space_id', 'name', 'inputs', 'version'];

    /** Keep JSON maps as objects even when empty or keyed with numeric identifiers. */
    public function payload(): array
    {
        $inputs = $this->inputs;
        foreach ($inputs['months'] as &$month) {
            $month['spending'] = (object) ($month['spending'] ?? []);
        }
        unset($month);
        foreach (['weights', 'amounts'] as $field) {
            if (isset($inputs['distribution'][$field])) {
                $inputs['distribution'][$field] = (object) $inputs['distribution'][$field];
            }
        }

        return [...$this->only(['id', 'name', 'version', 'updated_at']), 'inputs' => $inputs];
    }

    /** Resolve mappings again under the space lock when saving or applying a plan. */
    public static function assertMappings(Space $space, array $inputs): void
    {
        $accounts = collect($inputs['accounts'])->pluck('sourceAccountId')->filter()->unique();
        if ($accounts->count() !== Account::where('space_id', $space->id)->where('kind', 'cash')->where('currency', $space->currency)->whereKey($accounts)->count()) {
            throw ValidationException::withMessages(['inputs.accounts' => 'Choose cash accounts from this business in its planning currency.']);
        }
        $debts = collect($inputs['debts'] ?? [])->pluck('sourceRecordId')->filter()->unique();
        if ($debts->count() !== Record::where('space_id', $space->id)->where('kind', 'debt')->where('active', true)->whereKey($debts)->count()) {
            throw ValidationException::withMessages(['inputs.debts' => 'Choose active debts from this business.']);
        }
    }

    protected function casts(): array
    {
        return ['inputs' => 'encrypted:array', 'version' => 'integer'];
    }
}
