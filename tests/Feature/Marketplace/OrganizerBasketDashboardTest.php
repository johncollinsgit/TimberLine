<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\MarketLayout;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketOrganizerChat;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2027-03-15 12:00:00 UTC'));
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'shopify',
        'marketplace.checkout_enabled' => false,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.basket_design_preview' => true,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->dashboard = route('marketplace.public.organizer.dashboard');
    $this->host = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'neighbor@example.test', 'active' => true]);
    $this->seat = fn (Market $date, array $attrs = []) => VendorAccount::create($attrs + [
        'market_id' => $date->id, 'name' => 'Private booth name', 'status' => 'confirmed', 'accepted_at' => now(),
        'contact_email' => 'private@example.test', 'booth' => 'B2',
    ]);
    $this->submission = function (Market $date, string $slug, ?Identity $submitter = null) {
        $shop = Maker::create(['name' => $slug, 'slug' => $slug, 'status' => 'approved', 'city' => 'Easley', 'story' => 'Textiles']);

        return MakerApplication::create(['id' => MakerApplication::keyFor($date->id, $shop->id), 'maker_id' => $shop->id,
            'market_id' => $date->id, 'status' => 'submitted', 'submitted_at' => now(), 'revision' => 1,
            'submission' => ['identity_id' => ($submitter ?? $this->other)->id, 'statement' => 'Private shop statement']]);
    };
    $user = User::factory()->create();
    $this->event = function (string $name, string $date, string $status, Identity $owner) use ($user) {
        $start = Carbon::parse($date.' 10:00', 'America/New_York')->utc();
        $market = Market::create([
            'name' => $name, 'slug' => Str::slug($name), 'status' => $status, 'address' => 'Easley, SC',
            'timezone' => 'America/New_York', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4),
            'created_by' => $user->id,
        ]);
        MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $owner->id, 'requested_name' => $name, 'status' => 'approved']);

        return $market;
    };
});

it('renders live event tasks for one approved date and never shares another organizer’s event', function () {
    $market = ($this->event)('Spring Market', '2027-04-10', 'published', $this->host);
    $draft = ($this->event)('Summer Night Market', '2027-05-22', 'draft', $this->host);
    $other = ($this->event)('Private River Fair', '2027-04-18', 'draft', $this->other);
    MarketCall::create(['market_id' => $market->id, 'owner_id' => $this->host->id, 'revision' => 1, 'mode' => 'hosted', 'details' => []]);
    foreach (['Oak & Thread', 'Meadow Press', 'River Ceramics'] as $name) {
        $maker = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local craft']);
        MakerApplication::create(['id' => MakerApplication::keyFor($market->id, $maker->id),
            'market_id' => $market->id, 'maker_id' => $maker->id, 'status' => 'submitted', 'revision' => 1,
            'submitted_at' => now(), 'submission' => ['identity_id' => $this->other->id]]);
    }
    foreach (['Blue Ridge Glass', 'Autumn Wood', 'Forest Studio'] as $name) {
        VendorAccount::create(['market_id' => $market->id, 'status' => 'confirmed', 'name' => $name, 'fee_cents' => 3000, 'accepted_at' => now()]);
    }

    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $page = $this->get($this->dashboard.'?date='.$market->id)->assertOk()
        ->assertSee('data-basket-preview')->assertSee('mb-date-actions')->assertDontSee('class="desk-links"', false)
        ->assertSee('popovertarget="mb-choose-date"', false)->assertSee('popovertarget="mb-date-tools"', false)
        ->assertSee($this->dashboard.'?date='.$draft->id)->assertDontSee($other->name)
        ->assertSee('makers-meadow.webp')->assertSee('Sat, Apr 10, 2027')->assertSee('10 am')->assertSee('2 pm EDT')
        ->assertSee('3 to review')->assertSee('3 confirmed')->assertSee('3 to place')->assertSee('0 of 3 here')
        ->assertSee('$90 due')->assertSee('3 vendor applications')->assertSee('Review');
    foreach (['applications.manage', 'organizer.vendors', 'organizer.layout', 'organizer.payments', 'organizer.messages',
        'organizer.story', 'organizer.closeout', 'organizer.design'] as $action) {
        $page->assertSee(route('marketplace.public.'.$action, $market->id));
    }
    $page->assertSee(route('marketplace.public.organizer.layout', $market->id).'#check-in')
        ->assertSee(route('marketplace.public.applications.manage', ['marketId' => $market->id, 'queue' => 'review']).'#review');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/organizer.html'), $page->getContent());
        config(['marketplace.profile' => 'markets']);
        $tent = $this->get($this->dashboard.'?date='.$market->id)->assertOk()->assertSee('3 confirmed')
            ->assertSee('data-tent-logo')->assertSee('Markets & Makers')->assertDontSee('Maker & Basket');
        File::put(storage_path('framework/testing/basket-review/tent-organizer.html'), $tent->getContent());
        config(['marketplace.profile' => null]);
        config(['marketplace.basket_design_preview' => false]);
        File::put(storage_path('framework/testing/basket-review/before-organizer.html'), $this->get($this->dashboard.'?date='.$market->id)->assertOk()->getContent());
        config(['marketplace.basket_design_preview' => true]);
    }

    $this->get($this->dashboard.'?date='.$draft->id)->assertOk()
        ->assertSee(route('marketplace.public.organizer.layout', $draft->id))->assertSee('Set up applications')
        ->assertDontSee('3 to review')->assertDontSee('$90 due')->assertDontSee('Public page')->assertDontSee('Share a market story');
    $this->get(route('marketplace.public.applications.manage', ['marketId' => $draft->id, 'settings' => 1]))->assertOk()
        ->assertSeeText('This date is a draft. Makers can’t apply here until the market team publishes it.')
        ->assertDontSeeText('View maker application');
    $this->get($this->dashboard.'?date='.$other->id)->assertNotFound();
    Http::assertNothingSent();
});

it('opens application settings for the selected listing-only date on either dashboard', function (bool $basket) {
    config(['marketplace.basket_design_preview' => $basket]);
    $event = ($this->event)('Open Air Market', '2027-04-24', 'published', $this->host);
    $call = MarketCall::create([
        'market_id' => $event->id, 'owner_id' => $this->host->id, 'mode' => 'listing', 'revision' => 1, 'details' => [],
    ]);
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $settings = route('marketplace.public.applications.manage', ['marketId' => $event->id, 'settings' => 1]);

    if ($basket && getenv('QUEUE_CAPTURE')) {
        $this->withVite();
    }
    $dashboard = $this->get($this->dashboard.'?date='.$event->id)->assertOk()
        ->assertSee($settings.'#settings')->assertSee('Set up applications')->assertSee('Listing only');
    $page = $this->get($settings)->assertOk()
        ->assertSee('How makers join this date')->assertDontSeeText('This date is a draft.')->assertSee('name="mode" value="hosted"', false);
    expect($page->getContent())->toMatch('/id="settings"\s+open\b/');
    expect($call->fresh()->mode)->toBe('listing');
    if ($basket && getenv('QUEUE_CAPTURE')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/organizer-queue-setup-dashboard.html', $dashboard->getContent());
        File::put($directory.'/organizer-queue-setup-settings.html', $page->getContent());
    }

    $this->from($settings)->post(route('marketplace.public.applications.configure', $event->id), [
        'mode' => 'hosted', 'revision' => $call->revision,
    ])->assertSessionHasNoErrors()->assertRedirect($settings);
    expect($call->fresh()->mode)->toBe('hosted');
    $this->get($this->dashboard.'?date='.$event->id)->assertOk()
        ->assertSee(route('marketplace.public.applications.manage', $event->id).'#review')
        ->assertDontSee('Set up applications')->assertDontSee($settings);
})->with([true, false]);

it('retains date navigation, attributed photos and past-event actions while preserving the original dashboard', function () {
    $event = ($this->event)('Winter Market', '2027-02-06', 'published', $this->host);
    $event->update(['cover_photo' => [
        'version' => (string) Str::uuid(), 'alt' => 'Stalls at sunrise', 'credit' => 'Hillside Studio',
        'source' => 'https://example.test/winter', 'scope' => 'event',
    ]]);
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $this->get($this->dashboard)->assertOk()->assertSee('No upcoming dates')->assertSee('Past dates')
        ->assertDontSee('mb-date-actions')->assertDontSee('popovertarget="mb-choose-date"', false);
    $past = $this->dashboard.'?when=past&date='.$event->id;
    $this->get($past)->assertOk()->assertSee('Winter Market')->assertSee('Hillside Studio')
        ->assertSee('Stalls at sunrise')->assertSee('Write a recap')->assertDontSee('Find a maker to invite');
    config(['marketplace.basket_design_preview' => false]);
    $this->get($past)->assertOk()->assertSee('Market dashboard')->assertSee('class="desk-links"', false)
        ->assertDontSee('data-basket-preview')->assertDontSee('mb-date-actions');
});

it('ranks all authorized dates before paging, filters to an exact event and clears completed work', function () {
    foreach (range(1, 12) as $index) {
        $date = ($this->event)('Spring Market '.$index, now()->addWeeks($index)->toDateString(), 'published', $this->host);
        $date->update(['name' => 'Spring Market']);
        $dates[$index] = $date;
    }
    $private = ($this->event)('Not my market', '2027-03-16', 'published', $this->other);
    ($this->seat)($private, ['fee_cents' => 2800, 'due_on' => '2027-02-01']);
    ($this->submission)($dates[1], 'private-review');
    ($this->seat)($dates[2], ['fee_cents' => 2000, 'due_on' => '2027-03-16']);
    ($this->seat)($dates[3], ['fee_cents' => 1000, 'booth' => null]);
    $late = ($this->seat)($dates[12], ['fee_cents' => 3200, 'paid_cents' => 200, 'due_on' => '2027-03-14']);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $all = $this->get($this->dashboard)->assertOk()->assertSee('1 overdue')->assertSee('Mon, Jun 7 · 10:00 am EDT')->assertSee('Tools for Mar 22')
        ->assertDontSee('Not my market')->assertDontSee('private@example.test')->assertDontSee('Private booth name')
        ->assertDontSee('Private shop statement')->assertSee('More tasks')->assertSee('page=2#mb-choose-date');
    expect($all->viewData('organizerHome')['lead'])->toMatchArray(['id' => $dates[12]->id, 'kind' => 'payments',
        'url' => route('marketplace.public.organizer.vendors', ['marketId' => $dates[12]->id, 'filter' => 'unpaid']).'#records']);
    expect($all->viewData('organizerHome')['rows']->pluck('id')->all())->toBe([$dates[2]->id, $dates[1]->id, $dates[3]->id]);
    expect($all->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->get($all->viewData('markets')->nextPageUrl())->assertOk()->assertSee($this->dashboard.'?date='.$dates[12]->id);
    $this->get($all->viewData('organizerHome')['rows']->nextPageUrl())->assertOk()->assertSee('Previous tasks')->assertSee('1 overdue');
    $first = $this->get($this->dashboard.'?date='.$dates[1]->id)->assertOk()
        ->assertSee('data-organizer-all')->assertSee('Review applications')->assertDontSee('overdue');
    expect($first->viewData('organizerHome')['lead']['url'])->toBe(route('marketplace.public.applications.manage',
        ['marketId' => $dates[1]->id, 'queue' => 'review']).'#review');
    $this->get($first->viewData('organizerHome')['lead']['url'])->assertOk()->assertSee('private-review');
    $this->get($this->dashboard.'?date='.$dates[12]->id)->assertOk()->assertSee('1 overdue')->assertDontSee('Review applications');
    $this->get($this->dashboard.'?date='.$dates[3]->id)->assertOk()->assertSee('1 unpaid booth balance')->assertDontSee('overdue');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/organizer-home-all.html', $all->getContent());
        File::put($directory.'/organizer-home-filtered.html', $first->getContent());
    }
    $late->update(['paid_cents' => 3200]);
    $refreshed = $this->get($this->dashboard)->assertOk()->assertDontSee('overdue');
    expect($refreshed->viewData('organizerHome')['lead']['id'])->toBe($dates[2]->id);
    $dates[2]->organizers()->update(['status' => 'revoked']);
    $this->get($refreshed->viewData('organizerHome')['lead']['url'])->assertNotFound();
    expect($this->get($this->dashboard)->viewData('organizerHome')['lead']['kind'])->toBe('review');
    Http::assertNothingSent();
});

it('opens the exact unpaid list for active invited and confirmed vendors with balances', function () {
    $date = ($this->event)('Garden market', '2027-03-19', 'published', $this->host);
    $expected = [];
    foreach (['invited', 'confirmed', 'declined', 'cancelled'] as $status) {
        $vendor = ($this->seat)($date, ['status' => $status, 'fee_cents' => 2500, 'paid_cents' => 200]);
        if (in_array($status, ['invited', 'confirmed'], true)) {
            $expected[] = $vendor->id;
        }
    }
    ($this->seat)($date, ['fee_cents' => 1000, 'paid_cents' => 1000]);
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $page = $this->get($this->dashboard)->assertOk()->assertSee('2 unpaid booth balances')->assertSee('View balances')
        ->assertSee(route('marketplace.public.organizer.payments', $date->id))->assertDontSee('overdue');
    $link = $page->viewData('organizerHome')['lead']['url'];
    expect($link)->toBe($this->dashboard.'/markets/'.$date->id.'/vendors?filter=unpaid#records');
    $desk = $this->get($link)->assertOk()->assertSee('id="records"', false);
    expect($desk->viewData('vendors')->pluck('id')->all())->toBe($expected);
});

it('uses overnight check-in ahead of real deadlines and merges the vendor and public roster once', function () {
    $night = ($this->event)('Night Market', '2027-03-14', 'published', $this->host);
    $night->update(['starts_at' => now()->subHours(12), 'ends_at' => now()->addHour()]);
    $other = ($this->event)('Spring Fair', '2027-03-16', 'published', $this->host);
    ($this->seat)($other, ['fee_cents' => 2600, 'due_on' => '2027-03-14']);
    $shop = Maker::create(['name' => 'Clay', 'slug' => 'clay', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Pottery']);
    $night->makers()->attach($shop->id, ['status' => 'approved', 'booth' => 'B2']);
    ($this->seat)($night, ['maker_id' => $shop->id, 'booth' => null, 'details' => ['forms' => ['license' => 'needed', 'permit' => 'received']]]);
    ($this->seat)($night, ['status' => 'invited', 'booth' => null]);
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $all = $this->get($this->dashboard)->assertOk()->assertSee('In progress')->assertSee('1 vendor to check in')
        ->assertSee('1 missing form')->assertDontSee('1 booth to assign');
    $map = route('marketplace.public.organizer.layout', $night->id);
    expect($all->viewData('organizerHome')['lead'])->toMatchArray(['kind' => 'check-in', 'url' => $map.'#check-in']);
    $key = 'm'.$shop->id;
    $row = app(MarketLayout::class)->roster($night)[$key];
    $this->post($map.'/check-in', ['key' => $key, 'admission' => $row['admission'], 'version' => 0, 'present' => 1])->assertRedirect();
    $done = $this->get($this->dashboard)->assertOk()->assertDontSee('to check in')->assertSee('1 of 1 here');
    expect($done->viewData('organizerHome')['lead']['url'])->toBe(route('marketplace.public.organizer.vendors',
        ['marketId' => $night->id, 'filter' => 'forms']).'#records');
    $this->travel(61)->minutes();
    expect($this->get($this->dashboard)->viewData('organizerHome')['lead']['id'])->toBe($other->id);
});

it('excludes personal reviews, canceled and replaced dates without hiding authorized records', function () {
    $open = ($this->event)('Quiet market', '2027-03-19', 'published', $this->host);
    $old = ($this->event)('Replaced fair', '2027-03-22', 'published', $this->host);
    $old->update(['superseded_by_market_id' => $open->id]);
    ($this->seat)($old, ['booth' => null]);
    ($this->submission)($open, 'my-application', $this->host);
    $member = ($this->submission)($open, 'team-application');
    $this->host->memberships()->create(['maker_id' => $member->maker_id, 'role' => 'staff', 'active' => true]);
    foreach (['venue', 'market'] as $kind) {
        $cancelled = ($this->event)('Canceled '.$kind, '2027-03-20', 'published', $this->host);
        ($this->seat)($cancelled, ['booth' => null, 'fee_cents' => 2500, 'due_on' => '2027-03-13']);
        MarketSource::create(['market_id' => $cancelled->id, 'source_key' => 'local:pin:'.$cancelled->id,
            'source_url' => 'https://events.example.test', 'venue_slug' => 'pendleton-village-green',
            'verified_on' => now()->toDateString(), 'content_hash' => hash('sha256', $kind)]);
        $key = $kind === 'venue' ? 'venue:pendleton-village-green' : 'market:'.$cancelled->id;
        app(MarketNotices::class)->save($key, $kind === 'venue' ? 0 : $cancelled->id,
            ['notice_for' => $cancelled->id, 'notice_type' => 'cancelled', 'notice_text' => 'Closed for weather.'], false);
    }
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $this->get($this->dashboard)->assertOk()->assertSee('No open tasks')->assertSee('Quiet market')->assertDontSee('Replaced fair')
        ->assertDontSee('data-organizer-lead')->assertDontSee('overdue')->assertDontSee('Review applications');
    $this->get($this->dashboard.'?date='.$cancelled->id)->assertOk()->assertSee('Market records')->assertSee('Post update')
        ->assertDontSee('data-organizer-lead')->assertDontSee('No open tasks');
    $this->get($this->dashboard.'?date='.$old->id)->assertNotFound();
});

it('keeps vendor channels and shopper mail scoped to the current organizer without marking anything read', function () {
    $date = ($this->event)('Town market', '2027-03-24', 'published', $this->host);
    $shopper = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $thread = app(MarketOrganizerChat::class)->send($shopper, $date->id, null, [
        'body' => 'Private shopper question', 'request_id' => (string) Str::uuid(),
    ]);
    MarketOrganizer::create(['identity_id' => $this->other->id, 'market_id' => $date->id, 'status' => 'approved', 'requested_name' => $date->name]);
    $this->withSession(['marketplace_identity' => $this->other->id])->get($this->dashboard)->assertOk()
        ->assertSee('No open tasks')->assertDontSee('unread shopper');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->dashboard)->assertOk()
        ->assertSee('1 unread shopper message')->assertDontSee('Private shopper question')->assertDontSee($shopper->email);
    $this->get($this->dashboard)->assertSee('1 unread shopper message');
    $this->get(route('marketplace.public.account.market-chat', $thread))->assertOk();
    $this->get($this->dashboard)->assertDontSee('unread shopper message');

    $shop = Maker::create(['name' => 'Potter', 'slug' => 'potter', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Pots']);
    $seat = ($this->seat)($date, ['maker_id' => $shop->id]);
    $room = route('marketplace.public.organizer.messages', ['marketId' => $date->id, 'channel' => 'shop_'.$seat->id]);
    $this->withSession(['marketplace_identity' => $this->other->id])
        ->post($room, ['action' => 'send', 'body' => 'Private stall note', 'nonce' => (string) Str::uuid()])->assertRedirect();
    $this->get($this->dashboard)->assertDontSee('Unread vendor messages');
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $page = $this->get($this->dashboard)->assertOk()->assertSee('Unread vendor messages')
        ->assertDontSee('Private stall note')->assertDontSee('awaiting a reply');
    expect($page->viewData('organizerHome')['lead']['url'])->toBe($room);
    $this->get($this->dashboard)->assertSee('Unread vendor messages');
    $seat->update(['status' => 'invited']);
    $this->get($this->dashboard)->assertDontSee('Unread vendor messages');
    $this->get($room)->assertForbidden();
    $seat->update(['status' => 'confirmed']);
    $entry = Operation::where('kind', 'mm_room_shop_'.$seat->id)->sole();
    $this->post($room, ['action' => 'read', 'entry' => $entry->id])->assertRedirect();
    $this->get($this->dashboard)->assertSee('No open tasks')->assertDontSee('Unread vendor messages');
});

it('shows a retry instead of clearing work when a protected source cannot be read', function () {
    Exceptions::fake([DecryptException::class]);
    $date = ($this->event)('Sunday market', '2027-03-21', 'published', $this->host);
    $entry = ($this->submission)($date, 'first');
    $url = $this->dashboard.'?date='.$date->id;
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $this->get($url)->assertSee('Review applications');
    $encrypted = $entry->getRawOriginal('submission');
    DB::table('marketplace_maker_applications')->where('id', $entry->id)->update(['submission' => 'unreadable fixture']);
    $this->get($url)->assertOk()->assertSee('Tasks couldn’t load')->assertSee('Try again')->assertSee($url)
        ->assertSee('More tools')->assertDontSee('No open tasks')->assertDontSee('None pending')->assertDontSee('0 confirmed');
    Exceptions::assertReported(DecryptException::class);
    DB::table('marketplace_maker_applications')->where('id', $entry->id)->update(['submission' => $encrypted]);
    $this->get($url)->assertOk()->assertSee('Review applications')->assertDontSee('Try again');
});

it('keeps dashboard query counts bounded across one, twelve and fifty assigned dates', function () {
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $results = [];
    foreach (range(1, 50) as $index) {
        $date = ($this->event)('Market '.$index, now()->addDays($index)->toDateString(), 'published', $this->host);
        ($this->submission)($date, 'studio-'.$index);
        ($this->seat)($date, ['fee_cents' => 1000, 'booth' => null, 'details' => ['forms' => ['license' => 'needed']]]);
        if (! in_array($index, [1, 12, 50], true)) {
            continue;
        }
        $this->get($this->dashboard)->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $start = hrtime(true);
        try {
            $response = $this->get($this->dashboard)->assertOk();
            $elapsed = (hrtime(true) - $start) / 1000000;
            $results[$index] = count(DB::getQueryLog());
            if (getenv('ORGANIZER_HOME_PROFILE')) {
                fwrite(STDERR, sprintf("%d dates, %d queries, %.1f ms\n", $index, $results[$index], $elapsed));
            }
        } finally {
            DB::disableQueryLog();
        }
        $tasks = $response->viewData('organizerHome');
        expect($tasks['rows']->total())->toBe($index * 4 - 1)
            ->and($tasks['rows']->count())->toBe(3)
            ->and($tasks['lead']['kind'])->toBe('review');
    }
    expect(max($results) - min($results))->toBeLessThanOrEqual(1);
});
