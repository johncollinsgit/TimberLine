<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCatalogSourceMapping;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Services\Marketplace\DirectShopifyCatalog;
use App\Services\Marketplace\HostedCheckoutResume;
use App\Services\Marketplace\MakerSalesDirectory;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceStock;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\StoreOrderChannels;
use App\Services\Marketplace\StoreProductCards;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->host = 'https://marketsandmakers.test';
    $this->domain = 'forest-fixture.myshopify.com';
    $this->detail = $this->host.'/shop/goods/forest-fixture/trimmer';
    $url = 'https://fixture.example.test/products/trimmer';
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.hosted_shop_pay_shops' => ['forest-fixture' => $this->domain],
        'marketplace_editorial_shop.makers' => ['forest-fixture' => 'fixture.example.test'],
        'marketplace_editorial_shop.products' => [[
            'maker_slug' => 'forest-fixture', 'slug' => 'trimmer', 'title' => 'Wick Trimmer', 'category' => 'Home', 'category_slug' => 'home',
            'price_cents' => 1200, 'price_is_from' => false, 'purchase_mode' => 'checkout', 'product_url' => $url.'?variant=12345',
            'source_url' => $url, 'photo_url' => 'https://fixture.example.test/photo.jpg', 'preference_id' => 10,
        ]]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Forest Fixture', 'slug' => 'forest-fixture']);
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->owner->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'draft', 'settings' => []]);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Forest Fixture', 'slug' => $tenant->slug, 'status' => 'approved', 'story' => 'Test', 'city' => 'Easley']);
    $this->identity = Identity::create(['email' => 'fixture@example.test', 'active' => true]);
    Membership::create(['identity_id' => $this->identity->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->store = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'shop_domain' => $this->domain,
        'store_role' => 'retail', 'access_token' => 'test', 'installed_at' => now()]);
    $product = WebsiteProduct::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'handle' => 'trimmer', 'title' => 'Trimmer',
        'product_type' => 'physical', 'track_inventory' => true]);
    $this->source = WebsiteProductVariant::create(['tenant_id' => $tenant->id, 'website_product_id' => $product->id, 'title' => 'Default', 'price_cents' => 1200, 'inventory_quantity' => 6]);
    $this->listing = app(MarketplaceCatalog::class)->importNative($this->maker, $this->owner, $this->source->id);
    foreach (['variant' => ['ProductVariant/12345', 'website_product_variant_id', $this->source->id], 'product' => ['Product/111', 'website_product_id', $product->id]] as $type => [$gid, $column, $id]) {
        WebsiteCatalogSourceMapping::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'provider' => 'shopify', 'source_shop' => $this->domain,
            'source_type' => $type, 'source_gid' => 'gid://shopify/'.$gid, $column => $id, 'source_fingerprint' => str_repeat('a', 64), 'target_fingerprint' => str_repeat('b', 64), 'provenance' => []]);
    }
    $this->args = ['maker' => $tenant->slug, 'listing' => $this->listing->slug, 'location' => '9988', '--owner' => $this->owner->id];
    $this->bind = fn () => $this->artisan('marketplace:shopify-stock', $this->args + ['--bind' => true])->expectsOutputToContain('available 15')->assertSuccessful()->run();
    $this->share = function () use ($url) {
        $row = ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $this->store->id, 'shop_domain' => $this->domain, 'product_id' => '111',
            'inventory_item_id' => '222', 'variant_id' => '12345', 'title' => 'Trimmer', 'visible' => true, 'checked_at' => now(),
            'snapshot' => ['url' => $url.'?variant=12345', 'available' => true, 'stock' => 80, 'price_cents' => 1200]]);
        config(['marketplace.order_channels' => [$this->domain => ['maker_id' => $this->maker->id, 'shop_gid' => 'gid://shopify/Shop/777',
            'app_id' => '12345', 'admin_token' => 'fixture', 'storefront_token' => 'fixture', 'webhook_secret' => 'fixture', 'enabled' => true,
            'hosted_shop_pay' => false, 'mode' => 'test']]]);
        app(StoreOrderChannels::class)->accept($row, $this->identity->id, StoreOrderChannels::terms());

        return $row;
    };
    $this->live = (object) ['available' => 15, 'online' => 80, 'override' => [], 'carts' => 0, 'offline' => false];
    $live = $this->live;
    $domain = $this->domain;
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($domain, $url, $live) {
        $shop = ['id' => 'gid://shopify/Shop/777', 'myshopifyDomain' => $domain, 'currencyCode' => 'USD'];
        if (str_contains($request['query'], 'MarketplaceLocationStock')) {
            expect($request->url())->toBe('https://'.$domain.'/admin/api/2026-10/graphql.json')
                ->and($request['variables'])->toBe(['variant' => 'gid://shopify/ProductVariant/12345', 'location' => 'gid://shopify/Location/9988']);
            if ($live->offline) {
                return Http::response([], 503);
            }
            $node = ['id' => 'gid://shopify/ProductVariant/12345', 'price' => '12.00', 'inventoryPolicy' => 'DENY', 'availableForSale' => true,
                'sellableOnlineQuantity' => $live->online, 'product' => ['id' => 'gid://shopify/Product/111', 'status' => 'ACTIVE', 'onlineStoreUrl' => $url],
                'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/222', 'tracked' => true, 'requiresShipping' => true, 'inventoryLevel' => [
                    'location' => ['id' => 'gid://shopify/Location/9988', 'isActive' => true, 'fulfillsOnlineOrders' => true],
                    'quantities' => [['name' => 'available', 'quantity' => $live->available]],
                ]]];
            foreach ($live->override as $path => $value) {
                data_set($node, $path, $value);
            }

            return Http::response(['data' => ['shop' => $shop, 'productVariant' => $node]]);
        }
        if (str_contains($request['query'], 'SelectedCatalogBrowse')) {
            $product = ['id' => 'gid://shopify/Product/111', 'legacyResourceId' => '111', 'title' => 'Trimmer', 'status' => 'ACTIVE', 'onlineStoreUrl' => $url,
                'variantsCount' => ['count' => 1], 'variants' => ['nodes' => [['legacyResourceId' => '12345', 'title' => 'Small', 'price' => '12.00', 'availableForSale' => true]],
                    'pageInfo' => ['hasNextPage' => false]]];

            return Http::response(['data' => ['shop' => $shop, 'products' => ['edges' => [['cursor' => 'ab', 'node' => $product]], 'pageInfo' => ['hasNextPage' => false]]]]);
        }
        if ($request['query'] === MarketplaceHostedShopify::GRANT) {
            return Http::response(['data' => ['shop' => $shop, 'currentAppInstallation' => ['app' => ['id' => 'gid://shopify/App/12345'],
                'accessScopes' => array_map(fn ($handle) => compact('handle'), ['read_orders', 'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts'])]]]);
        }
        expect($request['query'])->toBe(MarketplaceHostedShopify::CART);
        $live->carts++;
        $line = $request['variables']['input']['lines'][0];

        return Http::response(['data' => ['cartCreate' => ['userErrors' => [], 'warnings' => $live->warnings ?? [], 'cart' => ['id' => 'gid://shopify/Cart/test',
            'checkoutUrl' => 'https://'.$domain.'/checkout/fixture', 'lines' => ['nodes' => [['quantity' => $line['quantity'],
                'merchandise' => ['id' => $line['merchandiseId'], 'availableForSale' => $live->cartAvailable ?? true, 'price' => ['currencyCode' => 'USD', 'amount' => '12.00']]]]]]]]]);
    });
});

it('checks a workspace owner and binding without sharing, adding the mirror or bypassing checkout consent', function () {
    $this->artisan('marketplace:shopify-stock', $this->args)->expectsOutputToContain('preview')->assertSuccessful();
    expect(Operation::where('kind', 'shopify_location_stock')->exists())->toBeFalse();
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->artisan('marketplace:shopify-stock', ['--owner' => $other->id, '--bind' => true] + $this->args)->assertFailed();
    ($this->bind)();
    ($this->bind)();
    expect(Operation::where('kind', 'shopify_location_stock')->count())->toBe(1);
    $this->get($this->detail)->assertOk()->assertSee('In stock at Forest Fixture')->assertDontSee('Shop this product')->assertDontSee('9988');
    expect(ChannelVariant::count())->toBe(0)->and(Checkout::count())->toBe(0)->and($this->source->fresh()->inventory_quantity)->toBe(6)
        ->and($this->listing->fresh()->stock_quantity)->toBe(0);
    $this->live->available = 0;
    $this->get($this->detail)->assertOk()->assertSee('Sold out')->assertDontSee('Shop this product');
    $this->live->offline = true;
    $this->get($this->detail)->assertOk()->assertSee('Stock unavailable')->assertDontSee('Shop this product');
});

it('shows reviewed studio hours only for a verified available option without changing checkout', function () {
    $this->travelTo('2026-12-21 15:00:00 UTC');
    $settings = app(\App\Services\Marketplace\MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => ['studio_pickups' => [$this->maker->id => [
        'tenant_id' => $this->maker->tenant_id, 'maker_slug' => 'forest-fixture', 'product_slug' => 'trimmer',
        'listing_id' => $this->listing->id, 'variant_gid' => 'gid://shopify/ProductVariant/12345',
        'location_gid' => 'gid://shopify/Location/9988', 'address' => '1 Test St', 'time_zone' => 'America/New_York',
        'regular_hours' => 'Mon–Thu, 9 a.m.–noon Eastern', 'closed_dates' => ['2026-12-24'],
        'google_maps' => 'https://www.google.com/maps/place/Example', 'reviewed_on' => '2026-12-19',
    ]]]]);
    $this->get($this->detail)->assertOk()->assertDontSee('Studio pickup hours');
    $this->artisan('marketplace:shopify-stock', ['location' => '9989', '--bind' => true] + $this->args)
        ->expectsOutputToContain('Verify the Shopify option and location')->assertFailed();
    ($this->bind)();
    $this->get($this->detail)->assertOk()->assertSee('Studio pickup hours')->assertSee('Closed Dec 24')
        ->assertSee('Wait for your ready notice')->assertDontSee('Shop this product');
    $this->live->available = 0;
    $this->get($this->detail)->assertOk()->assertSee('Sold out')->assertDontSee('Studio pickup hours');
    $this->live->offline = true;
    $this->get($this->detail)->assertOk()->assertSee('Stock unavailable')->assertDontSee('Studio pickup hours');
});

it('uses only the linked location in the maker picker, bag, checkout and resume', function () {
    ($this->bind)();
    $row = ($this->share)();
    $this->get($this->detail)->assertOk()->assertSee('Shop this product');
    $products = app(MakerSalesDirectory::class)->sharedProducts($this->maker, app(StoreProductCards::class));
    expect($products->first()['total'])->toBe(15);
    $picker = $this->host.'/maker/'.$this->maker->id.'/store-catalog?picker=1';
    $this->live->available = 0;
    $this->withSession(['marketplace_identity' => $this->identity->id])->getJson($picker)->assertOk()->assertJsonPath('products.0.variants.0.available', false);
    $this->live->available = 15;
    $this->getJson($picker)->assertOk()->assertJsonPath('products.0.variants.0.available', true);
    $bag = $this->host.'/shop/store/'.$row->id.'/bag';
    $this->post($bag, ['quantity' => 15])->assertRedirect('/cart');
    $this->post($bag, ['quantity' => 1])->assertStatus(423);
    $group = collect($this->get($this->host.'/cart')->assertOk()->viewData('shopGroups'));
    $order = ['group' => $group->keys()->first(), 'key' => $group->first()['key']];
    $this->live->online = 14;
    $this->post($this->host.'/cart/store/checkout', $order)->assertStatus(423);
    expect(Checkout::count())->toBe(0)->and($this->live->carts)->toBe(0);
    $this->live->online = 15;
    $this->post($this->host.'/cart/store/checkout', $order)->assertRedirect('https://'.$this->domain.'/checkout/fixture');
    $this->live->available = 0;
    expect(app(HostedCheckoutResume::class)->url(Checkout::sole(), '127.0.0.1'))->toBeNull()
        ->and($this->live->carts)->toBe(1)->and($this->source->fresh()->inventory_quantity)->toBe(6);
});

it('counts one shared option exactly once across direct and retail pickers', function () {
    ($this->bind)();
    $row = ($this->share)();
    $install = Operation::create(['uuid' => Str::uuid()->toString(), 'kind' => 'mm_direct_store_install', 'status' => 'connected',
        'subject_id' => $this->maker->id, 'payload' => ['domain' => $this->domain]]);
    ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $install->id, 'shop_domain' => $this->domain,
        'product_id' => '111', 'variant_id' => '12345', 'title' => 'Trimmer', 'visible' => true, 'checked_at' => now(),
        'snapshot' => ['option' => 'Small', 'available' => true, 'price_cents' => 1200]]);
    $products = app(MakerSalesDirectory::class)->sharedProducts($this->maker, app(StoreProductCards::class));
    expect($products->first()['quantities'])->toHaveCount(2)->and($products->first()['total'])->toBe(15);
    $this->live->available = 0;
    $preview = app(DirectShopifyCatalog::class)->preview($install);
    expect($preview['items'][0]['available'])->toBeFalse()->and($preview['items'][0]['quantity'])->toBe(0);
});

it('refuses a cart that lost availability between the inventory read and Shopify checkout', function () {
    ($this->bind)();
    $row = ($this->share)();
    $this->post($this->host.'/shop/store/'.$row->id.'/bag', ['quantity' => 1])->assertRedirect('/cart');
    $group = collect($this->get($this->host.'/cart')->assertOk()->viewData('shopGroups'));
    $order = ['group' => $group->keys()->first(), 'key' => $group->first()['key']];
    $this->live->warnings = [['code' => 'MERCHANDISE_OUT_OF_STOCK']];
    $this->post($this->host.'/cart/store/checkout', $order)->assertStatus(409);
    $this->live->warnings = [];
    $this->live->cartAvailable = false;
    $this->post($this->host.'/cart/store/checkout', $order)->assertStatus(409);
    expect(Checkout::sole()->provider_cart)->toBeNull()->and($this->listing->fresh()->stock_quantity)->toBe(0);
});

it('fails closed on changed store credentials, ownership, source mappings, price and provider data', function () {
    ($this->bind)();
    $row = ($this->share)();
    $stock = app(ShopifyLocationStock::class);
    expect($stock->allows($row, 15))->toBeTrue()->and($stock->allows($row, 16))->toBeFalse();
    foreach (['product.id' => 'gid://shopify/Product/999', 'inventoryItem.id' => 'gid://shopify/InventoryItem/999', 'inventoryItem.tracked' => false,
        'inventoryItem.inventoryLevel.location.id' => 'gid://shopify/Location/999', 'inventoryItem.inventoryLevel.location.fulfillsOnlineOrders' => false,
        'inventoryItem.inventoryLevel.quantities' => [], 'price' => '12.50', 'inventoryPolicy' => 'CONTINUE'] as $field => $value) {
        $this->live->override = [$field => $value];
        expect($stock->allows($row, 1))->toBeFalse();
    }
    $this->live->override = [];
    $this->store->update(['installed_at' => null]);
    expect($stock->allows($row, 1))->toBeFalse();
    $this->store->update(['installed_at' => now()]);
    $row->product_id = '5678';
    expect($stock->allows($row, 1))->toBeFalse();
    $row->refresh();
    WebsiteCatalogSourceMapping::where('source_type', 'product')->update(['source_gid' => 'gid://shopify/Product/78327']);
    expect($stock->allows($row, 1))->toBeFalse();
});

it('blocks native sales until an explicitly retired offer and a fresh physical count', function () {
    ($this->bind)();
    $listing = $this->listing;
    request()->setLaravelSession(app('session')->driver());
    $stock = app(MarketplaceStock::class);
    expect(fn () => app(MarketplaceCatalog::class)->approve($listing, $this->owner))->toThrow(HttpException::class, 'Shopify stock')
        ->and(fn () => app(MarketplaceCatalog::class)->allocate($listing, 1, $stock->location($listing, 'shipping'), Str::uuid()->toString(), $this->owner, null))->toThrow(HttpException::class, 'Shopify stock')
        ->and(fn () => app(MarketplaceCheckout::class)->add(request(), $listing, 1, 'shipping'))->toThrow(HttpException::class, 'Shopify stock')
        ->and(fn () => $stock->adjust($listing, $stock->location($listing, 'shipping'), 1))->toThrow(HttpException::class, 'Shopify stock');
    $this->artisan('marketplace:shopify-stock', $this->args + ['--release' => true])->assertFailed();
    $this->live->override = ['product.status' => 'ARCHIVED'];
    $this->artisan('marketplace:shopify-stock', $this->args + ['--release' => true])->assertFailed();
    $this->source->update(['inventory_quantity' => 0]);
    $this->artisan('marketplace:shopify-stock', $this->args + ['--release' => true])->assertSuccessful();
    ShopifyLocationStock::guardNative($listing);
    expect($listing->fresh()->status)->toBe('pending')->and($listing->fresh()->stock_quantity)->toBe(0);
});

it('offers only the approved native listing after retirement and a fresh allocation', function () {
    ($this->bind)();
    $listing = $this->listing;
    config(['marketplace_editorial_shop.products.0.native_listing_slug' => $listing->slug]);
    $this->live->override = ['product.status' => 'ARCHIVED'];
    $this->source->update(['inventory_quantity' => 0]);
    $this->artisan('marketplace:shopify-stock', $this->args + ['--release' => true])->assertSuccessful();

    // Even a late Shopify refresh and valid channel terms must not reopen a retired offer.
    $row = ($this->share)();
    $this->live->override = [];
    expect(app(StoreOrderChannels::class)->ready($row))->toBeFalse();
    $this->post($this->host.'/shop/store/'.$row->id.'/bag', ['quantity' => 1])->assertStatus(423);
    $this->mock(MarketplaceNativeCheckout::class)->shouldReceive('blockers')->andReturn([]);
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $this->identity, $rates->resolve($listing));
    $listing->update(['images' => ['https://fixture.example.test/photo.jpg'], 'description' => 'Trimmer']);
    $catalog = app(MarketplaceCatalog::class);
    $catalog->approve($listing, $this->owner);
    $this->get($this->detail)->assertOk()->assertDontSee('Shop this product');
    $listing->update(['stock_quantity' => 6]);
    $this->get($this->detail)->assertOk()->assertDontSee('Shop this product');
    $listing->update(['stock_quantity' => 0]);

    $this->source->update(['inventory_quantity' => 3]);
    $catalog->allocate($listing, 3, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), $this->owner, null);
    $url = route('marketplace.public.product', $listing->slug);
    $this->get($this->detail)->assertOk()->assertSee('Shop this product')->assertSee($url, false)
        ->assertDontSee('Stock unavailable')->assertDontSee('/shop/store/'.$row->id.'"', false);
    $other = $listing->fresh()->replicate()->fill(['slug' => 'another-item', 'source_variant_id' => null]);
    $other->save();
    config(['marketplace_editorial_shop.products.0.native_listing_slug' => $other->slug]);
    $this->get($this->detail)->assertOk()->assertDontSee('Shop this product');
    config(['marketplace_editorial_shop.products.0.native_listing_slug' => $listing->slug]);
    $listing->update(['status' => 'pending']);
    $this->get($this->detail)->assertOk()->assertDontSee($url, false)->assertDontSee('Shop this product');
});
