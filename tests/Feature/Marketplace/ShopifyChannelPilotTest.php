<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Shopify\ShopifyOrderIngestor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Queue::fake();
    Http::preventStrayRequests();
    $tenant = Tenant::create(['name' => 'Fictional maker tenant', 'slug' => 'fictional-pilot']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->maker = Maker::create(['tenant_id' => $tenant->id, 'name' => 'Test shop', 'slug' => 'test-shop', 'city' => 'Easley', 'story' => 'Fixture', 'status' => 'approved']);
    $this->identity = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    Membership::create(['identity_id' => $this->identity->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->store = ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => 'pilot-shop.myshopify.com', 'store_key' => 'retail',
        'store_role' => 'retail', 'access_token' => 'fixture-catalog-token', 'installed_at' => now()]);
    config(['marketplace.shopify_channel_pilot' => ['maker_id' => $this->maker->id, 'shop' => $this->store->shop_domain,
        'variant_id' => '808', 'sku' => 'MM-PRIVATE-PILOT', 'order_enabled' => true],
        'evergrove_channel.client_id' => 'fixture-channel-app', 'evergrove_channel.client_secret' => str_repeat('x', 32)]);
    Operation::create(['uuid' => Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL, 'evergrove-market-channel:fixture-channel-app:'.$this->store->shop_domain)->toString(),
        'subject_id' => $this->store->id, 'connection_id' => null, 'kind' => 'evergrove_channel_install', 'status' => 'connected',
        'payload' => ['tenant_id' => $tenant->id, 'maker_id' => $this->maker->id, 'access_token' => 'fixture-channel-token', 'expires_at' => now()->addHour()->timestamp]]);
    $this->url = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/shopify-channel';
});

function fixtureChannelProvider(object $state): void
{
    Http::fake(function (Request $request) use ($state) {
        $query = $request['query'];
        expect($request->url())->toBe('https://pilot-shop.myshopify.com/admin/api/2026-10/graphql.json');
        $data = ['shop' => ['myshopifyDomain' => 'pilot-shop.myshopify.com', 'currencyCode' => 'USD']];
        if (str_contains($query, 'MarketplacePilotCatalog')) {
            expect($request->header('X-Shopify-Access-Token'))->toBe(['fixture-channel-token'])
                ->and($request['variables']['id'])->toBe('gid://shopify/ProductVariant/808');
            $data['productVariant'] = ['id' => 'gid://shopify/ProductVariant/808', 'sku' => 'MM-PRIVATE-PILOT', 'title' => '8 oz', 'price' => $state->price ?? '0.00',
                'product' => ['status' => $state->status ?? 'DRAFT', 'title' => $state->title ?? 'Workshop sample', 'updatedAt' => now()->toIso8601String()]];
        } elseif (str_contains($query, 'MarketplacePilotGrant')) {
            expect($request->header('X-Shopify-Access-Token'))->toBe(['fixture-channel-token']);
            $data['currentAppInstallation'] = ['accessScopes' => [['handle' => 'write_orders'], ['handle' => 'read_products']]];
            $data['orderAttributionDefinitions'] = ['nodes' => ($state->attributed ?? true) ? [['handle' => 'markets-and-makers', 'displayName' => 'Markets & Makers']] : [], 'pageInfo' => ['hasNextPage' => false]];
        } elseif (str_contains($query, 'MarketplacePilotRecover')) {
            $data['orders'] = ['nodes' => ($state->visible ?? true) && isset($state->order) ? [$state->order] : [], 'pageInfo' => ['hasNextPage' => false]];
        } else {
            expect($query)->toContain('MarketplacePilotCreate');
            $state->writes++;
            $order = $request['variables']['order'];
            expect($request['variables']['options'])->toBe(['inventoryBehaviour' => 'BYPASS', 'sendReceipt' => false, 'sendFulfillmentReceipt' => false])
                ->and($order)->not->toHaveKeys(['customer', 'email', 'transactions', 'fulfillment', 'shippingAddress'])
                ->and($order['test'])->toBeTrue()->and($order['lineItems'][0]['priceSet']['shopMoney']['amount'])->toBe('0.00');
            $state->order = ['id' => 'gid://shopify/Order/928', 'name' => '#P928', 'sourceIdentifier' => $order['sourceIdentifier'], 'test' => true,
                'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'UNFULFILLED', 'cancelledAt' => null,
                'totalPriceSet' => ['shopMoney' => ['amount' => '0.00', 'currencyCode' => 'USD']], 'attribution' => ['handle' => $order['sourceName']],
                'lineItems' => ['nodes' => [['quantity' => 1, 'variant' => ['id' => $order['lineItems'][0]['variantId']]]], 'pageInfo' => ['hasNextPage' => false]]];
            if ($state->loseResponse ?? false) {
                return Http::response([], 503);
            }
            $data = ['orderCreate' => ['order' => $state->order, 'userErrors' => []]];
        }

        return Http::response(['data' => $data]);
    });
}

test('a private Shopify catalog follows source edits and a lost order result recovers into regular retail shipping once', function (): void {
    $state = (object) ['writes' => 0, 'loseResponse' => true];
    fixtureChannelProvider($state);
    $this->get($this->url)->assertForbidden();
    Http::assertNothingSent();
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->url.'/import')->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSee('Workshop sample');
    $state->title = 'Revised workshop sample';
    $this->get($this->url)->assertOk()->assertSee('Revised workshop sample');
    $this->get('https://marketsandmakers.test/shop')->assertOk()->assertDontSee('Revised workshop sample');
    $this->post($this->url.'/handoff')->assertConflict();
    $state->visible = false;
    $this->post($this->url.'/handoff')->assertConflict();
    $state->visible = true;
    $this->post($this->url.'/handoff')->assertRedirect($this->url);
    $this->post($this->url.'/handoff')->assertRedirect($this->url);
    expect($state->writes)->toBe(1)->and(Operation::where('kind', 'shopify_channel_pilot')->count())->toBe(1);
    $this->get($this->url)->assertOk()->assertSee('#P928')->assertSee('Waiting for the retail order import');
    expect(Order::count())->toBe(0);

    $webhook = ['id' => 928, 'name' => '#P928', 'created_at' => now()->toIso8601String(), 'test' => true, 'financial_status' => 'paid', 'fulfillment_status' => null,
        'subtotal_price' => '0.00', 'total_price' => '0.00', 'currency' => 'USD', 'line_items' => [['id' => 1101, 'variant_id' => 808, 'title' => $state->title,
            'sku' => 'MM-PRIVATE-PILOT', 'quantity' => 1, 'price' => '0.00', 'requires_shipping' => true]]];
    $retail = ['key' => 'retail', 'source' => 'shopify_retail', 'tenant_id' => $this->maker->tenant_id];
    $ingest = app(ShopifyOrderIngestor::class);
    $ingest->ingest($retail, $webhook, ['dispatch_profile_sync' => false]);
    $ingest->ingest($retail, $webhook, ['dispatch_profile_sync' => false]);
    expect(Order::where('source', 'shopify_retail')->count())->toBe(1);
    $this->get($this->url)->assertOk()->assertSee('Everbranch Shipping received the retail order.');
});

test('pilot rejects another tenant, unapproved attribution, changed prices, and unpublished eligibility changes', function (): void {
    $state = (object) ['writes' => 0, 'attributed' => false];
    fixtureChannelProvider($state);
    $this->withSession(['marketplace_identity' => $this->identity->id])->post($this->url.'/import')->assertRedirect();
    $this->post($this->url.'/handoff')->assertStatus(423);
    $state->attributed = true;
    $state->price = '10.00';
    $this->post($this->url.'/handoff')->assertUnprocessable();
    $state->price = '0.00';
    $state->status = 'ACTIVE';
    $this->post($this->url.'/handoff')->assertConflict();
    $this->get($this->url)->assertOk()->assertSee('current product details are unavailable');
    $this->store->update(['tenant_id' => Tenant::create(['name' => 'Other store', 'slug' => 'other-pilot'])->id]);
    $this->get($this->url)->assertNotFound();
    expect($state->writes)->toBe(0)->and(Operation::where('kind', 'shopify_channel_pilot')->count())->toBe(0);
});
