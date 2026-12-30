<?php

use App\Jobs\RefreshMarketplaceChannelVariant;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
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
        if (isset($source->gallery)) {
            $node['optionPhotos']['nodes'] = $source->gallery;
            $node['product']['featuredMedia']['image']['url'] = 'https://cdn.shopify.com/cover.jpg';
            $node['product']['hasOnlyDefaultVariant'] = $source->single ?? false;
            $node['product']['media']['nodes'] = [['image' => ['url' => 'https://cdn.shopify.com/full-gallery.jpg']]];
            expect($query)->toContain('optionPhotos: media', 'hasOnlyDefaultVariant');
        }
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
            $nodes = collect($request['variables']['ids'])->map(function ($gid) use ($node, $source) {
                $selected = Str::afterLast($gid, '/');
                $node['product']['inCollection'] = $selected !== ($source->left ?? '');

                return $selected === '199' ? null : array_replace($node, ['legacyResourceId' => $selected]);
            });

            return Http::response(['data' => ['shop' => $shop, 'nodes' => $nodes->all()]]);
        }
        if (str_contains($query, 'SelectedCatalogOptions')) {
            $options = collect(range(520, 539))->map(fn ($id) => ['legacyResourceId' => (string) $id, 'title' => 'Option '.$id, 'price' => '16.00', 'availableForSale' => true]);

            return Http::response(['data' => ['shop' => $shop, 'product' => [
                'id' => 'gid://shopify/Product/216', 'status' => 'ACTIVE', 'onlineStoreUrl' => 'https://maker.example.test/products/bowl',
                'variants' => ['nodes' => $options->all(), 'pageInfo' => ['hasNextPage' => false]],
            ]]]);
        }
        if (str_contains($query, 'SelectedCatalogBrowse')) {
            $variables = $request['variables'];
            $group = $variables['group'];
            $first = ! $variables['after'];
            $product = $node['product'];
            $product['id'] = 'gid://shopify/Product/216';
            $more = false;
            $nodes = [$node];
            if ($group) {
                expect($variables['id'])->toBe('gid://shopify/Collection/7');
                $more = $first;
                if (! $first) {
                    $product['legacyResourceId'] = '219';
                    $product['title'] = 'Serving plates';
                    $product['id'] = 'gid://shopify/Product/219';
                }
                $nodes = collect($first ? range(500, 519) : range(540, 545))->map(fn ($id) => array_replace($node, ['legacyResourceId' => (string) $id, 'title' => 'Option '.$id]))->all();
            }
            $product['variantsCount'] = ['count' => $more ? 40 : count($nodes)];
            $product['variants'] = ['nodes' => $nodes, 'pageInfo' => ['hasNextPage' => $more, 'endCursor' => 'options2']];
            $edges = [['cursor' => 'product1', 'node' => $product], ['cursor' => 'skip-draft', 'node' => ['status' => 'DRAFT']]];
            $page = ['edges' => $edges, 'pageInfo' => ['hasNextPage' => $more, 'endCursor' => 'page2']];
            $response = ['shop' => $shop, 'collections' => ['nodes' => [
                ['legacyResourceId' => '7', 'title' => 'Holiday Collection', 'productsCount' => ['count' => 2], 'image' => ['url' => 'https://cdn.shopify.com/cover-test.jpg']],
                ['legacyResourceId' => '8', 'title' => 'Gift ideas', 'productsCount' => ['count' => 12],
                    'image' => ['url' => 'https://cdn.shopify.com.invalid/invalid.jpg'], 'products' => ['nodes' => [
                        ['featuredMedia' => ['image' => ['url' => 'https://cdn.shopify.com/first-product.jpg']]],
                    ]]],
            ], 'pageInfo' => ['hasNextPage' => false]]];
            if ($group) {
                $response['collection'] = ['legacyResourceId' => '7', 'title' => 'Holiday Collection', 'products' => $page];
            } else {
                $response['products'] = $page;
            }

            return Http::response(['data' => $response]);
        }
        expect($query)->toContain('SelectedCatalogVariant', 'measurement { weight { value unit } }')->and($request['variables']['id'])->toBe('gid://shopify/ProductVariant/172');

        return Http::response(['data' => ['shop' => $shop, 'productVariant' => $source->removed ? null : $node]]);
    });

    $this->addCard = function (string $product, int $id, string $label, int $price, bool $available = true, string $title = 'Summer shirt') {
        return ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $this->shop->id,
            'shop_domain' => $this->shop->shop_domain, 'product_id' => $product, 'variant_id' => (string) $id,
            'inventory_item_id' => (string) ($id + 1000), 'visible' => true, 'checked_at' => now(), 'title' => $title,
            'snapshot' => ['option' => $label, 'photo' => 'https://cdn.shopify.com/'.$id.'.jpg',
                'price_cents' => $price, 'available' => $available, 'stock' => $available ? 3 : 0]]);
    };
});

test('Fresh from the makers can fill twelve places from one store without stale, sold or unpictured options', function () {
    $this->maker->update(['slug' => config('marketplace_editorial_shop.featured_maker')]);
    $add = $this->addCard;
    foreach (range(1, 12) as $id) {
        $add((string) (200 + $id), $id, 'Small', 1200, true, 'Cup '.$id);
        $add((string) (200 + $id), $id + 100, 'Large', 1800, true, 'Cup '.$id);
    }
    $add('300', 300, 'Small', 800, false, 'Sold');
    $add('301', 301, 'Small', 800, true, 'Old sync')->update(['checked_at' => now()->subHours(2)]);
    $blank = $add('302', 302, 'Small', 800, true, 'No image');
    $blank->update(['snapshot' => [...$blank->snapshot, 'photo' => null]]);
    $add('303', 303, 'Small', 800, true, 'Hidden')->update(['visible' => false]);
    $home = $this->get($this->host)->assertOk()->assertSee('From $12.00');
    $cards = $home->viewData('products');
    expect($cards)->toHaveCount(12)
        ->and($cards->pluck('item.selected.product_id')->unique())->toHaveCount(12)
        ->and($cards->pluck('item.selected.title')->sort()->values()->all())->toBe(collect(range(1, 12))->map(fn ($i) => 'Cup '.$i)->sort()->values()->all());
    foreach ($cards as $card) {
        $variant = $card['item']['selected'];
        $home->assertSee('/shop/store/'.$variant->id.'"', false)->assertSee($variant->snapshot['photo']);
        expect($variant->snapshot['price_cents'])->toBe(1200);
    }
    Http::assertNothingSent();
});

test('market shop cards link and photograph the lowest available price without offering event pickup', function () {
    $market = Market::create(['name' => 'Winter market', 'slug' => 'winter', 'status' => 'published', 'kind' => 'market',
        'address' => 'Market Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'created_by' => 1]);
    $market->makers()->attach($this->maker, ['status' => 'approved', 'booth' => 'A8']);
    $add = $this->addCard;
    $sold = $add('210', 11, 'Sold option', 300, false);
    $higher = $add('210', 12, 'Higher option', 2600);
    $cheapest = $add('210', 13, 'Cheapest option', 2000);
    $add('210', 14, 'Hidden option', 100)->update(['visible' => false]);
    $add('210', 15, 'Stale option', 200)->update(['checked_at' => now()->subHours(2)]);
    $url = $this->host.'/markets/winter/shop';
    $page = $this->get($url)->assertOk()->assertSee('Booth A8')->assertSee('From $20.00')
        ->assertSee('/shop/store/'.$cheapest->id.'"', false)->assertSee($cheapest->snapshot['photo'])
        ->assertDontSee('/shop/store/'.$higher->id.'"', false)->assertDontSee($higher->snapshot['photo'])
        ->assertDontSee($sold->snapshot['photo'])->assertDontSee('$3.00')->assertDontSee('Cheapest option')
        ->assertDontSee('data-store-options')->assertDontSee('Pick up at this market')->assertDontSee('/checkout');
    expect(substr_count($page->getContent(), '<strong>Summer shirt</strong>'))->toBe(1);

    $higher->update(['snapshot' => [...$higher->snapshot, 'price_cents' => 2000]]);
    $this->get($url.'?maker='.$this->maker->id)->assertOk()->assertSee('$20.00')->assertDontSee('From $')
        ->assertSee('/shop/store/'.$higher->id.'"', false);
    $higher->update(['snapshot' => [...$higher->snapshot, 'available' => false]]);
    $this->get($url)->assertOk()->assertSee('$20.00')->assertDontSee('From $')->assertSee('/shop/store/'.$cheapest->id.'"', false);

    $cheapest->update(['snapshot' => [...$cheapest->snapshot, 'available' => false]]);
    foreach ([$url, $this->host.'/shop', $this->host.'/makers/selected-goods?section=products'] as $path) {
        $this->get($path)->assertOk()->assertSee('Sold out at the maker’s store')->assertDontSee('/shop/store/')
            ->assertDontSee('From $')->assertDontSee('data-store-options');
    }
    Http::assertNothingSent();
});

test('shop and maker cards group source products with options available only on the product page', function (): void {
    $add = $this->addCard;
    $sold = $add('210', 11, 'Small', 1800, false);
    $medium = $add('210', 12, 'Medium', 2000);
    $large = $add('210', 13, 'Large', 2600);
    $add('210', 14, 'Hidden size', 2200)->update(['visible' => false]);
    $add('210', 15, 'Stale size', 2200)->update(['checked_at' => now()->subHours(2)]);
    $add('211', 16, 'Unisex', 1500); // Same title, different source product.
    for ($n = 1; $n <= 11; $n++) {
        $last = $add((string) (300 + $n), 30 + $n, 'Default Title', 1200, $n !== 11, sprintf('Z shirt %02d', $n));
    }
    $available = $add('311', 42, 'Long', 3200, true, 'Z shirt 11');
    $anchor = 'store-product-'.$last->id;
    $this->withSession(['marketplace_home_turn' => 12])->get($this->host)->assertOk()->assertSee('/shop/store/'.$available->id.'"', false)
        ->assertSee($available->snapshot['photo'])->assertSee('$32.00')->assertDontSee($last->snapshot['photo']);
    $this->get($this->host.'/shop?store_page=2')->assertOk()->assertSee('id="'.$anchor.'"', false)
        ->assertSee($available->snapshot['photo'])->assertSee('$32.00')->assertSee('/shop/store/'.$available->id, false);

    foreach (['/shop?q=shirt', '/makers/selected-goods?section=products'] as $path) {
        $page = $this->get($this->host.$path)->assertOk()->assertSee('From $20.00')->assertDontSee('Choose an option')
            ->assertSee('Showing 1 to 12 of 13 results')->assertDontSee('Z shirt 11')
            ->assertDontSee('Hidden size')->assertDontSee('Stale size')->assertDontSee('Small · Sold out')->assertDontSee('No matching goods today.')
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
    $split = $this->get($this->host.'/makers/selected-goods?section=products')->assertOk()->assertDontSee('Other store size');
    expect(substr_count($split->getContent(), '<h3>Summer shirt</h3>'))->toBe(3);

    $this->mock(ShopifySelectedCatalog::class)->shouldReceive('refresh')->once()->with($medium->id);
    $this->get($this->host.'/shop/store/'.$medium->id)->assertOk()
        ->assertSee('data-store-gallery', false)->assertSee('aria-label="Next photo"', false)
        ->assertSeeInOrder(['src="'.$medium->snapshot['photo'].'"', 'src="'.$large->snapshot['photo'].'"'], false)
        ->assertDontSee('https://cdn.shopify.com/14.jpg')->assertDontSee('https://cdn.shopify.com/15.jpg')->assertDontSee('https://cdn.shopify.com/16.jpg')
        ->assertSee('Small · Sold out')->assertSee('data-store-options', false)->assertSee('>Medium</a>', false)->assertSee('>Large</a>', false)
        ->assertSee('/shop/store/'.$large->id.'"', false)->assertDontSee('/shop/store/'.$sold->id.'"', false)
        ->assertDontSee('Hidden size')->assertDontSee('Stale size')->assertDontSee('Unisex')->assertDontSee('Other store size');
});

test('detail photos deduplicate Shopify media and never mix in private options or untrusted sources', function () {
    $this->provider->gallery = [
        ['image' => ['url' => $this->provider->photo]], ['image' => null], [],
        ['image' => ['url' => 'https://cdn.shopify.com/detail.jpg']],
        ['image' => ['url' => 'https://cdn.shopify.com.untrusted.test/bar.jpg']],
        ['image' => ['url' => 'https://user@cdn.shopify.com/foo.jpg']],
        ['image' => ['url' => 'http://cdn.shopify.com/plain.jpg']],
    ];
    $row = app(ShopifySelectedCatalog::class)->select($this->maker, '172');
    $url = $this->host.'/shop/store/'.$row->id;
    $page = $this->get($url)->assertOk()->assertSeeInOrder(['first.jpg', 'detail.jpg', 'cover.jpg'])
        ->assertDontSee('full-gallery.jpg')->assertDontSee('bar.jpg')->assertDontSee('foo.jpg')->assertDontSee('plain.jpg');
    expect(array_column($page->viewData('gallery'), 'src'))->toBe([
        $this->provider->photo, 'https://cdn.shopify.com/detail.jpg', 'https://cdn.shopify.com/cover.jpg',
    ]);
    $this->provider->single = true;
    $this->provider->photo = null;
    $this->provider->gallery = [];
    $this->get($url)->assertOk()->assertSeeInOrder(['cover.jpg', 'full-gallery.jpg'])->assertDontSee('first.jpg');
    $this->provider->single = false;
    $this->get($url)->assertOk()->assertSee('cover.jpg')->assertDontSee('data-photo-step')->assertDontSee('full-gallery.jpg');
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
    $this->flushSession();
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
        $folder = storage_path('framework/testing/marketplace-console');
        Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
        file_put_contents($folder.'/selection-preview.html', $this->get($this->host.'/shop/store/'.$row->id)->assertOk()->getContent());
    }
    $this->get($this->host.'/shop/store/'.$row->id)->assertOk()->assertSeeText('Preview only · Checkout unavailable')
        ->assertSeeText('Visit '.$this->maker->name)->assertSee('/makers/selected-goods')->assertDontSee('https://maker.example.test/products/bowl?variant=172');
    $this->withSession(['marketplace_identity' => $this->owner->id]);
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

test('a connected Shop Pay pilot owner gets one direct picker instead of a second retail catalog', function () {
    config(['marketplace.hosted_shop_pay_shops' => [$this->maker->slug => $this->shop->shop_domain]]);
    $connection = \App\Models\Marketplace\Operation::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'kind' => 'mm_direct_store_install',
        'status' => 'connected', 'subject_id' => $this->maker->id, 'payload' => ['domain' => $this->shop->shop_domain, 'maker_id' => $this->maker->id]]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->manage)->assertOk()
        ->assertSeeText('Choose products')->assertSee('store='.$connection->id, false)->assertDontSee('data-review-selection', false)
        ->assertDontSeeText('Check store access')->assertDontSee('fictional-token');
    Http::assertNothingSent();
});

test('owner sees catalog availability independently from channel approval and selected variants', function () {
    config(['evergrove_channel.client_secret' => 'fixture-only']);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($this->manage)->assertOk()->assertSeeText('Catalog connected')->assertSeeText('Connect Shopify')
        ->assertSee('data-review-selection', false)->assertSeeText('Handmade bowl')->assertSeeText('Select all shown on this page')->assertSee('aria-checked="false"', false)
        ->assertSee('name="variants[]"', false)->assertSee('name="share"', false)->assertDontSee('fictional-token');
    $install = app(\App\Services\Marketplace\EvergroveChannelInstallation::class);
    $install->prepare($this->maker, $this->owner->id, ['data_agreement' => '1', 'agreement_store' => $this->shop->shop_domain,
        'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest()]);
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

test('shopify collections preview multiple pages and share only explicit reviewed options after rechecking membership', function () {
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($this->manage)->assertOk()->assertSeeTextInOrder(['Shopify collections', 'Holiday Collection', 'Your catalog']);
    $url = $this->manage.'?collection=7';
    $page = $this->get($url)->assertOk()->assertSeeText('46 published options')->assertSeeText('Select entire collection')
        ->assertSeeText('Option 545')->assertDontSee('value="172"', false)->assertDontSee('checked="checked"', false);
    $form = ['catalog_page' => $this->shop->shop_domain, 'collection' => '7', 'share' => '1',
        'preview' => $page->viewData('page')['review'], 'variants' => array_map('strval', range(500, 544))];
    $this->postJson($this->manage, $form)->assertUnprocessable();
    $form['confirm_collection'] = '1';
    $this->postJson($this->manage, ['variants' => ['172']] + $form)->assertUnprocessable();
    $this->postJson($this->manage, ['collection' => '8'] + $form)->assertUnprocessable();
    $this->provider->left = '544';
    $this->postJson($this->manage, $form)->assertUnprocessable();
    expect(ChannelVariant::count())->toBe(0);
    $this->provider->left = '';
    $this->post($this->manage, $form)->assertRedirect($url);
    expect(ChannelVariant::count())->toBe(45)->and(ChannelVariant::where('variant_id', '545')->exists())->toBeFalse();
    $this->travel(61)->minutes();
    $this->postJson($this->manage, ['variants' => ['545']] + $form)->assertUnprocessable();
    expect(ChannelVariant::count())->toBe(45);
});

it('opens a collection into complete product cards, even if a product spans multiple Shopify pages', function () {
    $this->getJson($this->manage.'?picker=1&collection=7')->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($this->manage)->assertOk()->assertSee('data-catalog-collections', false)->assertSeeText('Gift ideas')
        ->assertSee('cover-test.jpg')->assertSee('first-product.jpg')->assertDontSee('invalid.jpg')
        ->assertSee('data-expand aria-expanded="false"', false);
    $page = $this->getJson($this->manage.'?picker=1&collection=7')->assertOk()
        ->assertJsonCount(2, 'products')->assertJsonCount(40, 'products.0.variants')->assertJsonCount(6, 'products.1.variants')
        ->assertJsonPath('products.0.variants.39.id', '539')->assertJsonPath('next', null)->assertDontSee('fictional-token');
    $group = $page->json('review');
    $catalog = $this->getJson($this->manage.'?picker=1')->assertOk()->json('review');
    $form = ['catalog_page' => $this->shop->shop_domain, 'share' => '1', 'variants' => ['500', '539', '540', '172'], 'reviews' => [$group, $catalog]];
    $this->postJson($this->manage, $form)->assertUnprocessable();
    $form['confirm_collection'] = '1';
    $this->postJson($this->manage, ['variants' => ['500', '999']] + $form)->assertUnprocessable();
    expect(ChannelVariant::count())->toBe(0);
    $this->post($this->manage, $form)->assertRedirect($this->manage);
    expect(ChannelVariant::count())->toBe(4);
});
