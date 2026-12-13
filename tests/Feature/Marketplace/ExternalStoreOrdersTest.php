<?php

use App\Models\IntegrationConnection;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Tenant;
use App\Services\Marketplace\ExternalOrderStores;
use App\Services\Marketplace\MakerStoreHandoff;
use App\Services\Marketplace\MarketplaceStock;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

it('delivers exactly one already-paid order to its verified maker store and recovers the external receipt', function (string $provider) {
    $tenant = Tenant::create(['name' => 'Pottery', 'slug' => 'pottery']);
    $maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Pottery', 'slug' => 'pottery', 'city' => 'Easley', 'story' => 'Clay', 'status' => 'approved']);
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'cup', 'title' => 'Cup', 'price_cents' => 1400, 'category' => 'Clay', 'images' => [],
        'description' => 'Ceramic', 'stock_quantity' => 8, 'shipping' => true, 'status' => 'approved']);
    $connection = IntegrationConnection::create(['tenant_id' => $tenant->id, 'provider' => $provider, 'external_account_id' => 'maker-account',
        'external_account_secret' => 'site-fixture', 'access_token' => 'dummy-access', 'status' => 'connected', 'scopes' => ['website.orders']]);
    $stores = app(ExternalOrderStores::class);
    expect($stores->verifiedConnections($maker))->toBeEmpty();
    $proof = ['provider' => $provider, 'account' => 'maker-account', 'mode' => 'test', 'verification_receipt' => 'fixture-order', 'order_permissions' => ['MANAGE_ORDERS']];
    config(['marketplace.external_order_connections' => [$connection->id => $proof]]);
    $state = (object) ['orders' => 0, 'payments' => 0, 'remote' => null, 'record' => null, 'shipped' => false, 'lost' => true];
    Http::preventStrayRequests();
    Http::fake(function (Request $req) use ($state, $provider) {
        $path = parse_url($req->url(), PHP_URL_PATH);
        $method = $req->method();
        $host = parse_url($req->url(), PHP_URL_HOST);
        expect($host)->toBe($provider === 'wix' ? 'www.wixapis.com' : 'api.squarespace.com');
        if ($path === '/apps/v1/instance') {
            return Http::response(['instance' => ['instanceId' => 'site-fixture', 'permissions' => ['MANAGE_ORDERS']]]);
        }
        if ($path === '/1.0/authorization/website') {
            return Http::response(['id' => 'site-fixture']);
        }
        if ($path === '/v2/commerce/products/product-a') {
            return Http::response(['products' => [['id' => 'product-a', 'type' => 'PHYSICAL', 'isVisible' => true, 'variants' => [['id' => 'variant-a',
                'pricing' => ['onSale' => false, 'basePrice' => ['currency' => 'USD', 'value' => '14.00']], 'stock' => ['unlimited' => false, 'quantity' => 8]]]]]]);
        }
        if ($path === '/stores/v3/products/product-a') {
            return Http::response(['product' => ['id' => 'product-a', 'visible' => true, 'productType' => 'PHYSICAL', 'currency' => 'USD',
                'variantsInfo' => ['variants' => [['id' => 'variant-a', 'visible' => true, 'inventoryStatus' => ['inStock' => true], 'price' => ['actualPrice' => ['amount' => '14.00']]]]]]]);
        }
        if ($path === '/stores/v3/inventory-items/search') {
            return Http::response(['inventoryItems' => [['productId' => 'product-a', 'variantId' => 'variant-a', 'quantity' => 8]]]);
        }
        if ($path === '/1.0/commerce/orders' && $method === 'POST') {
            expect($req->header('Idempotency-Key'))->toBe([$req['externalOrderReference']])->and($req['grandTotal']['value'])->toBe('34.50');
            if (! $state->remote) {
                $state->orders++;
                $state->remote = ['id' => 'remote-order', 'paymentState' => 'PAID', ...$req->data()];
            }
            if ($state->lost) {
                $state->lost = false;

                return Http::response([], 504);
            }

            return Http::response($state->remote);
        }
        if ($path === '/1.0/commerce/orders/remote-order') {
            return Http::response([...$state->remote, 'fulfillmentStatus' => $state->shipped ? 'FULFILLED' : 'PENDING']);
        }
        if ($path === '/ecom/v1/orders/search') {
            return Http::response(['orders' => $state->remote ? [$state->remote] : []]);
        }
        if ($path === '/ecom/v1/orders' && $method === 'POST') {
            expect($req['order']['priceSummary']['total']['amount'])->toBe('34.50');
            $state->orders++;
            $state->remote = [...$req['order'], 'id' => 'remote-order'];

            return Http::response([], 504);
        }
        if ($path === '/ecom/v1/orders/remote-order') {
            return Http::response(['order' => [...$state->remote, 'paymentStatus' => $state->record ? 'PAID' : 'NOT_PAID', 'fulfillmentStatus' => $state->shipped ? 'FULFILLED' : 'NOT_FULFILLED']]);
        }
        if ($path === '/ecom/v1/payments/orders/remote-order') {
            return Http::response(['orderTransactions' => ['payments' => $state->record ? [$state->record] : []]]);
        }
        if ($path === '/ecom/v1/payments/orders/remote-order/add-payment') {
            $state->payments++;
            $state->record = $req['payments'][0];

            return Http::response(['paymentsIds' => ['fixture']]);
        }
        throw new Exception('Unrecognized provider endpoint '.$path);
    });
    $stores->bind($maker, $listing, $connection->id, 'product-a', 'variant-a', 20);
    $mapping = $stores->destination($listing->fresh(), 2, false);
    expect($stores->available($listing, 9))->toBeFalse();
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => str_repeat('d', 64), 'provider' => 'stripe', 'group_key' => 'shipping',
        'paid_at' => now(), 'status' => 'paid', 'expires_at' => now(), 'provider_payment_ref' => 'fixture-payment', 'snapshot' => [
            'lines' => [[...$mapping, 'maker_id' => $maker->id, 'listing_id' => $listing->id, 'quantity' => 2, 'title' => 'Cup', 'net_unit_cents' => 1400]],
            'shipping_by_maker' => [$maker->id => 450], 'shipping_cents' => 450]]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'fixture-receipt', 'number' => 'MM-1', 'group_key' => 'shipping',
        'email_hash' => str_repeat('a', 64), 'customer' => ['email' => 'buyer@example.test', 'shipping_address' => ['name' => 'Customer', 'address1' => '11 Main St', 'city' => 'Easley', 'provinceCode' => 'SC', 'countryCodeV2' => 'US', 'zip' => '29640']],
        'merchandise_cents' => 2800, 'shipping_cents' => 450, 'tax_cents' => 200, 'total_cents' => 3450, 'test_mode' => true, 'status' => 'paid']);
    $line = $order->lines()->create(['maker_id' => $maker->id, 'listing_id' => $listing->id, 'provider_line_gid' => 'line', 'title' => 'Cup', 'quantity' => 2,
        'unit_price_cents' => 1400, 'maker_unit_cents' => 1200, 'rate_id' => 1]);
    app(MarketplaceStock::class)->settle($checkout, true);
    app(MarketplaceStock::class)->settle($checkout, true);
    $receipt = Operation::where('kind', ExternalOrderStores::DELIVERY)->sole();
    expect(fn () => app(MakerStoreHandoff::class)->reconcile($receipt))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($receipt->fresh()->status)->toBe('confirming');
    $handoff = app(MakerStoreHandoff::class);
    $handoff->reconcile($receipt->fresh());
    if ($provider === 'wix') {
        $handoff->reconcile($receipt->fresh(), 'remote-order');
        $handoff->reconcile($receipt->fresh(), 'remote-order');
    }
    expect($receipt->fresh()->status)->toBe('delivered')->and($state->orders)->toBe(1)->and($state->payments)->toBe($provider === 'wix' ? 1 : 0);
    $state->shipped = true;
    $handoff->reconcile($receipt->fresh());
    expect($receipt->fresh()->status)->toBe('fulfilled')->and($line->fresh()->fulfilled_at)->not->toBeNull();
    $order->update(['group_key' => 'pickup:17', 'fulfillment_details' => ['pickup' => ['name' => 'Market']]]);
    $line->update(['fulfillment_status' => 'ready', 'fulfilled_at' => null]);
    $handoff->reconcile($receipt->fresh());
    expect($line->fresh()->fulfillment_status)->toBe('ready')->and($line->fresh()->fulfilled_at)->toBeNull();
    $connection->update(['status' => 'disconnected']);
    expect($stores->available($listing))->toBeFalse();
})->with(['wix', 'squarespace']);
