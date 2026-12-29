<?php

use App\Models\IntegrationConnection;
use App\Models\QuickBooksReportingSnapshot;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\AnnualCashPlanner;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\MetalsService;
use App\Services\Trajectory\PilotService;
use App\Services\Trajectory\ProfitLossRefreshService;
use App\Services\Trajectory\ReconciliationService;
use App\Services\Trajectory\RunwayRevenueService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-10T12:00:00Z'));
    config(['trajectory.enabled' => true]);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->home] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->home->update(['timezone' => 'UTC', 'settings' => ['flexible_monthly_cents' => 100000]]);
    $this->cash = Account::create(['space_id' => $this->home->id, 'kind' => 'cash', 'source_key' => 'fixture:checking',
        'name' => 'Fictional checking', 'currency' => 'USD', 'balance_cents' => 750000, 'history_start' => '2025-01-01', 'observed_at' => now()]);
    $this->path = '/trajectory/spaces/'.$this->home->id;
    $this->actingAs($this->owner);
});

test('the runway consumes observed cash once and accepts only scoped forecast exclusions', function (): void {
    $post = function ($key, $date, $cents, $flow) {
        app(LedgerService::class)->ingest($this->cash, [['id' => $key, 'date' => $date, 'merchant' => 'Fictional source', 'amount_cents' => $cents]]);
        $row = Transaction::where('source_key', $this->cash->source_key.':'.$key)->sole();
        $row->update(['flow' => $flow, 'category' => 'income', 'reviewed' => true]);

        return $row;
    };
    $loan = $post('loan', '2026-03-15', 1993000, 'loan_draw');
    $pay = $post('pay', '2027-02-02', 90000, 'income');
    $this->patchJson($this->path.'/household-runway', ['version' => 0, 'excluded_loan_ids' => [$pay->id]])->assertUnprocessable();
    $this->patchJson($this->path.'/household-runway', [
        'version' => 0, 'income_override_cents' => 150000, 'year' => 2027, 'excluded_loan_ids' => [$loan->id], 'silver_reserve_ounces' => 4,
    ])->assertOk()->assertJsonPath('config.version', 1);
    $this->patchJson($this->path.'/household-runway', ['version' => 0, 'year' => 2028])->assertConflict();
    Record::create(['space_id' => $this->home->id, 'name' => 'Sample silver', 'kind' => 'metal', 'active' => true,
        'data' => ['metal' => 'silver', 'quantity' => '9', 'weight' => '1', 'unit' => 'troy_ounce', 'purity_bps' => 10000,
            'cost_basis_cents' => 4000, 'acquired_on' => '2026-01-01', 'plan_net_per_item_cents' => 2200, 'plan_sale_quote_on' => '2027-02-07']]);
    $runway = $this->getJson($this->path.'/plan-context')->assertOk()->assertJsonPath('planning.prior_year_borrowing_cents', 0)->json('household_runway');
    expect($runway['year'])->toBe(2027)
        ->and($runway['available_cents'])->toBe(750000)
        ->and($runway['monthly_cost_cents'])->toBe(100000)
        ->and($runway['months'][0])->toMatchArray(['month' => '2027-02', 'expected_pay_cents' => 0, 'other_income_cents' => 60000, 'planned_support_cents' => 0])
        ->and($runway['months'][1]['other_income_cents'])->toBe(150000)
        ->and($runway['metals'][0])->toMatchArray(['status' => 'owner_estimate', 'estimated_net_cents' => 19800, 'quote_at' => '2027-02-07'])
        ->and($loan->fresh()->amount_cents)->toBe(1993000);
    $movement = app(AnnualCashPlanner::class)->sheet($this->home->fresh(), [])['accounts'][0]['rows']['movement']['2027-03'];
    expect($movement)->toMatchArray(['history' => 1993000, 'expected' => 0, 'remaining' => 0]);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($other)->patchJson($this->path.'/household-runway', ['version' => 1, 'year' => 2028])->assertForbidden();
    $this->getJson($this->path.'/plan-context')->assertForbidden();
});

test('adaptive sales estimates preserve current actuals and compare like periods', function (): void {
    $source = app(RunwayRevenueService::class);
    $today = CarbonImmutable::parse('2027-02-10');
    $reports = collect([
        ['start' => '2027-02-01', 'end' => '2027-02-10', 'amount_cents' => 1200000],
        ['start' => '2026-02-01', 'end' => '2026-02-10', 'amount_cents' => 1000000],
        ['start' => '2026-02-01', 'end' => '2026-02-28', 'amount_cents' => 3000000],
        ['start' => '2025-02-01', 'end' => '2025-02-10', 'amount_cents' => 800000],
        ['start' => '2025-02-01', 'end' => '2025-02-28', 'amount_cents' => 2400000],
        ['start' => '2026-03-01', 'end' => '2026-03-31', 'amount_cents' => 4000000],
        ['start' => '2025-03-01', 'end' => '2025-03-31', 'amount_cents' => 2000000],
    ]);
    expect($source->month($today, $today, $reports))->toBe([
        'amount_cents' => 3360000, 'actual_through' => '2027-02-10', 'status' => 'estimated',
    ])->and($source->month($today->addMonth(), $today, $reports))->toMatchArray(['amount_cents' => 3600000])
        ->and($source->month($today->addMonths(2), $today, $reports)['amount_cents'])->toBeNull();
});

test('a fresh gold price keeps the last dated silver quote if only silver fails', function (): void {
    config(['trajectory.goldapi_key' => 'fixture']);
    $seenOn = time() - 360;
    Cache::put('trajectory:metals:last', [
        'silver' => ['price_cents' => 2800, 'timestamp' => $seenOn, 'source' => 'GoldAPI', 'unit' => 'troy_ounce'],
    ], 3600);
    Http::preventStrayRequests();
    Http::fake([
        'www.goldapi.io/api/price/XAU/USD' => Http::response(['price' => 2100, 'timestamp' => time()]),
        'www.goldapi.io/api/price/XAG/USD' => Http::response([], 503),
    ]);
    $quotes = app(MetalsService::class)->quotes();
    expect($quotes['status'])->toBe('stale_or_market_closed')
        ->and($quotes['prices']['gold']['price_cents'])->toBe(210000)
        ->and($quotes['prices']['silver']['timestamp'])->toBe($seenOn);
});

test('linked books forecast a household share and a cross-month bank match is counted once', function (): void {
    $tenant = Tenant::create(['slug' => 'runway-test-company', 'name' => 'Fictional shop']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
    $this->owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    [$business] = app(PilotService::class)->prepare($this->owner, $tenant, true, 'business');
    app()->forgetInstance(\App\Services\Tenancy\TenantModuleAccessResolver::class);
    DB::table('trajectory_links')->insert(['household_id' => $this->home->id, 'business_id' => $business->id,
        'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
    $bank = Account::create(['space_id' => $business->id, 'kind' => 'cash', 'source_key' => 'fixture:business',
        'name' => 'Fictional sending account', 'currency' => 'USD']);
    $append = function (Account $account, $date, $cents, $key = 'distribution') {
        app(LedgerService::class)->ingest($account, [['id' => $key, 'date' => $date, 'merchant' => 'Fictional bank transfer', 'amount_cents' => $cents]]);

        return Transaction::where('account_id', $account->id)->where('source_key', $account->source_key.':'.$key)->sole();
    };
    $out = $append($bank, '2027-01-31', -50000);
    $in = $append($this->cash, '2027-02-02', 50000);
    app(ReconciliationService::class)->confirm($this->owner, $this->home, [
        'left_id' => $in->id, 'right_id' => $out->id, 'left_version' => $in->version, 'right_version' => $out->version,
        'kind' => 'owner_distribution',
    ]);
    $contribution = $append($this->cash, '2027-02-08', -3000, 'contribution');
    $received = $append($bank, '2027-02-09', 3000, 'contribution');
    app(ReconciliationService::class)->confirm($this->owner, $this->home, [
        'left_id' => $contribution->id, 'right_id' => $received->id, 'left_version' => $contribution->version, 'right_version' => $received->version,
        'kind' => 'transfer',
    ]);
    $connection = IntegrationConnection::create(['tenant_id' => $tenant->id, 'provider' => 'quickbooks', 'status' => 'connected']);
    QuickBooksReportingSnapshot::create(['tenant_id' => $tenant->id, 'integration_connection_id' => $connection->id,
        'range_key' => 'runway:fixture:jan', 'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'observed_at' => now(),
        'metrics' => ['accounting_method' => 'Accrual', 'total_income' => '8000.00',
            'source_report' => ['ReportName' => 'ProfitAndLoss', 'Currency' => 'USD', 'StartPeriod' => '2027-01-01',
                'EndPeriod' => '2027-01-31', 'ReportBasis' => 'Accrual', 'SummarizeColumnsBy' => 'Total']]]);
    $this->patchJson($this->path.'/household-runway', ['version' => 0, 'year' => 2027, 'business_space_id' => $business->id,
        'share_bps' => 1000, 'pay_lag_months' => 1, 'use_report_income' => true, 'income_override_cents' => 0,
        'contributions' => [
            ['business_space_id' => $business->id, 'date' => '2027-02-11', 'amount_cents' => 3000],
            ['business_space_id' => $business->id, 'date' => '2027-02-22', 'amount_cents' => 30000],
        ]])->assertOk();
    $this->getJson($this->path.'/plan-context')->assertOk()
        ->assertJsonPath('household_runway.available_cents', 750000)
        ->assertJsonPath('household_runway.months.0.paid_cents', 50000)
        ->assertJsonPath('household_runway.months.0.forecast_gross_cents', 800000)
        ->assertJsonPath('household_runway.months.0.expected_pay_cents', 30000)
        ->assertJsonPath('household_runway.months.0.planned_support_cents', 30000)
        ->assertJsonPath('household_runway.months.0.other_income_cents', 0);
    $this->mock(ProfitLossRefreshService::class)->shouldReceive('forecast')->once()
        ->withArgs(fn ($user, $space, $window, $basis, $connectionIncluded) => $user->id === $this->owner->id
            && $space->id === $business->id && $window === '2027-01' && $basis === 'accrual' && $connectionIncluded)
        ->andReturn(['connection' => $connection->id, 'from' => '2026-01-01', 'through' => '2026-12-31', 'months' => [
            ['month' => '2026-02', 'income' => 1090000],
            ['month' => '2026-03', 'income' => null],
        ]]);
    $this->postJson($this->path.'/household-runway/sales-history', ['year' => 2026])->assertOk()->assertJsonPath('months_loaded', 1);
    $this->getJson($this->path.'/plan-context')->assertOk()->assertJsonPath('household_runway.months.1.forecast_gross_cents', 1090000);
    $this->owner->tenants()->detach($tenant->id);
    app()->forgetInstance(\App\Services\Tenancy\TenantModuleAccessResolver::class);
    $this->getJson($this->path.'/plan-context')->assertOk()->assertJsonPath('household_runway.config.business_name', null)
        ->assertJsonPath('household_runway.months.0.forecast_gross_cents', null)->assertJsonPath('household_runway.businesses', []);
    $this->postJson($this->path.'/household-runway/sales-history', ['year' => 2026])->assertUnprocessable();
});
