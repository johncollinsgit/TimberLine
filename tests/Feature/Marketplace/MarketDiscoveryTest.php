<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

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

test('public calendar notes use a single date per location and retire when that date is claimed', function (): void {
    $this->travelTo(Carbon::parse('2026-12-11 16:00:00 UTC'));
    $this->artisan('marketplace:import-market-events', $this->apply + ['--file' => resource_path('data/marketplace/southeast-2026-12.json')])->assertSuccessful();
    $market = Market::where('name', 'Neely Farm Market')->sole();
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $dir = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/regional-dates.html', $this->get($this->base.'/markets?area=all')->assertOk()->getContent());
        $this->withoutVite();
    }
    $path = $this->base.'/market-feed?q=Neely';
    $view = $this->get($path)->assertOk()->assertSeeText('From the Markets & Makers calendar')
        ->assertSee($market->name)->assertDontSee($market->description)->assertSee($market->source->source_url)->assertSee('claim_market='.$market->id)
        ->assertDontSee('<iframe', false)->assertDontSeeText('No market posts here yet');
    expect($view->viewData('bulletins'))->toHaveCount(1);
    $owner = Identity::create(['email' => 'host@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $owner->id, 'market_id' => $market->id, 'requested_name' => $market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->get($path)->assertOk()->assertDontSeeText('From the Markets & Makers calendar')->assertDontSee('claim_market='.$market->id);
    $this->get($this->base.'/markets/'.$market->slug)->assertOk()->assertDontSeeText('Claim this market');
    expect(CommunityEntry::count())->toBe(0);
});

test('the Southeast calendar previews and replays alongside existing dates without implying maker attendance', function (): void {
    $this->travelTo(Carbon::parse('2026-12-11 16:00:00 UTC'));
    $command = 'marketplace:import-market-events';
    $file = resource_path('data/marketplace/southeast-2026-12.json');
    $sources = collect(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['events'])->pluck('source_key');
    expect($sources->unique())->toHaveCount(49);
    $this->artisan($command, $this->apply)->assertSuccessful();
    $existing = Market::count();
    $this->artisan($command, ['--file' => $file])->assertSuccessful();
    expect(Market::count())->toBe($existing);
    $this->artisan($command, [...$this->apply, '--file' => $file])->assertSuccessful();
    $this->artisan($command, [...$this->apply, '--file' => $file])->assertSuccessful();
    $dates = Market::with('source')->withCount('makers')->whereHas('source', fn ($q) => $q->whereIn('source_key', $sources))
        ->get()->keyBy('source.source_key');
    expect(Market::count())->toBe($existing + $sources->count())
        ->and($dates)->toHaveCount($sources->count())
        ->and($dates->sum('makers_count'))->toBe(0)
        ->and($dates->every(fn ($date) => $date->source->latitude && $date->source->longitude && $date->status === 'published'))->toBeTrue()
        ->and($dates['fretwell:2027-01-02']->starts_at->utc()->hour)->toBe(14)
        ->and($dates['fretwell:2027-07-03']->starts_at->utc()->hour)->toBe(13);
    $neely = $dates['neely-farm:2026-12-19'];
    $this->get($this->base.'/markets?q=Neely')->assertOk()->assertSee($neely->slug);
    $this->get($this->base.'/markets?area=all&day=2027-05-29')->assertOk()
        ->assertSee($dates['white-squirrel:2027-05-28']->slug)->assertSee($dates['pack-square-arts:2027-05-29']->slug)
        ->assertDontSee($neely->slug);
    $this->get($this->base.'/markets?day=invalid')->assertSessionHasErrors('day');
    $jubilee = $dates['spring-jubilee:2027-04-03'];
    $this->get($this->base.'/markets/'.$jubilee->slug)->assertOk()
        ->assertSee('pendleton-farmers-hall.webp')->assertSeeText('Bennyvuk')
        ->assertSee('dates=20270403%2F20270405');
    $this->get($this->base.'/markets/'.$neely->slug)->assertOk()
        ->assertSeeText('Saturday, December 19, 2026')->assertSeeText('field behind the clubhouse')
        ->assertSee($neely->source->source_url)->assertSee('claim_market='.$neely->id)->assertDontSee('<iframe', false);
});

test('eleven legacy festival links survive consolidation without rebooking a maker or compromising pickup', function (): void {
    $command = 'marketplace:import-market-events';
    $manifest = json_decode(file_get_contents(resource_path('data/marketplace/verified-events.json')), true, flags: JSON_THROW_ON_ERROR);
    $festival = collect($manifest['events'])->firstWhere('source_key', 'berryfest:2027');
    $oldRows = [];
    foreach ($festival['supersedes'] as $key) {
        $date = substr($key, strlen('berryfest:'));
        $row = [...$festival, 'starts_at' => "$date 10:00", 'ends_at' => "$date 23:00", 'source_key' => $key,
            'confirmed_makers' => [['maker_slug' => 'sample-maker', 'confirmation' => 'confirmed_booking']]];
        unset($row['supersedes']);
        $oldRows[] = $row;
    }
    $maker = Maker::create(['name' => 'Sample maker', 'slug' => 'sample-maker', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Example']);
    $file = tempnam(sys_get_temp_dir(), 'old-festival-');
    try {
        file_put_contents($file, json_encode(['events' => $oldRows], JSON_THROW_ON_ERROR));
        $this->artisan($command, [...$this->apply, '--file' => $file])->assertSuccessful();
        $old = Market::orderBy('starts_at')->get();
        expect($old)->toHaveCount(11);
        $old->last()->update(['pickup_location_id' => 270]);
        $this->artisan($command, $this->apply)->assertFailed();
        expect(Market::count())->toBe(11);
        $old->last()->update(['pickup_location_id' => null]);
        $this->artisan($command)->assertSuccessful();
        expect(Market::whereNotNull('superseded_by_market_id')->count())->toBe(0);
        $this->artisan($command, $this->apply)->assertSuccessful();
        $event = Market::where('name', 'Florida Strawberry Festival')->where('status', 'published')->sole();
        expect($event->dateLabel())->toBe('Mar 4–14, 2027')->and($event->makers()->count())->toBe(0);
        $url = $this->base.'/markets/'.$event->slug;
        foreach ($old as $day) {
            expect($day->fresh()->superseded_by_market_id)->toEqual($event->id);
            $this->get($this->base.'/markets/'.$day->slug)->assertStatus(301)->assertRedirect($url);
        }
        expect($old->first()->makers()->sole()->id)->toBe($maker->id);
        $this->get($this->base.'/markets?q=strawberry')->assertOk()->assertSeeText('Mar 4–14, 2027')->assertDontSee($old->first()->slug);
        $this->get($url)->assertOk()->assertSeeText('Florida Strawberry Festival®')->assertDontSeeText('Sample maker');
        $this->artisan($command, $this->apply)->assertSuccessful();
        $this->artisan($command, [...$this->apply, '--file' => $file])->assertSuccessful();
        expect(Market::where('name', $event->name)->where('status', 'published')->count())->toBe(1);
        $this->assertDatabaseCount('marketplace_markets', count($manifest['events']) + 11);
    } finally {
        unlink($file);
    }
});

test('organizer covers grant scoped use, publish private derivatives, and disappear immediately on withdrawal', function (): void {
    Storage::fake('local');
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $event = Market::where('name', 'Very Merry Christmas Market')->sole();
    $otherDate = Market::where('name', 'Winter Pop-Up')->orderBy('starts_at')->firstOrFail();
    $owner = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $outsider = Identity::create(['email' => 'outsider@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $owner->id, 'market_id' => $event->id, 'requested_name' => $event->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $edit = $this->base.'/organizer/markets/'.$event->id.'/cover';
    $fields = ['alt' => 'The holiday tent', 'credit' => 'A local photographer', 'source' => 'https://organizer.example.test/photos',
        'scope' => 'event', 'focus_x' => 70, 'focus_y' => 40];
    $upload = fn () => UploadedFile::fake()->image('cover.jpg', 640, 480);
    $this->withSession(['marketplace_identity' => $outsider->id])->post($edit, [...$fields, 'permission' => '1', 'photo' => $upload()])->assertForbidden();
    $this->withSession(['marketplace_identity' => $owner->id])->post($edit, [...$fields, 'photo' => $upload()])->assertSessionHasErrors('permission');
    $this->post($edit, [...$fields, 'permission' => '1', 'photo' => $upload()])->assertRedirect();
    $event->refresh();
    $version = $event->cover_photo['version'];
    $prefix = 'marketplace/event-covers/'.$event->id.'/'.$version;
    $publicPath = $this->base.'/event-covers/'.$event->id.'/'.$version.'/';
    Storage::disk('local')->assertExists($prefix.'/original');
    foreach (['card' => [680, 425], 'hero' => [1280, 600]] as $size => $dimensions) {
        expect(array_slice(getimagesize(Storage::disk('local')->path($prefix.'/'.$size.'.jpg')), 0, 2))->toBe($dimensions);
        $this->get($publicPath.$size.'.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }
    $this->get($publicPath.'original.jpg')->assertNotFound();
    $this->get($this->base.'/markets/'.$event->slug)->assertSeeText($fields['credit'])->assertSee($fields['source']);
    $this->get($this->base.'/markets/'.$event->slug)->assertSee('https://www.instagram.com/p/DgfSzacMZgd/')
        ->assertSeeText('Original post from @trfarmersmarket')->assertDontSee('instagram.com/p/DgfSzacMZgd/embed', false);
    $otherUrl = $this->base.'/markets/'.$otherDate->slug;
    $this->get($otherUrl)->assertDontSeeText($fields['credit']);
    $this->post($edit, [...$fields, 'permission' => '1', 'scope' => 'market', 'photo' => $upload()])->assertRedirect();
    $this->get($publicPath.'card.jpg')->assertNotFound();
    Storage::disk('local')->assertMissing($prefix.'/original');
    $this->get($otherUrl)->assertOk()->assertSeeText($fields['credit']);
    $this->get($this->base.'/markets/venues/travelers-rest-farmers-market')->assertOk()->assertSeeText($fields['credit']);
    $this->withSession(['marketplace_identity' => $outsider->id])->post($edit, ['remove' => true])->assertForbidden();
    $this->withSession(['marketplace_identity' => $owner->id])->post($edit, ['remove' => true])->assertRedirect();
    $this->get($otherUrl)->assertOk()->assertDontSeeText($fields['credit']);
    expect($event->fresh()->cover_photo)->toBeNull();
});

test('organizers manage individual Instagram posts independently of photo grants', function (): void {
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $event = Market::where('name', 'Very Merry Christmas Market')->sole();
    $edit = $this->base.'/organizer/markets/'.$event->id.'/instagram';
    $public = $this->base.'/markets/'.$event->slug;
    $owner = Identity::create(['email' => 'host@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $owner->id, 'market_id' => $event->id, 'requested_name' => $event->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $fields = ['permalink' => 'https://www.instagram.com/reel/fixture-post/?igsh=test', 'handle' => '@marketfixture', 'title' => 'Our first morning', 'official' => '1'];
    $this->post($edit, $fields)->assertForbidden();
    $this->withSession(['marketplace_identity' => $owner->id])->post($edit, [...$fields, 'permalink' => 'https://instagram.com.example.test/p/unsafe/'])->assertSessionHasErrors('permalink');
    $this->post($edit, [...$fields, 'permalink' => 'https://www.instagram.com/trfarmersmarket/'])->assertSessionHasErrors('permalink');
    $this->post($edit, [...$fields, 'official' => '0'])->assertSessionHasErrors('official');
    $this->post($edit, $fields)->assertRedirect();
    $this->get($public)->assertOk()->assertSee('https://www.instagram.com/reel/fixture-post/')->assertSeeText('Original post from @marketfixture')->assertDontSee('igsh=')
        ->assertDontSee('DgfSzacMZgd')->assertSeeText('Our first morning')->assertDontSee('data-instagram-inline=', false)->assertDontSee('<iframe', false);
    $this->post($this->base.'/organizer/markets/'.$event->id.'/cover', ['remove' => true])->assertRedirect();
    $this->get($public)->assertSee('fixture-post');
    $this->post($edit, ['remove' => true])->assertRedirect();
    $this->get($public)->assertOk()->assertDontSee('fixture-post')->assertDontSee('DgfSzacMZgd');
});

test('the quiet market feed suggests three distinct upcoming markets in the Upstate', function (): void {
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $response = $this->get($this->base.'/market-feed')->assertOk()->assertSeeText('From the organizers')->assertSeeText('Explore nearby markets')
        ->assertDontSeeText('No market posts here yet')
        ->assertDontSeeText('Florida Strawberry Festival');
    $dispatches = $response->viewData('organizerPosts');
    expect($dispatches->pluck('post.post')->unique()->count())->toBe($dispatches->count())->and($dispatches->count())->toBeGreaterThan(2);
    expect($dispatches->count())->toBe(7)->and($dispatches->first()['post']['handle'])->toBe('gvillesatmarket');
    $response->assertSeeText('Denton Harryman / Greenville Daily Photo, 2008')->assertSee('https://www.instagram.com/p/DglHlSNkd1R/')
        ->assertDontSee('<iframe', false)->assertDontSee('data-instagram-inline=', false)->assertSeeText('Original post');
    expect($this->get($this->base.'/market-feed?area=all')->assertOk()->viewData('organizerPosts'))->toHaveCount(9);
    $nearby = $response->viewData('nearby');
    expect($nearby)->toHaveCount(3)->and($nearby->pluck('name')->unique())->toHaveCount(3);
    $this->artisan('marketplace:import-market-events', ['--photo-coverage' => true])
        ->expectsOutputToContain('21 upcoming dates, 11 photographic covers, 21 Instagram posts available')->assertSuccessful();
    $this->get($this->base.'/market-feed?page=2')->assertDontSeeText('Explore nearby markets');
});

test('the directory groups local dates once and keeps each market searchable with its own Google Maps destination', function (): void {
    foreach (['Green' => '2026-12-11 14:00', 'Mill' => '2026-12-12 01:00', 'Grove' => '2026-12-12 14:00'] as $name => $time) {
        $start = Carbon::parse($time, 'UTC');
        Market::create([
            'name' => $name.' Market', 'slug' => strtolower($name).'-market', 'status' => 'published',
            'timezone' => 'America/New_York', 'address' => '42 '.$name.' Rd, Greenville, SC',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'created_by' => $this->staff->id,
        ]);
    }

    $directory = $this->get($this->base.'/markets?area=all')->assertOk();
    $directory->assertSeeInOrder(['id="date-2026-12-11"', 'Green Market', 'Mill Market', 'id="date-2026-12-12"', 'Grove Market'], false)
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=42%20Green%20Rd%2C%20Greenville%2C%20SC', false);
    expect(substr_count($directory->getContent(), 'class="market-day"'))->toBe(2);
    $this->get($this->base.'/markets?day=2026-12-11&q=Mill')->assertOk()
        ->assertSeeText('Mill Market')->assertDontSeeText('Green Market')->assertDontSeeText('Grove Market');
});

test('markets start near the Upstate while name search and map bounds reach other regions', function (): void {
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $local = Market::where('name', 'Very Merry Christmas Market')->sole();
    $florida = Market::where('name', 'Florida Strawberry Festival')->orderBy('id')->firstOrFail();

    $this->get($this->base.'/markets')->assertOk()->assertSee($local->slug)->assertDontSee($florida->slug);
    $this->get($this->base.'/markets?q=Florida')->assertOk()->assertSee($florida->slug);
    $this->get($this->base.'/markets?south=27.9&north=28.2&west=-82.3&east=-82.0')->assertOk()->assertSee($florida->slug);
    $this->get($this->base.'/markets?area=all')->assertOk()->assertSee($florida->slug)->assertDontSee('data-instagram-inline=', false);
    $this->get($this->base.'/markets/'.$local->slug)->assertOk()->assertDontSee('data-instagram-inline=', false)->assertDontSee('<iframe', false)
        ->assertSeeText('Original post from @trfarmersmarket')->assertSeeText('Saturday, December 12, 2026');
    $this->get($this->base.'/markets/'.$florida->slug)->assertOk()->assertDontSee('data-instagram-inline=', false)
        ->assertSee('florida-strawberry-festival.webp');
});

test('venue covers match exact addresses, carry licenses and keep the feed on the current holiday post', function (): void {
    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Easley', 'story' => 'Candle studio', 'status' => 'approved']);
    $this->artisan('marketplace:import-market-events', $this->apply)->assertSuccessful();
    $pendleton = Market::where('name', 'Pendleton Christkindlmarkt')->firstOrFail();
    $bridgeway = Market::where('name', 'Christmas Market at BridgeWay Station')->firstOrFail();
    foreach (['/markets?q=Pendleton', '/markets/'.$pendleton->slug, '/markets/venues/pendleton-village-green', '/makers/'.$maker->slug] as $path) {
        $this->get($this->base.$path)->assertOk()->assertSee('pendleton-farmers-hall.webp')->assertSeeText('Venue photo')
            ->assertSeeText('Bennyvuk')->assertSee('https://creativecommons.org/licenses/by-sa/3.0/')->assertSeeText('Resized and cropped');
    }
    $this->get($this->base.'/markets/venues/bridgeway-station')->assertOk()->assertSee('bridgeway-station.webp')->assertSeeText('MiamiMogul');
    $bridgeway->address = 'An unrelated venue';
    expect(app(\App\Services\Marketplace\MarketCovers::class)->display($bridgeway, 'hero')['scope'])->toBe('artwork');
    $posts = $this->get($this->base.'/market-feed')->assertOk()->viewData('organizerPosts');
    expect($posts->firstWhere('post.handle', 'pendletonsouthcarolina')['photo'])->toBeNull()
        ->and($posts->firstWhere('post.handle', 'bridgewaystation')['photo'])->toBeNull();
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

test('search radius excludes bounding box corners before pagination and preserves date filters', function () {
    $this->get($this->base.'/markets?distance=5')->assertSessionHasErrors(['near', 'south']);
    $bounds = '?near=1&south=34.82&north=34.98&west=-82.49&east=-82.31';
    $url = $this->base.'/markets'.$bounds;
    $this->get($url.'&distance=500')->assertSessionHasErrors('distance');
    for ($i = 0; $i <= 61; $i++) {
        $corner = $i < 60;
        $start = now()->addDays($i === 61 ? 2 : 1)->addMinutes($i);
        $market = Market::create(['name' => 'Saturday ceramics '.$i, 'slug' => 'ceramics-'.$i, 'status' => 'published',
            'address' => '42 River Road', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(3), 'created_by' => $this->staff->id]);
        $market->source()->create(['source_key' => 'fixture:visit-'.$i, 'source_url' => 'https://organizer.example.test/calendar',
            'verified_on' => now()->toDateString(), 'latitude' => 34.96, 'longitude' => $corner ? -82.33 : -82.4, 'content_hash' => hash('sha256', 'visit-'.$i)]);
    }
    config(['marketplace.google_maps.key' => 'qa-prefix', 'marketplace.google_maps.places' => true]);
    $view = $this->get($url.'&distance=5&day=2026-12-08')->assertOk()->assertSee('data-places-enabled')
        ->assertSee('name="distance" value="5"', false)->assertSee('1 date within 5 mi')->assertSee('ceramics-60')->assertDontSee('ceramics-59')->assertDontSee('ceramics-61');
    expect($view->viewData('markets')->total())->toBe(1);
    config(['marketplace.google_maps.key' => null]);
    $this->get($url.'&distance=10')->assertOk()->assertDontSee('data-places-enabled')
        ->assertViewHas('markets', fn ($markets) => $markets->total() === 62);
    $this->get($url.'&distance=5&q=ceramics')->assertOk()
        ->assertViewHas('markets', fn ($markets) => $markets->total() === 2);
});

test('a market venue and its alias lead to the guide and the right seasonal dates', function () {
    $event = Market::create(['name' => 'Winter Pop-Up', 'slug' => 'winter-market', 'status' => 'published',
        'address' => '235 Trailblazer Drive, South Carolina', 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(3), 'created_by' => $this->staff->id]);
    $event->source()->create(['source_key' => 'fixture:tr-popup', 'source_url' => 'https://example.test/market',
        'venue_slug' => TravelersRest::VENUE, 'verified_on' => today(), 'content_hash' => hash('sha256', 'sample')]);
    foreach (['Travelers Rest Farmers Market', 'Travellers Rest', 'TR Farmers Market', 'TR'] as $name) {
        $this->get($this->base.'/markets?q='.rawurlencode($name))
            ->assertOk()->assertSeeText('Winter Pop-Up')->assertSeeText('Attend')
            ->assertSee('class="market-venue-link" href="'.$this->base.'/Tr"', false)
            ->assertSee('/images/marketplace/tr/pavilion.webp')->assertSee($this->base.'/markets/winter-market');
    }

    $this->get($this->base.'/markets?q=TR&day=2026-12-08')->assertOk()->assertDontSeeText('Winter Pop-Up');
    $event->update(['status' => 'draft']);
    $this->get($this->base.'/markets?q=TR')->assertOk()->assertDontSeeText('Winter Pop-Up');
});

test('cancellations update the directory and a saved plan without erasing an RSVP or affecting other dates', function () {
    $member = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $dates = [];
    foreach ([1, 2] as $day) {
        $date = Market::create(['name' => 'Winter Pop-Up', 'slug' => 'winter-market-'.$day, 'status' => 'published',
            'address' => '235 Trailblazer Drive, South Carolina', 'timezone' => 'America/New_York',
            'starts_at' => now()->addDays(3 + $day), 'ends_at' => now()->addDays(3 + $day)->addHours(3), 'created_by' => $this->staff->id]);
        $date->source()->create(['source_key' => 'fixture:tr-popup-'.$day, 'source_url' => 'https://example.test/market',
            'venue_slug' => TravelersRest::VENUE, 'verified_on' => today(), 'content_hash' => hash('sha256', 'sample')]);
        $dates[] = $date;
    }
    [$first, $other] = $dates;
    $plans = $this->base.'/account/my-markets';
    $rsvp = $plans.'/going/'.$first->id;
    $this->withSession(['marketplace_identity' => $member->id])->post($rsvp, ['going' => 1])->assertRedirect();
    app(MarketNotices::class)->save('venue:'.TravelersRest::VENUE, 0, ['notice_type' => 'cancelled', 'notice_text' => 'Closed for snow.', 'notice_for' => $first->id, 'notice_until' => today()->toDateString()], false);
    $this->get($this->base.'/markets?q=TR')->assertOk()->assertSeeText('Cancelled')
        ->assertDontSee($rsvp)->assertSee($plans.'/going/'.$other->id);
    $this->get($plans)->assertOk()->assertSeeText('Cancelled')->assertSee($rsvp)->assertSeeText('Remove');
    $this->post($rsvp, ['going' => 0])->assertRedirect();
    $this->post($rsvp, ['going' => 1])->assertSessionHas('status', 'This date is cancelled. Choose another market date.');
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $this->travel(1)->day();
    $this->get($this->base.'/markets?q=TR')->assertOk()->assertDontSeeText('Cancelled')->assertSee($rsvp);
    app(MarketNotices::class)->save('market:'.$other->id, $other->id, ['notice_type' => 'cancelled', 'notice_text' => 'Closed for ice.'], false);
    $this->get($this->base.'/markets?q=TR')->assertSeeText('Cancelled')->assertSee($rsvp)->assertDontSee($plans.'/going/'.$other->id);
});

test('the spring calendar rechecks the regional occurrences without duplicates, roster changes or phantom markets', function (): void {
    $this->travelTo(Carbon::parse('2026-12-26 14:00:00 UTC'));
    $cmd = 'marketplace:import-market-events';
    $this->artisan($cmd, $this->apply + ['--file' => resource_path('data/marketplace/southeast-2026-12.json')])->assertSuccessful();
    $before = MarketSource::where('source_key', 'fretwell:2027-01-02')->sole()->market_id;
    $options = ['--file' => resource_path('data/marketplace/southeast-2027-spring.json')];
    $count = Market::count();
    $this->artisan($cmd, $options)->assertSuccessful();
    expect(Market::count())->toBe($count);
    $this->artisan($cmd, $this->apply + $options)->assertSuccessful();
    $this->artisan($cmd, $this->apply + $options)->assertSuccessful();
    $dates = Market::with('source')->withCount('makers')->where('starts_at', '>=', now())
        ->where('starts_at', '<', '2027-05-01 04:00:00')->get()->keyBy('source.source_key');
    expect($dates)->toHaveCount(102)
        ->and($dates['fretwell:2027-01-02']->id)->toBe($before)
        ->and($dates['nacoochee-village:2026-12-27']->starts_at->utc()->hour)->toBe(15)
        ->and($dates['nacoochee-village:2027-04-25']->starts_at->utc()->hour)->toBe(14)
        ->and($dates['asheville-city:2027-03-27']->starts_at->utc()->hour)->toBe(14)
        ->and($dates['asheville-city:2027-04-03']->starts_at->utc()->hour)->toBe(13)
        ->and($dates->has('asheville-city:2027-01-02'))->toBeFalse()
        ->and($dates->sum('makers_count'))->toBe(0)
        ->and($dates->every(fn ($date) => $date->source->latitude && $date->source->longitude && $date->status === 'published'))->toBeTrue()
        ->and(MarketOrganizer::count())->toBe(0);
    $this->get($this->base.'/markets?area=all&day=2027-04-03')->assertOk()
        ->assertSee($dates['watauga:2027-04-03']->slug)
        ->assertSee($dates['fretwell:2027-04-03']->slug)
        ->assertSee($dates['maggie-valley-ravens:2027-04-02']->slug);
});

test('reviewed vendor forms respect local closing times and disappear after a claim, cancellation or schedule change', function (): void {
    $this->travelTo(Carbon::parse('2026-12-26 14:00:00 UTC'));
    config(['marketplace.basket_design_preview' => true]);
    $file = resource_path('data/marketplace/southeast-2027-spring.json');
    $this->artisan('marketplace:import-market-events', $this->apply + ['--file' => $file])->assertSuccessful();
    $dates = Market::with('source')->get()->keyBy('source.source_key');
    $service = app(\App\Services\Marketplace\ReviewedVendorGuides::class);
    $guides = $dates->map(fn ($date) => $service->action($date))->filter();
    expect($guides)->toHaveCount(83)
        ->and($guides->every(fn ($action) => $action['external'] && str_starts_with($action['url'], 'https://')))->toBeTrue()
        ->and($guides['trfm:winter-2027-january']['title'])->toBe('Applications closed · Dec 22')
        ->and($guides['boone-king-winter:2027-01-02']['url'])->toStartWith('https://docs.google.com/forms/')
        ->and($guides['greenwood-foodees:2027-04-09']['label'])->toBe('Check event details')
        ->and($guides->has('nacoochee-village:2027-01-03'))->toBeFalse();

    $date = $dates['southern-touch-hendersonville:2027-04-17'];
    $form = 'https://www.eventeny.com/events/vendor/?id=60360';
    $path = $this->base.'/markets/'.$date->slug;
    expect($service->action($date))->toMatchArray(['title' => 'Apply by Apr 13, 12:00 am EDT', 'cost' => '$100 inline booth']);
    $this->get($path)->assertOk()->assertDontSee('Apply by Apr 13, 12:00 am EDT')->assertDontSee('$100 inline booth')
        ->assertSee($form)->assertSee('nofollow noopener noreferrer')->assertDontSee('data-hosted-application');
    $date->hasCancellationNotice = true;
    expect($service->action($date))->toBeNull();
    $date->hasCancellationNotice = false;
    $date->starts_at = $date->starts_at->copy()->addDay();
    expect($service->action($date))->toBeNull();
    $date->refresh();
    $date->source->source_url = 'https://another.example.test/';
    expect($service->action($date))->toBeNull();
    $date->refresh();

    $this->travelTo(Carbon::parse('2027-01-01 04:59:59 UTC'));
    expect($service->action($dates['spring-jubilee:2027-04-03'])['title'])->toBe('Apply by Dec 31');
    $this->travel(1)->seconds();
    expect($service->action($dates['spring-jubilee:2027-04-03'])['title'])->toBe('Applications closed · Dec 31');
    $this->travelTo(Carbon::parse('2027-04-13 04:00:00 UTC'));
    $this->get($path)->assertOk()->assertSee('Applications closed · Apr 13')->assertDontSee('Vendor application</a>', false)
        ->assertDontSee('$100 inline booth');
    $owner = Identity::create(['email' => 'spring-host@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $owner->id, 'market_id' => $date->id,
        'requested_name' => $date->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    expect($service->action($date))->toBeNull();
    $this->get($path)->assertOk()->assertDontSee($form);
});
