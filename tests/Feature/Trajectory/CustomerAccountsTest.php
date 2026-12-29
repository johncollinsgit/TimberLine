<?php

use App\Models\Trajectory\Event;
use App\Models\User;
use App\Services\Trajectory\PilotService;

beforeEach(function (): void {
    config(['trajectory.enabled' => true]);
    $this->customer = User::factory()->create(['role' => 'pouring', 'is_active' => true]);
    [$this->space] = app(PilotService::class)->prepare($this->customer, null, true);
    $this->accountsUrl = '/trajectory/spaces/'.$this->space->id.'/accounts';
    $this->actingAs($this->customer);
});

test('a customer can start with an unknown balance and record an observed zero', function (): void {
    $account = $this->postJson($this->accountsUrl, ['name' => 'Savings', 'kind' => 'cash'])
        ->assertCreated()->assertJsonPath('balance_cents', null)->assertJsonPath('observed_at', null)->json('id');
    $this->postJson($this->accountsUrl, ['name' => 'Checking', 'kind' => 'cash', 'balance_cents' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('observed_on');
    $this->postJson($this->accountsUrl, ['name' => 'Checking', 'kind' => 'cash', 'observed_on' => now()->toDateString()])
        ->assertUnprocessable()->assertJsonValidationErrors('balance_cents');
    $this->patchJson($this->accountsUrl.'/'.$account, ['balance_cents' => 0, 'observed_on' => now()->toDateString()])->assertOk();
    $this->assertDatabaseHas('trajectory_accounts', ['id' => $account, 'balance_cents' => 0]);
});

test('account names are tenant scoped and audited without changing money or source identity', function (): void {
    $id = $this->postJson($this->accountsUrl, ['name' => 'Old name', 'kind' => 'credit', 'balance_cents' => 1050, 'observed_on' => now()->toDateString()])->assertCreated()->json('id');
    $rename = $this->accountsUrl.'/'.$id.'/name';
    $this->patchJson($rename, ['name' => 'Travel card'])->assertOk();
    $this->patchJson($rename, ['name' => 'Travel card'])->assertOk();
    $this->assertDatabaseHas('trajectory_accounts', ['id' => $id, 'name' => 'Travel card', 'balance_cents' => 1050]);
    $events = Event::where('action', 'account_renamed')->where('record_id', $id)->get();
    expect($events)->toHaveCount(1)->and($events->first()->before)->toBe(['name' => 'Old name'])
        ->and($events->first()->after)->toBe(['name' => 'Travel card']);
    $this->patchJson($rename, ['name' => ' '])->assertUnprocessable();

    $other = User::factory()->create(['role' => 'pouring', 'is_active' => true]);
    [$otherSpace] = app(PilotService::class)->prepare($other, null, true);
    $this->actingAs($other)->patchJson($rename, ['name' => 'New name'])->assertForbidden();
    $this->patchJson('/trajectory/spaces/'.$otherSpace->id.'/accounts/'.$id.'/name', ['name' => 'New name'])->assertNotFound();
    $this->assertDatabaseHas('trajectory_accounts', ['id' => $id, 'name' => 'Travel card']);
});

test('ordinary dashboard traffic does not exhaust the separate bank connection limit', function (): void {
    for ($i = 0; $i < 12; $i++) {
        $this->getJson('/trajectory/businesses')->assertOk();
    }
    // Invalid inputs reach validation without attempting a provider claim.
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/trajectory/spaces/'.$this->space->id.'/banks/simplefin', [])->assertUnprocessable();
    }
    $this->postJson('/trajectory/spaces/'.$this->space->id.'/banks/simplefin', [])->assertTooManyRequests();
});

test('the accounts projection returns balances and bank controls without building a full dashboard', function (): void {
    $id = $this->postJson($this->accountsUrl, ['name' => 'Test savings', 'kind' => 'cash', 'balance_cents' => 1200, 'observed_on' => now()->toDateString()])
        ->assertCreated()->json('id');
    $url = '/trajectory/spaces/'.$this->space->id.'/dashboard?projection=accounts';
    $full = $this->getJson('/trajectory/spaces/'.$this->space->id.'/dashboard?account_id='.$id)->assertOk();
    $response = $this->getJson($url.'&account_id='.$id)
        ->assertOk()
        ->assertJsonPath('projection', 'accounts_context')
        ->assertJsonPath('scope_filter.account_id', $id)
        ->assertJsonPath('accounts.0.balance_cents', 1200)
        ->assertJsonStructure(['scope_filter', 'settings', 'providers', 'connections', 'definitions', 'cash_source_version']);
    expect($response->json())->not->toHaveKeys(['transactions', 'forecast', 'money_flow', 'net_worth_history']);
    expect(strlen($response->getContent()))->toBeLessThan(strlen($full->getContent()));
    $this->getJson($url.'&account_id=999999')->assertNotFound();
    $this->actingAs(User::factory()->create(['is_active' => true]))->getJson($url)->assertForbidden();
});
