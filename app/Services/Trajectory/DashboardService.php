<?php

namespace App\Services\Trajectory;

use App\Models\FieldServiceMaterial;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Snapshot;
use App\Models\Trajectory\Space;
use App\Models\User;
use App\Services\Reporting\SalesChannelSummaryService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DashboardService
{
    /** The Accounts tab uses current observations and never recomputes forecasts. */
    public function accounts(User $viewer, Space $space, ?int $accountId): array
    {
        $context = app(VisualContextService::class)->build($viewer, $space, $accountId, includeBills: false);
        $accounts = Account::where('space_id', $space->id)->get();
        $selected = $accountId === null ? $accounts : $accounts->where('id', $accountId);
        $sources = app(CashBalanceSourceService::class);
        $today = CarbonImmutable::parse($context['today'], $space->timezone);
        $blockers = $selected->contains(fn ($account) => $account->observed_at?->lt($today->subDays(2)))
            ? ['Some account balances are stale.'] : [];

        return [
            ...$context,
            'projection' => 'accounts_context',
            'range' => ['key' => 'month', 'start' => $today->startOfMonth()->toDateString(), 'end' => $context['today']],
            'accounts' => array_values(array_filter($sources->accountPayload($space, $accounts), fn ($row) => $accountId === null || $row['id'] === $accountId)),
            'cash_source_version' => $sources->version($space),
            'connections' => $this->accountConnections($space, $selected),
            'coverage' => ['blockers' => $blockers],
            'providers' => [
                'plaid' => app(PlaidService::class)->linkReady($space),
                'plaid_sync' => app(PlaidService::class)->ready(),
                'simplefin' => app(SimpleFinService::class)->linkReady($space),
                'sms' => (bool) config('trajectory.sms_enabled'),
            ],
            'settings' => [
                'discretionary_categories' => $space->settings['discretionary_categories'] ?? config('trajectory.discretionary_defaults'),
                'pending_bank_connections' => $space->settings['pending_bank_connections'] ?? [],
            ],
            'review_email' => app(ReviewEmailService::class)->preferences($viewer, $space),
        ];
    }

    private function accountConnections(Space $space, Collection $accounts): array
    {
        return Connection::where(fn ($q) => $q->where('space_id', $space->id)->orWhereIn('id', $accounts->pluck('connection_id')->filter()))
            ->get()->map(fn ($connection) => [
                ...$connection->only(['id', 'provider', 'status', 'institution_name', 'synced_at']),
                'history_complete' => $connection->coverage['history_complete'] ?? null,
                'provider_transactions_updated_at' => $connection->coverage['plaid_transactions_updated_at'] ?? null,
                'errors' => $connection->space_id === $space->id ? ($connection->provider === 'simplefin'
                    ? ($connection->coverage['simplefin_errors'] ?? [])
                    : array_values(array_filter([$connection->coverage['plaid_error'] ?? null]))) : [],
                'managed_here' => $connection->space_id === $space->id,
            ])->all();
    }

    public function build(Space $space, string $range = 'month', ?int $scenarioId = null, ?string $from = null, ?string $through = null, bool $seasonal = false, ?User $viewer = null, ?int $accountId = null, string $accountingBasis = 'accrual', bool $planningOnly = false, ?string $forecastMonth = null): array
    {
        $economic = app(EconomicActivityService::class);
        $today = CarbonImmutable::now($space->timezone)->startOfDay();
        $allAccounts = Account::where('space_id', $space->id)->get();
        $scopeAccount = $accountId === null ? null : $allAccounts->firstWhere('id', $accountId);
        abort_if($accountId !== null && ! $scopeAccount, 404);
        if ($forecastMonth !== null) {
            $requestedMonth = CarbonImmutable::parse($forecastMonth.'-01', $space->timezone)->startOfDay();
            abort_unless($requestedMonth->gt($today->startOfMonth()), 422, 'Choose a future month for a cash projection.');
            $forecastScope = $scopeAccount ? $allAccounts->where('id', $accountId) : $allAccounts;
            $response = ['space_id' => $space->id, 'account_id' => $accountId, 'month' => $forecastMonth, 'currency' => $space->currency,
                'scenario_id' => $scenarioId, 'seasonal' => $seasonal, 'as_of' => $today->toDateString(), 'selected' => null, 'previous' => null];
            $unavailable = match (true) {
                $requestedMonth->gt($today->startOfMonth()->addMonthsNoOverflow(60)) => 'The cash projection covers the next 60 calendar months.',
                $forecastScope->where('kind', 'cash')->isEmpty() => 'A cash projection needs a checking or savings account.',
                $forecastScope->whereIn('kind', ['cash', 'credit', 'loan'])->contains(fn ($a) => $a->currency !== $space->currency || ! $a->currency) => 'Choose a cash account in the workspace currency. Balances in different currencies need separate projections.',
                default => null,
            };
            if ($unavailable) {
                return [...$response, 'notes' => [$unavailable]];
            }
        }
        if ($scopeAccount) {
            // Whole-space targets and holdings cannot be attributed to one account.
            // This clone changes calculation inputs only; it is never persisted.
            $space = clone $space;
            $scopedSettings = $space->settings ?? [];
            foreach (['income_expectations', 'flexible_monthly_cents', 'debt_extra_cents'] as $key) {
                unset($scopedSettings[$key]);
            }
            $scopedSettings['coverage_notes'] = [...($scopedSettings['coverage_notes'] ?? []), 'Selected account only. Choose all accounts for household plans, holdings and complete debt totals.'];
            $space->settings = $scopedSettings;
        }
        $start = match ($range) {
            'day' => $today, 'week' => $today->startOfWeek(), 'quarter' => $today->startOfQuarter(), 'year' => $today->startOfYear(), default => $today->startOfMonth()
        };
        $entries = collect(app(LedgerService::class)->entries($space, $forecastMonth && ! $seasonal ? $today->subDays(90)->toDateString() : null, $today->toDateString(), viewer: $viewer));
        if ($scopeAccount) {
            $entries = $entries->where('account_id', $accountId)->values();
        }
        if ($range === 'all') {
            $start = $entries->isNotEmpty() ? CarbonImmutable::parse($entries->min('date'), $space->timezone) : $start;
        }
        if ($range === 'custom' && $from && $through) {
            $start = CarbonImmutable::parse($from, $space->timezone);
        }
        $end = $range === 'custom' && $through ? CarbonImmutable::parse($through, $space->timezone) : $today;
        $selected = $entries->where('date', '>=', $start->toDateString())->where('date', '<=', $end->toDateString())->values();
        $priorStart = $start->subYearNoOverflow();
        $priorEnd = $end->subYearNoOverflow();
        $priorEntries = $entries->where('date', '>=', $priorStart->toDateString())->where('date', '<=', $priorEnd->toDateString());
        $priorSnapshot = Snapshot::where('space_id', $space->id)->whereDate('observed_on', $priorEnd->toDateString())->first();
        $periodSnapshot = $end->lt($today) ? Snapshot::where('space_id', $space->id)->whereDate('observed_on', $end->toDateString())->first() : null;
        if ($scopeAccount) {
            $periodSnapshot = null;
            $priorSnapshot = null;
        }
        $periodComparison = [
            'range' => ['start' => $priorStart->toDateString(), 'end' => $priorEnd->toDateString()],
            'has_transactions' => $priorEntries->isNotEmpty(),
            'summary' => [
                'income_cents' => $priorEntries->isEmpty() ? null : app(IncomeSourceService::class)->summarize($priorEntries)['earned_income_cents'],
                'spending_cents' => $priorEntries->isEmpty() ? null : $economic->total($priorEntries),
                'cash_cents' => $priorSnapshot?->data['imported_cash_cents'] ?? $priorSnapshot?->data['cash_cents'] ?? null,
                'net_worth_cents' => $priorSnapshot?->data['net_worth_cents'] ?? null,
            ],
        ];
        $unexpectedThrough = $end->min($today);
        $unexpectedFrom = $unexpectedThrough->startOfMonth();
        $unexpected = $economic->expenses($entries)->where('date', '>=', $unexpectedFrom->toDateString())
            ->where('date', '<=', $unexpectedThrough->toDateString())
            ->where('face_punched', true)->whereIn('flow', ['expense', 'medical_payment', 'medical_membership'])
            ->where('amount_cents', '<', 0)->sortBy('amount_cents')->values();
        $accounts = $scopeAccount ? $allAccounts->where('id', $accountId)->values() : $allAccounts;
        $records = Record::where('space_id', $space->id)->where('active', true)->whereNotIn('kind', ['sms'])->get();
        $reviewRecords = $records;
        if ($scopeAccount) {
            $transactionIds = $entries->pluck('id')->all();
            $records = $records->filter(fn ($record) => ($record->data['account_id'] ?? null) === $accountId || ($record->data['payment_account_id'] ?? null) === $accountId
                || ($record->kind === 'tax_remittance' && in_array($record->data['transaction_id'] ?? null, $transactionIds, true)))->values();
        }
        $periodComparison['household_cards'] = $space->kind === 'household' && ! $planningOnly && ! $forecastMonth ? app(HouseholdCardsService::class)->build($records, $priorStart->toDateString(), $priorEnd->toDateString(), $today->toDateString(), $entries) : null;
        $plans = fn ($kind) => $records->where('kind', $kind)->map(fn ($r) => [...$r->data, 'id' => $r->id, 'name' => $r->name])->values()->all();
        $schedules = array_values(array_filter($plans('recurring'), fn ($r) => $r['confirmed']));
        $historySchedules = $schedules;
        if ($forecastMonth) {
            $commitments = app(CommitmentsService::class);
            $observations = $commitments->subscriptionObservations($reviewRecords);
            $schedules = array_filter($schedules, fn ($r) => ! $commitments->subscriptionStopped($observations, $r['merchant'], $r['account_id']));
        }
        foreach ($schedules as &$schedule) {
            if (empty($schedule['use_seasonal_estimates']) || $schedule['expense_type'] !== 'essential_variable') {
                continue;
            }
            $source = $entries->filter(fn ($e) => $e['account_id'] === $schedule['account_id'] && ! $e['face_punched'] && ClassificationService::merchant($e['merchant']) === ClassificationService::merchant($schedule['merchant']));
            if ($source->count() < 12 || CarbonImmutable::parse($source->min('date'))->diffInDays($today) < 365) {
                continue;
            }
            foreach ($source->groupBy(fn ($e) => (int) substr($e['date'], 5, 2)) as $month => $values) {
                $schedule['seasonal_amounts_cents'][$month] = Money::ratio((int) $values->sum('amount_cents'), 1, $values->count());
            }
        }
        unset($schedule);
        $debts = array_values(array_filter($plans('debt'), fn ($r) => $r['confirmed']));
        if ($forecastMonth && $scopeAccount && collect($debts)->contains(function ($debt) use ($allAccounts, $space) {
            $debtAccount = $allAccounts->firstWhere('id', $debt['account_id'] ?? null);

            return $debtAccount && $debtAccount->currency !== $space->currency;
        })) {
            return [...$response, 'notes' => ['A linked debt uses another currency. A cash projection needs the payment amount in this account’s currency.']];
        }
        foreach ($debts as &$debt) {
            $account = ($forecastMonth ? $allAccounts : $accounts)->firstWhere('id', $debt['account_id'] ?? null);
            if ($account && $account->balance_cents !== null) {
                $debt['balance_cents'] = max(0, $account->balance_cents - ($debt['opening_accrued_interest_cents'] ?? 0));
            }
        }
        unset($debt);
        $medical = app(MedicalSharingService::class)->summary($space, $records, $today);
        $debts = [...$debts, ...$medical['debts']];
        $installments = app(CashInstallmentService::class);
        $cashDates = $space->kind === 'household' ? $installments->events($records, $allAccounts, $medical, $today, $today->addMonthsNoOverflow(60)->endOfMonth()) : [];
        $installmentIds = $installments->paidIds($records, array_column($cashDates, 'notice_account_id'), $entries);
        $historyStart = $accounts->min('history_start');
        $days = $historyStart ? min(90, max(1, (int) CarbonImmutable::parse($historyStart)->diffInDays($today))) : 0;
        $historical = $entries->where('date', '>=', $today->subDays($days ?: 90)->toDateString())->where('date', '<', $today->toDateString());
        $sourceAmounts = \App\Models\Trajectory\Transaction::where('space_id', $space->id)->whereIn('id', $historical->pluck('id'))->pluck('amount_cents', 'id');
        $dailyByAccount = [];
        foreach ($historical as $entry) {
            if (! $entry['editable'] || $entry['face_punched'] || ! in_array($entry['flow'], ['income', 'expense', 'refund', 'owner_wages', 'owner_distribution'], true)) {
                continue;
            }
            $isRecurring = collect($historySchedules)->contains(fn ($r) => $r['account_id'] === $entry['account_id'] && ClassificationService::merchant($r['merchant']) === ClassificationService::merchant($entry['merchant']));
            if ($isRecurring || in_array($entry['id'], $installmentIds, true) || $entry['category'] === 'interest') {
                continue;
            }
            // Spending follows allocations; account cash/debt timing follows the complete source movement.
            $entry['amount_cents'] = (int) ($sourceAmounts[$entry['id']] ?? $entry['amount_cents']);
            $bucket = in_array($entry['flow'], ['expense', 'refund'], true) || $entry['amount_cents'] < 0 ? 'expense' : 'income';
            $dailyByAccount[$entry['account_id']] ??= ['income' => 0, 'expense' => 0, 'categories' => []];
            $dailyByAccount[$entry['account_id']][$bucket] += $entry['amount_cents'];
            if ($bucket === 'expense') {
                $dailyByAccount[$entry['account_id']]['categories'][$entry['category']] = ($dailyByAccount[$entry['account_id']]['categories'][$entry['category']] ?? 0) + $entry['amount_cents'];
            }
        }
        foreach ($dailyByAccount as $id => $budget) {
            foreach ($budget as $bucket => $sum) {
                $denominator = max(1, min(90, (int) ($accounts->firstWhere('id', $id)?->history_start?->diffInDays($today) ?? $days)));
                $dailyByAccount[$id][$bucket] = is_array($sum) ? array_map(fn ($v) => Money::ratio($v, 1, $denominator), $sum) : Money::ratio($sum, 1, $denominator);
            }
        }
        $seasonalSources = $seasonal ? app(HistoryService::class)->seasonal($entries->whereNotIn('id', $installmentIds), $accounts, $schedules, $today) : [];
        foreach ($seasonalSources as $id => $months) {
            $dailyByAccount[$id] ??= ['income' => 0, 'expense' => 0, 'categories' => []];
            $dailyByAccount[$id]['seasonal'] = $months;
        }
        $cash = app(CashBalanceSourceService::class)->currentCash($space, $allAccounts, $accountId);
        $blockers = [...$medical['issues'], ...($space->settings['coverage_notes'] ?? [])];
        if ($entries->contains('flow', EconomicActivityService::TAX_FLOW)) {
            $blockers[] = 'Sales-tax remittances are excluded from learned recurring operating costs. Future tax cash needs an explicit plan; no zero liability is inferred.';
        }
        if (! $economic->coverage($selected)['complete']) {
            $blockers[] = 'Some sales-tax economic components are unknown or need source review. Spending totals are unavailable until resolved.';
        }
        if ($accounts->whereIn('kind', ['cash', 'credit'])->contains(fn ($a) => ! $a->history_start || $a->history_start->gt($today->subDays(90)))) {
            $blockers[] = 'Some spending accounts have less than 90 days of history.';
        }
        if ($accounts->isEmpty()) {
            $blockers[] = 'Add an account with a current balance.';
        }
        if ($accounts->contains(fn ($a) => $a->balance_cents === null || (! $a->connection_id && ! $a->observed_at))) {
            $blockers[] = 'Some accounts have no observed balance.';
        }
        if ($accounts->contains(fn ($a) => $a->connection_id && $a->balance_cents !== null && ! $a->observed_at)) {
            $blockers[] = 'The bank did not supply an update time for some balances.';
        }
        if ($accounts->contains(fn ($a) => $a->observed_at?->lt($today->subDays(2)))) {
            $blockers[] = 'Some account balances are stale.';
        }
        foreach ($accounts->whereIn('kind', ['credit', 'loan']) as $a) {
            if (! collect($debts)->contains('account_id', $a->id)) {
                $blockers[] = 'Review payment terms for '.$a->name.'.';
            }
        }
        $unresolvedDeposits = \App\Models\Trajectory\Transaction::where('space_id', $space->id)->when($accountId !== null, fn ($q) => $q->where('account_id', $accountId))->where('reviewed', false)->where('flow', 'transfer')->where('amount_cents', '>', 0)->where('pending', false)->where('removed', false)->whereDate('posted_on', '>=', $today->subDays(90))->get()->filter(fn ($t) => preg_match('/DEPOSIT|CASHOUT/i', $t->source['original']['Original Statement'] ?? ''));
        if ($unresolvedDeposits->isNotEmpty()) {
            array_unshift($blockers, 'Incoming deposits need purpose review before relying on this forecast. Company income, medical shares, and transfers have different effects.');
        }
        // Verified next-payment notices fill cash timing only until full debt terms are known.
        // A matching debt plan already contains the payment and takes precedence.
        foreach ($installments->singleNotices($records) as $record) {
            $notice = [...$record->data, 'name' => $record->name, 'id' => $record->id];
            if (! $notice['confirmed'] || $notice['due_on'] <= $today->toDateString() || collect($debts)->contains('account_id', $notice['account_id']) || collect($schedules)->contains('id', $notice['recurring_record_id'] ?? null)) {
                continue;
            }
            $schedules[] = ['id' => $notice['id'], 'name' => $notice['name'], 'merchant' => '', 'account_id' => $notice['payment_account_id'] ?? 0, 'amount_cents' => -$notice['amount_cents'], 'debt_account_id' => $notice['account_id'], 'next_due_on' => $notice['due_on'], 'cadence' => 'once', 'expense_type' => 'fixed', 'category' => 'uncategorized', 'confirmed' => true];
        }
        $schedules = [...$schedules, ...$cashDates];
        // Unknown card terms must not turn card purchases into immediate cash spending.
        // Keep known liabilities and purchases, with no invented APR or future minimums.
        $forecastDebts = $debts;
        foreach ($accounts->whereIn('kind', ['credit', 'loan']) as $account) {
            if (! collect($debts)->contains('account_id', $account->id)) {
                $forecastDebts[] = ['account_id' => $account->id, 'kind' => $account->kind, 'balance_cents' => max(0, $account->balance_cents ?? 0), 'unknown_terms' => true];
            }
        }
        $projection = app(ProjectionService::class);
        $overdueBills = [];
        $replaced = array_filter(array_column($debts, 'recurring_record_id'));
        $forecastSchedules = $schedules;
        foreach ($schedules as $schedule) {
            if (in_array($schedule['id'], $replaced, true) || ($schedule['amount_cents'] ?? 0) >= 0 || ($schedule['next_due_on'] ?? '') >= $today->toDateString()) {
                continue;
            }
            $due = CarbonImmutable::parse($schedule['next_due_on']);
            $wasPaid = $entries->contains(fn ($entry) => $entry['account_id'] === $schedule['account_id']
                && $entry['amount_cents'] === $schedule['amount_cents']
                && ClassificationService::merchant($entry['merchant']) === ClassificationService::merchant($schedule['merchant'])
                && $entry['date'] >= $due->subDays(3)->toDateString()
                && $entry['date'] <= $today->toDateString());
            if ($wasPaid) {
                continue;
            }
            $overdueBills[] = ['date' => $schedule['next_due_on'], 'name' => $schedule['name'], 'amount_cents' => $schedule['amount_cents'], 'record_id' => $schedule['id'], 'estimated' => $schedule['expense_type'] === 'essential_variable', 'status' => 'overdue'];
            $forecastSchedules[] = [...$schedule, 'id' => 'overdue-'.$schedule['id'], 'next_due_on' => $today->addDay()->toDateString(), 'cadence' => 'once'];
        }
        if ($forecastMonth) {
            $scenario = $scenarioId ? $records->where('kind', 'scenario')->firstWhere('id', $scenarioId) : null;
            abort_if($scenarioId && ! $scenario, 404);
            $excludedBalances = app(CashBalanceSourceService::class)->excluded($space, $allAccounts);
            $cashAccounts = $accounts->where('kind', 'cash')->reject(fn ($a) => isset($excludedBalances[$a->id]));
            if ($cashAccounts->isEmpty() || (! $dailyByAccount && ! $schedules && ! $debts && ! $scenario)) {
                return [...$response, 'notes' => ['Add a current cash source and posted activity or a confirmed payment schedule to project this month.']];
            }
            $amounts = $projection->forecast($cash, $dailyByAccount, $forecastSchedules, $forecastDebts, $plans('goal'), $scenario?->data ?? [], $today,
                medicalReserves: $medical['reserves'], throughMonth: $requestedMonth)['calendar'];
            $previousMonth = $requestedMonth->subMonthNoOverflow()->format('Y-m');
            $priorYear = $requestedMonth->subYearNoOverflow()->format('Y-m');
            $freshCash = $cashAccounts->every(fn ($a) => $a->balance_cents !== null && $a->observed_at && $a->observed_at->betweenIncluded($today->subDays(2), CarbonImmutable::now($space->timezone)));
            $incompleteDebt = $accounts->whereIn('kind', ['credit', 'loan'])->contains(function ($account) use ($debts, $schedules, $dailyByAccount): bool {
                if ($account->balance_cents === null) {
                    return true;
                }
                if (collect($debts)->contains('account_id', $account->id)) {
                    return false;
                }

                return $account->balance_cents > 0 || ($account->kind === 'credit' && (
                    ($dailyByAccount[$account->id]['expense'] ?? 0) < 0
                    || collect($schedules)->contains(fn ($schedule) => $schedule['account_id'] === $account->id && $schedule['amount_cents'] < 0)
                ));
            });
            $hasHistory = $historical->contains(fn ($entry) => $entry['editable'] && in_array($entry['flow'], ['expense', 'income', 'refund', 'owner_wages', 'owner_distribution'], true));
            if (! $freshCash) {
                $blockers[] = 'Ending cash needs a dated balance within the past two days for every included cash account.';
            }
            if ($incompleteDebt) {
                $blockers[] = 'A credit or loan balance or repayment schedule is missing. Debt payments, net cash flow and ending cash are unavailable.';
            }
            if (! $hasHistory) {
                $blockers[] = 'No recent posted history is available to estimate everyday cash flow. The listed schedules cover only planned amounts.';
            }
            $scheduledIncome = collect($schedules)->contains(fn ($r) => $r['amount_cents'] > 0) || ($scenario?->data['additional_monthly_income_cents'] ?? 0) > 0;
            foreach ($amounts as &$period) {
                if (! $hasHistory) {
                    $period['other_expenses_cents'] = null;
                    $period['net_cash_flow_cents'] = null;
                    if (! $scheduledIncome) {
                        $period['income_cents'] = null;
                    }
                }
                if ($incompleteDebt) {
                    $period['debt_payments_cents'] = null;
                    $period['net_cash_flow_cents'] = null;
                }
                if (! $freshCash || ! $hasHistory || $incompleteDebt) {
                    $period['ending_cash_cents'] = null;
                }
            }
            unset($period);

            return [...$response, 'scenario_name' => $scenario?->name, 'selected' => $amounts[$forecastMonth],
                'previous' => isset($amounts[$previousMonth]) ? ['month' => $previousMonth, ...$amounts[$previousMonth]] : null,
                'prior_year' => isset($amounts[$priorYear]) ? ['month' => $priorYear, ...$amounts[$priorYear]] : null,
                'notes' => array_values(array_unique($blockers))];
        }
        $runwayThrough = $planningOnly && $space->kind === 'household' && ! $scopeAccount ? $today->addYear()->endOfYear() : null;
        $baseline = $projection->forecast($cash, $dailyByAccount, $forecastSchedules, $forecastDebts, $plans('goal'), [], $today, 60, $medical['reserves'], dailyThrough: $runwayThrough);
        $scenario = $scenarioId ? $records->where('kind', 'scenario')->firstWhere('id', $scenarioId) : null;
        if ($scenarioId) {
            abort_unless($scenario, 404);
        }
        $comparison = $scenario ? $projection->forecast($cash, $dailyByAccount, $forecastSchedules, $forecastDebts, $plans('goal'), $scenario->data, $today, 60, $medical['reserves']) : null;
        $bills = $overdueBills;
        foreach ($schedules as $schedule) {
            if (in_array($schedule['id'], $replaced, true)) {
                continue;
            }
            foreach ($projection->occurrences($schedule, $today, $today->addDays(45)) as $date) {
                $bills[] = ['date' => $date, 'name' => $schedule['name'], 'amount_cents' => $schedule['seasonal_amounts_cents'][(int) substr($date, 5, 2)] ?? $schedule['amount_cents'], 'record_id' => $schedule['id'], 'estimated' => $schedule['expense_type'] === 'essential_variable', 'status' => 'upcoming'];
            }
        }
        foreach ($debts as $debt) {
            if (($debt['kind'] ?? '') === 'medical') {
                foreach ($projection->debt($debt)['rows'] as $payment) {
                    if ($payment['date'] <= $today->addDays(45)->toDateString()) {
                        $bills[] = ['date' => $payment['date'], 'name' => $debt['name'], 'amount_cents' => -$payment['payment_cents'], 'record_id' => $debt['id'], 'estimated' => true];
                    }
                }

                continue;
            }
            foreach ($projection->occurrences([...$debt, 'cadence' => $debt['cash_cadence'] ?? $debt['payment_cadence'] ?? 'monthly', 'next_due_on' => $debt['cash_next_due_on'] ?? $debt['next_due_on']], $today, $today->addDays(45)) as $date) {
                $bills[] = ['date' => $date, 'name' => $debt['name'], 'amount_cents' => -($debt['cash_payment_cents'] ?? ($debt['payment_cents'] + ($debt['escrow_cents'] ?? 0) + ($debt['fees_cents'] ?? 0))), 'record_id' => $debt['id'], 'estimated' => true];
            }
        }
        usort($bills, fn ($a, $b) => strcmp($a['date'], $b['date']));
        if ($planningOnly) {
            abort_unless($viewer, 403);
            $context = app(VisualContextService::class)->build($viewer, $space, $accountId);
            $planning = app(PlanningService::class)->build($space, $entries, $records, $accounts, $start, $end, $baseline);
            $household = $space->kind === 'household' && ! $scopeAccount
                ? app(HouseholdTrajectoryService::class)->build($space, $accounts, $entries, $records, $planning, $medical, $today)
                : null;
            $runwayBaseline = $baseline;
            if ($household && ! $seasonal && $entries->where('reviewed', true)->whereIn('flow', ['expense', 'refund'])->isNotEmpty()) {
                $seasonalRunway = app(HistoryService::class)->seasonal($entries->where('reviewed', true)->whereNotIn('id', $installmentIds), $accounts, $schedules, $today);
                if ($seasonalRunway !== []) {
                    foreach ($seasonalRunway as $id => $months) {
                        $dailyByAccount[$id] ??= ['income' => 0, 'expense' => 0, 'categories' => []];
                        $dailyByAccount[$id]['seasonal'] = $months;
                    }
                    $runwayBaseline = $projection->forecast($cash, $dailyByAccount, $forecastSchedules, $forecastDebts, $plans('goal'), [], $today, 24,
                        $medical['reserves'], dailyThrough: $runwayThrough);
                }
            }

            return [...$context,
                'projection' => 'plan_context',
                'available' => [...$context['available'], 'planning'],
                'range' => ['key' => $range, 'start' => $start->toDateString(), 'end' => $end->toDateString()],
                'planning' => $planning,
                ...($household ? [
                    'debt_payoff' => app(DebtPayoffPlanService::class)->current($space),
                    'household_trajectory' => $household,
                    'monthly_plan_version' => $space->settings['monthly_plan_version'] ?? 0,
                    'household_runway' => app(HouseholdRunwayService::class)->build($space, $viewer, $accounts, $records, $entries, $household,
                        [...$runwayBaseline, 'complete_debt_balances' => $forecastDebts !== [] && ! $planning['debt_strategy']['missing'] && count($forecastDebts) === count($debts)], $today),
                ] : []),
                'workspace_settings' => array_intersect_key($space->settings ?? [], array_flip(['income_categories', 'flexible_monthly_cents', 'debt_extra_cents', 'debt_target_months'])),
            ];
        }
        $spending = $economic->expenses($selected);
        $incomeSources = app(IncomeSourceService::class)->summarize($selected, $space->settings['income_categories'] ?? []);
        $income = $incomeSources['earned_income_cents'];
        $categories = $spending->groupBy('category')->map(fn ($rows, $category) => ['category' => $category, 'amount_cents' => -(int) $rows->sum('amount_cents'), 'ids' => $rows->pluck('id')->all()])->values()->all();
        $dailySeries = $selected->groupBy('date')->map(function ($rows, $date) use ($economic): array {
            $income = app(IncomeSourceService::class)->summarize($rows)['earned_income_cents'];

            return ['date' => $date, 'income_cents' => $income, 'spending_cents' => $economic->total($rows)];
        })->values()->all();
        $planning = app(PlanningService::class)->build($space, $entries, $records, $accounts, $start, $end, $baseline);
        $incomeService = app(IncomeSourceService::class);
        $incomeRunway = collect($baseline['daily'])->groupBy(fn (array $row) => substr($row['date'], 0, 7))->map(function ($rows) use ($entries, $incomeService, $space, $planning): array {
            $first = CarbonImmutable::parse($rows->min('date'), $space->timezone);
            $last = CarbonImmutable::parse($rows->max('date'), $space->timezone);
            $prior = $entries->where('date', '>=', $first->subYearNoOverflow()->toDateString())
                ->where('date', '<=', $last->subYearNoOverflow()->toDateString())->values();
            $priorIncome = $incomeService->summarize($prior, $space->settings['income_categories'] ?? []);
            $priorIncomeIds = collect($priorIncome['sources'])->where('counts_as_income', true)->pluck('ids')->flatten()->values()->all();

            return [
                'date' => $last->toDateString(),
                'from' => $first->toDateString(),
                'through' => $last->toDateString(),
                'outflow_cents' => (int) $rows->sum('outflow_cents'),
                'recent_income_cents' => (int) $rows->sum('income_cents'),
                'plan_income_cents' => Money::ratio($planning['expected_monthly_cents'], $first->diffInDays($last) + 1, $last->daysInMonth),
                // No row means unavailable history; zero means a reviewed period
                // with no earned income. Never turn missing history into income.
                'last_year_income_cents' => $prior->isEmpty() ? null : $priorIncome['earned_income_cents'],
                'last_year_income_ids' => $priorIncomeIds,
                'has_last_year_evidence' => $prior->isNotEmpty(),
            ];
        })->values()->all();
        $interestStatements = $plans('interest_statement');
        $interestService = app(InterestService::class);
        $interest = $economic->expenses($entries)->where('category', 'interest')->where('flow', 'expense');
        $debtRows = [];
        foreach ($debts as $debt) {
            $debtInterest = empty($debt['account_id']) ? collect() : $interest->where('account_id', $debt['account_id']);
            $debtStatements = array_values(array_filter($interestStatements, fn ($s) => $s['account_id'] === ($debt['account_id'] ?? null)));
            $payoff = $projection->debt($debt);
            $extra = $projection->debt($debt, $debt['kind'] === 'medical' ? 0 : ($scenario?->data['extra_debt_payment_cents'] ?? 0));
            $debtRows[] = [...$debt, 'projection' => $payoff, 'recorded_interest_cents' => $interestService->total($debtInterest, $debtStatements), 'selected_interest_cents' => $interestService->total($debtInterest, $debtStatements, $start->toDateString(), $end->toDateString()), 'ytd_interest_cents' => $interestService->total($debtInterest, $debtStatements, $today->startOfYear()->toDateString(), $today->toDateString()), 'interest_savings_cents' => $payoff['interest_cents'] !== null && $extra['interest_cents'] !== null ? $payoff['interest_cents'] - $extra['interest_cents'] : null];
        }
        $interestByAccount = $accounts->whereIn('kind', ['credit', 'loan'])->map(function ($account) use ($interest, $interestStatements, $interestService, $start, $end, $today) {
            $charges = $interest->where('account_id', $account->id);
            $statements = array_values(array_filter($interestStatements, fn ($s) => $s['account_id'] === $account->id));

            return ['account_id' => $account->id, 'name' => $account->name, 'recorded_cents' => $interestService->total($charges, $statements), 'selected_cents' => $interestService->total($charges, $statements, $start->toDateString(), $end->toDateString()), 'ytd_cents' => $interestService->total($charges, $statements, $today->startOfYear()->toDateString(), $today->toDateString()), 'ids' => $charges->pluck('id')->all(), 'has_evidence' => $charges->isNotEmpty() || count($statements) > 0];
        })->values()->all();
        $quotes = $records->contains('kind', 'metal') ? app(MetalsService::class)->quotes() : ['status' => 'not_requested', 'prices' => []];
        $metals = array_map(fn ($lot) => [...$lot, ...app(MetalsService::class)->value($lot, $quotes['prices'][$lot['metal']]['price_cents'] ?? null)], $plans('metal'));
        $assets = $plans('asset');
        $debtAccounts = $accounts->whereIn('kind', ['credit', 'loan']);
        $investments = $accounts->where('kind', 'investment');
        $unlinkedDebts = collect($debts)->filter(fn ($debt) => empty($debt['account_id']));
        $hasValuations = $accounts->contains(fn ($account) => $account->balance_cents !== null && $account->currency === $space->currency)
            || collect([...$assets, ...$metals])->contains(fn ($asset) => isset($asset['value_cents'])) || $unlinkedDebts->isNotEmpty();
        $unknownBalance = fn ($account) => $account->balance_cents === null || $account->currency !== $space->currency;
        $liabilities = $hasValuations && ! $debtAccounts->contains($unknownBalance)
            ? (int) $debtAccounts->sum('balance_cents') + (int) $unlinkedDebts->sum('balance_cents') : null;
        $otherAssets = $hasValuations && ! $investments->contains($unknownBalance) && ! collect([...$assets, ...$metals])->contains(fn ($asset) => ! isset($asset['value_cents']))
            ? (int) $investments->sum('balance_cents') + (int) collect($assets)->sum('value_cents') + (int) collect($metals)->sum('value_cents') : null;
        // A credit-only selection has no cash component. A selected cash account without a balance is unknown.
        $assetTotal = $otherAssets !== null && ($cash !== null || $accounts->where('kind', 'cash')->isEmpty()) ? ($cash ?? 0) + $otherAssets : null;
        $netWorth = $assetTotal !== null && $liabilities !== null ? $assetTotal - $liabilities : null;
        $netComplete = $netWorth !== null && empty($space->settings['coverage_notes'] ?? []) && empty($medical['issues']);
        $recommendations = [];
        $waste = $economic->expenses($historical)->where('bullshit_spending', true);
        foreach ($waste->groupBy('category') as $category => $rows) {
            $monthly = Money::ratio(max(0, -(int) $rows->sum('amount_cents')), 30, max(1, $days));
            if ($monthly === 0) {
                continue;
            }
            $recommendations[] = ['title' => 'Reduce '.$category, 'category' => $category, 'monthly_savings_cents' => $monthly, 'yearly_cash_impact_cents' => $monthly * 12, 'evidence_ids' => $rows->pluck('id')->all(), 'explanation' => 'Based on your Bullshit Spending profile and the observed period.'];
        }
        $goals = array_map(function ($goal) use ($today): array {
            $remaining = max(0, $goal['target_cents'] - $goal['saved_cents']);
            $monthsLeft = max(1, (int) ceil($today->diffInMonths(CarbonImmutable::parse($goal['target_on']), false)));

            return [...$goal, 'remaining_cents' => $remaining, 'required_monthly_cents' => Money::ratio($remaining, 1, $monthsLeft), 'on_track' => $remaining === 0 || ($goal['target_on'] >= $today->toDateString() && $remaining <= $goal['monthly_cents'] * $monthsLeft)];
        }, $plans('goal'));

        $recurringSuggestions = $this->recurringSuggestions($entries, $plans('recurring'));
        $homeReview = app(HomeReviewService::class)->suggestions($space, $entries, $selected, $reviewRecords, $end->toDateString(), $allAccounts);
        foreach ($homeReview as &$actions) {
            $actions = array_map(fn ($action) => [...$action, 'fingerprint' => HomeReviewService::fingerprint($action)], $actions);
        }
        unset($actions);
        $decisionSupport = $scopeAccount ? null : app(DecisionSupportService::class)->build($space, $entries, $records, $planning, $bills, $recurringSuggestions, $today, $viewer);
        $business = ! $scopeAccount && $space->kind === 'business' ? $this->business($space, $start, $end, $records, $selected, $accountingBasis) : null;
        $questionSummary = $scopeAccount ? null : app(QuestionSummaryService::class)->build($space, $entries, $records, $accounts, $planning, $start, $end, $today, $viewer, $decisionSupport ?? [], $business['ledger'] ?? []);

        return [
            'monthly_bills' => app(MonthlyBillsService::class)->build($space, $records, $entries, $allAccounts, $today, $viewer, $accountId, $end->format('Y-m')),
            'space' => $space->only(['id', 'name', 'kind', 'currency', 'timezone']), 'range' => ['key' => $range, 'start' => $start->toDateString(), 'end' => $end->toDateString()],
            'account_options' => $allAccounts->map(fn ($account) => $account->only(['id', 'name', 'kind']))->values()->all(),
            'scope_filter' => ['account_id' => $accountId, 'label' => $scopeAccount?->name ?? 'All accounts'],
            'period_comparison' => $periodComparison,
            'period_balances' => [
                'cash_cents' => $end->lt($today) ? ($periodSnapshot?->data['imported_cash_cents'] ?? $periodSnapshot?->data['cash_cents'] ?? null) : $cash,
                'net_worth_cents' => $end->lt($today) ? ($periodSnapshot?->data['net_worth_cents'] ?? null) : $netWorth,
            ],
            'unresolved_deposits' => ['amount_cents' => (int) $unresolvedDeposits->sum('amount_cents'), 'ids' => $unresolvedDeposits->pluck('id')->all()],
            'summary' => ['income_cents' => (int) $income, 'spending_cents' => $economic->total($selected), 'cash_cents' => $cash, 'net_worth_cents' => $netWorth, 'net_worth_complete' => $netComplete, 'assets_cents' => $assetTotal, 'other_assets_cents' => $otherAssets, 'liabilities_cents' => $liabilities, 'review_count' => $entries->where('reviewed', false)->count(), 'selected_interest_cents' => $interestService->total($interest, $interestStatements, $start->toDateString(), $end->toDateString()), 'ytd_interest_cents' => $interestService->total($interest, $interestStatements, $today->startOfYear()->toDateString(), $today->toDateString()), 'recorded_interest_cents' => $interestService->total($interest, $interestStatements), 'projected_interest_cents' => count($forecastDebts) > count($debts) || collect($debtRows)->contains(fn ($d) => $d['projection']['interest_cents'] === null) ? null : (int) collect($debtRows)->sum(fn ($d) => $d['projection']['interest_cents'])],
            'coverage' => ['history_days' => $days, 'provisional' => $days < 90 || count($blockers) > 0, 'blockers' => $blockers, 'history_start' => $historyStart?->toDateString()],
            'accounts' => array_values(array_filter(app(CashBalanceSourceService::class)->accountPayload($space, $allAccounts), fn ($account) => $accountId === null || $account['id'] === $accountId)),
            'cash_source_version' => app(CashBalanceSourceService::class)->version($space),
            'connections' => $this->accountConnections($space, $accounts),
            'medical' => $space->kind === 'household' ? $medical : null,
            'household_cards' => $space->kind === 'household' ? app(HouseholdCardsService::class)->build($records, $start->toDateString(), $end->toDateString(), $today->toDateString(), $entries) : null,
            'card_activity' => app(CardActivityService::class)->build($space, $accounts, $records, $start->toDateString(), $end->toDateString(), $viewer, $range === 'all'),
            'lender_interest_ytd' => app(LenderInterestYtdService::class)->build($space, $accounts, $records, $start->toDateString(), $end->toDateString(), $viewer),
            'interest_by_account' => $interestByAccount, 'interest_statements' => $interestStatements,
            'commitments' => app(CommitmentsService::class)->summary($records, $entries, $accounts, $today),
            'history' => app(HistoryService::class)->summarize($entries, $accounts, $today),
            'seasonality' => ['enabled' => $seasonal, 'sources' => $seasonalSources],
            // The review queue deliberately reaches beyond the reporting range so a
            // user can finish categorizing older imports without changing dates.
            'unexpected_expenses' => ['from' => $unexpectedFrom->toDateString(), 'through' => $unexpectedThrough->toDateString(), 'total_cents' => -(int) $unexpected->sum('amount_cents'), 'count' => $unexpected->count(), 'ids' => $unexpected->pluck('id')->all(), 'items' => $unexpected->take(5)->values()->all()],
            'transactions' => $selected->reverse()->values()->all(),
            'review_transactions' => $entries->where('reviewed', false)->reverse()->take(250)->values()->all(),
            'decision_inbox' => $viewer && ! $accountId && CategoryMemory::enabled($space)
                ? app(ReviewInbox::class)->build($space, $entries, $viewer) : null,
            'review_suggestions' => app(ReviewSuggestionService::class)->forEntries($selected),
            'anomalies' => app(AnomalyService::class)->detect($space, $entries),
            'planning' => $planning,
            ...($space->kind === 'household' && ! $scopeAccount ? ['debt_payoff' => app(DebtPayoffPlanService::class)->current($space)] : []),
            'decision_support' => $decisionSupport,
            'question_summary' => $questionSummary,
            'support_business_options' => $questionSummary['business_options'] ?? [],
            'debt_planner' => app(DebtScenarioSourceService::class)->build($space, 0, $accountId),
            'income_runway' => $incomeRunway,
            'economic_coverage' => $economic->coverage($selected),
            'sales_tax' => app(SalesTaxService::class)->build($space, $selected, $records, $accounts),
            'money_flow' => app(MoneyFlowService::class)->build($space, $selected, $accounts, ['provisional' => $days < 90 || count($blockers) > 0, 'history_start' => $historyStart?->toDateString()], $entries, $start->toDateString(), $end->toDateString(), $viewer),
            'tax_review' => app(TaxReviewService::class)->review($space, $selected, $records),
            'income_sources' => $incomeSources,
            'categories' => $categories, 'daily_series' => $dailySeries,
            'spending_analysis' => ['largest_transactions' => $spending->where('amount_cents', '<', 0)->sortBy('amount_cents')->take(10)->values()->all(), 'transaction_count' => $spending->where('amount_cents', '<', 0)->pluck('id')->unique()->count(), 'refund_cents' => (int) $spending->where('amount_cents', '>', 0)->sum('amount_cents')],
            'debt_suggestions' => array_values(array_filter(app(PlaidService::class)->debtSuggestions($space), fn ($row) => $accountId === null || (int) $row['account_id'] === $accountId)), 'forecast' => $baseline, 'comparison' => $comparison, 'bills' => $bills, 'goals' => $goals, 'debts' => $debtRows, 'assets' => $assets, 'metals' => $metals, 'quotes' => $quotes,
            'recommendations' => $recommendations, 'recurring_suggestions' => $recurringSuggestions, 'home_review' => $homeReview,
            'records' => $records->whereNotIn('kind', ['payroll'])->values()->all(),
            'cash_history' => $scopeAccount ? [] : Snapshot::where('space_id', $space->id)->orderBy('observed_on')->get()->filter(fn ($s) => isset($s->data['imported_cash_cents']))->map(fn ($s) => ['date' => $s->observed_on->toDateString(), 'cash_cents' => $s->data['imported_cash_cents'], 'accounts' => $s->data['imported_cash_accounts'], 'source' => $s->data['cash_source']])->values()->all(),
            'net_worth_history' => $scopeAccount ? [] : Snapshot::where('space_id', $space->id)->orderBy('observed_on')->get()->filter(fn ($s) => isset($s->data['net_worth_cents']))->map(fn ($s) => ['date' => $s->observed_on->toDateString(), ...$s->data])->values()->all(),
            'business' => $business,
            'providers' => ['plaid' => app(PlaidService::class)->linkReady($space), 'plaid_sync' => app(PlaidService::class)->ready(), 'simplefin' => app(SimpleFinService::class)->linkReady($space), 'metals' => filled(config('trajectory.goldapi_key')), 'sms' => (bool) config('trajectory.sms_enabled')],
            'settings' => [
                'discretionary_categories' => $space->settings['discretionary_categories'] ?? config('trajectory.discretionary_defaults'),
                'pending_bank_connections' => $space->settings['pending_bank_connections'] ?? [],
            ],
            'definitions' => config('trajectory_records'), 'category_options' => app(WorkspaceService::class)->categories($space),
            'workspace_settings' => array_intersect_key($space->settings ?? [], array_flip(['income_categories', 'income_expectations', 'tax_profile', 'flexible_monthly_cents', 'debt_extra_cents', 'debt_target_months'])),
        ];
    }

    public function recurringSuggestions($entries, array $schedules, ?int $limit = 30): array
    {
        $suggestions = [];
        foreach ($entries->filter(fn ($e) => $e['editable'] && ! $e['face_punched'] && PaymentPatternService::identity($e['merchant']) !== null && in_array($e['flow'], ['expense', 'income'], true))->keyBy('id')->groupBy(fn ($e) => $e['account_id'].':'.$e['flow'].':'.PaymentPatternService::identity($e['merchant'])) as $rows) {
            if ($rows->count() < 3) {
                continue;
            }
            $rows = $rows->sortBy('date')->values();
            $last = $rows->last();
            if (collect($schedules)->contains(fn ($r) => $r['account_id'] === $last['account_id'] && ClassificationService::merchant($r['merchant']) === ClassificationService::merchant($last['merchant']))) {
                continue;
            }
            $cadence = PaymentPatternService::cadence($rows->pluck('date')->all(), $rows->pluck('amount_cents')->unique()->count() === 1);
            if (! $cadence) {
                continue;
            }
            $anchor = CarbonImmutable::parse($last['date']);
            $next = match ($cadence) {
                'weekly' => $anchor->addWeek(), 'biweekly' => $anchor->addWeeks(2),
                'quarterly' => $anchor->addMonthsNoOverflow(3), 'yearly' => $anchor->addYearNoOverflow(),
                default => $anchor->addMonthNoOverflow(),
            };
            $suggestions[] = ['name' => $last['merchant'], 'data' => ['merchant' => $last['merchant'], 'account_id' => $last['account_id'], 'amount_cents' => Money::ratio((int) $rows->sum('amount_cents'), 1, $rows->count()), 'next_due_on' => $next->toDateString(), 'cadence' => $cadence, 'category' => $last['category'], 'expense_type' => $rows->pluck('amount_cents')->unique()->count() === 1 ? 'fixed' : 'essential_variable', 'confirmed' => false], 'evidence_ids' => $rows->pluck('id')->all()];
        }

        return $limit === null ? $suggestions : array_slice($suggestions, 0, $limit);
    }

    private function business(Space $space, CarbonImmutable $start, CarbonImmutable $end, $records, $entries, string $accountingBasis = 'accrual', bool $planningOnly = false): array
    {
        $accounting = app(ProfitLossReportService::class)->build($space, $start, $end, $entries, $accountingBasis);
        $ledger = $accounting['ledger'];
        $channels = app(SalesChannelSummaryService::class)->forTrajectory($space->tenant_id, $start, $end->endOfDay());
        $payroll = $records->where('kind', 'payroll')->filter(fn ($r) => $r->data['reviewed'] && $r->data['period_end'] >= $start->toDateString() && $r->data['period_end'] <= $end->toDateString())->map(fn ($r) => ['id' => $r->id, ...$r->data, 'total_cents' => array_sum(array_intersect_key($r->data, array_flip(['wages_cents', 'overtime_cents', 'employer_taxes_cents', 'benefits_cents', 'contractor_cents'])))])->values();
        $materials = FieldServiceMaterial::query()->forTenantId($space->tenant_id)->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'quantity' => $m->quantity, 'used_quantity' => $m->used_quantity, 'unit' => $m->unit, 'unit_cost_cents' => $m->unit_cost === null ? null : Money::cents($m->unit_cost), 'consumed_cost_cents' => $m->unit_cost === null || $m->used_quantity === null ? null : Money::cents((string) BigDecimal::of($m->unit_cost)->multipliedBy($m->used_quantity ?? 0))])->all();
        $insights = $payroll->filter(fn ($r) => $r['overtime_cents'] > 0)->map(fn ($r) => ['title' => 'Review overtime for '.$r['employee'], 'cost_cents' => $r['overtime_cents'], 'record_id' => $r['id'], 'explanation' => 'Check scheduling and workload before changing staffing. This is observed overtime cost, not guaranteed savings.'])->values()->all();

        $previousPayroll = $records->where('kind', 'payroll')->filter(fn ($r) => $r->data['reviewed'] && $r->data['period_end'] < $start->toDateString());
        foreach ($payroll as $current) {
            $previous = $previousPayroll->filter(fn ($r) => $r->data['employee'] === $current['employee'])->sortByDesc(fn ($r) => $r->data['period_end'])->first();
            if (! $previous) {
                continue;
            }
            $oldDays = CarbonImmutable::parse($previous->data['period_start'])->diffInDays(CarbonImmutable::parse($previous->data['period_end']));
            $newDays = CarbonImmutable::parse($current['period_start'])->diffInDays(CarbonImmutable::parse($current['period_end']));
            if ($oldDays !== $newDays) {
                continue;
            }
            foreach (['wages_cents' => 'wages', 'employer_taxes_cents' => 'employer taxes', 'benefits_cents' => 'benefits'] as $key => $label) {
                $increase = $current[$key] - $previous->data[$key];
                if ($increase > 0) {
                    $insights[] = ['title' => 'Review increased '.$label.' for '.$current['employee'], 'cost_cents' => $increase, 'record_id' => $current['id'], 'explanation' => 'Increase against the previous available payroll period of equal length. Verify the source and workload; this is a cost driver, not automatic waste.'];
                }
            }
        }

        return ['profit_loss' => $accounting['profit_loss'], 'ledger' => $ledger, 'channels' => $channels, 'payroll' => $payroll->all(), 'materials' => $materials, 'insights' => $insights, 'reliance' => app(ProjectionService::class)->reliance($records->where('kind', 'reliance')->last()?->data ?? [])];
    }
}
