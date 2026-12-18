<?php

use App\Models\CustomerAccessRequest;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Services\Tenancy\TenantCommercialExperienceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
});

test('public acquisition surfaces agree on the current offer and conditional usage fees', function (string $path): void {
    $this->get($path)->assertOk()
        ->assertSeeText('Additional text, email, and AI usage fees may apply.')
        ->assertSeeText('$499 one-time setup')->assertSeeText('$299/month')
        ->assertDontSeeText('$89/mo')
        ->assertDontSeeText('$149/mo')
        ->assertDontSeeText('$249/mo')
        ->assertDontSeeText('Starter includes everything');
})->with([
    '/platform/promo',
    '/platform/plans',
    '/platform/start',
    '/explore/modules',
    'https://evergrovesoftware.com/',
]);

test('trial acquisition discloses no-card private access alongside explicit paid pricing', function (string $path): void {
    config()->set(['self_service.trial_enabled' => true, 'self_service.registration_enabled' => true]);
    $this->get($path)->assertOk()
        ->assertSeeText('14 days')
        ->assertSeeText('No card. No automatic charge.')
        ->assertSeeText($path === '/platform/plans' ? 'Start an online store' : 'Start free trial')
        ->assertSeeText('$499 one-time setup')->assertSeeText('$299/month')
        ->assertSeeText('Additional text, email, and AI usage fees may apply.');
})->with(['/platform/promo', '/platform/plans', '/platform/start']);

test('public Store pricing switches at Eastern midnight without rebuilding configuration', function (): void {
    config()->set(['self_service.trial_enabled' => true, 'self_service.registration_enabled' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01T04:59:59Z'));
    $this->get('/platform/plans')->assertOk()->assertSeeText('U.S. businesses only')
        ->assertSeeText('Prices in USD')->assertSeeText('Keep Store at $24/month')
        ->assertSeeText('Jan 31, 2027 (ET)')->assertSeeText('New trials are $39/month from Feb 1.')
        ->assertSee('data-end="1801458000000"', false)->assertSee('data-store-promotion', false)
        ->assertSeeTextInOrder(['Everbranch Enterprise', 'Priced per department workspace.', 'Unlimited seats per department.', 'Request Enterprise pricing',
            'Department workspaces', 'Enterprise security', 'separate database and private file storage',
            'Bring your existing software', 'data migration and integrations separately', 'website themes, products, customers and orders', 'One-time setup', '$0', '$150', '$499',
            'Job scheduling and materials', 'Not included', 'Included', 'Included',
            'Custom workflows and automations', 'Limited', 'Custom integrations',
            'Bespoke features', 'Developer time per month', 'None', '30 min', '2 hours']);
    $this->travel(1)->second();
    $this->get('/platform/plans')->assertOk()->assertSeeText('$39/month per business')
        ->assertSeeText('$39/mo')->assertDontSeeText('$24')->assertDontSee('data-store-promotion', false)
        ->assertDontSee('store-countdown.js', false)->assertDontSeeText('Jan 31');
    foreach (['/platform/promo', '/platform/start', '/explore/modules'] as $path) {
        $this->get($path)->assertOk()->assertSeeText('$39/month')->assertDontSeeText('$24/month')
            ->assertDontSeeText('{storeMonthly}')->assertDontSeeText('Jan 31');
    }
    $this->withSession(['everbranch.store_start' => true])->get(route('self-service.signup'))
        ->assertOk()->assertSeeText('$39/month on activation')->assertDontSeeText('$24/month');
    Http::assertNothingSent();
});

test('Store, Solo Trades and Signature disclose self-service and assisted setup prices', function (): void {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-15T12:00:00Z'));
    config()->set(['self_service.trial_enabled' => true, 'self_service.registration_enabled' => true, 'self_service_purchase.store_enabled' => false]);
    $this->get('/platform/plans')->assertOk()
        ->assertSeeTextInOrder(['Everbranch Store', '$24/month per business', 'No setup fee', 'Store checkout is not open yet', 'Start an online store',
            'Solo Trades', '$100/month for one person', '$150 one-time setup', 'A website and your own customized web app',
            'For plumbers, electricians, HVAC technicians and other tradespeople working solo.',
            'Up to 30 minutes with John each month for small changes.', 'Set up Solo Trades',
            'Everbranch Signature', '$299/month per business', '$499 one-time setup', 'A website and your own customized web app', 'Up to two hours of private development with John each month', 'Work with a developer'])
        ->assertSeeText('Account support included. Setup and custom changes are quoted separately.')
        ->assertSeeText('Switching to Store ends included developer time')
        ->assertSee('href="/platform/contact?intent=walkthrough&amp;offer=solo"', false)
        ->assertSee('href="/platform/start?intent=store"', false)
        ->assertSee('href="/platform/contact?intent=walkthrough&amp;offer=signature"', false)
        ->assertSee('href="/platform/contact?intent=walkthrough&amp;offer=enterprise"', false);

    $catalog = collect($this->getJson('/platform/catalog')->assertOk()->json('modules'))->keyBy('key');
    expect($catalog->filter(fn ($row) => in_array('store', $row['included_in_plans'], true))->keys()->sort()->values()->all())
        ->toBe(['customers', 'managed_website', 'messaging', 'reviews', 'rewards', 'wishlist'])
        ->and($catalog['field_service']['pricing_impact_label'])->toBe('Included with Solo Trades')
        ->and($catalog['documents']['included_in_plans'])->toContain('solo')->not->toContain('store')
        ->and($catalog['sms']['pricing_impact_label'])->toBe('Discuss with Everbranch Signature');

    config()->set('self_service.trial_enabled', false);
    $this->get('/platform/plans')->assertOk()->assertDontSeeText('No card. No automatic charge.')
        ->assertDontSeeText('Start an online store')->assertSeeText('Ask about Store')->assertDontSee('data-store-promotion', false);
    Http::assertNothingSent();
});

test('disabling trial enrollment removes its public promise without changing paid pricing', function (): void {
    config()->set('self_service.trial_enabled', false);
    $this->get('/platform/promo')->assertOk()
        ->assertSeeText('$499 one-time setup + $299/month. Additional text, email, and AI usage fees may apply.')
        ->assertDontSeeText('Start free trial')->assertDontSeeText('No card. No automatic charge.');
});

test('requesting the standard offer records interest without activating a workspace or billing', function (): void {
    $this->post(route('platform.access-request'), [
        'intent' => 'production',
        'us_business' => '1',
        'name' => 'Quality Test Owner',
        'email' => 'standard-offer@example.com',
        'company' => 'Fictional Quality Workshop',
        'preferred_plan_key' => 'standard',
        'branches_interest' => ['customers', 'messaging'],
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'production'], absolute: false));

    $request = CustomerAccessRequest::query()->where('email', 'standard-offer@example.com')->firstOrFail();
    expect($request->status)->toBe('pending')
        ->and(data_get($request->metadata, 'preferred_plan_key'))->toBe('standard')
        ->and(data_get($request->metadata, 'branches_interest'))->toBe(['customers', 'messaging'])
        ->and($request->tenant_id)->toBeNull()
        ->and(Tenant::query()->count())->toBe(0)
        ->and(TenantAccessProfile::query()->count())->toBe(0)
        ->and(TenantModuleEntitlement::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('public branch choices include only configured safe core branches and keep premium software separate', function (): void {
    $service = app(TenantCommercialExperienceService::class);
    $payload = $service->publicPlansPayload();
    $keys = array_column($payload['branch_cards'], 'key');
    expect($keys)->toContain('messaging', 'sms')
        ->not->toContain('ai_branch', 'future_niche_modules', 'team_work', 'trajectory', 'markets_makers', 'markets_and_makers');
    expect($payload['addon_cards'])->toBe([])
        ->and(array_column($payload['premium_products'], 'name'))->toBe(['Teams', 'Trajectory', 'Markets & Makers'])
        ->and($payload['premium_products'][2]['key'])->toBe('markets_makers')
        ->and(config('module_catalog.offers.standard.premium_products.2.module_keys'))->toBe(['markets_and_makers']);

    config()->set('module_catalog.modules.sms.visibility.public_site', false);
    $hidden = $service->publicPlansPayload();
    expect(array_column($hidden['branch_cards'], 'key'))->not->toContain('sms');
    foreach (['/platform/start', '/platform/plans'] as $path) {
        $this->get($path)->assertOk()->assertDontSeeText('AI Branch Pro')->assertDontSeeText('Future Niche Modules');
    }
});

test('public requests reject premium or hidden branch selections and retired paid add-ons', function (array $selection, string $error): void {
    $this->post(route('platform.access-request'), [
        'intent' => 'production', 'us_business' => '1', 'name' => 'Fictional Owner', 'email' => 'invalid-branch@example.com',
        ...$selection,
    ])->assertSessionHasErrors($error);
    expect(CustomerAccessRequest::query()->count())->toBe(0)
        ->and(Tenant::query()->count())->toBe(0)
        ->and(TenantModuleEntitlement::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    [['branches_interest' => ['team_work']], 'branches_interest.0'],
    [['branches_interest' => ['trajectory']], 'branches_interest.0'],
    [['branches_interest' => ['markets_makers']], 'branches_interest.0'],
    [['branches_interest' => ['markets_and_makers']], 'branches_interest.0'],
    [['branches_interest' => ['future_niche_modules']], 'branches_interest.0'],
    [['addons_interest' => ['sms']], 'addons_interest'],
    [['preferred_plan_key' => 'launch_partner'], 'preferred_plan_key'],
]);

test('approved standard offer interest survives the merchant handoff without enabling hosted checkout', function (bool $checkoutActive, string $stripeSecret, string $expectedMode, string $expectedReason): void {
    config()->set('commercial.billing_readiness.checkout_active', $checkoutActive);
    config()->set('commercial.billing_readiness.lifecycle_mutations_enabled', false);
    config()->set('services.stripe.secret', $stripeSecret);
    $tenant = Tenant::query()->create(['name' => 'Fictional Standard Workshop', 'slug' => 'quality-standard']);
    CustomerAccessRequest::query()->create([
        'intent' => 'production',
        'status' => 'approved',
        'name' => 'Quality Test Owner',
        'email' => 'approved-standard@example.com',
        'tenant_id' => $tenant->id,
        'metadata' => ['preferred_plan_key' => 'standard'],
    ]);

    $payload = app(TenantCommercialExperienceService::class)->merchantJourneyPayload((int) $tenant->id);
    expect(data_get($payload, 'billing_interest.preferred_plan_key'))->toBe('standard')
        ->and(data_get($payload, 'billing_interest.addons_interest'))->toBe([])
        ->and(data_get($payload, 'billing_next_step.mode'))->toBe($expectedMode)
        ->and(data_get($payload, 'billing_next_step.reason'))->toBe($expectedReason)
        ->and(data_get($payload, 'billing_next_step.cta_route'))->toBeNull()
        ->and(data_get($payload, 'billing_next_step.cta_url'))->toBe(route('platform.contact', ['intent' => 'billing']))
        ->and(data_get($payload, 'billing_next_step.readiness.checkout_active'))->toBe($checkoutActive)
        ->and(data_get($payload, 'billing_next_step.readiness.stripe_secret_configured'))->toBe($stripeSecret !== '')
        ->and(config('module_catalog.plans.standard'))->toBeNull()
        ->and(CustomerAccessRequest::query()->sole()->metadata['preferred_plan_key'])->toBe('standard')
        ->and(TenantAccessProfile::query()->count())->toBe(0)
        ->and(TenantModuleEntitlement::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'checkout enabled and provider configured' => [true, 'sk_test_fictional_standard_offer_fixture', 'unavailable', 'unknown_plan_key'],
    'checkout disabled and provider configured' => [false, 'sk_test_fictional_standard_offer_fixture', 'landlord_follow_up', 'hosted_billing_disabled'],
    'checkout enabled without provider configuration' => [true, '', 'landlord_follow_up', 'stripe_not_configured'],
    'checkout disabled without provider configuration' => [false, '', 'landlord_follow_up', 'stripe_not_configured'],
]);
