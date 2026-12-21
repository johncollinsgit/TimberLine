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
use App\Services\Marketplace\HostedOrderReceipt;
use App\Services\Marketplace\MarketplaceHostedShopify;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

it('keeps two connected shops independent through checkout, payment reconciliation and a refund', function () {
    $host = 'https://marketsandmakers.test';
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $buyer = Identity::create(['email' => 'bag-buyer@example.test', 'active' => true]);
    $prices = ['11' => '20.00', '12' => '10.00', '13' => '30.00'];
    $submitted = $orders = $channels = $products = [];
    Http::preventStrayRequests();
    $wallet = (object) ['supported' => true, 'checks' => 0];
    Http::fake(function (Request $request) use (&$submitted, &$orders, &$prices, $wallet) {
        $domain = parse_url($request->url(), PHP_URL_HOST);
        $shop = ['myshopifyDomain' => $domain, 'currencyCode' => 'USD', 'primaryDomain' => ['host' => $domain]];
        if ($request['query'] === MarketplaceHostedShopify::WALLET) {
            $wallet->checks++;
            if (! $wallet->supported) {
                return Http::response([], 503);
            }

            return Http::response(['data' => ['shop' => [...$shop, 'id' => 'gid://shopify/Shop/112', 'paymentSettings' => ['supportedDigitalWallets' => ['SHOPIFY_PAY']]],
                'currentAppInstallation' => ['app' => ['id' => 'gid://shopify/App/12345']]]]);
        }
        if ($request['query'] === MarketplaceHostedShopify::GRANT) {
            return Http::response(['data' => ['shop' => $shop, 'currentAppInstallation' => ['app' => ['id' => 'gid://shopify/App/12345'],
                'accessScopes' => array_map(fn ($handle) => compact('handle'), ['read_orders', 'unauthenticated_read_product_listings', 'unauthenticated_write_checkouts'])]]]);
        }
        if ($request['query'] === HostedOrderReceipt::ORDER) {
            return Http::response(['data' => ['shop' => $shop, 'order' => $orders[$domain]]]);
        }
        if ($request['query'] === \App\Services\Marketplace\HostedCheckoutResume::CART) {
            $original = $submitted[$domain][0];
            $items = array_map(fn ($line) => ['quantity' => $line['quantity'], 'merchandise' => [
                'id' => $line['merchandiseId'], 'availableForSale' => true,
                'price' => ['currencyCode' => 'USD', 'amount' => $prices[basename($line['merchandiseId'])]],
            ]], $original['lines']);

            return Http::response(['data' => ['cart' => ['id' => 'gid://shopify/Cart/bag', 'checkoutUrl' => 'https://'.$domain.'/checkout/fixture',
                'attributes' => $original['attributes'], 'lines' => ['nodes' => $items]]]]);
        }
        expect($request['query'])->toBe(MarketplaceHostedShopify::CART);
        $input = $request['variables']['input'];
        $submitted[$domain][] = $input;
        $lines = array_map(fn ($line) => ['quantity' => $line['quantity'], 'merchandise' => ['id' => $line['merchandiseId'], 'availableForSale' => true,
            'price' => ['currencyCode' => 'USD', 'amount' => $prices[basename($line['merchandiseId'])]]]], $input['lines']);

        return Http::response(['data' => ['cartCreate' => ['userErrors' => [], 'cart' => ['id' => 'gid://shopify/Cart/bag', 'checkoutUrl' => 'https://'.$domain.'/checkout/fixture', 'lines' => ['nodes' => array_reverse($lines)]]]]]);
    });
    foreach (['paper' => [11 => 'Fern print', 12 => 'Note card'], 'clay' => [13 => 'Clay bowl']] as $name => $items) {
        $tenant = Tenant::create(['name' => $name, 'slug' => $name]);
        if ($name === 'paper') {
            Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Marketplace', 'verified_at' => now()]);
        }
        $maker = Maker::create(['tenant_id' => $tenant->id, 'name' => ucfirst($name).' Studio', 'slug' => $name, 'city' => 'Easley', 'story' => 'QA handmade goods', 'status' => 'approved']);
        $owner = Identity::create(['email' => $name.'@example.test', 'active' => true]);
        Membership::create(['identity_id' => $owner->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
        $domain = $name.'.myshopify.com';
        $shop = ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => $domain, 'store_key' => $name, 'store_role' => 'retail', 'access_token' => 'fixture', 'installed_at' => now()]);
        $channels[$domain] = ['maker_id' => $maker->id, 'shop_gid' => 'gid://shopify/Shop/112', 'app_id' => '12345', 'webhook_secret' => 'fixture', 'storefront_token' => 'fixture', 'admin_token' => 'fixture', 'mode' => 'test', 'enabled' => true];
        config(['marketplace.order_channels' => $channels]);
        foreach ($items as $variant => $title) {
            $row = ChannelVariant::create(['maker_id' => $maker->id, 'shopify_store_id' => $shop->id, 'shop_domain' => $domain, 'product_id' => (string) $variant, 'inventory_item_id' => (string) $variant,
                'variant_id' => (string) $variant, 'title' => $title, 'checked_at' => now(), 'visible' => true, 'snapshot' => ['option' => 'Small', 'price_cents' => (int) $prices[$variant] * 100, 'available' => true, 'stock' => 4]]);
            $products[$variant] = $row;
            $this->post($host.'/shop/store/'.$row->id.'/bag', ['quantity' => 1])->assertStatus(423);
            $this->withSession(['marketplace_identity' => $owner->id])->post($host.'/maker/'.$maker->id.'/selected-catalog/'.$row->id.'/fulfillment', ['accept' => 1, 'terms' => \App\Services\Marketplace\StoreOrderChannels::terms()])->assertRedirect()->assertSessionHasNoErrors();
        }
    }
    $this->withSession(['marketplace_identity' => $buyer->id]);
    foreach ($products as $row) {
        $this->post($host.'/shop/store/'.$row->id.'/bag', ['quantity' => 1])->assertRedirect('/cart');
    }
    $page = $this->get($host.'/cart')->assertOk()->assertSee('Check out with Paper Studio')->assertSee('Check out with Clay Studio')->assertDontSee('Your bag is empty');
    $page->assertDontSee('Buy with Shop Pay');
    config(['marketplace.hosted_shop_pay_shops' => ['paper' => 'paper.myshopify.com']]);
    $page = $this->get($host.'/cart')->assertOk()->assertSee('Buy with Shop Pay')->assertSee('Other payment methods')->assertSee('Check out with Clay Studio');
    expect(substr_count($page->getContent(), 'name="wallet"'))->toBe(1);
    expect($wallet->checks)->toBe(1);
    $groups = $page->viewData('shopGroups');
    expect($groups)->toHaveCount(2);
    [$paperGroup, $clayGroup] = array_keys($groups);
    $paperRequest = ['group' => $paperGroup, 'key' => $groups[$paperGroup]['key'], 'wallet' => 'shop_pay'];
    $clayRequest = ['group' => $clayGroup, 'key' => $groups[$clayGroup]['key']];
    $this->postJson($host.'/cart/store/checkout', $clayRequest + ['wallet' => 'shop_pay'])->assertUnprocessable()->assertJsonValidationErrors('wallet');
    $wallet->supported = false;
    $this->get($host.'/cart')->assertOk()->assertDontSee('Buy with Shop Pay')->assertSee('Check out with Paper Studio');
    $this->post($host.'/cart/store/checkout', $paperRequest)->assertRedirect($host.'/cart')->assertSessionHasErrors('wallet');
    $this->get($host.'/cart')->assertOk()->assertSee('Shop Pay is unavailable. Review your checkout options.')
        ->assertSee('Check out with Paper Studio')->assertSee('Check out with Clay Studio')->assertDontSee('Buy with Shop Pay');
    $wallet->supported = true;
    expect(Checkout::count())->toBe(0);
    $this->post($host.'/cart/store/checkout', ['group' => $paperGroup, 'key' => $clayRequest['key']])->assertConflict();
    $this->post($host.'/cart/store/checkout', $paperRequest)->assertRedirect('https://paper.myshopify.com/checkout/fixture');
    $this->post($host.'/cart/store/checkout', $paperRequest)->assertRedirect();
    $wallet->supported = false;
    $this->postJson($host.'/cart/store/checkout', $paperRequest)->assertUnprocessable()->assertJsonValidationErrors('wallet');
    $wallet->supported = true;
    expect($submitted['paper.myshopify.com'])->toHaveCount(1)
        ->and($submitted['paper.myshopify.com'][0]['buyerIdentity']['preferences']['wallet'])->toBe(['shop_pay'])
        ->and(array_column($submitted['paper.myshopify.com'][0]['lines'], 'merchandiseId'))->toBe(['gid://shopify/ProductVariant/11', 'gid://shopify/ProductVariant/12']);
    $this->get($host.'/cart')->assertOk()->assertSee('View Paper Studio checkout')->assertSee('Check out with Clay Studio')->assertDontSee('Buy with Shop Pay');
    $products[13]->update(['snapshot' => [...$products[13]->snapshot, 'available' => false]]);
    $this->post($host.'/cart/store/checkout', $clayRequest)->assertStatus(423);
    expect(Checkout::count())->toBe(1);
    $products[13]->update(['snapshot' => [...$products[13]->snapshot, 'available' => true, 'price_cents' => 3200]]);
    $this->post($host.'/cart/store/checkout', $clayRequest)->assertConflict();
    expect(Checkout::count())->toBe(1);
    $this->get($host.'/cart')->assertOk()->assertSee('32.00')->assertSee('View Paper Studio checkout');
    $prices[13] = '32.00';
    $clayRequest['key'] = $this->get($host.'/cart')->viewData('shopGroups')[$clayGroup]['key'];
    $this->post($host.'/cart/store/checkout', $clayRequest)->assertRedirect('https://clay.myshopify.com/checkout/fixture');
    expect($submitted['clay.myshopify.com'][0])->not->toHaveKey('buyerIdentity');
    foreach (['paper.myshopify.com', 'clay.myshopify.com'] as $i => $domain) {
        $input = $submitted[$domain][0];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];
        $subtotal = $domain === 'paper.myshopify.com' ? '30.00' : '32.00';
        $orders[$domain] = ['id' => 'gid://shopify/Order/'.($i + 1), 'name' => '#'.($i + 1), 'test' => true, 'app' => ['id' => 'gid://shopify/App/12345'],
            'updatedAt' => now()->toISOString(), 'customAttributes' => $input['attributes'], 'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'UNFULFILLED',
            'cancelledAt' => null, 'taxesIncluded' => false, 'subtotalPriceSet' => $money($subtotal), 'currentSubtotalPriceSet' => $money($subtotal), 'totalPriceSet' => $money($subtotal), 'totalRefundedSet' => $money('0.00'),
            'lineItems' => ['nodes' => array_map(fn ($line) => ['quantity' => 1, 'currentQuantity' => 1, 'variant' => ['id' => $line['merchandiseId']]], $input['lines']), 'pageInfo' => ['hasNextPage' => false]]];
        app(HostedOrderReceipt::class)->reconcile($domain, $orders[$domain]['id']);
    }
    $this->get($host.'/cart')->assertOk()->assertSee('Your bag is empty');
    $paper = Checkout::where('uuid', $paperRequest['key'])->firstOrFail();
    $clay = Checkout::where('uuid', $clayRequest['key'])->firstOrFail();
    $clayBefore = $clay->provider_cart;
    $paperUrl = $host.'/account/shop-orders/'.$paper->uuid;
    $this->get($paperUrl)->assertOk()->assertSee('Fern print')->assertSee('Note card')->assertDontSee('Clay bowl');
    $orders['paper.myshopify.com']['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
    $orders['paper.myshopify.com']['displayFulfillmentStatus'] = 'FULFILLED';
    $orders['paper.myshopify.com']['currentSubtotalPriceSet'] = $money('20.00');
    $orders['paper.myshopify.com']['totalRefundedSet'] = $money('10.00');
    $orders['paper.myshopify.com']['lineItems']['nodes'][1]['currentQuantity'] = 0;
    app(HostedOrderReceipt::class)->reconcile('paper.myshopify.com', $orders['paper.myshopify.com']['id']);
    app(HostedOrderReceipt::class)->reconcile('paper.myshopify.com', $orders['paper.myshopify.com']['id']);
    expect($paper->fresh()->provider_cart['receipt']['fee_cents'])->toBe(200)->and($clay->fresh()->provider_cart)->toBe($clayBefore)
        ->and(Operation::where('kind', MarketplaceHostedShopify::FEE)->count())->toBe(2)->and(Operation::where('kind', 'mm_direct_commission')->count())->toBe(0);
    $this->get($paperUrl)->assertOk()->assertSee('Refunded $10.00')->assertSee('Fulfilled');
    $this->get($host.'/account/shop-orders/'.$clay->uuid)->assertOk()->assertSee('Unfulfilled')->assertDontSee('Note card');
    $this->withSession(['marketplace_identity' => $owner->id])->get($paperUrl)->assertNotFound();
});
