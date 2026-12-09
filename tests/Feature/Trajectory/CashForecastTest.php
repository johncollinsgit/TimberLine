<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\CashForecast;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Tenancy\TenantModuleAccessResolver;
use App\Services\Trajectory\PilotService;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['trajectory.enabled' => true]);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->business = function (string $slug, User $user): Space {
        $tenant = Tenant::create(['slug' => $slug, 'name' => 'Fictional '.$slug]);
        TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
        $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
        app()->forgetInstance(TenantModuleAccessResolver::class);

        return app(PilotService::class)->prepare($user, $tenant, true, 'business')[0];
    };
    $this->space = ($this->business)('forecast-test', $this->owner);
    $this->bank = Account::create(['space_id' => $this->space->id, 'source_key' => 'fictional:forecast-operating', 'kind' => 'cash', 'name' => 'Operating', 'currency' => 'USD', 'balance_cents' => 12345]);
    $this->url = '/trajectory/spaces/'.$this->space->id.'/cash-forecasts';
    $this->case = ['name' => 'Winter plan', 'inputs' => [
        'notes' => 'Forecast assumptions for this company.',
        'accounts' => [
            ['id' => 'main', 'name' => 'Income', 'role' => 'income', 'opening' => 98, 'allocation' => 0, 'floor' => 100],
            ['id' => 'ops', 'name' => 'Operating', 'role' => 'opex', 'opening' => 123.45, 'allocation' => 50, 'sourceAccountId' => $this->bank->id],
            ['id' => 'reserve', 'name' => 'Reserve', 'role' => 'savings', 'opening' => 0, 'allocation' => 50],
        ],
        'months' => [
            ['month' => '2027-01', 'receipts' => 103.01, 'alreadyReceived' => 1, 'cogs' => 20, 'bookCogs' => 45, 'spending' => ['ops' => 12]],
            ['month' => '2027-02', 'receipts' => 200, 'spending' => []],
        ],
    ]];
    $this->actingAs($this->owner);
});

test('business annual cash plan reads the live account and refuses to publish unknown months', function (): void {
    $url = '/trajectory/spaces/'.$this->space->id.'/annual-plan/accounts';
    $page = $this->get($url)->assertOk()->assertSee('Operating');
    $sheet = $page->viewData('sheet');
    expect($sheet['accounts'][0]['balance'])->toBe(12345)->and($sheet['accounts'][0]['closing'][$sheet['months'][0]])->toBeNull();
    $input = ['version' => 0, 'context' => $page->viewData('context'), 'action' => 'publish', 'changes' => []];
    $this->postJson($url, $input)->assertUnprocessable();
    $this->bank->update(['balance_cents' => 9999]);
    $this->postJson($url, $input)->assertConflict();
    $this->get($url)->assertOk()->assertSee('99.99');
});

test('scenarios round trip privately, detect stale edits, and apply monthly funding into the native budget', function (): void {
    $this->getJson($this->url)->assertOk()->assertJsonPath('currency', 'USD')->assertJsonPath('accounts.0.id', $this->bank->id);
    $created = $this->postJson($this->url, $this->case)->assertCreated()->assertJsonPath('scenario.version', 1)->json();
    $id = $created['scenario']['id'];
    $url = $this->url.'/'.$id;
    $this->getJson($url)->assertOk()->assertJsonPath('scenario.inputs.notes', 'Forecast assumptions for this company.');
    expect(DB::table('trajectory_cash_forecasts')->where('id', $id)->value('inputs'))->not->toContain('Forecast assumptions');
    $budget = '/trajectory/spaces/'.$this->space->id.'/budget-envelopes?month=2027-01';
    $this->getJson($budget)->assertOk()->assertJsonPath('cash_funding', null);
    $applied = $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $created['budget_context']])->assertOk()->assertJsonPath('applied_months', ['2027-01', '2027-02'])->json();
    $this->getJson($budget)->assertOk()->assertJsonPath('cash_funding.monthly_cents', 10001)
        ->assertJsonPath('cash_funding.accounts.0.allocation_cents', 5001)->assertJsonPath('cash_funding.accounts.1.allocation_cents', 5000)
        ->assertJsonPath('cash_funding.accounts.0.planned_spending_cents', 1200)->assertJsonPath('cash_funding.cogs_cents', 2000)
        ->assertJsonPath('cash_funding.book_cogs_cents', 4500);
    $this->getJson('/trajectory/spaces/'.$this->space->id.'/budget-envelopes?month=2027-03')->assertOk()->assertJsonPath('cash_funding', null);
    $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $created['budget_context']])->assertConflict();
    $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $applied['budget_context']])->assertOk();
    $edit = $this->case;
    $edit['inputs']['accounts'][1]['allocation'] = 35;
    $edit['inputs']['accounts'][2]['allocation'] = 65;
    $new = $this->patchJson($url, [...$edit, 'version' => 1])->assertOk()->assertJsonPath('scenario.version', 2)->json();
    $this->patchJson($url, [...$edit, 'version' => 1])->assertConflict();
    $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $new['budget_context']])->assertConflict();
    $this->postJson($url.'/apply', ['version' => 2, 'budget_context' => $new['budget_context']])->assertOk();
    $this->getJson($budget)->assertOk()->assertJsonPath('cash_funding.accounts.0.rate_bps', 3500)->assertJsonPath('cash_funding.accounts.0.allocation_cents', 3500);
    expect(Record::where('kind', 'budget')->get()->filter(fn ($r) => $r->data['purpose'] === 'cash_funding'))->toHaveCount(2)
        ->and($this->bank->fresh()->balance_cents)->toBe(12345)->and(Transaction::count())->toBe(0);
});

test('mapped accounts, scenarios and native budget actions stay in the authorized business', function (): void {
    $saved = $this->postJson($this->url, $this->case)->assertCreated()->json();
    $second = ($this->business)('forecast-other', $this->owner);
    $url = '/trajectory/spaces/'.$second->id.'/cash-forecasts';
    $this->getJson($url)->assertOk()->assertJsonPath('accounts', [])->assertJsonPath('scenarios', []);
    $this->getJson($url.'/'.$saved['scenario']['id'])->assertNotFound();
    $this->postJson($url, $this->case)->assertUnprocessable()->assertJsonValidationErrors('inputs.accounts');
    $this->postJson($url.'/'.$saved['scenario']['id'].'/apply', ['version' => 1, 'budget_context' => $saved['budget_context']])->assertNotFound();
    $outsider = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($outsider)->getJson($this->url)->assertForbidden();
    $this->postJson($this->url, $this->case)->assertForbidden();
    $household = app(PilotService::class)->prepare($outsider, null, true)[0];
    $this->getJson('/trajectory/spaces/'.$household->id.'/cash-forecasts')->assertForbidden();
});

test('forecast inputs reject inconsistent money and dates before any scenario is saved', function (): void {
    $invalid = $this->case;
    $invalid['inputs']['accounts'][1]['allocation'] = 49.99;
    $invalid['inputs']['months'][1]['month'] = '2027-03';
    $invalid['inputs']['months'][1]['spending'] = ['other-bank' => 400];
    $this->postJson($this->url, $invalid)->assertUnprocessable()->assertJsonValidationErrors(['inputs.accounts', 'inputs.months.1', 'inputs.months.1.spending']);
    expect(CashForecast::count())->toBe(0);
});

test('the real funding budget calculates inventory cash and book COGS separately on full month receipts', function (): void {
    $case = $this->case;
    $case['inputs']['cashCogsRate'] = 25;
    $case['inputs']['bookCogsRate'] = 33.33;
    $case['inputs']['months'][0]['cogsPaid'] = 20;
    $case['inputs']['accounts'][1]['lockAllocation'] = true;
    $case['inputs']['accounts'][2]['lockAllocation'] = null;
    $created = $this->postJson($this->url, $case)->assertCreated()->json();
    $this->postJson($this->url.'/'.$created['scenario']['id'].'/apply', ['version' => 1, 'budget_context' => $created['budget_context']])->assertOk();
    $url = '/trajectory/spaces/'.$this->space->id.'/budget-envelopes?month=';
    $this->getJson($url.'2027-01')->assertOk()->assertJsonPath('cash_funding.cogs_cents', 575)->assertJsonPath('cash_funding.book_cogs_cents', 3433);
    $this->getJson($url.'2027-02')->assertOk()->assertJsonPath('cash_funding.cogs_cents', 5000)->assertJsonPath('cash_funding.book_cogs_cents', 6666);
    $case['inputs']['months'][1]['cogsPaid'] = 12;
    $this->postJson($this->url, $case)->assertUnprocessable()->assertJsonValidationErrors('inputs.months.1.cogsPaid');
});

test('applying detects a concurrent native budget edit and keeps the expense allowance distinct from staged cash', function (): void {
    $expense = Record::create(['space_id' => $this->space->id, 'kind' => 'budget', 'name' => 'Materials', 'version' => 1, 'active' => true,
        'data' => ['purpose' => 'spending', 'category' => 'materials', 'monthly_cents' => 3500, 'reviewed' => true, 'effective_on' => '2027-01-01']]);
    $created = $this->postJson($this->url, $this->case)->assertCreated()->json();
    $url = $this->url.'/'.$created['scenario']['id'];
    $expense->update(['data' => [...$expense->data, 'monthly_cents' => 4200], 'version' => 2]);
    $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $created['budget_context']])->assertConflict();
    $fresh = $this->getJson($url)->assertOk()->json();
    $this->postJson($url.'/apply', ['version' => 1, 'budget_context' => $fresh['budget_context']])->assertOk();
    $plan = app(\App\Services\Trajectory\MonthlyBudgetService::class)->build($this->space, Record::where('space_id', $this->space->id)->where('kind', 'budget')->get(), \Carbon\CarbonImmutable::parse('2027-01-01'));
    expect($plan['reviewed_spending_cents'])->toBe(4200)->and($plan['cash_funding']['monthly_cents'])->toBe(10001);
});
