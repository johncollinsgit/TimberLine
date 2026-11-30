<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Jobs\Trajectory\SyncBank;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Invite;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Services\Trajectory\DashboardService;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\MetalsService;
use App\Services\Trajectory\Money;
use App\Services\Trajectory\PlaidService;
use App\Services\Trajectory\RecordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TrajectoryController extends Controller
{
    public function index(Request $request, FinanceAccess $access)
    {
        abort_unless(config('trajectory.enabled'), 404);

        return response()->view('trajectory.index', ['spaces' => $access->spaces($request->user())])->header('Cache-Control', 'private, no-store');
    }

    public function sessionToken(Request $request)
    {
        abort_unless(config('trajectory.enabled'), 404);
        abort_unless($request->header('X-Trajectory-Viewer') === (string) $request->user()->getAuthIdentifier(), 403, 'Your signed-in account changed. Reopen this page before saving.');

        return response()->json(['csrf_token' => $request->session()->token()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function dashboard(Request $request, Space $space, FinanceAccess $access, DashboardService $dashboard)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['range' => ['nullable', Rule::in(['day', 'week', 'month', 'quarter', 'year', 'all', 'custom'])], 'scenario_id' => ['nullable', 'integer'], 'account_id' => 'sometimes|nullable|integer|min:1', 'from' => 'required_if:range,custom|nullable|date_format:Y-m-d|before_or_equal:today|after_or_equal:1900-01-01', 'through' => 'required_if:range,custom|nullable|date_format:Y-m-d|after_or_equal:from|before_or_equal:today', 'seasonal' => 'sometimes|boolean', 'accounting_basis' => ['sometimes', Rule::in(['cash', 'accrual'])]]);

        return response()->json([...$dashboard->build($space, $data['range'] ?? 'month', $data['scenario_id'] ?? null, $data['from'] ?? null, $data['through'] ?? null, (bool) ($data['seasonal'] ?? false), $request->user(), isset($data['account_id']) ? (int) $data['account_id'] : null, $data['accounting_basis'] ?? 'accrual'),
            'review_email' => app(\App\Services\Trajectory\ReviewEmailService::class)->preferences($request->user(), $space),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function planContext(Request $request, Space $space, FinanceAccess $access, DashboardService $dashboard)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['range' => ['nullable', Rule::in(['day', 'week', 'month', 'quarter', 'year', 'all', 'custom'])], 'scenario_id' => ['nullable', 'integer'], 'account_id' => 'sometimes|nullable|integer|min:1', 'from' => 'required_if:range,custom|nullable|date_format:Y-m-d|before_or_equal:today|after_or_equal:1900-01-01', 'through' => 'required_if:range,custom|nullable|date_format:Y-m-d|after_or_equal:from|before_or_equal:today', 'seasonal' => 'sometimes|boolean']);

        return response()->json($dashboard->build($space, $data['range'] ?? 'month', $data['scenario_id'] ?? null, $data['from'] ?? null, $data['through'] ?? null, (bool) ($data['seasonal'] ?? false), $request->user(), isset($data['account_id']) ? (int) $data['account_id'] : null, planningOnly: true))
            ->header('Cache-Control', 'private, no-store');
    }

    public function reviewEmailPreferences(Request $request, Space $space, FinanceAccess $access, \App\Services\Trajectory\ReviewEmailService $emails)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['frequency' => 'required|in:off,daily,weekly', 'timezone' => 'required|timezone']);

        return response()->json($emails->save($request->user(), $space, $data['frequency'], $data['timezone']))->header('Cache-Control', 'private, no-store');
    }

    public function evidence(Request $request, Space $space, FinanceAccess $access, LedgerService $ledger)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['ids' => 'required_without_all:date,account_id|array|min:1|max:5000', 'ids.*' => 'integer', 'date' => 'required_without_all:ids,account_id|date_format:Y-m-d|before_or_equal:today', 'account_id' => 'sometimes|integer', 'cash_movement' => 'sometimes|boolean', 'credit_movement' => 'sometimes|boolean', 'economic_costs' => 'sometimes|boolean', 'economic_category' => ['sometimes', Rule::in([...app(\App\Services\Trajectory\WorkspaceService::class)->categories($space), 'sales_tax_principal'])], 'economic_categories' => 'sometimes|array|min:1|max:3', 'economic_categories.*' => ['string', 'distinct', Rule::in(['interest', 'tax_penalties', 'tax_fees'])]]);

        if (isset($data['account_id'])) {
            Account::where('space_id', $space->id)->findOrFail($data['account_id']);
        }

        abort_if((int) ($data['cash_movement'] ?? false) + (int) ($data['credit_movement'] ?? false) + (int) ($data['economic_costs'] ?? false) > 1, 422, 'Choose one evidence basis: bank cash, card activity or economic costs.');
        if ($data['credit_movement'] ?? false) {
            abort_unless(isset($data['account_id']), 422, 'Choose an owned credit account for card activity.');

            return response()->json(app(\App\Services\Trajectory\CardActivityService::class)->evidence($request->user(), $space, (int) $data['account_id'], $data['ids'] ?? null, $data['date'] ?? null))->header('Cache-Control', 'private, no-store');
        }
        $entries = $ledger->entries($space, $data['date'] ?? null, $data['date'] ?? null, $data['ids'] ?? null, $data['account_id'] ?? null, $request->user());
        if ($data['economic_costs'] ?? false) {
            $entries = app(\App\Services\Trajectory\EconomicActivityService::class)->evidence(collect($entries), $data['economic_category'] ?? null, $data['economic_categories'] ?? null);
        }
        if ($data['cash_movement'] ?? false) {
            $entries = app(\App\Services\Trajectory\MoneyFlowService::class)->cashEvidence($space, $entries, $data['ids'] ?? null, $data['account_id'] ?? null, $data['date'] ?? null);
        }

        return response()->json($entries)->header('Cache-Control', 'private, no-store');
    }

    public function account(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['name' => 'required|string|max:160', 'kind' => ['required', Rule::in(['cash', 'credit', 'loan', 'investment'])], 'balance_cents' => 'required|integer|between:-100000000000,100000000000', 'observed_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'history_start' => 'nullable|date_format:Y-m-d|before_or_equal:today']);
        $account = Account::create(['space_id' => $space->id, 'source_key' => 'manual:'.Str::uuid(), 'name' => $data['name'], 'kind' => $data['kind'], 'balance_cents' => $data['balance_cents'], 'observed_at' => $data['observed_on'], 'history_start' => $data['history_start'] ?? null]);
        Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'account_created', 'record_id' => $account->id]);

        return response()->json($account, 201);
    }

    public function updateAccount(Request $request, Space $space, Account $account, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($account->space_id === $space->id, 404);
        if (array_key_exists('replacement_account_id', $request->all())) {
            $data = $request->validate([
                'replacement_account_id' => 'present|nullable|integer',
                'cash_source_version' => 'required|integer|min:0',
                'balance_cents' => 'prohibited', 'observed_on' => 'prohibited',
            ]);
            $version = app(\App\Services\Trajectory\CashBalanceSourceService::class)->change(
                $request->user(), $space, $account,
                $data['replacement_account_id'] === null ? null : (int) $data['replacement_account_id'],
                (int) $data['cash_source_version'],
            );

            return response()->json(['ok' => true, 'cash_source_version' => $version])->header('Cache-Control', 'private, no-store');
        }
        abort_if($account->connection_id, 422, 'Connected balances refresh from the bank.');
        $data = $request->validate(['balance_cents' => 'required|integer|between:-100000000000,100000000000', 'observed_on' => 'required|date_format:Y-m-d|before_or_equal:today']);
        Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'balance_updated', 'record_id' => $account->id, 'before' => $account->only(['balance_cents', 'observed_at']), 'after' => $data]);
        $account->update(['balance_cents' => $data['balance_cents'], 'observed_at' => $data['observed_on']]);

        return response()->json(['ok' => true]);
    }

    public function classify(Request $request, Space $space, Transaction $transaction, LedgerService $ledger)
    {
        $data = $request->validate(['version' => 'required|integer', 'category' => ['required', Rule::in(app(\App\Services\Trajectory\WorkspaceService::class)->categories($space))], 'flow' => ['required', Rule::in(['expense', 'income', 'refund', 'transfer', 'card_payment', 'asset_transfer', 'asset_sale', 'loan_draw', 'unclassified_deposit', 'owner_wages', 'owner_distribution', 'reimbursement', 'debt_payment', 'duplicate', 'sales_tax_remittance'])], 'face_punched' => 'required|boolean', 'bullshit_spending' => 'required|boolean', 'learn' => 'sometimes|boolean']);

        return response()->json($ledger->classify($request->user(), $space, $transaction, $data, $data['learn'] ?? false));
    }

    public function bulkClassify(Request $request, Space $space, LedgerService $ledger)
    {
        $data = $request->validate([
            'transactions' => 'required|array|min:2|max:100',
            'transactions.*.id' => 'required|integer|distinct',
            'transactions.*.version' => 'required|integer|min:1',
            'category' => ['required', Rule::in(app(\App\Services\Trajectory\WorkspaceService::class)->categories($space))],
            'flow' => ['required', Rule::in(['expense', 'income', 'refund', 'transfer', 'card_payment', 'asset_transfer', 'asset_sale', 'loan_draw', 'unclassified_deposit', 'owner_wages', 'owner_distribution', 'reimbursement', 'debt_payment', 'duplicate'])],
            'face_punched' => 'required|boolean',
            'bullshit_spending' => 'required|boolean',
        ]);

        return response()->json(['updated_ids' => $ledger->bulkClassify($request->user(), $space, $data['transactions'], $data)]);
    }

    public function undo(Request $request, Space $space, Transaction $transaction, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($transaction->space_id === $space->id, 404);
        $request->validate(['version' => 'required|integer']);
        DB::transaction(function () use ($request, $space, $transaction, $access): void {
            $space = Space::whereKey($space->id)->lockForUpdate()->firstOrFail();
            $access->authorize($request->user()->fresh(), $space);
            $tx = Transaction::where('space_id', $space->id)->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            app(\App\Services\Trajectory\MedicalSharingService::class)->assertUnbound($tx);
            abort_unless($tx->version === (int) $request->input('version'), 409);
            $event = Event::where('space_id', $space->id)->where('record_id', $tx->id)->whereIn('action', ['classify', 'bulk_classify', 'undo_classify'])->latest('id')->lockForUpdate()->first();
            abort_unless($event && in_array($event->action, ['classify', 'bulk_classify'], true) && ($event->after['version'] ?? null) === $tx->version, 409, 'Only the latest classification can be undone.');
            if ($event->action === 'bulk_classify') {
                $this->admitBulkUndo($space, $tx, $event);
            }
            if (! empty($event->after['created_rule_id'])) {
                Record::where('space_id', $space->id)->where('kind', 'rule')->whereKey($event->after['created_rule_id'])->update(['active' => false]);
            }
            app(\App\Services\Trajectory\SalesTaxService::class)->admitClassification($space, $tx, $event->before, false);
            $before = $tx->only(array_keys($event->before));
            $tx->update([...$event->before, 'version' => $tx->version + 1]);
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'undo_classify', 'record_id' => $tx->id, 'before' => $before, 'after' => $tx->only(array_keys($before))]);
        });

        return response()->json(['ok' => true]);
    }

    /** Undo one exact bulk review, never its siblings or a changed source/allocation. */
    private function admitBulkUndo(Space $space, Transaction $tx, Event $event): void
    {
        $fields = ['category', 'flow', 'face_punched', 'bullshit_spending', 'reviewed', 'explanation', 'version'];
        foreach ([$event->before, $event->after] as $snapshot) {
            abort_unless(is_array($snapshot) && count($snapshot) === count($fields) && array_diff($fields, array_keys($snapshot)) === [], 409, 'Bulk review evidence is incomplete.');
        }
        foreach ($fields as $field) {
            abort_unless($event->after[$field] === $tx->$field, 409, 'This bulk-reviewed transaction changed. Refresh before undoing.');
        }
        $before = $event->before;
        abort_unless(is_int($before['version']) && $tx->version === $before['version'] + 1 && $before['reviewed'] === false && $tx->reviewed
            && in_array($before['category'], app(\App\Services\Trajectory\WorkspaceService::class)->categories($space), true)
            && in_array($before['flow'], ['expense', 'income', 'refund', 'transfer', 'card_payment', 'asset_transfer', 'asset_sale', 'loan_draw', 'unclassified_deposit', 'owner_wages', 'owner_distribution', 'reimbursement', 'debt_payment', 'duplicate'], true)
            && is_string($before['explanation']), 409, 'Bulk review cannot restore this prior classification.');
        abort_unless($before['face_punched'] === $tx->face_punched && $before['bullshit_spending'] === $tx->bullshit_spending, 409, 'Bulk review changed spending flags; review this transaction individually.');
        $account = Account::where('space_id', $space->id)->whereKey($tx->account_id)->lockForUpdate()->first();
        $source = $tx->source;
        abort_unless($account && ! $tx->pending && ! $tx->removed && is_array($source) && isset($source['id'])
            && (is_string($source['id']) || is_int($source['id'])) && (string) $source['id'] !== ''
            && $tx->source_key === $account->source_key.':'.$source['id']
            && ($source['date'] ?? null) === $tx->posted_on->toDateString()
            && ($source['amount_cents'] ?? null) === $tx->amount_cents && ($source['merchant'] ?? null) === $tx->merchant
            && ! ($source['pending'] ?? false), 409, 'The owned posted source changed; review it before undoing.');
        $allocations = Allocation::where('transaction_id', $tx->id)->orderBy('id')->lockForUpdate()->get();
        abort_unless($allocations->count() === 1 && $allocations->first()->space_id === $space->id && $allocations->first()->amount_cents === $tx->amount_cents, 409, 'Bulk undo requires the unchanged full owned allocation.');
        abort_if(Record::where('space_id', $space->id)->where('kind', 'tax_remittance')->where('active', true)->lockForUpdate()->get()
            ->contains(fn ($record) => ($record->data['transaction_id'] ?? null) === $tx->id), 422, 'Edit or unlink this tax evidence before undoing the bulk review.');
    }

    public function split(Request $request, Space $space, Transaction $transaction, LedgerService $ledger)
    {
        $data = $request->validate(['version' => 'required|integer', 'splits' => 'required|array|min:1|max:10', 'splits.*.space_id' => 'required|integer', 'splits.*.amount_cents' => 'required|integer']);
        $ledger->split($request->user(), $space, $transaction, $data['splits'], $data['version']);

        return response()->json(['ok' => true]);
    }

    public function saveRecord(Request $request, Space $space, RecordService $records, ?Record $record = null)
    {
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(config('trajectory_records')))], 'name' => 'required|string|max:160', 'data' => 'required|array', 'version' => 'nullable|integer']);

        return response()->json($records->save($request->user(), $space, $data['kind'], $data['name'], $data['data'], $record, $data['version'] ?? null));
    }

    public function archiveRecord(Request $request, Space $space, Record $record, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($record->space_id === $space->id, 404);
        $data = $request->validate(['version' => 'required|integer']);
        DB::transaction(function () use ($record, $space, $request, $data): void {
            Space::whereKey($space->id)->lockForUpdate()->firstOrFail();
            $record = Record::whereKey($record->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->active && $record->version === $data['version'], 409);
            app(\App\Services\Trajectory\MedicalSharingService::class)->archive($request->user(), $space, $record);
            app(\App\Services\Trajectory\SalesTaxService::class)->invalidateChangedBinding($record, null, $request->user()->id);
            $record->update(['active' => false, 'version' => $record->version + 1]);
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'archive_'.$record->kind, 'record_id' => $record->id]);
        });

        return response()->json(['ok' => true]);
    }

    public function sellMetal(Request $request, Space $space, Record $record, FinanceAccess $access, MetalsService $metals)
    {
        $access->authorize($request->user(), $space);
        abort_unless($record->space_id === $space->id, 404);
        $data = $request->validate(['quantity' => 'required|numeric|gt:0', 'proceeds_cents' => 'required|integer|min:0', 'version' => 'required|integer', 'transaction_id' => 'nullable|integer']);
        $metals->sell($request->user(), $record, (string) $data['quantity'], $data['proceeds_cents'], $data['version'], $data['transaction_id'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function previewImport(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        if ($request->input('kind') === 'budget') {
            foreach (['column_mapping', 'budget_defaults'] as $field) {
                if (is_string($request->input($field))) {
                    try {
                        $request->merge([$field => json_decode($request->input($field), true, 32, JSON_THROW_ON_ERROR)]);
                    } catch (\JsonException) {
                        throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Use a valid JSON object for this budget mapping.']);
                    }
                }
            }
        }
        $data = $request->validate([
            'file' => 'required|file|max:5120|mimes:csv,txt,xlsx',
            'kind' => ['required', Rule::in(['transactions', 'payroll', 'monarch', 'financial_observation', 'budget'])],
            'account_id' => 'nullable|integer',
            'budget_format' => ['sometimes', Rule::in(['template', 'everydollar', 'mapped'])],
            'column_mapping' => 'sometimes|array|max:10', 'column_mapping.*' => 'required|string|max:160',
            'budget_defaults' => 'sometimes|array:amount_units,amount_basis,purpose,effective_on,ends_on,source,reviewed',
            'budget_defaults.amount_units' => ['sometimes', 'nullable', Rule::in(['cents', 'dollars'])],
            'budget_defaults.amount_basis' => ['sometimes', 'nullable', Rule::in(['planned'])],
            'budget_defaults.purpose' => ['sometimes', 'nullable', Rule::in(['spending', 'savings', 'debt_payment', 'income', 'owner_support'])],
            'budget_defaults.effective_on' => 'sometimes|nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01',
            'budget_defaults.ends_on' => 'sometimes|nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01',
            'budget_defaults.source' => 'sometimes|nullable|string|max:160', 'budget_defaults.reviewed' => 'sometimes|boolean',
        ]);
        $account = null;
        if ($data['kind'] === 'transactions') {
            $account = Account::where('space_id', $space->id)->whereKey($data['account_id'] ?? 0)->firstOrFail();
        }
        abort_if($data['kind'] === 'payroll' && $space->kind !== 'business', 422);
        abort_if($data['kind'] === 'financial_observation' && $space->kind !== 'household', 422);
        $file = $request->file('file');
        if ($data['kind'] === 'budget') {
            abort_if(filled($data['account_id'] ?? null), 422, 'Choose all accounts before importing a whole-space budget.');
            abort_unless(in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true), 422, 'Choose a budget CSV. Spreadsheet workbooks need an explicit CSV export first.');
            $preview = app(\App\Services\Trajectory\BudgetImportService::class)->read($file->getRealPath(), $space, $data['budget_format'] ?? 'template', $data['column_mapping'] ?? [], $data['budget_defaults'] ?? []);
            $token = Str::random(48);
            Cache::put('trajectory:import:'.hash('sha256', $token), encrypt([
                'user_id' => $request->user()->id, 'space_id' => $space->id, 'kind' => 'budget',
                'rows' => $preview['rows'], 'budget_missing_fields' => $preview['missing_fields'],
            ]), now()->addMinutes(20));

            return response()->json([
                ...$preview, 'token' => $token, 'count' => count($preview['rows']),
                'preview' => $preview['rows'], 'category_options' => app(\App\Services\Trajectory\WorkspaceService::class)->categories($space),
            ])->header('Cache-Control', 'private, no-store');
        }
        if ($data['kind'] === 'monarch') {
            $rows = app(\App\Services\Trajectory\MonarchImportService::class)->read($file->getRealPath());
            $token = Str::random(48);
            Cache::put('trajectory:import:'.hash('sha256', $token), encrypt(['user_id' => $request->user()->id, 'space_id' => $space->id, 'kind' => 'monarch', 'rows' => $rows]), now()->addMinutes(20));

            return response()->json(['token' => $token, 'count' => count($rows), 'preview' => array_slice($rows, 0, 15), 'accounts' => array_values(array_unique(array_column($rows, 'source_account')))]);
        }
        if ($file->getClientOriginalExtension() === 'xlsx') {
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx;
            $reader->setReadDataOnly(true);
            $book = $reader->load($file->getRealPath());
            abort_if($book->getActiveSheet()->getHighestDataRow() > 5001, 422, 'Import at most 5,000 rows.');
            $raw = $book->getActiveSheet()->toArray(null, false, false, false);
            $book->disconnectWorksheets();
        } else {
            $handle = fopen($file->getRealPath(), 'r');
            $raw = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $raw[] = $row;
                abort_if(count($raw) > 5001, 422, 'Import at most 5,000 rows.');
            }
            fclose($handle);
        }
        $headers = array_map(fn ($h) => trim(ltrim((string) $h, "\xEF\xBB\xBF")), array_shift($raw) ?? []);
        abort_if(count(array_unique($headers)) !== count($headers), 422, 'Duplicate column names.');
        $rows = [];
        foreach ($raw as $index => $cells) {
            if (! array_filter($cells, fn ($v) => $v !== null && $v !== '')) {
                continue;
            }
            abort_unless(count($cells) === count($headers), 422, 'Column count differs on row '.($index + 2).'.');
            $row = array_combine($headers, $cells);
            if ($data['kind'] === 'transactions') {
                if (isset($row['id'])) {
                    $row['id'] = (string) $row['id'];
                }
                $row = Validator::make($row, ['id' => 'required|string|max:100', 'date' => 'required|date_format:Y-m-d|before_or_equal:today', 'merchant' => 'required|string|max:160', 'amount' => 'required|regex:/^-?\d{1,10}(\.\d{1,2})?$/', 'category' => ['nullable', Rule::in(app(\App\Services\Trajectory\WorkspaceService::class)->categories($space))]])->validate();
                $rows[] = ['id' => $row['id'], 'date' => $row['date'], 'merchant' => $row['merchant'], 'amount_cents' => Money::cents($row['amount']), 'category' => $row['category'] ?? null];
            } elseif ($data['kind'] === 'financial_observation') {
                $name = Validator::make($row, ['name' => 'required|string|max:160', 'source_id' => 'required|string|max:160'])->validate();
                $evidence = array_filter($row, fn ($value) => $value !== '' && $value !== null);
                $rows[] = ['name' => $name['name'], ...app(RecordService::class)->validate($space, 'financial_observation', $evidence)];
            } else {
                $row = app(RecordService::class)->validate($space, 'payroll', $row);
                $rows[] = $row;
            }
        }
        abort_if(! $rows, 422, 'The file contains no records.');
        $token = Str::random(48);
        Cache::put('trajectory:import:'.hash('sha256', $token), encrypt(['user_id' => $request->user()->id, 'space_id' => $space->id, 'account_id' => $account?->id, 'kind' => $data['kind'], 'rows' => $rows]), now()->addMinutes(20));

        return response()->json(['token' => $token, 'count' => count($rows), 'preview' => array_slice($rows, 0, 15), 'columns' => $headers]);
    }

    public function confirmImport(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $request->validate(['token' => 'required|string|max:100', 'account_kinds' => 'sometimes|array|max:100', 'account_kinds.*' => ['required', Rule::in(['cash', 'credit', 'loan', 'investment'])], 'category_map' => 'sometimes|array|max:5000', 'category_map.*' => ['required', Rule::in(app(\App\Services\Trajectory\WorkspaceService::class)->categories($space))]]);
        $key = 'trajectory:import:'.hash('sha256', $request->input('token'));
        $cached = Cache::get($key);
        abort_unless($cached, 410, 'Import preview expired.');
        $payload = decrypt($cached);
        abort_unless($payload['user_id'] === $request->user()->id && $payload['space_id'] === $space->id, 403);
        $budgetResult = null;
        DB::transaction(function () use ($payload, $request, $space, &$budgetResult): void {
            if ($payload['kind'] === 'budget') {
                $importer = app(\App\Services\Trajectory\BudgetImportService::class);
                $rows = $importer->resolve($space, ['rows' => $payload['rows'], 'missing_fields' => $payload['budget_missing_fields'] ?? []], $request->input('category_map', []));
                $budgetResult = $importer->confirm($request->user(), $space, $rows);
            } elseif ($payload['kind'] === 'monarch') {
                app(\App\Services\Trajectory\MonarchImportService::class)->import($request->user(), $space, $payload['rows'], $request->input('account_kinds', []));
            } elseif ($payload['kind'] === 'transactions') {
                $account = Account::where('space_id', $space->id)->findOrFail($payload['account_id']);
                app(LedgerService::class)->ingest($account, $payload['rows']);
                $account->update(['history_start' => Transaction::where('account_id', $account->id)->min('posted_on')]);
            } elseif ($payload['kind'] === 'financial_observation') {
                foreach ($payload['rows'] as $row) {
                    app(RecordService::class)->save($request->user(), $space, 'financial_observation', $row['name'], $row);
                }
            } else {
                foreach ($payload['rows'] as $row) {
                    app(RecordService::class)->save($request->user(), $space, 'payroll', $row['employee'], $row);
                }
            }
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'import_'.$payload['kind'], 'after' => ['row_count' => count($payload['rows'])]]);
        });
        Cache::forget($key);

        return response()->json(['ok' => true, 'count' => count($payload['rows']), ...($budgetResult ?? [])])->header('Cache-Control', 'private, no-store');
    }

    public function linkBank(Request $request, Space $space, FinanceAccess $access, PlaidService $plaid)
    {
        $access->authorize($request->user(), $space);
        $request->validate(['connection_id' => 'nullable|integer']);
        $connection = $request->input('connection_id') ? Connection::where('space_id', $space->id)->findOrFail($request->input('connection_id')) : null;
        if ($connection) {
            abort_unless($connection->provider === 'plaid', 422, 'Reconnect this feed through its original provider.');
            abort_unless(($connection->coverage['owner_user_id'] ?? $space->owner_user_id) === $request->user()->id, 403, 'Only the bank connection owner can reconnect a shared login.');
        }
        // A disconnected Item has had its provider token revoked. Start a fresh
        // Link session instead of silently attempting an invalid update session.
        if ($connection?->status === 'disconnected') {
            $connection = null;
        }

        return response()->json($plaid->issueLinkSession($space, $connection, $request->user()->id, $request->session()->getId()))->header('Cache-Control', 'private, no-store');
    }

    public function exchangeBank(Request $request, Space $space, FinanceAccess $access, PlaidService $plaid)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['public_token' => 'required|string|max:500', 'institution_name' => 'nullable|string|max:160', 'link_session' => 'required|uuid']);
        $result = $plaid->completeLinkSession($space, $request->user()->id, $request->session()->getId(), $data['link_session'], null, $data['public_token'], function () use ($plaid, $space, $data, $request): array {
            $connection = $plaid->exchange($space, $data['public_token'], $data['institution_name'] ?? null, $request->user()->id);
            if ($connection->status !== 'mapping_required') {
                SyncBank::dispatch($connection->id);
            }

            return ['ok' => true, 'connection_id' => $connection->id, 'needs_mapping' => $connection->status === 'mapping_required'];
        });

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function syncBank(Request $request, Space $space, Connection $connection, FinanceAccess $access, PlaidService $plaid)
    {
        $access->authorize($request->user(), $space);
        abort_unless($connection->space_id === $space->id, 404);
        abort_if($connection->status === 'disconnected', 410, 'This bank was disconnected. Choose Reconnect to sign in again.');
        $data = $request->validate(['institution_name' => 'nullable|string|max:160', 'link_session' => 'nullable|uuid']);
        $sync = function () use ($connection, $data): array {
            if (filled($data['institution_name'] ?? null)) {
                $connection->update(['institution_name' => $data['institution_name']]);
            }
            SyncBank::dispatch($connection->id);

            return ['ok' => true];
        };
        if (filled($data['link_session'] ?? null)) {
            abort_unless($connection->provider === 'plaid', 422);
            abort_unless(($connection->coverage['owner_user_id'] ?? $space->owner_user_id) === $request->user()->id, 403);
            $result = $plaid->completeLinkSession($space, $request->user()->id, $request->session()->getId(), $data['link_session'], $connection->id, null, $sync);
        } else {
            $result = $sync();
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function disconnectBank(Request $request, Space $space, Connection $connection, FinanceAccess $access, PlaidService $plaid)
    {
        $access->authorize($request->user(), $space);
        abort_unless($connection->space_id === $space->id, 404);
        abort_unless(($connection->coverage['owner_user_id'] ?? $space->owner_user_id) === $request->user()->id, 403, 'Only the bank connection owner can disconnect a shared login.');
        app(\App\Services\Trajectory\BankProviderService::class)->disconnect($connection);

        return response()->json(['ok' => true]);
    }

    public function invite(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'household' && $space->owner_user_id === $request->user()->id, 403);
        $data = $request->validate(['email' => 'required|email|max:254']);
        $token = Str::random(48);
        Invite::create(['space_id' => $space->id, 'email' => strtolower($data['email']), 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);

        return response()->json(['invite_url' => route('trajectory.index', ['invite' => $token]), 'expires_at' => now()->addDays(7)->toIso8601String()]);
    }

    public function acceptInvite(Request $request)
    {
        abort_unless(config('trajectory.enabled') && $request->user()->email_verified_at, 403);
        $request->validate(['token' => 'required|string|max:100']);
        DB::transaction(function () use ($request): void {
            $invite = Invite::where('token_hash', hash('sha256', $request->input('token')))->lockForUpdate()->firstOrFail();
            abort_unless(! $invite->accepted_at && $invite->expires_at->isFuture() && strtolower($request->user()->email) === $invite->email, 403);
            $space = Space::findOrFail($invite->space_id);
            abort_unless($space->enabled && $space->kind === 'household', 403);
            DB::table('trajectory_members')->insertOrIgnore(['space_id' => $space->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $invite->update(['accepted_at' => now()]);
        });

        return response()->json(['ok' => true]);
    }

    public function revokeMember(Request $request, Space $space, int $user, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'household' && $space->owner_user_id === $request->user()->id, 403);
        DB::table('trajectory_members')->where('space_id', $space->id)->where('user_id', $user)->delete();

        return response()->json(['ok' => true]);
    }

    public function linkSpaces(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['business_id' => 'required|integer']);
        $business = Space::findOrFail($data['business_id']);
        $access->authorize($request->user(), $business);
        abort_unless($space->kind === 'household' && $space->owner_user_id === $request->user()->id && $business->kind === 'business', 403);
        DB::table('trajectory_links')->updateOrInsert(['household_id' => $space->id, 'business_id' => $business->id], ['created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function settings(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['discretionary_categories' => 'required|array', 'discretionary_categories.*' => [Rule::in(app(\App\Services\Trajectory\WorkspaceService::class)->categories($space))]]);
        $space->update(['settings' => [...($space->settings ?? []), ...$data]]);

        return response()->json(['ok' => true]);
    }

    public function reconciliation(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);

        return response()->json(app(\App\Services\Trajectory\ReconciliationService::class)->candidates($request->user(), $space));
    }

    public function reconcile(Request $request, Space $space, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['left_id' => 'required|integer', 'right_id' => 'required|integer', 'left_version' => 'required|integer', 'right_version' => 'required|integer', 'kind' => ['required', Rule::in(['transfer', 'card_payment', 'owner_wages', 'owner_distribution', 'duplicate'])]]);
        app(\App\Services\Trajectory\ReconciliationService::class)->confirm($request->user(), $space, $data);

        return response()->json(['ok' => true]);
    }

    public function transferMatch(Request $request, Space $space, Transaction $transaction)
    {
        return response()->json(app(\App\Services\Trajectory\ReconciliationService::class)->candidates($request->user(), $space, $transaction))->header('Cache-Control', 'private, no-store');
    }

    public function undoTransferMatch(Request $request, Space $space, Transaction $transaction)
    {
        $data = $request->validate(['event_id' => 'required|integer|min:1']);
        app(\App\Services\Trajectory\ReconciliationService::class)->undo($request->user(), $space, $transaction, (int) $data['event_id']);

        return response()->json(['ok' => true]);
    }

    public function combined(Request $request, Space $space)
    {
        $data = $request->validate(['business_id' => 'required|integer', 'from' => 'sometimes|required|date_format:Y-m-d', 'through' => 'required_with:from|date_format:Y-m-d|after_or_equal:from']);

        return response()->json(app(\App\Services\Trajectory\ReconciliationService::class)->combined($request->user(), $space->id, (int) $data['business_id'], $data['from'] ?? null, $data['through'] ?? null));
    }

    public function verifySms(Request $request, Space $space)
    {
        $data = $request->validate(['phone' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'], 'consent' => 'required|accepted']);
        app(\App\Services\Trajectory\SmsService::class)->verify($request->user(), $space, $data['phone']);

        return response()->json(['ok' => true]);
    }

    public function confirmSms(Request $request, Space $space)
    {
        $data = $request->validate(['code' => 'required|digits:6']);
        app(\App\Services\Trajectory\SmsService::class)->confirm($request->user(), $space, $data['code']);

        return response()->json(['ok' => true]);
    }
}
