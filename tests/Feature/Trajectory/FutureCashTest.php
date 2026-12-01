<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\User;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00 UTC'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->update(['timezone' => 'America/New_York']);
    $this->cash = Account::create(['space_id' => $this->space->id, 'source_key' => 'fixture:cash-flow', 'name' => 'Fictional cash', 'kind' => 'cash',
        'currency' => 'USD', 'balance_cents' => 50000, 'history_start' => '2026-08-01', 'observed_at' => now()]);
    $this->schedule = fn (string $name, int $amount, string $due, $account) => Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'active' => true, 'name' => $name,
        'data' => ['account_id' => $account->id, 'merchant' => $name, 'cadence' => 'monthly', 'next_due_on' => $due, 'amount_cents' => $amount, 'category' => $amount < 0 ? 'utilities' : 'income',
            'confirmed' => true, 'expense_type' => 'fixed']]);
    $this->path = '/trajectory/spaces/'.$this->space->id.'/future-cash?month=';
    $this->actingAs($this->owner);
});

it('projects complete calendar months and counts card purchases and loan replacement schedules only at their cash payment', function () {
    ($this->schedule)('Example salary', 10000, '2027-01-01', $this->cash);
    ($this->schedule)('Internet', -1000, '2027-01-31', $this->cash);
    $card = Account::create(['space_id' => $this->space->id, 'source_key' => 'fixture:card', 'name' => 'Example card', 'kind' => 'credit',
        'currency' => 'USD', 'balance_cents' => 10000, 'history_start' => '2026-08-01', 'observed_at' => now()]);
    ($this->schedule)('Card subscription', -5000, '2027-01-01', $card);
    $replaced = ($this->schedule)('Card payment', -2000, '2026-12-15', $this->cash);
    Record::create(['space_id' => $this->space->id, 'kind' => 'debt', 'name' => 'Example card terms', 'active' => true, 'data' => [
        'kind' => 'credit', 'account_id' => $card->id, 'payment_account_id' => $this->cash->id, 'balance_cents' => 10000, 'payment_cents' => 2000, 'apr_bps' => 0,
        'recurring_record_id' => $replaced->id, 'next_due_on' => '2027-01-15', 'confirmed' => true,
    ]]);
    app(LedgerService::class)->ingest($this->cash, [['id' => 'ordinary', 'merchant' => 'Fictional groceries', 'amount_cents' => -9000, 'date' => '2026-12-03']]);

    $january = $this->getJson($this->path.'2027-01')->assertOk()->assertJsonPath('previous', null)->json('selected');
    expect($january)->toMatchArray(['income_cents' => 10000, 'recurring_bills_cents' => 1000, 'debt_payments_cents' => 2000,
        'other_expenses_cents' => 3100, 'net_cash_flow_cents' => 3900, 'ending_cash_cents' => 53900]);
    $february = $this->getJson($this->path.'2027-02')->assertOk()->json();
    expect($february['previous'])->toBe(['month' => '2027-01', ...$january])->and($february['selected']['ending_cash_cents'])->toBe(58100);
    $scoped = $this->getJson($this->path.'2027-01&account_id='.$this->cash->id)->assertOk()->json('selected');
    expect($scoped)->toBe($january);
    $this->getJson($this->path.'2027-01&account_id='.$card->id)->assertOk()->assertJsonPath('selected', null);
});

it('keeps the last month of the horizon whole and labels a chosen scenario separately from baseline', function () {
    ($this->schedule)('Fictional service', -1000, '2027-01-31', $this->cash);
    app(LedgerService::class)->ingest($this->cash, [['id' => 'ordinary', 'merchant' => 'Example grocer', 'amount_cents' => -900, 'date' => '2026-12-03']]);
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    $this->getJson($this->path.'2032-01')->assertOk()->assertJsonPath('selected.recurring_bills_cents', 1000)
        ->assertJsonPath('prior_year.month', '2031-01');
    $scenario = Record::create(['space_id' => $this->space->id, 'kind' => 'scenario', 'name' => 'Extra income', 'active' => true,
        'data' => ['additional_monthly_income_cents' => 3650]]);
    $this->getJson($this->path.'2027-02&scenario_id='.$scenario->id.'&seasonal=1')->assertOk()->assertJsonPath('scenario_name', 'Extra income')
        ->assertJsonPath('seasonal', true)->assertJsonPath('selected.income_cents', 3360);
    $this->getJson($this->path.'2027-02')->assertOk()->assertJsonPath('scenario_name', null)->assertJsonPath('selected.income_cents', 0);
    $this->getJson($this->path.'2027-02&scenario_id=999999')->assertNotFound();
});

it('preserves missing history, unknown or stale balance, currency, horizon and private scope boundaries', function () {
    $this->getJson($this->path.'2027-01')->assertOk()->assertJsonPath('selected', null);
    ($this->schedule)('Example bill', -1000, '2027-01-15', $this->cash);
    $this->getJson($this->path.'2027-01')->assertOk()->assertJsonPath('selected.income_cents', null)
        ->assertJsonPath('selected.recurring_bills_cents', 1000)->assertJsonPath('selected.net_cash_flow_cents', null)->assertJsonPath('selected.ending_cash_cents', null);
    app(LedgerService::class)->ingest($this->cash, [['id' => 'spend', 'merchant' => 'Fictional groceries', 'amount_cents' => -900, 'date' => '2026-12-03']]);
    foreach ([['balance_cents' => null], ['balance_cents' => 1000, 'observed_at' => now()->subWeek()], ['observed_at' => now()->addDay()]] as $change) {
        $this->cash->update($change);
        $this->getJson($this->path.'2027-01')->assertOk()->assertJsonPath('selected.ending_cash_cents', null)->assertJsonPath('selected.net_cash_flow_cents', -1310);
    }
    $this->cash->update(['currency' => 'CAD']);
    $this->getJson($this->path.'2027-01')->assertOk()->assertJsonPath('selected', null);
    $this->getJson($this->path.'2040-01')->assertOk()->assertJsonPath('selected', null);
    $this->getJson($this->path.'2026-12')->assertUnprocessable();
    $this->getJson($this->path.'2027-01&account_id=999999')->assertNotFound();
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->getJson($this->path.'2027-01')->assertForbidden();
});

it('uses the selected cash authority when a superseded statement balance is stale', function () {
    $connection = \App\Models\Trajectory\Connection::create(['space_id' => $this->space->id, 'external_id' => 'authority-item', 'access_token' => 'fixture-token', 'status' => 'connected']);
    $this->cash->update(['connection_id' => $connection->id, 'source_key' => 'plaid:'.$connection->id.':cash']);
    $old = Account::create(['space_id' => $this->space->id, 'source_key' => 'manual:retired-source', 'kind' => 'cash', 'name' => 'Retired statement',
        'balance_cents' => 9999, 'currency' => 'USD', 'observed_at' => now()->subYear()]);
    app(\App\Services\Trajectory\CashBalanceSourceService::class)->change($this->owner, $this->space, $old, $this->cash->id, 0);
    app(LedgerService::class)->ingest($this->cash, [['id' => 'ordinary', 'merchant' => 'Fixture supplies', 'amount_cents' => -900, 'date' => '2026-12-03']]);

    $result = $this->getJson($this->path.'2027-01')->assertOk()->json('selected');
    expect($result['ending_cash_cents'])->toBe(49690);
    $this->getJson($this->path.'2027-01&account_id='.$old->id)->assertOk()->assertJsonPath('selected', null);
});

it('keeps known bill and income estimates when a debt obligation has no repayment terms', function () {
    Account::create(['space_id' => $this->space->id, 'source_key' => 'manual:unmodeled-card', 'kind' => 'credit', 'name' => 'Card without payment terms',
        'balance_cents' => 20500, 'currency' => 'USD', 'observed_at' => now()]);
    ($this->schedule)('Fictional salary', 55000, '2027-01-01', $this->cash);
    ($this->schedule)('Fictional internet', -7500, '2027-01-02', $this->cash);
    app(LedgerService::class)->ingest($this->cash, [['id' => 'ordinary', 'merchant' => 'Fixture supplies', 'amount_cents' => -900, 'date' => '2026-12-03']]);
    $this->getJson($this->path.'2027-02')->assertOk()->assertJsonPath('selected.income_cents', 55000)
        ->assertJsonPath('selected.recurring_bills_cents', 7500)->assertJsonPath('selected.debt_payments_cents', null)
        ->assertJsonPath('selected.net_cash_flow_cents', null)->assertJsonPath('selected.ending_cash_cents', null)
        ->assertJsonPath('previous.ending_cash_cents', null);
});
