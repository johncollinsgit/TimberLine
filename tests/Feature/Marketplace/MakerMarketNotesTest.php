<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\CoordinatorAccess;
use App\Services\Marketplace\MakerMarketNotes;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2027, 1, 3)->setTime(15, 0));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.checkout_enabled' => false,
        'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'marketsandmakers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $owner = Identity::create(['email' => 'owner@fixture.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Cedar Prints', 'slug' => 'cedar-prints', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Linocuts']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $this->finder = route('marketplace.public.maker.dashboard', ['id' => $this->shop->id, 'tab' => 'markets']);
    $staff = User::factory()->create();
    $organizer = Identity::create(['email' => 'organizer@fixture.test', 'active' => true]);
    $this->event = fn (int $day, array $changes = []) => Market::create([
        'name' => 'River Fair '.$day, 'slug' => 'river-fair-'.$day, 'status' => 'published',
        'address' => '12 River Lane, Easley', 'created_by' => $staff->id, 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays($day), 'ends_at' => now()->addDays($day)->addHours(4), ...$changes,
    ]);
    $this->staff = $staff;
    $this->owner = $owner;
    $this->url = route('marketplace.public.plus.notes', $this->shop->id);
    $this->workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->access = fn () => DB::table('maker_plus_trials')->insert([
        'maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDay(),
    ]);
    $this->tips = fn ($event) => [
        'attended' => 'yes', 'tips' => ['carry', 'quiet', 'staff'], 'edition' => app(MakerMarketNotes::class)->edition($event),
    ];
});

it('keeps private event content out of the public calendar, the free dashboard, JSON requests and expired sessions', function () {
    $quote = 'We should apply for this event next year.';
    config(['marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    $this->artisan('marketplace:import-market-events', ['--apply' => true, '--operator' => $this->staff->id,
        '--file' => resource_path('data/marketplace/southeast-2027-spring.json')])->assertSuccessful();
    config(['marketplace.checkout_provider' => 'everbranch']);
    $event = Market::where('name', 'Anderson Soirée')->sole();
    $link = $this->url.'?event='.$event->id;
    $this->get(route('marketplace.public.markets.show', $event->slug))->assertOk()->assertDontSee($quote);
    $this->get($this->finder)->assertOk()->assertSee('What makers say')->assertDontSee($quote)->assertDontSee('data-market-notes');
    $this->get($this->url)->assertRedirect($this->workspace)->assertDontSee($quote);
    $this->getJson($link)->assertRedirect($this->workspace)->assertDontSee($quote);
    ($this->access)();
    $this->get($this->finder)->assertOk()->assertSee($link)->assertDontSee($quote);
    $library = $this->get($this->url)->assertOk()->assertSee('Modern Forestry')->assertSee('Selected highlight')
        ->assertSee('The event was well organized and volunteers were helpful.')->assertSee('Sep 2026')
        ->assertDontSee('asana:')->assertDontSee('app.asana.com')->assertDontSee('owner@fixture.test');
    expect($library->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->get($link, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('data-event-notes')
        ->assertSee($quote)->assertSee('Apr 2026')->assertDontSee('Frosty Farmer');
    $this->get($this->url.'?event='.Market::where('name', 'Pendleton Spring Jubilee')->firstOrFail()->id)->assertNotFound();
    $this->get($this->url.'?event='.($this->event)(12, ['name' => $event->name, 'address' => $event->address])->id)->assertNotFound();
    $event->update(['address' => 'Other location']);
    $this->get($link)->assertNotFound();
    $this->travel(1)->day();
    $this->get($link, ['X-Requested-With' => 'XMLHttpRequest'])->assertRedirect($this->workspace)->assertDontSee($quote);
    $this->get($this->url)->assertRedirect($this->workspace)->assertDontSee($quote);
});

it('requires an active owner of the selected approved shop even with a paid link', function () {
    ($this->access)();
    $this->get($this->url)->assertOk();
    $this->get(route('marketplace.public.plus.notes', 1234567))->assertNotFound();
    $this->shop->memberships()->update(['role' => 'staff']);
    $this->get($this->url)->assertNotFound();
    $this->get($this->url.'/mine')->assertNotFound();
    $this->shop->memberships()->update(['role' => 'owner', 'active' => false]);
    $this->get($this->url)->assertNotFound();
    $this->withSession(['marketplace_identity' => null])->get($this->url)->assertForbidden();
});

it('allows a past vendor to contribute without Plus and keeps it tied to an explicit series and current roster', function () {
    $past = ($this->event)(-2);
    $next = ($this->event)(4);
    $writer = Identity::create(['email' => 'bees@example.test', 'active' => true]);
    $honey = Maker::create(['name' => 'Busy Bees', 'slug' => 'bees', 'city' => 'Easley', 'story' => 'Honey', 'status' => 'approved']);
    Membership::create(['identity_id' => $writer->id, 'active' => true, 'role' => 'owner', 'maker_id' => $honey->id]);
    $past->makers()->attach($honey, ['status' => 'approved']);
    $data = ($this->tips)($past);
    $writerUrl = route('marketplace.public.plus.notes', $honey->id);
    $action = $writerUrl.'/'.$past->id;
    $this->withSession(['marketplace_identity' => $writer->id])->get($writerUrl.'/mine')->assertOk()->assertSee($past->name);
    $this->post($action, $data)->assertRedirect();
    $this->post($action, $data)->assertRedirect();
    $this->assertDatabaseCount('maker_market_notes', 1);
    $this->get($writerUrl)->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])->delete($action)->assertNotFound();
    ($this->access)();
    $this->get($this->url)->assertOk()->assertSee('Busy Bees')->assertSee('Light foot traffic')->assertDontSee($writer->email);
    $this->get($this->url.'?event='.$next->id)->assertNotFound();
    foreach ([$past, $next] as $date) {
        Operation::create(['uuid' => CoordinatorAccess::key('date/'.$date->id), 'kind' => CoordinatorAccess::DATE, 'status' => 'active',
            'subject_id' => 777, 'payload' => ['market' => $date->id]]);
    }
    $this->get($this->url.'?event='.$next->id)->assertOk()->assertSee('Busy Bees')->assertSee('Long carry from parking');
    $past->makers()->updateExistingPivot($honey->id, ['status' => 'withdrawn']);
    $this->get($this->url)->assertOk()->assertDontSee('Busy Bees');
    $this->withSession(['marketplace_identity' => $writer->id])->delete($action)->assertRedirect();
    $this->assertDatabaseCount('maker_market_notes', 0);
});

it('rejects an invite, future date, organizer, stale edition and unapproved fields', function () {
    $date = ($this->event)(-1);
    $action = $this->url.'/'.$date->id;
    $data = ($this->tips)($date);
    $this->post($action, $data)->assertForbidden();
    $date->makers()->attach($this->shop, ['status' => 'invited']);
    $this->post($action, $data)->assertForbidden();
    $date->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->postJson($action, ['attended' => 'no'] + $data)->assertUnprocessable();
    $this->postJson($action, ['tips' => ['private details']] + $data)->assertUnprocessable();
    $this->postJson($action, ['tips' => ['quiet', 'steady']] + $data)->assertUnprocessable();
    $date->update(['address' => 'Changed']);
    $this->post($action, $data)->assertConflict();
    MarketOrganizer::create(['identity_id' => $this->owner->id, 'market_id' => $date->id,
        'status' => 'approved', 'requested_name' => $date->name, 'reviewed_by' => $this->staff->id]);
    $this->post($action, ($this->tips)($date))->assertForbidden();
    $future = ($this->event)(3);
    $future->makers()->attach($this->shop, ['status' => 'approved']);
    $this->post($this->url.'/'.$future->id, ($this->tips)($future))->assertForbidden();
    $this->assertDatabaseCount('maker_market_notes', 0);
});

it('ships only attributed highlights with event dates and no private or financial details', function () {
    $notes = json_decode(file_get_contents(resource_path('data/marketplace/maker-highlights.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($notes)->not->toBeEmpty();
    foreach ($notes as $note) {
        expect(array_diff(array_keys($note), ['event', 'place', 'month', 'quote', 'series']))->toBeEmpty();
        expect($note['month'])->toMatch('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D');
        expect($note['quote'])->not->toMatch('/[$%@0-9]|https?:|asana|sales?|fees?|paid|money|price|cost|income|revenue|profit|receipt|dollars?|gross|commission|deposit|refund/i');
    }
});
