<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\CoordinatorAccess;
use App\Services\Marketplace\MarketplaceEventAlerts;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MarketSeries;
use App\Services\Marketplace\PickupDisruptions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->retry = false;
    Http::fake(['api.sendgrid.com/*' => fn () => $this->retry ? Http::response([], 429) : Http::response([], 202, ['X-Message-Id' => 'local']),
        'api.twilio.com/*' => Http::response(['sid' => 'SMfixture'], 201)]);
    $this->travelTo(now()->setDate(2027, 1, 6)->setTime(14, 0));
    $this->withoutVite();
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->owner->id],
        'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.basket_design_preview' => true, 'marketplace.support_phone' => '+12025550128', 'marketplace_alerts.from' => 'alerts@example.test',
        'marketplace_alerts.email_enabled' => true, 'marketplace_alerts.sms_enabled' => true, 'marketplace_alerts.messaging_service' => 'MG'.str_repeat('a', 32),
        'marketplace_alerts.account' => 'AC'.str_repeat('b', 32), 'marketplace_alerts.token' => 'fixture', 'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->shop = Maker::create(['name' => 'Meadow Ceramics', 'slug' => 'meadow', 'city' => 'Seneca', 'status' => 'approved', 'story' => 'Clay cups']);
    $this->event = Market::create(['name' => 'Winter Market', 'slug' => 'winter-market', 'status' => 'published', 'address' => 'Town Square',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'timezone' => 'America/New_York', 'created_by' => $this->owner->id]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $this->vendor = Identity::create(['email' => 'vendor@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'member@example.test', 'active' => true]);
    $this->asUser = fn ($user) => $this->withSession(['marketplace_identity' => $user->id]);
    $this->grant = MarketOrganizer::create(['market_id' => $this->event->id, 'requested_name' => $this->event->name, 'status' => 'approved', 'identity_id' => $this->host->id]);
    Membership::create(['identity_id' => $this->vendor->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $this->seat = VendorAccount::create(['market_id' => $this->event->id, 'name' => $this->shop->name, 'maker_id' => $this->shop->id, 'status' => 'confirmed']);
    $this->site = 'https://marketsandmakers.test';
    $this->public = $this->site.'/markets/'.$this->event->id.'/questions/public';
    $this->private = $this->site.'/markets/'.$this->event->id.'/questions/vendors';
    $this->weather = $this->site.'/organizer/markets/'.$this->event->id.'/weather';
    $this->ask = ['action' => 'ask', 'nonce' => Str::uuid()->toString(), 'body' => 'Is the south gate open?'];
    $this->alert = ['action' => 'preview', 'audience' => 'everyone', 'body' => 'Rain delay. Open at 10 a.m.'];
    DB::table('marketplace_alert_phones')->insert(['identity_id' => $this->vendor->id, 'phone' => Crypt::encryptString('+12025550122'),
        'consented_at' => now()->subDay(), 'events_at' => now()->subHour()]);
});

it('keeps date questions open to visitors, signed-in replies official only for staff and vendor access current', function () {
    $this->get($this->site.'/markets/winter-market')->assertOk()->assertSee($this->public);
    $this->get($this->public)->assertOk()->assertSee('Sign in to ask')->assertDontSee('Vendor Q');
    $this->get($this->private)->assertForbidden();
    $this->post($this->public, $this->ask)->assertForbidden();
    ($this->asUser)($this->member)->post($this->private, $this->ask)->assertForbidden();
    $this->post($this->public, $this->ask + ['team' => 1])->assertRedirect();
    $this->post($this->public, $this->ask)->assertRedirect();
    $entry = Operation::where('kind', 'mm_room_qa_public')->sole();
    $this->get($this->public.'?unanswered=1')->assertSee('south gate')->assertDontSee('Official organizer');
    ($this->asUser)($this->vendor)->post($this->private, [...$this->ask, 'body' => 'Which loading dock?'])->assertRedirect();
    $private = Operation::where('kind', 'mm_room_qa_vendors')->sole();
    expect($private->getRawOriginal('payload'))->not->toContain('loading dock');
    $this->get($this->public.'?q=loading')->assertDontSee('Which loading dock?');
    $this->get($this->private.'?q=loading')->assertSee('Which loading dock?')->assertDontSee('vendor@example.test');
    $reply = ['entry' => $entry->id, 'body' => 'South gate opens at eight.', 'action' => 'reply', 'nonce' => Str::uuid()->toString()];
    ($this->asUser)($this->host)->post($this->private, $reply)->assertNotFound();
    $this->post($this->public, $reply)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->public.'?unanswered=1')->assertDontSee('south gate');
    $this->get($this->public.'?q=eight')->assertSee('Official organizer')->assertSee('opens at eight');
    $this->seat->update(['status' => 'invited']);
    ($this->asUser)($this->vendor)->get($this->private)->assertForbidden();
    $this->post($this->private, $this->ask)->assertForbidden();
    $this->post($this->public, ['action' => 'report', 'entry' => $entry->id])->assertRedirect();
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'market.message_reported', 'subject_id' => $entry->id]);
    $this->assertDatabaseCount('marketplace_customer_notifications', 0);
});

it('returns visitors to the dated discussion after login and checks access on every private link', function () {
    $password = 'local-weather-fixture';
    IdentityFactor::create(['identity_id' => $this->vendor->id, 'version' => 1, 'password_hash' => Hash::make($password)]);
    $public = 'questions-public-'.$this->event->id;
    $private = 'questions-vendors-'.$this->event->id;
    $this->get($this->site.'/account?role=customer&return_to='.$public)->assertOk()->assertSee('value="'.$public.'"', false);
    $this->post($this->site.'/account/password', ['email' => $this->vendor->email, 'password' => $password, 'role' => 'customer', 'return_to' => $public])
        ->assertRedirect($this->public);
    $this->get($this->site.'/account?role=customer&return_to='.$private)->assertRedirect($this->private);
    $this->seat->delete();
    $this->get($this->site.'/account?role=customer&return_to='.$private)->assertRedirect($this->site.'/markets');
});

it('opens the private board after a hosted confirmation before the vendor desk creates an account', function () {
    $this->seat->delete();
    $this->event->makers()->attach($this->shop->id, ['status' => 'approved']);
    ($this->asUser)($this->vendor)->get($this->private)->assertForbidden();
    $application = MakerApplication::create(['id' => MakerApplication::keyFor($this->event->id, $this->shop->id),
        'market_id' => $this->event->id, 'maker_id' => $this->shop->id, 'revision' => 2, 'status' => 'offered', 'submission' => []]);
    $this->get($this->private)->assertForbidden();
    $application->update(['status' => 'confirmed', 'confirmed_at' => now()]);
    $this->get($this->private)->assertOk()->assertSee('Private vendor questions');
    $this->event->makers()->detach();
    $this->get($this->private)->assertForbidden();
    $this->event->makers()->attach($this->shop->id, ['status' => 'approved']);
    VendorAccount::create(['market_id' => $this->event->id, 'name' => $this->shop->name, 'maker_id' => $this->shop->id, 'status' => 'cancelled']);
    $this->get($this->private)->assertForbidden();
});

it('saves only an authorized official answer to the matching series FAQ', function () {
    $access = app(CoordinatorAccess::class);
    $organization = $access->group($this->owner, 'Town');
    $series = $access->group($this->owner, 'Saturdays', $organization->id);
    $access->attach($this->owner, $series->id, [$this->event->id]);
    $access->assign($this->owner, $this->host->id, 'series:'.$series->id, false);
    ($this->asUser)($this->vendor)->post($this->private, $this->ask)->assertRedirect();
    $entry = Operation::where('kind', 'mm_room_qa_vendors')->sole();
    ($this->asUser)($this->host)->post($this->private, ['action' => 'reply', 'nonce' => Str::uuid()->toString(), 'entry' => $entry->id, 'body' => 'Use dock two.'])->assertRedirect();
    $save = ['action' => 'faq', 'entry' => Operation::where('kind', 'mm_room_qa_vendors')->max('id')];
    $this->post($this->public, $save)->assertNotFound();
    $this->post($this->private, $save)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->private, $save)->assertRedirect();
    expect(app(MarketSeries::class)->settings($this->event)['vendor_faq'])->toBe('Use dock two.');
    $this->get($this->public)->assertDontSee('dock two');
    ($this->asUser)($this->vendor)->get($this->private)->assertSee('Vendor FAQ')->assertSee('dock two');
    $this->post($this->private, $save)->assertForbidden();
});

it('previews opt-ins, deduplicates roles and retries only refused alerts without changing bookings', function () {
    foreach ([$this->member, $this->vendor] as $person) {
        DB::table('marketplace_market_rsvps')->insert(['identity_id' => $person->id, 'market_id' => $this->event->id, 'going_at' => now()]);
    }
    DB::table('marketplace_saved_events')->insert(['identity_id' => $this->vendor->id, 'market_id' => $this->event->id,
        'email_change_watch' => 'watch', 'saved_at' => now(), 'maker_ids' => '[]']);
    ($this->asUser)($this->vendor)->post($this->weather, $this->alert)->assertForbidden();
    ($this->asUser)($this->host)->get($this->weather)->assertOk();
    $preview = $this->post($this->weather, $this->alert)->assertOk()->viewData('preview');
    expect($preview['people'])->toBe(3)->and($preview['text'])->toBe(1)->and($preview['email'])->toBe(1);
    $send = [...$this->alert, 'action' => 'send', 'proof' => $preview['proof']];
    $this->post($this->weather, [...$send, 'body' => 'Changed'])->assertSessionHasErrors('proof');
    $this->post($this->weather, $send)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->weather, $send)->assertRedirect();
    $this->assertDatabaseCount('marketplace_customer_notifications', 3);
    $this->get($this->site.'/markets/winter-market')->assertSee('Rain delay');
    Http::assertNothingSent();
    $this->retry = true;
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(2);
    $this->retry = false;
    app(MarketplaceEventAlerts::class)->run();
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(3);
    expect($this->event->refresh()->status)->toBe('published');
    $this->assertDatabaseCount('marketplace_alert_deliveries', 2);
});

it('protects vendor setup on public pages, after access changes and after an SMS opt-out', function () {
    $alert = [...$this->alert, 'audience' => 'vendors', 'body' => 'Meet at private dock B.'];
    $preview = ($this->asUser)($this->host)->post($this->weather, $alert)->assertOk()->viewData('preview');
    expect($preview['people'])->toBe(1);
    $send = [...$alert, 'action' => 'send', 'proof' => $preview['proof']];
    $this->post($this->weather, $send)->assertRedirect();
    $this->get($this->site.'/markets/winter-market')->assertDontSee('private dock');
    $this->get($this->public)->assertDontSee('private dock');
    $this->get($this->private)->assertSee('private dock');
    $inbox = app(MarketplaceNotifications::class);
    expect($inbox->inbox($this->vendor)->first()->message)->not->toContain('private dock');
    DB::table('marketplace_alert_phones')->update(['events_at' => null]);
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $this->seat->delete();
    expect($inbox->inbox($this->vendor)->count())->toBe(0);
    $this->post($this->weather, $send)->assertSessionHasErrors('proof');
    $this->grant->update(['status' => 'denied']);
    $this->post($this->weather, $send)->assertForbidden();
});

it('requires a fresh preview for exactly this date and rechecks permission under lock', function () {
    $impacts = new class
    {
        public string $version = 'original';

        public int $calls = 0;

        public function preview(Market $date): array
        {
            return ['orders' => 3, 'booths' => 9, 'revision' => $this->version];
        }

        public function cancel(Market $date, Identity $identity): void
        {
            $this->calls++;
        }
    };
    app()->instance(PickupDisruptions::class, $impacts);
    $path = $this->site.'/organizer/markets/'.$this->event->id.'/cancel';
    $access = app(CoordinatorAccess::class);
    $scope = 'date:'.$this->event->id;
    ($this->asUser)($this->host)->get($path)->assertForbidden();
    $access->assign($this->owner, $this->host->id, $scope, true);
    $page = $this->get($path)->assertOk()->assertSee('Winter Market')->assertSee('Booth cancellation policy')
        ->assertSee('<dd>3</dd>', false)->assertSee('<dd>9</dd>', false);
    $form = ['proof' => $page->viewData('proof'), 'expires' => $page->viewData('expires'), 'confirm' => 1];
    $this->post($path, [...$form, 'confirm' => 0])->assertSessionHasErrors('confirm');
    $impacts->version = 'new order';
    $this->post($path, $form)->assertSessionHasErrors('proof');
    $impacts->version = 'original';
    $this->event->update(['address' => 'Other location']);
    $this->post($path, $form)->assertSessionHasErrors('proof');
    $fresh = $this->get($path)->assertOk();
    $form['proof'] = $fresh->viewData('proof');
    $access->assign($this->owner, $this->host->id, $scope, false);
    $this->post($path, $form)->assertForbidden();
    $access->assign($this->owner, $this->host->id, $scope, true);
    $this->travel(11)->minutes();
    $this->post($path, $form)->assertSessionHasErrors('proof');
    expect($impacts->calls)->toBe(0);
    $fresh = $this->get($path)->assertOk();
    $this->post($path, ['confirm' => 1, 'proof' => $fresh->viewData('proof'), 'expires' => $fresh->viewData('expires')])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($impacts->calls)->toBe(1);
    Http::assertNothingSent();
});

function discussionPickup($test, string $kind = 'resellable', array $details = [], string $state = 'reserved'): EventPickupLine
{
    $market = $test->event;
    if (! $market->pickup_location_id) {
        $location = PickupLocation::create(['name' => $market->name, 'active' => true, 'address' => $market->address,
            'instructions' => 'Town Square', 'shopify_location_gid' => 'eb:market:'.$market->id]);
        $market->update(['pickup_location_id' => $location->id]);
    }
    $group = 'pickup:'.$market->pickup_location_id;
    $uuid = Str::uuid()->toString();
    $checkout = Checkout::create(['uuid' => $uuid, 'session_hash' => hash('sha256', $uuid),
        'group_key' => $group, 'status' => 'paid', 'snapshot' => ['lines' => [], 'pickup' => $market->pickupLocation->only(['id', 'name', 'address', 'instructions'])],
        'expires_at' => now()->addDay()]);
    $order = Order::create(['identity_id' => $test->member->id, 'checkout_id' => $checkout->id, 'provider' => 'stripe',
        'provider_order_gid' => 'cs_test_'.$uuid, 'number' => 'MM-'.$checkout->id, 'customer' => ['email' => $test->member->email],
        'email_hash' => hash('sha256', $test->member->email), 'group_key' => $group, 'merchandise_cents' => 1200,
        'total_cents' => 1200, 'status' => 'paid', 'review_required' => false, 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => $test->shop->id, 'listing_id' => 1, 'provider_line_gid' => 'li_weather', 'title' => 'Cup',
        'quantity' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 960, 'rate_id' => 1]);

    return EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'organizer_assignment_id' => $test->grant->id,
        'organizer_identity_id' => $test->host->id, 'status' => $state, 'private_details' => $details,
        'terms' => ['market_id' => $market->id, 'kind' => $kind, 'market' => $market->name, 'address' => $market->address,
            'timezone' => $market->timezone, 'starts_at' => $market->starts_at->toIso8601String(), 'ends_at' => $market->ends_at->toIso8601String()],
        'reminder_at' => now(), 'resolve_at' => now()->addDays(2)]);
}

it('links a paid pickup buyer directly to their order without an RSVP and leaves the purchase intact', function () {
    $line = discussionPickup($this)->line;
    $order = $line->order;
    $preview = ($this->asUser)($this->host)->post($this->weather, $this->alert)->assertOk()->viewData('preview');
    expect($preview['people'])->toBe(3);
    $this->post($this->weather, [...$this->alert, 'proof' => $preview['proof'], 'action' => 'send'])->assertRedirect();
    $this->assertDatabaseHas('marketplace_customer_notifications', ['kind' => 'pickup_weather', 'identity_id' => $this->member->id, 'subject_id' => $order->id]);
    expect($order->refresh()->status)->toBe('paid')->and($line->eventPickup->status)->toBe('reserved');
    expect($line->eventPickup->private_details)->not->toHaveKey('cancelled_at');
});

it('cancels one date once, sets deadlines by item and protects started work, disputes and accepted alternatives', function () {
    $standard = discussionPickup($this);
    $personal = discussionPickup($this, 'personalized');
    $progress = discussionPickup($this, 'perishable', ['work_started_at' => now()->toIso8601String()]);
    $case = discussionPickup($this, 'resellable', ['dispute' => ['status' => 'open']]);
    $provider = discussionPickup($this);
    $provider->line->order->update(['review_required' => true, 'review_reason' => 'Provider review']);
    $replacement = discussionPickup($this, 'resellable', [], 'alternative_confirmed');
    $shipping = discussionPickup($this, 'resellable', [], 'shipping_paid');
    $this->seat->update(['fee_cents' => 7500, 'paid_cents' => 7500]);
    $url = $this->site.'/organizer/markets/'.$this->event->id.'/cancel';
    app(CoordinatorAccess::class)->assign($this->owner, $this->host->id, 'date:'.$this->event->id, true);
    $page = ($this->asUser)($this->host)->get($url)->assertOk();
    expect($page->viewData('impact')['orders'])->toBe(5)->and($page->viewData('impact')['booths'])->toBe(1);
    $payload = ['confirm' => 1, 'proof' => $page->viewData('proof'), 'expires' => $page->viewData('expires')];
    $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, $payload)->assertNotFound();
    expect($this->event->refresh()->status)->toBe('cancelled')->and((bool) $this->event->pickupLocation->active)->toBeFalse()
        ->and($standard->refresh()->private_details['refund_at'])->toBe(now()->utc()->addHours(48)->toIso8601String())
        ->and($personal->refresh()->private_details['refund_at'])->toBe(now()->utc()->toIso8601String())
        ->and($personal->resolve_at->equalTo(now()))->toBeTrue()
        ->and($progress->refresh()->private_details)->toHaveKey('cancelled_at')->not->toHaveKey('refund_at')
        ->and($case->refresh()->private_details)->not->toHaveKey('refund_at')
        ->and($provider->refresh()->private_details)->not->toHaveKey('refund_at')
        ->and($provider->line->order->review_reason)->toBe('Provider review')
        ->and($replacement->refresh()->private_details)->toBe([])->and($shipping->refresh()->private_details)->toBe([])
        ->and($replacement->line->order->review_required)->toBeFalse()->and($shipping->line->order->review_required)->toBeFalse();
    expect(Operation::where('kind', 'mm_booth_cancellation')->count())->toBe(1);
    Http::assertNothingSent();
});

it('preserves a shorter booked window until the opening time would actually cut into it', function () {
    $pickup = discussionPickup($this);
    $this->event->makers()->attach($this->shop->id, ['status' => 'approved']);
    $terms = $pickup->terms;
    $edit = function ($startsAt) {
        DB::transaction(function () use ($startsAt) {
            $original = $this->event->only(['starts_at', 'ends_at', 'address', 'status']);
            $this->event->update(['starts_at' => $startsAt]);
            $audit = \App\Models\Marketplace\Audit::create(['action' => 'market.saved', 'subject_id' => $this->event->id, 'identity_id' => $this->host->id]);
            app(PickupDisruptions::class)->changed($this->event, $audit, $original);
        });
    };
    $time = $this->event->starts_at;
    $edit($time->copy()->subHour());
    $this->event->pickupLocation->update(['instructions' => 'Opening an hour earlier.']);
    app(\App\Services\Marketplace\MarketplaceMarkets::class)->reviewPaidPickup($pickup->line->order);
    expect($pickup->line->order->fresh()->review_required)->toBeFalse()->and($pickup->refresh()->private_details)->toBe([]);
    $edit($time->copy()->addMinutes(30));
    expect($pickup->line->order->fresh()->heldForPickupChange())->toBeTrue()
        ->and($pickup->refresh()->private_details['changed_event']['starts_at'])->toBe($time->copy()->addMinutes(30)->toIso8601String())
        ->and($pickup->private_details)->not->toHaveKey('refund_at')->and($pickup->terms)->toBe($terms);
    Http::assertNothingSent();
});
