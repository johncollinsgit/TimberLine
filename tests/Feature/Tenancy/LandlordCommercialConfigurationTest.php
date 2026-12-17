<?php

use App\Models\LandlordCatalogEntry;
use App\Models\LandlordOperatorAction;
use App\Models\Tenant;
use App\Models\TenantAccessAddon;
use App\Models\TenantAccessProfile;
use App\Models\TenantCommercialOverride;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\Tenancy\LandlordCommercialConfigService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

function commercialLandlordHost(): string
{
    $host = parse_url(route('landlord.commercial.index'), PHP_URL_HOST);

    return is_string($host) && $host !== '' ? strtolower($host) : 'app.theeverbranch.com';
}

beforeEach(function (): void {
    $host = commercialLandlordHost();
    config()->set('tenancy.landlord.primary_host', $host);
    config()->set('tenancy.landlord.hosts', [$host]);
    config()->set('tenancy.landlord.operator_roles', ['admin']);
    config()->set('tenancy.landlord.operator_emails', []);
});

test('landlord commercial page is host-locked and available to landlord operators', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('Tenant Management')
        ->assertSeeText('Activity analytics')
        ->assertSeeText('Tenant table')
        ->assertSeeText('Commercial configuration controls')
        ->assertSeeText('Commercial Revenue Configuration')
        ->assertSeeText('Plans & pricing')
        ->assertSeeText('Monthly price (USD)')
        ->assertSeeText('Modules are grouped by top-level classification')
        ->assertSeeText('Shared Core Modules')
        ->assertSeeText('Integration Layer Modules')
        ->assertSee('moduleCategoryTab')
        ->assertSee('activeSection')
        ->assertSee('setSection')
        ->assertSee('data-legacy-commercial-controls', false)
        ->assertSee('<summary', false)
        ->assertDontSee('<details open', false);
});

test('landlord commercial actions can assign plans and tenant overrides', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Acme',
        'slug' => 'acme',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
            'plan_key' => 'growth',
            'operating_mode' => 'shopify',
        ])
        ->assertRedirect();

    expect(TenantAccessProfile::query()->where('tenant_id', $tenant->id)->value('plan_key'))->toBe('growth');
    expect(LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_plan_assignment_update')
        ->exists())->toBeTrue();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/override", [
            'template_key' => 'generic',
            'store_channel_allowance' => 2,
            'display_labels_json' => '{"rewards":"Rewards","birthdays":"Lifecycle"}',
        ])
        ->assertRedirect();

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) $override?->template_key)->toBe('generic')
        ->and((int) ($override?->store_channel_allowance ?? 0))->toBe(2)
        ->and((string) data_get($override?->display_labels ?? [], 'rewards'))->toBe('Rewards');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/modules/rewards", [
            'enabled_override' => 'enabled',
            'setup_status' => 'configured',
        ])
        ->assertRedirect();

    expect(TenantModuleState::query()
        ->where('tenant_id', $tenant->id)
        ->where('module_key', 'rewards')
        ->value('enabled_override'))->toBeTrue();
    expect(LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_module_state_update')
        ->where('target_type', 'tenant_module_state')
        ->exists())->toBeTrue();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/addons/sms", [
            'enabled' => true,
        ])
        ->assertRedirect();

    expect(TenantAccessAddon::query()
        ->where('tenant_id', $tenant->id)
        ->where('addon_key', 'sms')
        ->value('enabled'))->toBeTrue();
    expect(LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_addon_entitlement_update')
        ->where('target_type', 'tenant_access_addon')
        ->exists())->toBeTrue();
});

test('editing a self-service tenant preserves enrollment, owner, terms and the trial clock', function (bool $store): void {
    Http::preventStrayRequests();
    $tenant = Tenant::query()->create(['name' => 'Sample Studio', 'slug' => 'sample-studio']);
    $operator = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $owner = User::factory()->create();
    $owner->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    $metadata = ['self_service_registration' => true, 'self_service_owner_id' => $owner->id,
        'self_service_trial' => ['started_at' => now()->subDays(3)->toIso8601String(), 'owner_user_id' => $owner->id],
        'account_mode' => 'production', ...($store ? ['self_service_offer' => 'store'] : [])];
    $profile = TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'source' => 'self_serve_first_login', 'metadata' => $metadata]);
    $url = 'http://'.commercialLandlordHost().'/landlord/tenants/'.$tenant->id;
    $this->actingAs($operator)->patch($url, ['name' => 'Updated Studio', 'tenant_type' => 'direct',
        'role' => 'member', 'status' => 'active', 'primary_contact_email' => 'contact@example.test'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($tenant->fresh()->name)->toBe('Updated Studio')
        ->and($owner->tenants()->firstOrFail()->pivot->role)->toBe('owner')
        ->and($profile->refresh()->source)->toBe('self_serve_first_login')
        ->and($profile->metadata['admin']['primary_contact_email'])->toBe('contact@example.test')
        ->and(collect($profile->metadata)->except('admin')->all())->toEqual($metadata);
    $this->post($url.'/commercial/plan', ['plan_key' => 'growth', 'operating_mode' => 'direct'])
        ->assertSessionHasErrors('plan_key');
    $this->post($url.'/type', ['tenant_type' => 'shopify'])->assertSessionHasErrors('plan_key');
    expect($profile->refresh()->plan_key)->toBe('base')
        ->and($profile->operating_mode)->toBe('direct')
        ->and(collect($profile->metadata)->except('admin')->all())->toEqual($metadata);
    $this->post($url.'/role', ['role' => 'manager'])->assertRedirect()->assertSessionHasNoErrors();
    expect($owner->tenants()->firstOrFail()->pivot->role)->toBe('manager')
        ->and(collect($profile->refresh()->metadata)->except('admin')->all())->toEqual($metadata);
    Http::assertNothingSent();
})->with(['Store' => true, 'legacy Standard without a named offer' => false]);

test('commercial overrides cannot forge or erase a self-service checkout or its history', function (): void {
    Http::preventStrayRequests();
    $tenant = Tenant::query()->create(['name' => 'Sample Shop', 'slug' => 'sample-shop']);
    $operator = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $url = 'http://'.commercialLandlordHost().'/landlord/tenants/'.$tenant->id.'/commercial/override';
    $evidence = ['self_service_purchase' => ['status' => 'paid', 'quote' => ['monthly_cents' => 2400, 'offer_key' => 'store']],
        'self_service_purchase_history' => ['old' => ['status' => 'expired']]];
    $this->actingAs($operator)->post($url, ['billing_mapping_json' => json_encode($evidence)])->assertSessionHasErrors('billing_mapping_json');
    expect(TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->exists())->toBeFalse();
    $override = TenantCommercialOverride::query()->create(['tenant_id' => $tenant->id, 'billing_mapping' => $evidence]);
    $this->post($url, ['display_labels_json' => '{"rewards":"Club"}'])->assertRedirect()->assertSessionHasNoErrors();
    expect($override->refresh()->billing_mapping)->toEqual($evidence)->and($override->display_labels['rewards'])->toBe('Club');
    $mapping = $evidence + ['stripe' => ['customer_reference' => 'fictional']];
    $this->post($url, ['billing_mapping_json' => json_encode($mapping)])->assertRedirect()->assertSessionHasNoErrors();
    foreach (array_keys($evidence) as $key) {
        $this->post($url, ['billing_mapping_json' => json_encode([$key => []])])->assertSessionHasErrors('billing_mapping_json');
    }
    expect($override->refresh()->billing_mapping)->toEqual($mapping);
    Http::assertNothingSent();
});

test('landlord commercial service records tenant module entitlement billing overrides in the audit log', function (): void {
    $tenant = Tenant::query()->create([
        'name' => 'Entitlement Tenant',
        'slug' => 'entitlement-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $entitlement = app(LandlordCommercialConfigService::class)->setTenantModuleEntitlement(
        tenantId: (int) $tenant->id,
        moduleKey: 'sms',
        input: [
            'availability_status' => 'available',
            'enabled_status' => 'enabled',
            'billing_status' => 'add_on_comped',
            'price_override_cents' => 0,
            'currency' => 'USD',
            'entitlement_source' => 'override',
            'price_source' => 'manual',
            'notes' => 'Comped during rollout',
            'metadata' => ['reason' => 'beta_support'],
        ],
        actorId: (int) $user->id
    );

    expect($entitlement)->toBeInstanceOf(TenantModuleEntitlement::class)
        ->and((string) $entitlement->module_key)->toBe('sms')
        ->and((string) $entitlement->billing_status)->toBe('add_on_comped');

    $audit = LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_module_entitlement_update')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and((string) $audit?->target_type)->toBe('tenant_module_entitlement')
        ->and((int) ($audit?->actor_user_id ?? 0))->toBe((int) $user->id)
        ->and((string) data_get($audit?->after_state, 'billing_status'))->toBe('add_on_comped')
        ->and((int) data_get($audit?->result, 'billing_impact.price_override_cents'))->toBe(0)
        ->and((bool) data_get($audit?->result, 'billing_impact.may_require_billing_sync'))->toBeTrue();
});

test('landlord commercial page updates tenant module entitlement rows from the current panel flow', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'CRUD Entitlement Tenant',
        'slug' => 'crud-entitlement-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/entitlements/sms", [
            'availability_status' => 'available',
            'enabled_status' => 'enabled',
            'billing_status' => 'pending_billing',
            'price_override_cents' => 2500,
            'notes' => 'Temporary launch price',
        ])
        ->assertRedirect();

    $entitlement = TenantModuleEntitlement::query()
        ->where('tenant_id', $tenant->id)
        ->where('module_key', 'sms')
        ->first();

    expect($entitlement)->not->toBeNull()
        ->and((string) $entitlement?->availability_status)->toBe('available')
        ->and((string) $entitlement?->enabled_status)->toBe('enabled')
        ->and((string) $entitlement?->billing_status)->toBe('pending_billing')
        ->and((int) ($entitlement?->price_override_cents ?? 0))->toBe(2500)
        ->and((string) ($entitlement?->notes ?? ''))->toBe('Temporary launch price');

    expect(LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_module_entitlement_update')
        ->where('target_type', 'tenant_module_entitlement')
        ->exists())->toBeTrue();
});

test('landlord commercial entitlement mutations are forbidden to non landlord operators', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Forbidden Landlord Mutation Tenant',
        'slug' => 'forbidden-landlord-mutation-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'marketing_manager',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/entitlements/sms", [
            'availability_status' => 'available',
            'enabled_status' => 'enabled',
        ])
        ->assertForbidden();

    expect(TenantModuleEntitlement::query()
        ->where('tenant_id', $tenant->id)
        ->where('module_key', 'sms')
        ->exists())->toBeFalse();
});

test('landlord commercial entitlement validation blocks invalid state transitions', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Invalid Transition Tenant',
        'slug' => 'invalid-transition-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->from("http://{$host}/landlord/commercial")
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/entitlements/sms", [
            'availability_status' => 'unavailable',
            'enabled_status' => 'enabled',
            'billing_status' => 'included_in_plan',
        ])
        ->assertSessionHasErrors('enabled_status');

    expect(TenantModuleEntitlement::query()
        ->where('tenant_id', $tenant->id)
        ->where('module_key', 'sms')
        ->exists())->toBeFalse();
});

test('landlord commercial override updates are audited with before and after payloads', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Override Audit Tenant',
        'slug' => 'override-audit-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'template_key' => 'generic',
        'display_labels' => ['rewards' => 'Rewards'],
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/override", [
            'template_key' => 'law',
            'display_labels_json' => '{"rewards":"Case Credits"}',
        ])
        ->assertRedirect();

    $audit = LandlordOperatorAction::query()
        ->where('tenant_id', $tenant->id)
        ->where('action_type', 'tenant_commercial_override_update')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and((string) data_get($audit?->before_state, 'template_key'))->toBe('generic')
        ->and((string) data_get($audit?->after_state, 'template_key'))->toBe('law')
        ->and((string) data_get($audit?->after_state, 'display_labels.rewards'))->toBe('Case Credits');
});

test('landlord commercial assignment supports all canonical template keys', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Template Tenant',
        'slug' => 'template-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    foreach (['candle', 'law', 'landscaping', 'apparel', 'generic'] as $templateKey) {
        $this->actingAs($user)
            ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/override", [
                'template_key' => $templateKey,
            ])
            ->assertRedirect();

        expect(TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->value('template_key'))
            ->toBe($templateKey);
    }
});

test('landlord commercial assignment supports starter growth and pro tiers', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Plan Tier Tenant',
        'slug' => 'plan-tier-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    foreach (['starter', 'growth', 'pro'] as $planKey) {
        $this->actingAs($user)
            ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
                'plan_key' => $planKey,
                'operating_mode' => 'shopify',
            ])
            ->assertRedirect();

        expect(TenantAccessProfile::query()->where('tenant_id', $tenant->id)->value('plan_key'))
            ->toBe($planKey);
    }
});

test('landlord commercial validation blocks unknown assignment keys', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Validation Tenant',
        'slug' => 'validation-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
            'plan_key' => 'enterprise',
            'operating_mode' => 'shopify',
        ])
        ->assertSessionHasErrors('plan_key');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/override", [
            'template_key' => 'unknown-template',
        ])
        ->assertSessionHasErrors('template_key');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/modules/not_real", [
            'enabled_override' => 'enabled',
            'setup_status' => 'configured',
        ])
        ->assertSessionHasErrors('module_key');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/entitlements/not_real", [
            'availability_status' => 'available',
            'enabled_status' => 'enabled',
        ])
        ->assertSessionHasErrors('module_key');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/addons/not_real", [
            'enabled' => true,
        ])
        ->assertSessionHasErrors('addon_key');
});

test('landlord commercial page keeps billing lifecycle actions disabled', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('Billing Readiness / Status')
        ->assertSeeText('Revenue configuration is ready for mapping validation while broad lifecycle automation stays intentionally disabled.')
        ->assertSeeText('Edit monthly prices, setup fees, and revenue configuration values in USD (`0.00`) format.')
        ->assertSeeText('Only one guarded live subscription create/sync action is available (landlord-triggered, prerequisite-gated).')
        ->assertSeeText('Broad subscription update/cancel automation is still disabled.')
        ->assertSeeText('Checkout remains disabled and broad lifecycle writes remain intentionally inactive in this phase.')
        ->assertSeeText('customer reference sync, subscription-prep detail sync, and narrow live subscription create/sync')
        ->assertSeeText('No tenants are available yet. Create or sync a tenant before running commercial assignment UAT.')
        ->assertSeeText('docs/operations/pre-billing-readiness-gate.md')
        ->assertSeeText('docs/operations/billing-activation-checklist.md')
        ->assertSeeText('stripe.customer_reference')
        ->assertSeeText('stripe.subscription_reference');

    expect((bool) config('commercial.billing_readiness.checkout_active'))->toBeFalse();
    expect((bool) config('commercial.billing_readiness.lifecycle_mutations_enabled'))->toBeFalse();
});

test('landlord catalog upsert writes configuration entries', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/commercial/catalog/plan/upsert", [
            'entry_key' => 'pro',
            'name' => 'Pro',
            'position' => 30,
            'recurring_price_cents' => 45900,
            'setup_price_cents' => 10900,
            'payload_json' => '{"modules":["wishlist","diagnostics_advanced"]}',
        ])
        ->assertRedirect();

    $row = LandlordCatalogEntry::query()
        ->where('entry_type', LandlordCatalogEntry::TYPE_PLAN)
        ->where('entry_key', 'pro')
        ->first();

    expect($row)->not->toBeNull()
        ->and((int) ($row?->recurring_price_cents ?? 0))->toBe(45900)
        ->and((string) data_get($row?->payload ?? [], 'modules.0'))->toBe('wishlist');
});

test('landlord catalog upsert accepts dollar format pricing and stores cents', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/commercial/catalog/addon/upsert", [
            'entry_key' => 'sms',
            'name' => 'SMS',
            'position' => 20,
            'recurring_price' => '89.50',
            'setup_price' => '10.25',
            'payload_json' => '{"modules":["sms"]}',
        ])
        ->assertRedirect();

    $row = LandlordCatalogEntry::query()
        ->where('entry_type', LandlordCatalogEntry::TYPE_ADDON)
        ->where('entry_key', 'sms')
        ->first();

    expect($row)->not->toBeNull()
        ->and((int) ($row?->recurring_price_cents ?? 0))->toBe(8950)
        ->and((int) ($row?->setup_price_cents ?? 0))->toBe(1025);
});

test('landlord commercial page shows effective label source and missing-template fallback notice', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $tenantWithOverride = Tenant::query()->create([
        'name' => 'Labels Override Tenant',
        'slug' => 'labels-override-tenant',
    ]);
    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenantWithOverride->id,
        'template_key' => 'law',
        'display_labels' => [
            'rewards' => 'Forest Credits',
        ],
    ]);

    $tenantWithMissingTemplate = Tenant::query()->create([
        'name' => 'Missing Template Tenant',
        'slug' => 'missing-template-tenant',
    ]);
    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenantWithMissingTemplate->id,
        'template_key' => 'missing_template_key',
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('labels: tenant override')
        ->assertSeeText('Effective labels (read-only)')
        ->assertSeeText('Assigned template key is missing from the catalog. Commercialization surfaces will fall back to access defaults.');
});

test('billing readiness config includes canonical stripe-first mapping for tiers and add-ons', function (): void {
    expect(config('commercial.billing_readiness.provider_priority'))->toBe(['stripe', 'braintree'])
        ->and(config('commercial.stripe_mapping.status'))->toBe('configuration_only')
        ->and(config('commercial.stripe_mapping.tiers.starter.recurring_price_lookup_key'))->toBe('tier_starter_monthly')
        ->and(config('commercial.stripe_mapping.tiers.growth.recurring_price_lookup_key'))->toBe('tier_growth_monthly')
        ->and(config('commercial.stripe_mapping.tiers.pro.recurring_price_lookup_key'))->toBe('tier_pro_monthly')
        ->and(config('commercial.stripe_mapping.addons.referrals.recurring_price_lookup_key'))->toBe('addon_referrals_monthly')
        ->and(config('commercial.stripe_mapping.addons.sms.recurring_price_lookup_key'))->toBe('addon_sms_monthly')
        ->and(config('commercial.stripe_mapping.addons.messaging.recurring_price_lookup_key'))->toBe('addon_messaging_monthly')
        ->and(config('commercial.stripe_mapping.addons.additional_channels.recurring_price_lookup_key'))->toBe('addon_additional_channels_monthly')
        ->and(config('commercial.stripe_mapping.addons.bulk_email_marketing.recurring_price_lookup_key'))->toBe('addon_bulk_email_marketing_monthly')
        ->and(config('commercial.stripe_mapping.addons.future_niche_modules.recurring_price_lookup_key'))->toBe('addon_future_niche_modules_monthly')
        ->and(config('commercial.stripe_mapping.support_tiers.priority_support.recurring_price_lookup_key'))->toBe('support_priority_monthly');
});

test('tenant billing readiness highlights missing required mapping placeholders', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $tenant = Tenant::query()->create([
        'name' => 'Missing Billing Mapping Tenant',
        'slug' => 'missing-billing-mapping-tenant',
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'starter',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('Missing Billing Mapping Tenant')
        ->assertSeeText('Billing readiness:')
        ->assertSeeText('not ready for activation prep')
        ->assertSeeText('Missing billing requirements:')
        ->assertSeeText('Tenant billing mapping missing: stripe.customer_reference')
        ->assertSeeText('Tenant billing mapping missing: stripe.subscription_reference');
});

test('tenant billing readiness reports ready for activation prep when required placeholders exist', function (): void {
    $host = commercialLandlordHost();
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $tenant = Tenant::query()->create([
        'name' => 'Billing Ready Tenant',
        'slug' => 'billing-ready-tenant',
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_test_123',
                'subscription_reference' => 'sub_test_123',
            ],
        ],
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('Billing Ready Tenant')
        ->assertSeeText('Billing readiness:')
        ->assertSeeText('ready for activation prep');
});

test('guarded stripe customer sync is landlord-only', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Access Guard Tenant',
        'slug' => 'access-guard-tenant',
    ]);

    $user = User::factory()->create([
        'role' => 'manager',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertForbidden();
});

test('guarded stripe subscription prep is landlord-only', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Subscription Prep Access Guard Tenant',
        'slug' => 'subscription-prep-access-guard-tenant',
    ]);

    $user = User::factory()->create([
        'role' => 'manager',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertForbidden();
});

test('guarded stripe live subscription sync is landlord-only', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Live Subscription Access Guard Tenant',
        'slug' => 'live-subscription-access-guard-tenant',
    ]);

    $user = User::factory()->create([
        'role' => 'manager',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-live-sync")
        ->assertForbidden();
});

test('guarded stripe customer sync blocks when stripe configuration is incomplete', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Stripe Missing Secret Tenant',
        'slug' => 'stripe-missing-secret-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    config()->set('services.stripe.secret', '');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('commercial.billing_readiness.guarded_actions.stripe_customer_sync.enabled', true);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.status'))
        ->toBe('blocked')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.customer_reference', ''))
        ->toBe('');
});

test('guarded stripe customer sync blocks when stripe secret format is invalid', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Stripe Invalid Secret Format Tenant',
        'slug' => 'stripe-invalid-secret-format-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    config()->set('services.stripe.secret', 'invalid_secret_value');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('commercial.billing_readiness.guarded_actions.stripe_customer_sync.enabled', true);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.status'))
        ->toBe('blocked')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.message'))
        ->toContain('should start with `sk_`');
});

test('guarded stripe customer sync blocks when stripe api base is non-https remote url', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Stripe Invalid API Base Tenant',
        'slug' => 'stripe-invalid-api-base-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'http://api.stripe.com');
    config()->set('commercial.billing_readiness.guarded_actions.stripe_customer_sync.enabled', true);

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    Http::assertNothingSent();

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.status'))
        ->toBe('blocked')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.message'))
        ->toContain('Use HTTPS for remote endpoints');
});

test('guarded stripe customer sync creates tenant stripe customer reference', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Stripe Create Tenant',
        'slug' => 'stripe-create-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('services.stripe.timeout', 20);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_customer_sync.enabled', true);

    Http::fake([
        'https://api.stripe.com/v1/customers' => Http::response([
            'id' => 'cus_test_guarded_create',
            'object' => 'customer',
        ], 200),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.stripe.com/v1/customers'
            && str_contains((string) $request->header('Idempotency-Key')[0] ?? '', 'tenant-');
    });

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.customer_reference'))
        ->toBe('cus_test_guarded_create')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.status'))
        ->toBe('succeeded')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.mode'))
        ->toBe('create');
});

test('guarded stripe customer sync updates existing tenant stripe customer reference without passive activation', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Stripe Update Tenant',
        'slug' => 'stripe-update-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_existing_guarded',
            ],
        ],
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('services.stripe.timeout', 20);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_customer_sync.enabled', true);

    Http::fake([
        'https://api.stripe.com/v1/customers/cus_existing_guarded' => Http::response([
            'id' => 'cus_existing_guarded',
            'object' => 'customer',
        ], 200),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/customer-sync")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/customers/cus_existing_guarded');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.customer_reference'))
        ->toBe('cus_existing_guarded')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_customer_sync.mode'))
        ->toBe('update');

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
            'plan_key' => 'growth',
            'operating_mode' => 'shopify',
        ])
        ->assertRedirect();

    Http::assertNothingSent();
});

test('guarded stripe subscription prep blocks when stripe customer reference is missing', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Subscription Prep Missing Customer Tenant',
        'slug' => 'subscription-prep-missing-customer-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_subscription_prep.status'))
        ->toBe('blocked')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_hash', ''))
        ->toBe('');
});

test('guarded stripe subscription prep syncs canonical mapping metadata idempotently', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Subscription Prep Sync Tenant',
        'slug' => 'subscription-prep-sync-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    TenantAccessAddon::query()->create([
        'tenant_id' => $tenant->id,
        'addon_key' => 'sms',
        'enabled' => true,
        'source' => 'test',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_prep_sync_123',
            ],
        ],
    ]);

    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);
    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertNothingSent();

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    $firstHash = trim((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_hash', ''));
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_subscription_prep.status'))
        ->toBe('succeeded')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_subscription_prep.mode'))
        ->toBe('sync')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_candidate.plan.key'))
        ->toBe('growth')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_candidate.addons.sms.recurring_price_lookup_key'))
        ->toBe('addon_sms_monthly')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_candidate.customer_reference'))
        ->toBe('cus_prep_sync_123')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_reference', ''))
        ->toBe('');

    expect($firstHash)->not->toBe('');

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_prep_hash'))
        ->toBe($firstHash)
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_subscription_prep.mode'))
        ->toBe('noop');

    $this->actingAs($user)
        ->get("http://{$host}/landlord/commercial")
        ->assertOk()
        ->assertSeeText('Guarded Stripe Subscription Prep (Landlord-Only)')
        ->assertSeeText('Guarded Stripe Live Subscription Create/Sync (Landlord-Only)')
        ->assertSeeText($firstHash);
});

test('guarded stripe live subscription sync blocks when prep prerequisites are missing', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Live Sync Blocked Tenant',
        'slug' => 'live-sync-blocked-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('commercial.billing_readiness.guarded_actions.stripe_live_subscription_sync.enabled', true);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-live-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.status'))
        ->toBe('blocked')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_reference', ''))
        ->toBe('');
});

test('guarded stripe live subscription sync exercises create path with explicit failure state when sync cannot complete', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Live Sync Create Tenant',
        'slug' => 'live-sync-create-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    TenantAccessAddon::query()->create([
        'tenant_id' => $tenant->id,
        'addon_key' => 'sms',
        'enabled' => true,
        'source' => 'test',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_live_create_123',
            ],
        ],
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('services.stripe.timeout', 20);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_live_subscription_sync.enabled', true);

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertNothingSent();

    Http::fake(function (HttpRequest $request) {
        if ($request->method() === 'POST') {
            return Http::response([
                'id' => 'sub_live_create_123',
                'object' => 'subscription',
                'status' => 'active',
                'customer' => 'cus_live_create_123',
            ], 200);
        }

        return Http::response([
            'object' => 'list',
            'data' => [
                ['id' => 'price_growth_monthly_1', 'lookup_key' => 'tier_growth_monthly'],
                ['id' => 'price_sms_monthly_1', 'lookup_key' => 'addon_sms_monthly'],
            ],
        ], 200);
    });

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-live-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_reference', ''))
        ->toBe('')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.status'))
        ->toBe('failed')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.mode'))
        ->toBe('create');
});

test('guarded stripe live subscription sync fails safely when recurring lookup keys are missing', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Live Sync Missing Lookup Keys Tenant',
        'slug' => 'live-sync-missing-lookup-keys-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    TenantAccessAddon::query()->create([
        'tenant_id' => $tenant->id,
        'addon_key' => 'sms',
        'enabled' => true,
        'source' => 'test',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_live_missing_lookup_123',
            ],
        ],
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('services.stripe.timeout', 20);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_live_subscription_sync.enabled', true);

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertNothingSent();

    Http::fake(function (HttpRequest $request) {
        if (str_contains($request->url(), '/v1/prices')) {
            return Http::response([
                'object' => 'list',
                'data' => [
                    ['id' => 'price_growth_monthly_1', 'lookup_key' => 'tier_growth_monthly'],
                ],
            ], 200);
        }

        if (str_contains($request->url(), '/v1/subscriptions')) {
            return Http::response([
                'id' => 'sub_should_not_be_created',
                'object' => 'subscription',
                'status' => 'active',
                'customer' => 'cus_live_missing_lookup_123',
            ], 200);
        }

        return Http::response([], 404);
    });

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-live-sync")
        ->assertRedirect()
        ->assertSessionHas('status_error');

    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/v1/prices'));
    Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/v1/subscriptions'));

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_reference', ''))
        ->toBe('')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.status'))
        ->toBe('failed')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.message'))
        ->toContain('Missing Stripe price lookup keys');
});

test('guarded stripe live subscription sync re-syncs existing reference and does not passively activate on plan assignment', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Live Sync Existing Tenant',
        'slug' => 'live-sync-existing-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'growth',
        'operating_mode' => 'shopify',
        'source' => 'test',
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_live_sync_123',
            ],
        ],
    ]);

    config()->set('services.stripe.secret', 'sk_test_guarded');
    config()->set('services.stripe.api_base', 'https://api.stripe.com');
    config()->set('services.stripe.timeout', 20);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);
    config()->set('commercial.billing_readiness.guarded_actions.stripe_live_subscription_sync.enabled', true);

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertNothingSent();

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->firstOrFail();
    $billingMapping = is_array($override->billing_mapping) ? $override->billing_mapping : [];
    data_set($billingMapping, 'stripe.subscription_reference', 'sub_existing_live_sync_123');
    $override->billing_mapping = $billingMapping;
    $override->save();

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-prep")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertNothingSent();

    Http::fake([
        'https://api.stripe.com/v1/subscriptions/sub_existing_live_sync_123' => Http::response([
            'id' => 'sub_existing_live_sync_123',
            'object' => 'subscription',
            'status' => 'active',
            'customer' => 'cus_live_sync_123',
        ], 200),
    ]);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/billing/stripe/subscription-live-sync")
        ->assertRedirect()
        ->assertSessionHas('status');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/subscriptions/sub_existing_live_sync_123');

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect($override)->not->toBeNull()
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.mode'))
        ->toBe('sync')
        ->and((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_live_subscription_sync.status'))
        ->toBe('succeeded')
        ->and((string) data_get($override?->billing_mapping ?? [], 'stripe.subscription_reference'))
        ->toBe('sub_existing_live_sync_123');

    Http::fake();

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
            'plan_key' => 'pro',
            'operating_mode' => 'shopify',
        ])
        ->assertRedirect();

    Http::assertNothingSent();
});

test('landlord plan assignment does not passively trigger guarded stripe subscription prep', function (): void {
    $host = commercialLandlordHost();
    $tenant = Tenant::query()->create([
        'name' => 'Subscription Prep Passive Guard Tenant',
        'slug' => 'subscription-prep-passive-guard-tenant',
    ]);
    $user = User::factory()->create([
        'role' => 'admin',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    TenantCommercialOverride::query()->create([
        'tenant_id' => $tenant->id,
        'billing_mapping' => [
            'stripe' => [
                'customer_reference' => 'cus_no_passive_trigger',
            ],
        ],
    ]);

    config()->set('commercial.billing_readiness.guarded_actions.stripe_subscription_prep.enabled', true);

    $this->actingAs($user)
        ->post("http://{$host}/landlord/tenants/{$tenant->id}/commercial/plan", [
            'plan_key' => 'starter',
            'operating_mode' => 'shopify',
        ])
        ->assertRedirect();

    $override = TenantCommercialOverride::query()->where('tenant_id', $tenant->id)->first();
    expect((string) data_get($override?->metadata ?? [], 'billing_guarded_actions.stripe_subscription_prep.status', ''))
        ->toBe('');
});
