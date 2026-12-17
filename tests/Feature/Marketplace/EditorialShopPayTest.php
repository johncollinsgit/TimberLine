<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\SellerLaunch;
use App\Services\Marketplace\ShopifyChannelCommission;
use App\Services\Marketplace\StoreOrderChannels;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.seller_checks' => true, 'marketplace.checkout_provider' => 'everbranch']);
    $tenant = Tenant::create(['name' => 'Fixture', 'slug' => 'fixture']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Fixture', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();

    $domain = 'modernforestry.myshopify.com';
    $maker = $this->maker = Maker::create(['slug' => 'modern-forestry-nmeiji', 'name' => 'Modern Forestry', 'status' => 'approved',
        'city' => 'Easley', 'story' => 'Local fixture', 'private_details' => ['retail_fee_benefit' => ['verified_by' => 1, 'expires_at' => now()->addMonth()->toIso8601String()]]]);
    $install = $this->install = Operation::create(['uuid' => Str::uuid(), 'kind' => 'mm_direct_store_install', 'status' => 'connected',
        'subject_id' => $maker->id, 'payload' => ['domain' => $domain, 'mode' => 'test']]);
    config(['marketplace.order_channels' => [$domain => ['installation_id' => $install->id, 'direct' => true, 'maker_id' => $maker->id, 'app_id' => '12345',
        'shop_gid' => 'gid://shopify/Shop/1', 'webhook_secret' => 'fixture', 'storefront_token' => 'fixture', 'mode' => 'test', 'enabled' => true]],
        'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '111', 'evergrove_channel.partner_token' => 'fixture']);
    app(MarketplaceAccess::class)->settings()->update(['readiness' => ['live_shopify_installations' => [$install->id]]]);
    $launch = app(SellerLaunch::class);
    $launch->save($maker, $launch->revision([]), 1, 'fixture', fn () => [
        'path' => 'shopify', 'submitted' => true, 'rights' => true,
        'verified' => ['shopify' => ['signature' => $launch->signature($maker, 'shopify')]],
        'tests' => ['shopify' => ['stores' => [$install->id => $domain]]],
    ]);
    $this->share = function (string $variant) use ($maker, $install, $domain) {
        $row = ChannelVariant::create(['maker_id' => $maker->id, 'channel_installation_id' => $install->id, 'shop_domain' => $domain,
            'product_id' => '14', 'variant_id' => $variant, 'visible' => true, 'checked_at' => now(), 'title' => 'Fixture candle',
            'snapshot' => ['url' => null, 'available' => true, 'price_cents' => 3000]]);
        Operation::create(['uuid' => app(StoreOrderChannels::class)->receiptKey($row), 'kind' => 'hosted_store_terms', 'status' => 'accepted',
            'subject_id' => $maker->id, 'payload' => ['terms' => StoreOrderChannels::terms(), 'domain' => $domain, 'app_id' => 'gid://shopify/App/12345']]);

        return $row;
    };
    $this->row = ($this->share)('39401733619900');
    $this->item = collect(config('marketplace_editorial_shop.products'))->firstWhere('slug', 'christmas-garland');
});

it('links a reviewed candle to its exact approved channel option and checks billing once per editorial page', function () {
    $related = ($this->share)('38117694668988');
    $otherOption = ($this->share)('39401733619901');
    $plan = ['shop' => ['id' => 'gid://shopify/Shop/1', 'myshopifyDomain' => 'modernforestry.myshopify.com'],
        'currentBillingCycle' => ['endTime' => now()->addMonth()->toISOString()],
        'items' => [['handle' => ShopifyChannelCommission::METER, 'discount' => null, 'price' => ['currency' => 'USD', 'active' => true,
            'tiers' => [['upTo' => null, 'amount' => '0', 'amountPerUnit' => '0.01']]]]]];
    Http::fake(['partners.shopify.com/*' => Http::sequence()->push(['data' => ['activeSubscription' => $plan]])
        ->push(['data' => ['activeSubscription' => null]])->push(['data' => ['activeSubscription' => null]])]);
    $url = 'https://marketsandmakers.test/shop/goods/modern-forestry-nmeiji/christmas-garland';
    $this->get($url)->assertOk()->assertSee('/shop/store/'.$this->row->id.'"', false)->assertDontSee('/shop/store/'.$otherOption->id.'"', false)
        ->assertDontSee($this->item['product_url'], false)
        ->assertViewHas('related', fn ($items) => $items->pluck('checkout_url')->contains(route('marketplace.public.selected-catalog.visit', $related->id)));
    Http::assertSentCount(1);
    expect(app(StoreOrderChannels::class)->ready($this->row))->toBeFalse();
    $this->get($url)->assertOk()->assertDontSee('Shop this product')->assertSee('Preview this find');
    Http::assertSentCount(3);
    expect(Checkout::count())->toBe(0);
});

it('stops after one billing timeout and leaves the whole editorial page in preview', function () {
    ($this->share)('38117694668988');
    $calls = 0;
    Http::fake(['partners.shopify.com/*' => function ($request) use (&$calls) {
        $calls++;

        return Http::failedConnection()($request);
    }]);
    $this->get('https://marketsandmakers.test/shop/goods/modern-forestry-nmeiji/christmas-garland')
        ->assertOk()->assertDontSee('Shop this product')->assertSee('Preview this find');
    expect($calls)->toBe(1);
});

it('rejects ambiguous editorial links, other shops and unlisted options before checking billing', function () {
    $channels = app(StoreOrderChannels::class);
    $source = $this->item['source_url'];
    $url = $this->item['product_url'];
    foreach ([$source, $url.'&variant=111', $url.'#fragment', $source.'?variant=039401733619900', $source.'?variant=111',
        str_replace('https:', 'http:', $url), str_replace('.com/', '.com.example.test/', $url), str_replace('christmas-garland', 'another', $url)] as $invalid) {
        expect($channels->editorialCheckout($this->maker, [...$this->item, 'product_url' => $invalid]))->toBeNull();
    }
    expect($channels->editorialCheckout($this->maker, [...$this->item, 'purchase_mode' => 'quote']))->toBeNull()
        ->and($channels->editorialCheckout($this->maker, [...$this->item, 'maker_slug' => 'another-shop']))->toBeNull();
    config(['marketplace.hosted_shop_pay_shops' => []]);
    expect($channels->editorialCheckout($this->maker, $this->item))->toBeNull();
    Http::assertNothingSent();
});

it('keeps previews when the row, store, accepted terms or seller launch is no longer eligible', function () {
    $resolve = fn () => app(StoreOrderChannels::class)->editorialCheckout($this->maker, $this->item);
    $this->row->update(['shop_domain' => 'different-shop.myshopify.com']);
    expect($resolve())->toBeNull();
    $this->row->update(['shop_domain' => 'modernforestry.myshopify.com', 'checked_at' => now()->subHours(2)]);
    expect($resolve())->toBeNull();
    $this->row->update(['checked_at' => now(), 'visible' => false]);
    expect($resolve())->toBeNull();
    $snapshot = $this->row->snapshot;
    $this->row->update(['visible' => true, 'snapshot' => [...$snapshot, 'available' => false]]);
    expect($resolve())->toBeNull();
    $this->row->update(['snapshot' => $snapshot]);
    $this->install->update(['status' => 'revoked']);
    expect($resolve())->toBeNull();
    $this->install->update(['status' => 'connected']);
    Operation::where('kind', 'hosted_store_terms')->update(['status' => 'expired']);
    expect($resolve())->toBeNull();
    Operation::where('kind', 'hosted_store_terms')->update(['status' => 'accepted']);
    Operation::where('kind', 'seller_launch')->delete();
    expect($resolve())->toBeNull();
    Http::assertNothingSent();
});
