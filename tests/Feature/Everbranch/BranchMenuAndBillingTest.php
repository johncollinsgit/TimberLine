<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Billing\StripeHostedBillingService;
use App\Services\Navigation\BranchMenuPreferences;
use App\Services\Tenancy\TenantModuleCatalogService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['managed_website.commerce_enabled' => true, 'commercial.billing_readiness.checkout_active' => true, 'services.stripe.secret' => 'sk_test_123']);
    $this->workspace = Tenant::query()->create(['name' => 'Garden Store', 'slug' => 'garden-store']);
    $this->profile = TenantAccessProfile::query()->create([
        'tenant_id' => $this->workspace->id, 'plan_key' => 'direct_starter', 'operating_mode' => 'direct', 'source' => 'test',
    ]);
    $this->owner = User::factory()->tenantAdmin()->create([
        'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(),
        'ui_preferences' => ['theme' => 'dark', 'hidden_branches' => [54321 => ['customers']]],
    ]);
    $this->owner->tenants()->attach($this->workspace->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->owner);
});

function grantPersonalBranch(Tenant $tenant, string $key): TenantModuleEntitlement
{
    return TenantModuleEntitlement::query()->create([
        'tenant_id' => $tenant->id, 'module_key' => $key,
        'availability_status' => 'available', 'enabled_status' => 'enabled',
        'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog',
    ]);
}

test('a personal Branch shortcut can be hidden and restored without changing access, billing or other preferences', function (): void {
    $entitlement = grantPersonalBranch($this->workspace, 'managed_website')->refresh();
    $url = route('marketing.modules', ['tenant' => $this->workspace->slug]);
    $preferenceUrl = route('marketing.modules.menu', ['tenant' => $this->workspace->slug, 'moduleKey' => 'managed_website']);
    $this->get($url)->assertOk()->assertViewHas('branchMenu', fn ($menu) => isset($menu['managed_website']))->assertSee($preferenceUrl);
    $this->put($preferenceUrl, ['hide' => 1])->assertRedirect();
    $this->get($url)->assertOk()->assertSeeText('Restore to my menu');
    $prefs = app(BranchMenuPreferences::class);
    $items = [['key' => 'branches-browse', 'href' => '/modules'], ['key' => 'branch-website', 'href' => '/website']];
    expect($prefs->visible($items, $this->owner->refresh(), $this->workspace))->toBe([$items[0]])
        ->and($this->owner->ui_preferences['theme'])->toBe('dark')
        ->and($this->owner->ui_preferences['hidden_branches'][54321])->toBe(['customers']);
    $this->put($preferenceUrl, ['hide' => 0])->assertRedirect();
    expect($prefs->visible($items, $this->owner->refresh(), $this->workspace))->toBe($items)
        ->and($entitlement->fresh()->toArray())->toEqual($entitlement->toArray());
    $this->put(route('marketing.modules.menu', ['tenant' => $this->workspace->slug, 'moduleKey' => 'unknown']), ['hide' => 1])->assertNotFound();
    Http::assertNothingSent();
});

test('Store and Standard cannot charge twice through a legacy checkout or activation', function (string $offer, string $module, string $addon): void {
    $this->profile->update(['metadata' => ['self_service_registration' => true, 'self_service_offer' => $offer]]);
    $catalog = app(TenantModuleCatalogService::class);
    $modules = collect($catalog->tenantStorePayload($this->workspace->id, 'marketing')['modules'])->keyBy('module_key');
    if ($offer === 'store') {
        $this->get(route('marketing.modules', ['tenant' => $this->workspace->slug]))
            ->assertOk()->assertSeeText('Included with Everbranch Store')
            ->assertDontSeeText('Add Branch')->assertDontSeeText('Review purchase')
            ->assertDontSeeText('Manage or cancel a subscription');
    }
    expect($modules['managed_website']['included_in_offer'])->toBeTrue()
        ->and($modules[$module]['purchase'])->toBe([])
        ->and($modules[$module]['module_state']['cta'])->not->toBeIn(['add', 'request', 'upgrade'])
        ->and($catalog->activateModuleForTenant($this->workspace->id, $module, $this->owner->id)['ok'])->toBeFalse()
        ->and($catalog->requestModuleAccessForTenant($this->workspace->id, $module, $this->owner->id)['ok'])->toBeFalse()
        ->and(app(StripeHostedBillingService::class)->createAddonCheckoutSession($this->workspace, $this->owner, $addon)['message'])->toContain('Your plan');
    $this->assertDatabaseMissing('tenant_module_entitlements', ['tenant_id' => $this->workspace->id, 'module_key' => $module]);
    Http::assertNothingSent();
})->with([['store', 'managed_website', 'managed_website'], ['store', 'sms', 'order_calendar'], ['standard', 'email', 'bulk_email_marketing']]);

test('a paid Store opens native Inbox and Wishlist with owner controls for reviews and purchase rewards', function (): void {
    config(['managed_website.editor_enabled' => true, 'managed_website.store_rewards_enabled' => false]);
    $this->profile->update(['plan_key' => 'base', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    foreach (config('module_catalog.offers.store.included_module_keys') as $key) {
        grantPersonalBranch($this->workspace, $key)->update(['billing_status' => 'included', 'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
    }
    TenantSite::query()->create(['tenant_id' => $this->workspace->id, 'status' => 'draft', 'subdomain' => $this->workspace->slug, 'public_enabled' => false]);
    $eligibility = $this->mock(SelfServicePurchaseEligibility::class);
    $eligibility->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturn(true);
    $context = ['tenant' => $this->workspace->slug];
    $page = $this->get(route('marketing.modules', $context))->assertOk();
    $rewards = route('managed-website.index', $context).'#store-rewards';
    expect($page->viewData('branchTools')['rewards'])->toMatchArray(['paused' => true, 'ready' => false]);
    $page->assertSeeText('Paused');
    expect(str_contains($page->getContent(), 'class="branch-directory__button" href="'.e($rewards).'"'))->toBeTrue('Store rewards link');
    $this->get(route('managed-website.index', $context))->assertOk()->assertSee('id="store-rewards"', false);
    expect(collect($page->viewData('moduleStorePayload')['modules'])->where('included_in_offer', true)->pluck('module_key')->sort()->values()->all())
        ->toBe(['customers', 'managed_website', 'messaging', 'reviews', 'rewards', 'wishlist']);
    $links = [
        'customers' => route('managed-website.customers.index', $context),
        'messaging' => route('managed-website.inbox.index', $context),
        'wishlist' => route('managed-website.products.index', $context + ['sort' => 'saved']),
        'reviews' => route('managed-website.store-reviews.index', $context),
    ];
    foreach ($links as $key => $url) {
        expect($page->viewData('branchMenu')[$key] ?? null)->toBe($url, $key);
        expect(str_contains($page->getContent(), 'class="branch-directory__button" href="'.e($url).'"'))->toBeTrue($key);
    }
    $this->owner->tenants()->updateExistingPivot($this->workspace->id, ['role' => 'manager']);
    $this->get(route('marketing.modules', $context))->assertOk()->assertDontSee($rewards)->assertDontSeeText('Store reward settings');
    $this->get(route('marketing.modules', $context))->assertOk()->assertViewHas('branchMenu', fn ($menu) => isset($menu['messaging'], $menu['wishlist']) && ! isset($menu['reviews']));
    Http::assertNothingSent();
});

test('a separately granted legacy Branch cannot be purchased again through a stale link', function (): void {
    $this->profile->update(['plan_key' => 'starter', 'operating_mode' => 'shopify']);
    grantPersonalBranch($this->workspace, 'workflow_automations');
    $checkout = app(StripeHostedBillingService::class)->createAddonCheckoutSession($this->workspace, $this->owner, 'order_calendar');
    expect($checkout['ok'])->toBeFalse()->and($checkout['message'])->toContain('already has access');
    Http::assertNothingSent();
});
