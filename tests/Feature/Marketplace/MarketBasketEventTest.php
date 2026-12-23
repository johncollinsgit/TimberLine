<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2027-02-10 12:00:00 UTC'));
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'marketplace.basket_design_preview' => true,
        'marketplace.google_maps.key' => null,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    // Use the published guide's own gate, description and coordinates in the local review.
    $source = collect(File::json(resource_path('data/marketplace/verified-events.json'))['events'])->firstWhere('source_key', 'berryfest:2027');
    $this->market = Market::create([
        ...Arr::only($source, ['name', 'address', 'kind', 'timezone', 'description']),
        'slug' => Str::slug($source['name']), 'status' => 'published', 'created_by' => User::factory()->create()->id,
        'starts_at' => Carbon::parse($source['starts_at'], $source['timezone'])->utc(),
        'ends_at' => Carbon::parse($source['ends_at'], $source['timezone'])->utc(),
    ]);
    $this->pin = MarketSource::create([
        ...Arr::only($source, ['source_key', 'source_url', 'verified_on', 'latitude', 'longitude']),
        'market_id' => $this->market->id, 'content_hash' => hash('sha256', json_encode($source)),
    ]);
    $this->url = route('marketplace.public.markets.show', $this->market->slug);
});

it('offers one expandable summary, the published pin and address directions alongside existing visitor actions', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->get($this->url)->assertOk()->assertViewIs('marketplace.market-event')
        ->assertSee('data-basket-preview')->assertSee('basket/event.css')->assertSee('data-event-location')
        ->assertSee('data-lat="28.016458" data-lng="-82.145239"', false)
        ->assertSee('data-google-place href="https://www.google.com/maps/search/?api=1&amp;query=28.016458%2C-82.145239"', false)
        ->assertSee('data-event-directions')->assertSee('Open in Google Maps')
        ->assertSee('destination='.rawurlencode($this->market->address))->assertSee('Larger map')
        ->assertSee('florida-strawberry-festival.webp')->assertSee('Attend')->assertSee('Add to Google Calendar')
        ->assertSee('Organizer posts &amp; photos', false)->assertSee('Official event information')
        ->assertSeeInOrder(['<h1>Florida Strawberry Festival</h1>', 'Plant City celebrates', 'Read more', 'Visitors can explore'], false);
    expect(substr_count(Str::after($page->getContent(), '</head>'), 'Plant City celebrates'))->toBe(1);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/event.html'), $page->getContent());
    }
    $maker = Maker::create(['name' => 'Fixture studio', 'slug' => 'fixture-studio', 'city' => 'Plant City', 'story' => 'Clay', 'status' => 'approved']);
    $this->market->makers()->attach($maker->id, ['status' => 'approved']);
    $this->get($this->url)->assertOk()->assertSee('Shop this market')->assertSee('Fixture studio');
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->url)->assertOk()->assertDontSee('data-event-location')->assertDontSee('data-google-place')->assertDontSee('basket/event.css')
        ->assertSee('class="preserve-lines"', false)->assertSee($this->market->description);
    Http::assertNothingSent();
});

it('uses the same published point for a claimed date and leaves the regular organizer guide untouched', function () {
    $organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $organizer->id, 'market_id' => $this->market->id,
        'requested_name' => $this->market->name, 'status' => 'approved']);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $guide = $this->get($this->url)->assertOk()->assertViewIs('marketplace.tr.directory')
        ->assertSee('data-basket-preview')->assertSee('data-event-location')->assertSee('mb-market-blurb')
        ->assertSee('data-google-place')->assertSee('query=28.016458%2C-82.145239')
        ->assertSee('destination='.rawurlencode($this->market->address))
        ->assertDontSee('<p class="market-about">', false)->assertSee('Add to Google Calendar');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/event-guide.html'), $guide->getContent());
    }
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->url)->assertOk()->assertDontSee('data-basket-preview')->assertDontSee('data-event-location')
        ->assertSee('<p class="market-about">', false);
});

it('keeps useful address directions when the event has no valid pin and omits empty directions', function () {
    $this->market->update(['description' => 'Meet the makers.']);
    foreach ([[null, null], [34, null], [0, 0], [95, 181]] as [$lat, $lng]) {
        $this->pin->update(['latitude' => $lat, 'longitude' => $lng]);
        $this->get($this->url)->assertOk()->assertSee('No pin yet')->assertDontSee('data-event-location')->assertDontSee('data-google-place')
            ->assertDontSee('data-event-canvas')->assertSee('destination='.rawurlencode($this->market->address))
            ->assertSee('Meet the makers.')->assertDontSee('Read more');
    }
    $this->pin->delete();
    $this->market->update(['address' => '', 'description' => null]);
    $this->get($this->url)->assertOk()->assertSee('Location to be announced.')->assertDontSee('mb-market-blurb')
        ->assertDontSee('maps/dir/')->assertDontSee('data-event-location');
});

it('maps all matching venues across list pages without exposing unpublished dates', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    foreach (range(1, 62) as $n) {
        $market = $this->market->replicate()->fill([
            'name' => 'Fair '.$n, 'slug' => 'fair-'.$n, 'status' => $n === 62 ? 'draft' : 'published',
        ]);
        $market->save();
        $this->pin->replicate()->fill(['market_id' => $market->id, 'source_key' => 'fair:'.$n,
            'latitude' => $n >= 60 ? 34.83 : 28.016458, 'longitude' => $n >= 60 ? -82.60 : -82.145239])->save();
    }
    $url = route('marketplace.public.markets');
    $page = $this->get($url)->assertOk()->assertSee('data-extra-pin')->assertSee('Fair 61')
        ->assertDontSee('Fair 62')->assertSee('/brand/everbranch-mark.png');
    expect($page->viewData('extraPins'))->toHaveCount(2);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/atlas.html'), $page->getContent());
    }
    $this->get($url.'?q=Fair+61')->assertOk()->assertSee('Fair 61')->assertDontSee('Fair 60')->assertDontSee('data-extra-pin');
    $this->get($url.'?page=2')->assertOk()->assertSee('Florida Strawberry Festival')->assertSee('Fair 61');
    config(['marketplace.basket_design_preview' => false]);
    $this->get($url.'?area=all')->assertOk()->assertDontSee('data-extra-pin')->assertDontSee('Fair 61');
});
