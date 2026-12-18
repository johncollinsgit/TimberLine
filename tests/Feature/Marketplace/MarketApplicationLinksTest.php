<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\PickupLocation;
use App\Models\User;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 1, 3)->setTime(15, 0));
    $staff = User::factory()->create();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->host = 'https://marketsandmakers.test';
    $this->venue = $this->host.'/markets/venues/pendleton-village-green';
    $this->portal = 'https://www.travelersrestfarmersmarket.com/vendor-portal';
    $this->organizer = Identity::create(['email' => 'coordinator@example.test', 'active' => true]);
    $this->addDate = function (int $days, ?string $venue = 'pendleton-village-green') use ($staff) {
        $date = Market::create(['name' => 'Winter Market '.$days, 'slug' => 'winter-date-'.$days, 'status' => 'published', 'address' => 'Test park',
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHours(3),
            'created_by' => $staff->id, 'timezone' => 'America/New_York']);
        if ($venue) {
            MarketSource::create(['market_id' => $date->id, 'source_key' => 'calendar:'.$days, 'source_url' => 'https://example.test',
                'verified_on' => now()->toDateString(), 'venue_slug' => $venue, 'content_hash' => hash('sha256', $date->slug)]);
        }
        MarketOrganizer::create(['identity_id' => $this->organizer->id, 'market_id' => $date->id,
            'requested_name' => $date->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);

        return $date;
    };
});

it('uses the official TR portal until a published date has a managed call and opens the real application', function () {
    $date = ($this->addDate)(7, TravelersRest::VENUE);
    $this->get($this->host.'/Tr')->assertOk()->assertSee($this->portal)->assertDontSee('application-state');
    $manage = $this->host.'/organizer/markets/'.$date->id.'/applications';
    $this->withSession(['marketplace_identity' => $this->organizer->id])->post($manage.'/settings',
        ['revision' => 0, 'mode' => 'hosted', 'closes_at' => '2027-01-08T12:30'])->assertRedirect()->assertSessionHasNoErrors();
    $this->flushSession();
    $apply = $this->host.'/markets/'.$date->id.'/apply';
    foreach (['/Tr', '/markets/'.$date->slug] as $path) {
        $page = $this->get($this->host.$path)->assertOk()->assertSee('Vendor applications')->assertSee('Open')
            ->assertSee('Apply by Jan 8, 12:30 pm EST')->assertSee('Apply as a maker')->assertSee($apply)
            ->assertDontSee($this->portal);
        expect(substr_count($page->getContent(), 'href="'.$apply.'"'))->toBe(1);
    }
    $this->get($apply)->assertOk()->assertSee('Before you apply')->assertSee('Sign in or start a maker profile');
    $this->travel(6)->days();
    $this->get($this->host.'/Tr')->assertOk()->assertSee('Applications closed')->assertDontSee($apply)->assertDontSee($this->portal);
});

it('shows only this venue’s relevant calls including dates beyond the first three schedule entries', function () {
    $applications = app(MarketApplications::class);
    $applications->configure(($this->addDate)(1)->id, $this->organizer, ['revision' => 0, 'mode' => 'listing']);
    $this->get($this->venue)->assertOk()->assertDontSee('Vendor applications')->assertDontSee($this->portal);
    $applications->configure(($this->addDate)(2)->id, $this->organizer, ['revision' => 0, 'mode' => 'invite']);
    $external = ($this->addDate)(3);
    $url = 'https://forms.example.test/apply?date=3';
    $applications->configure($external->id, $this->organizer, ['revision' => 0, 'mode' => 'external', 'url' => $url]);
    $hosted = ($this->addDate)(4);
    $applications->configure($hosted->id, $this->organizer, ['revision' => 0, 'mode' => 'hosted']);
    $other = ($this->addDate)(5, null);
    $applications->configure($other->id, $this->organizer, ['revision' => 0, 'mode' => 'hosted']);
    $this->get($this->venue)->assertOk()->assertSee('By invitation only')->assertSee($url)
        ->assertSee('/markets/'.$hosted->id.'/apply')->assertDontSee('/markets/'.$other->id.'/apply');
    $this->get($this->host.'/markets/'.$other->slug)->assertOk()->assertSee('/markets/'.$other->id.'/apply')
        ->assertDontSee('/markets/'.$hosted->id.'/apply')->assertDontSee($url);
    MarketCall::findOrFail($external->id)->update(['details' => ['url' => 'https://user:password@example.test/form']]);
    $this->get($this->host.'/markets/'.$external->slug)->assertOk()->assertDontSee('password@example.test')->assertDontSee('Vendor applications');
});

it('hides unapproved, inactive and started calls', function () {
    $date = ($this->addDate)(1);
    app(MarketApplications::class)->configure($date->id, $this->organizer, ['revision' => 0, 'mode' => 'hosted']);
    $date->organizers()->update(['status' => 'revoked']);
    $this->get($this->venue)->assertOk()->assertDontSee('Vendor applications');
    $date->organizers()->update(['status' => 'approved']);
    $this->organizer->update(['active' => false]);
    $this->get($this->venue)->assertOk()->assertDontSee('Vendor applications');
    $this->organizer->update(['active' => true]);
    $this->get($this->venue)->assertOk()->assertSee('Vendor applications');
    $this->travel(25)->hours();
    $this->get($this->venue)->assertOk()->assertSee($date->name)->assertDontSee('Vendor applications');
});

it('suppresses application, save, calendar and pickup actions only for the date with a cancellation notice', function () {
    $date = ($this->addDate)(3);
    $other = ($this->addDate)(4);
    $location = PickupLocation::create(['name' => 'Window', 'address' => 'Main Street', 'instructions' => 'Tent 4',
        'shopify_location_gid' => 'eb:market:guide', 'active' => true]);
    $date->update(['pickup_location_id' => $location->id]);
    foreach ([$date, $other] as $event) {
        app(MarketApplications::class)->configure($event->id, $this->organizer, ['revision' => 0, 'mode' => 'hosted']);
    }
    $url = $this->host.'/markets/'.$date->slug;
    $this->get($url)->assertOk()->assertSee('Vendor applications')->assertSee('Add to Google Calendar')
        ->assertSee('Sign in to save this event')->assertSee('Reserve for event pickup');
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$date->id, $date->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    $this->get($url)->assertOk()->assertSee('Weather closure')->assertDontSee('Vendor applications')
        ->assertDontSee('Add to Google Calendar')->assertDontSee('Sign in to save this event')->assertDontSee('Reserve for event pickup');
    $this->get($this->venue)->assertOk()->assertSee('/markets/'.$other->id.'/apply')->assertDontSee('/markets/'.$date->id.'/apply');
    expect(MarketCall::findOrFail($date->id)->accepting($date))->toBeTrue();
});
