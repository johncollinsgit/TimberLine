<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\User;
use App\Services\Trajectory\PilotService;
use App\Services\Trajectory\RecordService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2031-11-27T12:00:00Z'));
    config(['trajectory.enabled' => true]);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->path = '/trajectory/spaces/'.$this->space->id.'/house';
    $this->actingAs($this->owner);
    $this->record = fn ($kind, $name, $data) => Record::create(['space_id' => $this->space->id, 'kind' => $kind, 'name' => $name, 'data' => $data, 'active' => true]);
    $this->account = fn ($name, $cents) => Account::create(['space_id' => $this->space->id, 'name' => $name, 'kind' => 'loan', 'currency' => 'USD',
        'source_key' => 'house:'.$name, 'balance_cents' => $cents, 'observed_at' => '2031-11-25']);
    $this->property = fn ($name, $cents) => ($this->record)('asset', $name, ['asset_type' => 'property', 'value_cents' => $cents,
        'observed_on' => '2031-10-28', 'liens_reviewed_on' => '2031-11-27', 'reviewed_lien_inventory' => [], 'valuation_source' => 'Owner appraisal']);
});

test('the House reader shows dated verified links, separates credit limits and preserves account scope', function () {
    $home = ($this->property)('Example residence', 20000000);
    ($this->property)('Second property', 0);
    $mortgage = ($this->account)('Mortgage checking loan', 10000000);
    $credit = ($this->account)('Home equity loan', 3600000);
    $terms = ['secured_property_id' => $home->id, 'observed_on' => '2031-11-01', 'confirmed' => true, 'balance_cents' => 15000000];
    ($this->record)('debt', 'Mortgage terms', [...$terms, 'kind' => 'mortgage', 'account_id' => $mortgage->id, 'home_lien_type' => 'mortgage']);
    ($this->record)('debt', 'Credit terms', [...$terms, 'kind' => 'loan', 'account_id' => $credit->id, 'home_lien_type' => 'heloc', 'home_credit_limit_cents' => 5000000, 'home_credit_limit_on' => '2031-11-24']);
    ($this->record)('debt_balance_observation', 'Reviewed lender balance', ['account_id' => $credit->id, 'observed_on' => '2031-11-26', 'balance_cents' => 3000000, 'reviewed' => true, 'source' => 'Lender statement']);

    $this->getJson($this->path)->assertJsonPath('homes.0.equity_cents', null);
    $home->refresh();
    app(RecordService::class)->save($this->owner, $this->space, 'asset', $home->name, [...$home->data, 'confirm_lien_inventory' => true], $home, (int) $home->version);
    $report = $this->getJson($this->path)->assertOk()->json();
    expect($report['homes'][0])->toMatchArray(['value_cents' => 20000000, 'equity_cents' => 7000000, 'equity_share_bps' => 3500,
        'known_secured_cents' => 13000000, 'loan_to_value_bps' => 6500, 'valuation_source' => 'Owner appraisal'])
        ->and($report['homes'][0]['liens'][1])->toMatchArray(['balance_cents' => 3000000, 'balance_on' => '2031-11-26', 'credit_limit_cents' => 5000000, 'unused_limit_cents' => 2000000, 'credit_utilization_bps' => 6000, 'share_of_value_bps' => 1500])
        ->and($report['homes'][1])->toMatchArray(['known_secured_cents' => 0, 'equity_cents' => 0, 'equity_share_bps' => null])
        ->and($credit->fresh()->balance_cents)->toBe(3600000);
    $scoped = $this->getJson($this->path.'?account_id='.$credit->id)->assertOk()->json();
    expect($scoped['homes'])->toHaveCount(1)->and($scoped['homes'][0]['liens'])->toHaveCount(1)
        ->and($scoped['homes'][0])->toMatchArray(['known_secured_cents' => 3000000, 'equity_cents' => null, 'loan_to_value_bps' => null])
        ->and(json_encode($scoped))->not->toContain('Second property')->not->toContain('Mortgage checking loan');
});

test('unassigned names produce no automatic mortgage link and conflicts or missing valuation withhold equity', function () {
    $home = ($this->record)('asset', 'Home', ['asset_type' => 'property', 'value_cents' => 25000000, 'observed_on' => '2031-11-29']);
    $account = ($this->account)('HELOC', 32999);
    $this->getJson($this->path)->assertOk()->assertJsonPath('homes.0.known_secured_cents', null)->assertJsonPath('homes.0.value_cents', null)
        ->assertJsonPath('homes.0.equity_cents', null)->assertJsonPath('unassigned_loans.0.balance_cents', 32999);
    ($this->record)('debt', 'Linked terms', ['account_id' => $account->id, 'secured_property_id' => $home->id, 'home_lien_type' => 'heloc', 'kind' => 'loan']);
    ($this->record)('debt_balance_observation', 'Conflicting statement', ['account_id' => $account->id, 'observed_on' => '2031-11-25', 'balance_cents' => 33000, 'reviewed' => true, 'source' => 'Statement']);
    $this->getJson($this->path)->assertOk()->assertJsonPath('homes.0.liens.0.balance_status', 'conflict')
        ->assertJsonPath('homes.0.known_secured_cents', null)->assertJsonPath('homes.0.equity_cents', null);
    $this->getJson($this->path.'?account_id=999999')->assertNotFound();
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($other)->getJson($this->path)->assertForbidden();
});

test('property and loan edits use the versioned records workflow, reject a non-property link and preserve unsigned terms', function () {
    $records = app(RecordService::class);
    $home = $records->save($this->owner, $this->space, 'asset', 'Example residence', ['asset_type' => 'property', 'value_cents' => 900000, 'observed_on' => '2031-11-20', 'liens_reviewed_on' => '2031-11-20']);
    $terms = ['kind' => 'loan', 'balance_cents' => 1000000, 'apr_bps' => 400, 'payment_cents' => 5000, 'escrow_cents' => 0, 'fees_cents' => 0,
        'next_due_on' => '2031-12-01', 'observed_on' => '2031-11-26', 'confirmed' => true, 'secured_property_id' => $home->id, 'home_lien_type' => 'heloc',
        'home_credit_limit_cents' => 1400000, 'home_credit_limit_on' => '2031-11-01'];
    $saved = $records->save($this->owner, $this->space, 'debt', 'Private lender', $terms);
    $this->getJson($this->path)->assertJsonPath('homes.0.equity_cents', null);
    $records->save($this->owner, $this->space, 'asset', $home->name, [...$home->data, 'confirm_lien_inventory' => true], $home, (int) $home->version);
    $this->getJson($this->path)->assertJsonPath('homes.0.equity_cents', -100000)->assertJsonPath('homes.0.equity_share_bps', -1111);
    $other = ($this->record)('asset', 'Vehicle', ['asset_type' => 'vehicle']);
    expect(fn () => $records->save($this->owner, $this->space, 'debt', 'Private lender', [...$terms, 'secured_property_id' => $other->id], $saved, $saved->version))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    unset($terms['secured_property_id'], $terms['home_lien_type'], $terms['home_credit_limit_cents'], $terms['home_credit_limit_on']);
    $records->save($this->owner, $this->space, 'debt', 'Unsecured loan', $terms);
    $this->deleteJson('/trajectory/spaces/'.$this->space->id.'/records/'.$saved->id, ['version' => $saved->version])->assertOk();
    $this->getJson($this->path)->assertJsonPath('homes.0.inventory_current', false)
        ->assertJsonPath('homes.0.known_secured_cents', null)->assertJsonPath('homes.0.equity_cents', null);
});
