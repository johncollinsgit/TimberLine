<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-07 12:00:00 UTC'));
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->base = 'https://marketsandmakers.test';
    $this->apply = ['--apply' => true, '--operator' => $this->staff->id];
});

test('markets start near the Upstate while name search and map bounds reach other regions', function (): void {
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $local = Market::where('name', 'Very Merry Christmas Market')->sole();
    $florida = Market::where('name', 'Florida Strawberry Festival')->orderBy('id')->firstOrFail();

    $this->get($this->base.'/markets')->assertOk()->assertSee($local->slug)->assertDontSee($florida->slug);
    $this->get($this->base.'/markets?q=Florida')->assertOk()->assertSee($florida->slug);
    $this->get($this->base.'/markets?south=27.9&north=28.2&west=-82.3&east=-82.0')->assertOk()->assertSee($florida->slug);
    $this->get($this->base.'/markets?area=all')->assertOk()->assertSee($florida->slug);
});

test('market feed shows authored market posts instead of synthetic event announcements', function (): void {
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $local = Market::where('name', 'Very Merry Christmas Market')->sole();
    $florida = Market::where('name', 'Florida Strawberry Festival')->orderBy('id')->firstOrFail();
    $identity = Identity::create(['email' => 'market-host@example.test', 'active' => true]);
    foreach ([[$local, 'Meet our local growers'], [$florida, 'Florida opening day']] as [$market, $body]) {
        CommunityEntry::create(['identity_id' => $identity->id, 'request_key' => (string) \Illuminate\Support\Str::uuid(),
            'actor_kind' => 'market', 'market_id' => $market->id, 'public_name' => $market->name,
            'body' => $body, 'status' => 'published', 'published_at' => now()]);
    }

    $this->get($this->base.'/market-feed')->assertOk()->assertSeeText('Meet our local growers')
        ->assertDontSeeText('Florida opening day')->assertDontSeeText('Market listing');
    $this->get($this->base.'/market-feed?area=all')->assertOk()->assertSeeText('Florida opening day');
    $this->get($this->base.'/market-feed?q=Florida')->assertOk()->assertSeeText('Florida opening day');
});

test('verified dates have stable links, real geographic filters and approved lineups', function (): void {
    $command = 'marketplace:import-market-events';
    $this->artisan($command)->assertSuccessful();
    expect(Market::count())->toBe(0);
    $this->artisan($command, ['--apply' => true])->assertFailed();
    $this->artisan($command, $this->apply)->assertSuccessful();
    $dates = MarketSource::where('venue_slug', 'travelers-rest-farmers-market')->pluck('market_id');
    expect($dates->count())->toBeGreaterThanOrEqual(4);
    $event = Market::where('name', 'Very Merry Christmas Market')->sole();
    $url = $this->base.'/markets/'.$event->slug;
    $this->artisan($command, $this->apply)->assertSuccessful();
    expect(Market::where('name', 'Very Merry Christmas Market')->sole()->id)->toBe($event->id);
    $this->assertDatabaseCount('marketplace_market_makers', 0);
    $this->assertDatabaseCount('marketplace_audits', MarketSource::count());
    $maker = Maker::create(['name' => 'Fictional ceramicist', 'slug' => 'fictional-ceramicist', 'city' => 'Easley', 'story' => 'Local pots', 'status' => 'approved']);
    $pending = Maker::create(['name' => 'Unannounced vendor', 'slug' => 'unannounced', 'city' => 'Easley', 'story' => 'Art', 'status' => 'approved']);
    $event->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'A2', 'notes' => 'Staff-only terms']);
    $event->makers()->attach($pending->id, ['status' => 'invited']);
    $this->get($this->base.'/markets?south=34.8&north=35&west=-82.5&east=-82.4')->assertOk()->assertSee($url)->assertSee('data-lat=', false);
    $this->get($this->base.'/markets?south=37&north=37.2&west=-90&east=-89')->assertOk()->assertDontSeeText($event->name);
    $this->get($url)->assertOk()->assertSeeText('Saturday, December 12, 2026')->assertSeeText('4:00 pm EST')
        ->assertSeeText($maker->name)->assertSeeText('Booth A2')->assertDontSeeText($pending->name)->assertDontSee('Staff-only terms')
        ->assertSee($event->source->source_url)->assertDontSee($event->source->source_key);
    $this->get($this->base.'/makers/'.$maker->slug)->assertOk()->assertSee($url);
    $this->get($this->base.'/markets/venues/travelers-rest-farmers-market')->assertOk()->assertSee($url)->assertSee('travelersrestfarmersmarket.com/events');
    $event->update(['status' => 'draft']);
    $this->get($url)->assertNotFound();
    $this->get($this->base.'/markets/venues/travelers-rest-farmers-market')->assertDontSeeText($event->name);
});

test('verified imports accept approved Asana extracts and preserve managed schedule changes and pickup holds', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'verified-market-');
    $params = [...$this->apply, '--file' => $file];
    $import = fn () => $this->artisan('marketplace:import-market-events', $params);
    $row = ['source_key' => 'asana:123456', 'source_url' => 'https://organizer.example.test/calendar',
        'verified_on' => '2026-12-06', 'name' => 'Fictional public show', 'kind' => 'show', 'address' => '12 Example Lane',
        'timezone' => 'America/New_York', 'starts_at' => '2027-02-06 09:00', 'ends_at' => '2027-02-06 14:00'];
    $write = fn ($entry) => file_put_contents($file, json_encode(['events' => [$entry]], JSON_THROW_ON_ERROR));
    try {
        $write([...$row, 'source_url' => 'https://app.asana.com/private-task']);
        $import()->assertFailed();
        $write([...$row, 'notes' => 'Private information']);
        $import()->assertFailed();
        $write($row);
        $import()->assertSuccessful();
        $event = Market::sole();
        expect($event->starts_at->toDateTimeString())->toBe('2027-02-06 14:00:00');
        $write([...$row, 'starts_at' => '2027-02-06 10:00']);
        $import()->assertSuccessful();
        expect($event->fresh()->starts_at->toDateTimeString())->toBe('2027-02-06 15:00:00');
        $write([...$row, 'verified_on' => '2026-12-04']);
        $import()->assertSuccessful();
        expect($event->fresh()->starts_at->toDateTimeString())->toBe('2027-02-06 15:00:00');
        $event->update(['pickup_location_id' => 23]);
        $write([...$row, 'starts_at' => '2027-02-06 11:00']);
        $import()->assertFailed();
        expect($event->fresh()->starts_at->toDateTimeString())->toBe('2027-02-06 15:00:00');
        $event->update(['pickup_location_id' => null, 'address' => 'Operator-corrected address']);
        $import()->assertFailed();
        expect($event->fresh()->address)->toBe('Operator-corrected address');
    } finally {
        unlink($file);
    }
});

test('only documented appearances attach to an approved maker and replay preserves a withdrawal', function (): void {
    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Easley', 'story' => 'Candle studio', 'status' => 'approved']);
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $pendleton = Market::where('name', 'Pendleton Christkindlmarkt')->orderBy('starts_at')->get();
    expect($pendleton)->toHaveCount(2);
    foreach ($pendleton as $date) {
        expect($date->makers()->sole()->pivot->booth)->toBe('13');
    }
    $christmas = Market::where('name', 'Very Merry Christmas Market')->sole();
    expect($christmas->makers()->sole()->pivot->booth)->toBeNull();
    expect(Market::where('name', 'Winter Pop-Up')->whereHas('makers')->count())->toBe(0);
    $christmas->makers()->updateExistingPivot($maker->id, ['status' => 'withdrawn']);
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    expect($christmas->makers()->sole()->pivot->status)->toBe('withdrawn');
});
