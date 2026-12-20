<?php

namespace Tests\Support;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\PickupLocation;
use App\Models\ShopifyStore;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCatalogSourceMapping;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopifyLocationStock;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Isolated inventory source for studio pickup and checkout rehearsals. */
final class MarketplaceShopifyFixture
{
    public const DOMAIN = 'forest-fixture.myshopify.com';

    private const URL = 'https://fixture.example.test/products/trimmer';

    public array $deltas = [];

    public array $attempts = [];

    public array $responses = [];

    public array $override = [];

    public array $adjustmentOverride = [];

    public bool $omitAfterQuantity = false;

    public bool $loseResponse = false;

    public bool $stale = false;

    public bool $development = true;

    public bool $write = true;

    public string $installation = 'gid://shopify/AppInstallation/123';

    public ShopifyStore $store;

    public WebsiteProductVariant $source;

    public function __construct(public int $available) {}

    public static function bind(Maker $maker, Listing $listing, PickupLocation $pickup, int $quantity = 1): self
    {
        $fixture = new self($quantity);
        app()->instance(self::class, $fixture);
        $tenant = $maker->tenant_id;
        $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
        $owner->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
        $site = TenantSite::create(['tenant_id' => $tenant, 'subdomain' => 'forest-fixture', 'status' => 'draft', 'settings' => []]);
        $fixture->store = ShopifyStore::create(['tenant_id' => $tenant, 'store_key' => 'retail', 'store_role' => 'retail',
            'shop_domain' => self::DOMAIN, 'access_token' => 'fixture', 'scopes' => 'read_products,write_inventory', 'installed_at' => now()]);
        $product = WebsiteProduct::create(['tenant_id' => $tenant, 'tenant_site_id' => $site->id, 'handle' => 'trimmer',
            'title' => 'Wick Trimmer', 'product_type' => 'physical', 'track_inventory' => true]);
        $fixture->source = WebsiteProductVariant::create(['tenant_id' => $tenant, 'website_product_id' => $product->id,
            'title' => 'Default', 'price_cents' => 1200, 'inventory_quantity' => 6]);
        foreach (['variant' => ['ProductVariant/12345', 'website_product_variant_id', $fixture->source->id], 'product' => ['Product/111', 'website_product_id', $product->id]] as $type => [$gid, $column, $id]) {
            WebsiteCatalogSourceMapping::create(['tenant_id' => $tenant, 'tenant_site_id' => $site->id, 'provider' => 'shopify', 'source_shop' => self::DOMAIN,
                'source_type' => $type, 'source_gid' => 'gid://shopify/'.$gid, $column => $id, 'source_fingerprint' => str_repeat('a', 64), 'target_fingerprint' => str_repeat('b', 64), 'provenance' => []]);
        }
        $status = $listing->status;
        $listing->update(['status' => 'pending', 'source_variant_id' => $fixture->source->id, 'pickup_location_ids' => [$pickup->id], 'shipping' => false]);
        $settings = app(MarketplaceAccess::class)->settings();
        $readiness = $settings->readiness ?? [];
        $readiness['studio_pickups'][$maker->id] = [
            'tenant_id' => $tenant, 'maker_slug' => $maker->slug, 'product_slug' => 'trimmer', 'listing_id' => $listing->id,
            'pickup_id' => $pickup->id, 'variant_gid' => 'gid://shopify/ProductVariant/12345', 'location_gid' => 'gid://shopify/Location/9988',
            'address' => $pickup->address, 'time_zone' => 'America/New_York', 'regular_hours' => 'Mon–Thu, 9 a.m.–noon Eastern',
            'google_maps' => 'https://www.google.com/maps/place/Example', 'reviewed_on' => now()->toDateString(),
        ];
        $settings->update(['readiness' => $readiness]);
        config(['marketplace.shopify_stock_pilot' => $maker->id.':'.$listing->id.':'.$pickup->id,
            'marketplace.hosted_shop_pay_shops' => [$maker->slug => self::DOMAIN],
            'marketplace_editorial_shop.makers' => [$maker->slug => 'fixture.example.test'],
            'marketplace_editorial_shop.products' => [[
                'maker_slug' => $maker->slug, 'slug' => 'trimmer', 'title' => 'Wick Trimmer', 'category' => 'Home', 'category_slug' => 'home',
                'price_cents' => 1200, 'price_is_from' => false, 'purchase_mode' => 'checkout', 'product_url' => self::URL.'?variant=12345',
                'source_url' => self::URL, 'photo_url' => 'https://fixture.example.test/photo.jpg', 'preference_id' => 10,
            ]]]);
        app(ShopifyLocationStock::class)->review($owner, $maker->slug, $listing->slug, '9988', 'bind');
        $listing->update(['status' => $status]);

        return $fixture;
    }

    public static function reply(Request $request)
    {
        $f = app(self::class);
        expect($request->url())->toBe('https://'.self::DOMAIN.'/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['fixture']);
        $shop = ['id' => 'gid://shopify/Shop/777', 'myshopifyDomain' => self::DOMAIN, 'currencyCode' => 'USD',
            'plan' => ['partnerDevelopment' => $f->development]];
        $vars = $request['variables'];
        if (str_contains($request['query'], 'MarketplaceLocationStock')) {
            expect($vars)->toBe(['variant' => 'gid://shopify/ProductVariant/12345', 'location' => 'gid://shopify/Location/9988']);
            $node = ['id' => $vars['variant'], 'price' => '12.00', 'inventoryPolicy' => 'DENY', 'availableForSale' => $f->available > 0,
                'sellableOnlineQuantity' => max(0, $f->available), 'product' => ['id' => 'gid://shopify/Product/111', 'status' => 'ACTIVE', 'onlineStoreUrl' => self::URL],
                'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/222', 'tracked' => true, 'requiresShipping' => true, 'inventoryLevel' => [
                    'location' => ['id' => $vars['location'], 'isActive' => true, 'fulfillsOnlineOrders' => true],
                    'quantities' => [['name' => 'available', 'quantity' => $f->available]],
                ]]];
            foreach ($f->override as $path => $value) {
                data_set($node, $path, $value);
            }

            return Http::response(['data' => ['shop' => $shop, 'productVariant' => $node,
                'currentAppInstallation' => ['id' => $f->installation, 'accessScopes' => $f->write ? [['handle' => 'write_inventory']] : []]]]);
        }
        expect($request['query'])->toContain('inventoryAdjustQuantities(input: $input) @idempotent(key: $key)')
            ->not->toContain('orderCreate')->and($vars['input']['name'])->toBe('available');
        $key = $vars['key'];
        $change = $vars['input']['changes'][0];
        expect($vars['input']['changes'])->toHaveCount(1)
            ->and($change['locationId'])->toBe('gid://shopify/Location/9988')
            ->and($change['inventoryItemId'])->toBe('gid://shopify/InventoryItem/222');
        $f->attempts[] = $vars;
        if (isset($f->responses[$key])) {
            [$original, $response] = $f->responses[$key];
            expect($vars)->toBe($original);

            return Http::response($response);
        }
        if ($f->stale || $change['changeFromQuantity'] !== $f->available) {
            $result = ['inventoryAdjustmentGroup' => null, 'userErrors' => [['code' => 'CHANGE_FROM_QUANTITY_STALE']]];
        } else {
            $f->deltas[] = $change['delta'];
            $f->available += $change['delta'];
            $result = ['inventoryAdjustmentGroup' => ['referenceDocumentUri' => $vars['input']['referenceDocumentUri'], 'changes' => [[
                'name' => 'available', 'delta' => $change['delta'], 'quantityAfterChange' => $f->available,
                'location' => ['id' => $change['locationId']], 'item' => ['id' => $change['inventoryItemId']],
            ]]], 'userErrors' => []];
        }
        if ($result['inventoryAdjustmentGroup']) {
            foreach ($f->adjustmentOverride as $field => $value) {
                data_set($result['inventoryAdjustmentGroup'], $field, $value);
            }
            if ($f->omitAfterQuantity) {
                unset($result['inventoryAdjustmentGroup']['changes'][0]['quantityAfterChange']);
            }
        }
        $response = ['data' => ['inventoryAdjustQuantities' => $result]];
        $f->responses[$key] = [$vars, $response];
        if ($f->loseResponse) {
            $f->loseResponse = false;

            return Http::response([], 503);
        }

        return Http::response($response);
    }
}
