<?php

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\HouseholdReviewService;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;
use App\Services\Trajectory\RecordService;
use App\Services\Trajectory\ReviewInbox;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['trajectory.enabled' => true]);
    Mail::fake();
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    [$this->space] = app(PilotService::class)->prepare($this->owner, null, true);
    $this->space->refresh();
    $this->actingAs($this->owner);
    $this->cash = Account::create(['space_id' => $this->space->id, 'source_key' => 'test:primary', 'kind' => 'cash', 'name' => 'Main', 'currency' => 'USD']);
    $this->reserve = Account::create(['space_id' => $this->space->id, 'source_key' => 'test:reserve', 'kind' => 'cash', 'name' => 'Reserve', 'currency' => 'USD']);
    $this->ledger = app(LedgerService::class);
    $this->reviews = app(HouseholdReviewService::class);
    $this->postRow = function ($id, $name = 'Corner shop', $amount = -1020, $extra = [], $account = null) {
        $account ??= $this->cash;
        $this->ledger->ingest($account, [['id' => $id, 'date' => now($this->space->timezone)->toDateString(), 'merchant' => $name, 'amount_cents' => $amount, ...$extra]]);

        return Transaction::where('source_key', $account->source_key.':'.$id)->firstOrFail();
    };
    $this->base = '/trajectory/spaces/'.$this->space->id.'/transactions/';
    $this->answer = function ($tx, $category = 'shopping', $once = false) {
        $this->patchJson($this->base.$tx->id, ['version' => $tx->version, 'category' => $category, 'flow' => 'expense', 'face_punched' => false, 'bullshit_spending' => false, 'learn' => false, 'once' => $once])->assertOk();

        return $tx->refresh();
    };
});

test('two separate decisions teach only one account and direction and a correction pauses the pattern', function () {
    $this->reviews->activate($this->owner, $this->space);
    $a = ($this->postRow)('a');
    ($this->answer)($a);
    ($this->answer)($a);
    $b = ($this->postRow)('b');
    expect($b->reviewed)->toBeFalse();
    ($this->answer)($b, 'health', true);
    $c = ($this->postRow)('c');
    expect($c->reviewed)->toBeFalse();
    ($this->answer)($c);
    $learned = ($this->postRow)('next');
    expect($learned->reviewed)->toBeTrue()->and($learned->category)->toBe('shopping')
        ->and(($this->postRow)('next')->version)->toBe($learned->version)
        ->and(($this->postRow)('refund', 'Corner shop', 1020)->reviewed)->toBeFalse()
        ->and(($this->postRow)('other', 'Corner shop', -1020, [], $this->reserve)->reviewed)->toBeFalse();
    ($this->answer)($learned, 'education');
    expect(($this->postRow)('future')->reviewed)->toBeFalse();
    Mail::assertNothingSent();
});

test('one group counts once and an undo cannot retrain on a bank replay', function () {
    $this->reviews->activate($this->owner, $this->space);
    $a = ($this->postRow)('a');
    $b = ($this->postRow)('b');
    $this->postJson($this->base.'bulk-classify', ['transactions' => [$a->only(['id', 'version']), $b->only(['id', 'version'])], 'category' => 'housing', 'flow' => 'expense', 'face_punched' => false, 'bullshit_spending' => false])->assertOk();
    $c = ($this->postRow)('c');
    expect($c->reviewed)->toBeFalse();
    ($this->answer)($c, 'housing');
    $d = ($this->postRow)('d');
    expect($d->reviewed)->toBeTrue();
    $this->postJson($this->base.$d->id.'/undo', ['version' => $d->version])->assertOk();
    expect(($this->postRow)('d')->reviewed)->toBeFalse();
    $this->postJson($this->base.$c->id.'/undo', ['version' => $c->version])->assertOk();
    expect(($this->postRow)('e')->reviewed)->toBeFalse();
});

test('the catch-up checks scope versions, ambiguity, split and evidence protections', function () {
    $a = ($this->postRow)('a', 'Example Coffee Shop');
    $old = ($this->postRow)('old', 'Old refund', 380);
    $old->update(['reviewed' => true, 'flow' => 'refund']);
    $guard = ($this->postRow)('guard', 'Another Coffee Shop');
    $stale = ($this->postRow)('stale', 'Sample Coffee Shop');
    $outside = ($this->postRow)('elsewhere', 'Other Coffee Shop');
    Record::create(['space_id' => $this->space->id, 'kind' => 'medical_payment', 'name' => 'Private match', 'data' => ['transaction_id' => $guard->id]]);
    $this->reviews->activate($this->owner, $this->space, [$old->id => ['version' => $old->version, 'optional' => true, 'reason' => 'Refund purpose?']]);
    $versions = [$a->id => $a->version, $old->id => $old->version, $guard->id => $guard->version, $stale->id => 42];
    expect($this->reviews->run($this->owner, $this->space, $versions))->toBe([$a->id => 'expense'])
        ->and($this->reviews->run($this->owner, $this->space, $versions))->toBe([])
        ->and($old->fresh()->version)->toBe($old->version)
        ->and($outside->fresh()->reviewed)->toBeFalse();
    $entries = collect($this->ledger->entries($this->space));
    $inbox = app(ReviewInbox::class)->build($this->space, $entries, $this->owner);
    expect(array_column($inbox['optional'], 'id'))->toBe([$old->id])->and(array_column($inbox['completed'], 'id'))->toBe([$a->id]);
    foreach (['first', 'second'] as $id) {
        ($this->answer)(($this->postRow)($id, 'Amazon'), 'shopping');
    }
    expect(($this->postRow)('third', 'Amazon', -222, ['bank_detail' => 'FOOD_AND_DRINK_GROCERIES', 'bank_confidence' => 'HIGH'])->reviewed)->toBeFalse()
        ->and(($this->postRow)('check', 'Mobile check deposit', 20000)->reviewed)->toBeFalse()
        ->and(($this->postRow)('bank', 'Local grocer', -1000, ['bank_detail' => 'FOOD_AND_DRINK_GROCERIES', 'bank_confidence' => 'HIGH'])->category)->toBe('groceries');
});

test('historical pairs require both inspected versions even when ids differ from list offsets', function () {
    $omitted = ($this->postRow)('old', 'Funds transfer CR', 100, [], $this->reserve);
    $alone = ($this->postRow)('one', 'Funds transfer DB', -100);
    ($this->postRow)('padding', 'Amazon', -350);
    $out = ($this->postRow)('two', 'Funds transfer DB', -200);
    $in = ($this->postRow)('three', 'Funds transfer CR', 200, [], $this->reserve);
    $this->reviews->activate($this->owner, $this->space);
    $versions = [$alone->id => $alone->version, $out->id => $out->version, $in->id => $in->version];
    $applied = $this->reviews->run($this->owner, $this->space, $versions);
    expect($applied)->toBe([$out->id => 'transfer', $in->id => 'transfer'])
        ->and($alone->fresh()->reviewed)->toBeFalse()
        ->and($omitted->fresh()->reviewed)->toBeFalse()
        ->and($this->reviews->run($this->owner, $this->space, $versions))->toBe([])
        ->and($this->reviews->run($this->owner, $this->space, $versions + [$omitted->id => $omitted->version + 1]))->toBe([])
        ->and(Event::where('action', 'reconcile')->count())->toBe(2);
});

test('unique posted transfers pair in the same household and ambiguous amounts do not', function () {
    $this->reviews->activate($this->owner, $this->space);
    $a = ($this->postRow)('a', 'Funds transfer DB', -100);
    $b = ($this->postRow)('b', 'Funds transfer CR', 100, [], $this->reserve);
    expect($a->fresh()->flow)->toBe('transfer')->and($b->reviewed)->toBeTrue()
        ->and(Event::where('action', 'reconcile')->count())->toBe(2);
    ($this->postRow)('b', 'Funds transfer CR', 100, [], $this->reserve);
    expect(Event::where('action', 'reconcile')->count())->toBe(2);
    ($this->postRow)('c', 'Funds transfer DB', -200);
    ($this->postRow)('d', 'Funds transfer DB', -200);
    expect(($this->postRow)('e', 'Funds transfer CR', 200, [], $this->reserve)->reviewed)->toBeFalse();
});

test('one-sided card payment needs independent issuer evidence and reopens when that evidence changes', function () {
    $this->reviews->activate($this->owner, $this->space);
    $tx = ($this->postRow)('debit', 'Example Card', -4450, ['bank_card_payment' => true]);
    expect($tx->reviewed)->toBeFalse();
    $receipt = ['source' => 'Issuer receipt', 'merchant' => $tx->merchant, 'amount_cents' => 4450, 'purchased_on' => $tx->posted_on->toDateString(), 'source_reference' => 'Fictional issuer reference', 'summary' => 'Issuer processed the payment', 'issuer_confirmed' => true, 'transaction_id' => $tx->id];
    $r = app(RecordService::class)->save($this->owner, $this->space, 'receipt', 'Card receipt', $receipt);
    expect($tx->refresh()->reviewed)->toBeTrue()->and($tx->flow)->toBe('card_payment')
        ->and(Event::where('action', 'reconcile')->count())->toBe(0)
        ->and($this->ledger->entries($this->space)[0]['transfer_review'])->toBe('verified');
    app(RecordService::class)->save($this->owner, $this->space, 'receipt', 'New details', [...$receipt, 'issuer_confirmed' => false], $r, $r->version);
    expect($tx->refresh()->reviewed)->toBeFalse();
});

test('space activation is limited to its owner and pending charges wait until posting', function () {
    $this->reviews->activate($this->owner, $this->space);
    $t = ($this->postRow)('a', 'Sample Coffee Shop', -300, ['pending' => true]);
    expect($t->reviewed)->toBeFalse();
    expect(($this->postRow)('b', 'Sample Coffee Shop', -300, ['pending_id' => 'a'])->reviewed)->toBeTrue();
    expect(fn () => $this->reviews->run(User::factory()->create(), $this->space, []))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('the linked review shows old questions beyond 250 and optional corrections do not enter the daily email', function () {
    $old = ($this->postRow)('prior', 'Prior batch');
    $old->update(['reviewed' => true, 'category' => 'uncategorized']);
    $this->reviews->activate($this->owner, $this->space, [$old->id => ['optional' => true, 'reason' => 'Check the receipt', 'version' => $old->version]]);
    $past = now($this->space->timezone)->subMonths(3)->toDateString();
    $rows = array_map(fn ($i) => ['id' => 'sample-'.$i, 'date' => $past, 'merchant' => 'Sample online shop', 'amount_cents' => -$i], range(1, 251));
    $this->ledger->ingest($this->cash, $rows);
    $resp = $this->getJson('/trajectory/spaces/'.$this->space->id.'/dashboard?range=month')->assertOk();
    $resp->assertJsonCount(251, 'decision_inbox.open')->assertJsonCount(1, 'decision_inbox.optional')->assertJsonPath('summary.review_count', 251);
    config(['mail.default' => 'smtp']);
    $service = app(\App\Services\Trajectory\ReviewEmailService::class);
    $service->save($this->owner, $this->space, 'daily', $this->space->timezone);
    $service->send($this->owner->id, $this->space->id, true);
    Mail::assertSent(\App\Mail\TrajectoryReviewMail::class, fn ($mail) => $mail->reviewCount === 251 && count($mail->transactions) === 4);
});

test('a confirmed recurring debt retains the cash movement and scheduled payments never verify an issuer receipt', function () {
    $this->reviews->activate($this->owner, $this->space);
    $schedule = Record::create(['space_id' => $this->space->id, 'kind' => 'recurring', 'name' => 'Loan payment', 'data' => ['amount_cents' => -1234, 'category' => 'transport', 'confirmed' => true, 'cadence' => 'monthly', 'merchant' => 'Example Auto', 'account_id' => $this->cash->id]]);
    Record::create(['space_id' => $this->space->id, 'kind' => 'debt', 'name' => 'Auto loan', 'data' => ['recurring_record_id' => $schedule->id, 'confirmed' => true]]);
    $tx = ($this->postRow)('loan', 'Example Auto', -1234);
    expect($tx->flow)->toBe('debt_payment')->and($tx->reviewed)->toBeTrue();
    $bank = ($this->postRow)('bank', 'Example Card', -700, ['bank_card_payment' => true]);
    $r = app(RecordService::class)->save($this->owner, $this->space, 'receipt', 'Example notice', ['merchant' => 'Example Card', 'source' => 'Autopay reminder', 'source_reference' => 'Notice', 'summary' => 'Scheduled only', 'purchased_on' => $bank->posted_on->toDateString(), 'amount_cents' => 700, 'transaction_id' => $bank->id]);
    expect($bank->fresh()->reviewed)->toBeFalse();
});
