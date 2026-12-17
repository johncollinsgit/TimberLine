<?php

use App\Models\StripeWebhookEvent;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantBillingFulfillment;
use App\Models\TenantBillingReceipt;
use App\Models\TenantBillingSubscription;
use App\Models\TenantCommercialOverride;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\Billing\SelfServiceOffer;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Billing\SelfServiceStandardPurchaseService;
use App\Services\Billing\StorePricing;
use App\Services\Billing\StripeWebhookIngestService;
use App\Services\Bud\TenantBudService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

function standardBuyer(): array
{
    $tenant = Tenant::query()->create(['name' => 'Northline Works', 'slug' => 'northline-works']);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'source' => 'self_service_registration', 'metadata' => ['self_service_registration' => true]]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'owner']);

    return [$tenant, $actor];
}

function standardIntent(Tenant $tenant): array
{
    return (array) data_get(TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first()->billing_mapping, 'self_service_purchase');
}

function storeOfferBuyer(): array
{
    [$tenant, $actor] = standardBuyer();
    TenantAccessProfile::query()->where('tenant_id', $tenant->id)->update([
        'plan_key' => 'base', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store'],
    ]);
    $actor->forceFill(['role' => 'admin'])->save();

    return [$tenant, $actor];
}

function standardSession(array $intent, bool $paid = true): array
{
    return ['id' => 'cs_standard', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/fixture',
        'mode' => 'subscription', 'status' => $paid ? 'complete' : 'open', 'payment_status' => $paid ? 'paid' : 'unpaid',
        'client_reference_id' => $intent['id'], 'currency' => 'usd', 'amount_subtotal' => ($intent['quote']['offer_key'] ?? '') === 'store' ? $intent['quote']['subtotal_cents'] : 79800, 'livemode' => $intent['livemode'] ?? false,
        'customer' => $paid ? 'cus_standard' : null, 'invoice' => $paid ? 'in_standard' : null, 'subscription' => $paid ? 'sub_standard' : null,
        'metadata' => ['purpose' => 'self_service_standard', 'purchase_id' => $intent['id'], 'quote_hash' => $intent['quote']['quote_hash'], 'tenant_id' => (string) $intent['quote']['tenant_id']],
    ];
}

function standardProvider(Tenant $tenant, array $overrides = []): void
{
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function ($request) use ($tenant, $overrides) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => $overrides['account'] ?? 'acct_standard', 'charges_enabled' => true]);
        }
        if ($path === '/v1/tax/settings') {
            return Http::response(['status' => $overrides['tax_status'] ?? 'active']);
        }
        if ($path === '/v1/billing_portal/configurations/bpc_StoreFixture') {
            return Http::response(array_replace_recursive([
                'id' => 'bpc_StoreFixture', 'active' => true, 'is_default' => false, 'livemode' => $overrides['livemode'] ?? false,
                'features' => [
                    'invoice_history' => ['enabled' => true], 'payment_method_update' => ['enabled' => true],
                    'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'], 'subscription_update' => ['enabled' => false],
                ],
            ], $overrides['portal'] ?? []));
        }
        $intent = standardIntent($tenant);
        if ($path === '/v1/checkout/sessions' || $path === '/v1/checkout/sessions/cs_standard') {
            return Http::response([...standardSession($intent, $request->method() !== 'POST'), ...($overrides['session'] ?? [])]);
        }
        if ($path === '/v1/subscriptions/sub_standard') {
            return Http::response([
                'id' => 'sub_standard', 'object' => 'subscription', 'status' => $overrides['subscription_status'] ?? 'active', 'livemode' => $overrides['livemode'] ?? false,
                'customer' => 'cus_standard', 'latest_invoice' => $overrides['latest_invoice'] ?? 'in_standard', 'current_period_end' => now()->addMonth()->timestamp,
                'metadata' => ['purchase_id' => $intent['id']],
                'items' => ['data' => [['quantity' => 1, 'price' => ['currency' => 'usd', 'unit_amount' => $overrides['monthly_cents'] ?? 29900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]]]],
            ]);
        }
        if ($path === '/v1/invoices/in_standard') {
            return Http::response([
                'id' => 'in_standard', 'object' => 'invoice', 'status' => 'paid', 'paid' => true, 'livemode' => false,
                'currency' => 'usd', 'customer' => 'cus_standard', 'subscription' => 'sub_standard', 'payment_intent' => 'pi_standard',
                'subtotal' => 79800, 'total' => 79800, 'amount_paid' => 79800, 'amount_remaining' => 0, 'status_transitions' => ['paid_at' => now()->timestamp],
                ...($overrides['invoice'] ?? []),
            ]);
        }
        if ($path === '/v1/invoices/in_renewal') {
            return Http::response([
                'id' => 'in_renewal', 'object' => 'invoice', 'livemode' => false, 'status' => 'paid', 'paid' => true, 'currency' => 'usd', 'customer' => 'cus_standard', 'subscription' => 'sub_standard',
                'subtotal' => 29900, 'total' => 29900, 'amount_paid' => 29900, 'payment_intent' => 'pi_renewal',
                ...($overrides['renewal_invoice'] ?? []),
            ]);
        }
        if ($path === '/v1/charges/ch_renewal') {
            return Http::response([
                'id' => 'ch_renewal', 'object' => 'charge', 'livemode' => false, 'customer' => 'cus_standard',
                'invoice' => 'in_renewal', 'payment_intent' => 'pi_renewal', 'amount_refunded' => 0, 'disputed' => false,
                ...($overrides['renewal_charge'] ?? []),
            ]);
        }
        if ($path === '/v1/payment_intents/pi_renewal') {
            return Http::response(['id' => 'pi_renewal', 'status' => 'succeeded', 'amount_received' => 29900, 'currency' => 'usd', 'customer' => 'cus_standard', 'livemode' => false, 'latest_charge' => ['id' => 'ch_renewal', 'amount_refunded' => 0, 'disputed' => false, ...($overrides['renewal_charge'] ?? [])]]);
        }
        if ($path === '/v1/payment_intents/pi_standard') {
            return Http::response([
                'id' => 'pi_standard', 'status' => 'succeeded', 'amount_received' => 79800, 'currency' => 'usd', 'customer' => 'cus_standard', 'livemode' => false,
                'latest_charge' => ['id' => 'ch_standard', 'amount_refunded' => 0, 'disputed' => false], ...($overrides['payment'] ?? []),
            ]);
        }

        return Http::response(['error' => 'unexpected path'], 404);
    });
}

function startStandard(Tenant $tenant, User $actor, array $branches = ['managed_website']): array
{
    $service = app(SelfServiceStandardPurchaseService::class);
    $quote = $service->quote($tenant, $actor, $branches);

    return $service->checkout($tenant, $actor, $branches, ['terms_accepted' => true, 'quote_hash' => $quote['quote_hash']]);
}

function confirmStandard(Tenant $tenant, string $type = 'checkout.session.completed', string $id = 'evt_standard', array $changes = []): array
{
    $event = ['id' => $id, 'type' => $type, 'livemode' => false, 'created' => now()->timestamp,
        'data' => ['object' => standardSession(standardIntent($tenant))], ...$changes];
    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    // Stripe signature tolerance uses the wall clock, independent of the offer date.
    $time = time();
    $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, 'whsec_standard');

    return app(StripeWebhookIngestService::class)->ingest($payload, $signature);
}

beforeEach(function (): void {
    config()->set('self_service_purchase.enabled', true);
    config()->set('self_service_purchase.store_portal_configuration', 'bpc_StoreFixture');
    config()->set('self_service_purchase.webhook_verified', true);
    config()->set('services.stripe.secret', 'sk_test_standard_fixture');
    config()->set('services.stripe.account_id', 'acct_standard');
    config()->set('services.stripe.webhook_secret', 'whsec_standard');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
});

test('Store pricing changes at New York midnight without refreshing cached configuration', function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 04:59:59 UTC'));
    $intro = StorePricing::current();
    expect(StorePricing::cutoff()->toIso8601String())->toBe('2027-02-01T00:00:00-05:00')
        ->and(StorePricing::introductory())->toBeTrue()
        ->and($intro['version'])->toBe('store-24-v1')->and($intro['monthly_cents'])->toBe(2400);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 05:00:00 UTC'));
    expect(StorePricing::introductory())->toBeFalse()
        ->and(StorePricing::current())->toBe(StorePricing::regular())
        ->and(StorePricing::regular())->toBe(array_replace($intro, ['version' => 'store-39-v1', 'monthly_cents' => 3900]));
    Http::assertNothingSent();
});

test('an audited Store trial keeps its starting price after expiry and ignores client supplied pricing', function (string $started, int $amount, string $version): void {
    $this->travelTo(CarbonImmutable::parse($started));
    Notification::fake();
    Http::preventStrayRequests();
    config()->set(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true, 'self_service_purchase.store_enabled' => true]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['store_start' => true]]);
    $this->actingAs($actor)->post(route('workspace.first-login.store'), [
        'workspace_name' => 'Fictional Trial Shop', 'us_business' => '1', 'offer_version' => 'store-24-v1', 'monthly_cents' => 1,
        'self_service_trial' => ['started_at' => '2026-12-01T00:00:00+00:00'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $tenant = $actor->tenants()->firstOrFail();
    $clock = $tenant->accessProfile->metadata['self_service_trial'];
    $this->travelTo(CarbonImmutable::parse('2027-04-01 12:00 UTC'));
    $actor->refresh();
    $service = app(SelfServiceStandardPurchaseService::class);
    $quote = $service->quote($tenant, $actor, []);
    expect(StorePricing::current()['monthly_cents'])->toBe(3900)
        ->and(SelfServiceOffer::forTenant($tenant->id)['monthly_cents'])->toBe($amount)
        ->and($quote['offer_version'])->toBe($version)->and($quote['terms_version'])->toBe('everbranch-'.$version)
        ->and($quote['monthly_cents'])->toBe($amount)->and($quote['setup_cents'])->toBe(0)
        ->and($quote['subtotal_cents'])->toBe($amount)
        ->and($tenant->accessProfile()->first()->metadata['self_service_trial'])->toBe($clock);
    Http::assertNothingSent();
    standardProvider($tenant, ['monthly_cents' => $amount,
        'invoice' => ['subtotal' => $amount, 'total' => $amount, 'amount_paid' => $amount], 'payment' => ['amount_received' => $amount]]);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && $request['line_items[0][price_data][unit_amount]'] === $amount
        && $request['line_items[0][price_data][recurring][interval]'] === 'month'
        && ! isset($request['line_items[1][price_data][unit_amount]']));
    expect(confirmStandard($tenant)['ok'])->toBeTrue()->and(confirmStandard($tenant)['ok'])->toBeTrue()
        ->and(TenantBillingReceipt::withoutGlobalScopes()->sole()->subtotal_amount_cents)->toBe($amount)
        ->and(app(\App\Services\Onboarding\SelfServiceTrialService::class)->status($tenant))->toMatchArray(['state' => 'paid', 'started_at' => null])
        ->and(SelfServiceOffer::forTenant($tenant)['monthly_cents'])->toBe($amount)
        // MySQL reorders object keys. Keep strict types, the quote hash and all list ordering.
        ->and(collect(standardIntent($tenant)['quote'])->sortKeys()->all())->toBe(collect($quote)->sortKeys()->all());
})->with([
    'last second of January in New York' => ['2027-02-01 04:59:59 UTC', 2400, 'store-24-v1'],
    'first second of February in New York' => ['2027-02-01 05:00:00 UTC', 3900, 'store-39-v1'],
]);

test('Store cannot submit a stale unaccepted price after the cutoff without a qualifying trial', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 04:59:59 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', true);
    Http::preventStrayRequests();
    $service = app(SelfServiceStandardPurchaseService::class);
    $oldQuote = $service->quote($tenant, $actor, []);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 05:00:00 UTC'));
    expect(fn () => $service->checkout($tenant, $actor, [], ['terms_accepted' => true, 'quote_hash' => $oldQuote['quote_hash']]))
        ->toThrow(ValidationException::class);
    expect(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(0);
    Http::assertNothingSent();
});

test('Store accepted purchases remain frozen across the price change and replay', function (bool $paid): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 04:45:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', true);
    $provider = ['monthly_cents' => 2400, 'invoice' => ['subtotal' => 2400, 'total' => 2400, 'amount_paid' => 2400],
        'payment' => ['amount_received' => 2400]];
    standardProvider($tenant, $provider);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    $original = standardIntent($tenant);
    if ($paid) {
        expect(confirmStandard($tenant)['ok'])->toBeTrue();
    }
    $this->travelTo(CarbonImmutable::parse('2027-02-01 05:01:00 UTC'));
    $service = app(SelfServiceStandardPurchaseService::class);
    expect(StorePricing::current()['monthly_cents'])->toBe(3900)
        ->and(SelfServiceOffer::forTenant($tenant)['monthly_cents'])->toBe(2400)
        ->and(collect($service->quoteForReview($tenant, $actor, []))->sortKeys()->all())->toBe(collect($original['quote'])->sortKeys()->all());
    config()->set('bud.core_enabled', true);
    $answer = app(TenantBudService::class)->respond($tenant, $actor, 'How much is my Store plan?');
    expect($answer['reply'])->toContain('$24/month')->not->toContain('$39/month');
    if (! $paid) {
        standardProvider($tenant, ['session' => ['status' => 'open', 'payment_status' => 'unpaid', 'subscription' => null, 'invoice' => null]]);
        expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }
    standardProvider($tenant, $provider);
    expect(confirmStandard($tenant)['ok'])->toBeTrue()->and(confirmStandard($tenant)['ok'])->toBeTrue()
        ->and(standardIntent($tenant)['id'])->toBe($original['id'])
        ->and(standardIntent($tenant)['quote'])->toBe($original['quote'])
        ->and(TenantBillingReceipt::withoutGlobalScopes()->sole()->subtotal_amount_cents)->toBe(2400)
        ->and(TenantBillingSubscription::withoutGlobalScopes()->count())->toBe(1);
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
})->with(['accepted pending checkout' => false, 'paid subscription' => true]);

test('a stale Store quote cannot replace a separate purchase or change its authorized price', function (string $change): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 04:59:59 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', true);
    $service = app(SelfServiceStandardPurchaseService::class);
    $stale = $service->quote($tenant, $actor, []);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 05:00:00 UTC'));
    standardProvider($tenant);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $intent = &$mapping['self_service_purchase'];
    match ($change) {
        'stale quote' => $intent['quote'] = $stale,
        'other purchase' => $intent['id'] = 'unrelated',
        'wrong recurring line' => $intent['request']['line_items[0][price_data][unit_amount]'] = 2400,
        'wrong currency' => $intent['request']['line_items[0][price_data][currency]'] = 'eur',
        'wrong interval' => $intent['request']['line_items[0][price_data][recurring][interval]'] = 'week',
        'extra setup' => $intent['request']['line_items[1][price_data][unit_amount]'] = 100,
    };
    $override->forceFill(['billing_mapping' => $mapping])->save();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    expect(SelfServiceOffer::forTenant($tenant)['monthly_cents'])->toBe(3900);
    expect(fn () => $service->checkout($tenant, $actor, [], ['terms_accepted' => true, 'quote_hash' => $intent['quote']['quote_hash']]))
        ->toThrow(ValidationException::class);
    Http::assertNothingSent();
    expect(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(0);
})->with(['stale quote', 'other purchase', 'wrong recurring line', 'wrong currency', 'wrong interval', 'extra setup']);

test('Store refuses the prior recurring amount on a new regular-price subscription', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 05:00:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', true);
    standardProvider($tenant, ['monthly_cents' => 2400, 'invoice' => ['subtotal' => 3900, 'total' => 3900, 'amount_paid' => 3900],
        'payment' => ['amount_received' => 3900]]);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue()
        ->and(confirmStandard($tenant)['ok'])->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(0)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->count())->toBe(0);
});

test('Store stays private with no checkout request while the independent rollout is closed', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', false);
    Http::fake();
    $this->withoutVite()->actingAs($actor)
        ->withSession(['tenant_id' => $tenant->id, 'everbranch.branch_selection' => ['sms', 'campaigns']])
        ->get(route('self-service.purchase', ['tenant' => $tenant->slug]))
        ->assertOk()->assertSeeText('Everbranch Store')->assertSeeText('$24.00')->assertSeeText('No setup fee')
        ->assertSeeText('Store checkout is not open yet')->assertDontSeeText('$499')->assertDontSeeText('$299')
        ->assertDontSee('name="terms_accepted"', false);
    expect(startStandard($tenant, $actor)['ok'])->toBeFalse()
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(0);
    $legacy = app(\App\Services\Billing\StripeHostedBillingService::class);
    expect($legacy->createAddonCheckoutSession($tenant, $actor, 'managed_website')['ok'])->toBeFalse()
        ->and($legacy->createCheckoutSession($tenant, $actor, [])['ok'])->toBeFalse();
    Http::assertNothingSent();
});

test('opening Store subscriptions discloses the sales pilot before signup, activation and checkout recovery', function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    config()->set([
        'self_service_purchase.store_enabled' => true,
        'self_service.trial_enabled' => true, 'self_service.registration_enabled' => true,
        'managed_website.store_sales_enabled' => false,
    ]);
    $notice = 'Online orders require pilot approval.';
    Http::preventStrayRequests();
    $this->get('/platform/plans')->assertOk()
        ->assertSeeTextInOrder(['Everbranch Store', $notice, 'Start an online store'])
        ->assertDontSeeText('Store checkout is not open yet');
    [$tenant, $actor] = storeOfferBuyer();
    $review = fn () => $this->actingAs($actor)->withSession(['tenant_id' => $tenant->id])
        ->get(route('self-service.purchase', ['tenant' => $tenant->slug]))->assertOk();
    $review()->assertSeeTextInOrder(['Review Store plan', $notice, 'I accept', 'Activate plan']);
    Http::assertNothingSent();

    standardProvider($tenant);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    $review()->assertSeeTextInOrder([$notice, 'I accept', 'Resume checkout']);
    expect(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
});

test('Store activation charges only its monthly line and grants just the six included tools after verification', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set('self_service_purchase.store_enabled', true);
    standardProvider($tenant, [
        'monthly_cents' => 2400,
        'invoice' => ['subtotal' => 2400, 'total' => 2400, 'amount_paid' => 2400],
        'payment' => ['amount_received' => 2400],
    ]);
    $service = app(SelfServiceStandardPurchaseService::class);
    $quote = $service->quote($tenant, $actor, []);
    expect($quote['offer_key'])->toBe('store')->and($quote['quote_hash_version'])->toBe(3)
        ->and($quote['monthly_cents'])->toBe(2400)->and($quote['setup_cents'])->toBe(0)
        ->and($quote['subtotal_cents'])->toBe(2400)
        ->and($quote['branches'])->toBe(['customers', 'managed_website', 'messaging', 'reviews', 'rewards', 'wishlist']);
    expect(fn () => $service->quote($tenant, $actor, ['sms']))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && $request['line_items[0][price_data][unit_amount]'] === 2400
        && $request['line_items[0][price_data][recurring][interval]'] === 'month'
        && ! isset($request['line_items[1][price_data][unit_amount]']));
    expect($service->quoteForReview($tenant, $actor, [])['quote_hash'])->toBe($quote['quote_hash'])
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse();
    expect(confirmStandard($tenant)['ok'])->toBeTrue()
        ->and(confirmStandard($tenant)['ok'])->toBeTrue()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue()
        ->and(TenantBillingSubscription::withoutGlobalScopes()->sole()->purchase_key)->toBe('offer.store')
        ->and(TenantBillingReceipt::withoutGlobalScopes()->sole()->subtotal_amount_cents)->toBe(2400)
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->sole()->desired_plan_key)->toBe('store')
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->orderBy('module_key')->pluck('module_key')->all())->toBe($quote['branches']);
    $access = app(\App\Services\Tenancy\TenantModuleAccessResolver::class);
    foreach ($quote['branches'] as $key) {
        expect($access->canAccess($tenant->id, $key))->toBeTrue($key);
    }
    foreach (['field_service', 'reporting', 'campaigns', 'bulk_email_marketing', 'sms'] as $key) {
        expect($access->canAccess($tenant->id, $key))->toBeFalse($key);
    }
    expect(fn () => $service->activateIncludedBranches($tenant, $actor, ['campaigns']))->toThrow(\Illuminate\Validation\ValidationException::class);
    $catalog = app(\App\Services\Tenancy\TenantModuleCatalogService::class);
    expect($catalog->activateModuleForTenant($tenant->id, 'sms', $actor->id)['ok'])->toBeFalse()
        ->and(collect($catalog->tenantStorePayload($tenant->id, 'marketing')['modules'])->pluck('purchase')->filter()->all())->toBe([]);
    expect(confirmStandard($tenant, 'customer.subscription.deleted', 'evt_store_canceled')['ok'])->toBeTrue()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->hasVerifiedPurchase($tenant))->toBeTrue();
});

test('a paid Store needs publication, setup, rehearsal, pilot approval and owner confirmation before taking orders', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    $this->withoutVite();
    [$tenant, $actor] = storeOfferBuyer();
    config()->set([
        'self_service_purchase.store_enabled' => true, 'services.stripe.secret' => 'sk_live_fictional_pilot_only',
        'tenant_payments.setup_enabled' => true, 'tenant_payments.self_service_setup_enabled' => true,
        'tenant_payments.self_service_collection_enabled' => true, 'tenant_payments.stripe_direct_webhooks_verified' => true,
        'managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true, 'managed_website.public_render_enabled' => true,
        'managed_website.commerce_enabled' => true, 'managed_website.commerce_operations_enabled' => true,
        'managed_website.commerce_operations_tenant_ids' => [], 'managed_website.screenshot_enabled' => false,
        'managed_website.order_notifications_enabled' => true, 'managed_website.order_notifications_sender_approved' => true,
        'managed_website.order_notifications_mailer' => 'native_test', 'managed_website.order_notifications_from_address' => 'orders@everbranch.example',
        'managed_website.order_notifications_from_name' => 'Everbranch order updates', 'mail.mailers.native_test' => ['transport' => 'array'],
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com', 'managed_website.stripe_connect_webhook_secret' => 'whsec_fictional_pilot',
        'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => [], 'connect_webhooks_verified' => true,
            'automatic_tax_enabled' => true, 'tax_decision_confirmed' => true],
    ]);
    standardProvider($tenant, [
        'monthly_cents' => 2400, 'livemode' => true,
        'invoice' => ['subtotal' => 2400, 'total' => 2400, 'amount_paid' => 2400, 'livemode' => true],
        'payment' => ['amount_received' => 2400, 'livemode' => true],
    ]);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue()
        ->and(confirmStandard($tenant, changes: ['livemode' => true])['ok'])->toBeTrue();
    Http::fake();
    $launch = app(App\Services\ManagedWebsite\StoreReadiness::class);
    $commerce = app(App\Services\ManagedWebsite\WebsiteCommerceService::class);
    $websites = app(App\Services\ManagedWebsite\ManagedWebsiteService::class);
    $site = $websites->createSite($tenant, $actor);
    expect($launch->forTenant($tenant)['state'])->toBe('Private draft');
    app(App\Services\ManagedWebsite\WebsitePilotService::class)->saveSetup($tenant, $site, [
        'contact_name' => $tenant->name, 'contact_email' => 'pilot@example.test',
    ], $actor);
    $websites->publish($site->fresh(), $actor);
    expect($launch->forTenant($tenant)['state'])->toBe('Website published');
    App\Models\TenantPaymentAccount::query()->create(['tenant_id' => $tenant->id, 'provider_account_id' => 'acct_FictionalPilot',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(App\Services\ManagedWebsite\WebsiteShippingSetupService::class)->saveLocation($site, [
        'name' => 'Pickup', 'street1' => '101 Example St', 'city' => 'Raleigh', 'state' => 'NC', 'zip' => '27601', 'is_default' => 1,
    ], $actor);
    $product = $commerce->saveProduct($site, ['title' => 'Cup', 'status' => 'active', 'product_type' => 'physical',
        'track_inventory' => true, 'inventory_quantity' => 3, 'price' => '12.50']);
    expect($launch->forTenant($tenant)['state'])->toBe('Checkout ready')
        ->and($commerce->checkoutReadiness($tenant)['ready'])->toBeFalse();
    $url = route('managed-website.store-launch', ['tenant' => $tenant->slug]);
    $this->actingAs($actor)->get(route('managed-website.commerce.shipping', ['tenant' => $tenant->slug]))
        ->assertOk()->assertSeeText('Pickup locations')->assertDontSeeText('Carrier services and destinations')
        ->assertDontSeeText('Reviewed package presets')->assertDontSeeText('Review product weights');
    $this->actingAs($actor)->post($url, ['action' => 'review', 'variant_id' => $product->variants()->firstOrFail()->id,
        'quantity' => 1, 'fulfillment' => 'pickup'])->assertRedirect();
    $ticket = ['test_id' => $launch->settings($site)['test']['id']];
    $this->post($url, ['action' => 'place'] + $ticket)->assertRedirect();
    $this->post($url, ['action' => 'fulfill'] + $ticket)->assertRedirect();
    $open = ['action' => 'open', 'confirm_open' => 1] + $ticket;
    $this->post($url, $open)->assertForbidden();
    config()->set('managed_website.commerce_operations_tenant_ids', [$tenant->id]);
    $this->post($url, $open)->assertForbidden();
    config()->set('managed_website.store_sales_enabled', true);
    $this->post($url, ['action' => 'open'] + $ticket)->assertSessionHasErrors('confirm_open');
    $this->post($url, $open)->assertRedirect();
    expect($launch->forTenant($tenant)['state'])->toBe('Accepting orders')
        ->and($commerce->checkoutReadiness($tenant)['ready'])->toBeTrue();
    Http::assertNothingSent();
    $host = 'https://'.$site->subdomain.'.theeverbranch.com';
    $email = 'shopper@example.test';
    $token = Illuminate\Support\Str::random(64);
    Illuminate\Support\Facades\Cache::put('website-shopper-link:'.hash('sha256', $token),
        ['tenant_id' => $tenant->id, 'site_id' => $site->id, 'email' => $email], now()->addMinutes(15));
    $this->post($host.'/account/verify/'.$token)->assertRedirect()->assertSessionHas('website_verification_'.$site->id);
    $customer = App\Models\WebsiteCustomer::query()->forTenant($tenant)->where('email', $email)->firstOrFail();
    $identity = app(App\Services\ManagedWebsite\WebsiteShopperIdentity::class);
    $session = session()->driver();
    expect($identity->checkoutEvidence($session, $site, $customer, $email))->toBe([]);
    $profile = App\Models\MarketingProfile::query()->create(['tenant_id' => $tenant->id, 'first_name' => 'Shopper', 'email' => $email]);
    $link = app(App\Services\Marketing\CustomerCommerceLinkService::class)
        ->link($actor, $tenant->id, $profile, 'website_customer', (string) $customer->id, 'Owner verified this association in person.');
    expect($identity->checkoutEvidence($session, $site, $customer, 'other@example.test'))->toBe([]);
    $other = clone $site;
    $other->tenant_id = $tenant->id + 1;
    expect($identity->checkoutEvidence($session, $other, $customer, $email))->toBe([]);
    $actor->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    expect($identity->checkoutEvidence($session, $site, $customer, $email))->toBe([]);
    $actor->tenants()->updateExistingPivot($tenant->id, ['membership_active' => true]);
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake([...Tests\Support\WebsiteStripeFixture::support(),
        'https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_pilot', 'url' => 'https://checkout.stripe.com/cs_pilot']),
    ]);
    $cart = $commerce->addToCart($commerce->cartFor($site, null), $product->variants()->firstOrFail(), 1);
    $buyer = ['name' => 'Shopper', 'email' => $email, 'fulfillment_method' => 'pickup', 'reviewed_identity' => ['link_id' => 999]];
    $checkout = app(App\Services\ManagedWebsite\WebsiteCheckoutService::class);
    $result = $checkout->begin($cart, $buyer, $host.'/success', $host.'/cart', 'stripe', $session);
    expect(data_get($result['order']->fresh()->service_request, 'reviewed_identity'))->toMatchArray([
        'tenant_id' => $tenant->id, 'site_id' => $site->id, 'customer_id' => $customer->id,
        'profile_id' => $profile->id, 'link_id' => $link->id,
    ])->and(App\Models\CandleCashTransaction::query()->count())->toBe(0);
    $this->post($host.'/account/logout')->assertRedirect()->assertSessionMissing('website_verification_'.$site->id);
    expect($identity->checkoutEvidence(session()->driver(), $site, $customer, $email))->toBe([]);
    $retry = $checkout->begin($cart, $buyer, $host.'/success', $host.'/cart', 'stripe', session()->driver());
    expect($retry['order']->id)->toBe($result['order']->id)
        ->and(data_get($retry['order']->service_request, 'reviewed_identity.link_id'))->toBe($link->id);
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => str_contains($request->body(), 'reviewed_identity'));
    config()->set('commercial.billing_readiness.tenant_payments.tax_decision_confirmed', false);
    expect($launch->forTenant($tenant)['state'])->toBe('Website published')
        ->and($commerce->checkoutReadiness($tenant)['ready'])->toBeFalse();
    $this->post($url, ['action' => 'pause'])->assertRedirect();
    config()->set('commercial.billing_readiness.tenant_payments.tax_decision_confirmed', true);
    expect($launch->forTenant($tenant)['state'])->toBe('Checkout ready')
        ->and($commerce->checkoutReadiness($tenant)['ready'])->toBeFalse();
    expect(fn () => $checkout->begin($cart, $buyer, $host.'/success', $host.'/cart', 'stripe', session()->driver()))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertSentCount(2);
});

test('Store rejects a legacy quote, a changed setup fee and the wrong monthly charge', function (): void {
    [$tenant, $actor] = standardBuyer();
    $service = app(SelfServiceStandardPurchaseService::class);
    $standard = $service->quote($tenant, $actor, ['managed_website']);
    TenantAccessProfile::query()->where('tenant_id', $tenant->id)->update(['metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    config()->set('self_service_purchase.store_enabled', true);
    standardProvider($tenant);
    expect(fn () => $service->checkout($tenant, $actor, [], ['terms_accepted' => true, 'quote_hash' => $standard['quote_hash']]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    Http::assertNothingSent();
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue()
        ->and(confirmStandard($tenant)['ok'])->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse();
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $mapping['self_service_purchase']['quote']['setup_cents'] = 49900;
    $override->forceFill(['billing_mapping' => $mapping])->save();
    expect(fn () => $service->quoteForReview($tenant, $actor, []))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('an inactive owner membership cannot quote or resume a pending purchase', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $original = standardIntent($tenant);
    $actor->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake();
    $service = app(SelfServiceStandardPurchaseService::class);
    expect(fn () => $service->quote($tenant, $actor, ['managed_website']))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $service->checkout($tenant, $actor, ['managed_website'], ['terms_accepted' => true, 'quote_hash' => $original['quote']['quote_hash']]))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(standardIntent($tenant)['id'])->toBe($original['id'])
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
    Http::assertNothingSent();
});

test('standard checkout is server priced and repeat attempts keep one durable purchase', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request['line_items[0][price_data][unit_amount]'] === 49900 && $request['line_items[1][price_data][unit_amount]'] === 29900 && $request['automatic_tax[enabled]'] === 'true');
    standardProvider($tenant, ['session' => ['status' => 'open', 'payment_status' => 'unpaid', 'subscription' => null, 'invoice' => null]]);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    expect(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1)
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->count())->toBe(0);
});

test('only signed and authoritative provider payment confirms access once', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    expect(app(StripeWebhookIngestService::class)->ingest('{}', 'invalid')['status_code'])->toBe(400);
    expect(confirmStandard($tenant)['ok'])->toBeTrue();
    expect(confirmStandard($tenant)['message'])->toBe('duplicate');
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('module_key', 'managed_website')->value('enabled_status'))->toBe('enabled')
        ->and(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(1);
    expect(TenantAccessProfile::query()->where('tenant_id', $tenant->id)->first()->metadata['self_service_registration'])->toBeTrue();
});

test('mismatched account environment or unpaid evidence never grants access', function (array $providerChanges, array $eventChanges): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    standardProvider($tenant, $providerChanges);
    expect(confirmStandard($tenant, changes: $eventChanges)['ok'])->toBeFalse();
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->count())->toBe(0);
})->with([
    [['account' => 'acct_other'], []],
    [[], ['livemode' => true]],
    [[], ['account' => 'acct_connected']],
    [['invoice' => ['paid_out_of_band' => true]], []],
    [['payment' => ['status' => 'processing']], []],
    [['session' => ['amount_subtotal' => 1]], []],
]);

test('payment lifecycle preserves historical purchase but stops new publishing after cancellation', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    standardProvider($tenant, ['subscription_status' => 'canceled']);
    expect(confirmStandard($tenant, 'customer.subscription.deleted', 'evt_cancel')['ok'])->toBeTrue();
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->hasVerifiedPurchase($tenant))->toBeTrue();
});

test('renewal refreshes paid coverage without duplicating the setup or receipt', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    TenantBillingSubscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->update(['current_period_ends_at' => now()->subMinute()]);
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse();
    standardProvider($tenant, ['latest_invoice' => 'in_renewal']);
    expect(confirmStandard($tenant, 'invoice.paid', 'evt_renewal')['ok'])->toBeTrue();
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue()
        ->and(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(1);
});

test('renewal refunds and disputes without copied metadata promptly suspend new paid access', function (string $type, array $chargeChanges): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    standardProvider($tenant, ['latest_invoice' => 'in_renewal']);
    confirmStandard($tenant, 'invoice.paid', 'evt_paid_renewal', ['data' => ['object' => ['id' => 'in_renewal', 'object' => 'invoice', 'subscription' => 'sub_standard', 'customer' => 'cus_standard']]]);
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue();

    standardProvider($tenant, ['latest_invoice' => 'in_renewal', 'renewal_charge' => $chargeChanges]);
    $object = $type === 'charge.refunded'
        ? ['id' => 'ch_renewal', 'object' => 'charge', 'invoice' => 'in_renewal', 'payment_intent' => 'pi_renewal', 'customer' => 'cus_standard']
        : ['id' => 'dp_renewal', 'object' => 'dispute', 'charge' => 'ch_renewal', 'payment_intent' => 'pi_renewal'];
    expect(confirmStandard($tenant, $type, 'evt_renewal_reversed', ['data' => ['object' => $object]])['ok'])->toBeTrue()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->hasVerifiedPurchase($tenant))->toBeTrue()
        ->and(standardIntent($tenant)['status'])->toBe('suspended')
        ->and(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(1);
    Http::assertNotSent(fn ($request): bool => $request->method() !== 'GET');
})->with([
    ['charge.refunded', ['amount_refunded' => 29900]],
    ['charge.dispute.created', ['disputed' => true]],
]);

test('renewal charge routing cannot cross the authenticated customer and subscription relationship', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    $other = Tenant::query()->create(['name' => 'Unrelated Customer', 'slug' => 'unrelated-renewal']);
    $otherIntent = [...standardIntent($tenant), 'id' => 'unrelated-purchase', 'subscription_id' => 'sub_other', 'customer_id' => 'cus_other'];
    TenantCommercialOverride::withoutGlobalScopes()->create(['tenant_id' => $other->id, 'billing_mapping' => ['self_service_purchase' => $otherIntent]]);
    standardProvider($tenant, ['renewal_invoice' => ['subscription' => 'sub_other']]);
    $result = confirmStandard($tenant, 'charge.refunded', 'evt_mismatched_renewal', ['data' => ['object' => [
        'id' => 'ch_renewal', 'object' => 'charge', 'invoice' => 'in_renewal', 'payment_intent' => 'pi_renewal', 'customer' => 'cus_standard',
    ]]]);
    expect($result['ok'])->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue()
        ->and(standardIntent($other))->toBe($otherIntent)
        ->and(StripeWebhookEvent::query()->where('event_id', 'evt_mismatched_renewal')->exists())->toBeFalse();
    Http::assertNotSent(fn ($request): bool => $request->method() !== 'GET');
});

test('renewal charge lookup never uses connected events or the wrong platform account', function (string $mismatch): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    standardProvider($tenant, $mismatch === 'account' ? ['account' => 'acct_other'] : []);
    $changes = ['data' => ['object' => ['id' => 'ch_renewal', 'object' => 'charge', 'invoice' => 'in_renewal', 'customer' => 'cus_standard', 'payment_intent' => 'pi_renewal']]];
    if ($mismatch === 'connected') {
        $changes['account'] = 'acct_connected';
    } elseif ($mismatch === 'mode') {
        $changes['livemode'] = true;
    }
    confirmStandard($tenant, 'charge.refunded', 'evt_untrusted_renewal', $changes);
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue();
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/v1/charges/'));
})->with(['account', 'connected', 'mode']);

test('paid owners add included branches without a second checkout', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    Http::preventStrayRequests();
    $keys = app(SelfServiceStandardPurchaseService::class)->activateIncludedBranches($tenant, $actor, ['field_service']);
    expect($keys)->toContain('field_service', 'customers')
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('module_key', 'field_service')->value('enabled_status'))->toBe('enabled')
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
});

test('verified upgrade preserves independent module denials while granting the other paid branches', function (): void {
    [$tenant, $actor] = standardBuyer();
    \App\Models\TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website', 'enabled_override' => false, 'setup_status' => 'blocked']);
    TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => 'customers', 'enabled_status' => 'disabled', 'availability_status' => 'disabled', 'entitlement_source' => 'landlord_console']);
    standardProvider($tenant);
    startStandard($tenant, $actor, ['managed_website', 'field_service', 'customers']);
    expect(confirmStandard($tenant)['ok'])->toBeTrue()->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue();
    expect(\App\Models\TenantModuleState::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_key', 'managed_website')->value('enabled_override'))->toBeFalse()
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_key', 'customers')->value('enabled_status'))->toBe('disabled')
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_key', 'field_service')->value('enabled_status'))->toBe('enabled');
    app(SelfServiceStandardPurchaseService::class)->activateIncludedBranches($tenant, $actor, ['customers']);
    expect(confirmStandard($tenant)['ok'])->toBeTrue();
    expect(TenantModuleEntitlement::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_key', 'customers')->value('enabled_status'))->toBe('disabled');
    expect(\App\Models\TenantModuleState::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_key', 'managed_website')->value('enabled_override'))->toBeFalse()
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

test('legacy accounts retain their existing agreement and mapping', function (): void {
    [$tenant, $actor] = standardBuyer();
    TenantAccessProfile::query()->where('tenant_id', $tenant->id)->update(['metadata' => []]);
    TenantCommercialOverride::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'billing_mapping' => ['stripe' => ['customer_reference' => 'cus_legacy']]]);
    standardProvider($tenant);
    expect(fn () => startStandard($tenant, $actor))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first()->billing_mapping)->toBe(['stripe' => ['customer_reference' => 'cus_legacy']]);
});

test('a provider confirmed expired unpaid checkout can be replaced without accepting a late old event', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $old = standardIntent($tenant);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function ($request) use ($tenant, $old) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => 'acct_standard', 'charges_enabled' => true]);
        }
        if ($path === '/v1/tax/settings') {
            return Http::response(['status' => 'active']);
        }
        if ($path === '/v1/checkout/sessions/cs_standard') {
            return Http::response([...standardSession($old, false), 'status' => 'expired']);
        }
        if ($path === '/v1/checkout/sessions' && $request->method() === 'POST') {
            return Http::response([...standardSession(standardIntent($tenant), false), 'id' => 'cs_replacement']);
        }

        return Http::response([], 404);
    });
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    $current = standardIntent($tenant);
    expect($current['id'])->not->toBe($old['id'])
        ->and($current['session_id'])->toBe('cs_replacement')
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->whereKey($old['fulfillment_id'])->value('status'))->toBe('expired');
    $late = confirmStandard($tenant, changes: ['data' => ['object' => standardSession($old)]]);
    expect($late['ok'])->toBeFalse()
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeFalse();
});

test('unknown provider outcomes retain the original attempt and recover the same idempotency key', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    Http::swap(new \Illuminate\Http\Client\Factory);
    $keys = [];
    $attempts = 0;
    Http::fake(function ($request) use ($tenant, &$keys, &$attempts) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => 'acct_standard', 'charges_enabled' => true]);
        }
        if ($path === '/v1/tax/settings') {
            return Http::response(['status' => 'active']);
        }
        if ($path === '/v1/checkout/sessions') {
            $keys[] = $request->header('Idempotency-Key')[0];
            if (++$attempts === 1) {
                throw new \RuntimeException('Lost provider response');
            }

            return Http::response(standardSession(standardIntent($tenant), false));
        }

        return Http::response([], 404);
    });
    expect(startStandard($tenant, $actor)['ok'])->toBeFalse();
    $id = standardIntent($tenant)['id'];
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue();
    expect(standardIntent($tenant)['id'])->toBe($id)
        ->and(count(array_unique($keys)))->toBe(1)
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
});

test('retained signed receipts retry after transient provider verification failure', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    standardProvider($tenant, ['account' => 'acct_other']);
    expect(confirmStandard($tenant)['ok'])->toBeFalse();
    expect(StripeWebhookEvent::query()->where('event_id', 'evt_standard')->value('status'))->toBe('received_self_service');
    standardProvider($tenant);
    $this->artisan('billing:reconcile-self-service')->assertSuccessful();
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue();
});

test('public included branches remain selectable without activating hidden prerequisites', function (): void {
    [$tenant, $actor] = standardBuyer();
    $service = app(SelfServiceStandardPurchaseService::class);
    foreach (app(\App\Services\Tenancy\TenantModuleCatalogService::class)->publicCatalogPayload()['modules'] as $module) {
        $quote = $service->quote($tenant, $actor, [$module['key']]);
        expect($quote['branches'])->toContain($module['key']);
    }
    expect($service->quote($tenant, $actor, ['documents'])['branches'])->not->toContain('uploads');
    expect(fn () => $service->quote($tenant, $actor, ['uploads']))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('the scheduled recovery refreshes an expired paid period from original signed evidence', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    TenantBillingSubscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->update(['current_period_ends_at' => now()->subMinute()]);
    standardProvider($tenant, ['latest_invoice' => 'in_renewal']);
    $this->artisan('billing:reconcile-self-service')->assertSuccessful();
    expect(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue()
        ->and(StripeWebhookEvent::query()->count())->toBe(1)
        ->and(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
});

test('pending checkout keeps its accepted price and terms when the public offer changes', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $original = standardIntent($tenant);
    config()->set('module_catalog.offers.standard.setup_cents', 59900);
    config()->set('module_catalog.offers.standard.monthly_cents', 39900);
    config()->set('module_catalog.offers.standard.version', 'new-offer');
    config()->set('self_service_purchase.terms_version', 'new-terms');
    $service = app(SelfServiceStandardPurchaseService::class);
    $review = $service->quoteForReview($tenant, $actor, ['field_service']);
    expect($review)->toBe($original['quote'])
        ->and($review['subtotal_cents'])->toBe(79800);
    standardProvider($tenant, ['session' => ['status' => 'open', 'payment_status' => 'unpaid', 'subscription' => null, 'invoice' => null]]);
    $result = $service->checkout($tenant, $actor, $review['branches'], ['terms_accepted' => true, 'quote_hash' => $review['quote_hash']]);
    expect($result['ok'])->toBeTrue()
        ->and(standardIntent($tenant)['id'])->toBe($original['id']);
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
});

test('pending checkout cannot be rebound to another owner or changed branch choices', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $quote = standardIntent($tenant)['quote'];
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $other->tenants()->attach($tenant->id, ['role' => 'owner']);
    $service = app(SelfServiceStandardPurchaseService::class);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake();
    expect(fn () => $service->quoteForReview($tenant, $other, ['managed_website']))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $service->checkout($tenant, $actor, ['field_service'], ['terms_accepted' => true, 'quote_hash' => $quote['quote_hash']]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1);
    Http::assertNothingSent();
});

test('JSON object key ordering preserves the exact frozen pending checkout without replacing its intent', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $original = standardIntent($tenant);
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $mapping['self_service_purchase']['quote'] = array_reverse($original['quote'], true);
    $override->forceFill(['billing_mapping' => $mapping])->save();
    // MySQL's native JSON storage reorders object members independently too.
    $persisted = standardIntent($tenant);
    $service = app(SelfServiceStandardPurchaseService::class);
    expect(array_keys($persisted['quote']))->not->toBe(array_keys($service->quote($tenant, $actor, ['managed_website'])));
    $review = $service->quoteForReview($tenant, $actor, ['managed_website']);
    expect($review['quote_hash'])->toBe($original['quote']['quote_hash'])->and($review['subtotal_cents'])->toBe(79800);
    standardProvider($tenant, ['session' => ['status' => 'open', 'payment_status' => 'unpaid', 'subscription' => null, 'invoice' => null]]);
    expect($service->checkout($tenant, $actor, ['managed_website'], ['terms_accepted' => true, 'quote_hash' => $review['quote_hash']])['ok'])->toBeTrue()
        ->and(standardIntent($tenant)['id'])->toBe($original['id']);
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
});

test('a versionless original quote resumes after JSON ordering changes without rewriting its accepted hash', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $quote = $mapping['self_service_purchase']['quote'];
    $legacy = [];
    foreach (['tenant_id', 'actor_id', 'offer_version', 'terms_version', 'currency', 'setup_cents', 'monthly_cents', 'branches', 'usage_note', 'subtotal_cents'] as $key) {
        $legacy[$key] = $quote[$key];
    }
    $legacy['quote_hash'] = hash('sha256', json_encode($legacy, JSON_THROW_ON_ERROR));
    $mapping['self_service_purchase']['quote'] = array_reverse($legacy, true);
    $override->forceFill(['billing_mapping' => $mapping])->save();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake();
    $review = app(SelfServiceStandardPurchaseService::class)->quoteForReview($tenant, $actor, []);
    expect($review['quote_hash'])->toBe($legacy['quote_hash'])->and($review['subtotal_cents'])->toBe(79800)
        ->and(standardIntent($tenant)['id'])->toBe($mapping['self_service_purchase']['id']);
    Http::assertNothingSent();
});

test('frozen quotes reject altered types shape list order and unknown hash versions before provider calls', function (string $change): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor, ['managed_website', 'field_service']);
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $quote = &$mapping['self_service_purchase']['quote'];
    match ($change) {
        'type' => $quote['setup_cents'] = (string) $quote['setup_cents'],
        'extra' => $quote['injected'] = true,
        'missing' => $quote = array_diff_key($quote, ['usage_note' => true]),
        'version' => $quote['quote_hash_version'] = 99,
        'list_order' => $quote['branches'] = array_reverse($quote['branches']),
        'currency' => $quote['currency'] = 'eur',
        'terms' => $quote['terms_version'] = 'other',
    };
    $override->forceFill(['billing_mapping' => $mapping])->save();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake();
    expect(fn () => app(SelfServiceStandardPurchaseService::class)->quoteForReview($tenant, $actor, []))->toThrow(\Illuminate\Validation\ValidationException::class);
    Http::assertNothingSent();
})->with(['type', 'extra', 'missing', 'version', 'list_order', 'currency', 'terms']);

test('native MySQL JSON reorders and safely replays both supported frozen quote versions', function (bool $legacy): void {
    if (\Illuminate\Support\Facades\DB::getDriverName() !== 'mysql') {
        if (getenv('SELF_SERVICE_DISPOSABLE_MYSQL') === '1') {
            $this->fail('The protected native JSON acceptance job requires actual MySQL.');
        }
        $this->markTestSkipped('Native MySQL JSON proof runs in the protected disposable concurrency job.');
    }
    abort_unless(getenv('SELF_SERVICE_DISPOSABLE_MYSQL') === '1' && app()->environment('testing')
        && \Illuminate\Support\Facades\DB::connection()->getConfig('host') === '127.0.0.1'
        && \Illuminate\Support\Facades\DB::connection()->getDatabaseName() === 'everbranch_ci', 403);
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    $service = app(SelfServiceStandardPurchaseService::class);
    $source = $service->quote($tenant, $actor, ['managed_website']);
    if ($legacy) {
        unset($source['quote_hash'], $source['quote_hash_version']);
        $source['quote_hash'] = hash('sha256', json_encode($source, JSON_THROW_ON_ERROR));
    }
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $id = $mapping['self_service_purchase']['id'];
    $mapping['self_service_purchase']['quote'] = $source;
    $override->forceFill(['billing_mapping' => $mapping])->save();
    $stored = standardIntent($tenant)['quote'];
    expect(array_keys($stored))->not->toBe(array_keys($source));
    expect(\Illuminate\Support\Facades\DB::selectOne('SELECT JSON_TYPE(billing_mapping) AS native_type FROM tenant_commercial_overrides WHERE id = ?', [$override->id])->native_type)->toBe('OBJECT');
    expect(\Illuminate\Support\Facades\DB::selectOne("SELECT DATA_TYPE AS native_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_commercial_overrides' AND COLUMN_NAME = 'billing_mapping'")->native_type)->toBe('json');
    expect($service->quoteForReview($tenant, $actor, [])['quote_hash'])->toBe($source['quote_hash']);
    standardProvider($tenant, ['session' => ['status' => 'open', 'payment_status' => 'unpaid', 'subscription' => null, 'invoice' => null]]);
    expect($service->checkout($tenant, $actor, ['managed_website'], ['terms_accepted' => true, 'quote_hash' => $source['quote_hash']])['ok'])->toBeTrue()
        ->and(standardIntent($tenant)['id'])->toBe($id);
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
})->with([false, true]);

function standardPortalProvider(array $changes = []): void
{
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function ($request) use ($changes) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => $changes['account'] ?? 'acct_standard']);
        }
        if ($path === '/v1/billing_portal/sessions') {
            return Http::response([
                'id' => 'bps_standard', 'object' => 'billing_portal.session', 'livemode' => false,
                'customer' => 'cus_standard', 'url' => 'https://billing.stripe.com/p/session/standard', ...($changes['session'] ?? []),
            ]);
        }

        return Http::response([], 404);
    });
}

test('Store refuses to start checkout when the provider cannot honor billing controls', function (array $portal): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    config()->set(['self_service_purchase.store_enabled' => true, 'services.stripe.secret' => 'sk_live_fictional_only']);
    standardProvider($tenant, ['livemode' => true, 'portal' => $portal]);
    expect(startStandard($tenant, $actor)['ok'])->toBeFalse();
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
})->with([
    'unrelated' => [['id' => 'bpc_Other']],
    'archived' => [['active' => false]],
    'test configuration' => [['livemode' => false]],
    'account default' => [['is_default' => true]],
    'no invoices' => [['features' => ['invoice_history' => ['enabled' => false]]]],
    'no card updates' => [['features' => ['payment_method_update' => ['enabled' => false]]]],
    'no cancellation' => [['features' => ['subscription_cancel' => ['enabled' => false]]]],
    'immediate cancellation' => [['features' => ['subscription_cancel' => ['mode' => 'immediately']]]],
    'plan changes' => [['features' => ['subscription_update' => ['enabled' => true]]]],
]);

test('Store requires its dedicated billing portal before purchase and checks it again on return', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00 UTC'));
    [$tenant, $actor] = storeOfferBuyer();
    $service = app(SelfServiceStandardPurchaseService::class);
    config()->set('self_service_purchase.store_enabled', true);
    foreach (['', 'cus_other', 'bpc_invalid?'] as $invalid) {
        config()->set('self_service_purchase.store_portal_configuration', $invalid);
        expect($service->readiness('store')['ready'])->toBeFalse()
            ->and($service->readiness('standard')['ready'])->toBeTrue();
    }
    config()->set('self_service_purchase.store_portal_configuration', 'bpc_StoreFixture');
    standardProvider($tenant, [
        'monthly_cents' => 2400, 'invoice' => ['subtotal' => 2400, 'total' => 2400, 'amount_paid' => 2400],
        'payment' => ['amount_received' => 2400],
    ]);
    expect(startStandard($tenant, $actor)['ok'])->toBeTrue()
        ->and(confirmStandard($tenant)['ok'])->toBeTrue();
    config()->set('self_service_purchase.store_enabled', false);
    standardPortalProvider(['session' => ['configuration' => 'bpc_StoreFixture']]);
    expect($service->createBillingPortal($tenant, $actor)['ok'])->toBeTrue();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && $request['configuration'] === 'bpc_StoreFixture' && $request['customer'] === 'cus_standard');
    foreach ([['configuration' => 'bpc_Other'], [], ['configuration' => 'bpc_StoreFixture', 'livemode' => null]] as $session) {
        standardPortalProvider(['session' => $session]);
        expect($service->createBillingPortal($tenant, $actor)['ok'])->toBeFalse();
    }
    standardPortalProvider();
    config()->set('self_service_purchase.store_portal_configuration', '');
    expect($service->createBillingPortal($tenant, $actor)['ok'])->toBeFalse();
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
});

test('the original owner opens platform billing controls when new purchases are paused', function (): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    config()->set('self_service_purchase.enabled', false);
    config()->set('self_service_purchase.webhook_verified', false);
    config()->set('tenancy.landlord.primary_host', 'app.theeverbranch.com');
    $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $mapping = $override->billing_mapping;
    $mapping['stripe']['customer_reference'] = 'cus_unrelated_legacy';
    $override->update(['billing_mapping' => $mapping]);
    standardPortalProvider();
    $service = app(SelfServiceStandardPurchaseService::class);
    expect($service->createBillingPortal($tenant, $actor)['ok'])->toBeTrue();
    expect($service->createBillingPortal($tenant, $actor)['ok'])->toBeTrue();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/billing_portal/sessions')
        && $request['customer'] === 'cus_standard' && ! isset($request['configuration'])
        && $request['return_url'] === 'https://app.theeverbranch.com/workspace/purchase?tenant=northline-works');
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST' && ! str_contains($request->url(), '/billing_portal/sessions'));
    expect(TenantBillingFulfillment::withoutGlobalScopes()->count())->toBe(1)
        ->and(app(SelfServicePurchaseEligibility::class)->paidForTenant($tenant))->toBeTrue();
});

test('portal access requires a verified historical purchase and its original owner', function (): void {
    [$tenant, $actor] = standardBuyer();
    Http::fake();
    $service = app(SelfServiceStandardPurchaseService::class);
    expect(fn () => $service->createBillingPortal($tenant, $actor))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $other->tenants()->attach($tenant->id, ['role' => 'owner']);
    standardPortalProvider();
    expect(fn () => $service->createBillingPortal($tenant, $other))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
});

test('portal refuses customer injection and mismatched platform accounts', function (string $change): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    if ($change === 'customer') {
        $override = TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
        $mapping = $override->billing_mapping;
        $mapping['self_service_purchase']['customer_id'] = 'cus_injected';
        $override->update(['billing_mapping' => $mapping]);
    } elseif ($change === 'configuration') {
        config()->set('services.stripe.account_id', 'acct_other');
    }
    standardPortalProvider($change === 'provider' ? ['account' => 'acct_other'] : []);
    expect(app(SelfServiceStandardPurchaseService::class)->createBillingPortal($tenant, $actor)['ok'])->toBeFalse();
    Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
})->with(['customer', 'configuration', 'provider']);

test('portal only accepts the original customer and secure Stripe hosted URLs', function (array $sessionChanges): void {
    [$tenant, $actor] = standardBuyer();
    standardProvider($tenant);
    startStandard($tenant, $actor);
    confirmStandard($tenant);
    standardPortalProvider(['session' => $sessionChanges]);
    expect(app(SelfServiceStandardPurchaseService::class)->createBillingPortal($tenant, $actor)['ok'])->toBeFalse();
})->with([
    [['url' => 'https://billing.stripe.com.attacker.test/session']],
    [['url' => 'http://billing.stripe.com/session']],
    [['url' => 'https://attacker@billing.stripe.com/session']],
    [['url' => 'https://billing.stripe.com:9999/session']],
    [['customer' => 'cus_other']],
    [['livemode' => true]],
]);
