<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantCommercialOverride;
use App\Models\User;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Billing\SelfServiceStandardPurchaseService;
use App\Services\Bud\TenantBudService;
use App\Services\Onboarding\SelfServiceTrialService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15T12:00:00Z'));
    config(['bud.core_enabled' => true]);
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    $this->tenant = Tenant::create(['name' => 'Fictional workshop', 'slug' => 'bud-test-workshop']);
    $this->user = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->user->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->profile = TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base',
        'operating_mode' => 'direct', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    $this->ask = fn (string $question) => app(TenantBudService::class)->respond($this->tenant, $this->user, $question);
});

test('Store account help distinguishes available support from developer work without granting access', function () {
    $answer = ($this->ask)('Are developer hours included in my plan?');
    expect($answer['reply'])->toContain('$24/month', 'no setup fee', 'Developer time is separate', 'Billing help and bug reporting')
        ->not->toContain('Everbranch Simple', 'two developer hours')
        ->and(($this->ask)('How do I add a product?')['reply'])->toContain('Add product', 'save a draft')
        ->and(($this->ask)('How do I connect my domain?')['reply'])->toContain('DNS records', 'separate estimate');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
    $this->assertDatabaseCount('tenant_support_tickets', 0);
    Http::assertNothingSent();
});

test('legacy Standard accounts retain their own agreement instead of adopting public Store pricing', function () {
    $this->profile->update(['metadata' => ['self_service_registration' => true]]);
    $answer = ($this->ask)('What is my pricing on Store?');
    expect($answer['reply'])->toContain('Everbranch Simple', 'original terms')->not->toContain('$24', '$39', 'Solo Trades');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
});

test('Bud ignores a detached quote without a corresponding accepted Store purchase', function () {
    $quote = app(SelfServiceStandardPurchaseService::class)->quote($this->tenant, $this->user, []);
    TenantCommercialOverride::create([
        'tenant_id' => $this->tenant->id,
        'billing_mapping' => ['self_service_purchase' => ['status' => 'pending', 'actor_id' => $this->user->id, 'quote' => $quote]],
    ]);
    $this->travelTo(CarbonImmutable::parse('2027-02-02T05:00:00Z'));

    $reply = ($this->ask)('How much is my Store plan?')['reply'];
    expect($reply)->toContain('$39/month')->not->toContain('$24/month')
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($this->tenant))->toBeFalse();
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
    Http::assertNothingSent();
});

test('signed-in Bud keeps the authenticated Store trial rate after expiry', function (string $start, string $rate, string $otherRate) {
    $this->travelTo(CarbonImmutable::parse($start));
    config()->set(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true]);
    $owner = User::factory()->create([
        'is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration',
        'onboarding_guide_answers' => ['business_template' => 'candle_maker', 'store_start' => true],
    ]);
    $this->actingAs($owner)->post(route('workspace.first-login.store'), [
        'workspace_name' => 'Fictional candle shop', 'template_key' => 'candle_maker', 'start_path' => 'self', 'us_business' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $store = $owner->tenants()->sole();
    $this->travelTo(CarbonImmutable::parse('2027-04-01T12:00:00Z'));
    $trials = app(SelfServiceTrialService::class);
    expect($trials->status($store)['state'])->toBe('expired');

    $answer = app(TenantBudService::class)->respond($store, $owner->fresh(), 'What is my monthly rate?');
    expect($answer['reply'])->toContain($rate, 'no setup fee', 'Developer time is separate')->not->toContain($otherRate)
        ->and($trials->status($store)['state'])->toBe('expired');
    expect(str_contains($answer['reply'], 'You keep your original monthly rate.'))->toBe($rate === '$24/month');
    $this->assertDatabaseCount('tenant_support_tickets', 0);
    Http::assertNothingSent();
})->with([
    'one second before Eastern midnight' => ['2027-02-01T04:59:59Z', '$24/month', '$39/month'],
    'at Eastern midnight' => ['2027-02-01T05:00:00Z', '$39/month', '$24/month'],
]);

test('a billing issue can still reach support on Store', function () {
    $answer = ($this->ask)('I was charged twice.');
    expect($answer['ticket_id'])->toBeGreaterThan(0);
    $this->assertDatabaseHas('tenant_support_tickets', ['tenant_id' => $this->tenant->id, 'id' => $answer['ticket_id']]);
    Http::assertNothingSent();
});
