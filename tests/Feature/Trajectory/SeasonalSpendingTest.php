<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\AttributionService;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['trajectory.enabled' => true, 'trajectory_mobile.inbox_enabled' => false]);
    $this->travelTo(CarbonImmutable::parse('2027-12-10 12:00', 'UTC'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->update(['timezone' => 'UTC']);
    $this->account = Account::create(['space_id' => $this->space->id, 'source_key' => 'season-test', 'name' => 'Christmas travel account',
        'kind' => 'cash', 'currency' => 'USD', 'balance_cents' => 0, 'observed_at' => now(), 'history_start' => '2026-01-01']);
    $this->post = function (string $key, string $day, int $amount, string $category, string $flow = 'expense', bool $pending = false): Transaction {
        app(LedgerService::class)->ingest($this->account, [['id' => $key, 'date' => $day, 'amount_cents' => $amount,
            'merchant' => 'Edisto Christmas market', 'pending' => $pending]]);
        $row = Transaction::where('account_id', $this->account->id)->where('source_key', 'season-test:'.$key)->firstOrFail();
        $row->update(['category' => $category, 'flow' => $flow, 'reviewed' => true]);

        return $row;
    };
    $this->base = '/trajectory/spaces/'.$this->space->id;
    $this->actingAs($this->owner);
    $this->cards = fn (string $month) => collect($this->getJson($this->base.'/budget-envelopes?month='.$month)
        ->assertOk()->json('seasonal_spending'))->keyBy('category');
    $this->define = fn (string $key) => app(AttributionService::class)->saveDefinition($this->owner, $this->space,
        'category_definition', ucfirst($key), ['key' => $key, 'direction' => 'expense']);
});

test('personal seasons use the displayed year, explicit allocations and net posted purchases', function (): void {
    ($this->define)('edisto');
    ($this->define)('christmas');
    ($this->post)('old', '2026-11-29', -4200, 'christmas');
    ($this->post)('oct', '2027-10-31', -9999, 'christmas');
    ($this->post)('nov', '2027-11-01', -1200, 'edisto');
    ($this->post)('ambiguous', '2027-11-01', -9999, 'gifts');
    ($this->post)('refund', '2027-11-30', 500, 'edisto', 'refund');
    ($this->post)('transfer', '2027-11-03', -9999, 'edisto', 'transfer');
    ($this->post)('hold', '2027-11-03', -9999, 'christmas', pending: true);
    $split = ($this->post)('split', '2027-11-02', -10000, 'christmas');
    $attribution = app(AttributionService::class);
    $attribution->save($this->owner, $this->space, $split, [
        ['space_id' => $this->space->id, 'amount_cents' => -3000, 'category' => 'edisto'],
        ['space_id' => $this->space->id, 'amount_cents' => -4500, 'category' => 'christmas'],
        ['space_id' => $this->space->id, 'amount_cents' => -2500, 'category' => 'groceries'],
    ], $split->version);
    ($this->post)('dec', '2027-12-01', -2000, 'christmas');
    ($this->post)('overrefund', '2027-12-10', 7500, 'christmas', 'refund');
    ($this->post)('later', '2027-12-11', -9999, 'christmas');
    $november = ($this->cards)('2027-11');
    expect($november->keys()->all())->toBe(['edisto', 'christmas'])
        ->and($november['edisto']['net_spent_cents'])->toBe(3700)
        ->and($november['christmas']['net_spent_cents'])->toBe(8999)
        ->and($november['christmas']['through'])->toBe('2027-12-10');
    $december = ($this->cards)('2027-12');
    expect($december->keys()->all())->toBe(['edisto', 'christmas'])
        ->and($december['christmas'])->toMatchArray(['from' => '2027-01-01', 'through' => '2027-12-10', 'net_spent_cents' => 8999, 'range_covered' => true])
        ->and(($this->cards)('2026-12')['christmas']['net_spent_cents'])->toBe(4200)
        ->and(($this->cards)('2025-11')['edisto']['net_spent_cents'])->toBeNull()
        ->and(($this->cards)('2025-12')['christmas']['through'])->toBe('2025-12-31')
        ->and(($this->cards)('2027-10'))->toBeEmpty()
        ->and(($this->cards)('2028-01'))->toBeEmpty();
});

test('seasonal coverage distinguishes a partial season, missing history, known zero and the upcoming season', function (): void {
    ($this->define)('edisto');
    ($this->define)('christmas');
    ($this->post)('known', '2027-12-01', -1800, 'christmas');
    $this->account->update(['history_start' => '2027-12-01']);
    expect(($this->cards)('2027-12')['christmas'])->toMatchArray(['net_spent_cents' => 1800, 'range_covered' => false])
        ->and(($this->cards)('2027-11')['edisto']['net_spent_cents'])->toBeNull()
        ->and(($this->cards)('2028-11')['edisto'])->toMatchArray(['through' => null, 'net_spent_cents' => null]);
    $this->account->update(['history_start' => '2027-01-01']);
    expect(($this->cards)('2027-11')['edisto'])->toMatchArray(['net_spent_cents' => 0, 'range_covered' => true]);
});

test('the personal editor and cards opt into only the household’s active expense categories', function (): void {
    $unconfigured = $this->getJson($this->base.'/analysis')->assertOk()->json('category_options');
    expect(array_intersect(['gifts', 'christmas', 'edisto'], $unconfigured))->toBeEmpty()
        ->and(($this->cards)('2027-11')->pluck('reason')->all())->toBe(['category_not_configured', 'category_not_configured']);
    ($this->define)('gifts');
    expect(($this->cards)('2027-11')['christmas'])->toMatchArray(['configured' => false, 'net_spent_cents' => null]);
    $edisto = ($this->define)('edisto');
    expect(($this->cards)('2027-11')->keys()->all())->toBe(['edisto', 'christmas'])
        ->and(($this->cards)('2027-12')['edisto']['configured'])->toBeTrue();
    ($this->define)('christmas');
    $report = $this->getJson($this->base.'/analysis')->assertOk()->json();
    expect(array_count_values($report['category_options']))->toMatchArray(['gifts' => 1, 'edisto' => 1, 'christmas' => 1])
        ->and(collect($report['category_definitions'])->firstWhere('key', 'gifts')['record_id'])->not->toBeNull();
    $row = ($this->post)('reclassify', '2027-12-01', -5000, 'gifts');
    $this->patchJson($this->base.'/transactions/'.$row->id, ['version' => $row->version, 'category' => 'christmas',
        'flow' => 'expense', 'face_punched' => false, 'bullshit_spending' => false])->assertOk();
    expect(($this->cards)('2027-12')['christmas']['net_spent_cents'])->toBe(5000);
    $edisto->update(['active' => false]);
    expect(($this->cards)('2027-11')->keys()->all())->toBe(['edisto', 'christmas']);
    $otherOwner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$otherHousehold] = app(PilotService::class)->prepare($otherOwner, null, true);
    $otherBase = '/trajectory/spaces/'.$otherHousehold->id;
    $otherOptions = $this->actingAs($otherOwner)->getJson($otherBase.'/analysis')->assertOk()->json('category_options');
    expect(array_intersect(['gifts', 'christmas', 'edisto'], $otherOptions))->toBeEmpty();
    $this->getJson($otherBase.'/budget-envelopes?month=2027-11')->assertOk()->assertJsonPath('seasonal_spending.0.configured', false)->assertJsonPath('seasonal_spending.1.configured', false);
    $this->actingAs($this->owner);
    $tenant = Tenant::create(['slug' => 'season-test-company', 'name' => 'Fictional Company']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
    $this->owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    [, $business] = app(PilotService::class)->prepare($this->owner, $tenant, true);
    $businessBase = '/trajectory/spaces/'.$business->id;
    $businessReport = $this->getJson($businessBase.'/analysis')->assertOk()->json();
    expect(array_intersect(['gifts', 'christmas', 'edisto'], $businessReport['category_options']))->toBeEmpty();
    app(AttributionService::class)->saveDefinition($this->owner, $business, 'category_definition', 'Christmas',
        ['key' => 'christmas', 'direction' => 'expense']);
    $this->getJson($businessBase.'/budget-envelopes?month=2027-11')->assertOk()->assertJsonPath('seasonal_spending', []);
});

test('annual seasonal drilldown reconciles merchants and attributed subcategories within program, account and ownership boundaries', function (): void {
    $christmas = ($this->define)('christmas');
    $attribution = app(AttributionService::class);
    $child = $attribution->saveDefinition($this->owner, $this->space, 'category_definition', 'Travel gifts', [
        'key' => 'travel_gifts', 'direction' => 'expense', 'parent_record_id' => $christmas->id]);
    $program = $attribution->saveDefinition($this->owner, $this->space, 'program', 'Holiday drive', ['key' => 'holiday_drive']);
    $early = ($this->post)('january', '2027-01-02', -11000, 'groceries');
    $attribution->save($this->owner, $this->space, $early, [
        ['space_id' => $this->space->id, 'amount_cents' => -7700, 'category' => 'christmas', 'subcategory_record_id' => $child->id, 'program_record_id' => $program->id],
        ['space_id' => $this->space->id, 'amount_cents' => -3300, 'category' => 'christmas'],
    ], $early->version);
    ($this->post)('credit', '2027-06-14', 5000, 'christmas', 'refund');
    ($this->post)('ignore', '2027-09-12', -7700, 'groceries');
    $other = Account::create(['space_id' => $this->space->id, 'kind' => 'cash', 'name' => 'Separate account', 'currency' => 'USD',
        'source_key' => 'other-scope', 'history_start' => '2027-01-01', 'observed_at' => now()]);
    [$foreign] = app(PilotService::class)->prepare(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]), null, true);
    $url = $this->base.'/seasonal-spending?month=2027-11&category=christmas';
    $body = $this->getJson($url)->assertOk()->json();
    expect($body)->toMatchArray(['from' => '2027-01-01', 'through' => '2027-12-10', 'entry_count' => 3, 'transaction_count' => 2,
        'purchases_cents' => 11000, 'refunds_cents' => 5000, 'net_spent_cents' => 6000, 'status' => 'complete']);
    $groups = collect($body['groups']);
    $lines = collect($body['entries']);
    expect($groups->keyBy('kind')['category'])->toMatchArray(['label' => 'Travel gifts', 'net_spent_cents' => 7700])
        ->and($groups->keyBy('kind')['merchant']['net_spent_cents'])->toBe(-1700)
        ->and($groups->sum('net_spent_cents'))->toBe($body['net_spent_cents']);
    foreach ($groups as $group) {
        expect(-$lines->where('group_key', $group['key'])->sum('amount_cents'))->toBe($group['net_spent_cents']);
    }
    $this->getJson($url.'&program_id='.$program->id)->assertOk()->assertJsonPath('net_spent_cents', 7700)->assertJsonCount(1, 'entries');
    $this->getJson($url.'&account_id='.$other->id)->assertJsonPath('net_spent_cents', 0)->assertJsonCount(0, 'groups');
    $this->getJson($this->base.'/budget-envelopes?month=2027-11&comparisons=1&account_id='.$other->id)->assertJsonPath('seasonal_spending.1.net_spent_cents', 0);
    $this->getJson($url.'&account_id=999999')->assertNotFound();
    $this->getJson($url.'&program_id=999999')->assertNotFound();
    $this->getJson('/trajectory/spaces/'.$foreign->id.'/seasonal-spending?month=2027-11&category=christmas')->assertForbidden();
    $this->getJson($this->base.'/seasonal-spending?month=2027-10&category=christmas')->assertNotFound();
});
