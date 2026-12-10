<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\ClassificationService;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PaymentPatternService;
use App\Services\Trajectory\PilotService;

beforeEach(function () {
    config(['trajectory.enabled' => true]);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->account = Account::create(['space_id' => $this->space->id, 'source_key' => 'fixture:checking', 'name' => 'Checking', 'currency' => 'USD', 'kind' => 'cash']);
    $this->row = function (string $id, string $date, int $amount = -1250, string $merchant = 'Example membership') {
        $input = ['id' => $id, 'date' => $date, 'amount_cents' => $amount, 'merchant' => $merchant, 'category' => 'shopping'];
        app(LedgerService::class)->ingest($this->account, [$input]);

        return Transaction::where('source_key', $this->account->source_key.':'.$id)->firstOrFail();
    };
    $this->url = '/trajectory/spaces/'.$this->space->id;
    $this->select = fn ($t) => $t->only(['id', 'space_id', 'version']);
    $this->actingAs($this->owner);
});

it('limits newly learned merchant rules to the payment direction while preserving older unscoped rules', function () {
    $tx = ($this->row)('samaritan', '2026-12-01', -69850, 'SAMARITAN MEMBER Transfer');
    $this->patchJson($this->url.'/transactions/'.$tx->id, ['version' => $tx->version, 'category' => 'health', 'flow' => 'expense',
        'face_punched' => false, 'bullshit_spending' => false, 'learn' => true])->assertOk();

    $rule = Record::where('space_id', $this->space->id)->where('kind', 'rule')->latest('id')->firstOrFail();
    expect($rule->data['amount_sign'])->toBe(-1);
    $classifier = app(ClassificationService::class);
    expect($classifier->suggest($this->space, 'SAMARITAN MEMBER Transfer', -69850))
        ->toMatchArray(['category' => 'health', 'flow' => 'expense', 'reviewed' => true]);
    expect($classifier->suggest($this->space, 'SAMARITAN MEMBER Transfer', 73763))
        ->toMatchArray(['category' => 'uncategorized', 'flow' => 'unclassified_deposit', 'reviewed' => false]);
    expect($classifier->suggest($this->space, 'SAMARITAN MEMBER Transfer 38156165984', 73763))
        ->toMatchArray(['category' => 'uncategorized', 'flow' => 'unclassified_deposit', 'reviewed' => false]);

    Record::create(['space_id' => $this->space->id, 'kind' => 'rule', 'name' => 'Direction only · outgoing',
        'data' => ['merchant' => 'Direction only · outgoing', 'match_merchant' => 'Direction only', 'amount_sign' => -1,
            'classification' => ['category' => 'health', 'flow' => 'expense', 'face_punched' => false, 'bullshit_spending' => false]]]);
    expect($classifier->suggest($this->space, 'Direction only', -1000))->toMatchArray(['category' => 'health', 'flow' => 'expense']);
    expect($classifier->suggest($this->space, 'Direction only', 1000))
        ->toMatchArray(['category' => 'uncategorized', 'flow' => 'unclassified_deposit']);

    Record::create(['space_id' => $this->space->id, 'kind' => 'rule', 'name' => 'Legacy merchant', 'data' => ['merchant' => 'Legacy merchant',
        'classification' => ['category' => 'groceries', 'flow' => 'expense', 'face_punched' => false, 'bullshit_spending' => false]]]);
    expect($classifier->suggest($this->space, 'Legacy merchant', -2000))->toMatchArray(['category' => 'groceries', 'flow' => 'expense']);
});

it('applies an explicitly selected category atomically and restores every original review state', function () {
    $a = ($this->row)('a', '2026-01-01');
    $b = ($this->row)('b', '2026-01-02');
    $b->update(['reviewed' => false, 'category' => 'uncategorized']);
    $parts = [($this->select)($a), ($this->select)($b)];
    $url = $this->url.'/ledger-changes';
    $this->postJson($url, ['operation' => 'category', 'category' => 'giving', 'transactions' => [$parts[0], [...$parts[1], 'version' => 999]]])->assertConflict();
    expect($a->fresh()->category)->toBe('shopping');
    $id = $this->postJson($url, ['operation' => 'category', 'category' => 'giving', 'transactions' => $parts])->assertOk()->json('undo_id');
    expect($b->fresh()->category)->toBe('giving');
    $undo = $url.'/'.$id.'/undo';
    $this->postJson($undo)->assertOk();
    expect($b->fresh()->reviewed)->toBeFalse()->and($a->fresh()->category)->toBe('shopping');
    $this->postJson($undo)->assertConflict();
});

it('keeps deletions hidden on provider replay and restores the original bank identity on undo', function () {
    $a = ($this->row)('a', '2026-01-01');
    $url = $this->url.'/ledger-changes';
    $id = $this->postJson($url, ['operation' => 'delete', 'transactions' => [($this->select)($a)]])->assertOk()->json('undo_id');
    expect($a->fresh()->removed)->toBeTrue();
    $a = ($this->row)('a', '2026-01-01');
    expect($a->removed)->toBeTrue();
    $this->postJson($url.'/'.$id.'/undo')->assertOk();
    expect($a->fresh()->removed)->toBeFalse();
    $a->refresh();
    $a->update(['flow' => 'transfer']);
    $this->postJson($url, ['operation' => 'category', 'category' => 'giving', 'transactions' => [($this->select)($a)]])->assertUnprocessable();
});

it('previews regular history across a missed cycle and keeps a nearby amount out of the proposed changes', function () {
    foreach (['2026-01-02', '2026-01-16', '2026-01-30', '2026-02-27', '2026-03-13', '2026-03-27'] as $d) {
        $a = ($this->row)($d, $d);
    }
    ($this->row)('near', '2026-02-13', -1249);
    $path = $this->url.'/transactions/'.$a->id.'/pattern';
    $this->getJson($path)->assertOk()->assertJsonCount(6, 'matches')->assertJsonCount(1, 'nearby')->assertJsonPath('suggested_category', 'shopping');
    $this->getJson($path.'?account_id=999999')->assertNotFound();
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->getJson($path)->assertForbidden();
});

it('shows reviewed spelling variants that fit the same payment pattern as evidence only', function () {
    $older = ($this->row)('a', '2026-01-17', -1250, 'Lark Payments');
    ($this->row)('b', '2026-02-17', -1250, 'Lark');
    ($this->row)('c', '2026-03-17', -1250, 'Lark');
    $last = ($this->row)('d', '2026-04-17', -1250, 'Larkk');
    $last->update(['reviewed' => false, 'category' => 'uncategorized']);
    $path = $this->url.'/transactions/'.$last->id.'/pattern';
    $preview = $this->getJson($path)->assertOk()->assertJsonCount(1, 'matches')->assertJsonCount(3, 'similar_descriptions')
        ->assertJsonPath('suggested_category', 'shopping')->assertJsonPath('similar_descriptions.0.eligible', false)->json();
    $this->postJson($this->url.'/ledger-changes', ['operation' => 'category', 'category' => 'giving',
        'transactions' => [($this->select)($older)], 'pattern' => ['id' => $last->id, 'proof' => $preview['proof']]])->assertUnprocessable();
    $older->update(['category' => 'giving']);
    $this->getJson($path)->assertOk()->assertJsonCount(0, 'matches')->assertJsonPath('suggested_category', null);
    expect($last->fresh()->category)->toBe('uncategorized');

    foreach (['2026-01-17', '2026-02-17', '2026-03-17'] as $date) {
        ($this->row)($date, $date, -4500, 'Target');
    }
    $mixed = ($this->row)('mixed', '2026-04-17', -4500, 'Targett');
    $this->getJson($this->url.'/transactions/'.$mixed->id.'/pattern')->assertOk()->assertJsonCount(0, 'matches');
});

it('requires a distinct merchant for recurring patterns and exact evidence for a named plan', function () {
    foreach (['Target', 'PAYPAL *Walmart', 'Square', 'PAYPAL *123', 'Amazon Marketplace', 'WM Supercenter', 'SQ *Costco'] as $m) {
        expect(PaymentPatternService::identity($m))->toBeNull();
    }
    expect(PaymentPatternService::identity('SQ *Oak Theatre'))->toBe('oak theatre');
    foreach (['2026-01-02', '2026-01-16', '2026-01-30'] as $d) {
        $a = ($this->row)($d, $d);
    }
    Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Different payee', 'data' => ['merchant' => 'Different payee', 'account_id' => $this->account->id, 'cadence' => 'biweekly', 'amount_cents' => -1250, 'confirmed' => true]]);
    $this->getJson($this->url.'/transactions/'.$a->id.'/pattern')->assertOk()->assertJsonPath('suggested_category', null)->assertJsonPath('plan', null);
});

it('confirms the disclosed loan purpose only for checked exact payments against current plan evidence', function () {
    foreach (['2026-01-02', '2026-01-16', '2026-01-30'] as $date) {
        $tx = ($this->row)($date, $date);
    }
    $near = ($this->row)('near', '2026-01-29', -1249);
    $plan = Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Fictional note', 'data' => ['account_id' => $this->account->id, 'merchant' => 'Example membership', 'amount_cents' => -1250, 'cadence' => 'biweekly', 'confirmed' => true, 'category' => 'transport']]);
    Record::create(['space_id' => $this->space->id, 'kind' => 'debt', 'name' => 'Fictional loan', 'data' => ['confirmed' => true, 'recurring_record_id' => $plan->id]]);
    $preview = $this->getJson($this->url.'/transactions/'.$tx->id.'/pattern')->assertOk()->json();
    $body = ['operation' => 'category', 'category' => 'transport', 'transactions' => [($this->select)($tx)], 'pattern' => ['id' => $tx->id, 'proof' => $preview['proof'], 'loan_payment' => true]];
    $url = $this->url.'/ledger-changes';
    $this->postJson($url, [...$body, 'transactions' => [($this->select)($near)]])->assertUnprocessable();
    $receipt = $this->postJson($url, $body)->assertOk()->json('undo_id');
    expect($tx->fresh()->flow)->toBe('debt_payment');
    $this->postJson($url.'/'.$receipt.'/undo')->assertOk();
    expect($tx->fresh()->flow)->toBe('expense');
    $this->postJson($url, [...$body, 'transactions' => [($this->select)($tx->fresh())]])->assertConflict();
});
