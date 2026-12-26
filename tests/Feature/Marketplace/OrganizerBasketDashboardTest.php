<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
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
