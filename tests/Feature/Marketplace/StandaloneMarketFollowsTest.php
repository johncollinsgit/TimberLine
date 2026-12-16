<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Services\Marketplace\MarketFollows;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Mail::fake();
    $this->site = 'https://marketsandmakers.test';
    $this->shopper = Identity::create(['email' => 'local@example.test', 'active' => true]);
    $this->organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->event = Market::create(['name' => 'Rose Garden Fair', 'slug' => 'rose-garden-fair', 'status' => 'published',
        'address' => '1 Garden Way', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(4), 'created_by' => 1]);
    $this->claim = MarketOrganizer::create(['market_id' => $this->event->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->event->name, 'status' => 'approved']);
    $this->key = 'market-'.$this->event->id;
    $this->eventUrl = $this->site.'/markets/'.$this->event->slug;
    $this->follow = $this->site.'/markets/venues/'.$this->key.'/follow';
    $this->follows = app(MarketFollows::class);
});

it('returns a guest to the claimed event on sign-in and only follows on explicit confirmation', function () {
    $this->post($this->follow, ['following' => '1'])->assertRedirect($this->site.'/account?role=customer')
        ->assertSessionHas('mm_follow_venue.slug', $this->key);
    $this->post($this->site.'/account/link', ['entry' => 'signin', 'role' => 'customer', 'email' => $this->shopper->email])->assertRedirect();
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($this->eventUrl)->assertSessionMissing('mm_follow_venue');
    expect($this->follows->venues($this->shopper))->toBe([]);

    $this->postJson($this->follow, ['following' => 'yes'])->assertUnprocessable();
    foreach ([1, 2] as $attempt) {
        $this->post($this->follow, ['following' => 1, 'identity_id' => $this->organizer->id, 'url' => 'https://invalid.test'])
            ->assertRedirect($this->eventUrl);
    }
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    expect($this->follows->venues($this->shopper))->toBe([$this->key])
        ->and($this->follows->following($this->organizer, $this->key))->toBeFalse();
    $this->follows->set($this->shopper, TravelersRest::VENUE, true);
    $this->get($this->site.'/account')->assertOk()->assertSee('Following (2)')->assertSee($this->site.'/Tr')
        ->assertSeeText($this->event->name)->assertSee($this->eventUrl);
    $this->post($this->follow, ['following' => 0])->assertRedirect($this->eventUrl);
    expect($this->follows->venues($this->shopper))->toBe([TravelersRest::VENUE]);
});

it('excludes stale, inaccessible or configured dates from individual follow links', function () {
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($this->follow, ['following' => 1])->assertRedirect();
    $this->claim->update(['status' => 'revoked']);
    $this->post($this->follow, ['following' => 1])->assertNotFound();
    $this->get($this->site.'/account')->assertOk()->assertDontSeeText($this->event->name);
    $this->claim->update(['status' => 'approved']);
    $this->organizer->update(['active' => false]);
    $this->post($this->follow, ['following' => 1])->assertNotFound();
    $this->organizer->update(['active' => true]);
    $this->event->update(['status' => 'draft']);
    $this->post($this->follow, ['following' => 1])->assertNotFound();
    $this->event->update(['status' => 'published', 'superseded_by_market_id' => $this->event->id + 1]);
    $this->post($this->follow, ['following' => 1])->assertNotFound();
    $this->event->update(['superseded_by_market_id' => null]);
    MarketSource::create(['market_id' => $this->event->id, 'source_key' => 'market:rose', 'source_url' => 'https://example.test',
        'verified_on' => now()->toDateString(), 'venue_slug' => TravelersRest::VENUE, 'content_hash' => hash('sha256', 'fixture')]);
    $this->post($this->follow, ['following' => 1])->assertNotFound();
    expect($this->follows->following($this->shopper, $this->key))->toBeFalse()
        ->and($this->follows->venues($this->shopper))->toBe([]);
});

it('discards the follow destination if a market is cancelled during sign-in', function () {
    $this->post($this->follow, ['following' => 1])->assertRedirect();
    $this->post($this->site.'/account/link', ['entry' => 'signin', 'role' => 'customer', 'email' => $this->shopper->email])->assertRedirect();
    $this->event->update(['status' => 'cancelled']);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect('/account')->assertSessionMissing('mm_follow_venue');
    $this->assertDatabaseCount('marketplace_operations', 0);
});
