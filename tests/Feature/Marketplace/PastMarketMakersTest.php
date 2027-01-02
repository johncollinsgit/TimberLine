<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\CoordinatorAccess;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-01 18:00 UTC'));
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.profile' => 'markets', 'marketplace.enabled' => true, 'marketplace.basket_design_preview' => true,
        'marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$this->staff->id],
        'marketplace.google_maps.key' => null]);
    Http::preventStrayRequests();
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    if (! getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withoutVite();
    }
    $this->date = function (string $key) {
        $file = Str::startsWith($key, ['trfm:', 'asana:']) ? 'modern-forestry-2026' : 'southeast-2027-spring';
        $source = collect(File::json(resource_path('data/marketplace/'.$file.'.json'))['events'])->firstWhere('source_key', $key);
        $event = Market::create([
            ...Arr::only($source, ['name', 'address', 'kind', 'timezone', 'description']),
            'slug' => Str::slug($key), 'status' => 'published', 'created_by' => $this->staff->id,
            'starts_at' => Carbon::parse($source['starts_at'], $source['timezone'])->utc(),
            'ends_at' => Carbon::parse($source['ends_at'], $source['timezone'])->utc(),
        ]);
        MarketSource::create([
            ...Arr::only($source, ['source_key', 'source_url', 'verified_on', 'latitude', 'longitude', 'venue_slug']),
            'market_id' => $event->id, 'content_hash' => hash('sha256', json_encode($source)),
        ]);

        return $event;
    };
    $this->capture = function (string $name, $response) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
            File::put(storage_path('framework/testing/basket-review/'.$name.'.html'), $response->getContent());
        }
    };
    $this->shop = Maker::create(['slug' => 'modern-forestry-nmeiji', 'name' => 'Modern Forestry', 'status' => 'approved', 'city' => 'Test', 'story' => 'Test']);
});

it('separates past program entries from the current lineup and keeps the directory on the marketplace', function () {
    app(TravelersRest::class)->seed($this->staff);
    $event = ($this->date)('trfm:winter-2027-january');
    $next = ($this->date)('trfm:winter-2027-february');
    $dixon = Maker::where('slug', 'tr-c-h-dixon-pottery')->sole();
    $entry = app(TravelersRest::class)->entries()->where('subject_id', $dixon->id)->sole();
    $entry->update(['payload' => [...$entry->payload, 'url' => 'https://outside.example.org', 'email' => 'hidden@example.org']]);
    $url = route('marketplace.public.markets.show', $event->slug);
    $page = $this->get($url)->assertOk()->assertSee('Find a past maker')->assertSee('Lineup pending')
        ->assertSee('Wheel-thrown pottery')->assertSee('Booth 30')->assertSee('2026-03-14')
        ->assertSee(route('marketplace.public.tr.claim', $dixon->id))->assertSee(route('marketplace.public.maker', $this->shop->slug))
        ->assertDontSee(route('marketplace.public.maker', $dixon->slug))->assertSee($next->slug)
        ->assertDontSee('outside.example.org')->assertDontSee('hidden@example.org')->assertDontSee('asana.com')
        ->assertDontSee('Shop this market')->assertDontSee('Find a booth')->assertDontSee('2026-01-10')
        ->assertDontSee('Christmas market vendor lineup');
    expect($page->viewData('roster'))->toBeEmpty()
        ->and($page->viewData('history')['rows']['maker-'.$this->shop->id]['days']['2026-03-14'])->toBe(['30'])
        ->and($page->viewData('history')['dates'])->toHaveCount(29);
    ($this->capture)('winter', $page);
    $guide = $this->get(route('marketplace.public.markets.venue', TravelersRest::VENUE))->assertOk()
        ->assertSee('Find a past maker')->assertSee('Wheel-thrown pottery')->assertDontSee('outside.example.org');
    ($this->capture)('venue', $guide);
    $host = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $event->id, 'requested_name' => $event->name, 'status' => 'approved']);
    $this->get($url)->assertOk()->assertViewIs('marketplace.tr.directory')->assertSee('Find a past maker')->assertSee('Wheel-thrown pottery');
    $entry->update(['status' => 'withdrawn']);
    $this->get($url)->assertOk()->assertDontSee('Wheel-thrown pottery')->assertDontSee('c-h-dixon-pottery.webp');
    Http::assertNothingSent();
});

it('keeps each reviewed booth on its own date and suppresses withdrawn references and unrelated markets', function () {
    app(TravelersRest::class)->seed($this->staff);
    $event = ($this->date)('frosty-farmer:2027-01-02');
    $url = route('marketplace.public.markets.show', $event->slug);
    $other = ($this->date)('frosty-farmer:2027-01-09');
    $page = $this->get($url)->assertOk()->assertSee('Find a past maker')->assertSee('Booths 61, 62')
        ->assertSee('Soy candles')->assertSee($other->slug)->assertDontSee('2026-01-31')->assertDontSee('Wheel-thrown pottery')
        ->assertDontSee('Shop this market')->assertDontSee('Find a booth');
    ($this->capture)('frost', $page);
    $history = $page->viewData('history');
    $days = $history['rows']['maker-'.$this->shop->id]['days'];
    expect($history['rows'])->toHaveCount(49)->and($history['dates'])->toHaveCount(6)
        ->and($history['selected'])->toBeNull()
        ->and($days['2026-03-21'])->toBe(['57'])->and($days['2026-04-18'])->toBe(['77']);
    $previous = ($this->date)('asana:1211346119180329');
    $this->get(route('marketplace.public.markets.show', $previous->slug))->assertOk()
        ->assertSee('value="2026-04-18" selected', false)->assertDontSee('Attend this market');
    $this->shop->update(['status' => 'suspended']);
    $this->get($url)->assertOk()->assertDontSee('Modern Forestry')->assertDontSee('modern-forestry.webp');
    $event->source->update(['source_url' => 'https://unrelated.example.org']);
    $this->get($url)->assertOk()->assertDontSee('Find a past maker')->assertDontSee('The Pickle Jar')->assertDontSee($other->slug);
    $plain = ($this->date)('fretwell:2027-01-02');
    ($this->date)('fretwell:2027-02-06');
    ($this->capture)('plain', $this->get(route('marketplace.public.markets.show', $plain->slug))->assertOk()
        ->assertSee('More dates')->assertDontSee('Find a past maker')->assertDontSee('The Pickle Jar'));
});

it('requires an explicit series with approved past participation and excludes hidden or cancelled dates', function () {
    $event = ($this->date)('fretwell:2027-01-02');
    $url = route('marketplace.public.markets.show', $event->slug);
    $link = function ($date, $series) {
        Operation::create(['kind' => CoordinatorAccess::DATE, 'uuid' => CoordinatorAccess::key('date/'.$date->id),
            'status' => 'active', 'subject_id' => $series, 'payload' => ['market' => $date->id]]);
    };
    $link($event, 32);
    foreach (['published', 'draft', 'unapproved', 'other', 'cancelled', 'expired', 'upcoming', 'replaced'] as $state) {
        $date = $event->replicate()->fill(['slug' => 'date-'.$state,
            'starts_at' => now()->subWeek(), 'ends_at' => now()->subDays(6),
            'status' => $state === 'draft' ? 'draft' : 'published']);
        $date->save();
        $link($date, $state === 'other' ? 33 : 32);
        $maker = $this->shop->replicate()->fill(['name' => 'Studio '.$state, 'slug' => 'maker-'.$state]);
        $maker->save();
        $date->makers()->attach($maker, ['status' => $state === 'unapproved' ? 'pending' : 'approved', 'booth' => 'private booth', 'notes' => 'private notes']);
        if ($state === 'replaced') {
            $date->update(['superseded_by_market_id' => $event->id]);
        }
        if (in_array($state, ['cancelled', 'expired', 'upcoming'])) {
            $date->update(['starts_at' => now()->addHours(1), 'ends_at' => now()->addHours($state === 'upcoming' ? 6 : 2)]);
            if ($state !== 'upcoming') {
                app(MarketNotices::class)->save('market:'.$date->id, $date->id, [
                    'notice_type' => 'cancelled', 'notice_text' => 'Cancelled', 'notice_keep_closed' => $state === 'cancelled',
                ], false);
            }
        }
    }
    $this->travel(3)->hours();
    $page = $this->get($url)->assertOk()->assertSee('Studio published')->assertDontSee('private booth')->assertDontSee('private notes');
    expect(array_column($page->viewData('history')['rows'], 'name'))->toBe(['Studio published']);
});
