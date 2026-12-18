<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketSource;
use App\Services\Marketplace\MarketBranding;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'shopify']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->host = 'https://marketsandmakers.test';
    $this->venue = $this->host.'/markets/venues/bridgeway-station';
    $this->maker = Maker::create(['name' => 'Ginger Clay', 'slug' => 'ginger-clay', 'city' => 'Greenville', 'story' => 'Clay studio', 'status' => 'approved']);
    $this->event = function ($slug, $venue, $title) {
        $market = Market::create(['name' => ucfirst($slug).' visit', 'slug' => $slug, 'address' => 'Fair Road', 'created_by' => 1,
            'timezone' => 'America/New_York', 'starts_at' => now()->subWeek(), 'ends_at' => now()->subDay(), 'status' => 'published']);
        MarketSource::create(['market_id' => $market->id, 'source_key' => 'test:'.$slug, 'source_url' => 'https://example.test/'.$slug,
            'venue_slug' => $venue, 'verified_on' => today(), 'content_hash' => hash('sha256', $slug)]);
        $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => $title, 'format' => 'short', 'status' => 'approved',
            'source_path' => 'test.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'publish_at' => now()->subHour(),
            'studio_options' => ['market_id' => $market->id]]);
        $video->replicate()->fill(['title' => 'Private reel', 'studio_options' => ['market_id' => $market->id, 'visibility' => 'unlisted']])->save();

        return $market;
    };
    $this->tr = ($this->event)('pavilion', TravelersRest::VENUE, 'Baked bread');
    $this->bridge = ($this->event)('plaza', 'bridgeway-station', 'Potter demo');
    $this->spring = ($this->event)('spring', 'bridgeway-station', 'Wildflowers');
});

it('displays a branded gallery for only the public dates at a given venue', function () {
    app(MarketBranding::class)->save('venue:bridgeway-station', 0, ['color' => '#a54728'], userId: 7);
    $url = $this->venue.'/media';
    $this->get($url)->assertOk()->assertSee('BridgeWay Station')->assertSee('--brand:#a54728', false)->assertSee('href="'.$this->venue.'"', false)
        ->assertSeeText('Watch Potter demo')->assertSeeText('Watch Wildflowers')->assertDontSeeText('Baked bread')
        ->assertDontSeeText('Private reel')->assertDontSeeText('Travelers Rest')->assertDontSeeText('Pavilion visit');
    $this->get($url.'?market='.$this->spring->id)->assertOk()->assertSeeText('Watch Wildflowers')->assertDontSeeText('Watch Potter demo');
    $this->get($url.'?market='.$this->tr->id)->assertNotFound();
    $this->get($this->host.'/markets/venues/not-a-venue/media')->assertNotFound();
    $this->bridge->update(['status' => 'draft']);
    $this->get($url)->assertOk()->assertDontSeeText('Watch Potter demo')->assertDontSeeText('Plaza visit');
    $this->get($url.'?market='.$this->bridge->id)->assertNotFound();
});

it('limits event media to its own tag, keeps the event theme and excludes drafts and replaced dates', function () {
    $url = $this->host.'/markets/plaza';
    app(MarketBranding::class)->save('market:'.$this->bridge->id, $this->bridge->id, ['color' => '#fedc76'], identityId: 7);
    $this->get($url.'/media')->assertOk()->assertSee('href="'.$url.'"', false)->assertSee('--brand:#fedc76', false)
        ->assertSeeText('Watch Potter demo')->assertDontSeeText('Wildflowers')->assertDontSeeText('Private reel')
        ->assertDontSeeText('Baked bread')->assertDontSee('data-choose-market')->assertDontSee('/Tr/admin');
    $this->get($url.'/media?q=Ginger')->assertOk()->assertSeeText('Watch Potter demo');
    $this->get($url.'/media?q=NoMatch')->assertOk()->assertDontSeeText('Watch Potter demo')->assertSeeText('Clear filters');
    $this->get($url.'/media?market='.$this->spring->id)->assertNotFound();
    $this->bridge->update(['superseded_by_market_id' => $this->spring->id]);
    $this->get($url.'/media')->assertNotFound();
    $this->spring->update(['status' => 'draft']);
    $this->get($this->host.'/markets/spring/media')->assertNotFound();
});

it('keeps cross-market discovery on TR and keeps studio links private to each active owner', function () {
    $owner = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $url = $this->host.'/Tr/media';
    $this->get($url)->assertOk()->assertSeeText('Watch Baked bread')->assertSeeText('Plaza visit')->assertDontSeeText('Watch Potter demo')
        ->assertDontSeeText('Private reel')->assertDontSeeText('Ginger Clay · Video Studio');
    $page = $this->withSession(['marketplace_identity' => $owner->id])->get($url.'?market='.$this->bridge->id)
        ->assertOk()->assertSeeText('Watch Potter demo')->assertDontSeeText('Watch Baked bread')->assertSeeText('Reset to TR')
        ->assertSeeText('Ginger Clay · Video Studio');
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
});
