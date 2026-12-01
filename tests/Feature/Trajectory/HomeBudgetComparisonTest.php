<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00 UTC'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->update(['timezone' => 'UTC']);
    $this->account = fn ($key) => Account::create(['space_id' => $this->space->id, 'kind' => 'cash', 'currency' => 'USD', 'name' => $key, 'source_key' => $key,
        'history_start' => '2025-01-01', 'observed_at' => now()]);
    $this->cash = ($this->account)('comparison-cash');
    $this->other = ($this->account)('comparison-saving');
    $this->plan = Record::create(['space_id' => $this->space->id, 'kind' => 'budget', 'name' => 'Food allowance', 'active' => true, 'version' => 1,
        'data' => ['category' => 'groceries', 'purpose' => 'spending', 'monthly_cents' => 20000, 'effective_on' => '2026-01-01', 'reviewed' => true]]);
    $this->post = function ($account, $key, $date, $amount, $flow): void {
        app(LedgerService::class)->ingest($account, [['id' => $key, 'date' => $date, 'merchant' => 'Fictional Market', 'amount_cents' => $amount]]);
        Transaction::where('account_id', $account->id)->where('source_key', $account->source_key.':'.$key)->update(['category' => 'groceries', 'flow' => $flow, 'reviewed' => true]);
    };
    $this->actingAs($this->owner);
    $this->path = '/trajectory/spaces/'.$this->space->id.'/budget-envelopes?comparisons=1&month=';
    $this->food = fn ($data) => collect($data['comparison']['rows'])->firstWhere('category', 'groceries');
});

test('future comparisons separate planned amounts from scoped net spending and exclude internal payments', function (): void {
    ($this->post)($this->cash, 'purchase', '2026-12-05', -5000, 'expense');
    ($this->post)($this->cash, 'return', '2026-12-08', 500, 'refund');
    ($this->post)($this->cash, 'transfer', '2026-12-09', -8000, 'transfer');
    ($this->post)($this->other, 'food', '2026-12-10', -1000, 'expense');
    ($this->post)($this->cash, 'last-year', '2026-01-12', -200, 'expense');
    $report = $this->getJson($this->path.'2027-01')->assertOk()->json();
    expect($report['future'])->toBeTrue()->and($report['comparison']['previous_month'])->toBe('2026-12')
        ->and($report['comparison']['previous_through'])->toBe('2026-12-15')
        ->and($report['comparison']['year_month'])->toBe('2026-01');
    $food = ($this->food)($report);
    expect($food['plan_cents'])->toBe(20000)
        ->and($food['previous'])->toBe(['cents' => 5500, 'status' => 'partial'])
        ->and($food['year'])->toBe(['cents' => 200, 'status' => 'recorded']);
    $accountReport = $this->getJson($this->path.'2027-01&account_id='.$this->cash->id)->assertOk()->json();
    expect($accountReport['rows'])->toBe([])->and($accountReport['account_id'])->toBe($this->cash->id)
        ->and(($this->food)($accountReport)['previous']['cents'])->toBe(4500);
    $this->getJson($this->path.'2027-01&account_id=999999')->assertNotFound();
});

test('covered zero and missing historical evidence remain distinct even when other categories have evidence', function (): void {
    $report = $this->getJson($this->path.'2026-12')->assertOk()->json();
    expect(($this->food)($report)['previous'])->toBe(['cents' => 0, 'status' => 'recorded']);
    $this->cash->update(['history_start' => null]);
    ($this->post)($this->cash, 'bus', '2026-11-10', -450, 'expense');
    Transaction::where('account_id', $this->cash->id)->update(['category' => 'transport']);
    $report = $this->getJson($this->path.'2026-12')->assertOk()->json();
    expect(($this->food)($report)['previous'])->toBe(['cents' => null, 'status' => 'unavailable'])
        ->and(collect($report['rows'])->firstWhere('category', 'groceries')['suggestion']['amount_cents'])->toBeNull();
    $later = $this->getJson($this->path.'2027-03')->assertOk()->json();
    expect(($this->food)($later)['previous']['cents'])->toBeNull()->and($later['comparison']['previous_through'])->toBeNull();
    expect($this->plan->fresh()->version)->toBe(1);
});

test('bill context follows the requested calendar month while payment evidence retains the real as-of date', function (): void {
    Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Fictional utility', 'active' => true, 'version' => 1,
        'data' => ['account_id' => $this->cash->id, 'amount_cents' => -1200, 'merchant' => 'Fictional utility', 'confirmed' => true,
            'expense_type' => 'fixed', 'cadence' => 'monthly', 'next_due_on' => '2026-12-20', 'category' => 'utilities']]);
    $path = '/trajectory/spaces/'.$this->space->id.'/visual-context?month=2027-02&account_id=';
    $bills = $this->getJson($path.$this->cash->id)->assertOk()->json('monthly_bills');
    expect($bills['month'])->toBe('2027-02')->and($bills['as_of'])->toBe('2026-12-15')
        ->and(collect($bills['rows'])->pluck('due_on')->all())->toBe(['2027-02-20'])
        ->and($bills['summary']['known_total_cents'])->toBe(1200)->and($bills['summary']['bank_cash_paid_cents'])->toBeNull();
    $this->getJson($path.$this->other->id)->assertOk()->assertJsonCount(0, 'monthly_bills.rows');
});

test('selected month actuals and remaining allowances preserve account and evidence boundaries', function (): void {
    ($this->post)($this->cash, 'food', '2026-11-05', -3200, 'expense');
    ($this->post)($this->cash, 'refund', '2026-11-06', 200, 'refund');
    ($this->post)($this->other, 'other-food', '2026-11-07', -1500, 'expense');
    ($this->post)($this->cash, 'payment', '2026-11-08', -4100, 'card_payment');
    $whole = ($this->food)($this->getJson($this->path.'2026-11')->assertOk()->json());
    expect($whole['actual'])->toBe(['cents' => 4500, 'status' => 'recorded'])
        ->and($whole['remaining_cents'])->toBe(15500);
    $single = ($this->food)($this->getJson($this->path.'2026-11&account_id='.$this->cash->id)->assertOk()->json());
    expect($single['actual'])->toBe(['cents' => 3000, 'status' => 'recorded'])
        ->and($single['remaining_cents'])->toBeNull();
    $this->cash->update(['history_start' => null]);
    $partial = ($this->food)($this->getJson($this->path.'2026-11')->assertOk()->json());
    expect($partial['actual'])->toBe(['cents' => 4500, 'status' => 'partial'])
        ->and($partial['remaining_cents'])->toBeNull();
    $future = ($this->food)($this->getJson($this->path.'2027-03')->assertOk()->json());
    expect($future['actual'])->toBe(['cents' => null, 'status' => 'unavailable'])
        ->and($future['remaining_cents'])->toBeNull();
});

test('an unfinished bank backfill cannot turn a missing category into zero or a remaining allowance', function (): void {
    $connection = Connection::create(['space_id' => $this->space->id, 'provider' => 'plaid', 'external_id' => 'fixture-incomplete',
        'access_token' => 'fixture', 'status' => 'connected', 'synced_at' => now(), 'coverage' => ['history_complete' => false]]);
    $this->cash->update(['connection_id' => $connection->id]);
    ($this->post)($this->cash, 'food', '2026-11-05', -3200, 'expense');
    $read = fn () => ($this->food)($this->getJson($this->path.'2026-11')->assertOk()->json());
    $partial = $read();
    expect($partial['actual'])->toBe(['cents' => 3200, 'status' => 'partial'])
        ->and($partial['remaining_cents'])->toBeNull()->and($partial['previous']['cents'])->toBeNull();
    $connection->update(['coverage' => ['history_complete' => true]]);
    expect($read()['previous']['cents'])->toBeNull();
    $connection->update(['coverage' => ['history_complete' => true, 'plaid_transactions_updated_at' => now()->toIso8601String()]]);
    expect($read()['previous'])->toBe(['cents' => 0, 'status' => 'recorded']);
    $connection->update(['synced_at' => '2026-10-01']);
    expect($read()['previous']['cents'])->toBeNull();
});
