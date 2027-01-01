<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\DashboardService;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use App\Services\Trajectory\RecordService;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2028-01-30T12:00:00Z'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->update(['timezone' => 'UTC', 'settings' => ['income_expectations' => ['income' => 90000], 'flexible_monthly_cents' => 20000]]);
    $account = fn ($kind, $cents) => Account::create(['space_id' => $this->space->id, 'source_key' => 'fictional:'.$kind, 'name' => 'Test '.$kind,
        'kind' => $kind, 'currency' => 'USD', 'balance_cents' => $cents, 'observed_at' => now(), 'history_start' => '2025-01-01']);
    $this->bank = $account('cash', 500000);
    $this->loan = $account('loan', 73000);
    $this->save = fn ($kind, $d, $old = null) => app(RecordService::class)->save($this->owner, $this->space, $kind, 'Test '.$kind, $d, $old, $old?->version);
    $this->notice = ['account_id' => $this->loan->id, 'payment_type' => 'scheduled_payment', 'due_on' => '2028-01-31',
        'amount_cents' => 5400, 'observed_on' => '2028-01-04', 'source' => 'Test installment schedule', 'confirmed' => true, 'cash_schedule_through' => '2028-02-29'];
    $this->dash = fn () => app(DashboardService::class)->build($this->space, viewer: $this->owner, planningOnly: true);
});

test('cash schedules enter the income plan, bills and dated cash exactly once without manufacturing payoff terms', function (): void {
    $need = ($this->save)('medical_need', ['ministry' => 'Test', 'status' => 'unknown', 'reserve_shares' => true]);
    $bill = ($this->save)('medical_bill', ['medical_need_record_id' => $need->id, 'provider' => 'Fixture', 'reference' => 'sample', 'billed_cents' => 35000, 'adjustment_cents' => 0,
        'paid_before_tracking_cents' => 0, 'payment_cents' => 1700, 'next_due_on' => '2027-12-31', 'cash_schedule_through' => '2028-02-29', 'confirmed' => false]);
    ($this->save)('medical_share', ['medical_need_record_id' => $need->id, 'status' => 'received', 'paid_on' => '2028-01-03', 'amount_cents' => 18000]);
    $notice = ($this->save)('payment_notice', $this->notice);
    $debt = app(\App\Services\Trajectory\DebtScenarioSourceService::class)->build($this->space, planViewer: $this->owner);
    expect(collect($debt['inventory'])->sum('scheduled_cash.amount_cents'))->toBe(7100);
    $plan = ($this->dash)();
    expect($plan['planning']['debt_strategy']['missing'])->toHaveCount(2)
        ->and($plan['planning']['fixed_monthly_cents'])->toBe(7100)
        ->and($plan['household_trajectory']['monthly']['medical_installments_cents'])->toBe(1700)
        ->and($plan['household_trajectory']['monthly']['sustainable_cents'])->toBe(27100)
        ->and($plan['monthly_bills']['summary']['known_total_cents'])->toBe(7100);
    $rows = collect($plan['monthly_bills']['rows'])->whereIn('record_id', [$bill->id, $notice->id]);
    expect($rows)->toHaveCount(4)->and($rows->pluck('key')->unique())->toHaveCount(4);
    $dash = app(DashboardService::class)->build($this->space, viewer: $this->owner);
    $daily = collect($dash['forecast']['daily'])->keyBy('date');
    expect($daily['2028-01-31']['cash_cents'])->toBe(492900)
        ->and($daily['2028-01-31']['medical_reserve_cents'])->toBe(16300)
        ->and($daily['2028-02-29']['cash_cents'])->toBe(485800)
        ->and($daily['2028-03-31']['cash_cents'])->toBe(485800)
        ->and($daily['2028-03-31']['debt_cents'])->toBe(108000)
        ->and($bill->refresh()->data['confirmed'])->toBeFalse()
        ->and($this->bank->refresh()->balance_cents)->toBe(500000)->and(Transaction::count())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2028-03-01T12:00:00Z'));
    expect(($this->dash)()['planning']['fixed_monthly_cents'])->toBe(0);
});

test('a new notice supersedes a schedule and a complete debt replaces all its notices', function (): void {
    ($this->save)('payment_notice', [...$this->notice, 'observed_on' => '2028-01-03', 'cash_schedule_through' => null]);
    ($this->save)('payment_notice', $this->notice);
    expect(app(DashboardService::class)->build($this->space)['forecast']['daily'][0]['cash_cents'])->toBe(494600);
    ($this->save)('payment_notice', [...$this->notice, 'observed_on' => '2028-01-05', 'amount_cents' => 6200]);
    expect(($this->dash)()['planning']['fixed_monthly_cents'])->toBe(6200);
    ($this->save)('debt', ['account_id' => $this->loan->id, 'kind' => 'loan', 'balance_cents' => 73000, 'apr_bps' => 200, 'payment_cents' => 6400,
        'escrow_cents' => 0, 'fees_cents' => 0, 'next_due_on' => '2028-01-31', 'observed_on' => '2028-01-04', 'confirmed' => true]);
    $data = ($this->dash)();
    expect($data['planning']['fixed_monthly_cents'])->toBe(6400)->and($data['monthly_bills']['summary']['known_total_cents'])->toBe(6400);
});

test('one exact prior installment is excluded from daily learning but a separate purchase is retained', function (): void {
    ($this->save)('payment_notice', $this->notice);
    app(LedgerService::class)->ingest($this->bank, [['id' => 'paid', 'date' => '2028-01-03', 'merchant' => 'Fictional example', 'amount_cents' => -5300],
        ['id' => 'unrelated', 'date' => '2028-01-03', 'merchant' => 'Fictional example', 'amount_cents' => -4500]]);
    $paid = Transaction::whereAmountCents(-5300)->firstOrFail();
    ($this->save)('bill_observation', ['reference' => 'paid-test', 'obligation_month' => '2027-12', 'category' => 'health', 'amount_cents' => 5300, 'status' => 'paid',
        'account_id' => $this->loan->id, 'transaction_id' => $paid->id, 'due_on' => '2027-12-31', 'paid_on' => '2028-01-03', 'source' => 'Test source', 'observed_on' => '2028-01-10', 'reviewed' => true]);
    $data = ($this->dash)();
    expect($data['planning']['flexible_ids'])->toBe([Transaction::whereAmountCents(-4500)->firstOrFail()->id]);
    $daily = app(DashboardService::class)->build($this->space)['forecast']['daily'];
    expect($daily[0]['cash_cents'])->toBe(500000 - 5400 - 50);
});

test('a minimum or unchecked notice cannot authorize a recurring debit', function (): void {
    foreach ([['confirmed' => false], ['payment_type' => 'minimum_due'], ['cash_schedule_through' => '2028-02-10'], ['cash_schedule_through' => '2027-12-31']] as $overrides) {
        expect(fn () => ($this->save)('payment_notice', [...$this->notice, ...$overrides]))->toThrow(HttpException::class);
    }
    ($this->save)('payment_notice', [...$this->notice, 'cash_schedule_through' => null]);
    expect(($this->dash)()['planning']['fixed_monthly_cents'])->toBe(0);
});

test('a dated feed update explains an undated balance without dating it or exposing connection details', function (): void {
    $connection = Connection::create(['space_id' => $this->space->id, 'institution_name' => 'Example Bank', 'external_id' => 'mock-item', 'access_token' => 'test-only-key',
        'status' => 'connected', 'synced_at' => now(), 'coverage' => ['plaid_transactions_updated_at' => '2028-01-30T10:00:00Z', 'unused' => 'test-only-marker']]);
    $this->bank->update(['observed_at' => null, 'connection_id' => $connection->id, 'source_key' => 'plaid:'.$connection->id.':bank']);
    $data = ($this->dash)()['household_trajectory']['cash'];
    expect($data['undated_feeds'][0]['transactions_at'])->toBe('2028-01-30T10:00:00Z')
        ->and($data['undated_feeds'][0]['count'])->toBe(1)->and($data['available_cents'])->toBeNull()
        ->and($data['accounts'][0]['observed_on'])->toBeNull()
        ->and(json_encode($data))->not->toContain('test-only-');
});
