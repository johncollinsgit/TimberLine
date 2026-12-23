<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.basket_design_preview' => true,
        'marketplace.checkout_enabled' => false,
        'marketplace.checkout_provider' => 'shopify',
        'marketplace_editorial_shop.products' => [],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->base = 'https://marketsandmakers.test';
});

it('keeps the existing home intact outside the design preview', function () {
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->base.'/')->assertOk()->assertSee('What brings you by?')
        ->assertDontSee('data-basket-feature')->assertDontSee('basket/landing.');
});

it('uses public products, markets and the existing destinations in the gated discovery design', function () {
    foreach ([
        ['Willow Clay', 'Speckled stoneware', 'ceramics', 2800],
        ['Reed Studio', 'Woven market basket', 'handwoven', 4800],
        ['Summer Garden', 'Garden bouquet', 'flowers', 2400],
        ['Mountain Metals', 'Dewdrop necklace', 'jewelry', 4200],
    ] as [$name, $title, $category, $price]) {
        $photo = '/images/marketplace/categories/'.$category.'.jpg';
        $shop = Maker::create(['name' => $name, 'slug' => 'fixture-'.$category, 'city' => 'Greenville',
            'story' => 'Preview maker', 'status' => 'approved', 'approved_at' => now(), 'image_url' => $photo]);
        Listing::create(['maker_id' => $shop->id, 'title' => $title, 'slug' => 'example-'.$category,
            'category' => $category, 'description' => 'Preview listing', 'images' => [$photo], 'price_cents' => $price,
            'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    $host = User::factory()->create();
    $start = now()->next('Saturday')->setTime(9, 0);
    foreach (['market' => 'Spring Market', 'makers-meadow' => 'Saturday on Main', 'maker' => 'Artisan Market'] as $image => $name) {
        Market::create(['name' => $name, 'slug' => 'example-'.$image, 'status' => 'published', 'address' => 'Greenville, SC',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'created_by' => $host->id,
            'image_url' => '/images/marketplace/welcome/'.$image.'.webp']);
        $start = $start->addWeek();
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $home = $this->get($this->base.'/')->assertOk()->assertSee('data-basket-feature')
        ->assertSee('basket/landing.css')->assertSee('basket/landing.js')
        ->assertSee('Find markets.')->assertSee('Saturdays.')->assertSee('name="find"', false)
        ->assertSee('Speckled stoneware')->assertSee('$28.00')->assertSee('Spring Market')->assertSee('Western NC')
        ->assertDontSee('class="home-personal"', false)->assertDontSee('What brings you by?');
    foreach (['/shop', '/markets', '/stories', '/watch', '/sell', '/organizer/setup', '/products/example-ceramics', '/markets/example-market'] as $path) {
        $home->assertSee('href="'.$this->base.$path.'"', false);
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/home.html', $home->getContent());
        config(['marketplace.profile' => 'markets']);
        $tent = $this->get($this->base.'/')->assertOk()->assertSee('Find markets.')
            ->assertSee('data-tent-logo')->assertSee('Markets & Makers')->assertDontSee('Maker & Basket');
        File::put(storage_path('framework/testing/basket-review/tent-home.html'), $tent->getContent());
        config(['marketplace.profile' => null]);
        config(['marketplace.basket_design_preview' => false]);
        File::put($directory.'/before-home.html', $this->get($this->base.'/')->assertOk()->getContent());
        config(['marketplace.basket_design_preview' => true]);
    }

    $customer = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $customer->id])->get($this->base.'/')->assertOk()
        ->assertSee('class="home-personal"', false)->assertSee('/account/orders')->assertSee('/account/favorites');
    $this->get($this->base.'/?find=Speckled')->assertOk()->assertSee('Speckled stoneware')
        ->assertDontSee('Garden bouquet')->assertSee('Clear search')->assertDontSee('data-basket-feature')
        ->assertDontSee('basket/landing.js')->assertSee('aria-label="Save Speckled stoneware"', false);
});
