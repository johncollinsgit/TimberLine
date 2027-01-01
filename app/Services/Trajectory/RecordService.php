<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RecordService
{
    /** Keep an existing privately held receipt or lot usable after its card changes owners. */
    private function purchaseForRecord(Space $space, string $kind, int $transactionId, ?Record $record): \Illuminate\Database\Eloquent\Builder
    {
        $query = Transaction::whereKey($transactionId);
        $retained = $record?->space_id === $space->id && $record->kind === $kind
            && in_array($kind, ['receipt', 'metal'], true) && ($record->data['transaction_id'] ?? null) === $transactionId;

        return $query->where(function ($owners) use ($space, $retained, $kind) {
            $owners->where('space_id', $space->id);
            if ($retained) {
                $owners->orWhere(function ($shared) use ($space, $kind) {
                    $shared->where('pending', false)->where('removed', false)->where('amount_cents', '<', 0)
                        ->when($kind === 'metal', fn ($lot) => $lot->where('flow', 'asset_transfer'))
                        ->whereExists(fn ($allocation) => $allocation->selectRaw('1')->from('trajectory_allocations as a')
                            ->whereColumn('a.transaction_id', 'trajectory_transactions.id')->where('a.space_id', $space->id)
                            ->whereColumn('a.amount_cents', 'trajectory_transactions.amount_cents'));
                });
            }
        });
    }

    public function validate(Space $space, string $kind, array $input, ?Record $record = null): array
    {
        $definition = config('trajectory_records.'.$kind);
        abort_unless(is_array($definition), 422);
        abort_if(in_array($kind, ['payroll', 'reliance', 'business_funding_plan'], true) && $space->kind !== 'business', 422);
        abort_if(str_starts_with($kind, 'medical_') && $space->kind !== 'household', 422, 'Medical sharing belongs to a private household.');
        abort_if($kind === 'financial_observation' && $space->kind !== 'household', 422, 'Household financial observations belong to a private household.');
        abort_if($kind === 'company_support_source' && $space->kind !== 'household', 422, 'Company support sources belong to a private household.');
        abort_if($kind === 'income_percentage_budget' && $space->kind !== 'household', 422, 'Received take-home income policies belong to a household.');
        $rules = [];
        foreach ($definition as $key => $field) {
            $rules[$key] = [$field['required'] ? 'required' : 'nullable'];
            $rules[$key] = [...$rules[$key], ...match ($field['type']) {
                'money', 'signed_money' => ['integer', 'between:-100000000000,100000000000'],
                'percent' => ['integer', 'between:0,10000'],
                'rate' => ['integer', 'between:0,100000'],
                'integer' => ['integer', 'min:0', 'max:1000000000'],
                'budget_record_ids' => ['array', 'min:1', 'max:50'],
                'debt_record', 'asset_record', 'recurring_record', 'medical_need_record', 'medical_bill_record', 'program_record' => ['integer', Rule::exists('trajectory_records', 'id')->where('space_id', $space->id)->where('kind', substr($field['type'], 0, -7))->where('active', true)],
                'account' => ['integer', Rule::exists('trajectory_accounts', 'id')->where('space_id', $space->id)],
                'business_space' => ['integer', Rule::exists('trajectory_spaces', 'id')->where('kind', 'business')],
                'decimal' => ['regex:/^\d{1,8}(\.\d{1,8})?$/', 'numeric', 'gt:0'],
                'date' => ['date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:2200-01-01'],
                'month' => ['regex:/^(?:19|20|21)\d{2}-(?:0[1-9]|1[0-2])$/'],
                'boolean' => ['boolean'],
                'last_four' => ['string', 'regex:/^\d{4}$/'],
                'category' => [Rule::in(app(WorkspaceService::class)->categories($space))],
                'select' => [Rule::in($field['choices'])],
                default => ['string', 'max:160'],
            }];
            if ($field['type'] === 'money' && ! in_array($key, ['amount_cents', 'resale_adjustment_cents'], true)) {
                $rules[$key][] = 'min:0';
            }
            if ($kind === 'budget' && $key === 'ends_on') {
                $rules[$key][] = 'after_or_equal:effective_on';
            }
        }
        if ($kind === 'debt') {
            $rules['secured_property_id'][] = 'required_with:home_lien_type';
            $rules['home_lien_type'][] = 'required_with:secured_property_id,home_credit_limit_cents,home_credit_limit_on';
            $rules['home_credit_limit_cents'][] = 'required_with:home_credit_limit_on';
            $rules['home_credit_limit_on'][] = 'required_with:home_credit_limit_cents';
            $rules['home_credit_limit_on'][] = 'before_or_equal:'.now($space->timezone)->toDateString();
        }
        if ($kind === 'asset') {
            $rules['liens_reviewed_on'][] = 'before_or_equal:'.now($space->timezone)->toDateString();
        }
        if ($kind === 'metal') {
            $rules['plan_net_per_item_cents'][] = 'required_with:plan_sale_quote_on';
            $rules['plan_sale_quote_on'][] = 'required_with:plan_net_per_item_cents';
            $rules['plan_sale_quote_on'][] = 'before_or_equal:'.now($space->timezone)->toDateString();
        }
        if ($kind === 'receipt_payment_plan') {
            abort_unless($space->kind === 'household', 422, 'Receipt payment plans belong to a household.');
            $rules['installments'] = ['required', 'integer', 'between:1,1200'];
        }
        if ($kind === 'budget') {
            $rules['supersedes_record_ids.*'] = ['required', 'integer', 'min:1', 'distinct', Rule::exists('trajectory_records', 'id')->where('space_id', $space->id)->where('kind', 'budget')->where('active', true)];
            $rules['reported_cash_spent_cents'][] = 'required_with:reported_cash_as_of';
            $rules['reported_cash_as_of'] = [...$rules['reported_cash_as_of'], 'required_with:reported_cash_spent_cents',
                'after_or_equal:effective_on', 'before_or_equal:'.now($space->timezone)->toDateString()];
            if (filled($input['ends_on'] ?? null)) {
                $rules['reported_cash_as_of'][] = 'before_or_equal:ends_on';
            }
        }
        if ($kind === 'income_percentage_budget') {
            $rules['ends_on'][] = 'after_or_equal:effective_on';
        }
        if ($kind === 'transaction_source_identity') {
            $rules['expected_bank_source_fingerprint'] = ['required', 'string', 'regex:/^[a-f0-9]{64}$/'];
        }
        if ($kind === 'tax_remittance') {
            // Admission token for the bank facts actually shown to the reviewer;
            // distinct from the server-owned fingerprint stored with the record.
            $rules['expected_bank_source_fingerprint'] = ['required', 'string', 'regex:/^[a-f0-9]{64}$/'];
        }
        $data = Validator::make($input, $rules)->validate();
        foreach ($definition as $key => $field) {
            if (! isset($data[$key])) {
                continue;
            }
            if (in_array($field['type'], ['money', 'signed_money', 'percent', 'rate', 'integer', 'account', 'business_space', 'debt_record', 'asset_record', 'recurring_record', 'medical_need_record', 'medical_bill_record', 'program_record'], true)) {
                $data[$key] = (int) $data[$key];
            }
            if ($field['type'] === 'boolean') {
                $data[$key] = (bool) $data[$key];
            }
            if ($field['type'] === 'budget_record_ids') {
                $data[$key] = array_map('intval', $data[$key]);
            }
        }
        if ($kind === 'income_percentage_budget') {
            $category = $data['category'];
            $categoryDefinition = Record::where('space_id', $space->id)->where('kind', 'category_definition')->where('active', true)->get()
                ->first(fn ($record) => ($record->data['key'] ?? null) === $category);
            abort_if(in_array($category, ['income', 'uncategorized'], true)
                || array_key_exists($category, $space->settings['income_categories'] ?? [])
                || ($categoryDefinition && ($categoryDefinition->data['direction'] ?? null) !== 'expense'), 422, 'Choose an expense category for this income-percentage allowance.');
        }
        if ($kind === 'tax_remittance') {
            $data['bank_source_fingerprint'] = app(SalesTaxService::class)->validateRemittance($space, $data);
            unset($data['expected_bank_source_fingerprint']);
        }
        if ($kind === 'transaction_source_identity') {
            $tx = Transaction::where('space_id', $space->id)->where('removed', false)->findOrFail($data['transaction_id']);
            abort_unless($data['observed_on'] >= $tx->posted_on->toDateString() && $data['observed_on'] <= now($space->timezone)->toDateString(), 422, 'Use an actual observation date for this bank transaction.');
            $fingerprint = app(SalesTaxService::class)->bankFingerprint($space->id, $tx->account_id, $tx->id, $tx->posted_on->toDateString(), $tx->amount_cents, $tx->merchant);
            abort_unless(hash_equals($fingerprint, $data['expected_bank_source_fingerprint']), 409, 'Bank source changed; review the card evidence again.');
            $data['bank_source_fingerprint'] = $fingerprint;
            unset($data['expected_bank_source_fingerprint']);
        }
        if ($kind === 'company_support_source') {
            abort_unless(DB::table('trajectory_links')->where('household_id', $space->id)->where('business_id', $data['business_space_id'])->exists(), 422, 'Choose an explicitly linked business for this receipt source.');
            if ($data['source_type'] === 'category') {
                abort_unless(in_array($data['source_value'], app(WorkspaceService::class)->categories($space), true), 422, 'Choose an actual household category for this receipt source.');
            } else {
                $data['source_value'] = ClassificationService::merchant($data['source_value']);
                abort_unless($data['source_value'] !== '', 422, 'Enter a nonempty exact merchant.');
            }
        }
        if ($kind === 'debt_balance_observation') {
            abort_unless(in_array(Account::where('space_id', $space->id)->findOrFail($data['account_id'])->kind, ['credit', 'loan'], true), 422, 'Choose a debt account for this balance observation.');
            abort_unless($data['observed_on'] <= now($space->timezone)->toDateString(), 422, 'Use an actual balance date, not a future observation.');
        }
        if ($kind === 'budget') {
            abort_if(($data['month_only'] ?? false) && (empty($data['ends_on']) || substr($data['effective_on'], 0, 7) !== substr($data['ends_on'], 0, 7)), 422, 'A month-only override needs dates within one calendar month.');
            $supersedes = array_unique([...($data['supersedes_record_ids'] ?? []), ...(isset($data['supersedes_record_id']) ? [$data['supersedes_record_id']] : [])]);
            foreach ($supersedes as $originalId) {
                $original = Record::where('space_id', $space->id)->where('kind', 'budget')->where('active', true)->findOrFail($originalId);
                abort_unless(($original->data['purpose'] ?? null) === $data['purpose'] && $original->data['category'] === $data['category']
                    && (int) ($original->data['program_record_id'] ?? 0) === (int) ($data['program_record_id'] ?? 0)
                    && ! empty($data['ends_on']) && substr($data['effective_on'], 0, 7) === substr($data['ends_on'], 0, 7), 422, 'A monthly override must keep the original category and program.');
            }
            abort_if(isset($data['reported_cash_spent_cents']) && $data['purpose'] !== 'spending', 422, 'Cash spending reports belong to a spending budget.');
            abort_if($data['purpose'] === 'owner_support' && $space->kind !== 'business', 422, 'Owner-support budgets belong to a business space.');
            abort_if(($data['rollover'] ?? false) && empty($data['rollover_start_month']), 422, 'Choose the first rollover month.');
            abort_if(isset($data['opening_rollover_cents']) && ! ($data['rollover'] ?? false), 422, 'An opening rollover requires rollover to be enabled.');
            abort_if(($data['rollover'] ?? false) && ($data['reviewed'] ?? false) !== true && ($data['opening_rollover_cents'] ?? 0) !== 0, 422, 'Review the opening rollover before using it.');
        }
        if ($kind === 'business_funding_plan') {
            abort_unless($data['reviewed_on'] <= now($space->timezone)->toDateString(), 422, 'Use an actual review date.');
            abort_if($data['complete'] && $data['reviewed_on'] !== now($space->timezone)->toDateString(), 422, 'Re-review remaining receipts and commitments today before confirming this plan against current balances.');
        }
        if ($kind === 'financial_observation') {
            $today = now($space->timezone)->toDateString();
            if (($data['aggregation'] ?? 'period_total') === 'dated_item') {
                abort_unless(filled($data['source_id'] ?? null) && $data['period_start'] === $data['period_end'] && ! in_array($data['metric'], ['personal_credit_cards', 'personal_debt'], true), 422, 'A dated item needs a stable source reference and one actual transaction date.');
            }
            abort_unless($data['amount_cents'] >= 0 && $data['period_start'] <= $data['period_end'] && $data['period_end'] <= $data['observed_on'] && $data['observed_on'] <= $today, 422, 'Use nonnegative actual amounts and a completed evidence period.');
            if (in_array($data['metric'], ['personal_credit_cards', 'personal_debt'], true)) {
                abort_unless($data['period_start'] === $data['period_end'] && $data['period_end'] === $data['observed_on'], 422, 'A balance observation needs one actual balance date.');
            }
            if (isset($data['gross_cents'])) {
                abort_unless($data['metric'] === 'employee_pay' && $data['gross_cents'] >= $data['amount_cents'], 422, 'Gross employee pay must be at least net pay.');
            }
            if (isset($data['baseline_cents']) || isset($data['baseline_on'])) {
                abort_unless($data['metric'] === 'personal_debt' && isset($data['baseline_cents'], $data['baseline_on']) && $data['baseline_cents'] > 0 && $data['baseline_on'] <= $data['observed_on'] && $data['complete'], 422, 'Debt progress needs a positive dated baseline and complete coverage of the same debts.');
            }
        }
        if ($kind === 'asset' && ! empty($data['confirm_lien_inventory'])) {
            abort_unless(! empty($data['liens_reviewed_on']), 422, 'Enter the date of the secured debt review.');
        }
        if ($kind === 'asset' && ! empty($data['liens_reviewed_on'])) {
            abort_unless($space->kind === 'household' && $data['asset_type'] === 'property', 422, 'Review secured debts on a household property.');
        }
        if ($kind === 'debt' && ! empty($data['secured_property_id'])) {
            $property = Record::where('space_id', $space->id)->where('kind', 'asset')->where('active', true)->find($data['secured_property_id']);
            abort_unless($space->kind === 'household' && ($property?->data['asset_type'] ?? null) === 'property', 422, 'Choose a property in this household.');
            abort_if(isset($data['home_credit_limit_cents']) && $data['home_lien_type'] !== 'heloc', 422, 'A home credit limit applies to a HELOC.');
        }
        if ($kind === 'debt' && ! empty($data['cash_cadence'])) {
            abort_unless(! empty($data['cash_payment_cents']) && ! empty($data['cash_next_due_on']), 422, 'A separate cash schedule needs its amount and next withdrawal date.');
        }
        if ($kind === 'receipt') {
            abort_if(! empty($data['issuer_confirmed']) && empty($data['transaction_id']), 422, 'Choose the matching bank debit for the issuer confirmation.');
            abort_unless($data['amount_cents'] > 0 && $data['purchased_on'] <= now($space->timezone)->toDateString(), 422, 'Use an actual receipt date and positive total.');
            if (! empty($data['transaction_id'])) {
                $tx = $this->purchaseForRecord($space, $kind, $data['transaction_id'], $record)->firstOrFail();
                abort_unless(! $tx->pending && ! $tx->removed && $tx->amount_cents === -$data['amount_cents'], 422, 'Match a posted purchase with the same total.');
            }
        }
        if ($kind === 'interest_statement') {
            abort_unless($data['period_start'] <= $data['period_end'] && $data['period_end'] <= now($space->timezone)->toDateString(), 422, 'Use a completed interest observation period.');
            abort_unless(in_array(Account::findOrFail($data['account_id'])->kind, ['credit', 'loan'], true), 422, 'Choose a debt account.');
        }
        if ($kind === 'lender_interest_ytd') {
            $lenderAccount = Account::where('space_id', $space->id)->findOrFail($data['account_id']);
            abort_unless($lenderAccount->kind === 'credit', 422, 'Choose an owned credit account.');
            abort_unless(($data['currency'] ?? null) === $lenderAccount->currency, 422, 'Statement currency must match its owned credit account.');
            abort_unless(app(LenderInterestYtdService::class)->valid($data, now($space->timezone)->toDateString()), 422, 'Use a completed calendar-year lender observation, its original source hash and nonempty statement reference.');
        }
        if ($kind === 'bill_observation') {
            $data = app(MonthlyBillsService::class)->validateObservation($space, $data);
        }
        if ($kind === 'medical_bill' && $data['confirmed']) {
            unset($data['cash_schedule_through']);
        }
        if (in_array($kind, ['payment_notice', 'medical_bill'], true)) {
            app(CashInstallmentService::class)->validate($space, $kind, $data);
        }
        if ($kind === 'payment_notice') {
            abort_unless(in_array(Account::findOrFail($data['account_id'])->kind, ['credit', 'loan'], true), 422, 'Choose a loan or credit account.');
            abort_unless($data['amount_cents'] > 0, 422, 'Payment must be positive.');
            if (! empty($data['payment_account_id'])) {
                abort_unless(Account::findOrFail($data['payment_account_id'])->kind === 'cash', 422, 'Choose a cash payment account.');
            }
        }
        if ($kind === 'medical_bill' && ! isset($data['billed_on'])) {
            $data['billed_on'] = null;
        }
        if ($kind === 'medical_bill' && ! isset($data['next_due_on'])) {
            $data['next_due_on'] = null;
        }
        if ($kind === 'debt' && ($data['interest_method'] ?? 'monthly') === 'actual_365') {
            abort_unless(! empty($data['interest_paid_through']) && $data['interest_paid_through'] < $data['next_due_on'], 422, 'Daily interest needs the previous paid-through date before the next payment.');
            abort_if(! empty($data['cash_cadence']), 422, 'Daily interest uses the loan payment cadence directly.');
        }
        if ($kind === 'debt') {
            foreach (['balance_cents', 'payment_cents', 'escrow_cents', 'fees_cents', 'cash_payment_cents'] as $field) {
                abort_if(($data[$field] ?? 0) < 0, 422, 'Debt amounts cannot be negative.');
            }
            abort_if(($data['opening_accrued_interest_cents'] ?? 0) < 0, 422, 'Opening accrued interest cannot be negative.');
        }
        if ($kind === 'metal') {
            abort_unless($data['purity_bps'] > 0, 422, 'Purity must be positive.');
        }
        if ($kind === 'goal' && $data['goal_type'] === 'debt_paydown') {
            abort_unless(! empty($data['debt_record_id']), 422, 'Choose the debt for this paydown goal.');
        }
        if ($kind === 'goal') {
            abort_unless($data['saved_cents'] <= $data['target_cents'], 422, 'Saved amount exceeds the target.');
            if (! empty($data['budget_category'])) {
                $category = $data['budget_category'];
                $definition = Record::where('space_id', $space->id)->where('kind', 'category_definition')->where('active', true)->get()
                    ->first(fn ($record) => ($record->data['key'] ?? null) === $category);
                abort_unless(in_array($data['goal_type'], ['savings', 'emergency'], true)
                    && ! in_array($category, ['income', 'uncategorized'], true)
                    && ! array_key_exists($category, $space->settings['income_categories'] ?? [])
                    && (! $definition || ($definition->data['direction'] ?? null) === 'expense'), 422, 'Map a savings reserve to an expense category.');
            }
        }
        if ($kind === 'payroll') {
            abort_unless($data['period_end'] >= $data['period_start'], 422);
        }
        if ($kind === 'debt' && ! empty($data['account_id'])) {
            $account = Account::findOrFail($data['account_id']);
            abort_unless($account->kind === ($data['kind'] === 'credit' ? 'credit' : 'loan'), 422, 'Debt type must match the linked account.');
        }
        if (! empty($data['transaction_id'])) {
            abort_unless($this->purchaseForRecord($space, $kind, $data['transaction_id'], $record)->exists(), 422);
        }

        return $data;
    }

    public function save(User $user, Space $space, string $kind, string $name, array $input, ?Record $record = null, ?int $version = null): Record
    {
        app(FinanceAccess::class)->authorize($user, $space);
        $data = $this->validate($space, $kind, $input, $record);
        $admission = in_array($kind, ['tax_remittance', 'transaction_source_identity'], true) ? ['expected_bank_source_fingerprint' => $input['expected_bank_source_fingerprint']] : [];
        if ($kind === 'company_support_source') {
            app(FinanceAccess::class)->authorize($user, Space::where('kind', 'business')->findOrFail($data['business_space_id']));
        }
        if ($kind === 'asset' && ! empty($data['linked_business_space_id'])) {
            $business = Space::where('kind', 'business')->findOrFail($data['linked_business_space_id']);
            app(FinanceAccess::class)->authorize($user, $business);
            abort_unless($space->kind === 'household' && $data['asset_type'] === 'business_equity' && DB::table('trajectory_links')->where('household_id', $space->id)->where('business_id', $business->id)->exists(), 422, 'Choose a linked business for this equity valuation.');
        }

        return DB::transaction(function () use ($user, $space, $kind, $name, $data, $admission, $record, $version) {
            Space::whereKey($space->id)->lockForUpdate()->firstOrFail();
            if ($record) {
                $record = Record::where('space_id', $space->id)->whereKey($record->id)->lockForUpdate()->firstOrFail();
                abort_unless($record->active && $record->kind === $kind && $record->version === $version, 409);
            }
            if ($kind === 'tax_remittance') {
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)->lockForUpdate()->get() as $other) {
                    abort_if($other->id !== $record?->id && ($other->data['transaction_id'] ?? null) === $data['transaction_id'], 409, 'This bank transaction already has tax evidence. Edit the existing record.');
                }
            }
            // Revalidate references while holding the space lock, including concurrent archive changes.
            $lockedData = $this->validate($space, $kind, [...$data, ...$admission], $record);
            if (in_array($kind, ['tax_remittance', 'transaction_source_identity'], true)) {
                $data = $lockedData;
            }
            if ($kind === 'asset') {
                if (! empty($data['liens_reviewed_on'])) {
                    $before = $record?->data ?? [];
                    $confirmed = ($data['confirm_lien_inventory'] ?? false) || ($before['liens_reviewed_on'] ?? null) !== $data['liens_reviewed_on'];
                    $data['reviewed_lien_inventory'] = $confirmed
                        ? app(HouseService::class)->currentInventory($space, $record?->id)
                        : ($before['reviewed_lien_inventory'] ?? null);
                }
                unset($data['confirm_lien_inventory']);
            }
            if ($kind === 'receipt_payment_plan') {
                $source = collect(app(HouseholdTrajectoryService::class)->receiptGroups($space))
                    ->where('month', $data['receipt_month'])->firstWhere('source_key', $data['source_key']);
                abort_unless($source, 422, 'Choose a month and source with received household deposits.');
                $existing = Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)
                    ->lockForUpdate()->get()->first(fn ($item) => $item->data['receipt_month'] === $data['receipt_month']
                        && $item->data['source_key'] === $data['source_key']);
                if ($existing && $existing->id !== $record?->id) {
                    abort_unless(! $record && $existing->data == $data, 409, 'These receipts already have a payment plan. Edit that plan.');

                    return $existing;
                }
            }
            if ($kind === 'company_support_source') {
                app(FinanceAccess::class)->authorize($user, Space::where('kind', 'business')->findOrFail($data['business_space_id']));
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)->lockForUpdate()->get() as $other) {
                    $value = $other->data['source_value'] ?? null;
                    if (($other->data['source_type'] ?? null) === 'merchant' && is_string($value)) {
                        $value = ClassificationService::merchant($value);
                    }
                    if ($other->id !== $record?->id && ($other->data['source_type'] ?? null) === $data['source_type'] && $value === $data['source_value']) {
                        abort_unless($record === null && $other->name === $name && $other->data == $data, 409, 'This receipt source already exists. Correct it with a versioned edit.');

                        return $other;
                    }
                }
            }
            if ($kind === 'recurring' && $data['amount_cents'] < 0 && $data['cadence'] !== 'once') {
                $schedules = Record::where('space_id', $space->id)->where('kind', 'recurring')->where('active', true)->lockForUpdate()->get();
                foreach ($schedules as $other) {
                    $terms = $other->data;
                    if ($other->id === $record?->id || ClassificationService::merchant($other->name) !== ClassificationService::merchant($name)
                        || ClassificationService::merchant($terms['merchant'] ?? '') !== ClassificationService::merchant($data['merchant'])
                        || ($terms['account_id'] ?? null) !== $data['account_id'] || ($terms['cadence'] ?? null) !== $data['cadence']
                        || ($terms['next_due_on'] ?? null) !== $data['next_due_on'] || ($terms['amount_cents'] ?? null) !== $data['amount_cents']) {
                        continue;
                    }
                    abort_unless(! $record && $terms == $data, 409, 'This bill already has a schedule with these payment terms. Edit the existing bill.');

                    return $other;
                }
            }
            if ($kind === 'bill_observation') {
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)->lockForUpdate()->get() as $other) {
                    if ($other->id !== $record?->id && (($other->data['reference'] ?? null) === $data['reference'] || (! empty($data['transaction_id']) && ($other->data['transaction_id'] ?? null) === $data['transaction_id']))) {
                        abort_unless($record === null && $other->name === $name && $other->data == $data, 409, 'This bill reference or bank payment already has an observation. Correct the existing record with a versioned edit.');

                        return $other;
                    }
                }
            }
            if ($kind === 'debt_balance_observation') {
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)->lockForUpdate()->get() as $other) {
                    if ($other->id !== $record?->id && ($other->data['account_id'] ?? null) === $data['account_id'] && ($other->data['observed_on'] ?? null) === $data['observed_on']) {
                        abort_unless($record === null && $other->name === $name && $other->data == $data, 409, 'This debt balance date already has evidence. Correct it with a versioned edit.');

                        return $other;
                    }
                }
            }
            if ($kind === 'business_funding_plan' && ($data['complete'] ?? false)) {
                // Never accept a client snapshot. A new explicit attestation binds
                // the remaining receipts/costs to the exact locked source balances.
                $accounts = Account::where('space_id', $space->id)->orderBy('id')->lockForUpdate()->get();
                $terms = Record::where('space_id', $space->id)->where('kind', 'debt')->where('active', true)->orderBy('id')->lockForUpdate()->get();
                $data['funding_snapshot'] = app(DecisionSupportService::class)->fundingSnapshot($accounts, $terms);
            }
            if (str_starts_with($kind, 'medical_')) {
                $data = app(MedicalSharingService::class)->prepare($space, $kind, $data, $record);
            }
            if ($kind === 'interest_statement') {
                foreach (Record::where('space_id', $space->id)->where('kind', 'interest_statement')->where('active', true)->get() as $other) {
                    abort_if($other->id !== $record?->id && $other->data['account_id'] === $data['account_id'] && $other->data['period_start'] <= $data['period_end'] && $other->data['period_end'] >= $data['period_start'], 422, 'Interest observation periods for the same debt must not overlap. Edit the existing statement.');
                }
            }
            if ($kind === 'lender_interest_ytd') {
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->where('active', true)->lockForUpdate()->get() as $other) {
                    if ($other->id !== $record?->id && (($other->data['source_id'] ?? null) === $data['source_id'] || (($other->data['account_id'] ?? null) === $data['account_id'] && ($other->data['reported_year'] ?? null) === $data['reported_year'] && ($other->data['reported_through'] ?? null) === $data['reported_through']))) {
                        abort_unless($record === null && $other->name === $name && $other->data == $data, 409, 'This lender statement cutoff/reference already has evidence. Correct it with a versioned edit.');

                        return $other;
                    }
                }
            }
            if ($kind === 'debt' && ! empty($data['account_id'])) {
                foreach (Record::where('space_id', $space->id)->where('kind', 'debt')->where('active', true)->get() as $other) {
                    abort_if($other->id !== $record?->id && ($other->data['account_id'] ?? null) === $data['account_id'], 422, 'This account already has debt terms.');
                }
            }
            if ($kind === 'payroll') {
                foreach (Record::where('space_id', $space->id)->where('kind', 'payroll')->get() as $other) {
                    if ($other->id !== $record?->id && ($other->data['source_id'] ?? null) === $data['source_id']) {
                        abort_unless($other->data === $data, 409, 'Payroll source row changed; edit the existing row.');

                        return $other;
                    }
                }
            }
            if ($kind === 'budget' && $record && filled($record->data['source_id'] ?? null)) {
                abort_if($record->data['source_id'] !== ($data['source_id'] ?? null), 422, 'Keep the original stable source reference when editing an imported budget target.');
            }
            if ($kind === 'budget' && filled($data['source_id'] ?? null)) {
                foreach (Record::where('space_id', $space->id)->where('kind', 'budget')->get() as $other) {
                    if ($other->id !== $record?->id && ($other->data['source_id'] ?? null) === $data['source_id']) {
                        abort_unless($other->active && $other->name === $name && $other->data == $data, 409, 'This budget source already exists with different or archived data. Edit the existing target.');

                        return $other;
                    }
                }
            }
            if ($kind === 'financial_observation' && $record && filled($record->data['source_id'] ?? null)) {
                abort_if($record->data['source_id'] !== ($data['source_id'] ?? null), 422, 'Keep the original stable source reference when correcting evidence.');
            }
            if ($kind === 'financial_observation' && filled($data['source_id'] ?? null)) {
                foreach (Record::where('space_id', $space->id)->where('kind', $kind)->get() as $other) {
                    if ($other->id !== $record?->id && ($other->data['source_id'] ?? null) === $data['source_id']) {
                        abort_unless($other->data === $data, 409, 'This source reference already exists with different evidence. Edit the existing observation.');

                        return $other;
                    }
                }
            }
            if ($kind === 'metal') {
                abort_if($record && Event::where('space_id', $space->id)->where('record_id', $record->id)->where('action', 'metal_sale')->exists(), 422, 'A sold lot retains its original acquisition history. Add a new lot for another purchase.');
                abort_if($record && ! empty($record->data['transaction_id']) && ($data['transaction_id'] ?? null) !== $record->data['transaction_id'], 422, 'Keep the matched purchase reference.');
                if (! empty($data['transaction_id'])) {
                    $tx = $this->purchaseForRecord($space, $kind, $data['transaction_id'], $record)->lockForUpdate()->firstOrFail();
                    abort_unless(! $tx->pending && ! $tx->removed && $tx->amount_cents === -$data['cost_basis_cents'], 422, 'Purchase amount must match this lot’s total cost including fees. Use separate statement rows for multiple lots.');
                    foreach (Record::where('space_id', $space->id)->where('kind', 'metal')->get() as $other) {
                        abort_if($other->id !== $record?->id && ($other->data['transaction_id'] ?? null) === $tx->id, 422, 'This purchase already belongs to a lot.');
                    }
                }
            }
            if ($kind === 'debt' && ! empty($data['recurring_record_id'])) {
                abort_if(Record::where('space_id', $space->id)->where('active', true)->whereIn('kind', ['medical_bill', 'debt', 'medical_membership'])->get()->contains(fn ($r) => $r->id !== $record?->id && ($r->data['recurring_record_id'] ?? null) === $data['recurring_record_id']), 422, 'This schedule is already replaced.');
            }
            if ($record && $kind === 'tax_remittance') {
                app(SalesTaxService::class)->invalidateChangedBinding($record, $data, $user->id);
            }
            $before = $record?->data;
            $record ??= new Record(['space_id' => $space->id, 'kind' => $kind]);
            $record->fill(['name' => $name, 'data' => $data, 'version' => $record->exists ? $record->version + 1 : 1])->save();
            if ($kind === 'metal' && ! empty($data['transaction_id']) && $tx->space_id === $space->id) {
                app(LedgerService::class)->classify($user, $space, $tx, ['version' => $tx->version, 'flow' => 'asset_transfer', 'category' => $tx->category, 'face_punched' => false, 'bullshit_spending' => false]);
            }
            app(MedicalSharingService::class)->syncMatch($user, $space, $record, $before);
            Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'save_'.$kind, 'record_id' => $record->id, 'before' => $before, 'after' => $data]);

            if ($kind === 'receipt' && CategoryMemory::enabled($space)) {
                app(HouseholdReviewService::class)->receiptChanged($user, $space, $record, $before);
            }

            return $record;
        });
    }
}
