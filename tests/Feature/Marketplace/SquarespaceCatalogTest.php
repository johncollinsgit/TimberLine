<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerShippingSetup;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceShopify;
use App\Services\Marketplace\SquarespaceCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.squarespace.enabled' => true, 'marketplace.squarespace.client_id' => 'app-fixture',
        'marketplace.squarespace.client_secret' => 'secret-fixture', 'services.squarespace.api_base' => 'https://api.squarespace.com']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Ash Studio', 'slug' => 'ash-studio', 'status' => 'pending', 'city' => 'Easley',
        'story' => 'Small batches', 'private_details' => ['bring_category' => 'Ceramics', 'delivery' => ['pickup' => true]]]);
    $this->owner = Identity::create(['email' => 'ceramics@example.test', 'active' => true]);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->store = SquarespaceStore::create(['maker_id' => $this->maker->id, 'website_id' => 'ash-123', 'name' => 'Ash Studio', 'status' => 'connected',
        'access_token' => 'access-fixture', 'access_token_expires_at' => now()->addMinutes(20),
        'refresh_token' => 'refresh-fixture', 'refresh_token_expires_at' => now()->addDays(5)]);
    $this->catalog = route('marketplace.public.maker.squarespace.catalog', $this->maker->id);
    $this->import = route('marketplace.public.maker.squarespace.import', $this->maker->id);
    $this->all = ['mode' => 'all', 'revision' => $this->store->revision];
    $this->selected = ['mode' => 'selected', 'variants' => ['blue-option'], 'revision' => $this->store->revision];
    $this->api = 'https://api.squarespace.com/v2/commerce/products';
    $this->variant = [
        'id' => 'blue-option', 'sku' => '00024', 'attributes' => ['Glaze' => 'Ocean', 'Size' => 'Large'],
        'image' => ['url' => 'https://images.squarespace-cdn.com/blue.jpg'],
        'pricing' => ['basePrice' => ['currency' => 'USD', 'value' => '52.00'], 'onSale' => true, 'salePrice' => ['currency' => 'USD', 'value' => 39.95]],
        'stock' => ['quantity' => 5, 'unlimited' => false],
        'shippingMeasurements' => ['weight' => ['unit' => 'POUND', 'value' => 1.25],
            'dimensions' => ['unit' => 'CENTIMETER', 'length' => 25.4, 'width' => 15.24, 'height' => 5.08]],
    ];
    $this->product = [
        'id' => 'bowl', 'type' => 'PHYSICAL', 'isVisible' => true, 'name' => 'Ash &amp; clay', 'description' => '<p>Made <em>by hand</em></p>',
        'images' => [['url' => 'https://127.0.0.1/private'], ['url' => 'javascript:bad()'],
            ['url' => 'https://images.squarespace-cdn.com/group.jpg'], $this->variant['image']],
        'variants' => [$this->variant, ['id' => 'sold-out', 'pricing' => ['basePrice' => ['currency' => 'USD', 'value' => '38.50']],
            'stock' => ['quantity' => 0, 'unlimited' => false], 'attributes' => ['Glaze' => 'Sand']]],
    ];
    $this->page = ['products' => [$this->product], 'pagination' => ['hasNextPage' => false]];
});

it('imports only fresh server data, keeps drafts private and never rewrites an existing listing on retry', function () {
    Http::fake([$this->api => Http::response($this->page)]);
    $this->post($this->import, [...$this->selected, 'maker_id' => 119, 'store_id' => 575, 'price_cents' => 1, 'status' => 'approved'])
        ->assertSessionHasNoErrors()->assertRedirectToRoute('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'products']);
    $binding = SquarespaceVariant::sole();
    $listing = Listing::sole();
    expect($binding->store->is($this->store))->toBeTrue()->and($binding->listing->is($listing))->toBeTrue()
        ->and($binding->product_id)->toBe('bowl')->and($binding->variant_id)->toBe('blue-option')->and($binding->sku)->toBe('00024')
        ->and($binding->confirmed_at)->not->toBeNull()
        ->and($listing->maker_id)->toBe($this->maker->id)->and($listing->title)->toBe('Ash & clay')
        ->and($listing->variant_label)->toBe('Ocean · Large')->and($listing->description)->toBe('Made by hand')
        ->and($listing->price_cents)->toBe(3995)->and($listing->stock_quantity)->toBe(5)
        ->and($listing->images)->toBe(['https://images.squarespace-cdn.com/blue.jpg', 'https://images.squarespace-cdn.com/group.jpg'])
        ->and($listing->category)->toBe('Ceramics')->and($listing->shipping)->toBeFalse()->and($listing->status)->toBe('draft')
        ->and($listing->source_variant_id)->toBeNull()->and($listing->shopify_variant_gid)->toBeNull()
        ->and($listing->published_revision)->toBeNull()->and($listing->levels)->toBeEmpty()
        ->and(Listing::publiclyVisible()->count())->toBe(0)
        ->and(MakerShippingSetup::suggestions($this->maker->fresh(), $listing))->toEqual(['weight' => 20, 'length' => 10, 'width' => 6, 'height' => 2])
        ->and($this->maker->fresh()->private_details['delivery'])->toBe(['pickup' => true]);
    $listing->update(['title' => 'Revised by maker', 'stock_quantity' => 2, 'status' => 'paused', 'revision' => 3]);
    $original = $listing->fresh()->getAttributes();
    $this->post($this->import, $this->all)->assertSessionHasNoErrors()->assertSessionHas('status', fn ($value) => str_contains($value, '1 private draft'));
    $this->post($this->import, $this->all)->assertSessionHasNoErrors()->assertSessionHas('status', fn ($value) => str_contains($value, 'No new drafts'));
    $other = SquarespaceVariant::where('variant_id', 'sold-out')->sole()->listing;
    expect(Listing::count())->toBe(2)->and(SquarespaceVariant::count())->toBe(2)->and($listing->fresh()->getAttributes())->toBe($original)
        ->and($other->status)->toBe('draft')->and($other->price_cents)->toBe(3850)->and($other->stock_quantity)->toBe(0)
        ->and(Audit::where('action', 'maker.import_confirmed')->count())->toBe(2);
    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
});

it('keeps size zero distinct from a missing option in the picker, products and delivery', function () {
    $zero = [...$this->variant, 'attributes' => ['Size' => '0']];
    $pair = [...$this->product, 'name' => 'Linen top', 'variants' => [$zero, $this->product['variants'][1]]];
    $single = [...$pair, 'id' => 'pant', 'variants' => [[...$zero, 'id' => 'pant-zero', 'sku' => 'P-0']]];
    Http::fake([$this->api => Http::response([...$this->page, 'products' => [$pair, $single]])]);
    $this->maker->update(['status' => 'approved']);
    $this->get($this->catalog)->assertOk()->assertSee('>0<small>5 in stock', false)->assertSeeText('0 · 5 in stock');
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $listing = Listing::sole();
    expect($listing->variant_label)->toBe('0');
    $this->get(route('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'products']))
        ->assertOk()->assertSeeText('Squarespace · 0 · Not published');
    $listing->update(['status' => 'pending', 'shipping' => true]);
    $this->get(route('marketplace.public.maker.delivery', ['id' => $this->maker->id, 'step' => 'items', 'listing' => $listing->id]))
        ->assertOk()->assertSeeText('Linen top · 0');
});

it('follows opaque cursors on the verified origin and skips unsupported or unpriced stock', function () {
    $second = [...$this->product, 'id' => 'second', 'name' => 'Second bowl', 'variants' => [
        [...$this->variant, 'id' => 'second-blue'],
        [...$this->variant, 'id' => 'unlimited', 'stock' => ['quantity' => 12, 'unlimited' => true]],
        [...$this->variant, 'id' => 'unknown', 'stock' => []],
        [...$this->variant, 'id' => 'foreign', 'pricing' => ['basePrice' => ['value' => 50, 'currency' => 'CAD']]],
        [...$this->variant, 'id' => 'no-sale-price', 'pricing' => ['basePrice' => ['value' => 50, 'currency' => 'USD'], 'onSale' => true]],
        [...$this->variant, 'id' => 'too-precise', 'pricing' => ['basePrice' => ['value' => '1.001', 'currency' => 'USD']]],
    ]];
    Http::fake(function (Request $request) use ($second) {
        expect($request->method())->toBe('GET')->and($request->hasHeader('Authorization', 'Bearer access-fixture'))->toBeTrue();
        if ($request->url() === $this->api) {
            return Http::response(['products' => [$this->product, ['id' => 'digital', 'type' => 'DIGITAL', 'name' => 'Private ebook']],
                'pagination' => ['hasNextPage' => true, 'nextPageCursor' => 'cursor+/=', 'nextPageUrl' => 'https://wrong.example.test/products']]);
        }
        expect($request->url())->toBe($this->api.'?cursor=cursor%2B%2F%3D');

        return Http::response(['products' => [$second, [...$this->product, 'id' => 'hidden', 'name' => 'Private bowl', 'isVisible' => false]],
            'pagination' => ['hasNextPage' => false]]);
    });
    $response = $this->get($this->catalog)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSeeText('Second bowl')->assertDontSee('Private bowl')->assertDontSee('Private ebook')
        ->assertDontSee('access-fixture')->assertDontSee('refresh-fixture')->assertDontSee('wrong.example.test')
        ->assertViewHas('skipped', 8)->assertViewHas('rows', fn ($rows) => array_column($rows, 'variant_id') === ['blue-option', 'sold-out', 'second-blue']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private')->and(Listing::count())->toBe(0);
    $this->post($this->import, $this->all)->assertSessionHasNoErrors()->assertRedirect();
    expect(SquarespaceVariant::orderBy('id')->pluck('variant_id')->all())->toBe(['blue-option', 'sold-out', 'second-blue']);
    Http::assertSentCount(4);
});

it('refuses invalid selections, stale forms and unauthorized access before sending a grant', function () {
    $this->post($this->import, ['revision' => 1])->assertSessionHasErrors('mode');
    $this->post($this->import, ['mode' => 'selected', 'revision' => 1])->assertSessionHasErrors('variants');
    $this->post($this->import, [...$this->selected, 'variants' => ['blue-option', 'blue-option']])->assertSessionHasErrors('variants.0');
    $this->post($this->import, [...$this->selected, 'variants' => ['https://wrong.example.test/']])->assertSessionHasErrors('variants.0');
    $this->post($this->import, [...$this->all, 'revision' => 3])->assertConflict();
    config(['marketplace.squarespace.enabled' => false]);
    $this->get($this->catalog)->assertNotFound();
    $this->post($this->import, $this->all)->assertNotFound();
    config(['marketplace.squarespace.enabled' => true]);
    $this->maker->update(['status' => 'suspended']);
    $this->post($this->import, $this->all)->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    $this->membership->update(['role' => 'staff']);
    $this->get($this->catalog)->assertForbidden();
    $this->post($this->import, $this->all)->assertForbidden();
    $other = Identity::create(['email' => 'outside@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($this->import, $this->all)->assertForbidden();
    Http::assertNothingSent();
});

it('aborts the whole request on stale picks, repeated cursors, a partial read or a changed source binding', function () {
    $incomplete = ['products' => [$this->product], 'pagination' => ['hasNextPage' => true, 'nextPageCursor' => 'more']];
    $conflict = [...$this->page, 'products' => [[...$this->product, 'id' => 'another-bowl']]];
    Http::fakeSequence()->push($this->page)->push($this->page)->push($incomplete)->push(['error' => 'private-failure'], 503)
        ->push($incomplete)->push(['products' => [], 'pagination' => $incomplete['pagination']])
        ->push(['products' => [$this->product], 'pagination' => ['hasNextPage' => true]])->push($conflict);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $original = Listing::sole()->getAttributes();
    $this->post($this->import, [...$this->selected, 'variants' => ['sold-out', 'another-store']])->assertSessionHasErrors('squarespace');
    foreach (range(1, 4) as $attempt) {
        $this->post($this->import, $this->all)->assertSessionHasErrors('squarespace');
        expect(Listing::sole()->getAttributes())->toBe($original)->and(SquarespaceVariant::sole()->product_id)->toBe('bowl');
    }
    Http::assertSentCount(8);
});

it('rechecks owner access and the store generation after a slow provider read', function (string $change) {
    Http::fake(function () use ($change) {
        if ($change === 'membership') {
            $this->membership->update(['active' => false]);
        } else {
            $this->store->increment('revision');
        }

        return Http::response($this->page);
    });
    $response = $this->post($this->import, $this->all);
    $change === 'membership' ? $response->assertForbidden() : $response->assertSessionHasErrors('squarespace');
    expect(Listing::count())->toBe(0)->and(SquarespaceVariant::count())->toBe(0);
})->with(['membership', 'revision']);

it('keeps partial catalogs and private provider failures out of the picker', function () {
    Http::fakeSequence()->push(['products' => [$this->product], 'pagination' => ['hasNextPage' => true, 'nextPageCursor' => 'next']])
        ->push(['message' => 'private-provider-details'], 500);
    $this->get($this->catalog)->assertOk()->assertViewHas('rows', [])->assertViewHas('catalogError')
        ->assertSeeText('Try again')->assertDontSee('private-provider-details')->assertDontSee('blue-option')
        ->assertDontSee('access-fixture')->assertDontSee('refresh-fixture');
    expect(Listing::count())->toBe(0);
});

it('keeps matching variant IDs separate across shops and preserves the product’s option order', function () {
    $product = [...$this->product, 'variantAttributes' => ['Size', 'Glaze']];
    Http::fake([$this->api => Http::response([...$this->page, 'products' => [$product]])]);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $other = $this->maker->replicate()->fill(['slug' => 'other-studio']);
    $other->save();
    $store = $this->store->replicate()->fill(['maker_id' => $other->id, 'website_id' => 'other-site', 'access_token' => 'other-access']);
    $store->save();
    $url = route('marketplace.public.maker.squarespace.import', $other->id);
    $this->post($url, $this->selected)->assertForbidden();
    $other->memberships()->create(['identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->post($url, [...$this->selected, 'store_id' => $this->store->id])->assertSessionHasNoErrors();
    $second = SquarespaceVariant::where('store_id', $store->id)->sole();
    expect(SquarespaceVariant::where('variant_id', 'blue-option')->count())->toBe(2)
        ->and($second->listing->maker_id)->toBe($other->id)->and($second->listing->variant_label)->toBe('Large · Ocean')
        ->and(fn () => $second->update(['store_id' => $this->store->id]))->toThrow(LogicException::class);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer other-access'));
});

it('reads a single bound option for checkout and rejects missing or hidden products and provider errors', function () {
    $reordered = [...$this->variant, 'attributes' => array_reverse($this->variant['attributes'])];
    Http::fakeSequence()->push($this->page)->push(['products' => [[...$this->product, 'variants' => [$reordered]]]])
        ->push(['products' => [[...$this->product, 'isVisible' => false]]])->push([], 404)->push([], 502);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $binding = SquarespaceVariant::sole();
    $service = app(SquarespaceCatalog::class);
    expect($service->current($binding))->toMatchArray(['price_cents' => 3995, 'quantity' => 5, 'sku' => '00024', 'variant_label' => 'Ocean · Large'])
        ->and($service->current($binding))->toBeNull()->and($service->current($binding))->toBeNull()
        ->and(fn () => $service->current($binding))->toThrow(ValidationException::class);
    Http::assertSent(fn (Request $request) => $request->url() === $this->api.'/bowl');
    $this->store->clearGrant('disconnected');
    expect($service->current($binding))->toBeNull();
    Http::assertSentCount(5);
});

it('allows native review after maker submission but blocks local allocations and Shopify publishing even after disconnection', function () {
    Http::fake([$this->api => Http::response($this->page), $this->api.'/bowl' => Http::response(['products' => [$this->product]])]);
    $this->maker->update(['status' => 'approved']);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $listing = Listing::sole();
    $actor = User::factory()->create();
    $catalog = app(MarketplaceCatalog::class);
    expect(fn () => $catalog->approve($listing, $actor))->toThrow(HttpException::class, 'submit this draft');
    $this->post(route('marketplace.public.maker.listings', $this->maker->id), [
        'listing_action' => 'submit', 'draft_revision' => $listing->revision, 'listing_id' => $listing->id,
        'title' => $listing->title, 'description' => $listing->description, 'category' => $listing->category,
        'variant_label' => $listing->variant_label, 'price' => '39.95', 'shipping' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($listing->refresh()->status)->toBe('pending');
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $this->owner, $rates->resolve($listing));
    $catalog->approve($listing, $actor);
    expect($listing->refresh()->status)->toBe('approved');
    $this->store->clearGrant('disconnected');
    $shopify = app(MarketplaceShopify::class);
    expect(fn () => $catalog->allocate($listing, 1, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->owner))->toThrow(HttpException::class, 'Squarespace')
        ->and(fn () => $shopify->publish($listing, (string) Str::uuid(), $actor->id))->toThrow(HttpException::class, 'Squarespace')
        ->and(fn () => $shopify->syncInventory($listing))->toThrow(HttpException::class, 'Squarespace')
        ->and(fn () => $shopify->refreshInventory($listing))->toThrow(HttpException::class, 'Squarespace')
        ->and($listing->refresh()->stock_quantity)->toBe(5)->and($listing->levels)->toBeEmpty();
    Http::assertSentCount(2);
});

it('does not approve a different price, option, SKU or an edit made during verification', function () {
    $altered = function (array $changes) {
        return ['products' => [[...$this->product, 'variants' => [[...$this->variant, ...$changes]]]]];
    };
    Http::fakeSequence()->push($this->page)
        ->push($altered(['pricing' => ['basePrice' => ['currency' => 'USD', 'value' => '44.00']]]))
        ->push($altered(['attributes' => ['Glaze' => 'Pink']]))
        ->push($altered(['sku' => '00025']))->push($altered([]));
    $this->maker->update(['status' => 'approved']);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $listing = Listing::sole();
    $listing->update(['status' => 'pending', 'shipping' => true]);
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $this->owner, $rates->resolve($listing));
    $actor = User::factory()->create();
    $catalog = app(MarketplaceCatalog::class);
    foreach (range(1, 3) as $attempt) {
        expect(fn () => $catalog->approve($listing, $actor))->toThrow(HttpException::class, 'Squarespace')
            ->and($listing->fresh()->status)->toBe('pending');
    }
    Listing::whereKey($listing->id)->update(['status' => 'paused']);
    expect(fn () => $catalog->approve($listing, $actor))->toThrow(HttpException::class, 'changed')
        ->and($listing->fresh()->status)->toBe('paused')->and(Audit::where('action', 'listing.approved')->exists())->toBeFalse();
    Http::assertSentCount(5);
});

it('shows one stock count in Products and Delivery and hides manual allocation even when the connection is unavailable', function () {
    Http::fake([$this->api => Http::response($this->page)]);
    $this->maker->update(['status' => 'approved']);
    $this->post($this->import, $this->selected)->assertSessionHasNoErrors();
    $listing = Listing::sole();
    $products = route('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'products']);
    $delivery = route('marketplace.public.maker.delivery', ['id' => $this->maker->id, 'step' => 'items']);
    $this->get($products)->assertOk()->assertSeeText('Private draft')->assertSeeText('Manage stock in Squarespace')
        ->assertSeeText('5 units')->assertSeeText('SKU 00024')->assertSeeText('Keep the price and variant name')->assertDontSeeText('Update stock');
    $listing->update(['status' => 'pending', 'shipping' => true]);
    $this->get($products)->assertOk()->assertSeeText('Manage stock in Squarespace')->assertSee($delivery.'&listing='.$listing->id)
        ->assertDontSeeText('Manage allocated stock')->assertDontSeeText('Update stock');
    $this->get($delivery)->assertOk()->assertSeeText('5 in Squarespace')->assertDontSeeText('0 in stock');
    $this->get($delivery.'&listing='.$listing->id)->assertOk()->assertSeeText('Manage stock in Squarespace')->assertSeeText('5 in stock')
        ->assertSeeText('SKU 00024')->assertDontSeeText('Update stock');
    $this->store->clearGrant('disconnected');
    $this->get($products)->assertOk()->assertSeeText('Stock unavailable')->assertDontSeeText('5 units')->assertDontSeeText('Update stock');
    $this->get($delivery)->assertOk()->assertSeeText('Squarespace stock unavailable')->assertDontSeeText('5 in Squarespace');
    $this->get($delivery.'&listing='.$listing->id)->assertOk()->assertSeeText('Stock unavailable')->assertDontSeeText('Update stock');
    Http::assertSentCount(1);
});
