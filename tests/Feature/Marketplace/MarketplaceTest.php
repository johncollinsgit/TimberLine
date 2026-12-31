<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Connection;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\WebhookEvent;
use App\Models\Order as LegacyOrder;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceShopify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test', 'marketplace.operator_user_ids' => [], 'app.url' => 'https://app.theeverbranch.test']);
    // Domain routes are registered from configuration at boot; exercise the real
    // route file with this test's independently configured marketplace host.
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new \Illuminate\Routing\RouteCollection;
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
});

function marketsFixture(bool $testMode = false): array
{
    $identity = Identity::create(['email' => Str::random(10).'@example.test', 'active' => true]);
    $maker = Maker::create(['slug' => 'maker-'.Str::lower(Str::random(8)), 'name' => 'Fictional Upstate Maker', 'city' => 'Easley', 'story' => 'Handmade test goods.', 'status' => 'approved']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'role' => 'owner', 'active' => true]);
    $connection = Connection::create(['uuid' => (string) Str::uuid(), 'shop_domain' => 'mm-fixture.myshopify.com', 'shop_gid' => 'gid://shopify/Shop/100', 'publication_gid' => 'gid://shopify/Publication/200', 'credentials' => ['admin_token' => 'fixture-admin', 'storefront_token' => 'fixture-storefront', 'webhook_secret' => 'fixture-signing-secret', 'checkout_host' => 'mm-fixture.myshopify.com'], 'test_mode' => $testMode, 'verified_at' => now(), 'created_by' => 1]);
    app(MarketplaceAccess::class)->settings()->forceFill(['connection_id' => $connection->id, 'checkout_enabled' => true, 'support_email' => 'support@example.test', 'shipping_policy' => 'Ships in three days.', 'return_policy' => 'Contact support.', 'privacy_policy' => 'Order data is used for fulfillment.', 'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true, 'test_paid_shop_gid' => $connection->shop_gid, 'signed_test_secret_hash' => hash('sha256', 'fixture-signing-secret')]])->save();
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'ceramic-mug-'.Str::lower(Str::random(8)), 'title' => 'Fictional ceramic mug', 'category' => 'Ceramics', 'description' => 'A locally made mug.', 'images' => ['https://example.test/mug.jpg'], 'price_cents' => 5000, 'stock_quantity' => 10, 'shipping' => true, 'status' => 'approved', 'revision' => 1, 'published_revision' => 1, 'connection_id' => $connection->id, 'shopify_product_gid' => 'gid://shopify/Product/300', 'shopify_variant_gid' => 'gid://shopify/ProductVariant/400', 'shopify_inventory_gid' => 'gid://shopify/InventoryItem/500', 'shipping_location_gid' => 'gid://shopify/Location/600']);
    $rate = app(MarketplaceRates::class)->global();
    RateAcceptance::create(['maker_id' => $maker->id, 'rate_id' => $rate->id, 'identity_id' => $identity->id]);

    return compact('identity', 'maker', 'connection', 'listing', 'rate');
}

test('public shopping guides respect each saved operator policy and leave checkout readiness independent', function (): void {
    $site = 'https://marketsandmakers.test/policies/';
    $fallbacks = ['shipping' => 'Buying from a maker’s website', 'return' => 'If you paid on the maker’s website', 'privacy' => 'Browsing and leaving the marketplace'];
    foreach ($fallbacks as $type => $heading) {
        $this->get($site.$type)->assertOk()->assertSeeText($heading)->assertDontSee('mailto:', false);
    }
    $this->assertDatabaseCount('marketplace_settings', 0);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['shipping_policy' => 'Use the approved studio pickup instructions.', 'support_email' => 'help@example.test']);
    $this->get($site.'shipping')->assertOk()->assertSeeText('Use the approved studio pickup instructions.')->assertSee('mailto:help@example.test', false)->assertDontSeeText($fallbacks['shipping']);
    $this->get($site.'return')->assertSeeText($fallbacks['return']);
    $this->get($site.'privacy')->assertSeeText($fallbacks['privacy']);
    expect(app(MarketplaceCheckout::class)->blockers())->toContain('Publish shipping, returns, privacy, and support information.');
    foreach (['return', 'privacy'] as $type) {
        $settings->update([$type.'_policy' => 'Operator <b>'.$type.'</b> policy.']);
        $this->get($site.$type)->assertOk()->assertSee('Operator &lt;b&gt;'.$type.'&lt;/b&gt; policy.', false)->assertDontSeeText($fallbacks[$type]);
    }
    expect($settings->fresh()->checkout_enabled)->toBeFalse()
        ->and(app(MarketplaceCheckout::class)->blockers())->toContain('Checkout is not enabled for the launch yet.');
    $this->get($site.'unknown')->assertNotFound();
});

test('text alert terms and consent disclosures remain visible with a custom marketplace policy', function (): void {
    $site = 'https://marketsandmakers.test/policies/';
    $this->get($site.'terms')->assertOk()
        ->assertSeeTextInOrder(['Terms of Service', 'SMS Terms', 'Evergrove Software LLC', 'Message frequency varies', 'Message and data rates may apply', 'STOP', 'HELP'])
        ->assertSee('href="'.$site.'privacy#text-privacy"', false);

    app(MarketplaceAccess::class)->settings()->update(['privacy_policy' => 'Custom notice.']);
    $this->get($site.'privacy')->assertOk()
        ->assertSeeTextInOrder(['Privacy Policy', 'Custom notice.', 'Mobile numbers and text alerts', 'Evergrove Software LLC', 'Twilio'])
        ->assertSeeText('We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.')
        ->assertSee('href="'.$site.'terms"', false);
});

test('Shopify privacy disclosures and the request link remain public alongside an operator policy', function (): void {
    $site = 'https://marketsandmakers.test';
    $privacy = $site.'/policies/privacy';
    $notice = 'Connecting a Shopify store';

    $this->get($privacy)->assertOk()
        ->assertSeeText($notice)
        ->assertSeeText('IP address and a checkout reference')
        ->assertSeeText('calculate commissions')
        ->assertSeeText('Access and deletion requests')
        ->assertSee('href="'.$site.'/help">Help &amp; Support</a>', false);
    $this->get($site.'/help')->assertOk()
        ->assertSeeText('Sign in to send a private request and get a reference number.')
        ->assertSee('href="'.route('marketplace.public.account').'">Sign in</a>', false);
    $this->assertDatabaseCount('marketplace_settings', 0);

    app(MarketplaceAccess::class)->settings()->update(['privacy_policy' => 'Our marketplace policy.']);
    $this->get($privacy)->assertOk()->assertSeeTextInOrder(['Our marketplace policy.', $notice, 'Access and deletion requests']);
    foreach (['shipping', 'return'] as $type) {
        $this->get($site.'/policies/'.$type)->assertOk()->assertDontSeeText($notice);
    }
});

test('home presents destinations while legacy feed links keep their original intent', function (): void {
    $site = 'https://marketsandmakers.test';
    $fixture = marketsFixture();
    $this->get($site.'/')->assertOk()->assertSee('data-home-choices')->assertSee('Real Local Stories')->assertDontSee('id="feed"', false);
    foreach (['/stories', '/?feed=following', '/?posts=2', '/?preview=community'] as $path) {
        $this->get($site.$path)->assertOk()->assertSee('id="feed"', false)->assertDontSee('data-home-choices');
    }
    $this->withSession(['marketplace_identity' => $fixture['identity']->id])->get($site.'/')->assertSee('data-home-choices');
    $this->get($site.'/?q=mug')->assertRedirect($site.'/shop?q=mug');
});

function marketsCheckout(array $fixture, int $quantity = 1, string $group = 'shipping'): Checkout
{
    $listing = $fixture['listing'];
    $rate = app(MarketplaceRates::class)->resolve($listing);

    return Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'guest-fixture'), 'connection_id' => $fixture['connection']->id, 'group_key' => $group, 'status' => 'ready', 'snapshot' => ['lines' => app(MarketplaceRates::class)->allocateOrderFees([['cart_key' => $listing->id.':'.$group, 'listing_id' => $listing->id, 'maker_id' => $listing->maker_id, 'quantity' => $quantity, 'title' => $listing->title, 'variant_gid' => $listing->shopify_variant_gid, 'location_gid' => $listing->shipping_location_gid, ...app(MarketplaceRates::class)->checkoutAmounts($listing, $rate)]]), 'subsidy_limit_cents' => 0], 'expires_at' => now()->addDays(10)]);
}

function marketsProvider(Checkout $checkout, int $discount = 0): array
{
    $gross = collect($checkout->snapshot['lines'])->sum(fn ($line) => $line['price_cents'] * $line['quantity']);
    $shipping = $checkout->group_key === 'shipping' ? 600 : 0;
    $total = $gross - $discount + $shipping;
    $lines = [];
    $fos = [];
    foreach ($checkout->snapshot['lines'] as $index => $line) {
        $gid = 'gid://shopify/LineItem/'.(700 + $index);
        $lines[] = ['id' => $gid, 'title' => $line['title'], 'quantity' => $line['quantity'], 'variant' => ['id' => $line['variant_gid']], 'customAttributes' => [['key' => '_mm_line', 'value' => $line['cart_key']]], 'originalUnitPriceSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal($line['price_cents'])]], 'discountedTotalSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal($line['price_cents'] * $line['quantity'] - ($index === 0 ? $discount : 0))]]];
        $fos[] = ['id' => 'gid://shopify/FulfillmentOrder/'.(800 + $index), 'status' => 'OPEN', 'assignedLocation' => ['location' => ['id' => $line['location_gid']]], 'deliveryMethod' => ['methodType' => $checkout->group_key === 'shipping' ? 'SHIPPING' : 'PICK_UP'], 'lineItems' => ['nodes' => [['id' => 'gid://shopify/FulfillmentOrderLineItem/'.(850 + $index), 'remainingQuantity' => $line['quantity'], 'lineItem' => ['id' => $gid]]], 'pageInfo' => ['hasNextPage' => false]]];
    }

    return ['id' => 'gid://shopify/Order/900', 'name' => '#MM1001', 'test' => $checkout->connection->test_mode, 'email' => 'buyer@example.test', 'currencyCode' => 'USD', 'displayFinancialStatus' => 'PAID', 'taxesIncluded' => false, 'customAttributes' => [['key' => '_mm_checkout', 'value' => $checkout->uuid]], 'shippingAddress' => ['name' => 'Fictional Buyer', 'address1' => '100 Test Street', 'city' => 'Easley', 'provinceCode' => 'SC', 'zip' => '29640', 'countryCodeV2' => 'US'], 'totalPriceSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal($total), 'currencyCode' => 'USD']], 'totalTaxSet' => ['shopMoney' => ['amount' => '0.00']], 'shippingLines' => ['nodes' => $shipping ? [['discountedPriceSet' => ['shopMoney' => ['amount' => '6.00']]]] : [], 'pageInfo' => ['hasNextPage' => false]], 'transactions' => [['id' => 'gid://shopify/OrderTransaction/950', 'status' => 'SUCCESS', 'kind' => 'SALE', 'gateway' => 'shopify_payments', 'amountSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal($total)]]]], 'lineItems' => ['nodes' => $lines, 'pageInfo' => ['hasNextPage' => false]], 'fulfillmentOrders' => ['nodes' => $fos, 'pageInfo' => ['hasNextPage' => false]], 'fulfillments' => [], 'refunds' => []];
}

function marketsFulfilled(array $provider): array
{
    $provider['fulfillments'] = [['id' => 'gid://shopify/Fulfillment/1000', 'status' => 'SUCCESS', 'trackingInfo' => [['number' => 'TEST123', 'url' => 'https://example.test/tracking']], 'fulfillmentLineItems' => ['nodes' => array_map(fn ($line) => ['quantity' => $line['quantity'], 'lineItem' => ['id' => $line['id']]], $provider['lineItems']['nodes']), 'pageInfo' => ['hasNextPage' => false]]]];

    return $provider;
}

function marketsRefund(array $provider, int $quantity = 1): array
{
    $provider['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
    $provider['refunds'] = [['id' => 'gid://shopify/Refund/1100', 'totalRefundedSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal(5000 * $quantity)]], 'refundShippingLines' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]], 'refundLineItems' => ['nodes' => [['quantity' => $quantity, 'lineItem' => ['id' => $provider['lineItems']['nodes'][0]['id']]]], 'pageInfo' => ['hasNextPage' => false]], 'transactions' => ['nodes' => [['status' => 'SUCCESS', 'kind' => 'REFUND', 'amountSet' => ['shopMoney' => ['amount' => MarketplaceShopify::decimal(5000 * $quantity)]]]], 'pageInfo' => ['hasNextPage' => false]]]];

    return $provider;
}

test('only the independently configured marketplace host serves the storefront and isolates app routes', function (): void {
    marketsFixture();
    $this->get('https://marketsandmakers.test/')->assertOk()->assertSee('data-home-choices')->assertSee('Shop Online');
    $this->get('https://marketsandmakers.test/login')->assertNotFound();
    $this->get('https://marketsandmakers.test/marketplace/operations')->assertNotFound();
    $this->get('https://unrelated.invalid/products/ceramic-mug')->assertNotFound();
    config(['marketplace.enabled' => false]);
    $this->get('https://marketsandmakers.test/')->assertNotFound();
});

test('selling fees describe both checkout paths without quoting examples or accepting pricing input', function () {
    $site = 'https://marketsandmakers.test';
    foreach (['/sell', '/seller-fees', '/seller-fees?price[]=19.99&quantity=3&plan=retail'] as $path) {
        $this->get($site.$path)->assertOk()->assertSee('10% per sale')->assertSee('3% + 25¢ per order')
            ->assertSee('No per-item fee')->assertDontSee('20¢')->assertSee('7.5% marketplace fee')->assertDontSee('name="price"', false)
            ->assertDontSee('calculator')->assertDontSee('Your estimate');
    }
    $this->get($site.'/seller-fees')->assertSee('When shoppers pay your Shopify store')
        ->assertSee('referral carries no marketplace sale fee')->assertSee('negotiated rates');
});

test('returning applicants resume the question needing attention without losing their entries', function () {
    $site = 'https://marketsandmakers.test/sell';
    $id = Identity::create(['email' => 'candidate@fixture.test', 'active' => true]);
    $application = ['name' => 'Little Studio', 'city' => 'Easley', 'story' => 'Local pots'];
    $this->withSession(['marketplace_identity' => $id->id])->get($site)->assertSee('data-maker-guide="website"', false);
    $this->from($site)->post($site, [...$application, 'story' => ''])->assertSessionHasErrors('story');
    $this->get($site)->assertSee('data-maker-guide="profile"', false)->assertSee('Little Studio');
    $this->post($site, $application)->assertSessionHasErrors('maker_promise');
    $this->get($site)->assertSee('data-maker-guide="review"', false)->assertSee('Local pots');
    expect(Maker::count())->toBe(0);
});

test('shop filters and saved searches open the dedicated shop with approved goods', function (): void {
    $visible = marketsFixture();
    $hidden = marketsFixture();
    $hidden['maker']->update(['status' => 'pending']);
    $hidden['listing']->update(['title' => 'Hidden ceramic mug']);
    $base = 'https://marketsandmakers.test';
    $filters = ['q' => 'mug', 'category' => 'Ceramics', 'delivery' => 'shipping', 'city' => 'Easley'];

    $this->get($base.'/?'.http_build_query($filters))->assertRedirect(route('marketplace.public.shop', $filters));
    $this->get($base.'/shop?'.http_build_query($filters))
        ->assertOk()->assertViewIs('marketplace.shop')
        ->assertSee($visible['listing']->title)->assertDontSee('Hidden ceramic mug');
    $this->get($base.'/shop?delivery=pickup')
        ->assertOk()->assertDontSee($visible['listing']->title)->assertSee('Explore all goods');
    config(['marketplace.checkout_enabled' => false]);
    $this->get($base.'/makers/'.$visible['maker']->slug.'?section=products')
        ->assertOk()->assertSee('/products/'.$visible['listing']->slug)->assertDontSee('Preview and save')->assertDontSee('class="product-tag">Ships to you', false);
    $this->get($base.'/products/'.$visible['listing']->slug)->assertOk()->assertSee('Online ordering is unavailable');
});

test('the empty native shop offers real maker products and respects price, category and fulfillment filters', function (): void {
    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville', 'story' => 'Local test maker.', 'status' => 'approved']);
    $base = 'https://marketsandmakers.test/shop';
    $this->get($base)->assertOk()->assertSee('Shop by category')->assertSee('Christmas Garland')->assertDontSee('Preview and save')
        ->assertSee('aria-label="Visit Modern Forestry"', false)->assertDontSee('16oz Cotton Wick')->assertSee('/shop/goods/modern-forestry-nmeiji/christmas-garland')
        ->assertSee('Search goods or makers')->assertDontSee('The good things are on their way.')->assertDontSee('✳');
    $this->get($base.'?q=garland&budget=50')->assertOk()->assertViewHas('storeGoods', fn ($items) => $items->pluck('title')->all() === ['Christmas Garland']);
    $this->get($base.'?q=garland&budget=25')->assertOk()->assertSee('No matching goods today.')->assertViewHas('storeGoods', fn ($items) => $items->isEmpty());
    $this->get($base.'/category/wax-melts')->assertOk()->assertViewHas('storeGoods', fn ($items) => $items->isNotEmpty() && $items->every(fn ($item) => $item['category_slug'] === 'wax-melts'));
    $this->get($base.'?delivery=pickup')->assertOk()->assertViewHas('storeGoods', fn ($items) => $items->isEmpty());
    $this->get('https://marketsandmakers.test/cart')->assertOk()->assertSee('/images/marketplace/markets-makers-mark.png')->assertDontSee('✳');
    $maker->update(['status' => 'suspended']);
    $this->get($base)->assertOk()->assertDontSee('Christmas Garland')->assertDontSee('theforestrystudio.com/products', false);
});

test('a shopper can move between goods, the public people behind a maker, approved market appearances and community', function (): void {
    $base = 'https://marketsandmakers.test';
    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville', 'story' => 'Fixture', 'status' => 'approved']);
    $person = Maker::create(['name' => 'John Collins', 'slug' => 'john-collins-moloul', 'city' => 'Powdersville', 'story' => 'Fixture', 'status' => 'approved']);
    $market = \App\Models\Marketplace\Market::create(['name' => 'December Market', 'slug' => 'december-market', 'address' => 'Market Road', 'created_by' => 1, 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'status' => 'published']);
    \App\Models\Marketplace\MarketSource::create(['market_id' => $market->id, 'source_key' => 'december-market-test',
        'source_url' => 'https://example.test/december-market', 'verified_on' => now()->toDateString(),
        'latitude' => 34.923400, 'longitude' => -82.437500, 'content_hash' => hash('sha256', 'december-market-test')]);
    $market->makers()->attach($maker, ['status' => 'approved']);
    $good = '/shop/goods/'.$maker->slug.'/christmas-garland';
    $profile = '/makers/'.$maker->slug;
    $this->get($base.'/shop')->assertOk()->assertSee($good, false);
    $this->get($base.$good)->assertOk()->assertSee('data-product-markets', false)
        ->assertSee('data-product-market-map', false)->assertSee('data-lat="34.9234', false)
        ->assertSee('December Market')->assertDontSee('/makers/'.$person->slug, false);
    $owner = \App\Models\Marketplace\Identity::create(['email' => 'journey-owner@example.test', 'active' => true]);
    foreach ([$maker, $person] as $page) {
        \App\Models\Marketplace\Membership::create(['maker_id' => $page->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    }
    $personSetting = $base.'/maker/'.$maker->id.'/profile/person';
    $this->withSession(['marketplace_identity' => $owner->id])->post($personSetting, ['mode' => 'page', 'page_id' => $person->id])->assertRedirect();
    $this->get($base.$good)->assertOk()->assertSee('16oz Cotton Wick')->assertSee($profile, false)
        ->assertSee('/makers/'.$person->slug, false)->assertSee('/markets/december-market', false)
        ->assertSee('/community?maker='.$maker->slug, false)->assertDontSee('theforestrystudio.com/products/christmas-garland?variant=', false);
    $this->get($base.$profile)->assertOk()->assertSee($good, false)->assertSee('/makers/'.$person->slug, false);
    $this->get($base.'/makers/'.$person->slug)->assertOk()->assertSee($profile, false)->assertSee($good, false);
    $this->get($base.$profile.'?section=products')->assertOk()->assertSee($good, false)->assertDontSee('id="maker-posts"', false);
    $this->get($base.$profile.'?section=markets')->assertOk()->assertSee('/markets/december-market', false)->assertDontSee('id="maker-goods"', false);
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'market-candle', 'title' => 'Market candle',
        'category' => 'Candles', 'description' => 'Fixture candle', 'images' => [], 'price_cents' => 3000,
        'shipping' => true, 'status' => 'approved']);
    $this->get($base.'/products/'.$listing->slug)->assertOk()->assertSee('data-product-market-map', false)
        ->assertSee('data-lng="-82.4375', false)->assertSee('/markets/december-market', false);
    $this->get($base.'/markets/december-market')->assertOk()->assertSee($profile, false);
    $this->withSession(['marketplace_identity' => null])->get($base.'/community?maker='.$maker->slug)->assertOk()->assertSee('Sign in to comment or like');
    $market->makers()->updateExistingPivot($maker, ['status' => 'requested']);
    $this->withSession(['marketplace_identity' => $owner->id])->post($personSetting, ['mode' => 'off'])->assertRedirect();
    $this->get($base.$good)->assertOk()->assertDontSee('/markets/december-market', false)->assertDontSee('/makers/'.$person->slug, false);
    $this->get($base.'/shop/goods/'.$maker->slug.'/missing')->assertNotFound();
    $maker->update(['status' => 'suspended']);
    $this->get($base.$good)->assertNotFound();
});

test('photographed categories have shareable filtered pages and preserve maker-entered categories', function (): void {
    $goods = marketsFixture();
    $goods['listing']->update(['category' => 'Pottery']);
    $other = marketsFixture();
    $other['listing']->update(['category' => 'Plant stands', 'title' => 'Plant stand fixture']);
    $base = 'https://marketsandmakers.test/shop';
    $this->get($base.'?q=mug&delivery=shipping')->assertOk()->assertSee('/images/marketplace/categories/ceramics.jpg', false)
        ->assertDontSee('/shop/category/art-prints', false)->assertDontSee('/shop/category/candles', false)
        ->assertSee('shop/category/ceramics?q=mug&amp;delivery=shipping', false)->assertSee('/shop/category/plant-stands', false);
    $page = $this->get($base.'/category/ceramics?delivery=shipping&q=mug')->assertOk()
        ->assertSee('<h1>Ceramics</h1>', false)->assertSee($goods['listing']->title)->assertDontSee('Plant stand fixture');
    expect($page->viewData('filters'))->toMatchArray(['q' => 'mug', 'delivery' => 'shipping', 'category' => 'Ceramics']);
    $this->get($base.'/category/plant-stands')->assertOk()->assertSee('Plant stand fixture')->assertDontSee($goods['listing']->title);
    $this->get($base.'/category/ceramics?delivery=pickup')->assertOk()->assertDontSee($goods['listing']->title);
    $this->get($base.'/category/candles')->assertOk()->assertSee('No products here yet.');
    $this->get($base.'/category/unknown-shelf')->assertNotFound();
});

test('the dedicated makers directory paginates approved shops and accepts saved directory links', function (): void {
    $profile = ['city' => 'Easley', 'story' => 'Fictional textile studio.'];
    for ($i = 1; $i <= 9; $i++) {
        Maker::create([...$profile, 'slug' => 'weaver-'.$i, 'name' => 'Weaver '.$i, 'status' => 'approved']);
    }
    Maker::create([...$profile, 'slug' => 'unlisted', 'name' => 'Unlisted maker', 'status' => 'pending']);
    $base = 'https://marketsandmakers.test';

    $this->get($base.'/makers')->assertOk()->assertViewIs('marketplace.makers')
        ->assertSee('Weaver 1')->assertDontSee('Weaver 9')->assertDontSee('Unlisted maker')
        ->assertSee($base.'/makers?page=2', false);
    $this->get($base.'/?makers=2')->assertRedirect(route('marketplace.public.makers', ['page' => 2]));
    $this->get($base.'/makers?page=2')->assertOk()->assertSee('Weaver 9')->assertDontSee('Weaver 1');
});

test('maker cards prefer the current public shop photo and a complete short introduction', function () {
    $base = 'https://marketsandmakers.test/makers';
    $maker = Maker::create(['slug' => 'fern-pottery', 'name' => 'Fern Pottery', 'status' => 'approved',
        'city' => 'Easley', 'image_url' => '/old-image.jpg', 'story' => 'Previous introduction.',
        'private_details' => ['note' => 'Private detail', 'public_profile' => [
            'practice' => 'We throw bowls by hand. The longer story stays in the shop.',
            'photos' => ['2a13fa02-f88e-4fd0-ba43-bb6e9c02757a' => 'Pottery', '9fe41ed9-3fb1-4d81-875f-07345a763376' => 'Cups'],
        ]]]);
    $this->get($base)->assertOk()->assertSee('/fern-pottery/photos/2a13fa02-f88e-4fd0-ba43-bb6e9c02757a')
        ->assertSeeText('We throw bowls by hand.')->assertDontSeeText('The longer story')
        ->assertDontSeeText('Private detail')->assertDontSeeText('Previous introduction.');
    $maker->update(['private_details' => [], 'story' => 'Fresh pottery for the table.']);
    $this->get($base.'?q=Fern')->assertOk()->assertSee('/old-image.jpg')
        ->assertSeeText('Fresh pottery for the table.')->assertDontSee('2a13fa02-f88e-4fd0-ba43-bb6e9c02757a');
});

test('shoppers can discover new makers, search their town and keep their place when following from the directory', function (): void {
    $fixture = getenv('MAKER_DIRECTORY_FIXTURES');
    if ($fixture) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $capture = function (string $name, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/maker-directory-'.$name.'.html', $response->getContent());
        }
    };
    $base = 'https://marketsandmakers.test/makers';
    $maker = Maker::create(['name' => 'Fern Paper Co.', 'slug' => 'fern-paper-example', 'city' => 'Easley', 'story' => 'Botanical prints and notebooks',
        'approved_at' => now()->subDay(), 'status' => 'approved']);
    Listing::create(['maker_id' => $maker->id, 'title' => 'Botanical print', 'slug' => 'directory-botanical-print', 'status' => 'approved',
        'price_cents' => 2000, 'category' => 'Art prints', 'description' => 'A hand-printed fern.', 'images' => ['/images/marketplace/categories/art-prints.jpg']]);
    Listing::create(['maker_id' => $maker->id, 'title' => 'Private photo', 'slug' => 'directory-private', 'status' => 'pending',
        'price_cents' => 1500, 'category' => 'Art prints', 'description' => 'An unpublished print.', 'images' => ['/images/marketplace/categories/holiday.jpg']]);
    $local = Maker::create(['name' => 'River Loom', 'slug' => 'river-loom-example', 'city' => 'Easley', 'story' => 'Handwoven textiles',
        'approved_at' => now()->subDays(2), 'status' => 'approved', 'image_url' => '/images/marketplace/categories/handwoven.jpg']);
    Maker::create(['name' => 'Juniper Clay', 'slug' => 'juniper-clay-example', 'city' => 'Pickens', 'story' => 'Stoneware for the table',
        'approved_at' => now()->subHours(12), 'status' => 'approved', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    Maker::create(['name' => 'Old Oak Studio', 'slug' => 'old-oak-example', 'city' => 'Easley', 'story' => 'Woodwork', 'status' => 'approved',
        'approved_at' => now()->subDay(), 'created_at' => now()->subDays(50), 'image_url' => '/images/marketplace/categories/houses.jpg']);
    Maker::create(['name' => 'Pending Clay', 'slug' => 'pending-clay-example', 'city' => 'Easley', 'status' => 'pending', 'story' => 'Not listed']);
    $all = $this->get($base)->assertOk();
    $capture('all', $all->assertSeeText('Visit shop')->assertSee('/images/marketplace/categories/art-prints.jpg')
        ->assertDontSee('/images/marketplace/categories/holiday.jpg')->assertSeeText('Old Oak Studio')->assertDontSeeText('Pending Clay')
        ->assertDontSeeText('My town'));
    $capture('new', $this->get($base.'?view=new')->assertOk()->assertSeeInOrder(['Juniper Clay', 'Fern Paper Co.', 'River Loom'])
        ->assertDontSeeText('Old Oak Studio')->assertDontSeeText('Pending Clay'));
    $capture('shop', $this->get($base.'/'.$maker->slug)->assertOk()->assertSeeText('Fern Paper Co.'));
    $shopper = Identity::create(['email' => 'local-viewer@example.test', 'active' => true]);
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $shopper->id, 'town' => 'easley']);
    $blocked = Identity::create(['email' => 'blocked-studio@example.test', 'active' => true]);
    Membership::create(['maker_id' => $local->id, 'identity_id' => $blocked->id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $shopper->id, 'high_id' => $blocked->id, 'low_blocked' => true]);
    $this->withSession(['marketplace_identity' => $shopper->id]);
    $capture('local', $this->get($base.'?view=local')->assertOk()->assertSeeText('Fern Paper Co.')
        ->assertSeeText('Old Oak Studio')->assertDontSeeText('Juniper Clay')->assertDontSeeText('River Loom')->assertDontSee('q=easley'));
    $capture('miss', $this->get($base.'?view=local&q=missing')->assertOk()->assertSeeText('No makers found')
        ->assertSeeText('New shops to try')->assertSeeInOrder(['Fern Paper Co.', 'Juniper Clay'])->assertDontSeeText('River Loom'));
    $this->get($base.'?q=Fern')->assertOk()->assertSeeText('Fern Paper Co.')->assertSeeText('New shops to try')->assertSeeText('Juniper Clay');
    $follow = $base.'/'.$maker->slug.'/follow';
    $context = ['directory' => ['view' => 'local', 'q' => 'missing', 'page' => 1]];
    $return = $base.'?view=local&q=missing#maker-'.$maker->id;
    $this->post($follow, ['following' => 1, ...$context])->assertRedirect($return);
    $capture('following', $this->get($return)->assertOk()->assertSee('aria-pressed="true"', false)->assertSeeText('Following'));
    $this->post($follow, ['following' => 0, ...$context])->assertRedirect($return);
    expect(DB::table('marketplace_maker_follows')->where('identity_id', $shopper->id)->count())->toBe(0);
    $this->post($base.'/'.$local->slug.'/follow', ['following' => 1, ...$context])->assertNotFound();
    Http::assertNothingSent();
});

test('guest cart groups shipping and pickup while checkout remains disabled by default', function (): void {
    $f = marketsFixture();
    $pickup = PickupLocation::create(['name' => 'Fictional Saturday Market', 'address' => 'Test location', 'instructions' => 'Saturday morning', 'shopify_location_gid' => 'gid://shopify/Location/600', 'active' => true]);
    $f['listing']->update(['pickup_location_ids' => [$pickup->id]]);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'pickup:'.$pickup->id])->assertRedirect('/cart');
    config(['marketplace.checkout_enabled' => false]);
    $this->get('https://marketsandmakers.test/cart')->assertOk()->assertSee('2 checkout groups')->assertSee('Fictional Saturday Market')->assertSee('Checkout opens soon');
    Http::assertNothingSent();
});

test('a guest can begin an idempotent server-priced Shopify cart without an account', function (): void {
    $f = marketsFixture();
    $f['listing']->update(['lead_time' => 'Ships in 2 business days']);
    Http::fake(function ($request) use ($f) {
        if (str_contains($request['query'], 'MarketplaceInventory')) {
            return Http::response(['data' => ['inventoryItem' => ['inventoryLevels' => ['nodes' => [['location' => ['id' => $f['listing']->shipping_location_gid], 'quantities' => [['name' => 'available', 'quantity' => 10]]]], 'pageInfo' => ['hasNextPage' => false]]]]]);
        }

        return Http::response(['data' => ['cartCreate' => ['cart' => ['id' => 'gid://shopify/Cart/fixture?key=private', 'checkoutUrl' => 'https://mm-fixture.myshopify.com/checkouts/fixture', 'cost' => ['subtotalAmount' => ['amount' => '100.00', 'currencyCode' => 'USD']], 'lines' => ['nodes' => [['quantity' => 2, 'merchandise' => ['id' => $f['listing']->shopify_variant_gid]]]]], 'userErrors' => []]]]);
    });
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 2, 'group' => 'shipping']);
    $uuid = (string) Str::uuid();
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => $uuid, 'price_cents' => 1])->assertRedirect('https://mm-fixture.myshopify.com/checkouts/fixture');
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => $uuid])->assertRedirect('https://mm-fixture.myshopify.com/checkouts/fixture');
    expect(Checkout::count())->toBe(1)->and(Checkout::first()->snapshot['lines'][0]['maker_total_cents'])->toBe(8675)->and(Order::count())->toBe(0);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => str_contains($request['query'], 'MarketplaceCart') && $request['variables']['input']['lines'][0]['quantity'] === 2 && ! isset($request['variables']['input']['lines'][0]['price']));
    $checkout = Checkout::sole();
    expect($checkout->snapshot['lines'][0]['lead_time'])->toBe('Ships in 2 business days');
    $f['listing']->update(['lead_time' => 'Ships in 3 weeks']);
    $order = app(MarketplaceOrders::class)->sync($f['connection'], marketsProvider($checkout));
    $buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $buyer->id])->get('https://marketsandmakers.test/account/orders/'.$order->id)
        ->assertOk()->assertSee('Ships in 2 business days')->assertDontSee('Ships in 3 weeks');
});

test('rate precedence and acceptance preserve immutable old checkout earnings', function (): void {
    $f = marketsFixture();
    $rates = app(MarketplaceRates::class);
    $checkout = marketsCheckout($f);
    $makerRate = $rates->revise('maker:'.$f['maker']->id, 'percentage', 1000, 'Founding maker rate', 1);
    expect($rates->resolve($f['listing'])->id)->toBe($makerRate->id)->and($rates->accepted($f['listing']))->toBeFalse();
    $rates->accept($f['maker'], $f['identity'], $makerRate);
    expect($rates->amounts(5000, $makerRate)['maker_cents'])->toBe(4500);
    $productRate = $rates->revise('listing:'.$f['listing']->id, 'fixed', 300, 'Three dollar marketplace fee per unit', 1);
    $rates->accept($f['maker'], $f['identity'], $productRate);
    expect($rates->resolve($f['listing'])->id)->toBe($productRate->id)->and($rates->amounts(5000, $productRate)['maker_cents'])->toBe(4700)->and($checkout->fresh()->snapshot['lines'][0]['maker_cents'])->toBe(4325);
});

test('old signed supplier terms cannot authorize a new rate and old paid snapshots retain their refund basis', function (): void {
    $legacy = \App\Models\Marketplace\RateAgreement::create(['scope_key' => 'global', 'version' => 1, 'kind' => 'percentage', 'value' => 1500, 'terms' => 'Original agreement']);
    $f = marketsFixture();
    $rates = app(MarketplaceRates::class);
    RateAcceptance::where('maker_id', $f['maker']->id)->update(['rate_id' => $legacy->id]);
    expect($f['rate']->version)->toBe(2)->and($rates->accepted($f['listing']))->toBeFalse();
    $rates->accept($f['maker'], $f['identity'], $f['rate']);
    expect($rates->accepted($f['listing']))->toBeTrue();

    $checkout = marketsCheckout($f, 2);
    $snapshot = $checkout->snapshot;
    $line = &$snapshot['lines'][0];
    unset($line['maker_total_cents'], $line['fees'], $line['retail_benefit']);
    $line = [...$line, ...$rates->amounts(5000, $legacy)];
    $checkout->update(['snapshot' => $snapshot]);
    $orders = app(MarketplaceOrders::class);
    $provider = marketsProvider($checkout);
    $orders->sync($f['connection'], $provider);
    $orders->sync($f['connection'], marketsRefund($provider));
    expect(OrderLine::firstOrFail()->maker_total_cents)->toBeNull()
        ->and((string) LedgerEntry::where('kind', 'merchandise')->sum('amount_cents'))->toBe('8500')
        ->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4250');
});

test('mixed agreements share order processing only across ordinary lines and freeze verified Retail at checkout', function (): void {
    $f = marketsFixture();
    $rates = app(MarketplaceRates::class);
    $benefit = ['verified_by' => 1, 'expires_at' => now()->addDay()->toIso8601String()];
    $f['maker']->update(['private_details' => ['retail_fee_benefit' => $benefit]]);
    $f['listing']->setRelation('maker', $f['maker']);
    $retail = ['listing_id' => 3, 'maker_id' => $f['maker']->id, 'quantity' => 2, ...$rates->checkoutAmounts($f['listing'], $f['rate'])];
    $standard = ['listing_id' => 2, 'maker_id' => $f['maker']->id + 1, 'quantity' => 1, 'price_cents' => 5000, 'retail_benefit' => false];
    $negotiated = ['listing_id' => 4, 'quantity' => 1, 'price_cents' => 5000, 'fee_cents' => 300, 'maker_cents' => 4700];
    $allocated = $rates->allocateOrderFees([$retail, $negotiated, $standard]);
    expect($allocated[0]['maker_total_cents'])->toBe(8933)->and($allocated[0]['fees']['order_share_cents'])->toBe(17)
        ->and($allocated[2]['maker_total_cents'])->toBe(4342)->and($allocated[2]['fees']['order_share_cents'])->toBe(8)
        ->and($allocated[1])->toBe([...$negotiated, 'maker_total_cents' => 4700])
        ->and($rates->allocateOrderFees([$standard, $retail, $negotiated]))->toBe([$allocated[2], $allocated[0], $allocated[1]]);
    $this->travel(2)->days();
    expect($rates->checkoutAmounts($f['listing'], $f['rate'])['retail_benefit'])->toBeFalse()
        ->and($allocated[0]['retail_benefit'])->toBeTrue();
    $small = [...$standard, 'price_cents' => 101];
    $three = $rates->allocateOrderFees([$small, [...$small, 'listing_id' => 6], [...$small, 'listing_id' => 7]]);
    expect(array_sum(array_column($three, 'maker_total_cents')))->toBe(MarketplaceRates::saleFees(101, 3, false)['maker_cents']);
});

test('fees cannot exceed the item and money calculations avoid floating point rounding', function (): void {
    $f = marketsFixture();
    expect(MarketplaceShopify::cents('10.01'))->toBe(1001)->and(MarketplaceShopify::decimal(1001))->toBe('10.01')->and(app(MarketplaceRates::class)->amounts(101, $f['rate'])['fee_cents'])->toBe(38);
    expect(fn () => MarketplaceShopify::cents('1.001'))->toThrow(\Illuminate\Validation\ValidationException::class);
    $rate = $f['rate']->replicate()->fill(['kind' => 'fixed', 'value' => 5001]);
    expect(fn () => app(MarketplaceRates::class)->amounts(5000, $rate))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('material product changes return to approval and cannot cross maker boundaries', function (): void {
    $f = marketsFixture();
    $other = marketsFixture();
    $this->withSession(['marketplace_identity' => $other['identity']->id])->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/listings', ['title' => 'Hijacked'])->assertForbidden();
    $f['listing']->update(['shopify_product_gid' => null]);
    app(MarketplaceCatalog::class)->save($f['maker'], ['title' => 'Changed mug', 'category' => 'Ceramics', 'description' => 'Updated story', 'images' => ['https://example.test/mug.jpg'], 'price_cents' => 5100, 'shipping' => true], $f['listing']);
    expect($f['listing']->fresh()->status)->toBe('pending')->and($f['listing']->fresh()->revision)->toBe(2);
});

test('missing listing photos reopen the submitted draft and existing photos survive unrelated edits', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    $f = marketsFixture();
    $base = 'https://marketsandmakers.test/maker/'.$f['maker']->id;
    $draft = ['title' => 'Pressed fern card', 'price' => '9.25', 'variant_label' => 'Green', 'category' => 'Art', 'description' => 'Made with ferns.',
        'lead_time' => 'Two days', 'shipping' => '1'];
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post($base.'/listings', $draft)
        ->assertRedirect($base.'?tab=products#new-product')->assertSessionHasErrors(['photos'], errorBag: 'listing');
    $response = $this->get($base.'?tab=products')->assertOk()->assertSee('Add one to six product photos.')->assertSee('aria-invalid="true"', false);
    $html = $response->getContent();
    expect(substr_count($html, 'value="Pressed fern card"'))->toBe(1);
    $response->assertSee('value="9.25"', false)->assertSee('value="Green"', false)->assertSee('Two days')->assertSee('Made with ferns.');
    expect(Listing::count())->toBe(1);
    $url = 'https://example.test/fern.jpg';
    $photo = \Illuminate\Http\UploadedFile::fake()->createWithContent('fern.png', file_get_contents(public_path('images/marketplace/markets-makers-mark.png')));
    $this->post($base.'/listings', [...$draft, 'image_urls' => $url, 'photos' => [$photo]])->assertSessionHasNoErrors()->assertRedirect();
    $listing = Listing::where('title', $draft['title'])->sole();
    $savedImages = $listing->images;
    expect($savedImages)->toHaveCount(2)->and($savedImages[0])->toBe($url);
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists(Str::after($savedImages[1], '/storage/'));
    $edit = [...$draft, 'listing_id' => $listing->id, 'title' => 'Edit only this card'];
    $this->post($base.'/listings', [...$edit, 'image_urls' => 'http://example.test/invalid.jpg'])
        ->assertRedirect($base.'?tab=products&detail=product-'.$listing->id.'#edit-product-'.$listing->id)->assertSessionHasErrors(['image_urls'], errorBag: 'listing');
    $html = $this->get($base.'?tab=products&detail=product-'.$listing->id)->assertOk()->assertSee('Enter a public HTTPS image URL')->getContent();
    expect(substr_count($html, 'value="Edit only this card"'))->toBe(1)->and($html)->toContain('http://example.test/invalid.jpg');
    $this->post($base.'/listings', $edit)->assertSessionHasNoErrors();
    expect($listing->fresh()->images)->toBe($savedImages);
});

test('save-only listings give the shopper an available action without offering a checkout', function () {
    $f = marketsFixture();
    $f['listing']->update(['lead_time' => 'Ships in 2 business days']);
    $url = 'https://marketsandmakers.test/products/'.$f['listing']->slug;
    $this->get($url)->assertOk()->assertSee('Add to your bag')->assertSee('Your checkout shows');
    config(['marketplace.checkout_enabled' => false]);
    $this->get($url)->assertOk()->assertSee('Online ordering is unavailable')->assertSee('Ships in 2 business days')
        ->assertSee('Sign in to like or save')->assertDontSee('Add to your bag')->assertDontSee('at checkout')->assertDontSee('Your checkout shows');
});

test('standalone makers can apply and use a portal without Everbranch subscriptions', function (): void {
    $identity = Identity::create(['email' => 'standalone@example.test', 'active' => true]);
    $application = $this->withSession(['marketplace_identity' => $identity->id])->post('https://marketsandmakers.test/sell', ['name' => 'Fictional textile maker', 'city' => 'Easley', 'story' => 'I weave useful goods.', 'maker_promise' => 1]);
    $maker = Maker::firstOrFail();
    $application->assertRedirect(route('marketplace.public.maker.setup', $maker->id));
    expect($maker->tenant_id)->toBeNull()->and($maker->status)->toBe('pending');
    $this->get('https://marketsandmakers.test/maker/'.$maker->id)->assertOk()->assertSee('Your products')->assertDontSee('Your rate agreements')
        ->assertDontSee('data-eb-volume')->assertDontSee('data-eb-savings');
    $this->get('https://marketsandmakers.test/maker/'.$maker->id.'?tab=more')->assertOk()->assertSee('Accepted terms');
});

test('a customer can start a business workspace on the same account and an existing owner can return to their dashboard', function () {
    $fixture = marketsFixture();
    $site = 'https://marketsandmakers.test';
    $customer = Identity::create(['email' => 'start-selling@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $customer->id])->get($site.'/account')->assertOk()
        ->assertDontSee('data-home-settings')->assertSee('Set up a maker shop')->assertSee('Set up a market');
    $this->get($site.'/sell')->assertOk()->assertSee('Submit application');
    $this->get($site.'/organizer')->assertRedirect(route('marketplace.public.organizer.setup'));
    expect($customer->memberships()->count())->toBe(0);
    $this->withSession(['marketplace_identity' => $fixture['identity']->id])->get($site.'/account')->assertOk()
        ->assertSee('Maker workspace')->assertSee(route('marketplace.public.maker.dashboard', $fixture['maker']->id));
});

test('individual shoppers join by email and keep a private profile and followed makers without a seller membership', function (): void {
    $f = marketsFixture();
    $base = 'https://marketsandmakers.test';
    $this->get($base.'/join')->assertOk()->assertSee('href="'.$base.'/join/shopper"', false);
    $this->get($base.'/join/shopper')->assertOk()->assertSee('action="'.$base.'/join/shopper"', false)->assertSee('Continue with email');
    $this->post($base.'/account/profile', ['name' => 'Guest'])->assertForbidden();
    $this->get($base.'/account/photo')->assertForbidden();
    \Illuminate\Support\Facades\Mail::fake();
    $this->post($base.'/join/shopper', ['email' => 'collector@example.test'])->assertRedirect('/account');
    $mail = \Illuminate\Support\Facades\Mail::sent(\App\Mail\MarketplaceSignInMail::class)->first();
    $this->get($mail->signInUrl)->assertOk();
    expect(Identity::where('email', 'collector@example.test')->exists())->toBeFalse();
    $this->post($mail->signInUrl)->assertRedirect($base.'/account/set-password');
    $password = 'a fictional collector password';
    $this->post($base.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])
        ->assertRedirect($base.'/account');
    $shopper = Identity::where('email', 'collector@example.test')->firstOrFail();
    expect($shopper->memberships()->count())->toBe(0);
    $this->post($base.'/account/profile', ['name' => 'Clay Collector', 'town' => 'Easley', 'bio' => 'I collect handmade cups.'])->assertRedirect();
    $this->post($base.'/makers/'.$f['maker']->slug.'/follow', ['following' => 1])->assertRedirect();
    $this->get($base.'/account')->assertOk()->assertSee('Clay Collector')->assertSee('I collect handmade cups.')->assertSee('Following (1)')->assertSee($f['maker']->name);
    $this->post($base.'/account/logout');
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($base.'/account')->assertOk()->assertDontSee('Clay Collector')->assertSee('Following (0)');
});

test('profile images are small private thumbnails and shoppers can remove their own photo', function (): void {
    if (! function_exists('imagecreatefromstring')) {
        $this->markTestSkipped('The PHP GD image extension is unavailable.');
    }
    $f = marketsFixture();
    $other = Identity::create(['email' => 'second@example.test', 'active' => true]);
    $base = 'https://marketsandmakers.test/account';
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $photo = \Illuminate\Http\UploadedFile::fake()->image('maker-visit.png', 600, 400);
    $this->post($base.'/profile', ['name' => 'Customer', 'photo' => $photo])->assertRedirect();
    $response = $this->get($base.'/photo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($response->getContent())[0])->toBe(256);
    $this->post($base.'/profile', ['name' => 'Updated name'])->assertRedirect();
    $this->get($base.'/photo')->assertOk();
    $this->withSession(['marketplace_identity' => $other->id])->get($base.'/photo')->assertNotFound();
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post($base.'/profile', ['name' => 'Updated name', 'remove_photo' => 1])->assertRedirect();
    $this->get($base.'/photo')->assertNotFound();
});

test('the feed mixes approved makers and goods and follows stay scoped to the signed-in shopper', function (): void {
    $one = marketsFixture();
    $two = marketsFixture();
    $followUrl = 'https://marketsandmakers.test/makers/'.$one['maker']->slug.'/follow';
    $following = 'https://marketsandmakers.test/?feed=following';
    $this->post($followUrl, ['following' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $one['identity']->id]);
    $this->post($followUrl, ['following' => 1, 'feed' => 'all', 'posts' => 1, 'post_anchor' => 'post-maker-'.$one['maker']->id])
        ->assertRedirect(route('marketplace.public.stories', ['posts' => 1]).'#post-maker-'.$one['maker']->id);
    $this->post($followUrl, ['following' => 1])->assertRedirect();
    $page = $this->get($following)->assertOk()->assertSeeText('Discover')->assertDontSee('class="feed-tabs"', false)->viewData('posts')->getCollection();
    expect($page->pluck('kind')->sort()->values()->all())->toBe(['listing', 'maker'])
        ->and($page->pluck('maker.id')->unique()->values()->all())->toBe([$one['maker']->id]);
    $this->withSession(['marketplace_identity' => $two['identity']->id]);
    expect($this->get($following)->assertOk()->viewData('posts')->count())->toBe(0);
    $one['listing']->update(['status' => 'pending']);
    $this->withSession(['marketplace_identity' => $one['identity']->id]);
    expect($this->get($following)->viewData('posts')->count())->toBe(1);
    $this->post($followUrl, ['following' => 0])->assertRedirect();
    expect($this->get($following)->viewData('posts')->count())->toBe(0);
});

test('feed continuation preserves the followed audience, real fallback links and the end of results', function () {
    $f = marketsFixture();
    $other = marketsFixture();
    $url = 'https://marketsandmakers.test/?feed=following';
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $this->post('https://marketsandmakers.test/makers/'.$f['maker']->slug.'/follow', ['following' => 1])->assertRedirect();
    foreach (range(1, 8) as $number) {
        $copy = $f['listing']->replicate();
        $copy->forceFill(['slug' => 'ceramic-'.$number, 'title' => 'Ceramic '.$number, 'created_at' => now()->subDays($number)])->save();
    }
    $html = $this->get($url)->assertOk()->assertSee('data-feed-next', false)->assertSeeText('Load more')
        ->assertDontSee('market-pagination')->assertDontSeeText('of 10 results');
    $next = $html->viewData('nextPage');
    expect($next)->toContain('feed=following', 'posts=2&after=', '#feed');
    $data = $this->getJson($next)->assertOk()->assertJsonPath('page', 2)
        ->assertJsonPath('scope', $html->viewData('feedScope'))->assertJsonPath('next', null)
        ->assertHeader('Vary', 'Accept');
    expect($data->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect($data->json('html'))->toContain('Ceramic 7', 'Ceramic 8', 'name="posts" value="2"')
        ->not->toContain('<footer', 'data-market-intro', $other['maker']->slug);
    $this->get($next)->assertOk()->assertSeeText('Newer stories')->assertDontSee('data-feed-next');
    $this->withSession(['marketplace_identity' => $other['identity']->id]);
    $empty = $this->getJson($url)->assertOk()->assertJsonPath('next', null);
    expect(trim($empty->json('html')))->toBe('')
        ->and($empty->json('scope'))->not->toBe($html->viewData('feedScope'));
});

test('illustrated maker invitations are spaced between real posts and skip existing makers and Following', function () {
    $f = marketsFixture();
    foreach (range(1, 38) as $number) {
        $item = $f['listing']->replicate();
        $item->forceFill(['slug' => 'local-cup-'.$number, 'title' => 'Handmade '.$number, 'created_at' => now()->subDays($number)])->save();
    }
    $base = 'https://marketsandmakers.test/?posts=';
    $images = [];
    foreach (range(1, 5) as $number) {
        $page = $this->get($base.$number)->assertOk();
        expect($page->viewData('posts')->count())->toBe(8);
        if (in_array($number, [2, 5], true)) {
            $page->assertSee('data-maker-invitation')->assertSeeText('Promotion');
            $invitation = $page->viewData('invitation');
            expect($invitation['after'])->toBe(4);
            $images[] = $invitation['image'];
        } else {
            $page->assertDontSee('data-maker-invitation');
        }
    }
    expect(array_unique($images))->toHaveCount(2);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($base.'2')->assertDontSee('data-maker-invitation');
    $fan = Identity::create(['email' => 'neighbor@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $fan->id])->post('https://marketsandmakers.test/makers/'.$f['maker']->slug.'/follow', ['following' => 1])->assertRedirect();
    $this->get($base.'2')->assertSee('data-maker-invitation');
    $this->get($base.'2&feed=following')->assertSeeText('Handmade 10')->assertDontSee('data-maker-invitation');
});

test('a shopper who signs in from a feed post returns to the approved maker before choosing to follow', function (): void {
    $f = marketsFixture();
    \Illuminate\Support\Facades\Mail::fake();
    $base = 'https://marketsandmakers.test';
    $slug = $f['maker']->slug;
    $this->post($base.'/account/link', ['email' => 'shopper@example.test', 'role' => 'customer', 'maker' => $slug])->assertRedirect();
    $mail = \Illuminate\Support\Facades\Mail::sent(\App\Mail\MarketplaceSignInMail::class)->first();
    $this->get($mail->signInUrl)->assertOk()->assertSee('name="maker" value="'.$slug.'"', false);
    $this->post($base.parse_url($mail->signInUrl, PHP_URL_PATH), ['maker' => $slug])
        ->assertRedirect($base.'/makers/'.$slug);
    expect(DB::table('marketplace_maker_follows')->count())->toBe(0);
});

test('marketplace sign-in mail has a branded sender, accessible button and direct plain-text link', function (): void {
    \Illuminate\Support\Facades\Mail::fake();
    $this->post('https://marketsandmakers.test/account/link', ['email' => 'reader@example.test', 'role' => 'customer'])->assertRedirect('/account');
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\MarketplaceSignInMail::class, function ($mail): bool {
        expect($mail->envelope()->from->name)->toBe('Markets & Makers')
            ->and($mail->signInUrl)->toStartWith('https://marketsandmakers.test/account/verify/')
            ->and($mail->render())->toContain('Sign in to Markets &amp; Makers', 'href="'.$mail->signInUrl.'"', '15 minutes')
            ->and(view($mail->content()->text, ['signInUrl' => $mail->signInUrl])->render())->toContain($mail->signInUrl)
            ->and(json_decode($mail->headers()->text['X-SMTPAPI'], true)['filters']['clicktrack']['settings']['enable'])->toBe(0);

        return $mail->hasTo('reader@example.test');
    });
});

test('email link GETs do not consume sign-ins and verified identities see only their own orders', function (): void {
    $f = marketsFixture();
    $order = app(MarketplaceOrders::class)->sync($f['connection'], marketsProvider(marketsCheckout($f)));
    $token = str_repeat('a', 64);
    $link = LoginLink::create(['email' => 'buyer@example.test', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);
    $this->get('https://marketsandmakers.test/account/verify/'.$token)->assertOk()->assertSee('One more click.');
    expect($link->fresh()->consumed_at)->toBeNull();
    $this->post('https://marketsandmakers.test/account/verify/'.$token)->assertRedirect('/account');
    $this->get('https://marketsandmakers.test/account/orders/'.$order->id)->assertOk()->assertSee('#MM1001')
        ->assertSee('No preparation estimate was recorded at checkout.');
    $this->post('https://marketsandmakers.test/account/verify/'.$token)->assertNotFound();
    $this->get('https://marketsandmakers.test/account/verify/'.$token)->assertNotFound()->assertSee('Open your account');
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/account/orders/'.$order->id)->assertNotFound();
});

test('native stock allocations are scoped atomic idempotent and exclude reserved units', function (): void {
    $f = marketsFixture();
    $tenant = Tenant::create(['name' => 'Native maker', 'slug' => 'native-maker']);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    $f['maker']->update(['tenant_id' => $tenant->id]);
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'draft', 'settings' => []]);
    $product = WebsiteProduct::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'handle' => 'mug', 'title' => 'Mug', 'product_type' => 'physical', 'track_inventory' => true]);
    $variant = WebsiteProductVariant::create(['tenant_id' => $tenant->id, 'website_product_id' => $product->id, 'title' => 'Default', 'price_cents' => 5000, 'inventory_quantity' => 10]);
    $heldOrder = \App\Models\WebsiteOrder::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id,
        'number' => 'WEB-HELD', 'lookup_token' => Str::random(56), 'subtotal_cents' => 25000, 'total_cents' => 25000]);
    \App\Models\WebsiteInventoryReservation::create(['tenant_id' => $tenant->id, 'website_product_variant_id' => $variant->id,
        'website_order_id' => $heldOrder->id, 'quantity' => 5, 'status' => 'active', 'expires_at' => now()->subHour()]);
    $f['listing']->update(['source_variant_id' => $variant->id]);
    $catalog = app(MarketplaceCatalog::class);
    $uuid = (string) Str::uuid();
    $catalog->allocate($f['listing'], 3, $f['listing']->shipping_location_gid, $uuid, $actor, null);
    $catalog->allocate($f['listing'], 3, $f['listing']->shipping_location_gid, $uuid, $actor, null);
    expect($variant->fresh()->inventory_quantity)->toBe(7)->and(InventoryAllocation::count())->toBe(1);
    expect(fn () => $catalog->allocate($f['listing'], 3, $f['listing']->shipping_location_gid, (string) Str::uuid(), $actor, null))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $catalog->allocate($f['listing'], 8, $f['listing']->shipping_location_gid, (string) Str::uuid(), $actor, null))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    expect(fn () => $catalog->allocate($f['listing'], 1, $f['listing']->shipping_location_gid, (string) Str::uuid(), $other, null))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($variant->fresh()->inventory_quantity)->toBe(7);
});

test('paid order reconciliation is idempotent preserves maker earnings through promotions and never uses legacy orders', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $provider = marketsProvider($checkout, 300);
    $before = LegacyOrder::count();
    $orders = app(MarketplaceOrders::class);
    $order = $orders->sync($f['connection'], $provider);
    $orders->sync($f['connection'], $provider);
    expect(Order::count())->toBe(1)->and(OrderLine::count())->toBe(1)->and((string) LedgerEntry::where('kind', 'merchandise')->sum('amount_cents'))->toBe('4325')->and($order->review_required)->toBeFalse()->and($checkout->fresh()->status)->toBe('paid')->and(LegacyOrder::count())->toBe($before);
    expect(DB::table('marketplace_orders')->first()->customer)->not->toContain('buyer@example.test');
});

test('uncaptured payments mismatched merchant test mode and provider item changes cannot authorize supplier fulfillment', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $provider = marketsProvider($checkout);
    $provider['transactions'][0]['status'] = 'PENDING';
    expect(fn () => app(MarketplaceOrders::class)->sync($f['connection'], $provider))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $provider = marketsProvider($checkout);
    $provider['lineItems']['nodes'][0]['variant']['id'] = 'gid://shopify/ProductVariant/999';
    $order = app(MarketplaceOrders::class)->sync($f['connection'], $provider);
    expect($order->review_required)->toBeTrue()->and(OrderLine::count())->toBe(0)->and(LedgerEntry::count())->toBe(0);
});

test('shipping and pickup changes or excessive promotions require review', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $provider = marketsProvider($checkout, 1000);
    $provider['fulfillmentOrders']['nodes'][0]['deliveryMethod']['methodType'] = 'PICK_UP';
    $order = app(MarketplaceOrders::class)->sync($f['connection'], $provider);
    expect($order->review_required)->toBeTrue()->and($order->review_reason)->toContain('delivery changed', 'promotion exceeds');
});

test('test orders never become eligible supplier payments even after fulfillment', function (): void {
    $f = marketsFixture(true);
    $order = app(MarketplaceOrders::class)->sync($f['connection'], marketsFulfilled(marketsProvider(marketsCheckout($f))));
    expect($order->test_mode)->toBeTrue()->and(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0);
    expect(fn () => app(MarketplaceOrders::class)->statement($f['maker']->id, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('fulfilled supplier earnings can be reviewed and recorded paid only once with the actual bank reference', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $service->sync($f['connection'], marketsFulfilled(marketsProvider(marketsCheckout($f))));
    $statement = $service->statement($f['maker']->id, 1);
    expect($statement->amount_cents)->toBe(4925)->and($statement->status)->toBe('review');
    $service->approveStatement($statement, 1);
    $service->recordPayment($statement, 1, 'BANK-REFERENCE-1001', 4925);
    $service->recordPayment($statement, 1, 'BANK-REFERENCE-1001', 4925);
    expect($statement->fresh()->status)->toBe('paid')->and(Statement::count())->toBe(1);
    expect(fn () => $service->recordPayment($statement, 1, 'CHANGED', 4925))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('a supplier approval requires the reviewed amount and one bank transfer cannot pay two statements', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.operator_user_ids' => [$staff->id]]);
    $url = 'https://app.theeverbranch.test/marketplace/operations/statements';
    $service->sync($f['connection'], marketsFulfilled(marketsProvider(marketsCheckout($f))));
    $first = $service->statement($f['maker']->id, $staff->id);
    $approval = ['action' => 'approve', 'statement_id' => $first->id];
    $this->actingAs($staff)->post($url, $approval)->assertSessionHasErrors('expected_cents');
    $this->post($url, [...$approval, 'expected_cents' => $first->amount_cents + 1])->assertConflict();
    expect($first->fresh()->status)->toBe('review');
    $this->post($url, [...$approval, 'expected_cents' => $first->amount_cents])->assertRedirect();
    $service->recordPayment($first, $staff->id, ' BANK-VERIFY-1 ', $first->amount_cents);
    $service->recordPayment($first, $staff->id, 'BANK-VERIFY-1', $first->amount_cents);
    $next = marketsFulfilled(marketsProvider(marketsCheckout($f)));
    $next['id'] = 'gid://shopify/Order/901';
    $next['name'] = '#MM1002';
    $service->sync($f['connection'], $next);
    $second = $service->statement($f['maker']->id, $staff->id);
    $service->approveStatement($second, $staff->id, $second->amount_cents);
    $payment = ['action' => 'paid', 'statement_id' => $second->id, 'expected_cents' => $second->amount_cents];
    $this->post($url, [...$payment, 'bank_reference' => 'bank-verify-1'])->assertConflict();
    expect($second->fresh()->status)->toBe('approved')->and($second->fresh()->bank_reference)->toBeNull();
    $this->post($url, [...$payment, 'bank_reference' => 'BANK-VERIFY-2'])->assertRedirect();
    expect($second->fresh()->status)->toBe('paid')
        ->and(\App\Models\Marketplace\Audit::where('action', 'statement.payment_recorded')->count())->toBe(2);
});

test('partial refunds reverse the original supplier agreement once and block an approved unpaid batch', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f, 2);
    $service = app(MarketplaceOrders::class);
    $provider = marketsFulfilled(marketsProvider($checkout));
    $service->sync($f['connection'], $provider);
    $statement = $service->statement($f['maker']->id, 1);
    $service->approveStatement($statement, 1);
    $refund = marketsRefund($provider);
    $service->sync($f['connection'], $refund);
    $service->sync($f['connection'], $refund);
    expect(OrderLine::first()->refunded_quantity)->toBe(1)->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4337')->and($statement->fresh()->status)->toBe('review');
    expect(fn () => $service->recordPayment($statement, 1, 'BANK', $statement->amount_cents))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $refund['refunds'][] = [...$refund['refunds'][0], 'id' => 'gid://shopify/Refund/1101'];
    $service->sync($f['connection'], $refund);
    $service->sync($f['connection'], $refund);
    expect(OrderLine::first()->refunded_quantity)->toBe(2)
        ->and(LedgerEntry::where('kind', 'refund')->orderBy('id')->pluck('amount_cents')->all())->toBe([-4337, -4338]);
});

test('signed webhooks bind the merchant deduplicate event IDs and continue reconciliation with checkout disabled', function (): void {
    $f = marketsFixture(true);
    $provider = marketsProvider(marketsCheckout($f));
    Http::fake(['*' => Http::response(['data' => ['order' => $provider]])]);
    config(['marketplace.checkout_enabled' => false]);
    $raw = '{"id":900}';
    $id = (string) Str::uuid();
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_WEBHOOK_ID' => $id, 'HTTP_X_SHOPIFY_TOPIC' => 'orders/paid', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $f['connection']->shop_domain, 'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, 'fixture-signing-secret', true))];
    $url = 'https://app.theeverbranch.test/webhooks/marketplace/shopify/'.$f['connection']->uuid;
    $this->call('POST', $url, [], [], [], $headers, $raw)->assertOk();
    $this->call('POST', $url, [], [], [], $headers, $raw)->assertOk();
    expect(WebhookEvent::count())->toBe(1)->and(WebhookEvent::first()->status)->toBe('processed')->and(Order::count())->toBe(1);
    Http::assertSentCount(1);
    $headers['HTTP_X_SHOPIFY_SHOP_DOMAIN'] = 'other-store.myshopify.com';
    $this->call('POST', $url, [], [], [], $headers, $raw)->assertUnauthorized();
});

test('uncertain provider mutations are durable and never sent a second time', function (): void {
    $f = marketsFixture();
    $shopify = app(MarketplaceShopify::class);
    $uuid = (string) Str::uuid();
    $called = 0;
    $call = function () use (&$called) {
        $called++;
        throw new RuntimeException('connection lost');
    };
    expect(fn () => $shopify->operation($f['connection'], $uuid, 'refund', 1, ['amount' => 5000], $call))->toThrow(RuntimeException::class);
    expect(fn () => $shopify->operation($f['connection'], $uuid, 'refund', 1, ['amount' => 5000], $call))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($called)->toBe(1)->and(Operation::first()->status)->toBe('unknown');
});

test('only explicitly appointed active operators can access financial and credential settings', function (): void {
    marketsFixture();
    $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($user)->get('https://app.theeverbranch.test/marketplace/operations')->assertForbidden();
    config(['marketplace.operator_user_ids' => [$user->id]]);
    foreach (['overview', 'makers', 'listings', 'orders', 'rates', 'payments', 'statements', 'activity'] as $tab) {
        $this->get('https://app.theeverbranch.test/marketplace/operations?tab='.$tab)->assertOk();
    }
    $this->get('https://app.theeverbranch.test/marketplace/operations?tab=payments')->assertDontSee('fixture-admin')->assertDontSee('fixture-signing-secret');
});

test('partial cancellation before shipping cannot debit earnings that were never eligible', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f, 2);
    $service = app(MarketplaceOrders::class);
    $provider = marketsProvider($checkout);
    $service->sync($f['connection'], $provider);
    $service->sync($f['connection'], marketsRefund($provider));
    expect(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0);
    $provider = marketsRefund(marketsFulfilled($provider));
    $service->sync($f['connection'], $provider);
    expect((string) LedgerEntry::whereNotNull('eligible_at')->sum('amount_cents'))->toBe('4938');
});

test('full cancellation before fulfillment nets out the original supplier obligation', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $provider = marketsRefund(marketsProvider(marketsCheckout($f)));
    $service->sync($f['connection'], $provider);
    expect((string) LedgerEntry::where('kind', 'merchandise')->sum('amount_cents'))->toBe('4325')
        ->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4325')
        ->and((string) LedgerEntry::whereNotNull('eligible_at')->sum('amount_cents'))->toBe('0')
        ->and(LedgerEntry::where('kind', 'shipping')->whereNotNull('eligible_at')->count())->toBe(0);
});

test('multiple makers share a shipping order but shipping credits require an explicit balanced allocation', function (): void {
    $a = marketsFixture();
    $b = marketsFixture();
    $b['listing']->update(['connection_id' => $a['connection']->id, 'shopify_variant_gid' => 'gid://shopify/ProductVariant/401']);
    $checkout = marketsCheckout($a);
    $second = marketsCheckout($b)->snapshot['lines'][0];
    $snapshot = $checkout->snapshot;
    $snapshot['lines'] = app(MarketplaceRates::class)->allocateOrderFees([...$snapshot['lines'], $second]);
    $checkout->update(['snapshot' => $snapshot]);
    $service = app(MarketplaceOrders::class);
    $order = $service->sync($a['connection'], marketsFulfilled(marketsProvider($checkout)));
    expect($order->lines()->count())->toBe(2)->and($order->shipping_allocated_at)->toBeNull()->and(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0);
    $lines = $order->lines()->get();
    expect(fn () => $service->allocateShipping($order, [$lines[0]->id => 600, $lines[1]->id => 600], 0, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $service->allocateShipping($order, [$lines[0]->id => 200, $lines[1]->id => 400], 0, 1);
    expect((string) LedgerEntry::where('maker_id', $a['maker']->id)->whereNotNull('eligible_at')->sum('amount_cents'))->toBe('4538')
        ->and((string) LedgerEntry::where('maker_id', $b['maker']->id)->whereNotNull('eligible_at')->sum('amount_cents'))->toBe('4737');
});

test('shipping refunds reopen bank review and cannot reverse maker credits twice', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $provider = marketsFulfilled(marketsProvider(marketsCheckout($f)));
    $order = $service->sync($f['connection'], $provider);
    $statement = $service->statement($f['maker']->id, 1);
    $service->approveStatement($statement, 1);
    $provider = marketsRefund($provider);
    $provider['refunds'][0]['refundShippingLines']['nodes'] = [['subtotalAmountSet' => ['shopMoney' => ['amount' => '6.00']]]];
    $provider['refunds'][0]['totalRefundedSet']['shopMoney']['amount'] = '56.00';
    $provider['refunds'][0]['transactions']['nodes'][0]['amountSet']['shopMoney']['amount'] = '56.00';
    $order = $service->sync($f['connection'], $provider);
    expect($statement->fresh()->status)->toBe('review')->and($order->shipping_refunds['gid://shopify/Refund/1100']['status'])->toBe('review');
    expect(fn () => $service->approveStatement($statement, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $line = $order->lines()->first();
    $service->allocateShippingRefund($order, 'gid://shopify/Refund/1100', [$line->id => 600], 0, 1);
    expect((string) LedgerEntry::where('kind', 'shipping_refund')->sum('amount_cents'))->toBe('-600');
    expect(fn () => $service->allocateShippingRefund($order, 'gid://shopify/Refund/1100', [$line->id => 600], 0, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('refunds after bank payment carry forward without rewriting the historical statement', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $provider = marketsFulfilled(marketsProvider(marketsCheckout($f)));
    $service->sync($f['connection'], $provider);
    $statement = $service->statement($f['maker']->id, 1);
    $service->approveStatement($statement, 1);
    $service->recordPayment($statement, 1, 'HISTORICAL-BANK', 4925);
    $service->sync($f['connection'], marketsRefund($provider));
    expect($statement->fresh()->status)->toBe('paid')->and($statement->fresh()->amount_cents)->toBe(4925)
        ->and((string) LedgerEntry::whereNull('statement_id')->whereNotNull('eligible_at')->sum('amount_cents'))->toBe('-4325');
    $adjustment = $service->statement($f['maker']->id, 1);
    expect($adjustment->amount_cents)->toBe(-4325)->and($adjustment->status)->toBe('review');
});

test('expired links and inactive maker memberships cannot grant portal access', function (): void {
    $f = marketsFixture();
    LoginLink::create(['email' => $f['identity']->email, 'token_hash' => hash('sha256', 'expired'), 'expires_at' => now()->subMinute()]);
    $this->post('https://marketsandmakers.test/account/verify/expired')->assertNotFound();
    Membership::where('maker_id', $f['maker']->id)->update(['active' => false]);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id)->assertForbidden();
});

test('browser success parameters cannot create or mark an order paid', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $this->withSession(['marketplace_cart_owner' => 'guest-fixture'])->get('https://marketsandmakers.test/checkout/'.$checkout->uuid.'?paid=1&status=success')->assertOk()->assertSee('Checking your order.');
    expect($checkout->fresh()->status)->toBe('ready')->and(Order::count())->toBe(0);
});

test('native catalog reads require current active owner or administrator membership', function (): void {
    $f = marketsFixture();
    $tenant = Tenant::create(['name' => 'Fictional connected maker', 'slug' => 'connected-native']);
    $f['maker']->update(['tenant_id' => $tenant->id]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $actor->tenants()->attach($tenant->id, ['role' => 'member', 'membership_active' => true]);
    $this->actingAs($actor)->get('https://app.theeverbranch.test/marketplace/workspaces/'.$f['maker']->id)->assertNotFound();
    $actor->tenants()->updateExistingPivot($tenant->id, ['role' => 'admin', 'membership_active' => false]);
    $this->get('https://app.theeverbranch.test/marketplace/workspaces/'.$f['maker']->id)->assertNotFound();
    $actor->tenants()->updateExistingPivot($tenant->id, ['membership_active' => true]);
    $this->get('https://app.theeverbranch.test/marketplace/workspaces/'.$f['maker']->id)->assertOk()->assertSee('Your connected catalog.');
});

test('signed event ID collisions with different contents cannot overwrite stored evidence', function (): void {
    $f = marketsFixture();
    $id = (string) Str::uuid();
    $raw = '{"id":900}';
    WebhookEvent::create(['connection_id' => $f['connection']->id, 'event_id' => $id, 'topic' => 'orders/paid', 'payload_hash' => hash('sha256', 'different'), 'payload' => ['retained' => true], 'status' => 'processed']);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_WEBHOOK_ID' => $id, 'HTTP_X_SHOPIFY_TOPIC' => 'orders/paid', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $f['connection']->shop_domain, 'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, 'fixture-signing-secret', true))];
    $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/shopify/'.$f['connection']->uuid, [], [], [], $headers, $raw)->assertConflict();
    expect(WebhookEvent::first()->payload)->toBe(['retained' => true]);
    Http::assertNothingSent();
});

test('a refund request uses the original merchant and original provider suggested transactions', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $provider = marketsProvider($checkout);
    $order = app(MarketplaceOrders::class)->sync($f['connection'], $provider);
    $other = marketsFixture();
    app(MarketplaceAccess::class)->settings()->update(['connection_id' => $other['connection']->id]);
    Http::fake(function ($request) use ($provider) {
        if (str_contains($request['query'], 'MarketplaceRefundPreview')) {
            return Http::response(['data' => ['order' => ['suggestedRefund' => ['amountSet' => ['shopMoney' => ['amount' => '50.00', 'currencyCode' => 'USD']], 'suggestedTransactions' => [['gateway' => 'shopify_payments', 'parentTransaction' => ['id' => 'gid://shopify/OrderTransaction/950'], 'amountSet' => ['shopMoney' => ['amount' => '50.00']]]]]]]]);
        }
        if (str_contains($request['query'], 'mutation MarketplaceRefund')) {
            return Http::response(['data' => ['refundCreate' => ['refund' => ['id' => 'gid://shopify/Refund/1100'], 'userErrors' => []]]]);
        }

        return Http::response(['data' => ['order' => marketsRefund($provider)]]);
    });
    app(\App\Services\Marketplace\MarketplaceFulfillment::class)->refund($order->lines()->first(), 1, 0, 5000, (string) Str::uuid(), 1);
    expect(OrderLine::first()->refunded_quantity)->toBe(1)->and(Operation::where('kind', 'refund')->first()->connection_id)->toBe($f['connection']->id);
    Http::assertSent(fn ($request) => str_contains($request['query'], 'mutation MarketplaceRefund') && $request['variables']['input']['transactions'][0]['parentId'] === 'gid://shopify/OrderTransaction/950' && $request['variables']['input']['transactions'][0]['amount'] === '50.00');
});

test('a long lived cart cannot replay an older paid group after its cleanup', function (): void {
    $f = marketsFixture();
    $checkout = marketsCheckout($f);
    $checkout->update(['status' => 'paid']);
    $session = app('session')->driver();
    $session->put('marketplace_cart_owner', 'guest-fixture');
    $session->put('marketplace_cleared_checkouts', range($checkout->id, $checkout->id + 249));
    $key = $checkout->snapshot['lines'][0]['cart_key'];
    $session->put('marketplace_cart', [$key => ['listing_id' => $f['listing']->id, 'group' => 'shipping', 'quantity' => 1]]);
    $request = Illuminate\Http\Request::create('/cart');
    $request->setLaravelSession($session);
    $service = app(MarketplaceCheckout::class);
    $service->cleanPaidGroups($request);
    $service->cleanPaidGroups($request);
    expect($session->get('marketplace_cart')[$key]['quantity'])->toBe(1);
});

test('inventory contention retries only a definitively rejected CAS with a fresh quantity', function (): void {
    $f = marketsFixture();
    $allocation = app(MarketplaceCatalog::class)->allocate($f['listing'], 2, $f['listing']->shipping_location_gid, (string) Str::uuid(), null, $f['identity']);
    $remote = 6;
    $writes = 0;
    Http::fake(function ($request) use (&$remote, &$writes, $f) {
        if (str_contains($request['query'], 'query MarketplaceInventory')) {
            return Http::response(['data' => ['inventoryItem' => ['id' => $f['listing']->shopify_inventory_gid, 'inventoryLevels' => ['nodes' => [['location' => ['id' => $f['listing']->shipping_location_gid], 'quantities' => [['name' => 'available', 'quantity' => $remote]]]], 'pageInfo' => ['hasNextPage' => false]]]]]);
        }
        if (str_contains($request['query'], 'mutation MarketplaceStock')) {
            $writes++;
            if ($writes === 1) {
                $remote = 4; // Two units sold before the first compare-and-swap.

                return Http::response(['data' => ['inventorySetQuantities' => ['userErrors' => [['code' => 'CHANGE_FROM_QUANTITY_STALE', 'message' => 'Quantity changed.']]]]]);
            }
            expect($request['variables']['input']['quantities'][0]['changeFromQuantity'])->toBe(4);
            $remote = $request['variables']['input']['quantities'][0]['quantity'];

            return Http::response(['data' => ['inventorySetQuantities' => ['inventoryAdjustmentGroup' => ['createdAt' => now()->toIso8601String()], 'userErrors' => []]]]);
        }
        throw new RuntimeException('Unexpected fixture request');
    });
    $service = app(MarketplaceShopify::class);
    expect(fn () => $service->syncInventory($f['listing']))->toThrow(Illuminate\Validation\ValidationException::class);
    expect($allocation->fresh()->applied_at)->toBeNull();
    $service->syncInventory($f['listing']);
    $service->syncInventory($f['listing']);
    expect($writes)->toBe(2)->and($remote)->toBe(6)->and($allocation->fresh()->applied_at)->not->toBeNull()
        ->and(Operation::where('kind', 'stock_allocation')->pluck('status')->all())->toBe(['rejected', 'completed']);
});

test('maker earnings exclude test money and display original fees and cumulative confirmed reversals', function (): void {
    $f = marketsFixture();
    $orders = app(MarketplaceOrders::class);
    $checkout = marketsCheckout($f, 3);
    $paid = marketsProvider($checkout);
    $order = $orders->sync($f['connection'], $paid);
    $original = $checkout->snapshot['lines'][0]['maker_total_cents'];
    $shipping = $order->shipping_cents;
    expect($orders->unassignedEarnings($f['maker']->id))->toBe(['pending' => $original + $shipping, 'eligible' => 0]);
    $orders->sync($f['connection'], marketsFulfilled(marketsRefund($paid)));
    $line = $order->lines()->sole();
    expect($orders->unassignedEarnings($f['maker']->id))->toBe(['pending' => 0, 'eligible' => $line->retainedMakerCents() + $shipping]);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=orders')
        ->assertOk()->assertSee('Marketplace fee')->assertSee('Payment processing')->assertDontSee('Sold-item fees')
        ->assertSee('Merchandise reversed for 1 refunded unit')->assertSee('$'.number_format($line->retainedMakerCents() / 100, 2));
    $orders->statement($f['maker']->id, 1);
    expect($orders->unassignedEarnings($f['maker']->id))->toBe(['pending' => 0, 'eligible' => 0]);
    $test = marketsFixture(true);
    $testProvider = marketsFulfilled(marketsProvider(marketsCheckout($test)));
    $testProvider['id'] = 'gid://shopify/Order/901';
    $orders->sync($test['connection'], $testProvider);
    expect($orders->unassignedEarnings($test['maker']->id))->toBe(['pending' => 0, 'eligible' => 0]);
});

test('the original Shopify refund blocks duplicate refunds and a bank payment until its transaction and maker reversal agree', function (bool $loseResponse): void {
    $f = marketsFixture();
    $orders = app(MarketplaceOrders::class);
    $checkout = marketsCheckout($f, 2);
    $provider = marketsFulfilled(marketsProvider($checkout));
    $order = $orders->sync($f['connection'], $provider);
    $line = $order->lines()->sole();
    $statement = $orders->statement($f['maker']->id, 1);
    $orders->approveStatement($statement, 1);
    $service = app(\App\Services\Marketplace\MarketplaceFulfillment::class);
    $uuid = (string) Str::uuid();
    $state = (object) ['successful' => false, 'writes' => 0];
    Http::fake(function ($request) use ($state, $provider, $loseResponse, $uuid) {
        if (str_contains($request['query'], 'MarketplaceRefundPreview')) {
            return Http::response(['data' => ['order' => ['suggestedRefund' => ['amountSet' => ['shopMoney' => ['amount' => '50.00', 'currencyCode' => 'USD']],
                'suggestedTransactions' => [['gateway' => 'shopify_payments', 'parentTransaction' => ['id' => 'gid://shopify/OrderTransaction/950'], 'amountSet' => ['shopMoney' => ['amount' => '50.00']]]]]]]]);
        }
        if (str_contains($request['query'], 'mutation MarketplaceRefund')) {
            $state->writes++;
            expect($request['variables']['input']['note'])->toBe('Markets and Makers refund '.$uuid);

            return $loseResponse ? Http::response([], 503) : Http::response(['data' => ['refundCreate' => ['refund' => ['id' => 'gid://shopify/Refund/1100'], 'userErrors' => []]]]);
        }
        $result = marketsRefund($provider);
        $result['refunds'][0]['note'] = 'Markets and Makers refund '.$uuid;
        if (! $state->successful) {
            $result['refunds'][0]['transactions']['nodes'][0]['status'] = 'PENDING';
        }

        return Http::response(['data' => ['order' => $result]]);
    });
    $submit = fn (string $key) => $service->refund($line->fresh(), 1, 0, 5000, $key, 1);
    if ($loseResponse) {
        expect(fn () => $submit($uuid))->toThrow(\Illuminate\Validation\ValidationException::class);
    } else {
        $submit($uuid);
    }
    expect($orders->providerWorkPending($order))->toBeTrue()
        ->and(fn () => $submit((string) Str::uuid()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and(fn () => $submit($uuid))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and(fn () => $orders->recordPayment($statement, 1, 'FIXTURE-ONLY', $statement->amount_cents))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $state->successful = true;
    $submit($uuid);
    $submit($uuid);
    expect($state->writes)->toBe(1)->and($line->fresh()->refunded_quantity)->toBe(1)
        ->and($orders->providerWorkPending($order))->toBeFalse()->and($statement->fresh()->status)->toBe('review')
        ->and(LedgerEntry::where('order_line_id', $line->id)->where('kind', 'refund')->count())->toBe(1);
})->with(['confirmed create response' => [false], 'lost create response' => [true]]);

test('a stale maker statement reopens with its exact eligible live ledger total before bank recording', function (): void {
    $f = marketsFixture();
    $service = app(MarketplaceOrders::class);
    $service->sync($f['connection'], marketsFulfilled(marketsProvider(marketsCheckout($f))));
    $statement = $service->statement($f['maker']->id, 1);
    $correct = $statement->amount_cents;
    $statement->update(['amount_cents' => $correct + 1]);
    expect(fn () => $service->approveStatement($statement, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($statement->fresh()->amount_cents)->toBe($correct)->and($statement->fresh()->status)->toBe('review');
    $service->approveStatement($statement, 1);
    $statement->refresh()->update(['amount_cents' => $correct + 1]);
    expect(fn () => $service->recordPayment($statement, 1, 'UNRECORDED', $correct + 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($statement->fresh()->amount_cents)->toBe($correct)->and($statement->fresh()->status)->toBe('review')->and($statement->fresh()->bank_reference)->toBeNull();
    $service->approveStatement($statement, 1);
    $service->recordPayment($statement, 1, 'FIXTURE', $correct);
    expect($statement->fresh()->status)->toBe('paid');
});

test('an operator rehearses launch and pause with one click, guarded by current readiness and a version', function () {
    $f = marketsFixture();
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $url = 'https://app.theeverbranch.test/marketplace/operations/launch';
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['checkout_enabled' => false]);
    $launch = app(\App\Services\Marketplace\MarketplaceLaunch::class);
    $before = $launch->revision($settings);
    $post = ['channels' => ['marketplace'], 'revision' => $before];
    $this->actingAs($user)->get($url)->assertForbidden();
    $this->post($url, $post)->assertForbidden();
    config(['marketplace.operator_user_ids' => [$user->id]]);
    $this->get($url)->assertOk()->assertSee('Rehearse launch')->assertSee('Paid checkout is paused')->assertSee('Manage market pickups');
    expect($settings->fresh()->checkout_enabled)->toBeFalse();
    $this->post($url, ['channels' => ['shopify:99999'], 'revision' => $before])->assertSessionHasErrors('channels');
    $this->post($url, $post)->assertRedirect();
    $this->post($url, $post)->assertRedirect();
    expect(app(MarketplaceCheckout::class)->blockers())->toBe([])
        ->and(\App\Models\Marketplace\Audit::where('action', 'launch.activated')->count())->toBe(1);
    $checkout = marketsCheckout($f);
    $this->post($url.'/pause', ['revision' => $before])->assertStatus(409);
    $this->post($url.'/pause', ['revision' => $launch->revision($settings->fresh())])->assertRedirect();
    expect($settings->fresh()->checkout_enabled)->toBeFalse()->and($checkout->fresh()->status)->toBe($checkout->status);
    $this->post($url, $post)->assertStatus(409);
    $settings->update(['shipping_policy' => '']);
    $this->post($url, ['channels' => ['marketplace'], 'revision' => $launch->revision($settings->fresh())])->assertSessionHasErrors('channels');
    $this->post(str_replace('/launch', '/settings', $url), ['promotion_subsidy_limit' => '0', 'checkout_enabled' => '1'])->assertRedirect();
    expect($settings->fresh()->checkout_enabled)->toBeFalse();
});

test('the operator launch checklist links each current blocker and keeps funds evidence read only', function (): void {
    $this->travelTo('2026-12-21 13:31:00 UTC');
    $operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.checkout_provider' => 'everbranch']);
    $tenant = Tenant::create(['name' => 'Fixture Marketplace', 'slug' => 'fixture-marketplace']);
    \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'name' => 'Fixture Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $operator->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $settings = app(MarketplaceAccess::class)->settings();
    $this->mock(\App\Services\Marketplace\MarketplaceNativeCheckout::class)->shouldReceive('blockers')->andReturn([
        'Approve studio pickup for this item.',
        'Complete tax setup.',
        'Verify live Stripe payment callbacks before launch.',
    ]);
    $funds = $this->mock(\App\Services\Marketplace\MarketplaceCashControl::class);
    $funds->shouldReceive('required')->once()->andReturnTrue();
    $funds->shouldReceive('status')->once()->andReturn([
        'state' => 'stale', 'message' => 'Run a new funds check before resuming sales and payouts.', 'checked_at' => '2026-12-21T11:00:00+00:00',
    ]);
    $h = 'https://app.theeverbranch.test';
    $launch = $h.'/marketplace/operations/launch';
    $page = $this->actingAs($operator)->get($launch)->assertOk();
    expect($page->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $page->assertSeeText('Settings checked')->assertSeeText('Dec 21, 8:31 am EST')->assertSeeText('3 checks open')
        ->assertSeeInOrder(['Operator', 'Approve studio pickup for this item.', 'Review pickup approval', 'Complete tax setup.', 'Review tax approval', 'Platform', 'Verify live Stripe payment callbacks before launch.', 'View callback checks'])
        ->assertSee('#launch-pilot-delivery', false)->assertSee('#launch-tax', false)->assertSee('markets-and-makers-connect.md#first-live-pilot', false)
        ->assertSeeText('Last funds check')->assertSeeText('Dec 21, 6:00 am EST')->assertSeeText('Check needed')
        ->assertSeeText('Check marketplace funds')->assertSee('action="'.$launch.'/funds"', false)
        ->assertDontSee('name="channels[]"', false)->assertDontSeeText('Finish Stripe onboarding')->assertDontSeeText('Rehearse launch');
    $this->get($h.'/marketplace/operations?tab=payments&launch_review=1')->assertOk()
        ->assertSee('id="marketplace-checkout-settings"  open', false)->assertSee('id="launch-tax"', false);
    expect($settings->fresh()->checkout_enabled)->toBeFalse();
    $this->post($launch, ['revision' => app(\App\Services\Marketplace\MarketplaceLaunch::class)->revision($settings), 'channels' => ['marketplace']])
        ->assertSessionHasErrors('channels');
    expect($settings->fresh()->checkout_enabled)->toBeFalse();
    Http::assertNothingSent();
});

test('only a marketplace operator can explicitly refresh the reserve without opening checkout', function (): void {
    $operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.checkout_provider' => 'everbranch']);
    $tenant = Tenant::create(['name' => 'Fixture Marketplace', 'slug' => 'fixture-marketplace']);
    \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'name' => 'Fixture Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['checkout_enabled' => false]);
    $launch = 'https://app.theeverbranch.test/marketplace/operations/launch';
    $this->actingAs($operator)->post($launch.'/funds')->assertForbidden();

    $operator->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $funds = $this->mock(\App\Services\Marketplace\MarketplaceCashControl::class);
    $pending = ['state' => 'review', 'waiting_for_reserve' => true, 'checked_at' => now()->toIso8601String(),
        'message' => 'Check again after Stripe settles the deposit.',
        'reserve_cents' => 0, 'refund_target_cents' => 50000, 'refund_pending_cents' => 50000];
    $funds->shouldReceive('required')->andReturnTrue();
    $funds->shouldReceive('refresh')->once()->andReturn($pending);
    $funds->shouldReceive('status')->once()->andReturn($pending);
    $funds->shouldReceive('configured')->once()->andReturnFalse();
    $this->post($launch.'/funds')->assertRedirect($launch.'#launch-refund-reserve');
    $this->get($launch)->assertOk()->assertSeeText('Deposit pending')
        ->assertSeeInOrder(['Available', '$0.00', 'Required', '$500.00', 'Pending', '$500.00']);
    expect($settings->fresh()->checkout_enabled)->toBeFalse();
});

test('ordinary terms require fresh consent only for native economic changes and preserve the original checkout', function () {
    $legacy = \App\Models\Marketplace\RateAgreement::create(['scope_key' => 'global', 'version' => 1, 'kind' => MarketplaceRates::US_STANDARD, 'value' => 650, 'terms' => 'Prior per-item fee']);
    $fixture = marketsFixture();
    $rates = app(MarketplaceRates::class);
    $actor = User::factory()->create();
    $maker = $fixture['maker'];
    $owner = $fixture['identity'];
    $rate = $fixture['rate'];
    $listing = $fixture['listing'];
    expect($rate->version)->toBe(2)
        ->and($legacy->fresh()->terms)->toBe('Prior per-item fee')
        ->and(fn () => $rates->accept($maker, $owner, $legacy))->toThrow(\Illuminate\Validation\ValidationException::class);
    $checkout = marketsCheckout($fixture, 2);
    expect($checkout->snapshot['lines'][0]['fees'])->toMatchArray(['marketplace_cents' => 1000, 'processing_cents' => 325, 'sold_item_cents' => 0, 'maker_cents' => 8675, 'policy_version' => 1])
        ->and(MarketplaceRates::saleFees(1000, 10, true))->toBe(['marketplace_cents' => 750, 'processing_cents' => 325, 'sold_item_cents' => 0, 'maker_cents' => 8925]);
    \App\Services\Marketplace\PilotPolicy::publish(['boost_cents' => 5600, 'pickup_reward_bps' => 150], 1, $actor);
    expect($rates->global()->is($rate))->toBeTrue()->and($rates->accepted($listing))->toBeTrue();
    \App\Services\Marketplace\PilotPolicy::publish(['standard_bps' => 1125, 'retail_bps' => 825, 'processing_cents' => 19, 'processing_bps' => 285], 2, $actor);
    $new = $rates->global();
    expect($new->version)->toBe(3)->and($rates->accepted($listing))->toBeFalse()
        ->and(fn () => $rates->allocateOrderFees($checkout->snapshot['lines']))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $rates->accept($maker, $owner, $rate))->toThrow(\Illuminate\Validation\ValidationException::class);
    $rates->accept($maker, $owner, $new);
    expect($rates->accepted($listing))->toBeTrue()
        ->and(marketsCheckout($fixture, 2)->snapshot['lines'][0]['fees'])->toMatchArray(['marketplace_cents' => 1125, 'processing_cents' => 304, 'policy_version' => 3])
        ->and($checkout->fresh()->snapshot['lines'][0]['maker_total_cents'])->toBe(8675);
    $this->get('https://marketsandmakers.test/seller-fees')->assertOk()->assertSee('11.25% per sale')->assertSee('8.25% marketplace fee')->assertSee('2.85% + 19¢ per order');
});
