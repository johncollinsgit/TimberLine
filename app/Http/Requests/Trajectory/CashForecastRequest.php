<?php

namespace App\Http\Requests\Trajectory;

use App\Services\Trajectory\FinanceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CashForecastRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = $this->route('space');

        return $space->kind === 'business' && app(FinanceAccess::class)->allows($this->user(), $space);
    }

    public function rules(): array
    {
        $money = 'numeric:strict|between:0,1000000000|decimal:0,2';
        $rate = 'numeric:strict|between:0,100|decimal:0,2';
        $id = ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,64}$/D', 'distinct:strict'];
        $account = 'inputs.accounts.*.';
        $month = 'inputs.months.*.';
        $debt = 'inputs.debts.*.';

        return [
            'name' => 'required|string|max:160',
            'version' => $this->isMethod('patch') ? 'required|integer|min:1' : 'prohibited',
            'inputs' => 'required|array:accounts,months,debts,strategy,extraDebtPayment,distribution,template,notes,cashCogsRate,bookCogsRate,pnlImport',
            'inputs.pnlImport' => 'sometimes|array:from,through,basis',
            'inputs.pnlImport.from' => 'required_with:inputs.pnlImport|date_format:Y-m-d',
            'inputs.pnlImport.through' => 'required_with:inputs.pnlImport|date_format:Y-m-d|after_or_equal:inputs.pnlImport.from',
            'inputs.pnlImport.basis' => 'required_with:inputs.pnlImport|in:cash,accrual',
            'inputs.notes' => 'sometimes|nullable|string|max:5000',
            'inputs.cashCogsRate' => 'sometimes|nullable|'.$rate,
            'inputs.bookCogsRate' => 'sometimes|nullable|'.$rate,
            'inputs.template' => 'sometimes|nullable|string|max:100',
            'inputs.accounts' => 'required|array|list|min:1|max:50',
            'inputs.accounts.*' => 'required|array:id,name,role,opening,allocation,floor,protected,lockAllocation,sourceAccountId',
            $account.'id' => $id,
            $account.'name' => 'required|string|max:160',
            $account.'role' => 'required|in:income,profit,tax,owners,opex,payroll,debt,events,savings,other',
            $account.'opening' => 'required|numeric:strict|between:-1000000000,1000000000|decimal:0,2',
            $account.'allocation' => 'required|'.$rate,
            $account.'floor' => 'sometimes|'.$money,
            $account.'protected' => 'sometimes|boolean:strict',
            $account.'lockAllocation' => 'sometimes|nullable|boolean:strict',
            $account.'sourceAccountId' => 'sometimes|nullable|integer|min:1|distinct',
            'inputs.months' => 'required|array|list|min:1|max:120',
            'inputs.months.*' => 'required|array:month,receipts,alreadyReceived,spending,cogs,bookCogs,cogsPaid',
            $month.'month' => 'required|date_format:Y-m|distinct',
            $month.'receipts' => 'required|'.$money,
            $month.'alreadyReceived' => 'sometimes|'.$money,
            $month.'spending' => 'present|array|max:50',
            $month.'spending.*' => 'required|'.$money,
            $month.'bookCogs' => 'sometimes|'.$money,
            $month.'cogsPaid' => 'sometimes|'.$money,
            $month.'cogs' => 'sometimes|'.$money,
            'inputs.debts' => 'sometimes|array|list|max:50',
            'inputs.debts.*' => 'array:id,name,balance,apr,minimum,sourceRecordId',
            $debt.'id' => $id,
            $debt.'name' => 'required|string|max:160',
            $debt.'balance' => 'required|'.$money,
            $debt.'apr' => 'present|nullable|numeric:strict|between:0,1000',
            $debt.'minimum' => 'present|nullable|'.$money,
            $debt.'sourceRecordId' => 'sometimes|nullable|integer|min:1|distinct',
            'inputs.strategy' => 'sometimes|in:minimum,avalanche,snowball',
            'inputs.extraDebtPayment' => 'sometimes|'.$money,
            'inputs.distribution' => 'sometimes|array:enabled,month,weights,amounts',
            'inputs.distribution.enabled' => 'required_with:inputs.distribution|boolean:strict',
            'inputs.distribution.month' => 'required_with:inputs.distribution|integer|between:1,12',
            'inputs.distribution.weights' => 'sometimes|array|max:50',
            'inputs.distribution.weights.*' => 'required|'.$rate,
            'inputs.distribution.amounts' => 'sometimes|array|max:120',
            'inputs.distribution.amounts.*' => 'required|'.$money,
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $input = $this->input('inputs');
            $accounts = collect($input['accounts']);
            $income = $accounts->where('role', 'income');
            $ids = $accounts->pluck('id')->all();
            $basisPoints = $accounts->sum(fn ($account) => (int) round(100 * $account['allocation']));
            if ($income->count() !== 1 || $income->first()['allocation'] != 0 || $basisPoints !== 10000) {
                $validator->errors()->add('inputs.accounts', 'Choose one Income account and allocate exactly 100% to its destinations.');
            }
            $roles = $accounts->countBy('role');
            foreach (['savings', 'opex', 'debt'] as $role) {
                if ($roles->get($role, 0) > 1) {
                    $validator->errors()->add('inputs.accounts', 'Choose one account for each savings, operating or debt role.');
                }
            }
            $reserved = ['__proto__', 'prototype', 'constructor'];
            if (array_intersect($reserved, [...$ids, ...array_column($input['debts'] ?? [], 'id')])) {
                $validator->errors()->add('inputs.accounts', 'Choose an account or debt identifier suitable for a forecast.');
            }
            $plansInventoryCash = isset($input['cashCogsRate']) ? $input['cashCogsRate'] > 0
                : collect($input['months'])->contains(fn ($month) => ($month['cogs'] ?? 0) > 0);
            if (($plansInventoryCash && ! $roles->has('opex'))
                || (! empty($input['debts']) && ! $roles->has('debt'))
                || (! empty($input['distribution']['enabled']) && ! $roles->has('savings'))) {
                $validator->errors()->add('inputs.accounts', 'Choose the operating, debt or savings accounts used by this plan.');
            }
            $monthNames = array_column($input['months'], 'month');
            foreach ($input['months'] as $i => $month) {
                $already = $month['alreadyReceived'] ?? 0;
                if (($month['cogsPaid'] ?? 0) > 0 && ($i !== 0 || ! isset($input['cashCogsRate']))) {
                    $validator->errors()->add("inputs.months.$i.cogsPaid", 'Enter inventory cash already paid in the opening month when using a COGS rate.');
                }
                if ($already > $month['receipts'] || ($i > 0 && $already != 0) || ($i > 0 && CarbonImmutable::parse($monthNames[$i - 1].'-01')->addMonth()->format('Y-m') !== $month['month'])) {
                    $validator->errors()->add("inputs.months.$i", 'Use chronological months and enter receipts already received only in the opening month.');
                }
                if (array_diff(array_keys($month['spending']), $ids) || ($income->count() === 1 && ($month['spending'][$income->first()['id']] ?? 0) != 0)) {
                    $validator->errors()->add("inputs.months.$i.spending", 'Choose forecast destination accounts for spending.');
                }
            }
            $distribution = $input['distribution'] ?? [];
            $destinations = $accounts->whereNotIn('role', ['income', 'savings'])->pluck('id')->all();
            if (array_diff(array_keys($distribution['weights'] ?? []), $destinations) || array_diff(array_keys($distribution['amounts'] ?? []), $monthNames)) {
                $validator->errors()->add('inputs.distribution', 'Choose forecast destinations and months for the savings distribution.');
            }
            if (isset($distribution['weights']) && ! empty($distribution['enabled']) && array_sum(array_map(fn ($n) => (int) round(100 * $n), $distribution['weights'])) !== 10000) {
                $validator->errors()->add('inputs.distribution.weights', 'Distribution percentages must total 100%.');
            }
            if (! empty($distribution['enabled']) && ! isset($distribution['weights']) && $accounts->whereNotIn('role', ['income', 'savings'])->sum('allocation') <= 0) {
                $validator->errors()->add('inputs.distribution.weights', 'Choose at least one funded destination for this distribution.');
            }
            foreach (array_keys($distribution['amounts'] ?? []) as $month) {
                if ((int) substr($month, 5) !== (int) ($distribution['month'] ?? 0)) {
                    $validator->errors()->add('inputs.distribution.amounts', 'Use the scheduled distribution month.');
                }
            }
        }];
    }
}
