<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\HomeReviewService;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['trajectory.enabled' => true, 'trajectory_mobile.inbox_enabled' => false]);
    $this->travelTo(CarbonImmutable::parse('2027-03-31 12:00:00 UTC'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->account = Account::create(['space_id' => $this->space->id, 'source_key' => 'review-fixture', 'name' => 'Fictional checking', 'kind' => 'cash', 'currency' => 'USD']);
    $this->postRow = function (string $date, int $amount = -1000, string $category = 'subscriptions', string $merchant = 'Fictional provider') {
        app(LedgerService::class)->ingest($this->account, [['id' => $date, 'merchant' => $merchant, 'category' => $category, 'amount_cents' => $amount, 'date' => $date]]);

        return Transaction::where('source_key', $this->account->source_key.':'.$date)->firstOrFail();
    };
    $this->suggestions = function (string $through = '2027-03-31', string $from = '2027-03-01') {
        $entries = collect(app(LedgerService::class)->entries($this->space, end: $through));

        return app(HomeReviewService::class)->suggestions($this->space, $entries, $entries->where('date', '>=', $from),
            Record::where('space_id', $this->space->id)->where('active', true)->get(), $through);
    };
    $this->urlFor = fn ($tx) => '/trajectory/spaces/'.$this->space->id.'/transactions/'.$tx->id.'/home-review';
    $this->inputFor = fn ($tx, $action) => ['version' => $tx->version, 'kind' => $action['kind'], 'through' => '2027-03-31', 'fingerprint' => HomeReviewService::fingerprint($action)];
});

test('posted subscription cadence proposes one dated plan and explicit confirmation is versioned and reversible', function () {
    ($this->postRow)('2027-01-15');
    ($this->postRow)('2027-02-15');
    $tx = ($this->postRow)('2027-03-15');
    $rows = ($this->suggestions)();
    expect(array_keys($rows))->toBe([$tx->id]);
    $action = $rows[$tx->id][0];
    expect($action['kind'])->toBe('subscription')->and($action['schedule']['cadence'])->toBe('monthly')
        ->and($action['schedule']['next_due_on'])->toBe('2027-04-15')->and($action['evidence_ids'])->toHaveCount(3);
    expect(($this->suggestions)('2027-04-30', '2027-04-01'))->toBe([]);
    $url = ($this->urlFor)($tx);
    $input = ($this->inputFor)($tx, $action);
    $this->actingAs($this->owner)->postJson($url, [...$input, 'fingerprint' => str_repeat('0', 64)])->assertConflict();
    $response = $this->postJson($url, $input)->assertOk()->json();
    expect($response['kind'])->toBe('schedule')->and(Record::find($response['id'])->data['confirmed'])->toBeTrue();
    $this->postJson($url, $input)->assertConflict();
    expect(($this->suggestions)())->toBe([])->and($tx->fresh()->version)->toBe($tx->version);
    $this->deleteJson('/trajectory/spaces/'.$this->space->id.'/records/'.$response['id'], ['version' => $response['version']])->assertOk();
    expect(Record::find($response['id'])->active)->toBeFalse();
});

test('profile and one-time suggestions leave original purchases untouched until confirmed and undo restores the flags', function () {
    foreach (['2027-01-01', '2027-01-19', '2027-02-16'] as $date) {
        ($this->postRow)($date, -700, 'shopping');
    }
    $tx = ($this->postRow)('2027-03-21', -9000, 'shopping');
    expect($tx->bullshit_spending)->toBeFalse()->and($tx->face_punched)->toBeFalse();
    $actions = collect(($this->suggestions)()[$tx->id])->keyBy('kind');
    expect($actions->keys()->all())->toBe(['spending_opportunity', 'face_punch'])->and($actions['face_punch']['evidence_ids'])->toHaveCount(3);
    foreach ($actions as $key => $action) {
        $tx->refresh();
        $this->actingAs($this->owner)->postJson(($this->urlFor)($tx), ($this->inputFor)($tx, $action))->assertOk();
        $tx->refresh();
        expect($key === 'spending_opportunity' ? $tx->bullshit_spending : $tx->face_punched)->toBeTrue();
        $this->postJson('/trajectory/spaces/'.$this->space->id.'/transactions/'.$tx->id.'/undo', ['version' => $tx->version])->assertOk();
    }
    expect($tx->fresh()->bullshit_spending)->toBeFalse()->and($tx->fresh()->face_punched)->toBeFalse();
});

test('refund confirmation requires the same corroborating posted purchase at write time', function () {
    ($this->postRow)('2027-02-25', -1743, 'shopping', 'Target')->update(['reviewed' => true]);
    $tx = ($this->postRow)('2027-03-01', 1743, 'uncategorized', 'Target');
    $action = collect(($this->suggestions)()[$tx->id])->firstWhere('kind', 'refund');
    expect($action['category'])->toBe('shopping')->and($tx->flow)->toBe('unclassified_deposit');
    $input = ($this->inputFor)($tx, $action);
    $other = ($this->postRow)('2027-02-27', -1743, 'shopping', 'Target');
    $this->actingAs($this->owner)->postJson(($this->urlFor)($tx), $input)->assertConflict();
    $other->update(['removed' => true]);
    $this->postJson(($this->urlFor)($tx), $input)->assertOk();
    expect($tx->fresh()->flow)->toBe('refund');
});

test('a one-off payment can create a confirmed recurring schedule only with the owner’s explicit terms and authorization', function () {
    $tx = ($this->postRow)('2027-03-13', -5432, 'utilities');
    $input = ['kind' => 'manual_bill', 'version' => $tx->version, 'schedule' => [
        'amount_cents' => -5500, 'cadence' => 'monthly', 'next_due_on' => '2027-04-10', 'category' => 'utilities', 'expense_type' => 'essential_variable',
    ]];
    $url = ($this->urlFor)($tx);
    $stranger = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($stranger)->postJson($url, $input)->assertForbidden();
    $this->actingAs($this->owner)->postJson($url, [...$input, 'version' => $tx->version + 1])->assertConflict();
    $this->postJson($url, $input)->assertOk();
    $this->postJson($url, $input)->assertConflict();
    expect(Record::where('kind', 'recurring')->where('space_id', $this->space->id)->count())->toBe(1);
    expect($tx->fresh()->amount_cents)->toBe(-5432);
});

test('retrying a native bill form reuses the saved schedule and leaves distinct bills and versioned edits available', function () {
    $url = '/trajectory/spaces/'.$this->space->id.'/records';
    $input = ['kind' => 'recurring', 'name' => 'Home internet', 'data' => ['account_id' => $this->account->id,
        'merchant' => 'Example ISP', 'amount_cents' => -4000, 'cadence' => 'monthly', 'next_due_on' => '2027-04-02',
        'category' => 'utilities', 'expense_type' => 'fixed', 'confirmed' => true]];
    $id = $this->actingAs($this->owner)->postJson($url, $input)->assertOk()->json('id');
    $this->postJson($url, $input)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('version', 1);
    $separate = $this->postJson($url, [...$input, 'name' => 'Studio internet'])->assertOk()->json('id');
    expect($separate)->not->toBe($id);
    $this->patchJson($url.'/'.$separate, [...$input, 'version' => 1])->assertConflict();
    $this->patchJson($url.'/'.$id, [...$input, 'version' => 1, 'data' => [...$input['data'], 'amount_cents' => -4500]])
        ->assertOk()->assertJsonPath('version', 2);
    expect(Record::where('space_id', $this->space->id)->where('kind', 'recurring')->count())->toBe(2);
});

test('the latest subscription observation prevents duplicate listings and canceled bills cannot be promoted', function () {
    ($this->postRow)('2027-01-15');
    ($this->postRow)('2027-02-15');
    $tx = ($this->postRow)('2027-03-15');
    $observation = ['account_id' => $tx->account_id, 'merchant' => $tx->merchant, 'cadence' => 'monthly', 'source' => 'Fictional receipt'];
    Record::create(['space_id' => $this->space->id, 'kind' => 'subscription', 'name' => 'Fictional service', 'data' => [...$observation, 'observed_on' => '2027-03-20', 'status' => 'active']]);
    $summary = fn () => app(\App\Services\Trajectory\CommitmentsService::class)->summary(Record::where('space_id', $this->space->id)->get(),
        collect(app(LedgerService::class)->entries($this->space)), collect([$this->account]), CarbonImmutable::parse('2027-03-31'));
    expect($summary()['subscriptions'])->toHaveCount(1)->and($summary()['subscriptions'][0]['evidence_ids'])->toHaveCount(3);
    Record::create(['space_id' => $this->space->id, 'kind' => 'subscription', 'name' => 'Fictional service', 'data' => [...$observation, 'observed_on' => '2027-03-26', 'status' => 'canceled']]);
    expect(($this->suggestions)())->toBe([])->and($summary()['subscriptions'])->toHaveCount(1)->and($summary()['subscriptions'][0]['status'])->toBe('canceled');
    $this->actingAs($this->owner)->postJson(($this->urlFor)($tx), ['kind' => 'manual_bill', 'version' => $tx->version, 'schedule' => [
        'amount_cents' => -1000, 'cadence' => 'monthly', 'next_due_on' => '2027-04-15', 'category' => 'subscriptions', 'expense_type' => 'fixed',
    ]])->assertConflict();
});

test('varying amounts need an explicit expense type and a foreign currency cannot silently become native planned cash', function () {
    ($this->postRow)('2027-01-15', -1000, 'utilities');
    ($this->postRow)('2027-02-15', -1300, 'utilities');
    $tx = ($this->postRow)('2027-03-15', -1200, 'utilities');
    $action = collect(($this->suggestions)()[$tx->id])->firstWhere('kind', 'bill');
    expect($action['schedule']['expense_type'])->toBeNull();
    $this->actingAs($this->owner)->postJson(($this->urlFor)($tx), ($this->inputFor)($tx, $action))->assertUnprocessable();
    $this->account->update(['currency' => 'CAD']);
    expect(($this->suggestions)())->toBe([]);
    $this->postJson(($this->urlFor)($tx), ['kind' => 'manual_bill', 'version' => $tx->version, 'schedule' => [
        'amount_cents' => -1200, 'cadence' => 'monthly', 'next_due_on' => '2027-04-15', 'category' => 'utilities', 'expense_type' => 'essential_variable',
    ]])->assertUnprocessable();
});

test('an explicit subscription description can suggest a category and recurring plan without categorizing or scheduling on import', function () {
    foreach (['2027-01-10', '2027-02-10', '2027-03-10'] as $date) {
        $tx = ($this->postRow)($date, -1400, 'uncategorized', 'Fictional Subscription');
    }
    $action = collect(($this->suggestions)()[$tx->id])->firstWhere('kind', 'subscription');
    expect($action['schedule']['category'])->toBe('subscriptions')->and($tx->fresh()->category)->toBe('uncategorized');
    $preview = $this->actingAs($this->owner)->postJson('/trajectory/spaces/'.$this->space->id.'/classification-suggestions', ['rows' => [['id' => $tx->id, 'version' => $tx->version]]])->assertOk()->json('rows.0');
    expect($preview['category'])->toBe('subscriptions')->and($preview['confidence'])->toBe('low');
});

test('a generic posted description is suggested as a loan only with a matching named plan and prior reviewed repayments', function () {
    $plan = Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Fictional equipment note', 'data' => ['merchant' => 'Example debit', 'category' => 'transport', 'amount_cents' => -2700, 'account_id' => $this->account->id, 'cadence' => 'biweekly', 'next_due_on' => '2027-04-09', 'confirmed' => true]]);
    Record::create(['space_id' => $this->space->id, 'kind' => 'debt', 'name' => 'Equipment loan', 'data' => ['confirmed' => true, 'recurring_record_id' => $plan->id]]);
    foreach (['2027-02-12', '2027-02-26', '2027-03-12'] as $date) {
        $prior = ($this->postRow)($date, -2700, 'transport', 'Example debit');
        $prior->update(['flow' => 'debt_payment', 'reviewed' => true]);
    }
    $tx = ($this->postRow)('2027-03-26', -2700, 'uncategorized', 'Example debit');
    $wrong = ($this->postRow)('2027-03-28', -2701, 'uncategorized', 'Example debit');
    $actions = ($this->suggestions)();
    $proposal = collect($actions[$tx->id])->firstWhere('kind', 'plan_payment');
    expect($proposal['reason'])->toContain('Fictional equipment note')->and($proposal['evidence_ids'])->toHaveCount(3)->and($tx->fresh()->flow)->toBe('expense');
    expect(collect($actions[$wrong->id] ?? [])->pluck('kind'))->not->toContain('plan_payment');
    $prior->update(['category' => 'giving', 'flow' => 'expense']);
    $reconsidered = collect(($this->suggestions)()[$tx->id])->firstWhere('kind', 'plan_payment');
    expect($reconsidered['confidence'])->toBe('medium')->and($reconsidered['reason'])->toContain('Earlier classifications differ');
    $this->actingAs($this->owner)->postJson(($this->urlFor)($tx), ($this->inputFor)($tx, $proposal))->assertConflict();
    $this->postJson(($this->urlFor)($tx), ($this->inputFor)($tx, $reconsidered))->assertOk();
    expect($prior->fresh()->category)->toBe('giving');
    expect($tx->fresh()->flow)->toBe('debt_payment')->and($tx->fresh()->category)->toBe('transport');
});
