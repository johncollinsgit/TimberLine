<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\MarketNotices;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Http::fake();
    $this->travelTo(Carbon::parse('2026-12-26 16:00:00 UTC'));
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'marketsandmakers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->owner = Identity::create(['email' => 'studio@example.test', 'active' => true]);
    $this->organizer = Identity::create(['email' => 'event@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Creek Studio', 'slug' => 'creek-studio', 'city' => 'Easley', 'story' => 'Stoneware',
        'status' => 'approved', 'private_details' => ['bring_category' => 'Pottery', 'notes' => 'Keep me private']]);
    $this->membership = Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    DB::table('maker_plus_trials')->insert(['maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->preferences = route('marketplace.public.plus.planner.preferences', $this->shop->id);
    $this->track = fn ($market) => route('marketplace.public.plus.planner.track', [$this->shop->id, $market->id]);
    $this->calendar = fn ($market) => route('marketplace.public.plus.planner.calendar', [$this->shop->id, $market->id]);
    $this->planner = fn () => $this->get($this->workspace)->assertOk()->viewData('planner');
    $this->claim = fn ($market) => MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->call = function (string $slug, string $category = 'Pottery', ?array $pin = [34.83, -82.40]) {
        $market = Market::create(['name' => ucfirst($slug).' fair', 'slug' => $slug, 'created_by' => $this->staff->id, 'status' => 'published',
            'address' => 'Main Square', 'timezone' => 'America/New_York', 'starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addHours(4)]);
        ($this->claim)($market);
        MarketCall::create(['market_id' => $market->id, 'owner_id' => $this->organizer->id, 'mode' => 'hosted', 'revision' => 1,
            'details' => ['categories' => $category, 'fee' => '$45 per tent'], 'closes_at' => now()->addDays(15)]);
        if ($pin) {
            MarketSource::create(['market_id' => $market->id, 'source_key' => 'local:pin:'.$market->id, 'source_url' => 'https://marketsandmakers.test',
                'content_hash' => hash('sha256', $slug), 'verified_on' => today()->toDateString(), 'latitude' => $pin[0], 'longitude' => $pin[1]]);
        }

        return $market;
    };
    $this->reviewed = function (string $series) {
        $calendar = json_decode(file_get_contents(resource_path('data/marketplace/southeast-2027-spring.json')), true, flags: JSON_THROW_ON_ERROR);
        $record = collect($calendar['events'])->first(fn ($date) => str_starts_with($date['source_key'], $series.':'));
        $event = Market::create(['name' => $record['name'], 'slug' => $series, 'created_by' => $this->staff->id, 'status' => 'published',
            'address' => $record['address'], 'timezone' => $record['timezone'],
            'starts_at' => Carbon::parse($record['starts_at'], $record['timezone'])->utc(),
            'ends_at' => Carbon::parse($record['ends_at'], $record['timezone'])->utc()]);
        MarketSource::create(['market_id' => $event->id, 'source_key' => $record['source_key'], 'source_url' => $record['source_url'],
            'content_hash' => hash('sha256', $series), 'verified_on' => $record['verified_on'], 'latitude' => $record['latitude'], 'longitude' => $record['longitude']]);

        return $event;
    };
});

it('starts with relevant matches and privately remembers a radius and category without losing saved dates', function () {
    $art = ($this->call)('paint', 'Art');
    $far = ($this->call)('far', 'Pottery', [38.0, -79.0]);
    $near = ($this->call)('near');
    $unmapped = ($this->call)('unmapped', 'Pottery', null);
    $planner = ($this->planner)();
    expect($planner['matches']->first()['market']->id)->toBe($far->id);
    $this->post(($this->track)($far), ['stage' => 'saved', 'revision' => $planner['matches']->first()['revision']])
        ->assertRedirect($this->workspace.'?tool=tracker#opportunity-'.$far->id);
    $this->post($this->preferences, ['revision' => $planner['revision'], 'radius' => 25])->assertSessionHasErrors('zip');
    $this->post($this->preferences, ['revision' => $planner['revision'], 'zip' => '00000'])->assertSessionHasErrors('zip');
    $this->post($this->preferences, ['revision' => $planner['revision'], 'zip' => '29601', 'radius' => 25, 'category' => 'Pottery'])
        ->assertSessionHasNoErrors();
    $this->post($this->preferences, ['revision' => $planner['revision']])->assertSessionHasErrors('revision');
    $this->get($this->workspace.'?tool=tracker')->assertOk()->assertSee($far->name)->assertDontSee($near->name);
    $page = $this->get($this->workspace)->assertOk()->assertSee($near->name)->assertDontSee($far->name)
        ->assertDontSee($art->name)->assertDontSee($unmapped->name)->assertDontSee('Keep me private')->assertSee('$45 per tent');
    expect($page->viewData('planner')['matches']->first()['miles'])->toBeLessThan(5)
        ->and($this->shop->refresh()->private_details['notes'])->toBe('Keep me private')
        ->and($this->shop->toArray())->not->toHaveKey('private_details')
        ->and($this->shop->getRawOriginal('private_details'))->not->toContain('29601');
    $this->get(route('marketplace.public.maker', $this->shop->slug))->assertOk()->assertDontSee('29601');
    Http::assertNothingSent();
});

it('keeps all four external labels owner-private and leaves the application, roster and money untouched', function () {
    $market = ($this->reviewed)('spring-jubilee');
    $path = ($this->track)($market);
    $revision = ($this->planner)()['matches']->first()['revision'];
    $this->post($path, ['revision' => $revision, 'stage' => 'confirmed'])->assertSessionHasErrors('stage');
    foreach (['saved', 'applied', 'approved', 'paid'] as $stage) {
        $this->post($path, compact('revision', 'stage'))->assertSessionHasNoErrors()->assertRedirect();
        $this->post($path, ['revision' => $revision, 'stage' => 'remove'])->assertSessionHasErrors('revision');
        $planner = ($this->planner)();
        $row = $planner['tracking']->sole();
        expect($row['stage'])->toBe($stage)->and($row['official'])->toBeNull()
            ->and((bool) $row['dates'])->toBe($stage === 'saved')->and($planner['matches']->total())->toBe(0);
        $revision = $row['revision'];
    }
    $this->assertDatabaseCount('marketplace_market_makers', 0);
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
    $this->assertDatabaseCount('marketplace_vendor_accounts', 0);
    $this->assertDatabaseCount('maker_plus_appearances', 0);
    $this->assertDatabaseCount('marketplace_application_alerts', 0);
    $this->get(($this->calendar)($market))->assertNotFound();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->organizer->id, 'active' => true, 'role' => 'owner']);
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    expect(($this->planner)()['tracking'])->toBeEmpty();
    $this->post($path, ['stage' => 'remove', 'revision' => $revision])->assertSessionHasErrors('revision');
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->post($path, ['stage' => 'remove', 'revision' => $revision])->assertSessionHasNoErrors();
    expect(($this->planner)()['tracking'])->toBeEmpty();
    Http::assertNothingSent();
});

it('uses the actual hosted application and booth ledger and rejects private approval or payment on a hosted call', function () {
    $market = ($this->call)('river');
    $revision = ($this->planner)()['matches']->first()['revision'];
    foreach (['paid', 'approved', 'applied'] as $stage) {
        $this->post(($this->track)($market), compact('revision', 'stage'))->assertUnprocessable();
    }
    $this->post(($this->track)($market), ['revision' => $revision, 'stage' => 'saved'])->assertSessionHasNoErrors();
    $key = ['market_id' => $market->id, 'maker_id' => $this->shop->id];
    MakerApplication::create($key + ['id' => MakerApplication::keyFor($market->id, $this->shop->id), 'status' => 'submitted',
        'revision' => 1, 'submitted_at' => now(), 'submission' => []]);
    $row = ($this->planner)()['tracking']->sole();
    expect($row['official'])->toBe('In review')->and($row['stage'])->toBeNull()->and($row['dates'])->toBeEmpty();
    $this->post(($this->track)($market), ['revision' => $row['revision'], 'stage' => 'remove'])->assertConflict();
    $vendor = VendorAccount::create($key + ['name' => 'Stoneware', 'status' => 'confirmed', 'paid_cents' => 1500, 'fee_cents' => 4500]);
    expect(($this->planner)()['tracking']->sole()['official'])->toBe('Confirmed · Part paid');
    $vendor->update(['paid_cents' => 4500]);
    expect(($this->planner)()['tracking']->sole()['official'])->toBe('Confirmed · Paid');
    Http::assertNothingSent();
});

it('preserves all-day precision for reviewed openings and closes at the end of the advertised local date', function () {
    $opening = ($this->reviewed)('greer-core');
    $deadline = ($this->reviewed)('spring-jubilee');
    $this->get($this->workspace)->assertOk()->assertSee('$25 jury fee · $175 booth')->assertSeeText('In 5 days')
        ->assertSeeText('Applications open')->assertSee('Jan 29, 2027');
    $this->get(($this->calendar)($opening))->assertOk()->assertSee('DTSTART;VALUE=DATE:20270129')
        ->assertSee('TRIGGER:-P7D')->assertSee('TRIGGER:-PT48H')->assertSee('SUMMARY:Applications open');
    $this->get(($this->calendar)($deadline))->assertOk()->assertSee('DTSTART;VALUE=DATE:20261231')
        ->assertDontSee('TRIGGER:-P7D')->assertSee('TRIGGER:-PT48H');
    $this->travelTo(Carbon::parse('2027-01-01 04:59:59 UTC'));
    $this->get($this->workspace)->assertOk()->assertSeeText('Today')->assertSee($deadline->name);
    $this->travel(1)->seconds();
    $this->get($this->workspace)->assertOk()->assertDontSee($deadline->name);
    $this->get(($this->calendar)($deadline))->assertNotFound();
});

it('prioritizes imminent deadlines and returns to the exact saved row even beyond the initial results', function () {
    $markets = collect(['east', 'west', 'north', 'south', 'lake', 'park', 'ridge', 'grove'])
        ->map(fn ($name) => ($this->call)($name));
    $urgent = $markets->last();
    MarketCall::find($urgent->id)->update(['closes_at' => now()->addHours(48)]);
    $first = $this->get($this->workspace)->assertOk()->assertSeeText('In 48 hours')->assertSeeText('Next matches');
    $matches = $first->viewData('planner')['matches'];
    expect($matches->first()['market']->id)->toBe($urgent->id);
    $last = $this->get($matches->nextPageUrl())->assertOk()->assertSeeText('Previous')->viewData('planner')['matches'];
    expect($last->count())->toBe(2);
    $selected = $matches->getCollection()->take(3)->push($last->last());
    foreach ($selected as $row) {
        $response = $this->post(($this->track)($row['market']), ['revision' => $row['revision'], 'stage' => 'saved'])
            ->assertRedirect($this->workspace.'?tool=tracker#opportunity-'.$row['market']->id);
    }
    $saved = $this->get($response->headers->get('Location'))->assertOk()
        ->assertSeeTextInOrder([$last->last()['market']->name, 'Saved in your tracker']);
    expect($saved->getContent())->toMatch('/<details\s+open\s*>/');
    $this->travel(47)->hours();
    $this->get($this->workspace.'?tool=tracker')->assertOk()->assertSeeText('Within the hour');
    $this->travel(1)->hours();
    $this->get($this->workspace.'?tool=tracker')->assertOk()->assertSeeText('Applications closed')->assertDontSeeText('Within the hour');
    $this->get(($this->calendar)($urgent))->assertNotFound();
});

it('exports only future alerts for real milestones with escaped, folded calendar lines and no owner details', function () {
    $market = ($this->call)('oak');
    $market->update(['name' => 'Oak, pottery; '.str_repeat('Fête ', 15)."\r\nATTENDEE:example"]);
    $url = ($this->calendar)($market);
    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
        ->assertSee('DTSTART:20270110T160000Z')->assertSee('TRIGGER:-P7D')->assertSee('TRIGGER:-PT48H')
        ->assertDontSee($this->owner->email)->assertDontSee($this->shop->name)->assertDontSee("\r\nATTENDEE:");
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    foreach (explode("\r\n", $response->getContent()) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75)->and(mb_check_encoding($line))->toBeTrue();
    }
    expect(str_replace("\r\n ", '', $response->getContent()))->toContain('Oak\, pottery\;', '\nATTENDEE:example');
    $this->travel(13)->days();
    $this->get($url)->assertOk()->assertDontSee('TRIGGER:');
    $this->travel(2)->days();
    $this->get($url)->assertNotFound();
    $this->get($this->workspace)->assertOk()->assertSeeText('No other matching calls for vendors');
});

it('rejects stale saves, canceled, replaced and organizer-claimed dates and suppresses retained private form data', function () {
    $market = ($this->call)('winter');
    $revision = ($this->planner)()['matches']->first()['revision'];
    $url = ($this->calendar)($market);
    $market->update(['address' => 'New address']);
    $this->post(($this->track)($market), ['revision' => $revision, 'stage' => 'saved'])->assertSessionHasErrors('revision');
    $this->get($url.'?revision='.$revision)->assertNotFound();
    app(MarketNotices::class)->save('market:'.$market->id, $market->id, [
        'notice_text' => 'Storm cancellation', 'notice_type' => 'cancelled', 'notice_keep_closed' => true,
    ], false);
    $this->get($url)->assertNotFound();
    $this->post(($this->track)($market), ['revision' => $revision, 'stage' => 'saved'])->assertNotFound();
    $other = ($this->reviewed)('greer-core');
    $this->get(($this->calendar)($other))->assertOk();
    ($this->claim)($other);
    $this->get(($this->calendar)($other))->assertNotFound();
    $old = ($this->call)('old');
    $old->update(['superseded_by_market_id' => $other->id]);
    $this->get(($this->calendar)($old))->assertNotFound();
    $outside = ($this->call)('outside');
    MarketCall::find($outside->id)->update(['mode' => 'external', 'details' => [
        'url' => 'https://example.org/apply', 'fee' => 'Private old fee', 'categories' => 'Secret terms',
    ]]);
    $this->get(($this->calendar)($outside))->assertNotFound();
    $this->get($this->workspace)->assertOk()->assertDontSee($market->name)->assertDontSee($other->name)->assertDontSee($old->name)
        ->assertDontSee('Private old fee')->assertDontSee('Secret terms');
});

it('gates every private action on both owner access and an active plan without blocking ordinary applications', function () {
    $market = ($this->call)('town');
    $read = ($this->calendar)($market);
    $track = ($this->track)($market);
    $this->withSession(['marketplace_identity' => $this->organizer->id]);
    $this->get($read)->assertForbidden();
    $this->post($track)->assertForbidden();
    $this->post($this->preferences)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->membership->update(['active' => false]);
    $this->get($read)->assertForbidden();
    $this->membership->update(['active' => true]);
    DB::table('maker_plus_trials')->update(['ends_at' => now()]);
    $this->get($read)->assertForbidden();
    $this->post($track)->assertForbidden();
    $this->post($this->preferences)->assertForbidden();
    $this->get($this->workspace)->assertOk()->assertDontSee('id="opportunities"', false);
    $this->get(route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $this->shop->id]))
        ->assertOk()->assertSee($market->name)->assertSee('Send application');
    Http::assertNothingSent();
});
