<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteCatalogSourceMapping;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\Shipping\ModernForestryVessel;

it('annotates only an exact reviewed physical retail variant and keeps the general reference available on an eight ounce order', function () {
    $service = app(ModernForestryVessel::class);
    $tenant = new Tenant(['slug' => 'modern-forestry']);
    $large = ['title' => 'Alpine Frost', 'variant' => '16oz Cotton Wick', 'requires_shipping' => true,
        'source_product_id' => '9737152200963', 'source_variant_id' => '49883655274755'];
    $eight = [...$large, 'variant' => '8oz Cotton Wick', 'source_variant_id' => '49883655307523'];
    $order = ['source_shop' => 'modernforestry.myshopify.com', 'lines' => [$large, $eight,
        [...$large, 'variant' => '16oz'], [...$large, 'source_product_id' => '11'],
        [...$large, 'title' => 'Candle bundle', 'source_variant_id' => '123'],
        [...$large, 'requires_shipping' => false]]];
    $result = $service->applyToOrder($tenant, $order);
    expect(array_column($result['lines'], 'vessel_match'))->toBe([true])
        ->and($result['vessel_spec']['glass'])->toBe('3.07 in outside diameter × 5.29 in high');
    expect(array_column($service->applyToOrder($tenant, [...$order, 'source_shop' => 'other.myshopify.com'])['lines'], 'vessel_match'))->toBe([]);
    $eightOnly = $service->applyToOrder($tenant, [...$order, 'lines' => [$eight]]);
    expect($eightOnly['vessel_spec']['item'])->toBe('A16-08C~CASE12')->and($eightOnly['lines'])->toBe([$eight]);
    $other = $service->applyToOrder(new Tenant(['slug' => 'other']), $order);
    expect($other['vessel_spec'])->toBeNull()->and($other['lines'])->toBe($order['lines']);
});

it('uses native catalog provenance for packing and shipping weights without populating parcel measurements', function () {
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry']);
    $actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available',
        'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test']);
    config(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$tenant->id]]);
    $site = app(ManagedWebsiteService::class)->createSite($tenant, $actor);
    $product = WebsiteProduct::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'handle' => 'alpine-frost', 'title' => 'Alpine Frost', 'status' => 'active', 'product_type' => 'physical']);
    $variant = $product->variants()->create(['tenant_id' => $tenant->id, 'title' => '16oz Cotton Wick', 'price_cents' => 2000, 'is_available' => true]);
    $service = app(ModernForestryVessel::class);
    $nativeOrder = ['lines' => [['title' => 'Alpine Frost', 'variant' => $variant->title, 'requires_shipping' => true, 'native_variant_id' => $variant->id]]];
    expect($service->applyToOrder($tenant, $nativeOrder, $site->id)['lines'])->toBe($nativeOrder['lines']);
    $mapping = WebsiteCatalogSourceMapping::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'provider' => 'shopify',
        'source_shop' => 'modernforestry.myshopify.com', 'source_type' => 'variant', 'source_gid' => 'gid://shopify/ProductVariant/49883655274755',
        'website_product_variant_id' => $variant->id, 'source_fingerprint' => str_repeat('a', 64), 'target_fingerprint' => str_repeat('b', 64), 'provenance' => []]);
    expect($service->applyToOrder($tenant, $nativeOrder, $site->id)['lines'][0]['vessel_match'])->toBeTrue();
    $this->actingAs($actor)->get(route('managed-website.products.shipping-weights', ['tenant' => $tenant->id]))
        ->assertOk()->assertSeeText('16 oz jar dimensions')->assertSeeText('Case of 12 empty jars')->assertSeeText('Outgoing parcel');
    expect($variant->fresh()->shipping_weight_ounces)->toBeNull()->and($variant->fresh()->shipping_length_inches)->toBeNull();
    $mapping->update(['source_shop' => 'other.myshopify.com']);
    expect($service->nativeVariantIds($tenant, $site->id, [$variant->id]))->toBe([]);
});
