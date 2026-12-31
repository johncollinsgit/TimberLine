<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/LiveRegister.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareLiveRegister());

it('enforces the durable fence through the collection and discard endpoints', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    posFixtureDevelopment($this);
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 321);
    expect(DB::table('pos_payment_start_claims')->where('sale_id', $quote['sale_id'])->value('state'))->toBe('starting');
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonMissingPath('collection');
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertConflict();
    expect(DB::table('payment_core_operations')->where('sale_id', $quote['sale_id'])->where('kind', 'payment')->count())->toBe(1);
});

it('never starts collection after the durable discard endpoint wins', function (): void {
    posFixtureDevelopment($this);
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk()->assertJsonPath('discarded', true);
    expect(DB::table('pos_payment_start_claims')->where('sale_id', $quote['sale_id'])->value('state'))->toBe('cancelled');
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertConflict()->assertJsonMissingPath('collection');
    expect(DB::table('payment_core_operations')->where('sale_id', $quote['sale_id'])->where('kind', 'payment')->count())->toBe(0);
});

it('permits one reviewed development sale with commercial gates still off and recovers it after expiry', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    posFixtureDevelopment($this);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 321);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonMissingPath('collection');
    $this->selection['request_id'] = (string) Str::uuid();
    $second = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/collect')->assertConflict();
    expect(config('pos_live.collection_enabled'))->toBeFalse()->and(config('pos_live.distribution_verified'))->toBeFalse()
        ->and((bool) $this->store->rows('registers', $this->tenant->id)->first()->collection_enabled)->toBeFalse();
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['development_acceptance']['expires_at'] = now()->subMinute()->toIso8601String();
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    posFixtureSquarePayment($this, $quote['sale_id'], changes: ['amount_money' => ['amount' => 321], 'total_money' => ['amount' => 321]]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('state', 'succeeded');
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/collect')->assertStatus(503);
});

it('retains development owner device build tenant evidence and budget boundaries', function (string $change): void {
    $settings = posFixtureDevelopment($this);
    if ($change === 'flag') {
        config()->set('pos_live.development_acceptance_enabled', false);
    } elseif ($change === 'build') {
        $this->withHeader('X-Pos-Build', 'other_build');
    } elseif ($change === 'amount') {
        $settings['development_acceptance']['max_amount_minor'] = 300;
    } elseif ($change === 'expiry') {
        $settings['development_acceptance']['expires_at'] = now()->subMinute()->toIso8601String();
    } elseif ($change === 'duration') {
        $settings['development_acceptance']['expires_at'] = now()->addHours(3)->toIso8601String();
    } elseif ($change === 'merchant') {
        $settings['development_acceptance']['evidence']['merchant_id'] = 'other_merchant';
    } elseif ($change === 'tenant') {
        $settings['development_acceptance']['evidence']['tenant_id']++;
    } elseif ($change === 'profile') {
        $settings['development_acceptance']['evidence']['profile_expires_at'] = now()->subMinute()->toIso8601String();
    } elseif ($change === 'proof') {
        unset($settings['development_acceptance']['evidence']['grant_sha256']);
    } elseif ($change === 'signature') {
        config()->set('pos_live.square_signature_verified', false);
    } elseif ($change === 'device') {
        $this->store->rows('assignments', $this->tenant->id)->insert($this->store->values($this->tenant->id, [
            'register_id' => $this->register, 'user_id' => $this->actor->id, 'device_id' => 'another_assigned_device', 'role' => 'admin', 'active' => true]));
        $this->withHeader('X-Pos-Device', 'another_assigned_device');
    } elseif ($change === 'actor') {
        $settings['development_acceptance']['actor_id']++;
    }
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertStatus(503);
    Http::assertNothingSent();
})->with(['flag', 'build', 'amount', 'expiry', 'duration', 'merchant', 'tenant', 'profile', 'proof', 'signature', 'device', 'actor']);

it('removes rehearsal amount duration and single-sale restrictions only for an explicitly reviewed registered owner', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    $settings = posFixtureDevelopment($this);
    $settings['development_acceptance']['owner_requested'] = true;
    $settings['development_acceptance']['max_amount_minor'] = null;
    $settings['development_acceptance']['expires_at'] = now()->addHours(6)->toIso8601String();
    $settings['development_acceptance']['evidence'] += ['owner_requested_unrestricted_collection' => true,
        'owner_actor_id' => $this->actor->id, 'owner_request_sha256' => str_repeat('a', 64)];
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->store->rows('items', $this->tenant->id)->update(['unit_amount_minor' => 15000, 'quantity' => 2]);
    $first = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$first['sale_id'].'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 16050);
    posFixtureSquarePayment($this, $first['sale_id'], changes: ['amount_money' => ['amount' => 16050], 'total_money' => ['amount' => 16050]]);
    $this->postJson($this->base.'/sales/'.$first['sale_id'].'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('state', 'succeeded');
    $this->selection['request_id'] = (string) Str::uuid();
    $second = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 16050);
    expect($this->store->rows('events', $this->tenant->id)->where('code', 'registered_owner_collection')->count())->toBe(2)
        ->and(config('pos_live.collection_enabled'))->toBeFalse()->and(config('pos_live.distribution_verified'))->toBeFalse();
});
