<?php

use App\Models\FieldServiceJob;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteProduct;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Dashboard\UnifiedDashboardService;
use App\Services\Navigation\UnifiedAppNavigationService;
use App\Services\Onboarding\FirstLoginWorkspaceProvisioner;
use App\Services\Onboarding\SelfServiceTemplateSelectionService;
use App\Services\Tenancy\TenantExperienceProfileService;
use App\Services\Tenancy\WorkspacePresentationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    config(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true,
        'managed_website.editor_enabled' => true, 'managed_website.commerce_enabled' => false]);
});

function provisionHomeOwner(string $template): array
{
    $user = User::factory()->create(['is_active' => true, 'role' => 'admin', 'requested_via' => 'self_service_registration']);
    $definition = collect(app(SelfServiceTemplateSelectionService::class)->templates())->firstWhere('key', $template);
    app(FirstLoginWorkspaceProvisioner::class)->provision($user, 'Fictional Studio', $definition['blueprint_template'], $definition['branches'], ['us_business' => true]);

    return [$user->fresh(), $user->tenants()->sole()];
}

/** Simulate the verified purchase decision and the standard offer's enabled, not-started modules. */
function activateHomeFixture(Tenant $tenant): void
{
    $purchases = Mockery::mock(SelfServicePurchaseEligibility::class);
    $purchases->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturn(true);
    app()->instance(SelfServicePurchaseEligibility::class, $purchases);
    foreach (['customers', 'field_service', 'documents', 'managed_website'] as $module) {
        TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => $module, 'availability_status' => 'available',
            'enabled_status' => 'enabled', 'billing_status' => 'included', 'entitlement_source' => 'self_service_purchase']);
        TenantModuleState::create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'not_started']);
    }
}

test('the saved first visit determines home even with the same activated modules', function (string $template, string $useCase, string $action) {
    [$owner, $tenant] = provisionHomeOwner($template);
    $profile = app(TenantExperienceProfileService::class)->forTenant($tenant->id, $owner);
    expect($profile['use_case_profile'])->toBe($useCase);
    $this->actingAs($owner)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertRedirectContains('/workspace/guide');

    activateHomeFixture($tenant);
    $this->travel(1)->day();
    $response = $this->actingAs($owner->fresh())->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()->assertSeeText($action);
    $service = app(UnifiedDashboardService::class);
    $home = $service->forRequest(request(), $owner);
    expect($home['experience_profile']['use_case_profile'])->toBe($useCase)
        ->and($home['experience_profile']['modules']['field_service_enabled'])->toBeTrue()
        ->and($home['experience_profile']['workspace_focus'])->toBeNull()
        ->and($service->nextActionsForRequest(request(), $owner))->toBe($home['next_actions']);
    if ($useCase !== 'field_service') {
        $response->assertDontSeeText('Open Everbranch Field')->assertDontSeeText('Active jobs')->assertDontSeeText('Field service workspace');
        $quick = app(UnifiedAppNavigationService::class)->build(request(), $owner)['quick_actions'];
        expect(array_column($quick, 'label'))->not->toContain('Create job', 'Add materials');
        foreach ($home['next_actions'] as $link) {
            $this->get($link['href'])->assertOk();
        }
    }
    expect(TenantSite::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    ['apparel', 'retail', 'Start a private website'],
    ['candle_maker', 'retail', 'Start a private website'],
    ['landscaping', 'field_service', 'Create a job'],
    ['electrician', 'field_service', 'Create a job'],
    ['law', 'crm', 'Open customers'],
    ['custom', 'crm', 'Open customers'],
    ['generic', 'crm', 'Open customers'],
]);

test('a maker can reach the real draft catalog and orders without enabling checkout or exposing another site', function () {
    [$owner, $tenant] = provisionHomeOwner('apparel');
    activateHomeFixture($tenant);
    foreach ([$tenant, Tenant::create(['name' => 'Other', 'slug' => 'other'])] as $business) {
        $site = TenantSite::create(['tenant_id' => $business->id, 'subdomain' => $business->slug, 'status' => 'draft']);
        WebsiteProduct::create(['tenant_id' => $business->id, 'tenant_site_id' => $site->id, 'title' => $business->slug.' shirt',
            'handle' => 'shirt', 'product_type' => 'physical', 'status' => 'draft']);
    }
    $this->actingAs($owner)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()
        ->assertSeeText('Retail workspace')->assertSeeText('Manage products')->assertSeeText('Review website orders');
    $home = app(UnifiedDashboardService::class)->forRequest(request(), $owner);
    $cards = collect($home['summary_cards'])->keyBy('label');
    expect($cards['Website products']['value'])->toBe(1)->and($cards['Website orders']['value'])->toBe(0);
    $this->get($cards['Website products']['href'])->assertOk()->assertSeeText($tenant->slug.' shirt')->assertDontSeeText('other shirt');
    $this->get($cards['Website orders']['href'])->assertOk();

    $member = User::factory()->create(['role' => 'manager', 'is_active' => true]);
    $member->tenants()->attach($tenant, ['role' => 'member', 'membership_active' => true]);
    $this->actingAs($member)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()
        ->assertDontSeeText('Manage products')->assertDontSeeText('Review website orders');
    expect(app(UnifiedDashboardService::class)->forRequest(request(), $member)['summary_cards'])->toBeEmpty();
});

test('confirmed mixed work, operator presentation, established field use and hybrid connections retain priority', function () {
    [$owner, $tenant] = provisionHomeOwner('apparel');
    $access = $tenant->accessProfile;
    $metadata = $access->metadata;
    $metadata['workspace_presentation'] = ['template' => 'studio', 'summary' => 'Studio team'];
    $metadata['tenant_blueprint']['company_context'] = ['category' => 'other', 'model' => 'both', 'confirmed_at' => now()->toIso8601String()];
    $access->update(['metadata' => $metadata]);
    $profiles = app(TenantExperienceProfileService::class);
    expect($profiles->forTenant($tenant->id, $owner)['self_service_home'])->toBe('mixed')
        ->and(app(WorkspacePresentationService::class)->forTenant($tenant->fresh())['key'])->toBe('studio');
    FieldServiceJob::create(['tenant_id' => $tenant->id, 'title' => 'Installation', 'status' => 'scheduled']);
    expect($profiles->forTenant($tenant->id, $owner)['self_service_home'])->toBe('mixed');
    activateHomeFixture($tenant);
    TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'draft']);
    $this->actingAs($owner)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()
        ->assertSeeText('Manage products')->assertSeeText('Open jobs')->assertSeeText('Studio team');
    ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'shop_domain' => 'fictional-studio.myshopify.com', 'access_token' => 'unused-fixture', 'installed_at' => now()]);
    expect($profiles->forTenant($tenant->id, $owner)['use_case_profile'])->toBe('hybrid');
});

test('field manager sees a working inventory action but only the administrator sees invitations', function () {
    [$owner, $tenant] = provisionHomeOwner('electrician');
    activateHomeFixture($tenant);
    $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
    $manager->tenants()->attach($tenant, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($manager)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk();
    $actions = collect(app(UnifiedDashboardService::class)->nextActionsForRequest(request(), $manager))->keyBy('label');
    expect($actions->has('Invite your team'))->toBeFalse()
        ->and($actions['Add materials']['href'])->toEndWith('#inventory');
    $shortcuts = collect(app(UnifiedAppNavigationService::class)->build(request(), $manager)['quick_actions'])->keyBy('label');
    expect($shortcuts->has('Invite your team'))->toBeFalse()
        ->and($shortcuts['Add materials'])->toBe($actions['Add materials']);
    $this->get($actions['Add materials']['href'])->assertOk()->assertSee('id="inventory"', false)->assertSee('resources/inventory');
    $this->actingAs($owner)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk();
    $invite = collect(app(UnifiedDashboardService::class)->nextActionsForRequest(request(), $owner))->firstWhere('label', 'Invite your team');
    expect(collect(app(UnifiedAppNavigationService::class)->build(request(), $owner)['quick_actions'])->firstWhere('label', 'Invite your team'))->toBe($invite);
    $this->get($invite['href'])->assertOk();
});

test('an unknown template stays neutral until a choice is confirmed and established field work remains visible', function () {
    [$owner, $tenant] = provisionHomeOwner('custom');
    $access = $tenant->accessProfile;
    $metadata = $access->metadata;
    $metadata['tenant_blueprint']['business_template'] = 'future_template';
    $metadata['tenant_blueprint']['company_context'] = ['category' => 'retail', 'model' => 'products'];
    $access->update(['metadata' => $metadata]);
    $service = app(TenantExperienceProfileService::class);
    expect($service->forTenant($tenant->id, $owner)['use_case_profile'])->toBe('crm');
    $metadata['tenant_blueprint']['company_context']['confirmed_at'] = now()->toIso8601String();
    $access->update(['metadata' => $metadata]);
    expect($service->forTenant($tenant->id, $owner)['use_case_profile'])->toBe('retail');
    $other = Tenant::create(['name' => 'Other field team', 'slug' => 'other-field-team']);
    FieldServiceJob::create(['tenant_id' => $other->id, 'title' => 'Other installation', 'status' => 'scheduled']);
    FieldServiceJob::create(['tenant_id' => $tenant->id, 'title' => 'Old installation', 'status' => 'scheduled', 'archived_at' => now()]);
    expect($service->forTenant($tenant->id, $owner)['use_case_profile'])->toBe('retail');
    FieldServiceJob::create(['tenant_id' => $tenant->id, 'title' => 'Installation', 'status' => 'scheduled']);
    expect($service->forTenant($tenant->id, $owner)['use_case_profile'])->toBe('field_service');
});

test('an explicit field configuration is honored while a disabled website never gets a catalog shortcut', function () {
    [$owner, $tenant] = provisionHomeOwner('candle_maker');
    activateHomeFixture($tenant);
    TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'draft']);
    TenantModuleState::where('tenant_id', $tenant->id)->where('module_key', 'managed_website')->update(['enabled_override' => false]);
    $this->actingAs($owner)->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()
        ->assertDontSeeText('Manage products')->assertDontSeeText('Review website orders')->assertSeeText('Open customers');
    TenantModuleState::where('tenant_id', $tenant->id)->where('module_key', 'field_service')->update(['setup_status' => 'configured']);
    $this->get(route('dashboard', ['tenant' => $tenant->slug]))->assertOk()->assertSeeText('Field service workspace');
});
