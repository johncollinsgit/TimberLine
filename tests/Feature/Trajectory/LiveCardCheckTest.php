<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\User;
use App\Services\Trajectory\PilotService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['trajectory.enabled' => true, 'trajectory.plaid.environment' => 'sandbox', 'trajectory.plaid.client_id' => 'fixture', 'trajectory.plaid.secret' => 'fixture']);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->connection = Connection::create(['space_id' => $this->space->id, 'external_id' => 'fixture-card', 'access_token' => 'fixture', 'status' => 'connected', 'coverage' => ['owner_user_id' => $this->owner->id]]);
    $this->accounts = [];
    foreach (['cash', 'credit', 'unlinked'] as $kind) {
        $this->accounts[$kind] = Account::create(['space_id' => $this->space->id, 'source_key' => ($kind === 'unlinked' ? 'manual' : 'plaid:'.$this->connection->id).':'.$kind, 'name' => $kind, 'kind' => $kind === 'cash' ? 'cash' : 'credit', 'currency' => 'USD', 'connection_id' => $kind === 'unlinked' ? null : $this->connection->id]);
    }
    $this->actingAs($this->owner);
    $this->path = '/trajectory/spaces/'.$this->space->id.'/card-check';
    $this->period = ['from' => '2025-01-01', 'through' => '2025-01-31'];
});

it('uses live balances and separates the two posted payment legs, with unsupported balances unavailable', function () {
    $accounts = [['account_id' => 'credit', 'type' => 'credit', 'balances' => ['iso_currency_code' => 'USD', 'current' => 0]], ['account_id' => 'cash', 'type' => 'depository', 'balances' => ['iso_currency_code' => 'USD']]];
    $tx = ['account_id' => 'cash', 'transaction_id' => 'posted', 'amount' => 16, 'date' => '2025-01-10', 'pending' => false, 'iso_currency_code' => 'USD', 'personal_finance_category' => ['detailed' => 'LOAN_PAYMENTS_CREDIT_CARD_PAYMENT']];
    Http::fake(['*/accounts/balance/get' => Http::response(['accounts' => [$accounts[0]]]), '*/transactions/get' => Http::response(['accounts' => $accounts, 'total_transactions' => 3, 'transactions' => [$tx, [...$tx, 'transaction_id' => 'pending', 'pending' => true], [...$tx, 'transaction_id' => 'incoming', 'account_id' => 'credit', 'amount' => -16]]]), '*/item/get' => Http::response(['status' => ['transactions' => ['last_successful_update' => '2025-01-31T12:00:00Z']]])]);
    $rows = collect($this->getJson($this->path.'?'.http_build_query($this->period))->assertOk()->json('accounts'))->keyBy('name');
    expect($rows['credit']['balance_cents'])->toBe(0)->and($rows['cash']['payment_cents'])->toBe(1600)->and($rows['credit']['payment_cents'])->toBe(1600)->and($rows['unlinked']['balance_cents'])->toBeNull();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/accounts/balance/get') && $request['options']['account_ids'] === ['credit']);
});

it('keeps failures unavailable and does not request other accounts for a scoped view', function () {
    Http::fake(['*/transactions/get' => Http::response(['error_code' => 'PRODUCT_NOT_READY'], 400)]);
    $rows = $this->getJson($this->path.'?'.http_build_query([...$this->period, 'account_id' => $this->accounts['cash']->id]))->assertOk()->json('accounts');
    expect($rows)->toHaveCount(1)->and($rows[0]['payment_cents'])->toBeNull();
    Http::assertSentCount(1);
    $this->getJson($this->path.'?'.http_build_query([...$this->period, 'account_id' => 999999]))->assertNotFound();
});
it('checks only the explicitly mapped card for a company finance viewer without household access', function () {
    $tenant = \App\Models\Tenant::create(['name' => 'Bank mapping company', 'slug' => 'bank-mapping-company']);
    $tenant->accessProfile()->create(['enabled_features' => ['base']]);
    $reader = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    foreach ([$this->owner, $reader] as $member) {
        $tenant->users()->attach($member->id, ['role' => 'owner', 'membership_active' => true]);
    }
    [, $business] = app(PilotService::class)->prepare($this->owner, $tenant, true);
    $this->accounts['credit']->update(['space_id' => $business->id]);
    $this->connection->update(['coverage' => [...$this->connection->coverage, 'account_spaces' => ['credit' => $business->id]]]);
    Http::preventStrayRequests();
    Http::fake(['*/accounts/balance/get' => Http::response(['accounts' => [['account_id' => 'credit', 'type' => 'credit', 'balances' => ['iso_currency_code' => 'USD', 'current' => 123.45]]]]), '*/transactions/get' => Http::response(['accounts' => [['account_id' => 'credit']], 'transactions' => [], 'total_transactions' => 0]), '*/item/get' => Http::response([])]);
    $url = '/trajectory/spaces/'.$business->id.'/card-check?'.http_build_query($this->period);
    $this->actingAs($reader)->getJson($url)->assertOk()->assertJsonCount(1, 'accounts')->assertJsonPath('accounts.0.balance_cents', 12345)->assertJsonPath('accounts.0.balance_as_of', null);
    $this->getJson($this->path.'?'.http_build_query($this->period))->assertForbidden();
    Http::assertNotSent(fn ($request) => in_array('cash', $request['options']['account_ids'] ?? [], true));
    $this->connection->update(['coverage' => ['owner_user_id' => $this->owner->id]]);
    $this->getJson($url)->assertOk()->assertJsonPath('accounts.0.balance_cents', null);
});
