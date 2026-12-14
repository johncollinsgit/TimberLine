<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    Storage::fake('marketplace_video')->put('clip.mp4', 'fixture');
    $this->maker = Maker::create(['name' => 'Clay Studio', 'slug' => 'clay-studio', 'city' => 'Easley', 'story' => 'Clay', 'status' => 'approved']);
    $this->clip = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'A new glaze', 'format' => 'short',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'clip.mp4',
        'duration' => 16, 'status' => 'approved', 'publish_at' => now()]);
    $this->shop = 'https://marketsandmakers.test/watch/'.$this->clip->id.'/shop';
});

it('limits the drawer to published native shorts from approved makers with an existing file', function () {
    $this->clip->update(['format' => 'long']);
    $this->getJson($this->shop)->assertNotFound();
    $this->clip->update(['format' => 'short', 'publish_at' => now()->addHour()]);
    $this->getJson($this->shop)->assertNotFound();
    $this->clip->update(['publish_at' => now()]);
    $this->maker->update(['status' => 'pending']);
    $this->getJson($this->shop)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    Storage::disk('marketplace_video')->delete('clip.mp4');
    $this->getJson($this->shop)->assertNotFound();
});

it('loads only live tagged products on demand and confirms public market attendance before showing a date', function () {
    $staff = User::factory()->create();
    foreach (['spring' => 7, 'past' => -2, 'tomorrow' => 1, 'unconfirmed' => 2, 'private' => 3] as $slug => $days) {
        $event = Market::create(['name' => $slug.' market', 'slug' => $slug, 'address' => '12 Test Lane',
            'status' => $slug === 'private' ? 'draft' : 'published', 'created_by' => $staff->id,
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHours(4), 'timezone' => 'America/New_York']);
        $event->makers()->attach($this->maker->id, ['status' => $slug === 'unconfirmed' ? 'pending' : 'approved']);
    }
    $cup = $this->maker->listings()->create(['slug' => 'handmade-cup', 'title' => 'Handmade cup', 'category' => 'Ceramics',
        'description' => 'Cup', 'price_cents' => 2000, 'images' => ['/cup.jpg'], 'status' => 'approved', 'stock_quantity' => 2]);
    $tag = $this->clip->tags()->create(['product_key' => 'marketplace:'.$cup->id, 'label' => 'Old name', 'start_seconds' => 2, 'end_seconds' => 4]);
    $this->mock(MarketplaceRates::class)->shouldReceive('accepted')->once()->andReturnTrue();
    $this->mock(MarketplaceCheckout::class)->shouldReceive('blockers')->once()->andReturn([]);
    $this->view('marketplace.videos.clip-shop', ['video' => $this->clip])->assertSee('Clay Studio')
        ->assertSee('section=products')->assertDontSee('Handmade cup');
    $html = $this->getJson($this->shop)->assertOk()->json('html');
    expect($html)->toContain('Handmade cup', '/cup.jpg', '/products/'.$tag->id, '$20.00', 'spring market', 'tomorrow market')
        ->not->toContain('Old name', 'past market', 'unconfirmed market', 'private market');
    expect(strpos($html, 'tomorrow market'))->toBeLessThan(strpos($html, 'spring market'));
    $cup->update(['stock_quantity' => 0]);
    expect($this->getJson($this->shop)->assertOk()->json('html'))->not->toContain('Handmade cup');
    $cup->update(['stock_quantity' => 2]);
    $tag->update(['active' => false]);
    expect($this->getJson($this->shop)->assertOk()->json('html'))->not->toContain('Handmade cup');
    Http::assertNothingSent();
});

it('links reviewed goods and public in-stock previews locally without exposing a purchase action', function () {
    $this->maker->update(['slug' => 'modern-forestry-nmeiji']);
    $listing = $this->maker->listings()->create(['slug' => 'winter-candle', 'title' => 'Winter candle', 'category' => 'Candles',
        'description' => 'Pine', 'variant_label' => 'Pine', 'price_cents' => 1450, 'images' => ['/pine.jpg'], 'status' => 'approved', 'stock_quantity' => 2]);
    $this->mock(MarketplaceRates::class)->shouldReceive('accepted')->andReturnTrue();
    $this->mock(MarketplaceCheckout::class)->shouldReceive('blockers')->andReturn(['Checkout disabled']);
    foreach (['marketplace:'.$listing->id, 'editorial:1', 'editorial:3'] as $key) {
        $this->clip->tags()->create(['product_key' => $key, 'label' => 'Stale label']);
    }
    $html = $this->getJson($this->shop)->assertOk()->json('html');
    expect($html)->toContain('Winter candle', '/pine.jpg', '$14.50', 'Pine', 'href="/products/winter-candle"',
        'Christmas Garland', '16oz Cotton Wick', '$30.00', 'href="/shop/goods/modern-forestry-nmeiji/christmas-garland"')
        ->not->toContain('<form', 'Stale label', 'Lift Barrel', 'theforestrystudio.com/products/');
    $listing->update(['stock_quantity' => 0]);
    expect($this->getJson($this->shop)->assertOk()->json('html'))->not->toContain('Winter candle');
    $listing->update(['stock_quantity' => 2, 'status' => 'draft']);
    expect($this->getJson($this->shop)->assertOk()->json('html'))->not->toContain('Winter candle');
    Http::assertNothingSent();
});
