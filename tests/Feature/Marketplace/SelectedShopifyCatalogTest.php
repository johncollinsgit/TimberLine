<?php

use App\Jobs\RefreshMarketplaceChannelVariant;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Marketplace\ShopifySelectedCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'services.shopify.stores.retail.client_secret' => 'signed-fixture', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::middleware('web')->group(base_path('routes/evergrove-market-channel.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Queue::fake();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Catalog maker', 'slug' => 'catalog-maker']);
    Store::create(['tenant_id' => $this->tenant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->maker = Maker::create(['tenant_id' => $this->tenant->id, 'name' => 'Selected Goods', 'slug' => 'selected-goods',
        'city' => 'Easley', 'story' => 'Fixture', 'status' => 'approved']);
    $this->owner = Identity::create(['email' => 'catalog@example.test', 'active' => true]);
    Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $this->shop = ShopifyStore::create(['tenant_id' => $this->tenant->id, 'shop_domain' => 'preview.myshopify.com', 'store_key' => 'retail',
        'store_role' => 'retail', 'access_token' => 'fictional-token', 'installed_at' => now()]);
    $this->host = 'https://marketsandmakers.test';
    $this->manage = $this->host.'/maker/'.$this->maker->id.'/store-catalog';
    $this->provider = (object) ['title' => 'Handmade bowl', 'stock' => 2, 'price' => '14.00', 'photo' => 'https://cdn.shopify.com/first.jpg',
        'status' => 'ACTIVE', 'available' => true, 'removed' => false, 'offline' => false];
    $source = $this->provider;
    Http::fake(function (Request $request) use ($source) {
        expect($request->url())->toBe('https://preview.myshopify.com/admin/api/2026-10/graphql.json')
            ->and($request->header('X-Shopify-Access-Token'))->toBe(['fictional-token']);
        if ($source->offline) {
            return Http::response([], 503);
        }
        $shop = ['myshopifyDomain' => 'preview.myshopify.com', 'currencyCode' => 'USD', 'primaryDomain' => ['host' => 'maker.example.test']];
        $node = ['legacyResourceId' => '172', 'title' => 'Walnut', 'sku' => 'WALNUT-INTERNAL-9', 'price' => $source->price, 'availableForSale' => $source->available,
            'sellableOnlineQuantity' => $source->stock, 'inventoryPolicy' => 'DENY', 'inventoryItem' => ['legacyResourceId' => '116', 'tracked' => true,
                'requiresShipping' => true, 'measurement' => ['weight' => ['unit' => 'POUNDS', 'value' => 1.5]]],
            'media' => ['nodes' => [['image' => ['url' => $source->photo]]]], 'product' => ['legacyResourceId' => '216',
                'title' => $source->title, 'status' => $source->status, 'onlineStoreUrl' => 'https://maker.example.test/products/bowl']];
        $query = $request['query'];
        if (str_contains($query, 'SelectedCatalogHooks')) {
            return Http::response(['data' => ['shop' => $shop, 'webhookSubscriptions' => ['nodes' => array_values($source->hooks ?? []), 'pageInfo' => ['hasNextPage' => false]]]]);
        }
        if (str_contains($query, 'SelectedCatalogAddHook')) {
            $topic = $request['variables']['topic'];
            $hook = $request['variables']['hook'];
            expect($hook['uri'])->toBe('https://app.theeverbranch.test/webhooks/marketplace/store-catalog/shopify')
                ->and($hook['includeFields'])->toContain(str_starts_with($topic, 'PRODUCTS_') ? 'id' : 'inventory_item_id');
            $source->creates = ($source->creates ?? 0) + 1;
            $source->hooks[$topic] = ['topic' => $topic, 'uri' => $hook['uri']];
            if (($source->loseHook ?? false) && $topic === 'PRODUCTS_DELETE') {
                return Http::response([], 503);
            }

            return Http::response(['data' => ['webhookSubscriptionCreate' => ['webhookSubscription' => $source->hooks[$topic], 'userErrors' => []]]]);
        }
        if (str_contains($query, 'SelectedCatalogChoices')) {
            $nodes = collect($request['variables']['ids'])->map(function ($gid) use ($node) {
                $selected = Str::afterLast($gid, '/');

                return $selected === '199' ? null : array_replace($node, ['legacyResourceId' => $selected]);
            });

            return Http::response(['data' => ['shop' => $shop, 'nodes' => $nodes->all()]]);
        }
        if (str_contains($query, 'SelectedCatalogBrowse')) {
            return Http::response(['data' => ['shop' => $shop, 'productVariants' => ['nodes' => [$node], 'pageInfo' => ['hasNextPage' => false]]]]);
        }
        expect($query)->toContain('SelectedCatalogVariant', 'measurement { weight { value unit } }')->and($request['variables']['id'])->toBe('gid://shopify/ProductVariant/172');

        return Http::response(['data' => ['shop' => $shop, 'productVariant' => $source->removed ? null : $node]]);
    });
});

test('shop and maker cards keep source products together and select the exact visible option', function (): void {
    $add = function (string $product, int $id, string $label, int $price, bool $available = true, string $title = 'Summer shirt') {
        return ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $this->shop->id,
            'shop_domain' => $this->shop->shop_domain, 'product_id' => $product, 'variant_id' => (string) $id,
            'inventory_item_id' => (string) ($id + 1000), 'visible' => true, 'checked_at' => now(), 'title' => $title,
            'snapshot' => ['option' => $label, 'photo' => 'https://cdn.shopify.com/'.$id.'.jpg',
                'price_cents' => $price, 'available' => $available, 'stock' => $available ? 3 : 0]]);
    };
    $sold = $add('210', 11, 'Small', 1800, false);
    $medium = $add('210', 12, 'Medium', 2000);
    $large = $add('210', 13, 'Large', 2600);
    $add('210', 14, 'Hidden size', 2200)->update(['visible' => false]);
    $add('210', 15, 'Stale size', 2200)->update(['checked_at' => now()->subHours(2)]);
    $add('211', 16, 'Unisex', 1500); // Same title, different source product.
    for ($n = 1; $n <= 11; $n++) {
        $add((string) (300 + $n), 30 + $n, 'Default Title', 1200, true, sprintf('Z shirt %02d', $n));
    }

    foreach (['/shop?q=shirt', '/makers/selected-goods?section=products'] as $path) {
        $page = $this->get($this->host.$path)->assertOk()->assertSee('Medium')->assertSee('Small · Sold out')
            ->assertSee('Showing 1 to 12 of 13 results')->assertDontSee('Z shirt 11')
            ->assertDontSee('Hidden size')->assertDontSee('Stale size')->assertDontSee('No matching goods today.')
            ->assertDontSee('No products listed yet.')->assertSee('/shop/store/'.$medium->id, false);
        expect(substr_count($page->getContent(), '<h3>Summer shirt</h3>'))->toBe(2);
        $this->get($this->host.$path.'&store_variant='.$large->id)->assertOk()
            ->assertSee('$26.00')->assertSee($large->snapshot['photo'])->assertSee('/shop/store/'.$large->id, false)
            ->assertDontSee('/shop/store/'.$medium->id.'"', false);
        $this->get($this->host.$path.'&store_variant='.$sold->id)->assertOk()
            ->assertSee('$18.00')->assertSee('Sold out at the maker')->assertDontSee('/shop/store/'.$sold->id.'"', false);
        $this->get($this->host.$path.'&store_page=2')->assertOk()->assertSee('Showing 13 to 13 of 13 results')
            ->assertSee('Z shirt 11')->assertDontSee('Summer shirt');
    }
    $this->get($this->host.'/shop?q=Summer&budget=25&store_variant='.$large->id)->assertOk()->assertDontSee('$26.00')->assertDontSee('>Large</a>', false);
    $this->post($this->host.'/shop/store/'.$large->id.'/checkout', ['key' => (string) Str::uuid(), 'quantity' => 1])->assertStatus(423);

    $otherInstall = Operation::create(['uuid' => (string) Str::uuid(), 'subject_id' => $this->maker->id,
        'kind' => 'mm_direct_store_install', 'status' => 'connected', 'payload' => []]);
    $otherStore = $sold->replicate();
    $otherStore->fill(['shop_domain' => 'second-store.myshopify.com', 'shopify_store_id' => null,
        'channel_installation_id' => $otherInstall->id, 'snapshot' => [...$sold->snapshot, 'option' => 'Other store size']])->save();
    $split = $this->get($this->host.'/makers/selected-goods?section=products')->assertOk()->assertSee('Other store size');
    expect(substr_count($split->getContent(), '<h3>Summer shirt</h3>'))->toBe(3);
});

function catalogSignal(object $case, string $event, string $topic, array $payload, string $secret = 'signed-fixture')
{
    $raw = json_encode($payload, JSON_THROW_ON_ERROR);

    return $case->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/store-catalog/shopify', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'preview.myshopify.com',
        'HTTP_X_SHOPIFY_EVENT_ID' => $event, 'HTTP_X_SHOPIFY_TOPIC' => $topic,
        'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $secret, true)),
    ], $raw);
}

test('owners share individual variants with source price, inventory, photos and direct store checkout', function (): void {
    $this->get($this->manage)->assertForbidden();
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertForbidden();
    Http::assertNothingSent();
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Handmade bowl');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->manage)->assertOk()->assertSee('Handmade bowl');
    $this->post($this->manage, ['variant' => '172'])->assertSessionHasErrors('share');
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect($this->manage);
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect($this->manage);
    $row = ChannelVariant::sole();
    expect(Listing::count())->toBe(0);
    $this->get($this->host.'/shop?q=bowl')->assertOk()->assertSee('Handmade bowl')->assertSee('$14.00')->assertDontSee('2 available online')->assertDontSee('WALNUT-INTERNAL-9')->assertSee($this->provider->photo);
    $snapshot = $row->snapshot;
    expect($row->sourceReference($this->maker))->toBe(['product_id' => '216', 'variant_id' => '172', 'sku' => 'WALNUT-INTERNAL-9', 'quantity' => 2])
        ->and($snapshot)->not->toHaveKeys(['sku', 'seller_reference', 'stock'])
        ->and($row->toJson())->not->toContain('WALNUT-INTERNAL-9', 'seller_reference', 'product_id', 'variant_id', 'inventory_item_id')
        ->and($row->getRawOriginal('snapshot'))->not->toContain('WALNUT-INTERNAL-9');
    expect($snapshot)->toMatchArray(['weight_oz' => 24, 'physical' => true]);
    $row->update(['snapshot' => [...$snapshot, 'price_cents' => 3100]]);
    $this->get($this->host.'/shop?q=bowl&budget=25')->assertOk()->assertDontSee('Handmade bowl');
    $this->get($this->host.'/shop?q=bowl&budget=50')->assertOk()->assertSee('Handmade bowl')->assertDontSee('No matching goods today.');
    $row->update(['snapshot' => $snapshot]);
    $this->get($this->host.'/shop?q=unrelated')->assertOk()->assertDontSee('Handmade bowl');
    $this->get($this->host.'/makers/selected-goods')->assertOk()->assertSee('/shop/store/'.$row->id)->assertSee('Handmade bowl');
    $this->get($this->host.'/shop/store/'.$row->id)->assertOk()->assertSee('save it to your favorites')->assertDontSee('https://maker.example.test/products/bowl?variant=172');
    $other = Tenant::create(['name' => 'Independent shop', 'slug' => 'independent-shop']);
    expect(fn () => $row->sourceReference(new Maker(['id' => $this->maker->id + 1])))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->shop->update(['tenant_id' => $other->id]);
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Handmade bowl');
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertConflict();
    $this->shop->update(['tenant_id' => $this->tenant->id]);
    $this->maker->update(['status' => 'pending']);
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Handmade bowl');
    $this->maker->update(['status' => 'approved']);
    $this->delete($this->manage.'/'.$row->id)->assertRedirect($this->manage);
    (new RefreshMarketplaceChannelVariant($row->id))->handle(app(ShopifySelectedCatalog::class));
    expect(ChannelVariant::count())->toBe(0);
});

test('signed update, stock, and deletion signals invalidate selected rows and reconciliation uses current provider data', function (): void {
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect();
    $row = ChannelVariant::sole();
    $event = (string) Str::uuid();
    catalogSignal($this, $event, 'products/update', ['id' => 216], 'wrong')->assertUnauthorized();
    catalogSignal($this, (string) Str::uuid(), 'products/update', ['id' => 123])->assertNoContent();
    expect(Operation::where('kind', 'selected_catalog_event')->count())->toBe(0);
    $this->provider->title = 'Revised walnut bowl';
    $this->provider->stock = 4;
    $this->provider->price = '17.25';
    $this->provider->photo = 'https://cdn.shopify.com/updated.jpg';
    catalogSignal($this, $event, 'products/update', ['id' => 216, 'title' => 'Obsolete delivery body'])->assertNoContent();
    expect($row->fresh()->checked_at)->toBeNull();
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Handmade bowl');
    $job = new RefreshMarketplaceChannelVariant($row->id);
    $job->handle(app(ShopifySelectedCatalog::class));
    expect($row->fresh()->sourceReference($this->maker)['quantity'])->toBe(4);
    $this->get($this->host.'/shop')->assertOk()->assertSee($this->provider->title)->assertSee('$17.25')->assertDontSee('4 available online')->assertDontSee('WALNUT-INTERNAL-9')->assertSee($this->provider->photo)->assertDontSee('Obsolete delivery body');
    catalogSignal($this, $event, 'products/update', ['id' => 216, 'title' => 'Obsolete delivery body'])->assertNoContent();
    catalogSignal($this, $event, 'products/update', ['id' => 216, 'title' => 'Changed body'])->assertConflict();
    expect(Operation::where('kind', 'selected_catalog_event')->count())->toBe(1)->and($row->fresh()->checked_at)->not->toBeNull();
    $this->provider->stock = 0;
    catalogSignal($this, (string) Str::uuid(), 'inventory_levels/update', ['inventory_item_id' => 116, 'available' => 999])->assertNoContent();
    $job->handle(app(ShopifySelectedCatalog::class));
    $this->get($this->host.'/shop')->assertOk()->assertSee('Sold out at the maker')->assertDontSee('Shop at Selected Goods');
    $this->get($this->host.'/shop/store/'.$row->id)->assertGone();
    $this->provider->removed = true;
    catalogSignal($this, (string) Str::uuid(), 'products/delete', ['id' => 216])->assertNoContent();
    $job->handle(app(ShopifySelectedCatalog::class));
    expect($row->fresh()->visible)->toBeFalse()->and($row->fresh()->snapshot)->toBeNull();
    $this->get($this->host.'/shop/store/'.$row->id)->assertNotFound();
});

test('unpublished variants and stale sources never advertise an unverified purchase', function (): void {
    $this->provider->status = 'DRAFT';
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->manage, ['variant' => '172', 'share' => '1'])->assertUnprocessable();
    expect(ChannelVariant::count())->toBe(0);
    $this->provider->status = 'ACTIVE';
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect();
    $this->provider->offline = true;
    $this->get($this->host.'/shop/store/'.ChannelVariant::sole()->id)->assertServiceUnavailable();
    $this->travel(61)->minutes();
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Handmade bowl');
});

test('updates require separate owner permission and recover only missing subscriptions after a lost response', function (): void {
    $this->post($this->manage.'/updates', ['updates' => '1'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->manage.'/updates', ['updates' => '1'])->assertConflict();
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect();
    $this->post($this->manage.'/updates')->assertSessionHasErrors('updates');
    $this->provider->loseHook = true;
    $this->post($this->manage.'/updates', ['updates' => '1'])->assertServiceUnavailable();
    expect($this->provider->creates)->toBe(2);
    $this->post($this->manage.'/updates', ['updates' => '1'])->assertRedirect();
    $this->post($this->manage.'/updates', ['updates' => '1'])->assertRedirect();
    expect($this->provider->creates)->toBe(5)->and(array_keys($this->provider->hooks))->toBe(ShopifySelectedCatalog::TOPICS);
});

test('owner sees catalog availability independently from channel approval and selected variants', function () {
    config(['evergrove_channel.client_secret' => 'fixture-only']);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($this->manage)->assertOk()->assertSeeText('Catalog connected')->assertSeeText('Connect Shopify')
        ->assertSee('data-review-selection', false)->assertSeeText('Handmade bowl')->assertSeeText('Select all shown on this page')->assertSee('aria-checked="false"', false)
        ->assertSee('name="variants[]"', false)->assertSee('name="share"', false)->assertDontSee('fictional-token');
    $install = app(\App\Services\Marketplace\EvergroveChannelInstallation::class);
    $install->prepare($this->maker, $this->owner->id);
    $this->get($this->manage)->assertOk()->assertSeeText('Waiting for Shopify')->assertSeeText('Retry in Shopify');
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect();
    $this->get($this->manage)->assertOk()->assertSeeText('Shared products')->assertDontSee('name="share"', false);
    $this->travel(31)->minutes();
    $this->get($this->manage)->assertOk()->assertSeeText('Request expired')->assertSeeText('Catalog connected');
    $this->provider->offline = true;
    $this->get($this->manage)->assertOk()->assertDontSeeText('Catalog connected')->assertSeeText('Shared products');
});

test('a maker must explicitly check variants before sharing and can never import a whole page by omission', function () {
    $form = ['catalog_page' => 'preview.myshopify.com', 'share' => '1'];
    $this->post($this->manage, $form + ['variants' => ['172']])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->post($this->manage, $form)->assertSessionHasErrors('variants');
    $this->post($this->manage, ['catalog_page' => 'preview.myshopify.com', 'variants' => ['172']])->assertSessionHasErrors('share');
    $this->postJson($this->manage, $form + ['variants' => ['172', '172']])->assertUnprocessable();
    $this->postJson($this->manage, $form + ['variants' => array_map('strval', range(1, 25))])->assertUnprocessable();
    $this->postJson($this->manage, ['catalog_page' => 'other.myshopify.com', 'variants' => ['172'], 'share' => '1'])->assertConflict();
    Http::assertNothingSent();
    $this->postJson($this->manage, $form + ['variants' => ['172', '199']])->assertUnprocessable();
    expect(ChannelVariant::count())->toBe(0);
    foreach ([1, 2] as $pass) {
        $this->post($this->manage, $form + ['variants' => ['172', '177']])->assertRedirect($this->manage);
    }
    expect(ChannelVariant::orderBy('variant_id')->pluck('variant_id')->map(fn ($id) => (string) $id)->all())->toBe(['172', '177']);
});

test('a selection from another channel never changes the Retail catalog being submitted', function () {
    config(['evergrove_channel.client_secret' => 'fixture-only']);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->post($this->manage, ['variant' => '172', 'share' => '1'])->assertRedirect();
    $model = ChannelVariant::where('maker_id', $this->maker->id)->firstOrFail();
    $installation = \App\Models\Marketplace\Operation::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'subject_id' => $this->maker->id,
        'kind' => 'mm_direct_store_install', 'status' => 'connected', 'payload' => ['domain' => 'second.myshopify.com']]);
    $copy = $model->replicate();
    $copy->fill(['title' => 'ZZ other shop', 'variant_id' => '4444', 'shopify_store_id' => null, 'channel_installation_id' => $installation->id, 'shop_domain' => 'second.myshopify.com'])->save();
    $this->get($this->manage)->assertOk()->assertViewHas('domain', 'preview.myshopify.com')->assertSeeText('ZZ other shop');
});
