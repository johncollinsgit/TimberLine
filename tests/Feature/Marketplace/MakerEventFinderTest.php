<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MarketNotices;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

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
    $this->openCall = function (Market $market) use ($staff, $organizer) {
        MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $organizer->id,
            'requested_name' => $market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
        MarketCall::create(['market_id' => $market->id, 'owner_id' => $organizer->id,
            'mode' => 'hosted', 'revision' => 1, 'details' => []]);
    };
});

it('shows credited date and venue photos alongside the original event and private planning links', function () {
    $version = (string) Str::uuid();
    $event = ($this->event)(2, ['cover_photo' => ['version' => $version, 'scope' => 'event', 'alt' => 'The print stalls',
        'source' => 'https://studio.example.test/stalls', 'credit' => 'Cedar photographer']]);
    ($this->openCall)($event);
    $venue = ($this->event)(4, ['address' => 'Village Square, Easley']);
    config(['marketplace_venue_photos' => [$venue->address => [
        'scope' => 'venue', 'src' => '/images/marketplace/events/fixture-square.jpg', 'alt' => 'The village square',
        'credit' => 'Village archive', 'source' => 'https://archive.example.test/square',
        'license' => 'CC BY 4.0', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
    ]]]);

    $page = $this->get($this->finder)->assertOk()->assertSeeText('Find an event')
        ->assertSee('id="markets"', false)->assertSee('id="market-'.$event->id.'"', false)
        ->assertSee(route('marketplace.public.markets.show', $event->slug))
        ->assertSee(route('marketplace.public.maker.market-plan', $this->shop->id))
        ->assertSee(route('marketplace.public.applications.details', $this->shop->id))
        ->assertSee(route('marketplace.public.event-cover', [$event->id, $version, 'card']))
        ->assertSeeText('Cedar photographer')->assertSee('https://studio.example.test/stalls')
        ->assertSee('/images/marketplace/events/fixture-square.jpg')->assertSeeText('Village archive')
        ->assertSee('https://archive.example.test/square')->assertSee('https://creativecommons.org/licenses/by/4.0/')
        ->assertSeeText('Apply as a maker')->assertSee('/markets/'.$event->id.'/apply?maker='.$this->shop->id)
        ->assertDontSee('name="action" value="apply"', false);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect(MakerApplication::count())->toBe(0)->and($event->makers()->count())->toBe(0);
    Http::assertNothingSent();
});

it('keeps extra questions inside the application and shows the fee on its open date', function () {
    $first = ($this->event)(1);
    $next = ($this->event)(2);
    ($this->openCall)($first);
    ($this->openCall)($next);
    MarketCall::findOrFail($first->id)->update(['details' => [
        'requirements' => ['process' => 'required', 'power' => 'required', 'water' => 'optional', 'badges' => 'off'],
        'question' => 'What do you plan to demonstrate?', 'extra_questions' => ['Do you need <shade>?'], 'fee' => '$45 per booth',
    ]]);
    MarketCall::findOrFail($next->id)->update(['details' => ['question' => 'Closed question'], 'closes_at' => now()->subHour()]);
    $this->get($this->finder)->assertOk()->assertSeeTextInOrder(['Booth fee · $45 per booth', 'Apply as a maker'])
        ->assertDontSeeText('What do you plan to demonstrate?')->assertDontSeeText('Closed question');
    $this->get(route('marketplace.public.applications.apply', ['marketId' => $first->id, 'maker' => $this->shop->id, 'popup' => 1]))
        ->assertOk()->assertSee('data-application-popup', false)->assertSeeText('Materials and techniques')
        ->assertSeeText('Electricity and equipment')->assertSeeText('What do you plan to demonstrate?')
        ->assertSee('Do you need <shade>?')->assertDontSee('<shade>', false)->assertDontSeeText('Vendor passes');
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
});

it('distinguishes an accepted booth awaiting payment from a fresh invitation', function () {
    $market = ($this->event)(3);
    $market->makers()->attach($this->shop->id, ['status' => 'invited']);
    \App\Models\Marketplace\VendorAccount::create(['market_id' => $market->id, 'maker_id' => $this->shop->id,
        'name' => $this->shop->name, 'status' => 'invited', 'fee_cents' => 4000, 'accepted_at' => now()]);
    $this->get($this->finder)->assertOk()->assertSeeText('Held for payment')
        ->assertDontSeeText('Invited')->assertDontSeeText('Accept invitation');
});

it('excludes drafts, completed dates, cancelled listings and superseded copies', function () {
    $visible = ($this->event)(1);
    $excluded = [
        ($this->event)(-1),
        ($this->event)(2, ['status' => 'draft']),
        ($this->event)(3, ['status' => 'cancelled']),
        ($this->event)(4, ['superseded_by_market_id' => $visible->id]),
    ];

    $page = $this->get($this->finder)->assertOk()->assertSeeText($visible->name);
    foreach ($excluded as $event) {
        $page->assertDontSeeText($event->name)->assertDontSee('id="market-'.$event->id.'"', false);
    }
});

it('keeps an actionable date distinct from repeat listings with the same craft photo', function () {
    $series = ['name' => 'River Printmaking Fair'];
    $first = ($this->event)(2, $series);
    $repeat = ($this->event)(9, $series);
    $opportunity = ($this->event)(16, $series);
    ($this->openCall)($opportunity);

    $page = $this->get($this->finder)->assertOk()->assertSee('images/marketplace/categories/art-prints.jpg')
        ->assertSeeText('sury Onaly')->assertSee('/markets/'.$opportunity->id.'/apply?maker='.$this->shop->id);
    $events = $page->viewData('events')->keyBy(fn ($event) => $event['market']->id);
    expect($events[$first->id]['series'])->not->toBeNull()
        ->and($events[$repeat->id]['series'])->toBe($events[$first->id]['series'])
        ->and($events[$opportunity->id]['series'])->toBeNull();
});

it('keeps invitations and in-progress applications scoped to the selected shop', function () {
    $other = Maker::create(['name' => 'Oak Clay', 'slug' => 'oak-clay', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Pots']);
    $invite = ($this->event)(3);
    $invite->makers()->attach($this->shop->id, ['status' => 'invited', 'booth' => 'P7', 'notes' => 'Private organizer note']);
    $invite->makers()->attach($other->id, ['status' => 'approved', 'booth' => 'Other booth X99']);
    $date = ($this->event)(6);
    ($this->openCall)($date);
    foreach ([[$this->shop, 'submitted'], [$other, 'waitlisted']] as [$maker, $status]) {
        MakerApplication::create(['id' => MakerApplication::keyFor($date->id, $maker->id),
            'market_id' => $date->id, 'maker_id' => $maker->id, 'status' => $status, 'revision' => 1,
            'submission' => ['notes' => 'Private jury answer']]);
    }

    $this->get($this->finder)->assertOk()->assertSee('id="market-'.$invite->id.'"', false)
        ->assertSeeText('Accept invitation')->assertSeeText('Decline invitation')
        ->assertSeeText(MakerApplication::STATES['submitted'])->assertDontSeeText(MakerApplication::STATES['waitlisted'])
        ->assertSee('/markets/'.$date->id.'/apply?maker='.$this->shop->id)->assertDontSee('/apply?maker='.$other->id)
        ->assertDontSeeText('Apply as a maker')->assertDontSee('Other booth X99')
        ->assertDontSee('Private organizer note')->assertDontSee('Private jury answer');
    $this->get(route('marketplace.public.maker.dashboard', ['id' => $other->id, 'tab' => 'markets']))->assertForbidden();
    $this->post(route('marketplace.public.maker.markets', $other->id), ['market_id' => $invite->id, 'action' => 'withdraw'])->assertForbidden();
    expect(DB::table('marketplace_market_makers')->where('market_id', $invite->id)->pluck('status', 'maker_id')->all())
        ->toMatchArray([$this->shop->id => 'invited', $other->id => 'approved']);
});

it('reopens an editable draft in the application dialog and leaves a closed draft viewable', function () {
    $date = ($this->event)(6);
    ($this->openCall)($date);
    MakerApplication::create(['id' => MakerApplication::keyFor($date->id, $this->shop->id),
        'market_id' => $date->id, 'maker_id' => $this->shop->id, 'status' => 'draft', 'revision' => 1,
        'submission' => ['statement' => 'Saved private draft']]);

    $apply = route('marketplace.public.applications.apply', ['marketId' => $date->id, 'maker' => $this->shop->id]);
    $this->get($this->finder)->assertOk()->assertSee('data-hosted-application href="'.$apply.'"', false)
        ->assertSeeText('Continue draft')->assertDontSeeText('Saved private draft');
    $this->get($apply.'&popup=1')->assertOk()->assertSee('data-application-popup')->assertSee('Saved private draft');

    MarketCall::where('market_id', $date->id)->update(['closes_at' => now()->subMinute()]);
    $this->get($this->finder)->assertOk()->assertDontSee('data-hosted-application')->assertDontSeeText('Continue draft')
        ->assertSeeText('View application · Draft')->assertSee($apply);
});

it('blocks a stale invitation and hides intake for the exact dates cancelled by an organizer notice', function () {
    $invited = ($this->event)(3);
    $invited->makers()->attach($this->shop->id, ['status' => 'invited', 'booth' => 'B4']);
    $closed = ($this->event)(4);
    $open = ($this->event)(5);
    ($this->openCall)($closed);
    ($this->openCall)($open);
    $this->get($this->finder)->assertOk()->assertSeeText('Accept invitation')->assertSee('/markets/'.$closed->id.'/apply');

    foreach ([$invited, $closed] as $date) {
        DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$date->id, $date->id,
            ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    }
    $this->get($this->finder)->assertOk()->assertDontSeeText('Accept invitation')
        ->assertDontSee('/markets/'.$closed->id.'/apply')->assertSee('/markets/'.$open->id.'/apply?maker='.$this->shop->id);
    $this->post(route('marketplace.public.maker.markets', $this->shop->id), ['market_id' => $invited->id, 'action' => 'accept'])
        ->assertConflict();
    expect($invited->makers()->sole()->pivot->status)->toBe('invited')
        ->and($invited->fresh()->status)->toBe('published')->and(MakerApplication::count())->toBe(0);
    Http::assertNothingSent();
});

it('keeps reviewed vendor forms outside hosted applications and gives the organizer control after a claim', function () {
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $policy = ['marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$staff->id]];
    config($policy);
    $this->artisan('marketplace:import-market-events', ['--apply' => true, '--operator' => $staff->id,
        '--file' => resource_path('data/marketplace/southeast-2027-spring.json')])->assertSuccessful();
    config(['marketplace.checkout_provider' => 'everbranch']);
    $form = 'https://www.eventeny.com/events/vendor/?id=60386';
    $this->get($this->finder)->assertOk()->assertSee($form)->assertSee('Maker Plus')
        ->assertDontSee('Apply by Mar 6')->assertDontSee('$75 booth')->assertDontSee('2027-03-06 23:59');
    DB::table('maker_plus_trials')->insert(['maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->get($this->finder)->assertOk()->assertSee($form)->assertSee('Apply by Mar 6, 11:59 pm EST')->assertSee('$75 booth')
        ->assertSee('No deadline posted.')->assertDontSee('data-hosted-application href=', false);
    $event = Market::where('name', 'Art on the Farm')->sole();
    $owner = Identity::create(['email' => 'farm-host@example.test', 'active' => true]);
    MarketOrganizer::create(['identity_id' => $owner->id, 'market_id' => $event->id,
        'requested_name' => $event->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $this->get($this->finder)->assertOk()->assertDontSee($form);
});
