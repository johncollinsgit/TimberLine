<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/LiveRegister.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareLiveRegister());

it('does not accept an unrestricted session without the exact owner request evidence', function (): void {
    $settings = posFixtureDevelopment($this);
    $settings['development_acceptance']['owner_requested'] = true;
    $settings['development_acceptance']['max_amount_minor'] = null;
    $settings['development_acceptance']['expires_at'] = now()->addHours(6)->toIso8601String();
    $settings['development_acceptance']['evidence'] += ['owner_requested_unrestricted_collection' => true,
        'owner_actor_id' => $this->actor->id + 1, 'owner_request_sha256' => str_repeat('a', 64)];
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertStatus(503);
    Http::assertNothingSent();
});

it('requires quotes from the same development session before any reservation', function (): void {
    posFixtureDevelopment($this);
    $quote = posFixtureQuote($this);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['development_acceptance']['id'] = str_repeat('a', 32);
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertStatus(503);
    Http::assertNothingSent();
});

it('previews and audits development activation without marking commercial or physical acceptance true', function (): void {
    $settings = posFixtureDevelopment($this);
    $merchantPath = tempnam(sys_get_temp_dir(), 'pos-merchant-');
    $developmentPath = tempnam(sys_get_temp_dir(), 'pos-development-');
    try {
        file_put_contents($merchantPath, json_encode(['tenant_id' => $this->tenant->id, 'merchant_id' => 'fixture_merchant',
            'location_id' => 'fixture_location', 'actual_processing_rate' => 'Fictional reviewed test rate',
            'everbranch_markup_minor' => 0, 'paid_square_subscription_added' => false]));
        file_put_contents($developmentPath, json_encode($settings['development_acceptance']['evidence']));
        chmod($merchantPath, 0600);
        chmod($developmentPath, 0600);
        $options = ['tenant' => $this->tenant->id, 'register' => $this->register, '--actor' => $this->actor->id,
            '--review' => $merchantPath, '--development-review' => $developmentPath, '--build' => 'development_build',
            '--acceptance-device' => 'fixture_device_1234', '--acceptance-cap' => 500];
        $this->artisan('pos:activate', $options)->assertExitCode(0);
        expect($this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration)['development_acceptance']['id'])->toBe(str_repeat('e', 32));
        $this->artisan('pos:activate', [...$options, '--apply' => true])->assertExitCode(0);
        $register = $this->store->rows('registers', $this->tenant->id)->first();
        expect((bool) $register->collection_enabled)->toBeFalse()
            ->and($this->store->rows('connections', $this->tenant->id)->first()->acceptance_at)->toBeNull()
            ->and($this->store->rows('events', $this->tenant->id)->where('code', 'development_acceptance_activated')->count())->toBe(1);
        $saved = $this->store->decrypt($register->configuration);
        $saved['development_acceptance']['sale_id'] = 'claimed-original-sale';
        $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($saved)]);
        expect(fn () => \Illuminate\Support\Facades\Artisan::call('pos:activate', [...$options, '--apply' => true]))
            ->toThrow(\App\Services\Pos\PosException::class, 'private_unused_development_review_required');
    } finally {
        unlink($merchantPath);
        unlink($developmentPath);
    }
});

it('keeps real Shopify preparation in development acceptance and cannot replace an ambiguous order', function (): void {
    posFixtureShopify($this, loseCreate: true, small: true);
    posFixtureDevelopment($this);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertStatus(503)->assertJsonMissingPath('collection');
    $this->selection['request_id'] = (string) Str::uuid();
    $second = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/collect')->assertConflict();
    expect($this->shopifyCreates)->toBe(1)->and($this->journal->findByRequest($this->tenant->id,
        $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first()->payment_request_id))->toBeNull();
});

it('requires the separate owner review flag to activate registered-device operation without rehearsal caps', function (): void {
    $settings = posFixtureDevelopment($this);
    $merchantPath = tempnam(sys_get_temp_dir(), 'pos-owner-merchant-');
    $developmentPath = tempnam(sys_get_temp_dir(), 'pos-owner-review-');
    try {
        file_put_contents($merchantPath, json_encode(['tenant_id' => $this->tenant->id, 'merchant_id' => 'fixture_merchant',
            'location_id' => 'fixture_location', 'actual_processing_rate' => 'Fictional reviewed test rate',
            'everbranch_markup_minor' => 0, 'paid_square_subscription_added' => false]));
        $evidence = $settings['development_acceptance']['evidence'];
        $evidence += ['owner_requested_unrestricted_collection' => true, 'owner_actor_id' => $this->actor->id,
            'owner_request_sha256' => str_repeat('a', 64)];
        file_put_contents($developmentPath, json_encode($evidence));
        chmod($merchantPath, 0600);
        chmod($developmentPath, 0600);
        $options = ['tenant' => $this->tenant->id, 'register' => $this->register, '--actor' => $this->actor->id,
            '--review' => $merchantPath, '--development-review' => $developmentPath, '--build' => 'development_build',
            '--acceptance-device' => 'fixture_device_1234', '--registered-owner' => true];
        $this->artisan('pos:activate', $options)->assertExitCode(0);
        $this->artisan('pos:activate', [...$options, '--apply' => true])->assertExitCode(0);
        $saved = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration)['development_acceptance'];
        expect($saved['max_amount_minor'])->toBeNull()->and($saved['owner_requested'])->toBeTrue()
            ->and($saved['expires_at'])->toBe($evidence['profile_expires_at'])
            ->and(config('pos_live.collection_enabled'))->toBeFalse()->and(config('pos_live.distribution_verified'))->toBeFalse();
    } finally {
        unlink($merchantPath);
        unlink($developmentPath);
    }
});

it('prepares and finalizes the original Shopify order in a development acceptance sale without claiming prior inventory proof', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    posFixtureShopify($this, small: true);
    posFixtureDevelopment($this);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonPath('stock_state', 'held');
    posFixtureSquarePayment($this, $quote['sale_id'], changes: ['amount_money' => ['amount' => 321], 'total_money' => ['amount' => 321]]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('stock_state', 'committed');
    expect($this->shopifyCreates)->toBe(1)->and($this->shopifyPaid)->toBeTrue()->and($this->shopifyFulfilled)->toBeTrue()
        ->and($this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration)['shopify_acceptance_verified'])->toBeFalse();
});

it('allows its own entitlement without granting Managed Website access', function (): void {
    $this->getJson($this->base.'/catalog')->assertOk()->assertJsonPath('items.0.sku', 'FICTIONAL-1');
    expect(DB::table('tenant_module_entitlements')->where('tenant_id', $this->tenant->id)->where('module_key', 'managed_website')->exists())->toBeFalse();
});

it('requires an assigned device even for a tenant administrator', function (): void {
    $this->withHeader('X-Pos-Device', 'unassigned_device')->getJson($this->base.'/catalog')->assertNotFound();
});

it('rejects wildcard-only tokens and freshly revoked memberships', function (): void {
    $token = $this->actor->createToken('Wildcard fixture', ['*'], now()->addDay())->plainTextToken;
    $this->withToken($token)->getJson($this->base.'/catalog')->assertForbidden();
    $this->withToken($this->token);
    DB::table('tenant_user')->where('tenant_id', $this->tenant->id)->update(['membership_active' => false]);
    $this->getJson($this->base.'/catalog')->assertNotFound();
});

it('denies an expired explicit token', function (): void {
    $token = $this->actor->createToken('Expired fixture', ['mobile:read', 'payments:read'], now()->subMinute())->plainTextToken;
    $this->withToken($token)->getJson($this->base.'/catalog')->assertUnauthorized();
});

it('rejects client prices and string quantities before making an order', function (): void {
    $value = $this->selection;
    $value['items'][0]['unit_amount_minor'] = 1;
    $this->postJson($this->base.'/quotes', $value)->assertUnprocessable();
    $value = $this->selection;
    $value['items'][0]['quantity'] = '1';
    $this->postJson($this->base.'/quotes', $value)->assertUnprocessable();
    expect($this->store->rows('sales', $this->tenant->id)->count())->toBe(0);
    Http::assertNothingSent();
});

it('freezes integer tax and encrypted optional customer contact with exact request replay', function (): void {
    $this->selection['customer'] = ['name' => 'Private fictional buyer', 'email' => 'buyer@example.invalid'];
    $first = posFixtureQuote($this);
    $again = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    expect($first['sale_id'])->toBe($again['sale_id'])->and($first['amount_minor'])->toBe(1070);
    $raw = $this->store->rows('sales', $this->tenant->id)->first()->snapshot;
    expect($raw)->not->toContain('Private fictional buyer')->and($raw)->not->toContain('buyer@example.invalid');
    $this->selection['customer']['name'] = 'Changed';
    $this->postJson($this->base.'/quotes', $this->selection)->assertConflict();
});

it('issues one collection descriptor and never trusts a native callback as paid', function (): void {
    $quote = posFixtureQuote($this);
    $response = $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    $response->assertJsonPath('state', 'unknown')->assertJsonPath('canonical_confirmation', false)
        ->assertJsonPath('collection.application_fee_minor', 0)->assertJsonPath('collection.online_only', true);
    expect($response->json('collection.payment_attempt_id'))->not->toBe($response->json('collection.reference_id'));
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonMissingPath('collection');
    $this->getJson($this->base.'/sales/'.$quote['sale_id'].'/receipt')->assertConflict();
    expect((int) $this->store->rows('holds', $this->tenant->id)->where('state', 'held')->sum('quantity'))->toBe(1);
});

it('commits stock once only after a current matching Square retrieval', function (): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()
        ->assertJsonPath('state', 'succeeded')->assertJsonPath('stock_state', 'committed')->assertJsonPath('receipt_available', true);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile')->assertOk();
    expect((int) $this->store->rows('items', $this->tenant->id)->first()->quantity)->toBe(0)
        ->and($this->store->rows('outbox', $this->tenant->id)->where('effect_key', 'finalize')->count())->toBe(1);
    $this->getJson($this->base.'/sales/'.$id.'/receipt')->assertOk()->assertJsonPath('payment_reference', 'fixture_payment');
});

it('retains holds on missing or mismatched canonical payment evidence', function (array $changes): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id, 'COMPLETED', $changes);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()
        ->assertJsonPath('state', 'unknown')->assertJsonPath('receipt_available', false);
    expect((int) $this->store->rows('items', $this->tenant->id)->first()->quantity)->toBe(1)
        ->and($this->store->rows('holds', $this->tenant->id)->where('state', 'held')->count())->toBe(1);
})->with([
    [['amount_money' => ['amount' => 1]]], [['reference_id' => 'foreign_reference']], [['location_id' => 'foreign_location']],
    [['source_type' => 'CASH']], [['tip_money' => ['amount' => 1]]], [['total_money' => ['amount' => 1071]]],
]);
