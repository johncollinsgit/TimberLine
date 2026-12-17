<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

test('annual planner rolls forward on the local first and publishes only reviewed versions', function () {
    config(['trajectory.enabled' => true]);
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00 UTC'));
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$space] = app(PilotService::class)->prepare($owner, null, true);
    $space->refresh();
    $account = Account::create(['space_id' => $space->id, 'source_key' => 'manual:annual', 'name' => 'Reserve', 'kind' => 'cash', 'currency' => 'USD',
        'balance_cents' => 3000, 'history_start' => '2025-01-01', 'observed_at' => now()]);
    foreach ([['2025-12-01', 'income', 10000], ['2025-12-02', 'expense', -15000], ['2026-12-03', 'income', 4000]] as $i => [$date,$flow,$amount]) {
        Transaction::create(['space_id' => $space->id, 'account_id' => $account->id, 'source_key' => 'annual-'.$i, 'posted_on' => $date, 'merchant' => 'Fixture', 'amount_cents' => $amount, 'flow' => $flow, 'category' => 'supplies', 'reviewed' => true]);
    }
    $url = "/trajectory/spaces/{$space->id}/annual-plan/accounts";
    $this->actingAs($owner);
    $page = $this->get($url)->assertOk()->assertSee('Annual cash planner');
    $sheet = $page->viewData('sheet');
    expect($sheet['accounts'][0]['closing']['2026-12'])->toBe(-6000)
        ->and($sheet['accounts'][0]['rows']['cost/supplies']['2026-12']['gap'])->toBe(6000);
    $request = ['version' => 0, 'context' => $page->viewData('context'), 'action' => 'publish', 'changes' => []];
    $this->postJson($url, $request)->assertOk();
    expect(Record::where('space_id', $space->id)->where('kind', 'annual_cash_budget')->count())->toBe(12);
    $this->postJson($url, $request)->assertConflict();
    $page = $this->get($url)->assertOk();
    $this->postJson($url, ['version' => 1, 'context' => $page->viewData('context'), 'action' => 'save', 'changes' => [['month' => '2027-01', 'field' => $account->id.'|income', 'value' => 7000]]])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00 UTC'));
    $sheet = $this->get($url)->assertOk()->viewData('sheet');
    expect($sheet['months'][0])->toBe('2027-01')->and($sheet['accounts'][0]['rows']['income']['2027-01']['expected'])->toBe(7000);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($other)->get($url)->assertForbidden();
    $this->postJson($url, $request)->assertForbidden();
});

test('category plan combines purchase history across accounts, estimates missing months and publishes category shares', function () {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00 UTC'));
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$space] = app(PilotService::class)->prepare($owner, null, true);
    $bank = Account::create(['space_id' => $space->id, 'source_key' => 'bank', 'name' => 'Checking', 'kind' => 'cash', 'currency' => 'USD', 'balance_cents' => 10000]);
    $card = Account::create(['space_id' => $space->id, 'source_key' => 'card', 'name' => 'Card', 'kind' => 'credit', 'currency' => 'USD']);
    foreach ([[$bank, 'income', 10000], [$bank, 'expense', -3000], [$card, 'expense', -2000], [$bank, 'card_payment', -2000], [$card, 'refund', 500]] as $i => [$account,$flow,$amount]) {
        $tx = Transaction::create(['space_id' => $space->id, 'account_id' => $account->id, 'source_key' => 'cat-'.$i, 'posted_on' => '2026-11-05', 'merchant' => 'Fixture', 'amount_cents' => $amount, 'flow' => $flow, 'category' => 'supplies']);
        if ($i > 0) {
            \App\Models\Trajectory\Allocation::create(['transaction_id' => $tx->id, 'space_id' => $space->id, 'amount_cents' => $amount]);
        }
    }
    $url = '/trajectory/spaces/'.$space->id.'/annual-plan';
    $page = $this->actingAs($owner)->get($url)->assertOk()->assertSee('Spending by category')->assertDontSee('Needs inputs');
    $plan = $page->viewData('plan');
    expect($plan['rows']['supplies']['average'])->toBe(4500)
        ->and($plan['rows']['supplies']['funded']['2026-12'])->toBe(4500)
        ->and($plan['accountFunding']['Card']['2026-12'])->toBe(1500)
        ->and($plan['closing']['2026-12'])->toBe(15000);
    $payload = ['action' => 'preview', 'shares' => ['supplies' => 3000], 'growth' => -1000, 'context' => $page->viewData('context')];
    $this->postJson($url.'/categories', $payload)->assertOk()->assertJsonPath('targets.2026-12.supplies', 2700);
    $this->postJson($url.'/categories', [...$payload, 'action' => 'publish'])->assertOk();
    expect(Record::where('space_id', $space->id)->where('name', 'Annual cash budget 2026-12')->firstOrFail()->data['accounts'][0]['targets']['supplies'])->toBe(2700);
    $this->postJson($url.'/categories', [...$payload, 'action' => 'publish'])->assertConflict();
});

test('loan activity, card settlements and booked interest stay distinct in category forecasts', function () {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00 UTC'));
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$space] = app(PilotService::class)->prepare($owner, null, true);
    foreach (['cash', 'loan', 'credit'] as $kind) {
        $accounts[$kind] = Account::create(['space_id' => $space->id, 'source_key' => $kind, 'name' => $kind, 'kind' => $kind, 'currency' => 'USD', 'balance_cents' => 100000]);
    }
    foreach ([
        ['loan', 'expense', 'interest', 'Interest Charge', -7000], ['cash', 'debt_payment', 'uncategorized', 'Loan payment', -9000],
        ['cash', 'card_payment', 'uncategorized', 'Card payment', -3000], ['credit', 'card_payment', 'uncategorized', 'Payment', 3000],
        ['loan', 'transfer', 'uncategorized', 'Payment', 9000], ['loan', 'transfer', 'uncategorized', 'Line advance', -250000],
        ['credit', 'refund', 'interest', 'Interest correction', 100], ['cash', 'income', 'interest', 'Savings interest', 250],
    ] as $i => [$kind,$flow,$category,$merchant,$amount]) {
        Transaction::create(['space_id' => $space->id, 'account_id' => $accounts[$kind]->id, 'source_key' => 'debt-activity-'.$i, 'posted_on' => '2025-12-04', 'merchant' => $merchant, 'amount_cents' => $amount, 'flow' => $flow, 'category' => $category, 'reviewed' => true]);
    }
    $planner = app(\App\Services\Trajectory\CategoryCashPlanner::class);
    $history = $planner->history($space, ['2025-12' => 11000]);
    $values = $history['debt_activity']['2025-12'];
    expect($values['loan_cash'])->toBe(9000)->and($values['lender_payments'])->toBe(9000)
        ->and($values['card_cash'])->toBe(3000)->and($values['interest'])->toBe(6900)
        ->and($history['interest_forecast']['2026-12'])->toBe(11000)
        ->and($values['line_out'])->toBe(250000)
        ->and($history['categories'])->not->toHaveKey('interest')
        ->and($history['cash_cost']['2026-12'])->toBe(12000);
    $this->actingAs($owner)->get('/trajectory/spaces/'.$space->id.'/annual-plan')->assertOk()->assertSee('Payments credited by loan accounts');
});
