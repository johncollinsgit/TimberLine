<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\StaveRise\Showroom;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    $this->withViewErrors([]);
    Http::preventStrayRequests();
    config([
        'marketplace.host' => 'showroom.test',
        'marketplace.profile' => 'markets',
        'marketplace.basket_design_preview' => true,
        'marketplace.checkout_enabled' => false,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    // Match production registration order, before the managed website's /shop route.
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => $route->getDomain() === 'showroom.test' ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
});

it('publishes a display-only collection on the verified marketplace host', function () {
    config([
        'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'everbranch',
        'marketplace_watch.measure' => false,
    ]);
    $url = 'https://showroom.test/stave-and-rise';
    $shop = 'https://showroom.test/shop';
    $profile = 'https://showroom.test/makers/'.Showroom::MAKER_SLUG;
    $data = ['name' => 'Stave & Rise', 'city' => 'Sample Town', 'story' => 'Sample workshop'];
    Maker::create($data + ['slug' => 'similar-shop', 'status' => 'approved']);
    $maker = Maker::create($data + ['slug' => Showroom::MAKER_SLUG, 'status' => 'approved']);
    $this->get($url)->assertNotFound();
    $tenant = Tenant::create(['name' => 'Sample market', 'slug' => 'sample-market']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Sample market', 'host' => 'showroom.test', 'verified_at' => now()]);

    $maker->update(['status' => 'pending']);
    $this->get($url)->assertNotFound();
    $this->get($shop)->assertOk()->assertDontSee($url)->assertDontSee('/shop/category/furniture');
    $maker->update(['status' => 'approved']);
    $this->get($url)
        ->assertOk()
        ->assertViewIs('marketplace.stave-rise.index')
        ->assertViewHas('preview', false)
        ->assertViewHas('products', fn ($products) => count($products) === 6
            && collect($products)->every(fn ($product) => $product['variants'] === []))
        ->assertSee('Stave & Rise')
        ->assertSee('Markets & Makers')
        ->assertSee('Carolina Barrel Company')
        ->assertSee('Currently unavailable to order.')
        ->assertSee('rel="canonical" href="'.$url.'"', false)
        ->assertSee('showroom.js')
        ->assertDontSee('sr-price')
        ->assertDontSee('cart/add');
    $piece = $url.'#'.array_key_first(Showroom::pieces());
    $this->get($shop)->assertOk()->assertSee($url)->assertSee('/shop/category/furniture')->assertSee($piece);
    $this->get($shop.'/category/furniture')->assertOk()->assertSee($piece)->assertSee('View in showroom')->assertDontSee('cart/add');
    $this->get($shop.'?budget=25')->assertOk()->assertDontSee($piece);
    $this->get('https://showroom.test/')->assertOk()->assertSee('/shop/category/furniture')->assertSee($piece);
    $this->get($shop.'?q=ceramics')->assertOk()->assertDontSee($url);
    $this->get($profile)->assertOk()->assertSee($url)->assertDontSee('No products listed yet.');
    $this->get($profile.'?section=products')->assertOk()->assertSee($url);
    $this->get('https://showroom.test/makers/similar-shop')->assertOk()->assertDontSee($url);
    $maker->update(['status' => 'suspended']);
    $this->get($url)->assertNotFound();
    $this->get($shop)->assertOk()->assertDontSee($url);
    Http::assertNothingSent();
});

it('shows the six pieces in collection order without enabling a sale in preview', function () {
    $products = array_reverse(Showroom::pieces(), true);
    $products['lift-barrel']['variants']['walnut'] = ['id' => 9191919, 'price_cents' => 30021];
    $products['unmapped-piece'] = ['name' => 'Unmapped piece'];

    $this->view('marketplace.stave-rise.index', ['products' => $products, 'preview' => true])
        ->assertSeeInOrder(['Four ways to gather', 'Cocktail Bar', 'Wine Display', 'Lift Arcade', 'Dartboard', 'Two-Sided Cocktail Arcade', 'Convertible Lift Barrel Bar'])
        ->assertSee('Currently unavailable to order.')
        ->assertSee('noindex,nofollow')
        ->assertDontSee('Unmapped piece')
        ->assertDontSee('9191919')
        ->assertDontSee('$300.21')
        ->assertDontSee('cart/add')
        ->assertDontSee('Add to bag');

    Http::assertNothingSent();
});

it('keeps each approved finish paired with its own marketplace listing and shipping form', function () {
    $products = Showroom::pieces();
    $products['lift-barrel']['variants'] = [
        'walnut' => ['id' => 9191919, 'price_cents' => 30021],
        'burnt' => ['id' => 9191920, 'price_cents' => 40178],
        'natural' => ['id' => 9191921, 'price_cents' => 0],
        'unmapped' => ['id' => 9191922, 'price_cents' => 100],
    ];
    $products['barrel-cocktail-arcade-table']['variants']['standard'] = ['id' => 9191923, 'price_cents' => 40239];
    $products['lift-barrel']['cost'] = 'private-cost-field';

    $view = $this->view('marketplace.stave-rise.index', ['products' => $products, 'preview' => false]);
    $view->assertSee('From $300.21')
        ->assertSee('This finish is currently unavailable.')
        ->assertSee('Currently unavailable to order.')
        ->assertDontSee('private-cost-field')
        ->assertDontSee('9191921')
        ->assertDontSee('9191922')
        ->assertSeeInOrder([
            'data-finish="walnut"', 'name="listing_id" value="9191919"', '$300.21',
            'data-finish="burnt"', 'name="listing_id" value="9191920"', '$401.78',
            'data-finish="standard"', 'name="listing_id" value="9191923"', '$402.39',
        ], false);

    foreach (['action="'.route('marketplace.public.cart.add').'"', 'name="addition"', 'name="quantity" value="1"', 'name="group" value="shipping"', 'name="_token"'] as $field) {
        expect(substr_count((string) $view, $field))->toBe(3);
    }
    Http::assertNothingSent();
});

it('keeps a partial catalog with no approved variants viewable without price or cart controls', function () {
    $this->view('marketplace.stave-rise.index', [
        'products' => ['wine-display-lift-barrel' => Showroom::pieces()['wine-display-lift-barrel']],
        'preview' => false,
    ])->assertSee('Wine Display')
        ->assertSee('Currently unavailable to order.')
        ->assertDontSee('Four ways to gather')
        ->assertDontSee('Try the lift')
        ->assertDontSee('sr-price')
        ->assertDontSee('cart/add');
});
