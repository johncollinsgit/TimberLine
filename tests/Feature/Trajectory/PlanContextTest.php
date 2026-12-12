<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\User;
use App\Services\Trajectory\DashboardService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2028-02-15T12:00:00Z'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->update(['timezone' => 'UTC', 'settings' => ['income_expectations' => ['income' => 400000], 'flexible_monthly_cents' => 80000, 'debt_extra_cents' => 10000, 'debt_target_months' => 24]]);
    $this->cash = Account::create(['space_id' => $this->space->id, 'source_key' => 'plan-context:cash', 'name' => 'Fictional cash', 'kind' => 'cash', 'currency' => 'USD', 'balance_cents' => 90000, 'observed_at' => now(), 'history_start' => '2026-01-01']);
    Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Fictional utility', 'active' => true, 'version' => 1,
        'data' => ['account_id' => $this->cash->id, 'merchant' => 'Fictional utility', 'amount_cents' => -10000, 'next_due_on' => '2028-02-20', 'cadence' => 'monthly', 'category' => 'utilities', 'expense_type' => 'fixed', 'confirmed' => true]]);
    $this->path = '/trajectory/spaces/'.$this->space->id.'/plan-context';
});

test('Plan returns identical forecast inputs without running unrelated reporting projections', function (): void {
    $expected = app(DashboardService::class)->build($this->space, viewer: $this->owner)['planning'];
    foreach ([\App\Services\Trajectory\MoneyFlowService::class, \App\Services\Trajectory\DebtScenarioSourceService::class, \App\Services\Trajectory\QuestionSummaryService::class, \App\Services\Trajectory\CardActivityService::class] as $service) {
        $this->mock($service)->shouldNotReceive('build');
    }
    $this->mock(\App\Services\Trajectory\HistoryService::class)->shouldNotReceive('summarize');
    $this->mock(\App\Services\Trajectory\TaxReviewService::class)->shouldNotReceive('review');
    $this->mock(\App\Services\Trajectory\AnomalyService::class)->shouldNotReceive('detect');
    $response = $this->actingAs($this->owner)->getJson($this->path)->assertOk()->assertJsonPath('projection', 'plan_context');
    expect($response->json('planning'))->toBe($expected)
        ->and($response->json('workspace_settings.debt_extra_cents'))->toBe(10000)
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
    foreach (['money_flow', 'history', 'summary', 'debt_planner', 'tax_review', 'transactions', 'quotes'] as $absent) {
        expect(array_key_exists($absent, $response->json()))->toBeFalse();
    }
});

test('Plan verifies financial membership account ownership and requested dates', function (): void {
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$foreign] = app(PilotService::class)->prepare($other, null, true);
    $account = Account::create(['space_id' => $foreign->id, 'source_key' => 'plan-context:private', 'name' => 'Private account', 'kind' => 'cash', 'currency' => 'USD']);
    $this->actingAs($this->owner)->getJson($this->path.'?account_id='.$account->id)->assertNotFound();
    $this->getJson('/trajectory/spaces/'.$foreign->id.'/plan-context')->assertForbidden();
    $this->getJson($this->path.'?range=custom&from=2028-02-03&through=2028-02-10')->assertOk()->assertJsonPath('range.start', '2028-02-03')->assertJsonPath('range.end', '2028-02-10');
    $this->getJson($this->path.'?range=custom&from=2028-02-03&through=2028-02-20')->assertUnprocessable();
});

test('annual personal cash separates traced company credit, direct borrowing, income and other deposits', function () {
    $items = [];
    foreach ([['owner_distribution', 16000], ['loan_draw', 22000], ['income', 8000], ['unclassified_deposit', 900], ['transfer', 16000]] as $i => [$flow, $amount]) {
        $tx = \App\Models\Trajectory\Transaction::create(['space_id' => $this->space->id, 'account_id' => $this->cash->id,
            'source_key' => 'personal-cash-'.$i, 'posted_on' => '2027-06-01', 'merchant' => 'Fixture receipt', 'amount_cents' => $amount,
            'flow' => $flow, 'category' => 'uncategorized', 'reviewed' => true]);
        \App\Models\Trajectory\Allocation::create(['transaction_id' => $tx->id, 'space_id' => $this->space->id, 'amount_cents' => $amount]);
        $items[] = $tx->fresh();
    }
    $tx = $items[0];
    Record::create(['space_id' => $this->space->id, 'kind' => 'company_credit_receipt', 'name' => 'Reviewed receipt', 'active' => true,
        'data' => ['transaction_id' => $tx->id, 'version' => $tx->version, 'account_id' => $this->cash->id, 'amount_cents' => 16000, 'date' => '2027-06-01']]);
    $this->actingAs($this->owner)->getJson($this->path)->assertOk()->assertJsonPath('planning.funding_years.0.year', 2027)
        ->assertJsonPath('planning.funding_years.0.income_cents', 8000)->assertJsonPath('planning.funding_years.0.direct_cents', 22000)
        ->assertJsonPath('planning.funding_years.0.company_cents', 16000)->assertJsonPath('planning.funding_years.0.unclassified_cents', 900)
        ->assertJsonPath('planning.prior_year_borrowing_cents', 38000)->assertJsonPath('planning.funding_years.1.has_activity', false);
    $tx->increment('version');
    $this->actingAs($this->owner)->getJson($this->path)->assertOk()->assertJsonPath('planning.funding_years.0.company_cents', 0)
        ->assertJsonPath('planning.funding_years.0.income_cents', 24000);
});

test('personal annual card shows issuer-side purchases, refunds and net settled repayments for each calendar year', function () {
    $card = Account::create(['space_id' => $this->space->id, 'source_key' => 'annual-card', 'name' => 'Rewards card', 'kind' => 'credit', 'currency' => 'USD']);
    foreach ([[$card, 'expense', -10000, 'supplies'], [$card, 'refund', 1100, 'supplies'], [$card, 'asset_transfer', -500, 'gold_and_silver'],
        [$card, 'card_payment', 5500, 'uncategorized'], [$card, 'card_payment', -500, 'uncategorized'], [$card, 'expense', -100, 'interest'],
        [$this->cash, 'card_payment', -5500, 'uncategorized'], [$card, 'duplicate', 5500, 'uncategorized']] as $i => [$account, $flow, $amount, $category]) {
        \App\Models\Trajectory\Transaction::create(['space_id' => $this->space->id, 'account_id' => $account->id, 'source_key' => 'annual-card-'.$i,
            'posted_on' => '2027-06-01', 'merchant' => 'Fixture issuer', 'category' => $category, 'amount_cents' => $amount, 'flow' => $flow, 'reviewed' => true]);
    }
    $response = $this->actingAs($this->owner)->get('/trajectory/spaces/'.$this->space->id.'/annual-plan')->assertOk()->assertSee('Credit cards this year and last year');
    $years = $response->viewData('cardYears');
    expect($years[2027]['totals'])->toMatchArray(['charged' => 10500, 'refunded' => 1100, 'paid' => 5000, 'interest_fees' => 100, 'balance_change' => 4500])
        ->and($years[2028]['totals'])->toBeNull();
});
