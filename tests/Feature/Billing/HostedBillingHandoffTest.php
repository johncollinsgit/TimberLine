<?php

use App\Models\CustomerAccessRequest;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantCommercialOverride;
use App\Models\User;
use App\Services\Billing\TenantBillingNextStepResolver;
use App\Services\Tenancy\TenantCommercialExperienceService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('app.url', 'https://app.theeverbranch.com');
    config()->set('tenancy.domains.canonical.base_domain', 'theeverbranch.com');
    config()->set('tenancy.landlord.primary_host', 'app.theeverbranch.com');
    config()->set('tenancy.auth.flagship_hosts', ['app.theeverbranch.com']);
    config()->set('services.stripe.api_base', 'https://stripe.test');
});

test('merchant journey payload includes normalized billing interest and next step', function (): void {
    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    CustomerAccessRequest::query()->create([
        'intent' => 'production',
        'status' => 'approved',
        'name' => 'Acme Ops',
        'email' => 'ops@acme.example.com',
        'tenant_id' => (int) $tenant->id,
        'metadata' => [
            'preferred_plan_key' => 'growth',
            'addons_interest' => ['sms', 'referrals'],
            'requested_via' => 'platform',
        ],
    ]);

    $payload = app(TenantCommercialExperienceService::class)->merchantJourneyPayload((int) $tenant->id);

    expect($payload)->toHaveKeys(['billing_interest', 'billing_next_step'])
        ->and((array) $payload['billing_interest'])->toMatchArray([
            'preferred_plan_key' => 'growth',
            'addons_interest' => ['sms', 'referrals'],
            'source' => 'customer_access_request',
        ])
        ->and((string) data_get($payload, 'billing_next_step.mode'))->toBe('landlord_follow_up');
});

test('hosted checkout mode when stripe is enabled and interest is valid', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    CustomerAccessRequest::query()->create([
        'intent' => 'production',
        'status' => 'approved',
        'name' => 'Acme Ops',
        'email' => 'ops@acme.example.com',
        'tenant_id' => (int) $tenant->id,
        'metadata' => [
            'preferred_plan_key' => 'growth',
            'addons_interest' => ['sms'],
        ],
    ]);

    $journey = app(TenantCommercialExperienceService::class)->merchantJourneyPayload((int) $tenant->id);
    $nextStep = (array) ($journey['billing_next_step'] ?? []);

    expect((string) ($nextStep['mode'] ?? ''))->toBe('hosted_checkout')
        ->and((array) ($nextStep['cta_route'] ?? []))->toMatchArray(['name' => 'billing.checkout', 'method' => 'post']);
});

test('billing portal mode when stripe customer reference exists', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => (int) $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_123',
                'subscription_reference' => 'sub_123',
            ],
        ],
    ]);

    $resolver = app(TenantBillingNextStepResolver::class);
    $nextStep = $resolver->resolveForTenantId((int) $tenant->id, [
        'preferred_plan_key' => 'growth',
        'addons_interest' => ['sms'],
        'source' => 'customer_access_request',
        'captured_at' => now()->toIso8601String(),
        'access_request_id' => 1,
    ]);

    expect((string) ($nextStep['mode'] ?? ''))->toBe('billing_portal')
        ->and((array) ($nextStep['cta_route'] ?? []))->toMatchArray(['name' => 'billing.portal', 'method' => 'post']);
});

test('hosted checkout endpoint creates session and redirects with tenant-safe urls and metadata', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    $user = User::factory()->create([
        'role' => 'manager',
        'requested_via' => 'customer_production',
        'is_active' => true,
        'email' => 'ops@acme.example.com',
    ]);
    $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);

    TenantAccessProfile::query()->create([
        'tenant_id' => (int) $tenant->id,
        'plan_key' => 'starter',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    CustomerAccessRequest::query()->create([
        'intent' => 'production',
        'status' => 'approved',
        'name' => 'Acme Ops',
        'email' => $user->email,
        'tenant_id' => (int) $tenant->id,
        'metadata' => [
            'preferred_plan_key' => 'growth',
            'addons_interest' => ['order_calendar', 'order_calendar'],
        ],
    ]);

    $checkoutUrl = 'https://checkout.stripe.test/session/cs_123';

    $tenantId = (int) $tenant->id;

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($checkoutUrl, $tenantId) {
        if (str_contains($request->url(), '/v1/prices')) {
            return Http::response([
                'data' => [
                    ['id' => 'price_growth', 'lookup_key' => 'tier_growth_monthly'],
                    ['id' => 'price_order_calendar', 'lookup_key' => 'addon_order_calendar_monthly', 'active' => true, 'currency' => 'usd', 'unit_amount' => 2900, 'livemode' => false, 'recurring' => ['interval' => 'month', 'interval_count' => 1]],
                ],
            ], 200);
        }

        if (str_contains($request->url(), '/v1/checkout/sessions')) {
            $data = $request->data();

            expect((string) ($data['mode'] ?? ''))->toBe('subscription')
                ->and((string) ($data['line_items[0][price]'] ?? ''))->toBe('price_growth')
                ->and((string) ($data['line_items[1][price]'] ?? ''))->toBe('price_order_calendar')
                ->and($data)->not->toHaveKey('line_items[2][price]')
                ->and((string) ($data['metadata[tenant_id]'] ?? ''))->toBe((string) $tenantId)
                ->and((string) ($data['metadata[preferred_plan_key]'] ?? ''))->toBe('growth')
                ->and((string) ($data['success_url'] ?? ''))->toContain('https://acme.theeverbranch.com/start?billing=success&session_id={CHECKOUT_SESSION_ID}')
                ->and((string) ($data['cancel_url'] ?? ''))->toBe('https://acme.theeverbranch.com/start?billing=cancel')
                ->and(json_encode($data))->not->toContain('price_evil');

            return Http::response([
                'id' => 'cs_123',
                'url' => $checkoutUrl,
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    $this->actingAs($user)
        ->post('http://acme.theeverbranch.com/billing/checkout', [
            'price_id' => 'price_evil',
            'line_items' => [['price' => 'price_evil']],
        ])
        ->assertRedirect($checkoutUrl);

    expect(TenantAccessProfile::query()->where('tenant_id', (int) $tenant->id)->value('plan_key'))->toBe('starter');
});

test('billing portal endpoint creates session and redirects', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => (int) $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_123',
                'subscription_reference' => 'sub_123',
            ],
        ],
    ]);

    $user = User::factory()->create([
        'role' => 'manager',
        'requested_via' => 'customer_production',
        'is_active' => true,
    ]);
    $user->tenants()->attach($tenant->id, ['role' => 'manager']);

    $portalUrl = 'https://billing.stripe.test/session/ps_123';

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($portalUrl) {
        if (str_contains($request->url(), '/v1/billing_portal/sessions')) {
            $data = $request->data();
            expect((string) ($data['customer'] ?? ''))->toBe('cus_123')
                ->and((string) ($data['return_url'] ?? ''))->toBe('https://acme.theeverbranch.com/start?billing=return');

            return Http::response([
                'id' => 'ps_123',
                'url' => $portalUrl,
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    $this->actingAs($user)
        ->post('http://acme.theeverbranch.com/billing/portal')
        ->assertRedirect($portalUrl);
});

test('workflow automations add-on checkout is server priced and preserves the tenant plan', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create(['name' => 'Calendar Shop', 'slug' => 'calendar-shop']);
    TenantAccessProfile::query()->create([
        'tenant_id' => (int) $tenant->id,
        'plan_key' => 'starter',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);
    $user = User::factory()->create([
        'role' => 'manager',
        'requested_via' => 'customer_production',
        'is_active' => true,
        'email' => 'owner@calendar-shop.example',
    ]);
    $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);

    Http::fake(function (\Illuminate\Http\Client\Request $request) use ($tenant) {
        if (str_contains($request->url(), '/v1/prices')) {
            expect($request->data()['lookup_keys[0]'] ?? null)->toBe('addon_order_calendar_monthly');

            return Http::response(['data' => [[
                'id' => 'price_order_calendar',
                'lookup_key' => 'addon_order_calendar_monthly', 'active' => true, 'currency' => 'usd', 'unit_amount' => 2900, 'livemode' => false, 'recurring' => ['interval' => 'month', 'interval_count' => 1],
            ]]], 200);
        }

        if (str_contains($request->url(), '/v1/checkout/sessions')) {
            $data = $request->data();
            expect((string) ($data['line_items[0][price]'] ?? ''))->toBe('price_order_calendar')
                ->and((string) ($data['metadata[purpose]'] ?? ''))->toBe('addon_checkout')
                ->and((string) ($data['metadata[checkout_plan_key]'] ?? ''))->toBe('starter')
                ->and((string) ($data['metadata[checkout_addons_interest]'] ?? ''))->toBe('order_calendar')
                ->and((string) ($data['metadata[tenant_id]'] ?? ''))->toBe((string) $tenant->id)
                ->and(json_encode($data))->not->toContain('price_evil');

            return Http::response([
                'id' => 'cs_order_calendar',
                'url' => 'https://checkout.stripe.test/order-calendar',
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    $this->actingAs($user)
        ->post('http://calendar-shop.theeverbranch.com/billing/addons/order_calendar/checkout', [
            'price_id' => 'price_evil',
        ])
        ->assertRedirect('https://checkout.stripe.test/order-calendar');

    expect(TenantAccessProfile::query()->where('tenant_id', $tenant->id)->value('plan_key'))->toBe('starter');
});

test('unknown plan keys are rejected and do not enable checkout', function (): void {
    config()->set('commercial.billing_readiness.checkout_active', true);
    config()->set('services.stripe.secret', 'sk_test_123');

    $tenant = Tenant::query()->create([
        'name' => 'Acme Candle Co',
        'slug' => 'acme',
    ]);

    CustomerAccessRequest::query()->create([
        'intent' => 'production',
        'status' => 'approved',
        'name' => 'Acme Ops',
        'email' => 'ops@acme.example.com',
        'tenant_id' => (int) $tenant->id,
        'metadata' => [
            'preferred_plan_key' => 'evil_plan',
            'addons_interest' => ['evil_addon'],
        ],
    ]);

    $journey = app(TenantCommercialExperienceService::class)->merchantJourneyPayload((int) $tenant->id);
    expect(data_get($journey, 'billing_interest.preferred_plan_key'))->toBeNull()
        ->and((array) data_get($journey, 'billing_interest.addons_interest'))->toBe([])
        ->and((string) data_get($journey, 'billing_next_step.mode'))->toBe('unavailable');
});

test('standalone and bundled Branch checkout recheck setup and financial authority before contacting Stripe', function (string $addon, string $role, bool $standalone) {
    config(['commercial.billing_readiness.checkout_active' => true, 'services.stripe.secret' => 'sk_test_local']);
    $tenant = Tenant::query()->create(['name' => 'Branch test', 'slug' => 'branch-test']);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'growth', 'operating_mode' => 'shopify', 'source' => 'test']);
    $user = User::factory()->create(['role' => 'manager', 'requested_via' => 'customer_production', 'is_active' => true]);
    $user->tenants()->attach($tenant->id, ['role' => $role, 'membership_active' => true]);
    $interest = ['preferred_plan_key' => 'growth', 'addons_interest' => [$addon]];
    CustomerAccessRequest::query()->create(['intent' => 'production', 'status' => 'approved', 'name' => 'Fake merchant',
        'email' => $user->email, 'tenant_id' => $tenant->id, 'metadata' => $interest]);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['data' => []])]);
    $route = $standalone ? 'addons/'.$addon.'/checkout' : 'checkout';
    $this->actingAs($user)->post('http://branch-test.theeverbranch.com/billing/'.$route, ['setup_price_cents' => 0])
        ->assertRedirect()->assertSessionHas('status_error');
    $billing = app(App\Services\Billing\StripeHostedBillingService::class);
    $result = $standalone ? $billing->createAddonCheckoutSession($tenant, $user, $addon)
        : $billing->createCheckoutSession($tenant, $user, $interest);
    expect($result['ok'])->toBeFalse()->and($result['url'])->toBeNull()
        ->and(App\Models\TenantAccessAddon::count())->toBe(0)->and(App\Models\TenantModuleEntitlement::count())->toBe(0);
    Http::assertNothingSent();
})->with([['sms', 'owner'], ['managed_website', 'owner'], ['order_calendar', 'manager']])->with([true, false]);

test('a mismatched Branch price never starts a subscription or unlocks access', function (array $change) {
    config(['commercial.billing_readiness.checkout_active' => true, 'services.stripe.secret' => 'sk_test_local']);
    $tenant = Tenant::query()->create(['name' => 'Branch test', 'slug' => 'branch-test']);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'shopify', 'source' => 'test']);
    $user = User::factory()->tenantAdmin()->create(['is_active' => true]);
    $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    Http::preventStrayRequests();
    $price = $change + ['id' => 'price_calendar', 'lookup_key' => 'addon_order_calendar_monthly', 'unit_amount' => 2900, 'currency' => 'usd',
        'active' => true, 'livemode' => false, 'recurring' => ['interval' => 'month', 'interval_count' => 1]];
    Http::fake(['*/v1/prices*' => Http::response(['data' => [$price]]), '*/v1/checkout/sessions' => Http::response(['id' => 'cs_wrong', 'url' => 'https://checkout.stripe.com/incorrect'])]);
    $result = app(App\Services\Billing\StripeHostedBillingService::class)->createAddonCheckoutSession($tenant, $user, 'order_calendar');
    expect($result['ok'])->toBeFalse()->and($result['url'])->toBeNull()->and(App\Models\TenantAccessAddon::count())->toBe(0);
    Http::assertSentCount(1);
})->with([[['unit_amount' => 3000]], [['currency' => 'eur']], [['livemode' => true]], [['recurring' => ['interval' => 'year', 'interval_count' => 1]]], [['active' => false]]]);
