<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Navigation\UnifiedAppNavigationService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'First shop', 'slug' => 'first-shop']);
    $this->editor = User::factory()->tenantAdmin()->create(['is_active' => true]);
    $this->editor->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::create([
        'tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available',
        'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog',
    ]);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id]]);
    $this->actingAs($this->editor);
    $this->context = ['tenant' => $this->tenant->id];
});

test('each business preset offers private setup before its website lists', function (string $preset): void {
    TenantAccessProfile::create([
        'tenant_id' => $this->tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct',
        'metadata' => ['tenant_blueprint' => ['business_template' => $preset]],
    ]);
    $other = Tenant::create(['name' => 'Other shop', 'slug' => 'other-shop']);
    TenantSite::create(['tenant_id' => $other->id, 'status' => 'draft', 'subdomain' => $other->slug]);
    $setup = route('managed-website.index', $this->context);
    $screen = $this->get($setup)->assertOk()->assertSeeText('Start website setup')
        ->assertViewHas('recommendedThemeKey', 'starter-'.$preset)
        ->assertSee('data-sidebar-child-key="branch-website"', false);

    foreach (['products', 'collections', 'customers', 'orders'] as $section) {
        $screen->assertDontSee('data-sidebar-child-key="branch-website-'.$section.'"', false);
        $this->get(route('managed-website.'.$section.'.index', $this->context))->assertRedirect($setup)
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Start website setup') && str_contains($message, ucfirst($section)));
    }
    $this->get($setup)->assertOk()->assertSeeText('save a private draft to open Orders');
    expect(TenantSite::query()->forTenant($this->tenant)->exists())->toBeFalse();
    Http::assertNothingSent();
})->with(['generic', 'candle_maker', 'landscaping', 'electrician', 'law', 'apparel', 'custom']);

test('a private draft unlocks only genuine website order and catalog destinations', function (): void {
    TenantSite::create(['tenant_id' => $this->tenant->id, 'status' => 'draft', 'subdomain' => $this->tenant->slug]);
    $this->get(route('managed-website.index', $this->context))->assertOk();
    $nav = app(UnifiedAppNavigationService::class)->build(request(), $this->editor);
    $items = collect($nav['items'])->keyBy('key');
    $links = collect($items['branches']['children'])->keyBy('key');
    foreach (['products', 'collections', 'customers', 'orders'] as $section) {
        $link = $links['branch-website-'.$section];
        $this->get($link['href'])->assertOk();
    }
    expect(collect($items['marketing']['children'])->pluck('key')->all())->not->toContain('orders')
        ->and(collect($nav['marketing_sub_groups'])->pluck('items')->flatten(1)->pluck('key')->all())->not->toContain('orders');
});

test('global admin status cannot replace an active editor role in this workspace', function (): void {
    $this->editor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->get(route('dashboard', $this->context))->assertOk()->assertDontSee('data-sidebar-child-key="branch-website"', false);
    $this->get(route('managed-website.index', $this->context))->assertForbidden();
    $this->get(route('managed-website.products.index', $this->context))->assertForbidden();
});

test('missing site keeps JSON, record and write errors and respects the editor freeze', function (): void {
    config()->set('managed_website.editor_enabled', false);
    $this->get(route('managed-website.orders.index', $this->context))
        ->assertRedirect(route('managed-website.index', $this->context))
        ->assertSessionHas('status', fn ($message) => str_contains($message, 'Ask the workspace owner'));
    $this->getJson(route('managed-website.products.index', $this->context))->assertNotFound();
    $this->get(route('managed-website.products.edit', $this->context + ['product' => 999]))->assertNotFound();
    $this->postJson(route('managed-website.products.store', $this->context))->assertNotFound();
    expect(TenantSite::query()->forTenant($this->tenant)->exists())->toBeFalse();
});

test('a tenant manager can follow the links with a basic global role', function (): void {
    $manager = User::factory()->create(['role' => 'member', 'is_active' => true]);
    $manager->tenants()->attach($this->tenant, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($manager)->get(route('managed-website.products.index', $this->context))
        ->assertRedirect(route('managed-website.index', $this->context));
    $this->get(route('managed-website.index', $this->context))->assertOk()
        ->assertSee('data-sidebar-child-key="branch-website"', false);
    TenantSite::create(['tenant_id' => $this->tenant->id, 'status' => 'draft', 'subdomain' => $this->tenant->slug]);
    $nav = app(UnifiedAppNavigationService::class)->build(request(), $manager);
    $branches = collect($nav['items'])->firstWhere('key', 'branches');
    $products = collect($branches['children'])->firstWhere('key', 'branch-website-products');
    $this->get($products['href'])->assertOk();
});
