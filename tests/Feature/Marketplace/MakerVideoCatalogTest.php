<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\VideoCatalogSource;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'watch.example.test',
        'marketplace.video_shopify_client_id' => 'catalog-client', 'marketplace.video_shopify_client_secret' => 'fixture-secret']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry', 'story' => 'Candlemakers', 'city' => 'Easley', 'status' => 'approved']);
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $this->maker->id]);
    $this->identity = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['identity_id' => $this->identity->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->identity->id]);
    $this->url = 'https://watch.example.test/maker/'.$this->maker->id.'/video-catalog';
});

it('authorizes an exact shop, selects only published variants and disables the link when stock or connection changes', function (): void {
    $shop = 'candles-fixture.myshopify.com';
    $inStock = true;
    $published = true;
    Http::fake(function ($request) use ($shop, &$inStock, &$published) {
        if (str_ends_with($request->url(), '/admin/oauth/access_token')) {
            expect($request['expiring'])->toBe(1);

            return Http::response(['access_token' => 'fixture-token', 'refresh_token' => 'fixture-refresh', 'expires_in' => 3600, 'scope' => 'read_products']);
        }
        expect($request->url())->toBe('https://'.$shop.'/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['fixture-token'])
            ->and($request['variables']['query'])->toContain('published_status:published');

        return Http::response(['data' => ['shop' => ['currencyCode' => 'CAD'], 'productVariants' => ['nodes' => $published ? [['legacyResourceId' => '871', 'title' => '8 oz',
            'price' => '24.95', 'media' => ['nodes' => [['image' => ['url' => 'https://cdn.shopify.com/candle.jpg']]]],
            'availableForSale' => $inStock, 'product' => ['title' => 'Thru Hike', 'status' => 'ACTIVE', 'onlineStoreUrl' => 'https://candles.test/products/thru-hike']]] : [],
            'pageInfo' => ['hasNextPage' => false]]]]);
    });
    $this->post($this->url.'/shopify', ['shop' => $shop, 'consent' => 1])->assertRedirectContains('https://'.$shop.'/admin/oauth/authorize?');
    $state = session('mm_catalog_oauth.state');
    $callback = 'https://watch.example.test/integrations/video-catalog/shopify/callback';
    $query = ['code' => 'one-use', 'shop' => $shop, 'state' => $state];
    $this->get($callback.'?'.http_build_query($query + ['hmac' => 'wrong']))->assertForbidden();
    $query['hmac'] = hash_hmac('sha256', http_build_query($query, '', '&', PHP_QUERY_RFC3986), 'fixture-secret');
    $this->get($callback.'?'.http_build_query($query))->assertRedirect();
    $this->get($callback.'?'.http_build_query($query))->assertForbidden();
    $source = VideoCatalogSource::sole();
    expect(DB::table($source->getTable())->value('credentials'))->not->toContain('fixture-token');
    $this->get($this->url.'?source='.$source->id)->assertOk()->assertSee('Thru Hike');
    $catalog = app(MakerVideoCatalog::class);
    $key = 'shopify:'.$source->id.':871';
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $this->post($this->url.'/'.$source->id.'/variants', ['variant' => '871', 'action' => 'add'])->assertRedirect();
    $this->get($this->url.'/export')->assertOk()->assertExactJson([['variant_id' => $key, 'label' => 'Thru Hike 8 oz']]);
    $requests = Http::recorded()->count();
    expect($catalog->resolve($this->maker, $key, deferShopify: true))->toMatchArray([
        'check_on_click' => true, 'label' => 'Thru Hike', 'variant' => '8 oz', 'price' => null, 'image' => null,
        'available' => false, 'href' => null, 'preview_url' => null,
    ]);
    Http::assertSentCount($requests);
    $card = $catalog->resolve($this->maker, $key);
    expect($card['href'])->toBe('https://'.$shop.'/products/thru-hike?variant=871')->and($card['available'])->toBeTrue()->and($card['lane'])->toBe('maker_store');
    expect($card)->toMatchArray(['price' => 'CAD 24.95', 'image' => 'https://cdn.shopify.com/candle.jpg', 'variant' => '8 oz', 'preview_url' => null])
        ->and($catalog->resolve($this->maker, $key, deferShopify: true))->toBe($card);
    Http::assertSentCount($requests + 1);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'story' => 'Other', 'city' => 'Other', 'status' => 'approved']);
    expect($catalog->resolve($other, $key))->toBeNull();
    $this->delete('https://watch.example.test/maker/'.$other->id.'/video-catalog/'.$source->id)->assertForbidden();
    $inStock = false;
    Cache::flush();
    expect($catalog->resolve($this->maker, $key)['href'])->toBeNull();
    $published = false;
    Cache::flush();
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $this->delete($this->url.'/'.$source->id)->assertRedirect();
    expect($catalog->resolve($this->maker, $key))->toBeNull();
});

it('omits unverified Shopify photos and prices without changing the live product link', function () {
    $source = VideoCatalogSource::create(['maker_id' => $this->maker->id, 'provider' => 'shopify', 'reference' => 'candles.myshopify.com',
        'credentials' => ['access_token' => 'fixture-token', 'expires_at' => now()->addHour()->timestamp],
        'selections' => [123 => ['label' => 'Pine', 'variant' => '8 oz']]]);
    $key = 'shopify:'.$source->id.':123';
    $node = ['legacyResourceId' => '123', 'title' => '8 oz', 'availableForSale' => true, 'price' => '16.5',
        'product' => ['status' => 'ACTIVE', 'title' => 'Pine', 'onlineStoreUrl' => 'https://candles.test/products/pine',
            'featuredMedia' => ['image' => ['url' => 'https://cdn.shopify.com.evil.test/pine.jpg']]]];
    Http::fakeSequence()
        ->push(['data' => ['productVariants' => ['nodes' => [$node]]]])
        ->push(['data' => ['shop' => ['currencyCode' => 'USD'], 'productVariants' => ['nodes' => [[...$node, 'price' => 'invalid']]]]])
        ->push(['data' => ['shop' => ['currencyCode' => 'USD'], 'productVariants' => ['nodes' => [$node]]]]);
    $catalog = app(MakerVideoCatalog::class);
    foreach ([null, null, '$16.50'] as $price) {
        Cache::flush();
        expect($catalog->resolve($this->maker, $key))->toMatchArray(['available' => true, 'image' => null, 'price' => $price,
            'href' => 'https://candles.myshopify.com/products/pine?variant=123', 'preview_url' => null]);
    }
    Http::assertSentCount(3);
});

it('resolves only selected Everbranch variants in the linked workspace and published site', function (): void {
    $tenant = Tenant::create(['name' => 'Candle studio', 'slug' => 'candle-studio']);
    $this->maker->update(['tenant_id' => $tenant->id]);
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'published', 'public_enabled' => true]);
    $product = WebsiteProduct::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'handle' => 'candle', 'title' => 'Candle',
        'status' => 'active', 'product_type' => 'physical', 'track_inventory' => true, 'media' => ['/images/candle.jpg']]);
    $variant = WebsiteProductVariant::create(['tenant_id' => $tenant->id, 'website_product_id' => $product->id, 'title' => '16 oz', 'price_cents' => 3000, 'inventory_quantity' => 2, 'is_available' => true]);
    $source = VideoCatalogSource::create(['maker_id' => $this->maker->id, 'provider' => 'everbranch', 'reference' => (string) $site->id,
        'selections' => [$variant->id => ['label' => 'Candle', 'variant' => '16 oz']]]);
    $this->mock(ManagedWebsiteService::class, function ($mock) use ($site) {
        $mock->shouldReceive('publicPage')->andReturn(['site' => $site]);
        $mock->shouldReceive('publicHostAllowed')->andReturnTrue();
    });
    $this->mock(WebsiteCommerceService::class)->shouldReceive('checkoutReadiness')->andReturn(['ready' => true]);
    $catalog = app(MakerVideoCatalog::class);
    $key = 'everbranch:'.$site->id.':'.$variant->id;
    $card = $catalog->resolve($this->maker, $key);
    expect($card)->toMatchArray(['variant' => '16 oz', 'price' => '$30.00', 'preview_url' => null])
        ->and($card['href'])->toEndWith('/products/candle?variant='.$variant->id)
        ->and($card['image'])->toBe('https://'.parse_url($card['href'], PHP_URL_HOST).'/images/candle.jpg');
    $variant->update(['inventory_quantity' => 0]);
    expect($catalog->resolve($this->maker, $key)['available'])->toBeFalse();
    $tenant2 = Tenant::create(['name' => 'Second', 'slug' => 'second']);
    $this->maker->update(['tenant_id' => $tenant2->id]);
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $this->maker->update(['tenant_id' => $tenant->id]);
    $product->update(['status' => 'draft']);
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    $source->delete();
    expect($catalog->options($this->maker))->toBe([]);
});

it('shows a local preview only for the maker’s public in-stock listing while paid checkout is disabled', function () {
    $listing = $this->maker->listings()->create(['slug' => 'winter-candle', 'title' => 'Winter candle', 'variant_label' => 'Pine',
        'category' => 'Candles', 'description' => 'Pine', 'price_cents' => 1450, 'status' => 'approved', 'stock_quantity' => 1,
        'images' => ['javascript:alert(1)', '//untrusted.example/candle.jpg', 'https://user:pass@untrusted.example/candle.jpg', '/images/pine.jpg']]);
    $this->mock(MarketplaceRates::class)->shouldReceive('accepted')->andReturnTrue();
    $this->mock(MarketplaceCheckout::class)->shouldReceive('blockers')->andReturn(['Checkout disabled']);
    $catalog = app(MakerVideoCatalog::class);
    $key = 'marketplace:'.$listing->id;
    expect($catalog->resolve($this->maker, $key))->toMatchArray([
        'price' => '$14.50', 'variant' => 'Pine', 'image' => '/images/pine.jpg', 'preview_url' => '/products/winter-candle',
        'available' => false, 'href' => null, 'listing_id' => $listing->id,
    ]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'story' => 'Other', 'city' => 'Other', 'status' => 'approved']);
    expect($catalog->resolve($other, $key))->toBeNull();
    $listing->update(['stock_quantity' => 0, 'images' => ['http://untrusted.example/candle.jpg']]);
    expect($catalog->resolve($this->maker, $key))->toMatchArray(['available' => false, 'preview_url' => null, 'href' => null, 'image' => null]);
    $listing->update(['status' => 'draft', 'stock_quantity' => 1]);
    expect($catalog->resolve($this->maker, $key))->toBeNull();
    Http::assertNothingSent();
});

it('offers only the maker’s approved, reviewed editorial goods as local Studio previews', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    $barrels = Maker::create(['name' => 'Barrels', 'slug' => 'carolina-barrel-co-hrcgig', 'story' => 'Barrels', 'city' => 'Easley', 'status' => 'approved']);
    $catalog = app(MakerVideoCatalog::class);
    $card = $catalog->resolve($this->maker, 'editorial:1');
    expect($card)->toMatchArray([
        'label' => 'Christmas Garland', 'variant' => '16oz Cotton Wick', 'price' => '$30.00', 'image' => config('marketplace_editorial_shop.products.0.photo_url'),
        'lane' => 'preview', 'available' => false, 'href' => null, 'preview_url' => '/shop/goods/modern-forestry-nmeiji/christmas-garland',
    ]);
    expect(collect($catalog->options($this->maker))->keyBy('key')->get('editorial:1'))->toBe($card)
        ->and($catalog->resolve($barrels, 'editorial:3'))->toMatchArray(['price' => 'From $2,199.00', 'affiliate' => true, 'available' => false, 'href' => null])
        ->and($catalog->resolve($barrels, 'editorial:1'))->toBeNull();
    $this->get($this->url.'/export')->assertOk()->assertJsonFragment(['variant_id' => 'editorial:1'])->assertJsonMissing(['variant_id' => 'editorial:3']);
    foreach (['editorial:3', 'editorial:0', 'editorial:01', 'editorial:-1', 'editorial:1:1'] as $key) {
        expect($catalog->resolve($this->maker, $key))->toBeNull();
    }
    $this->maker->update(['status' => 'pending']);
    expect($catalog->resolve($this->maker, 'editorial:1'))->toBeNull()->and($catalog->options($this->maker))->toBeEmpty();
    $this->maker->update(['status' => 'approved']);
    $item = config('marketplace_editorial_shop.products.0');
    config(['marketplace_editorial_shop.products' => [$item, $item]]);
    expect($catalog->resolve($this->maker, 'editorial:1'))->toBeNull()->and($catalog->options($this->maker))->toBeEmpty();
    config(['marketplace_editorial_shop.products' => [[...$item, 'product_url' => 'https://unreviewed.example/products/candle']]]);
    expect($catalog->resolve($this->maker, 'editorial:1'))->toBeNull()->and($catalog->options($this->maker))->toBeEmpty();
    Http::assertNothingSent();
});
