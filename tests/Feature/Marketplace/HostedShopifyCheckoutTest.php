<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PaymentEvent;
use App\Models\Marketplace\Store;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\HostedCheckoutResume;
use App\Services\Marketplace\HostedOrderReceipt;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\ShopifyChannelCommission;
use App\Services\Marketplace\ShopifyVideoAttribution;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\ShopifyCommissionPlan;

beforeEach(function () {
    $domain = 'connected-channel.myshopify.com';
    $host = 'marketsandmakers.test';
    $this->base = 'https://'.$host;
    config(['marketplace.host' => $host, 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Channel maker', 'slug' => 'channel-maker']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Marketplace', 'host' => $host, 'verified_at' => now()]);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Channel maker', 'slug' => 'channel-maker', 'city' => 'Easley', 'story' => 'Fixture', 'status' => 'approved']);
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->owner = $owner;
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $shop = ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => $domain, 'store_key' => 'retail', 'store_role' => 'retail', 'access_token' => 'retail-fixture', 'installed_at' => now()]);
    $this->row = ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $shop->id, 'shop_domain' => $domain, 'product_id' => '90',
        'inventory_item_id' => '115', 'variant_id' => '88', 'title' => 'Blue cup', 'checked_at' => now(), 'visible' => true, 'snapshot' => ['price_cents' => 2000, 'available' => true]]);
    config(['marketplace.order_channels' => [$domain => ['maker_id' => $this->maker->id, 'app_id' => '12345', 'shop_gid' => 'gid://shopify/Shop/112', 'webhook_secret' => 'test-hook',
        'storefront_token' => 'storefront-fixture', 'admin_token' => 'admin-fixture', 'mode' => 'test', 'enabled' => true]]]);
    $this->key = (string) Str::uuid();
    $this->state = (object) ['test' => true, 'payment' => 'PAID', 'subtotal' => '40.00', 'refunded' => '0.00', 'units' => 2, 'app' => 'gid://shopify/App/12345', 'unavailable' => false, 'carts' => 0];
    $state = $this->state;
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($domain, $state) {
        if ($request->url() === 'https://partners.shopify.com/101/api/2026-10/graphql.json') {
            expect($request['query'])->toBe(ShopifyChannelCommission::SUBSCRIPTION)
                ->and($request['variables'])->toBe(['app' => $state->app, 'shop' => 'gid://shopify/Shop/112']);

            return Http::response(['data' => ['activeSubscription' => ShopifyCommissionPlan::forShop($domain, 'gid://shopify/Shop/112', $state->app)]]);
        }
        if ($request->url() === 'https://api.shopify.com/auth/access_token') {
            return Http::response(['access_token' => 'fixture-billing']);
        }
        if ($request->url() === 'https://api.shopify.com/app/2026-10/events') {
            expect($request->hasHeader('Authorization', 'Bearer fixture-billing'))->toBeTrue()
                ->and($request['event_handle'])->toBe(ShopifyChannelCommission::METER)->and($request['shop_id'])->toBe('gid://shopify/Shop/112');
            $state->events[] = $request->data();

            return Http::response([], 202);
        }
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];
        $query = $request['query'];
        if ($query === MarketplaceHostedShopify::CART) {
            expect($request->url())->toBe('https://'.$domain.'/api/2026-10/graphql.json');
            expect($request->header('X-Shopify-Storefront-Access-Token'))->toBe(['storefront-fixture']);
            $input = $request['variables']['input'];
            $state->cartInput = $input;
            $expected = $state->expectedLines ?? [['quantity' => 2, 'merchandiseId' => 'gid://shopify/ProductVariant/88']];
            expect($input['sourceName'])->toBe('markets-and-makers')->and($input['lines'])->toBe($expected);
            $state->cartLines = array_map(fn ($line) => ['quantity' => $line['quantity'], 'merchandise' => [
                'id' => $line['merchandiseId'], 'availableForSale' => true, 'price' => ['amount' => '20.00', 'currencyCode' => 'USD'],
            ]], $expected);
            $state->attributes = $input['attributes'];
            $state->carts++;

            return Http::response(['data' => ['cartCreate' => ['userErrors' => [], 'cart' => ['id' => 'gid://shopify/Cart/fixture?key=fixture',
                'checkoutUrl' => 'https://'.$domain.'/checkout/fixture', 'lines' => ['nodes' => $state->cartLines]]]]]);
        }
        if ($query === HostedCheckoutResume::CART) {
            expect($request->url())->toBe('https://'.$domain.'/api/2026-10/graphql.json')
                ->and($request->header('X-Shopify-Storefront-Access-Token'))->toBe(['storefront-fixture'])
                ->and($request['variables'])->toBe(['id' => 'gid://shopify/Cart/fixture?key=fixture', 'channelId' => null]);
            $cart = ['id' => $request['variables']['id'], 'checkoutUrl' => 'https://'.$domain.'/checkout/resumed', 'attributes' => $state->attributes,
                'lines' => ['nodes' => array_reverse($state->cartLines)]];
            foreach ($state->changedCart ?? [] as $field => $value) {
                data_set($cart, $field, $value);
            }
            if ($state->paymentDuringRead ?? false) {
                Checkout::sole()->update(['paid_at' => now(), 'status' => 'paid']);
            }

            return Http::response(['data' => ['cart' => ($state->missingCart ?? false) ? null : $cart]]);
        }
        if (isset($state->newPrice) && str_starts_with($query, 'query SelectedCatalogVariant(')) {
            expect($request->url())->toBe('https://'.$domain.'/admin/api/2026-10/graphql.json')
                ->and($request->header('X-Shopify-Access-Token'))->toBe(['retail-fixture'])
                ->and($request['variables']['id'])->toBe('gid://shopify/ProductVariant/88');

            return Http::response(['data' => ['shop' => ['myshopifyDomain' => $domain, 'currencyCode' => 'USD'],
                'productVariant' => ['legacyResourceId' => '88', 'title' => 'Sea glass', 'availableForSale' => true,
                    'price' => $state->newPrice, 'inventoryItem' => ['legacyResourceId' => '115', 'tracked' => false],
                    'product' => ['legacyResourceId' => '90', 'title' => 'Blue cup', 'status' => 'ACTIVE',
                        'onlineStoreUrl' => 'https://'.$domain.'/products/blue-cup']]]]);
        }
        expect($request->url())->toBe('https://'.$domain.'/admin/api/2026-10/graphql.json')->and($request->header('X-Shopify-Access-Token'))->toBe(['admin-fixture']);
        if ($query === MarketplaceHostedShopify::WALLET) {
            return Http::response(['data' => ['shop' => ['id' => 'gid://shopify/Shop/112', 'myshopifyDomain' => $domain,
                'paymentSettings' => ['supportedDigitalWallets' => $state->wallets ?? ['SHOPIFY_PAY']]],
                'currentAppInstallation' => ['app' => ['id' => $state->app]]]]);
        }
        if ($query === MarketplaceHostedShopify::GRANT) {
            return Http::response(['data' => ['shop' => ['id' => 'gid://shopify/Shop/112', 'myshopifyDomain' => $domain, 'currencyCode' => 'USD', 'primaryDomain' => ['host' => $domain]],
                'currentAppInstallation' => ['app' => ['id' => 'gid://shopify/App/12345'], 'accessScopes' => array_map(fn ($x) => ['handle' => $x],
                    ($state->revoked ?? false) ? ['read_orders'] : ['read_orders', 'read_products', 'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts'])]]]);
        }
        if ($query === HostedOrderReceipt::ORIGIN) {
            return Http::response(['data' => ['shop' => ['myshopifyDomain' => $domain],
                'order' => ['id' => 'gid://shopify/Order/100', 'app' => ['id' => $state->app]]]]);
        }
        expect($query)->toBe(HostedOrderReceipt::ORDER);
        if ($state->unavailable) {
            return Http::response([], 503);
        }

        return Http::response(['data' => ['shop' => ['myshopifyDomain' => $domain], 'order' => ['id' => 'gid://shopify/Order/100', 'name' => '#100', 'test' => $state->test,
            'app' => ['id' => $state->app], 'customAttributes' => $state->attributes, 'displayFinancialStatus' => $state->payment, 'updatedAt' => now()->toISOString(),
            'displayFulfillmentStatus' => 'UNFULFILLED', 'cancelledAt' => null, 'taxesIncluded' => false, 'subtotalPriceSet' => $money('40.00'),
            'currentSubtotalPriceSet' => $money($state->subtotal), 'totalPriceSet' => $money('44.50'), 'totalRefundedSet' => $money($state->refunded),
            'lineItems' => ['nodes' => [['quantity' => 2, 'currentQuantity' => $state->units, 'variant' => ['id' => 'gid://shopify/ProductVariant/88']]], 'pageInfo' => ['hasNextPage' => false]]]]]);
    });
    $this->send = function (?string $id = null, string $secret = 'test-hook') use ($domain) {
        $raw = json_encode(['id' => 100, 'note_attributes' => [['name' => 'markets_makers_checkout', 'value' => $this->key]]]);

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/channel-orders/shopify', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $domain,
            'HTTP_X_SHOPIFY_TOPIC' => 'orders/updated', 'HTTP_X_SHOPIFY_EVENT_ID' => $id ?? (string) Str::uuid(), 'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $secret, true))], $raw);
    };
    $this->buy = function () {
        $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$this->row->id.'/fulfillment', ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])->assertRedirect()->assertSessionHasNoErrors();

        return $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->base.'/shop/store/'.$this->row->id.'/checkout', ['key' => $this->key, 'quantity' => 2]);
    };
});

it('continues from the selected store option to its own authorized Shopify cart', function () {
    $this->row->update(['variant_id' => '87', 'snapshot' => ['option' => 'Small', 'price_cents' => 1800, 'available' => true]]);
    $large = $this->row->replicate();
    $large->fill(['variant_id' => '88', 'snapshot' => ['option' => 'Large', 'photo' => null, 'price_cents' => 2000, 'available' => true]])->save();
    $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class)->shouldReceive('refresh')->twice()->with($large->id);

    $card = $this->get($this->base.'/shop?q=Blue&store_variant='.$large->id)->assertOk()->assertDontSee('>Large</a>', false)->assertSee('$20.00');
    $preview = $this->base.'/shop/store/'.$large->id;
    $card->assertSee($preview.'"', false)->assertDontSee($this->base.'/shop/store/'.$this->row->id.'"', false);
    $this->get($preview)->assertOk()->assertSee('>Large</a>', false)->assertSee('>Small</a>', false)
        ->assertSeeText('Preview only · Checkout unavailable')->assertDontSee('Continue to Shopify checkout');
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$large->id.'/fulfillment', ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($preview)->assertOk()->assertSee($preview.'/checkout', false);
    $this->post($preview.'/checkout', ['key' => $this->key, 'quantity' => 2])->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    expect($this->state->carts)->toBe(1); // The provider fixture verifies merchandiseId is variant 88.
});

it('requests Shop Pay on the attributed cart and applies the verified retail fee exactly once', function () {
    expect(config('marketplace.hosted_shop_pay_shops'))->toBe(['modern-forestry-nmeiji' => 'modernforestry.myshopify.com']);
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->row->shop_domain], 'marketplace.shop_pay_enabled' => false]);
    $this->maker->update(['private_details' => ['retail_fee_benefit' => ['verified_by' => 1, 'expires_at' => now()->addMonth()->toIso8601String()]]]);
    $this->row->update(['snapshot' => [...$this->row->snapshot, 'option' => '16 oz', 'photo' => '/images/marketplace/modern-forestry/pouring-candles.webp']]);
    $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class)->shouldReceive('refresh')->twice()->with($this->row->id);
    $url = $this->base.'/shop/store/'.$this->row->id;
    $data = ['quantity' => 2, 'key' => $this->key, 'wallet' => 'shop_pay'];
    $this->get($url)->assertOk()->assertDontSee('Buy with Shop Pay');
    $this->post($url.'/checkout', $data)->assertStatus(423);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$this->row->id.'/fulfillment',
        ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])->assertRedirect()->assertSessionHasNoErrors();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($url)->assertOk()->assertSee('name="wallet" value="shop_pay"', false)
        ->assertSee('Add to bag')->assertSee('Other payment methods')->assertSee('Buy with Shop Pay');
    $this->post($url.'/checkout', $data)->assertStatus(303)->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    $this->post($url.'/checkout', $data)->assertRedirect('https://connected-channel.myshopify.com/checkout/resumed');
    $this->state->missingCart = true;
    $this->post($url.'/checkout', $data)->assertConflict();
    $this->state->missingCart = false;
    $this->post($url.'/checkout', ['quantity' => 2, 'key' => $this->key])->assertConflict();
    $snapshot = Checkout::sole()->snapshot;
    expect($this->state->carts)->toBe(1)->and($this->state->cartInput['buyerIdentity'])->toBe(['preferences' => ['wallet' => ['shop_pay']]])
        ->and(array_column($this->state->attributes, 'value', 'key'))->toBe(['markets_makers_checkout' => $this->key, 'markets_makers_reference' => $snapshot['nonce']])
        ->and($snapshot['commission_bps'])->toBe(750)->and(Checkout::sole()->paid_at)->toBeNull();
    $receipt = $this->base.'/account/shop-orders/'.$this->key;
    $this->post($receipt.'/resume')->assertRedirect('https://connected-channel.myshopify.com/checkout/resumed');
    $this->state->wallets = [];
    $this->get($receipt)->assertOk()->assertDontSee('Return to Shopify checkout');
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->postJson($url.'/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('wallet');
    expect($this->state->carts)->toBe(1);
    $event = (string) Str::uuid();
    ($this->send)($event)->assertNoContent();
    ($this->send)($event)->assertNoContent();
    $commission = Operation::where('kind', MarketplaceHostedShopify::FEE)->sole();
    expect($commission->result['fee_cents'])->toBe(300);
    $this->state->payment = 'PARTIALLY_REFUNDED';
    $this->state->units = 1;
    $this->state->subtotal = $this->state->refunded = '20.00';
    ($this->send)()->assertNoContent();
    expect($commission->fresh()->result['fee_cents'])->toBe(150);
});

it('returns a shopper to the same option when Shop Pay becomes unavailable', function () {
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->row->shop_domain]]);
    $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class)->shouldReceive('refresh')->twice()->with($this->row->id);
    $this->withSession(['marketplace_identity' => $this->owner->id])
        ->post($this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$this->row->id.'/fulfillment',
            ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])
        ->assertRedirect()->assertSessionHasNoErrors();

    $url = $this->base.'/shop/store/'.$this->row->id;
    $data = ['quantity' => 2, 'key' => $this->key];
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($url)->assertOk()->assertSee('Buy with Shop Pay');
    $this->state->wallets = [];
    $this->post($url.'/checkout', $data + ['wallet' => 'shop_pay'])->assertRedirect($url)->assertSessionHasErrors('wallet');
    expect(Checkout::count())->toBe(0)->and($this->state->carts)->toBe(0);
    $this->get($url)->assertOk()->assertSee('Shop Pay is unavailable. Review your checkout options.')
        ->assertSee('Continue to Shopify checkout')->assertSee('name="quantity" value="2"', false)
        ->assertDontSee('Buy with Shop Pay');
    $this->post($url.'/checkout', $data)->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    expect($this->state->carts)->toBe(1)->and($this->state->cartInput)->not->toHaveKey('buyerIdentity');
});

it('keeps the wallet tied to both maker and shop and leaves ordinary checkout unchanged', function () {
    $url = $this->base.'/shop/store/'.$this->row->id.'/checkout';
    $data = ['quantity' => 2, 'key' => $this->key];
    $this->postJson($url, $data + ['wallet' => 'bogus'])->assertUnprocessable()->assertJsonValidationErrors('wallet');
    foreach (['unrelated' => $this->row->shop_domain, $this->maker->slug => 'different.myshopify.com'] as $slug => $domain) {
        config(['marketplace.hosted_shop_pay_shops' => [$slug => $domain]]);
        $this->postJson($url, $data + ['wallet' => 'shop_pay'])->assertUnprocessable()->assertJsonValidationErrors('wallet');
    }
    expect(Checkout::count())->toBe(0);
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->row->shop_domain]]);
    ($this->buy)()->assertRedirect();
    expect($this->state->cartInput)->not->toHaveKey('buyerIdentity');
});

it('resumes only the original buyer’s cart and leaves legacy receipts readable', function () {
    ($this->buy)()->assertRedirect();
    $receipt = $this->base.'/account/shop-orders/'.$this->key;
    $checkout = Checkout::sole();
    $snapshot = $checkout->snapshot;
    unset($snapshot['channel_binding'], $snapshot['lines'], $snapshot['shop_pay_requested']);
    $checkout->update(['snapshot' => $snapshot]);
    $this->get($receipt)->assertOk()->assertSee($receipt.'/resume')->assertDontSee($checkout->provider_cart['url']);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($receipt.'/resume')->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($receipt.'/resume')
        ->assertStatus(303)->assertRedirect('https://connected-channel.myshopify.com/checkout/resumed')->assertHeader('Referrer-Policy', 'no-referrer');
    Http::assertNotSent(fn (Request $request) => $request['query'] === MarketplaceHostedShopify::WALLET);
    $this->state->revoked = true;
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    config(['marketplace.order_channels' => []]);
    $this->get($receipt)->assertOk()->assertSee('Blue cup')->assertDontSee('Return to Shopify checkout')
        ->assertSee('Check status')->assertSee('Back to bag');
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    expect($this->state->carts)->toBe(1)->and($checkout->fresh()->snapshot)->toBe($snapshot);
});

it('resumes a guest bag only in its own session with every original variant still available', function () {
    $second = $this->row->replicate();
    $second->fill(['variant_id' => '89', 'inventory_item_id' => '116', 'title' => 'Green cup'])->save();
    $this->state->expectedLines = [['quantity' => 2, 'merchandiseId' => 'gid://shopify/ProductVariant/88'],
        ['quantity' => 1, 'merchandiseId' => 'gid://shopify/ProductVariant/89']];
    foreach ([$this->row, $second] as $row) {
        $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$row->id.'/fulfillment',
            ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])->assertRedirect()->assertSessionHasNoErrors();
    }
    $this->withSession(['marketplace_identity' => null]);
    $this->post($this->base.'/shop/store/'.$this->row->id.'/bag', ['quantity' => 2])->assertRedirect('/cart');
    $this->post($this->base.'/shop/store/'.$second->id.'/bag', ['quantity' => 1])->assertRedirect('/cart');
    $groups = $this->get($this->base.'/cart')->assertOk()->viewData('shopGroups');
    $key = reset($groups)['key'];
    $this->post($this->base.'/cart/store/checkout', ['group' => array_key_first($groups), 'key' => $key])->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    $receipt = $this->base.'/account/shop-orders/'.$key;
    $this->post($receipt.'/resume')->assertRedirect('https://connected-channel.myshopify.com/checkout/resumed');
    $this->get($this->base.'/account/shop-orders')->assertOk()->assertSee('My bag')->assertSee($key);
    $second->update(['visible' => false]);
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->withSession(['marketplace_cart_owner' => Str::random(64)])->post($receipt.'/resume')->assertNotFound();
    $this->get($this->base.'/account/shop-orders')->assertOk()->assertDontSee($key)->assertSee('Explore the shop');
    expect(Checkout::sole()->identity_id)->toBeNull()->and($this->state->carts)->toBe(1);
});

it('blocks stale checkout settings, terms and catalog selections before sending the cart ID', function () {
    $settings = config('marketplace.order_channels');
    $domain = $this->row->shop_domain;
    $settings[$domain]['channel_binding'] = 'original';
    config(['marketplace.order_channels' => $settings]);
    ($this->buy)()->assertRedirect();
    $receipt = $this->base.'/account/shop-orders/'.$this->key;
    $checkout = Checkout::sole();
    foreach (['channel_binding' => 'replacement', 'shop_gid' => 'gid://shopify/Shop/113', 'mode' => 'live', 'enabled' => false] as $field => $value) {
        config(['marketplace.order_channels' => [$domain => [...$settings[$domain], $field => $value]]]);
        $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    }
    config(['marketplace.order_channels' => $settings]);
    $this->row->update(['variant_id' => '91']);
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->row->update(['variant_id' => '88', 'snapshot' => ['price_cents' => 2100, 'available' => true]]);
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->row->update(['snapshot' => ['price_cents' => 2000, 'available' => true]]);
    $this->get($receipt)->assertOk()->assertSee('Return to Shopify checkout');
    $checkout->update(['expires_at' => now()->subMinute()]);
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $checkout->update(['expires_at' => now()->addDay()]);
    Operation::where('kind', 'hosted_store_terms')->update(['status' => 'revoked']);
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    Http::assertNotSent(fn (Request $request) => $request['query'] === HostedCheckoutResume::CART);
});

it('refuses a changed or missing Shopify cart and rechecks payment after the read', function () {
    ($this->buy)()->assertRedirect();
    $receipt = $this->base.'/account/shop-orders/'.$this->key;
    foreach (['id' => 'gid://shopify/Cart/other', 'checkoutUrl' => 'https://other.myshopify.com/checkout',
        'attributes.0.value' => (string) Str::uuid(), 'attributes.1.value' => 'wrong', 'lines.nodes.0.quantity' => 3,
        'lines.nodes.0.merchandise.id' => 'gid://shopify/ProductVariant/89', 'lines.nodes.0.merchandise.availableForSale' => false,
        'lines.nodes.0.merchandise.price.currencyCode' => 'CAD', 'lines.nodes.0.merchandise.price.amount' => '22.00'] as $field => $value) {
        $this->state->changedCart = [$field => $value];
        $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    }
    $this->state->changedCart = [];
    $this->state->missingCart = true;
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->state->missingCart = false;
    $this->state->paymentDuringRead = true;
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    expect($this->state->carts)->toBe(1)->and(Checkout::sole()->paid_at)->not->toBeNull();
});

it('takes an attributed Shopify checkout only with maker terms and recognizes one verified sale, refunds and merchant commission', function () {
    $url = $this->base.'/shop/store/'.$this->row->id.'/checkout';
    $input = ['quantity' => 2, 'key' => $this->key];
    $this->post($url, $input)->assertStatus(423);
    ($this->buy)()->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    $this->post($url, $input)->assertRedirect();
    expect($this->state->carts)->toBe(1)->and(Checkout::sole()->paid_at)->toBeNull()->and(Order::count())->toBe(0);
    $receipt = $this->base.'/account/shop-orders/'.$this->key;
    $this->get($receipt)->assertOk()->assertSee('Awaiting payment confirmation');
    ($this->send)(null, 'wrong')->assertUnauthorized();
    $event = (string) Str::uuid();
    ($this->send)($event)->assertNoContent();
    ($this->send)($event)->assertNoContent();
    $commission = Operation::where('kind', MarketplaceHostedShopify::FEE)->sole();
    expect($commission->result['fee_cents'])->toBe(400)->and($commission->status)->toBe('test')->and(Order::count())->toBe(0);
    $this->get($receipt)->assertOk()->assertSee('#100')->assertSee('$44.50');
    $this->post($receipt.'/resume')->assertRedirect($receipt)->assertSessionHasErrors('checkout');
    $this->state->payment = 'PARTIALLY_REFUNDED';
    $this->state->units = 1;
    $this->state->refunded = '20.00';
    $this->state->subtotal = '20.00';
    ($this->send)()->assertNoContent();
    expect($commission->fresh()->result['fee_cents'])->toBe(200);
    $this->state->payment = 'REFUNDED';
    $this->state->units = 0;
    $this->state->refunded = '44.50';
    $this->state->subtotal = '0.00';
    ($this->send)()->assertNoContent();
    expect($commission->fresh()->result['fee_cents'])->toBe(0)->and($commission->fresh()->status)->toBe('reversed');
    $this->get($receipt)->assertOk()->assertSeeText('Refunded $44.50')->assertSeeText('$0.00')->assertDontSee('/resume');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($receipt)->assertNotFound();
    $this->get($this->base.'/maker/'.$this->maker->id.'/channel-orders')->assertOk()->assertSee('#100');
});

it('rejects unverified channel attribution and recovers a stored provider signal after a failed read', function () {
    ($this->buy)()->assertRedirect();
    $this->state->app = 'gid://shopify/App/42';
    ($this->send)()->assertNoContent();
    expect(Operation::where('kind', MarketplaceHostedShopify::FEE)->count())->toBe(0);
    $this->state->app = 'gid://shopify/App/12345';
    $this->state->unavailable = true;
    ($this->send)()->assertNoContent();
    expect(PaymentEvent::where('status', 'failed')->count())->toBe(1);
    $this->state->unavailable = false;
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    expect(PaymentEvent::where('status', 'failed')->count())->toBe(0)->and(Operation::where('kind', MarketplaceHostedShopify::FEE)->count())->toBe(1);
});

it('includes confirmed merchant-collected sales once in the maker report and only charges the agreed commission', function () {
    $config = config('marketplace.order_channels');
    $config['connected-channel.myshopify.com']['mode'] = 'live';
    config(['marketplace.order_channels' => $config]);
    $this->state->test = false;
    ($this->buy)()->assertRedirect();
    ($this->send)()->assertNoContent();
    $summary = app(\App\Services\Marketplace\MakerStats::class)->report($this->maker, 7, \Carbon\CarbonImmutable::now());
    expect($summary['current']['orders'])->toBe(1)->and($summary['current']['net_cents'])->toBe(4000)
        ->and(Operation::where('kind', MarketplaceHostedShopify::FEE)->sole()->status)->toBe('receivable');
    expect(Order::count())->toBe(0);
});

it('binds Shopify acceptance to the two published rates and uses the original rate after a later change', function () {
    $channels = app(\App\Services\Marketplace\StoreOrderChannels::class);
    $actor = \App\Models\User::factory()->create();
    $old = $channels::terms();
    $url = $this->base.'/maker/'.$this->maker->id.'/selected-catalog/'.$this->row->id.'/fulfillment';
    ($this->buy)()->assertRedirect();
    expect($channels->configured($this->row))->toBeTrue()
        ->and(Checkout::sole()->snapshot)->toMatchArray(['unit_fee' => 0, 'commission_bps' => 1000, 'terms' => $old]);
    \App\Services\Marketplace\PilotPolicy::publish(['processing_bps' => 225, 'sponsor_cents' => 22200], 1, $actor);
    expect($channels->configured($this->row))->toBeTrue()->and($channels::terms())->toBe($old);
    \App\Services\Marketplace\PilotPolicy::publish(['standard_bps' => 1100], 2, $actor);
    expect($channels->configured($this->row))->toBeFalse();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url, ['accept' => 1, 'terms' => $old])->assertSessionHasErrors('terms');
    $this->post($url, ['accept' => 1, 'terms' => $channels::terms()])->assertSessionHasNoErrors();
    expect($channels->configured($this->row))->toBeTrue()->and(Operation::where('kind', 'hosted_store_terms')->count())->toBe(2);
    ($this->send)()->assertNoContent();
    expect(Operation::where('kind', MarketplaceHostedShopify::FEE)->sole()->result['fee_cents'])->toBe(400);
});

it('settles a legacy hosted checkout and a partial refund using only its signed snapshot', function () {
    ($this->buy)()->assertRedirect();
    $checkout = Checkout::sole();
    $checkout->update(['snapshot' => [...$checkout->snapshot, 'terms' => 'shopify-hosted-v1', 'commission_bps' => 650, 'unit_fee' => 20]]);
    ($this->send)()->assertNoContent();
    $receipt = Operation::where('kind', MarketplaceHostedShopify::FEE)->sole();
    expect($receipt->result['fee_cents'])->toBe(300);
    $this->state->payment = 'PARTIALLY_REFUNDED';
    $this->state->units = 1;
    $this->state->refunded = '20.00';
    $this->state->subtotal = '20.00';
    ($this->send)()->assertNoContent();
    expect($receipt->fresh()->result['fee_cents'])->toBe(150);
});

it('shows held billing corrections separately from order allocation issues to HQ only', function () {
    $user = \App\Models\User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$user->id]]);
    $url = 'https://app.theeverbranch.test/marketplace/operations/channel-commissions?state=correction';
    foreach (['held', 'unrelated'] as $name) {
        $receipt = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $this->maker->id,
            'status' => 'reversed', 'payload' => [], 'result' => ['test' => false, 'fee_cents' => 0, 'merchandise_cents' => 0, 'number' => '#'.$name]]);
        Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_direct_commission', 'subject_id' => $receipt->id,
            'status' => $name === 'held' ? 'review' : 'submitted', 'payload' => [], 'result' => ['submitted_cents' => $name === 'held' ? 400 : 0]]);
    }
    $this->actingAs(\App\Models\User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($user)->get($url)->assertOk()->assertSee('Refund needs review')->assertSee('#held')->assertDontSee('#unrelated');
});

it('requires approved billing and launch and meters only the agreed commission once, excluding card fees', function (bool $retail, int $expected) {
    $domain = $this->row->shop_domain;
    if ($retail) {
        $this->maker->update(['private_details' => ['retail_fee_benefit' => ['verified_by' => 17, 'expires_at' => now()->addMonth()->toIso8601String()]]]);
    }
    $install = Operation::create(['kind' => 'mm_hosted_store_install', 'uuid' => Str::uuid(), 'subject_id' => $this->row->shopify_store_id, 'status' => 'connected',
        'payload' => ['maker_id' => $this->maker->id, 'tenant_id' => $this->maker->tenant_id, 'domain' => $domain, 'mode' => 'live']]);
    $config = config('marketplace.order_channels');
    $config[$domain] = [...$config[$domain], 'mode' => 'live', 'installation_id' => $install->id, 'store_id' => $this->row->shopify_store_id, 'direct' => false, 'shop_gid' => 'gid://shopify/Shop/112'];
    config(['marketplace.order_channels' => $config, 'evergrove_channel.paid_enabled' => false]);
    $channels = app(\App\Services\Marketplace\StoreOrderChannels::class);
    $channels->accept($this->row, $this->owner->id, $channels::terms());
    $launch = app(\App\Services\Marketplace\SellerLaunch::class);
    $summary = $launch->summary($this->maker);
    expect($summary['connected'])->toBeTrue()->and($summary['hosted']->sole()->id)->toBe($this->row->id)
        ->and($channels->configured($this->row))->toBeFalse();
    config(['evergrove_channel.app_id' => '12345', 'evergrove_channel.paid_enabled' => true, 'evergrove_channel.partner_id' => '101', 'evergrove_channel.partner_token' => 'fixture']);
    $options = app(\App\Services\Marketplace\MarketplaceLaunch::class)->options();
    expect($options['shopify:'.$install->id]['blockers'])->toBe([])
        ->and($channels->ready($this->row))->toBeFalse();
    $settings = app(\App\Services\Marketplace\MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => ['live_shopify_installations' => [$install->id]]]);
    $wrong = clone $this->row;
    $wrong->shopify_store_id += 10;
    expect($channels->ready($wrong))->toBeFalse()->and($channels->ready($this->row))->toBeTrue();
    $this->state->test = false;
    ($this->buy)()->assertRedirect('https://connected-channel.myshopify.com/checkout/fixture');
    ($this->send)()->assertNoContent();
    ($this->send)()->assertNoContent();
    $receipt = Operation::where('kind', MarketplaceHostedShopify::FEE)->sole();
    $bill = Operation::where('kind', 'mm_direct_commission')->sole();
    expect($receipt->result['fee_cents'])->toBe($expected)->and($bill->subject_id)->toBe($receipt->id)
        ->and($bill->payload['shop_id'])->toBe('gid://shopify/Shop/112')->and(Order::count())->toBe(0);
    $billing = app(ShopifyChannelCommission::class);
    $billing->reconcile($bill->id);
    $billing->reconcile($bill->id);
    expect($bill->fresh()->result['submitted_cents'])->toBe($expected);
    $this->travel(1)->minute();
    $this->state->payment = 'REFUNDED';
    $this->state->units = 0;
    $this->state->subtotal = '0.00';
    $this->state->refunded = '44.50';
    $event = (string) Str::uuid();
    ($this->send)($event)->assertNoContent();
    ($this->send)($event)->assertNoContent();
    $billing->reconcile($bill->id);
    $billing->reconcile($bill->id);
    expect($receipt->fresh()->status)->toBe('reversed')->and($bill->fresh()->result['submitted_cents'])->toBe(0)
        ->and($bill->fresh()->status)->toBe('submitted')->and(array_column(array_column($this->state->events, 'attributes'), 'value'))->toBe([$expected, -$expected])
        ->and(array_unique(array_column($this->state->events, 'idempotency_key')))->toHaveCount(2);
    $stored = Checkout::sole();
    expect($stored->provider_order_gid)->toStartWith('mm:')
        ->and($stored->getRawOriginal('provider_cart'))->not->toContain('gid://shopify/Order/')
        ->and($stored->provider_cart['order_gid'])->toBe('gid://shopify/Order/100')
        ->and($stored->provider_cart)->not->toHaveKey('url');
})->with(['standard' => [false, 400], 'active Retail benefit' => [true, 300]]);

it('shows separate commission and processing amounts on the native payout examples', function () {
    $this->get($this->base.'/seller-fees')->assertOk()->assertSee('$43.25')->assertSee('$44.50')
        ->assertSee('$5.00 commission')->assertSee('$3.75 commission')->assertSee('$1.75 payment processing');
});

it('lets guests shop without video attribution and respects a withdrawn choice or browser opt-out', function (string $choice, ?int $tag) {
    $privacy = $this->base.'/policies/privacy';
    $url = $privacy.'/shopify-video';
    $this->get($privacy)->assertOk()->assertSeeText('Reporting is off')->assertSeeText('Allow video sales reporting');
    $this->post($url, ['choice' => 'invalid'])->assertSessionHasErrors('choice');
    $key = 'marketplace.channel_video_tags.'.$this->row->id;
    if ($choice !== 'default') {
        $this->post($url, ['choice' => 'allow'])->assertStatus(303)->assertRedirect($privacy.'#shopify-video');
        $this->get($privacy)->assertOk()->assertSeeText('Reporting is on')->assertSeeText('Turn off video sales reporting');
    }
    $this->withSession([$key => ['tag' => 8, 'expires' => now()->addMinutes(30)->timestamp]]);
    if ($choice === 'decline') {
        $this->post($url, ['choice' => 'decline'])->assertStatus(303)->assertSessionMissing($key);
    }
    if ($choice === 'expired') {
        $this->travel(31)->minutes();
    }
    if ($choice === 'gpc') {
        $this->withHeader('Sec-GPC', '1');
    }
    ($this->buy)()->assertStatus(303)->assertSessionMissing($key);
    expect(Checkout::sole()->snapshot['video_tag_id'])->toBe($tag);
    if ($choice === 'gpc') {
        $this->get($privacy)->assertSeeText('Global Privacy Control')->assertDontSeeText('Allow video sales reporting');
        $this->post($url, ['choice' => 'allow'])->assertSessionMissing('marketplace.shopify_video_consent');
    }
})->with([['default', null], ['allow', 8], ['decline', null], ['gpc', null], ['expired', null]]);

it('only remembers Shopify video links visited after explicit permission and for the chosen option', function () {
    $request = Illuminate\Http\Request::create('/watch');
    $request->setLaravelSession(session()->driver());
    ShopifyVideoAttribution::remember($request, 5, 27);
    expect($request->session()->has('marketplace.channel_video_tags'))->toBeFalse();
    ShopifyVideoAttribution::choose($request, true);
    expect(ShopifyVideoAttribution::tag($request, 5))->toBeNull();
    ShopifyVideoAttribution::remember($request, 5, 27);
    expect(ShopifyVideoAttribution::tag($request, 5))->toBe(27)->and(ShopifyVideoAttribution::tag($request, 6))->toBeNull();
    $this->travel(30)->minutes();
    expect(ShopifyVideoAttribution::tag($request, 5))->toBeNull();
});

it('discards unrelated order references and processes a matching refund before a delayed payment once', function () {
    $domain = $this->row->shop_domain;
    $deliver = function (string $id) use ($domain) {
        $raw = json_encode(['id' => 701, 'order_id' => 100]);

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/channel-orders/shopify', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $domain,
            'HTTP_X_SHOPIFY_TOPIC' => 'refunds/create', 'HTTP_X_SHOPIFY_EVENT_ID' => $id,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, 'test-hook', true)),
        ], $raw);
    };
    ($this->send)()->assertNoContent();
    $deliver((string) Str::uuid())->assertNoContent();
    Http::assertNothingSent();
    ($this->buy)()->assertRedirect();
    $this->state->app = 'gid://shopify/App/42';
    $deliver((string) Str::uuid())->assertNoContent();
    expect(PaymentEvent::count())->toBe(0);
    $this->state->app = 'gid://shopify/App/12345';
    $this->state->payment = 'REFUNDED';
    $this->state->refunded = '44.50';
    $this->state->subtotal = '0.00';
    $this->state->units = 0;
    $id = (string) Str::uuid();
    $deliver($id)->assertNoContent();
    $deliver($id)->assertNoContent();
    expect(PaymentEvent::sole()->status)->toBe('processed');
    ($this->send)()->assertNoContent();
    $fee = Operation::where('kind', MarketplaceHostedShopify::FEE)->sole();
    expect(Checkout::sole()->status)->toBe('refunded')->and($fee->status)->toBe('reversed')
        ->and($fee->result['fee_cents'])->toBe(0)->and(Operation::where('kind', 'mm_direct_commission')->count())->toBe(0);
});

it('expires only abandoned channel carts and finished deliveries and preserves pending investigations', function () {
    ($this->buy)()->assertRedirect();
    $checkout = Checkout::sole();
    $paid = $checkout->replicate();
    $paid->forceFill(['uuid' => (string) Str::uuid(), 'status' => 'paid', 'paid_at' => now()])->save();
    $other = $checkout->replicate();
    $other->forceFill(['uuid' => (string) Str::uuid(), 'provider' => 'native'])->save();
    $event = PaymentEvent::create(['provider' => MarketplaceHostedShopify::PROVIDER, 'merchant_key' => $this->row->shop_domain,
        'event_id' => (string) Str::uuid(), 'payload_hash' => hash('sha256', 'fixture'), 'payload' => [], 'status' => 'failed']);
    $done = $event->replicate();
    $done->forceFill(['event_id' => (string) Str::uuid(), 'status' => 'processed', 'processed_at' => now()])->save();
    $privacy = app(\App\Services\Marketplace\ChannelPrivacy::class);
    $this->travel(28)->days();
    $privacy->prune();
    expect(Checkout::count())->toBe(3)->and(PaymentEvent::count())->toBe(2);
    $this->travel(3)->days();
    $privacy->prune();
    expect(Checkout::count())->toBe(3)->and(PaymentEvent::sole()->id)->toBe($event->id);
    $event->update(['status' => 'processed', 'processed_at' => now()]);
    $privacy->prune();
    expect(Checkout::orderBy('id')->pluck('id')->all())->toBe([$paid->id, $other->id])->and(PaymentEvent::count())->toBe(1);
});

it('shows the original option and way back for open, expired and partially refunded Shopify checkouts', function () {
    config(['marketplace.basket_design_preview' => true]);
    $capture = getenv('SHOP_RECEIPT_FIXTURES');
    if ($capture) {
        $this->withVite();
    }
    $save = function ($view, $page) use ($capture) {
        $page->assertOk();
        expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
        if ($capture) {
            $path = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
            file_put_contents($path.'/shop-receipt-'.$view.'.html', $page->getContent());
        }
    };
    $this->maker->update(['name' => 'Ash Studio', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $this->row->update(['snapshot' => [...$this->row->snapshot, 'option' => 'Sea glass']]);
    ($this->buy)()->assertRedirect();
    $list = $this->base.'/account/shop-orders';
    $url = $list.'/'.$this->key;
    $checkout = Checkout::sole();
    $save('pending', $pending = $this->get($url));
    $checkout->update(['expires_at' => now()->subHour()]);
    $save('expired', $expired = $this->get($url));
    $this->post($url.'/resume')->assertRedirect($url)->assertSessionHasErrors('checkout');
    $this->get($url)->assertOk()->assertSeeText('Check status')->assertSeeText('Back to bag')->assertDontSee('Return to Shopify checkout');
    $expiredList = $this->get($list);
    ($this->send)()->assertNoContent();
    $paid = $this->get($url);
    $this->state->payment = 'PARTIALLY_REFUNDED';
    $this->state->units = 1;
    $this->state->refunded = '20.00';
    $this->state->subtotal = '20.00';
    ($this->send)()->assertNoContent();
    $save('refund', $refund = $this->get($url));
    $save('index', $index = $this->get($list));
    $this->state->newPrice = '22.50';
    $save('product', $this->get($this->base.'/shop/store/'.$this->row->id)->assertSeeText('$22.50')->assertSeeText('Sea glass'));
    $this->get($url)->assertSeeText('$44.50')->assertSeeText('$24.50')->assertDontSeeText('$22.50');
    $save('shop', $this->get($this->base.'/makers/channel-maker?section=products')
        ->assertSeeInOrder(['id="maker-goods"', 'id="store-products"', '/shop/store/'.$this->row->id], false));
    $pending->assertSeeText('Sea glass')->assertSee('Return to Shopify checkout')->assertSee('Check status')
        ->assertDontSee($checkout->provider_cart['url'])->assertDontSee('Shop again');
    $expiredList->assertSeeText('Link expired')->assertDontSeeText('Awaiting payment confirmation');
    $expired->assertSeeText('Link expired')->assertDontSee('Return to Shopify checkout')->assertSee('Check status')
        ->assertDontSeeText('Awaiting payment confirmation')->assertDontSee('Shop again');
    $paid->assertSeeText('Paid')->assertSeeText('Sea glass')->assertDontSeeText('Link expired')->assertDontSee('/resume');
    foreach ([$index, $refund] as $view) {
        $view->assertSeeText('Partially refunded')->assertSeeText('Sea glass')->assertSeeText('$24.50')
            ->assertDontSee('Return to Shopify checkout')->assertDontSee('gid://shopify/')->assertDontSee('connected-channel.myshopify.com');
    }
    $refund->assertSeeText('Refunded $20.00')->assertSeeText('$44.50')->assertSeeText('Shop again')
        ->assertSee('/makers/channel-maker?section=products#maker-goods', false);
    $this->maker->update(['status' => 'pending']);
    $this->get($url)->assertOk()->assertSeeText('Ash Studio')->assertDontSee('Shop again')->assertDontSee('/makers/channel-maker');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($list)->assertOk()->assertDontSee('Blue cup')->assertDontSee($this->key);
    $this->get($url)->assertNotFound();
    expect($this->state->carts)->toBe(1);
});
