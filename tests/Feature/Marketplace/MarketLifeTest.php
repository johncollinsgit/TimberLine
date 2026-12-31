<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Mail::fake();
    Http::preventStrayRequests();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.monday_delivery' => false, 'marketplace_alerts.email_enabled' => false]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->site = 'https://marketsandmakers.test';
    $this->page = $this->site.'/account/my-markets';
    $this->member = Identity::create(['active' => true, 'email' => 'shopper@example.test']);
    $this->host = Identity::create(['active' => true, 'email' => 'host@example.test']);
    $this->memberSession = ['marketplace_identity' => $this->member->id];
    $actor = User::factory()->create()->id;
    $this->maker = Maker::create(['name' => 'West Hill Cups', 'slug' => 'west-hill', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clay']);
    $this->event = Market::create(['name' => 'Brushwood Market', 'slug' => 'brushwood', 'address' => 'Main Street, SC',
        'kind' => 'market', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3), 'timezone' => 'America/New_York',
        'status' => 'published', 'created_by' => $actor]);
    $this->event->makers()->attach($this->maker->id, ['status' => 'approved']);
    $this->grant = MarketOrganizer::create(['identity_id' => $this->host->id, 'market_id' => $this->event->id, 'requested_name' => 'Brushwood', 'status' => 'approved']);
    $this->campaign = LocalCampaign::create(['market_id' => $this->event->id, 'actor_id' => $actor, 'kind' => 'perk', 'title' => 'One linen wrap',
        'sponsor' => 'Linen House', 'description' => 'Visit the desk', 'funded_cents' => 200, 'cost_cents' => 100, 'threshold' => 1,
        'funding_reference' => 'proof-123', 'reference_hash' => hash_hmac('sha256', 'perk:proof-123', config('app.key')),
        'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $this->checkout = Checkout::create(['uuid' => Str::uuid()->toString(), 'session_hash' => hash('sha256', 'my-market-bag'), 'connection_id' => 1,
        'group_key' => 'pickup:7', 'status' => 'paid', 'snapshot' => ['lines' => []], 'expires_at' => now()->addDays(3)]);
    $this->order = Order::create(['identity_id' => $this->member->id, 'checkout_id' => $this->checkout->id, 'provider' => 'stripe',
        'provider_order_gid' => 'cs_123', 'number' => 'MM-33', 'customer' => ['email' => $this->member->email],
        'email_hash' => hash('sha256', $this->member->email), 'group_key' => 'pickup:7', 'merchandise_cents' => 4500,
        'total_cents' => 4500, 'currency' => 'USD', 'status' => 'paid', 'review_required' => false, 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $line = $this->order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'li_123', 'title' => 'Cup',
        'quantity' => 1, 'unit_price_cents' => 4500, 'maker_unit_cents' => 3600, 'rate_id' => 1, 'fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $this->event->id, 'organizer_assignment_id' => $this->grant->id,
        'organizer_identity_id' => $this->host->id, 'status' => 'collected', 'terms' => ['market_id' => $this->event->id],
        'collected_by' => $this->host->id, 'collected_at' => now(), 'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay()]);
});

afterEach(function () {
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

it('separates roundup, sponsor and passport consents and records only the acting member’s choices', function () {
    $path = $this->page.'/preferences';
    $this->get($this->page)->assertRedirect();
    $this->post($path, ['section' => 'passport', 'passport' => 1])->assertForbidden();
    $this->withSession($this->memberSession)->get($this->page)->assertOk()->assertSee('Delivery is paused')
        ->assertSee('role="switch"', false)->assertSee('/community/network#preferences')
        ->assertDontSee('value="1" checked', false)->assertDontSee('Collect stamp');
    $this->assertDatabaseCount('marketplace_market_preferences', 0);
    $this->post($path, ['section' => 'roundup', 'area' => 'TN'])->assertSessionHasErrors('area');
    $this->post($path, ['section' => 'roundup', 'area' => 'GA', 'mondays' => 'yes'])->assertSessionHasErrors('mondays');
    $this->post($path, ['section' => 'roundup', 'area' => 'NC', 'sponsors' => 1, 'passport' => 1, 'identity_id' => $this->host->id])->assertRedirect($this->page);
    $prefs = DB::table('marketplace_market_preferences');
    $saved = $prefs->sole();
    expect($saved->identity_id)->toBe($this->member->id)->and($saved->mondays_at)->toBeNull()
        ->and($saved->sponsors_at)->not->toBeNull()->and($saved->passport_at)->toBeNull();
    $this->get($this->page)->assertSee('name="sponsors" value="1" checked', false)
        ->assertDontSee('name="mondays" value="1" checked', false)->assertDontSee('name="passport" value="1" checked', false);
    $this->post($path, ['section' => 'passport', 'passport' => 1, 'mondays' => 1])->assertRedirect();
    expect($prefs->sole()->sponsors_at)->toBe($saved->sponsors_at)->and($prefs->sole()->area)->toBe('NC')->and($prefs->sole()->mondays_at)->toBeNull();
    $this->post($path, ['section' => 'roundup', 'mondays' => 1, 'area' => 'GA'])->assertRedirect();
    expect($prefs->sole()->sponsors_at)->toBeNull()->and($prefs->sole()->mondays_at)->not->toBeNull()->and($prefs->sole()->passport_at)->not->toBeNull();
    $this->get($this->page)->assertSee('name="mondays" value="1" checked', false)
        ->assertSee('name="passport" value="1" checked', false)->assertDontSee('name="sponsors" value="1" checked', false);
    if (getenv('MM_PREFERENCE_FIXTURES')) {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
        $directory = storage_path('framework/testing/mm-preferences');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/markets.html', $this->get($this->page)->assertOk()->getContent());
        $this->withoutVite();
    }
    expect(Audit::where('action', 'market.preferences.roundup')->latest('id')->first()->details)->toBe(['area' => 'GA', 'mondays' => true, 'sponsors' => false]);
    $this->post($path, ['section' => 'passport'])->assertRedirect();
    expect($prefs->sole()->passport_at)->toBeNull()->and($prefs->sole()->mondays_at)->not->toBeNull();
    config(['marketplace.monday_delivery' => true, 'marketplace_alerts.email_enabled' => true,
        'services.sendgrid.api_key' => 'test-only', 'marketplace_alerts.from' => 'markets@example.test']);
    $this->get($this->page)->assertOk()->assertDontSeeText('Delivery is paused.')
        ->assertSee('name="mondays" value="1" checked', false)->assertDontSee('name="passport" value="1" checked', false);
});

it('keeps receipt actions private and saves without signing up or overriding event reminders', function () {
    $receipt = $this->site.'/checkout/'.$this->checkout->uuid;
    $this->withSession(['marketplace_cart_owner' => 'my-market-bag'])->get($receipt)->assertOk()->assertSee('My Markets')->assertDontSee('Follow maker');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($receipt)->assertOk()->assertDontSee('Save market');
    $this->get($this->page)->assertOk()->assertDontSee('West Hill Cups');
    $this->withSession($this->memberSession)->get($receipt)->assertOk()->assertSee('Follow maker')->assertSee('Save market');
    $this->get($this->site.'/account')->assertOk()->assertSee($this->page);
    $save = $this->page.'/save/'.$this->event->id;
    $follow = $this->page.'/follow/'.$this->maker->id;
    $this->post($save, ['text_reminder' => 1])->assertRedirect($this->page);
    $saved = DB::table('marketplace_saved_events');
    expect((bool) $saved->sole()->text_reminder)->toBeFalse();
    (clone $saved)->update(['text_reminder' => true, 'email_change_watch' => 'v1']);
    $this->post($save)->assertRedirect();
    expect((bool) $saved->sole()->text_reminder)->toBeTrue()->and($saved->sole()->email_change_watch)->toBe('v1');
    $this->post($follow)->assertRedirect();
    $this->post($follow)->assertRedirect();
    $this->assertDatabaseCount('marketplace_maker_follows', 1);
    $this->assertDatabaseCount('marketplace_market_preferences', 0);
    $this->assertDatabaseCount('marketplace_alert_subscriptions', 0);
    $this->get($this->page)->assertOk()->assertSee('Following')->assertSee('Brushwood Market');
    $this->event->update(['status' => 'cancelled']);
    $this->maker->update(['status' => 'pending']);
    $this->post($save)->assertNotFound();
    $this->post($follow)->assertNotFound();
    $this->get($this->page)->assertOk()->assertDontSee('West Hill Cups')->assertDontSee('Brushwood Market');
});

it('uses private verified receipts, keeps a reserved perk after opt out and lets only the assigned organizer redeem once', function () {
    $this->withSession($this->memberSession)->post($this->page.'/preferences', ['section' => 'passport', 'passport' => 1])->assertRedirect();
    $response = $this->get($this->page)->assertOk()->assertSee('Collect stamp')->assertDontSee('proof-123');
    $receipt = $response->viewData('stamps')->sole()['receipt'];
    $stamp = $this->page.'/stamp';
    $this->post($stamp, ['receipt' => 'fake'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->host->id])->post($stamp, compact('receipt'))->assertForbidden();
    $this->withSession($this->memberSession)->post($stamp, compact('receipt'))->assertRedirect($this->page.'#stamp-'.$this->event->id);
    $this->post($stamp, compact('receipt'))->assertRedirect();
    $this->assertDatabaseCount('marketplace_passport_stamps', 1);
    $this->get($this->page)->assertOk()->assertSee('Reserve perk')->assertSee('Perk funded by Linen House');
    $this->post($this->page.'/perks/'.$this->campaign->id)->assertRedirect($this->page.'#perk-'.$this->campaign->id);
    $this->post($this->page.'/preferences', ['section' => 'passport'])->assertRedirect();
    $code = DB::table('marketplace_perk_claims')->sole()->code;
    $shown = implode(' ', str_split($code, 4));
    $private = $this->get($this->page)->assertOk()->assertSee($shown)->assertDontSee('proof-123');
    expect($private->headers->get('Cache-Control'))->toContain('no-store');
    $desk = $this->site.'/organizer/markets/'.$this->event->id;
    $redeem = $desk.'/perks/redeem';
    $this->post($redeem, ['code' => $shown])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->page)->assertOk()->assertDontSee($shown);
    $this->get($desk.'/payments')->assertOk()->assertSee('Redeem a customer perk')->assertDontSee($shown);
    $this->post($redeem, ['code' => 'fake'])->assertSessionHasErrors('perk')->assertSessionMissing('_old_input.code');
    $this->post($redeem, ['code' => $shown])->assertRedirect($desk.'/payments')->assertSessionHas('status', 'Redeemed. Give the customer One linen wrap.');
    $this->post($redeem, ['code' => $shown])->assertSessionHasErrors('perk')->assertSessionMissing('_old_input.code');
    $this->withSession($this->memberSession)->get($this->page)->assertOk()->assertSee('Redeemed')->assertDontSee($shown);
});

it('hides unverified reservations and never replaces their original purchase with another stamp', function () {
    $this->withSession($this->memberSession)->post($this->page.'/preferences', ['section' => 'passport', 'passport' => 1])->assertRedirect();
    $receipt = $this->get($this->page)->viewData('stamps')->sole()['receipt'];
    $this->post($this->page.'/stamp', compact('receipt'))->assertRedirect();
    $url = $this->page.'/perks/'.$this->campaign->id;
    $this->post($url)->assertRedirect();
    $issued = DB::table('marketplace_perk_claims')->sole();
    $this->order->update(['status' => 'refunded']);
    $this->get($this->page)->assertOk()->assertSee('Reservation on hold')
        ->assertDontSee(implode(' ', str_split($issued->code, 4)))->assertDontSee('Show private code');
    $this->post($url)->assertSessionHasErrors('perk');
    expect(DB::table('marketplace_perk_claims')->sole()->redeemed_at)->toBeNull();
});

it('preserves a redeemed sponsor cost after a refund and limits source review to HQ without disclosing the code', function () {
    $this->campaign->update(['funded_cents' => 100]);
    $this->withSession($this->memberSession)->post($this->page.'/preferences', ['section' => 'passport', 'passport' => 1])->assertRedirect();
    $receipt = $this->get($this->page)->viewData('stamps')->sole()['receipt'];
    $this->post($this->page.'/stamp', compact('receipt'))->assertRedirect();
    $url = $this->page.'/perks/'.$this->campaign->id;
    $this->post($url)->assertRedirect();
    $issued = DB::table('marketplace_perk_claims')->sole();
    $redeem = $this->site.'/organizer/markets/'.$this->event->id.'/perks/redeem';
    $this->withSession(['marketplace_identity' => $this->host->id])->post($redeem, ['code' => $issued->code])->assertSessionHasNoErrors();
    $this->order->update(['status' => 'refunded']);
    $this->post($redeem, ['code' => $issued->code])->assertSessionHasErrors('perk');
    $this->withSession($this->memberSession)->post($url)->assertSessionHas('status', 'This perk has already been redeemed.');
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.operator_user_ids' => [$owner->id]]);
    $hq = 'https://app.theeverbranch.test/marketplace/operations/programs?perks=1';
    $this->actingAs(User::factory()->create())->get($hq)->assertForbidden();
    $report = $this->actingAs($owner)->get($hq)->assertOk()->assertSee('Redeemed · review source')->assertSee('Spent $1.00')
        ->assertDontSee($issued->code)->assertDontSee($this->member->email)->assertDontSee('proof-123');
    expect($report->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::table('marketplace_perk_claims')->sole()->redeemed_at)->not->toBeNull()
        ->and(Audit::where('action', 'market.perk_redeemed')->count())->toBe(1);
    Http::assertNothingSent();
});

it('keeps plans private, idempotent and distinct from verified visits and reminder choices', function () {
    $url = $this->page.'/going/'.$this->event->id;
    $this->post($url, ['going' => 1])->assertForbidden();
    $this->get($this->site.'/markets')->assertOk()->assertSee('/join/shopper?market='.$this->event->id);
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $this->post($url, ['going' => 1, 'identity_id' => $this->member->id])->assertRedirect();
    $this->post($url, ['going' => 1])->assertRedirect();
    $this->assertDatabaseCount('marketplace_market_rsvps', 1);
    $this->assertDatabaseCount('marketplace_saved_events', 0);
    $this->get($this->site.'/markets')->assertSee('✓ Going');
    $this->get($this->page)->assertOk()->assertSee('✓ Going');
    $activity = $this->get($this->site.'/account')->assertOk()->viewData('activity');
    expect($activity['plans'])->toHaveCount(1)->and($activity['markets'])->toBe(0);
    $this->withSession($this->memberSession)->post($url, ['going' => 0])->assertRedirect();
    $this->assertDatabaseCount('marketplace_market_rsvps', 1);
    $this->withSession(['marketplace_identity' => $this->host->id])->post($url, ['going' => 0])->assertRedirect();
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $this->event->update(['ends_at' => now()->subMinute()]);
    $this->post($url, ['going' => 1])->assertNotFound();
});

it('only shows aggregate activity on opted-in public pages and respects the activity switch', function () {
    \App\Models\Marketplace\Listing::create(['maker_id' => $this->maker->id, 'title' => 'Cup', 'slug' => 'cup', 'description' => 'Clay',
        'category' => 'Pottery', 'status' => 'approved', 'images' => [], 'price_cents' => 1800, 'stock_quantity' => 1]);
    $this->withSession($this->memberSession);
    $url = $this->site.'/account';
    $this->post($url.'/profile', ['name' => 'Pat', 'interests' => ['bogus']])->assertSessionHasErrors('interests.0');
    $this->post($url.'/profile', ['name' => 'Pat', 'interests' => ['ceramics']])->assertSessionHasNoErrors();
    $private = $this->get($url)->assertOk()->assertSee('Shop your interests')->assertSee('Most purchased')->viewData('activity');
    expect([$private['products'], $private['markets'], $private['pickups']])->toBe([1, 1, 1]);
    $network = $this->site.'/community/network';
    $person = $network.'/profiles/person/'.$this->member->id;
    $this->get($person)->assertNotFound();
    $prefs = ['public_name' => 'Pat', 'discoverable' => 1];
    $this->post($network.'/preferences', $prefs)->assertSessionHasNoErrors();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($person)->assertOk()
        ->assertDontSee('Items bought')->assertViewHas('activity', null);
    $this->withSession($this->memberSession)->post($network.'/preferences', $prefs + ['share_activity' => 1])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($person)->assertOk()->assertSee('Items bought')
        ->assertDontSee('Brushwood Market')->assertDontSee('Most purchased')->assertDontSee($this->member->email)
        ->assertViewHas('activity', ['products' => 1, 'markets' => 1, 'pickups' => 1]);
    $this->withSession($this->memberSession)->post($network.'/preferences', $prefs + ['share_activity' => 0])->assertRedirect();
    $this->get($person)->assertOk()->assertDontSee('Items bought');
    $this->order->lines()->update(['refunded_quantity' => 1]);
    $this->get($url)->assertOk()->assertDontSee('Most purchased')->assertDontSee('Items bought');
});

it('keeps profile totals private unless the shopper explicitly shares verified retained purchases', function () {
    $network = $this->site.'/community/network';
    $person = $network.'/profiles/person/'.$this->member->id;
    $prefs = ['public_name' => 'Pat', 'discoverable' => 1];
    DB::table('marketplace_social_people')->insert($prefs + [
        'identity_id' => $this->member->id, 'share_activity' => true,
    ]);
    config(['marketplace.basket_design_preview' => true]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $visitor = ['marketplace_identity' => $this->host->id];
    $profile = $this->withSession($visitor)->get($person)->assertOk();
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/profile-activity-private.html', $profile->getContent());
    }
    $profile->assertDontSeeText('Items bought')->assertViewHas('activity', null);
    $this->withSession($this->memberSession)->post($network.'/preferences', $prefs + ['share_activity' => 1])->assertRedirect();
    $this->post($network.'/preferences', $prefs)->assertRedirect();
    $view = function () use ($visitor, $person) {
        $response = $this->withSession($visitor)->get($person)->assertOk()
            ->assertDontSeeText('Brushwood Market')->assertDontSee($this->member->email)->assertDontSee('MM-33');
        expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();

        return $response;
    };
    $expected = ['products' => 1, 'markets' => 1, 'pickups' => 1];
    $shared = $view()->assertViewHas('activity', $expected)->assertSeeText('Items bought');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        file_put_contents($directory.'/profile-activity-shared.html', $shared->getContent());
    }

    $line = $this->order->lines()->firstOrFail();
    $pickup = $line->eventPickup;
    $line->update(['quantity' => 2, 'refunded_quantity' => 1, 'title' => 'Private stoneware product']);
    $this->order->update(['status' => 'partially_refunded']);
    $view()->assertViewHas('activity', $expected)->assertDontSeeText('Private stoneware product');

    $this->order->update(['identity_id' => null, 'status' => 'paid']);
    $hidden = ['products' => 0, 'markets' => 0, 'pickups' => 0];
    $view()->assertViewHas('activity', $hidden)->assertDontSeeText('Items bought');
    $this->withSession($this->memberSession)->get($this->site.'/account')
        ->assertSeeText('Most purchased')->assertSeeText('Private stoneware product');
    $this->order->update(['identity_id' => $this->member->id]);

    $pickup->update(['status' => 'shipped']);
    $view()->assertViewHas('activity', ['products' => 1, 'markets' => 0, 'pickups' => 0]);
    $pickup->update(['status' => 'collected']);
    $line->update(['fulfillment_status' => 'ready']);
    $view()->assertViewHas('activity', $hidden);
    $line->update(['fulfillment_status' => 'fulfilled']);
    $this->order->update(['fulfillment_details' => ['stripe_disputes' => ['dispute-review']]]);
    $view()->assertViewHas('activity', $hidden);
    $this->order->update(['fulfillment_details' => []]);
    $view()->assertViewHas('activity', $expected);
    $this->order->update(['test_mode' => true]);
    $view()->assertViewHas('activity', $hidden);
    $this->order->update(['test_mode' => false, 'status' => 'refunded']);
    $view()->assertViewHas('activity', $hidden)->assertDontSeeText('Items bought');

    $this->withSession($this->memberSession)->post($network.'/preferences', $prefs + ['share_activity' => 0])->assertRedirect();
    $view()->assertViewHas('activity', null)->assertDontSeeText('Items bought');
});

it('shows a market plan only to current friends with separate opt-in for this date', function () {
    config(['marketplace.market_reminders' => true, 'marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $friend = Identity::create(['email' => 'reader@example.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->member->id, 'discoverable' => true, 'public_name' => 'River']);
    $pair = ['actor_kind' => 'person', 'low_id' => $this->member->id, 'high_id' => $friend->id];
    DB::table('marketplace_friendships')->insert($pair + ['accepted' => true]);
    $as = fn ($who) => $this->withSession(['marketplace_identity' => $who->id]);
    $see = fn ($who) => $as($who)->get($this->site.'/stories')->assertOk();
    $url = $this->page.'/going/'.$this->event->id;
    $as($this->member)->post($url, ['going' => 1, 'share_name' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $see($friend)->assertSee('Brushwood Market')->assertDontSee('data-friends-going');
    $as($this->member)->get($this->site.'/markets')->assertOk()->assertSee('Show friends I’m going');
    $share = fn () => $as($this->member)->post($url, ['going' => 1, 'share_name' => 0, 'share_friends' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();
    $share();
    $share();
    $this->assertDatabaseHas('marketplace_market_rsvps', ['identity_id' => $this->member->id, 'share_name' => false, 'email_reminder' => false, 'text_reminder' => null]);
    $see($friend)->assertSee('data-friends-going')->assertSeeText('River')->assertDontSee($this->member->email);
    $see($this->host)->assertDontSee('data-friends-going');
    $this->withSession(['marketplace_identity' => null])->get($this->site.'/stories')->assertOk()->assertDontSee('data-friends-going');
    foreach ([['low_blocked' => true], ['high_blocked' => true], ['accepted' => false]] as $change) {
        DB::table('marketplace_friendships')->where($pair)->update($change);
        $see($friend)->assertDontSee('data-friends-going');
        DB::table('marketplace_friendships')->where($pair)->update(['accepted' => true, 'low_blocked' => false, 'high_blocked' => false]);
    }
    $as($this->member)->post($url, ['going' => 1, 'share_friends' => 0])->assertRedirect();
    $see($friend)->assertDontSee('data-friends-going');
    $share();
    $as($this->member)->post($url, ['going' => 0])->assertRedirect();
    $as($this->member)->post($url, ['going' => 1])->assertRedirect();
    $see($friend)->assertDontSee('data-friends-going');
    $share();
    $this->event->update(['starts_at' => now()->addHour()]);
    $see($friend)->assertDontSee('data-friends-going');
    $share();
    $see($friend)->assertSee('data-friends-going');
    \App\Services\Marketplace\MarketReminders::hideName($this->member->id);
    $see($friend)->assertDontSee('data-friends-going');
    $this->event->update(['status' => 'draft']);
    $see($friend)->assertDontSee('Brushwood Market');
    Mail::assertNothingSent();
    Http::assertNothingSent();
});
