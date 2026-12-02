<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use App\Services\Trajectory\PlaidService;
use App\Services\Trajectory\WorkspaceService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 9, 19)->startOfDay());
    config(['trajectory.enabled' => true, 'trajectory.plaid.client_id' => 'fixture', 'trajectory.plaid.secret' => 'fixture', 'trajectory.plaid.environment' => 'sandbox']);
    $this->owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $tenant = Tenant::create(['slug' => 'balance-company', 'name' => 'Balance company']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
    $this->owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    [, $this->business] = app(PilotService::class)->prepare($this->owner, $tenant, true);
    $this->connection = Connection::create(['space_id' => $this->space->id, 'external_id' => 'balance-item', 'access_token' => 'fixture-token', 'cursor' => 'saved-cursor', 'status' => 'connected', 'synced_at' => now()->subDay(), 'coverage' => ['owner_user_id' => $this->owner->id]]);
    $this->account = Account::create(['space_id' => $this->space->id, 'connection_id' => $this->connection->id, 'source_key' => 'plaid:'.$this->connection->id.':checking', 'name' => 'Reviewed checking', 'kind' => 'cash', 'balance_cents' => 50000, 'observed_at' => now()->subDay(), 'history_start' => '2026-01-01']);
    $this->remote = ['account_id' => 'checking', 'name' => 'Provider checking', 'type' => 'depository', 'balances' => ['current' => 0, 'iso_currency_code' => 'USD']];
    $this->delta = ['account_id' => 'checking', 'transaction_id' => 'groceries', 'date' => '2026-09-17', 'name' => 'Fixture grocer', 'amount' => 8.99, 'pending' => false, 'iso_currency_code' => 'USD'];
    $this->page = ['accounts' => [$this->remote], 'added' => [$this->delta], 'modified' => [], 'removed' => [], 'next_cursor' => 'next-cursor', 'has_more' => false, 'transactions_update_status' => 'INITIAL_UPDATE_COMPLETE'];
    $this->fakeSync = function (array $accounts, bool $fail = false): void {
        Http::preventStrayRequests();
        Http::fake([
            '*/transactions/sync' => Http::response(['accounts' => [], 'added' => [], 'modified' => [], 'removed' => [], 'next_cursor' => 'next-cursor', 'has_more' => false]),
            '*/item/get' => Http::response(['status' => ['transactions' => ['last_successful_update' => now()->subHours(9)->toIso8601String()]]]),
            '*/accounts/get' => Http::response($fail ? ['error_code' => 'INSTITUTION_DOWN'] : ['accounts' => $accounts], $fail ? 503 : 200),
            '*/liabilities/get' => Http::response(['liabilities' => []]),
            '*/investments/holdings/get' => Http::response(['accounts' => []]),
        ]);
    };
});

test('caught-up sync refreshes balances without rewriting reviewed transactions or splits', function (): void {
    app(LedgerService::class)->ingest($this->account, [['id' => 'reviewed', 'date' => '2026-09-01', 'merchant' => 'Mixed supplies', 'amount_cents' => -1000]]);
    $tx = Transaction::firstOrFail();
    app(LedgerService::class)->split($this->owner, $this->space, $tx, [['space_id' => $this->space->id, 'amount_cents' => -600], ['space_id' => $this->business->id, 'amount_cents' => -400]], $tx->version);
    $tx->refresh()->update(['reviewed' => true, 'category' => 'shopping', 'face_punched' => true]);
    $transaction = $tx->fresh()->getRawOriginal();
    $allocations = Allocation::orderBy('id')->get()->map->getRawOriginal()->all();
    ($this->fakeSync)([$this->remote]);

    app(PlaidService::class)->sync($this->connection);

    expect($this->account->fresh()->balance_cents)->toBe(0)
        ->and($this->account->fresh()->observed_at)->toBeNull()
        ->and($this->connection->fresh()->coverage['plaid_transactions_updated_at'])->toBe(now()->subHours(9)->utc()->toIso8601String())
        ->and($this->account->fresh()->name)->toBe('Reviewed checking')
        ->and($this->account->fresh()->history_start->toDateString())->toBe('2026-01-01')
        ->and($tx->fresh()->getRawOriginal())->toBe($transaction)
        ->and(Allocation::orderBy('id')->get()->map->getRawOriginal()->all())->toBe($allocations)
        ->and($this->connection->fresh()->cursor)->toBe('next-cursor')
        ->and($this->connection->fresh()->synced_at->equalTo(now()))->toBeTrue();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/accounts/get') && $request['access_token'] === 'fixture-token' && ! isset($request['products']));
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/accounts/balance/get'));
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/liabilities/get') || str_ends_with($request->url(), '/investments/holdings/get'));
});

test('balance census preserves assigned ownership and stages newly discovered accounts', function (): void {
    app(WorkspaceService::class)->assign($this->owner, $this->space, $this->account, $this->business);
    ($this->fakeSync)([$this->remote, [...$this->remote, 'account_id' => 'unmapped']]);

    app(PlaidService::class)->sync($this->connection);

    expect($this->account->fresh()->space_id)->toBe($this->business->id)
        ->and($this->account->fresh()->balance_cents)->toBe(0)
        ->and(Account::where('connection_id', $this->connection->id)->count())->toBe(1)
        ->and($this->connection->fresh()->status)->toBe('mapping_required')
        ->and($this->connection->fresh()->coverage['require_account_mapping'])->toBeTrue();
});

test('failed account census leaves balances and transaction cursor unchanged', function (): void {
    $account = $this->account->fresh()->getRawOriginal();
    $connection = $this->connection->fresh()->getRawOriginal();
    ($this->fakeSync)([], true);

    expect(fn () => app(PlaidService::class)->sync($this->connection))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($this->account->fresh()->getRawOriginal())->toBe($account)
        ->and($this->connection->fresh()->getRawOriginal())->toBe($connection);
});

test('type currency and ownership changes cannot be hidden by a balance-only sync', function (string $change): void {
    $remote = $this->remote;
    if ($change === 'type') {
        $remote['type'] = 'credit';
    } elseif ($change === 'currency') {
        $remote['balances']['iso_currency_code'] = 'EUR';

    } elseif ($change === 'connection') {
        $this->account->update(['connection_id' => null]);
    } else {
        app(WorkspaceService::class)->assign($this->owner, $this->space, $this->account, $this->business);
        $this->owner->tenants()->detach($this->business->tenant_id);
    }
    $account = $this->account->fresh()->getRawOriginal();
    $connection = $this->connection->fresh()->getRawOriginal();
    ($this->fakeSync)([$remote]);

    expect(fn () => app(PlaidService::class)->sync($this->connection))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->account->fresh()->getRawOriginal())->toBe($account)
        ->and($this->connection->fresh()->getRawOriginal())->toBe($connection);
})->with(['type', 'currency', 'ownership', 'connection']);

test('an incompatible later census account rolls back earlier balance updates and the cursor', function (): void {
    $other = Account::create(['space_id' => $this->space->id, 'connection_id' => $this->connection->id, 'source_key' => 'plaid:'.$this->connection->id.':other', 'name' => 'Other checking', 'kind' => 'cash', 'balance_cents' => 20000]);
    $account = $this->account->fresh()->getRawOriginal();
    $connection = $this->connection->fresh()->getRawOriginal();
    ($this->fakeSync)([$this->remote, [...$this->remote, 'account_id' => 'other', 'type' => 'credit']]);

    expect(fn () => app(PlaidService::class)->sync($this->connection))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->account->fresh()->getRawOriginal())->toBe($account)
        ->and($other->fresh()->balance_cents)->toBe(20000)
        ->and($this->connection->fresh()->getRawOriginal())->toBe($connection);
});

test('a malformed or duplicate account census cannot advance the cursor', function (bool $duplicate): void {
    $connection = $this->connection->fresh()->getRawOriginal();
    ($this->fakeSync)($duplicate ? [$this->remote, $this->remote] : [['name' => 'Missing identity']]);

    expect(fn () => app(PlaidService::class)->sync($this->connection))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->connection->fresh()->getRawOriginal())->toBe($connection)
        ->and($this->account->fresh()->balance_cents)->toBe(50000);
})->with([true, false]);

test('an explicitly mapped empty account can receive its first balance without transaction admission', function (): void {
    $this->connection->update(['coverage' => ['owner_user_id' => $this->owner->id, 'require_account_mapping' => true, 'account_spaces' => ['new-checking' => $this->business->id]]]);
    ($this->fakeSync)([$this->remote, [...$this->remote, 'account_id' => 'new-checking']]);

    app(PlaidService::class)->sync($this->connection);

    $account = Account::where('source_key', 'plaid:'.$this->connection->id.':new-checking')->firstOrFail();
    expect($account->space_id)->toBe($this->business->id)->and($account->balance_cents)->toBe(0)
        ->and($this->connection->fresh()->status)->toBe('connected')->and(Transaction::count())->toBe(0);
});

test('unsupported unmapped currencies do not create accounts or an impossible mapping requirement', function (): void {
    ($this->fakeSync)([$this->remote, [...$this->remote, 'account_id' => 'foreign', 'balances' => ['current' => 500, 'iso_currency_code' => 'EUR']]]);

    app(PlaidService::class)->sync($this->connection);

    expect(Account::where('connection_id', $this->connection->id)->count())->toBe(1)
        ->and($this->account->fresh()->balance_cents)->toBe(0)
        ->and($this->connection->fresh()->status)->toBe('connected');
});
test('scheduled fallback updates overdue mapped accounts and skips a fresh check and an unmapped login', function (): void {
    $unmapped = Connection::create(['space_id' => $this->space->id, 'external_id' => 'second-login', 'access_token' => 'unassigned', 'status' => 'mapping_required']);
    ($this->fakeSync)([$this->remote]);
    $this->artisan('trajectory:refresh-plaid')->assertSuccessful();
    $this->artisan('trajectory:refresh-plaid')->assertSuccessful();
    expect($this->account->fresh()->balance_cents)->toBe(0)->and($unmapped->fresh()->synced_at)->toBeNull();
    expect(Http::recorded(fn ($q) => str_ends_with($q->url(), '/transactions/sync')))->toHaveCount(1);
});

test('issuer identified card repayments keep their direction, reviewed purpose and matching workflow', function (): void {
    $credit = [...$this->remote, 'account_id' => 'credit', 'type' => 'credit'];
    $row = ['account_id' => 'credit', 'transaction_id' => 'payment', 'date' => now()->toDateString(), 'name' => 'Payment', 'amount' => -24.95, 'pending' => false, 'iso_currency_code' => 'USD', 'personal_finance_category' => ['primary' => 'LOAN_PAYMENTS', 'detailed' => 'LOAN_PAYMENTS_CREDIT_CARD_PAYMENT']];
    $this->connection->update(['coverage' => [...$this->connection->coverage, 'account_spaces' => ['credit' => $this->space->id]]]);
    Http::preventStrayRequests();
    Http::fake(['*/transactions/sync' => Http::response(['accounts' => [$credit], 'added' => [$row, [...$row, 'transaction_id' => 'other', 'amount' => 24.95]], 'modified' => [], 'removed' => [], 'next_cursor' => 'more', 'has_more' => false]), '*/liabilities/get' => Http::response([]), '*/investments/holdings/get' => Http::response([])]);
    $plaid = app(PlaidService::class);
    $plaid->sync($this->connection);
    $posted = Transaction::where('amount_cents', 2495)->sole();
    expect($posted->flow)->toBe('card_payment')->and($posted->reviewed)->toBeFalse()
        ->and(Transaction::where('amount_cents', -2495)->sole()->flow)->toBe('expense');
    $posted->update(['reviewed' => true, 'flow' => 'reimbursement']);
    $plaid->sync($this->connection);
    expect($posted->fresh()->flow)->toBe('reimbursement')->and(Transaction::count())->toBe(2);
});

test('delta sync preserves reviewed account names and keeps provider time separate from the import time', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        '*/transactions/sync' => Http::response($this->page),
        '*/item/get' => Http::response(['error_code' => 'INSTITUTION_DOWN'], 503),
        '*' => Http::response([]),
    ]);
    app(PlaidService::class)->sync($this->connection);

    expect($this->account->fresh()->name)->toBe('Reviewed checking')
        ->and($this->account->fresh()->balance_cents)->toBe(0)
        ->and($this->account->fresh()->observed_at)->toBeNull()
        ->and($this->connection->fresh()->synced_at->equalTo(now()))->toBeTrue()
        ->and($this->connection->fresh()->coverage['history_complete'])->toBeFalse()
        ->and(Transaction::sole()->amount_cents)->toBe(-899);
});

test('a transaction delta with changed account details rolls back the whole update', function (string $change): void {
    $remote = $change === 'type' ? [...$this->remote, 'type' => 'investment'] : [...$this->remote, 'balances' => ['current' => 5, 'iso_currency_code' => 'EUR']];
    Http::fake(['*/transactions/sync' => Http::response([...$this->page, 'accounts' => [$remote]]), '*' => Http::response([])]);
    expect(fn () => app(PlaidService::class)->sync($this->connection))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->account->fresh()->balance_cents)->toBe(50000)
        ->and($this->connection->fresh()->cursor)->toBe('saved-cursor')->and(Transaction::count())->toBe(0);
})->with(['type', 'currency']);

test('settlement across pages keeps reviewed identity and removal-only updates work without an account census', function (): void {
    $ledger = app(LedgerService::class);
    $ledger->ingest($this->account, [
        ['id' => 'authorization', 'date' => $this->delta['date'], 'merchant' => $this->delta['name'], 'pending' => true, 'amount_cents' => -899],
        ['id' => 'void', 'date' => '2026-08-01', 'merchant' => 'Fixture reversal', 'amount_cents' => -1199],
    ]);
    $pending = Transaction::where('pending', true)->sole();
    $pending->update(['reviewed' => true, 'category' => 'groceries']);
    $void = Transaction::where('pending', false)->sole();
    $page = [...$this->page, 'accounts' => [], 'added' => [], 'removed' => [['account_id' => 'checking', 'transaction_id' => 'authorization']], 'next_cursor' => 'page-2', 'has_more' => true];
    $settled = [...$this->page, 'added' => [[...$this->delta, 'pending_transaction_id' => 'authorization']], 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE'];
    $removed = [...$page, 'removed' => [['account_id' => 'checking', 'transaction_id' => 'void']], 'next_cursor' => 'removed', 'has_more' => false];
    Http::fake(['*/transactions/sync' => Http::sequence()->push($page)->push($settled)->push($removed)->push($removed), '*' => Http::response([])]);
    $plaid = app(PlaidService::class);
    $plaid->sync($this->connection);
    expect($pending->fresh()->pending)->toBeFalse()->and($pending->fresh()->reviewed)->toBeTrue()->and($pending->fresh()->removed)->toBeFalse()
        ->and($pending->fresh()->category)->toBe('groceries')->and(Transaction::count())->toBe(2)
        ->and($this->connection->fresh()->coverage['history_complete'])->toBeTrue();
    $plaid->sync($this->connection);
    $version = $void->fresh()->version;
    $plaid->sync($this->connection);
    expect($void->fresh()->version)->toBe($version)->and($void->fresh()->removed)->toBeTrue()
        ->and($this->account->fresh()->history_start->toDateString())->toBe($this->delta['date'])
        ->and(Transaction::where('removed', false)->sum('amount_cents'))->toBe(-899);
});

test('bank failure keeps last success and presents a recoverable error until the next complete sync', function (): void {
    Http::fake([
        '*/transactions/sync' => Http::sequence()->push(['error_code' => 'ITEM_LOGIN_REQUIRED'], 400)->push($this->page),
        '*' => Http::response([]),
    ]);
    $job = new \App\Jobs\Trajectory\SyncBank($this->connection->id);
    $providers = app(\App\Services\Trajectory\BankProviderService::class);
    expect(fn () => $job->handle($providers))->toThrow(RuntimeException::class);
    expect($this->connection->fresh()->status)->toBe('needs_attention')
        ->and($this->connection->fresh()->synced_at->equalTo(now()->subDay()))->toBeTrue()
        ->and($this->connection->fresh()->coverage['plaid_error'])->toBe('Reconnect this bank to resume updates.');
    $job->handle($providers);
    expect($this->connection->fresh()->status)->toBe('connected')
        ->and($this->connection->fresh()->coverage)->not->toHaveKey('plaid_error');
});

test('a currency correction on a mapped transaction keeps the prior page and cursor until a supported replay', function (?string $currency): void {
    $seed = app(PlaidService::class);
    $changed = [...$this->delta, 'amount' => 13.51, 'iso_currency_code' => $currency];
    $extra = [...$this->delta, 'transaction_id' => 'extra'];
    $update = [...$this->page, 'next_cursor' => 'corrected', 'added' => [$extra], 'modified' => [$changed]];
    Http::fake(['*/transactions/sync' => Http::sequence()->push($this->page)->push($update)
        ->push([...$update, 'modified' => [[...$changed, 'iso_currency_code' => 'USD']]]), '*' => Http::response([])]);
    $seed->sync($this->connection);
    $before = Transaction::sole()->getRawOriginal();
    expect(fn () => $seed->sync($this->connection))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(Transaction::sole()->getRawOriginal())->toBe($before)->and($this->connection->fresh()->cursor)->toBe('next-cursor');
    $seed->sync($this->connection);
    expect(Transaction::count())->toBe(2)->and(Transaction::find($before['id'])->amount_cents)->toBe(-1351)
        ->and($this->connection->fresh()->cursor)->toBe('corrected');
})->with(['EUR', null]);

test('unassigned accounts survive partial updates until owner mapping and a replay from the initial cursor', function (): void {
    \Illuminate\Support\Facades\Queue::fake();
    $other = [...$this->remote, 'account_id' => 'new-account'];
    $private = [...$this->delta, 'account_id' => 'new-account', 'transaction_id' => 'other-transaction'];
    $both = [...$this->page, 'accounts' => [$this->remote, $other], 'added' => [$this->delta, $private], 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE'];
    $partial = [...$this->page, 'next_cursor' => 'mapped-page', 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE'];
    Http::fake(['*/transactions/sync' => Http::sequence()->push($both)->push($partial)->push([...$both, 'next_cursor' => 'replayed']),
        '*/accounts/get' => Http::response(['accounts' => [$this->remote, $other]]), '*' => Http::response([])]);
    $plaid = app(PlaidService::class);
    $plaid->sync($this->connection);
    $plaid->sync($this->connection);
    expect($this->connection->fresh()->status)->toBe('mapping_required')
        ->and($this->connection->fresh()->coverage['history_complete'])->toBeFalse()
        ->and($this->connection->fresh()->coverage['plaid_unmapped_accounts'])->toBe(['new-account'])
        ->and(Transaction::count())->toBe(1);
    $this->actingAs($this->owner)->postJson('/trajectory/spaces/'.$this->space->id.'/banks/'.$this->connection->id.'/accounts',
        ['assignments' => [['id' => 'new-account', 'space_id' => $this->business->id]]])->assertOk();
    expect($this->connection->fresh()->cursor)->toBeNull();
    $plaid->sync($this->connection);
    expect($this->connection->fresh()->status)->toBe('connected')->and($this->connection->fresh()->coverage['history_complete'])->toBeTrue()
        ->and($this->connection->fresh()->coverage['plaid_unmapped_accounts'])->toBe([])
        ->and(Transaction::where('space_id', $this->business->id)->sole()->amount_cents)->toBe(-899)
        ->and(Transaction::where('space_id', $this->space->id)->count())->toBe(1);
});

test('a full census can retire previously unmapped accounts while account timestamps require a real balance and valid date', function (): void {
    $this->connection->update(['status' => 'mapping_required', 'coverage' => [...$this->connection->coverage, 'plaid_unmapped_accounts' => ['gone']]]);
    $known = [...$this->remote, 'balances' => [...$this->remote['balances'], 'last_updated_datetime' => now()->subDays(2)->toIso8601String()]];
    $empty = [...$known, 'balances' => [...$known['balances'], 'current' => null]];
    $invalid = [...$known, 'balances' => [...$known['balances'], 'last_updated_datetime' => '2026-02-30T13:05:00Z']];
    Http::fake(['*/transactions/sync' => Http::response([...$this->page, 'added' => [], 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE']),
        '*/accounts/get' => Http::sequence()->push(['accounts' => [$known]])->push(['accounts' => [$empty]])->push(['accounts' => [$invalid]]), '*' => Http::response([])]);
    $plaid = app(PlaidService::class);
    $plaid->sync($this->connection);
    expect($this->connection->fresh()->status)->toBe('connected')->and($this->connection->fresh()->coverage['plaid_unmapped_accounts'])->toBe([])
        ->and($this->account->fresh()->observed_at->equalTo(now()->subDays(2)))->toBeTrue();
    $plaid->sync($this->connection);
    expect($this->account->fresh()->balance_cents)->toBeNull()->and($this->account->fresh()->observed_at)->toBeNull();
    $plaid->sync($this->connection);
    expect($this->account->fresh()->balance_cents)->toBe(0)->and($this->account->fresh()->observed_at)->toBeNull();
});

test('a legacy mapping-required feed consults a complete census before trusting a mapped-only delta', function (): void {
    $this->connection->update(['status' => 'mapping_required']);
    Http::fake(['*/transactions/sync' => Http::response([...$this->page, 'transactions_update_status' => 'HISTORICAL_UPDATE_COMPLETE']),
        '*/accounts/get' => Http::response(['accounts' => [$this->remote, [...$this->remote, 'account_id' => 'older-unmapped']]]), '*' => Http::response([])]);
    app(PlaidService::class)->sync($this->connection);
    expect($this->connection->fresh()->status)->toBe('mapping_required')
        ->and($this->connection->fresh()->coverage['plaid_unmapped_accounts'])->toBe(['older-unmapped'])
        ->and($this->connection->fresh()->coverage['history_complete'])->toBeFalse()
        ->and(Transaction::count())->toBe(1);
});
