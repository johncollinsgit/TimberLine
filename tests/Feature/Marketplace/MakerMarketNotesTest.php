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
    $this->directory = route('marketplace.public.plus.directory', $this->shop->id);
    $this->edition = \Tests\Support\MarketplaceDirectory::seed($this->shop->id);
    $this->access = fn () => DB::table('maker_plus_trials')->insert([
        'maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDay(),
    ]);
    $this->tips = fn ($event) => [
        'attended' => 'yes', 'tips' => ['carry', 'quiet', 'staff'], 'edition' => app(MakerMarketNotes::class)->edition($event),
    ];
});

it('gates directory reviews and resolves external application details from a reviewed date only', function () {
    config(['marketplace.applications' => true]);
    $desk = route('marketplace.public.assistant.index', $this->shop->id);
    $apply = $desk.'?guide=saluda-arts&day=2027-05-15';
    $this->get($this->directory)->assertRedirect($this->workspace)->assertDontSee('Saluda Arts Festival');
    ($this->access)();
    $this->get($this->workspace)->assertOk()->assertSee($this->directory);
    $page = $this->get($this->directory)->assertOk()->assertSee('Saluda Arts Festival')->assertSee($apply)
        ->assertSee('Note from John')->assertSee('$100 for 10 × 10')->assertDontSee('app.asana.com');
    expect($page->getContent())->not->toMatch('~(?:facebook\.com/groups|docs\.google\.com/spreadsheets|(?:vendor|maker)s?\s+(?:talk|chat)\b)~i');
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->get($apply.'&url=https://unrelated.test&name=Wrong')->assertOk()
        ->assertSee('Application wizard')->assertSee('Beta')->assertSee('Review event details')
        ->assertSee('value="Saluda Arts Festival"', false)->assertSee('value="2027-05-15"', false)
        ->assertSee('value="2027-02-15"', false)->assertSee('https://www.eventeny.com/events/vendor/?id=52364')
        ->assertDontSee('unrelated.test')->assertDontSee('Note from John');
    foreach (['saluda-arts&day=2027-05-16', 'frosty-farmer&day=2027-01-09', 'swamp-holiday&day=2026-12-12'] as $invalid) {
        $this->get($desk.'?guide='.$invalid)->assertNotFound();
    }
    $this->get($desk.'?guide[]=bad&day=2027-05-15')->assertNotFound();
    expect(\App\Models\Marketplace\MarketDraft::count())->toBe(0);
    config(['marketplace.applications' => false]);
    $this->get($this->directory)->assertOk()->assertDontSee('guide=saluda-arts');
    $this->travel(1)->day();
    $this->getJson($this->directory)->assertRedirect($this->workspace)->assertDontSee('Note from John');
    $this->withSession(['marketplace_identity' => null])->get($this->directory)->assertForbidden();
});

it('opens the existing assistant with a private draft and leaves final submission with the owner', function () {
    ($this->access)();
    config(['marketplace.applications' => true]);
    $desk = route('marketplace.public.assistant.index', $this->shop->id);
    $guide = $this->get($desk.'?guide=saluda-arts&day=2027-05-15')->assertOk()->viewData('guide');
    $this->post($desk, ['name' => $guide['name'], 'url' => $guide['url'],
        'event_date' => $guide['day'], 'deadline' => $guide['deadline']])->assertRedirect();
    $draft = \App\Models\Marketplace\MarketDraft::forOwner($this->shop->id, $this->owner->id)->sole();
    expect($draft->submitted_at)->toBeNull()
        ->and($draft->details['answers']['name'])->toBe($this->shop->name)
        ->and($draft->details['event_date'])->toBe('2027-05-15')
        ->and($draft->details)->not->toHaveKeys(['review', 'net', 'voices']);
    Http::assertNothingSent();
});

it('restricts even paying or invited Plus owners to their own active directory edition', function () {
    ($this->access)();
    config(['marketplace.applications' => true]);
    $this->edition->update(['status' => 'paused']);
    $this->get($this->directory)->assertNotFound();
    $this->get($this->workspace)->assertOk()->assertDontSee($this->directory);
    $this->putJson($this->directory.'/saluda-arts', ['saved' => true, 'day' => '2027-05-15'])->assertNotFound();
    $this->putJson($this->directory.'/art-greene/rating', ['rating' => 3, 'attended' => 1])->assertNotFound();
    $desk = route('marketplace.public.assistant.index', $this->shop->id);
    $this->get($desk.'?guide=saluda-arts&day=2027-05-15')->assertNotFound();
    $this->get($desk)->assertOk();
    $this->edition->update(['status' => 'active', 'subject_id' => $this->shop->id + 1]);
    $this->get($this->directory)->assertNotFound();
});

it('allows planning estimates without turning them into published, booked or application dates', function () {
    ($this->access)();
    config(['marketplace.applications' => true]);
    $shows = $this->get($this->directory)->assertOk()->viewData('shows');
    $first = collect($shows['tr-saturdays']['dates'])->firstWhere('start', '2027-05-01');
    expect($first['tentative'])->toBeTrue()->and($first['estimate'])->toBeString()
        ->and($first['apply'])->toBeNull()->and($first['setup'])->toBeNull()
        ->and($shows['tr-saturdays']['dates'][0]['tentative'])->toBeFalse()
        ->and($shows['trfm']['dates'][0]['tentative'])->toBeFalse();
    $url = $this->directory.'/tr-saturdays';
    $plan = ['saved' => true, 'day' => '2027-05-01'];
    $this->putJson($url, $plan)->assertOk();
    $this->putJson($url, $plan + ['list' => 'going'])->assertNotFound();
    $this->get(route('marketplace.public.assistant.index', $this->shop->id).'?guide=tr-saturdays&day=2027-05-01')->assertNotFound();
    expect($this->get($this->directory)->viewData('favorites'))->toBe(['tr-saturdays' => ['2027-05-01']]);
    expect(Market::count())->toBe(0);
});

it('keeps directory favorites private per shop and owner, independent of applications and plans', function () {
    $url = $this->directory.'/saluda-arts';
    $this->putJson($url, ['saved' => true, 'day' => '2027-05-15'])->assertForbidden();
    ($this->access)();
    $this->putJson($this->directory.'/unknown', ['saved' => true, 'day' => '2027-05-15'])->assertNotFound();
    $this->putJson($url, [])->assertUnprocessable();
    $this->shop->update(['private_details' => ['other' => 'preserve']]);
    $this->putJson($url, ['saved' => true, 'day' => '2027-05-15'])->assertExactJson(['saved' => true]);
    $this->putJson($url, ['saved' => true, 'day' => '2027-05-15'])->assertExactJson(['saved' => true]);
    expect($this->get($this->directory)->viewData('favorites'))->toBe(['saluda-arts' => ['2027-05-15']]);
    $second = Identity::create(['email' => 'second@fixture.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $second->id])->get($this->directory)->assertNotFound();
    $this->putJson($url, ['saved' => false, 'day' => '2027-05-15'])->assertNotFound();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $second->id, 'role' => 'owner', 'active' => true]);
    expect($this->get($this->directory)->viewData('favorites'))->toBe([]);
    $this->putJson($url, ['saved' => false, 'day' => '2027-05-15'])->assertOk();
    expect($this->shop->fresh()->private_details)->toMatchArray(['other' => 'preserve', 'event_directory' => [$this->owner->id => ['saluda-arts' => ['2027-05-15']]]]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->putJson($url, ['saved' => false, 'day' => '2027-05-15'])->assertOk();
    expect($this->get($this->directory)->viewData('favorites'))->toBe([]);
    $this->travel(1)->day();
    $this->putJson($url, ['saved' => true, 'day' => '2027-05-15'])->assertForbidden();
});

it('stores zero as a directory score, supports optional revenue bands and keeps reports private', function () {
    $url = $this->directory.'/art-greene/rating';
    $vote = ['attended' => 1, 'rating' => 0, 'gross' => '250'];
    $this->putJson($url, $vote)->assertForbidden();
    ($this->access)();
    $this->putJson($url, ['rating' => 5])->assertUnprocessable();
    $this->putJson($url, ['attended' => 1])->assertUnprocessable();
    $this->putJson($url, ['rating' => 6] + $vote)->assertUnprocessable();
    $this->putJson($url, ['gross' => '1234'] + $vote)->assertUnprocessable();
    $this->putJson($this->directory.'/other/rating', $vote)->assertNotFound();
    $this->putJson($url, $vote)->assertOk()->assertJsonPath('rating.average', 0)->assertJsonPath('rating.mine', 0)
        ->assertJsonPath('rating.count', 1)->assertJsonPath('rating.gross', null);
    $this->get($this->directory)->assertOk()->assertSee('0.0 / 5')->assertSee('Gross sales for this event')->assertSee('Est. $800–$1,400');
    $this->putJson($url, ['rating' => 5] + $vote)->assertOk()->assertJsonPath('rating.count', 1);
    $this->putJson($url, ['attended' => 1, 'gross' => '500'])->assertOk()->assertJsonPath('rating.average', null);
    foreach ([1, 2] as $other) {
        $owner = Identity::create(['email' => 'rater'.$other.'@fixture.test', 'active' => true]);
        $shop = Maker::create(['name' => 'Other '.$other, 'slug' => 'other-'.$other, 'story' => 'Paper crafts', 'city' => 'Easley', 'status' => 'approved']);
        Membership::create(['maker_id' => $shop->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
        app(\App\Services\Marketplace\MakerDirectoryRatings::class)->save($shop, $owner, 'art-greene', $other, '15000');
    }
    $this->putJson($url, $vote)->assertOk()->assertJsonPath('rating.average', 1)->assertJsonPath('rating.gross', '$250–$15,000+')
        ->assertDontSee('Other 1')->assertDontSee('author');
    $owner->update(['active' => false]);
    $this->putJson($url, ['intent' => 'remove'])->assertOk()->assertJsonPath('rating.count', 1)
        ->assertJsonPath('rating.gross', null)->assertJsonPath('rating.mine', null);
});

it('keeps closed calls out of the assistant and gives makers the last usable filing date', function () {
    ($this->access)();
    config(['marketplace.applications' => true]);
    $desk = route('marketplace.public.assistant.index', $this->shop->id);
    $shows = $this->get($this->directory)->assertOk()->assertSee('Opens Feb 1')
        ->assertSee('Apply by Feb 27')->viewData('shows');
    foreach (['azalea-street-fair', 'coon-dog', 'indie-craft', 'grand-bohemian', 'seneca-spring', 'td-saturday'] as $key) {
        $date = $shows[$key]['dates'][0];
        expect($date['apply'])->toBeNull();
        $this->get($desk.'?guide='.$key.'&day='.$date['start'])->assertNotFound();
    }
    expect($shows['sorghum']['dates'])->toHaveCount(1)
        ->and($shows['sorghum']['dates'][0]['start'])->toBe('2026-10-17')
        ->and($shows['butternut-creek']['deadline'])->toBe('2027-02-28')
        ->and($shows['td-saturday'])->not->toHaveKey('net')
        ->and($shows['indie-craft'])->not->toHaveKey('net');
    $this->get($desk.'?guide=butternut-creek&day=2027-07-17')->assertOk()
        ->assertSee('value="2027-02-28"', false)->assertDontSee('value="2027-03-01"', false);
});

it('keeps self-reported plans private, separate from saved events and the public calendar', function () {
    ($this->access)();
    $url = $this->directory.'/art-greene';
    $day = '2027-09-04';
    $plan = ['list' => 'going', 'day' => $day, 'saved' => true];
    $this->putJson($url, $plan)->assertOk();
    $page = $this->get($this->directory)->assertOk();
    expect($page->viewData('going'))->toBe(['art-greene' => [$day]]);
    expect($page->viewData('favorites'))->toBe([]);
    $this->putJson($url, ['day' => $day, 'saved' => true])->assertOk();
    $this->putJson($url, ['saved' => false] + $plan)->assertOk();
    $page = $this->get($this->directory)->assertOk();
    expect($page->viewData('going'))->toBe([]);
    expect($page->viewData('favorites'))->toBe(['art-greene' => [$day]]);
    $this->putJson($url, ['day' => '2027-09-03'] + $plan)->assertNotFound();
    $this->putJson($url, ['list' => 'public'] + $plan)->assertUnprocessable();
});

it('saves directory weekends separately and covers every event with trip and photo information', function () {
    ($this->access)();
    $url = $this->directory.'/art-greene';
    $this->putJson($url, ['saved' => true, 'day' => '2027-05-30'])->assertNotFound();
    foreach (['2027-05-29', '2027-07-03'] as $day) {
        $this->putJson($url, ['saved' => true, 'day' => $day])->assertOk();
    }
    $page = $this->get($this->directory)->assertOk();
    expect($page->viewData('favorites')['art-greene'])->toBe(['2027-05-29', '2027-07-03']);
    foreach ($page->viewData('shows') as $key => $show) {
        expect($show['trip']['miles'])->toBeGreaterThan(0);
        expect($show['address'])->not->toBe($show['place'])
            ->and($show['venueSource'])->toStartWith('https://');
        if ($key === 'seneca-fall') {
            expect($show['point'])->toBeNull()->and($show['locationKind'])->toBe('pending')
                ->and($show['dates'][0]['apply'])->toBeNull();
        } else {
            expect($show['point'])->toHaveCount(2)
                ->and($show['point'][0])->toBeBetween(26, 40)
                ->and($show['point'][1])->toBeBetween(-90, -75);
        }
        if (isset($show['net'])) {
            expect(array_keys($show['net']))->toBe(['unit', 'range']);
        }
        expect(file_exists(public_path(parse_url($show['photo']['src'], PHP_URL_PATH))))->toBeTrue();
        if (isset($show['booth'])) {
            expect($show['fee'])->toContain('$'.number_format(head($show['booth'])));
        }
    }
    $this->putJson($url, ['saved' => false, 'day' => '2027-05-29'])->assertOk();
    expect($this->get($this->directory)->viewData('favorites')['art-greene'])->toBe(['2027-07-03']);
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
