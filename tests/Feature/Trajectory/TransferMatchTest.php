<?php

use App\Models\Tenant;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config(['trajectory.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-03-31 12:00:00 UTC'));
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $tenant = Tenant::create(['name' => 'Example business', 'slug' => 'transfer-fixture', 'status' => 'active']);
    $tenant->accessProfile()->create(['enabled_features' => ['base']]);
    $tenant->users()->attach($this->owner->id, ['role' => 'owner', 'membership_active' => true]);
    [$this->space,$this->business] = app(PilotService::class)->prepare($this->owner, $tenant, true);
    $this->account = fn ($space, $key, $currency = 'USD') => Account::create(['space_id' => $space->id, 'source_key' => $key, 'name' => 'Example '.$key, 'kind' => 'cash', 'currency' => $currency]);
    $this->destination = ($this->account)($this->space, 'savings');
    $this->source = ($this->account)($this->space, 'checking');
    $this->entry = function ($account, $key, $amount, $date = '2026-01-03') {
        app(LedgerService::class)->ingest($account, [['id' => $key, 'merchant' => 'Online transfer', 'amount_cents' => $amount, 'date' => $date]]);

        return Transaction::where('source_key', $account->source_key.':'.$key)->firstOrFail();
    };
    $this->url = fn ($space, $tx) => '/trajectory/spaces/'.$space->id.'/transactions/'.$tx->id.'/match';
    $this->input = fn ($a, $b, $kind = 'transfer') => ['left_id' => $a->id, 'left_version' => $a->version, 'right_id' => $b->id, 'right_version' => $b->version, 'kind' => $kind];
    $this->actingAs($this->owner);
});

test('match from either side of historical activity excludes ambiguous amounts, dates, pending and foreign currency and undoes both sides', function () {
    $credit = ($this->entry)($this->destination, 'arrived', 40000, '2026-01-01');
    $debit = ($this->entry)($this->source, 'left', -40000);
    $foreign = ($this->entry)(($this->account)($this->space, 'cad', 'CAD'), 'other', 40000);
    ($this->entry)($this->destination, 'small', 39999);
    ($this->entry)($this->destination, 'late', 40000, '2026-01-10');
    ($this->entry)($this->destination, 'pending', 40000)->update(['pending' => true]);
    ($this->entry)($this->destination, 'removed', 40000)->update(['removed' => true]);
    $unrelated = ($this->entry)($this->source, 'separate-medical', -1777);
    Record::create(['kind' => 'medical_payment', 'space_id' => $this->space->id, 'name' => 'Fictional other payment', 'data' => ['transaction_id' => $unrelated->id]]);
    $url = ($this->url)($this->space, $debit);
    $suggestion = $this->getJson($url)->assertOk()->json();
    expect($suggestion['matched'])->toBeFalse()->and($suggestion['candidates'])->toHaveCount(1)
        ->and($suggestion['candidates'][0]['right']['id'])->toBe($credit->id)
        ->and($suggestion['candidates'][0]['purposes'])->toBe(['transfer']);
    $this->getJson(($this->url)($this->space, $credit))->assertOk()->assertJsonPath('candidates.0.right.id', $debit->id);
    $endpoint = '/trajectory/spaces/'.$this->space->id.'/reconciliation';
    $this->postJson($endpoint, ($this->input)($debit, $foreign))->assertUnprocessable();
    $this->postJson($endpoint, ($this->input)($debit, $credit, 'owner_wages'))->assertUnprocessable();
    $this->postJson($endpoint, ($this->input)($debit, $credit))->assertOk();
    $matched = $this->getJson($url)->assertOk()->assertJsonPath('matched', true)->json();
    expect($matched['counterpart']['id'])->toBe($credit->id)->and($debit->fresh()->flow)->toBe('transfer')->and($credit->fresh()->flow)->toBe('transfer');
    $this->postJson($endpoint, ($this->input)($debit->fresh(), $credit->fresh()))->assertConflict();
    expect(Event::where('action', 'reconcile')->count())->toBe(2);
    $this->postJson($url.'/undo', ['event_id' => $matched['event_id']])->assertOk();
    expect($credit->fresh()->flow)->toBe($credit->flow)->and($debit->fresh()->flow)->toBe($debit->flow)
        ->and($debit->fresh()->version)->toBe($debit->version + 2);
    $this->getJson($url)->assertOk()->assertJsonPath('matched', false);
    $this->postJson($url.'/undo', ['event_id' => $matched['event_id']])->assertConflict();
});

test('a linked business payment requires a chosen movement and denied, removed, changed or unrelated evidence cannot match', function () {
    $cash = ($this->account)($this->business, 'business');
    $out = ($this->entry)($cash, 'pay', -50000);
    $in = ($this->entry)($this->destination, 'receive', 50000);
    $base = '/trajectory/spaces/'.$this->space->id;
    $this->getJson(($this->url)($this->space, $in))->assertOk()->assertJsonPath('candidates.0.purposes', ['owner_wages', 'owner_distribution', 'transfer']);
    $this->getJson(($this->url)($this->business, $in))->assertNotFound();
    $unrelated = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($unrelated)->getJson(($this->url)($this->space, $in))->assertForbidden();
    $this->actingAs($this->owner)->postJson($base.'/reconciliation', ($this->input)($out, $in))->assertNotFound();
    $out->update(['removed' => true]);
    $this->postJson($base.'/reconciliation', ($this->input)($in, $out))->assertConflict();
    $out->update(['removed' => false]);
    $this->postJson($base.'/reconciliation', ($this->input)($in, $out, 'owner_wages'))->assertOk();
    expect($out->fresh()->flow)->toBe('owner_wages')->and($in->fresh()->flow)->toBe('owner_wages');
    $event = $this->getJson(($this->url)($this->space, $in))->json('event_id');
    $out->update(['version' => $out->fresh()->version + 1]);
    $this->getJson(($this->url)($this->space, $in))->assertOk()->assertJsonPath('can_undo', false);
    $this->postJson(($this->url)($this->space, $in).'/undo', ['event_id' => $event])->assertConflict();
    expect($in->fresh()->flow)->toBe('owner_wages');
});
test('a linked household can match its cash payment to a business card issuer credit', function () {
    $card = ($this->account)($this->business, 'business-card');
    $card->update(['kind' => 'credit']);
    $debit = ($this->entry)($this->source, 'cash-payment', -2858);
    $credit = ($this->entry)($card, 'issuer-payment', 2858);
    $credit->update(['flow' => 'card_payment']);
    $url = ($this->url)($this->space, $debit);
    $this->getJson($url)->assertOk()->assertJsonPath('candidates.0.purposes', ['card_payment', 'transfer']);
    $this->postJson('/trajectory/spaces/'.$this->space->id.'/reconciliation', ($this->input)($debit, $credit, 'card_payment'))->assertOk();
    expect($debit->fresh()->flow)->toBe('card_payment')->and($credit->fresh()->flow)->toBe('card_payment');
});
