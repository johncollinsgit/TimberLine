<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\User;
use App\Services\Marketplace\CommunityReports;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceEventAlerts;
use App\Services\Marketplace\MarketReminders;
use App\Services\Marketplace\MarketRoleTexts;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-14 16:00:00 UTC'));
    $this->withoutVite();
    Queue::fake();
    Http::preventStrayRequests();
    config([
        'app.url' => 'https://app.going.test', 'marketplace.host' => 'going.market.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'shopify', 'marketplace.market_reminders' => true,
        'marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => 'fixture',
        'marketplace_alerts.sms_enabled' => true, 'marketplace.support_phone' => '+12025550103',
        'marketplace_alerts.messaging_service' => 'MG'.str_repeat('3', 32),
        'marketplace_alerts.account' => 'AC'.str_repeat('4', 32), 'marketplace_alerts.token' => 'fixture',
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->event = Market::create(['slug' => 'winter-market', 'name' => 'Winter market', 'kind' => 'market', 'status' => 'published',
        'address' => 'Town Hall, Easley', 'created_by' => 1, 'timezone' => 'America/New_York',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(3)]);
    $this->member = Identity::create(['active' => true, 'email' => 'shopper@example.test']);
    $this->session = ['marketplace_identity' => $this->member->id];
    $this->url = 'https://going.market.test/account/my-markets/going/'.$this->event->id;
    $this->plans = DB::table('marketplace_market_rsvps');
    $this->plus = app(MakerPlus::class);
});

function goingContact(Identity $member, bool $events = true): string
{
    $number = '+12025550162';
    DB::table('marketplace_alert_phones')->insert(['identity_id' => $member->id,
        'phone_hash' => hash_hmac('sha256', $number, config('app.key')), 'phone' => Crypt::encryptString($number),
        'consented_at' => now()->subHour(), 'events_at' => $events ? now()->subHour() : null]);

    return app(MakerPlus::class)->textSettings($member->id)['revision'];
}

function runGoingReminders(): void
{
    app(MarketplaceEventAlerts::class)->run();
    app(MarketRoleTexts::class)->run();
}

test('attendance remains private and preferences survive a second one-click attendance request', function (): void {
    config(['marketplace.market_reminders' => false]);
    $input = ['going' => 1, 'email_reminder' => 1, 'share_name' => 1];
    $this->post($this->url, $input)->assertForbidden();
    $this->withSession($this->session)->post($this->url, $input)->assertRedirect();
    $row = $this->plans->sole();
    expect((bool) $row->email_reminder)->toBeFalse()->and((bool) $row->share_name)->toBeFalse()
        ->and($row->text_reminder)->toBeNull();
    config(['marketplace.market_reminders' => true]);
    $this->postJson($this->url, $input)->assertUnprocessable()->assertJsonValidationErrors('share_name');
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->member->id, 'public_name' => 'Meadow Finch', 'discoverable' => true]);
    $this->travel(2)->minutes();
    $this->post($this->url, $input)->assertRedirect();
    $this->post($this->url, ['going' => 1])->assertRedirect();
    $settings = app(MarketReminders::class)->settings($this->member);
    $plan = $settings['plans']->sole();
    expect($settings['emailReady'])->toBeTrue()->and($settings['events'])->toBeFalse()
        ->and($settings['publicName'])->toBe('Meadow Finch')->and($plan->going_at)->toBe($row->going_at)
        ->and((bool) $plan->share_name)->toBeTrue()->and((bool) $plan->email_reminder)->toBeTrue();
    $this->post($this->url, ['going' => 1, 'share_name' => 0, 'email_reminder' => 0])->assertRedirect();
    $this->assertDatabaseHas('marketplace_market_rsvps', ['share_name' => false, 'email_reminder' => false, 'email_reminder_hash' => null]);
    runGoingReminders();
    Http::assertNothingSent();
});

test('a private, renamed or moderated profile never restores earlier organizer name sharing', function (): void {
    $this->withSession($this->session);
    $profile = route('marketplace.public.social.settings');
    $prefs = ['discoverable' => 1, 'public_name' => 'Garden Finch'];
    $share = ['going' => 1, 'share_name' => 1, 'email_reminder' => 1];
    $this->post($profile, $prefs)->assertSessionHasNoErrors();
    $this->post($this->url, $share)->assertSessionHasNoErrors();
    $this->post($profile, ['discoverable' => 0])->assertSessionHasNoErrors();
    $this->postJson($this->url, $share)->assertUnprocessable()->assertJsonValidationErrors('share_name');
    $this->post($profile, $prefs)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('marketplace_market_rsvps', ['share_name' => false, 'email_reminder' => true]);
    $this->post($this->url, $share)->assertSessionHasNoErrors();
    $this->post($profile, ['public_name' => 'contact@example.test'] + $prefs)->assertSessionHasNoErrors();
    expect(app(MarketReminders::class)->settings($this->member)['publicName'])->toBeNull();
    $this->postJson($this->url, $share)->assertUnprocessable()->assertJsonValidationErrors('share_name');
    expect((bool) $this->plans->sole()->share_name)->toBeFalse();
    $this->post($profile, $prefs)->assertSessionHasNoErrors();
    $this->post($this->url, $share)->assertSessionHasNoErrors();
    expect((bool) $this->plans->sole()->share_name)->toBeTrue();
    $reports = app(CommunityReports::class);
    $reports->submit(Identity::create(['active' => true, 'email' => 'report@example.test']), 'person', $this->member->id, 'Privacy concern');
    $reports->resolve(DB::table('marketplace_social_reports')->sole()->id, User::factory()->create()->id, 'hide_profile', 'Name under review');
    $this->assertDatabaseHas('marketplace_market_rsvps', ['share_name' => false, 'email_reminder' => true]);
});

test('one reminder per channel uses the local day and time and respects a separately saved date', function (): void {
    Http::fake(['api.sendgrid.com/*' => Http::response([], 202), 'api.twilio.com/*' => Http::response(['sid' => 'SMfixture'], 201)]);
    $this->event->update(['timezone' => 'America/Los_Angeles']);
    $revision = goingContact($this->member);
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1, 'text_reminder' => 1,
        'revision' => $revision])->assertSessionHasNoErrors();
    $this->plus->saveEvent($this->member, $this->event, true, $this->plus->textSettings($this->member->id)['revision']);
    runGoingReminders();
    Http::assertNothingSent();
    $this->travel(2)->hours();
    runGoingReminders();
    runGoingReminders();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendgrid.com') && $r['personalizations'][0]['to'][0]['email'] === $this->member->email
        && str_contains($r['content'][0]['value'], '8:00 am PST') && str_contains($r['content'][1]['value'], 'Town Hall, Easley')
        && str_contains($r['content'][1]['value'], '/event-alerts/unsubscribe/'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio.com') && $r['To'] === '+12025550162'
        && str_contains($r['Body'], '8:00 am PST') && str_contains($r['Body'], 'STOP'));
    $this->assertDatabaseCount('marketplace_alert_deliveries', 2);
    $this->assertDatabaseHas('marketplace_alert_deliveries', ['state' => 'accepted', 'channel' => 'email']);
});

test('an event reminder needs a verified current phone and existing topic consent', function (): void {
    $input = ['going' => 1, 'text_reminder' => 1];
    $this->withSession($this->session)->postJson($this->url, $input)->assertUnprocessable();
    $old = goingContact($this->member, false);
    $this->postJson($this->url, $input + ['revision' => $old])->assertUnprocessable();
    DB::table('marketplace_alert_phones')->update(['events_at' => now()]);
    $this->postJson($this->url, $input + ['revision' => $old])->assertUnprocessable();
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $revision = $this->plus->textSettings($this->member->id)['revision'];
    $this->post($this->url, $input + ['revision' => $revision])->assertSessionHasNoErrors();
    $this->post($this->url, ['going' => 1, 'text_reminder' => 0])->assertRedirect();
    runGoingReminders();
    expect($this->plus->textSettings($this->member->id)['choices'])->toHaveKey('events');
    Http::assertNothingSent();
});

test('email unsubscribe and STOP remove optional delivery but retain attendance', function (): void {
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1, 'text_reminder' => 1,
        'revision' => goingContact($this->member)])->assertSessionHasNoErrors();
    $url = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $this->member->id]);
    $this->flushSession();
    $this->get($url)->assertOk();
    expect((bool) $this->plans->sole()->email_reminder)->toBeTrue();
    $this->post($url)->assertOk();
    $this->plus->incoming('+12025550162', 'STOP', 'STOP');
    $this->assertDatabaseHas('marketplace_market_rsvps', ['identity_id' => $this->member->id,
        'email_reminder' => false, 'email_reminder_hash' => null, 'text_reminder' => false]);
    runGoingReminders();
    Http::assertNothingSent();
});

test('changing the email or withdrawing Events consent does not transfer or revive reminders', function (): void {
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1, 'text_reminder' => 1,
        'revision' => goingContact($this->member)])->assertSessionHasNoErrors();
    $this->member->update(['email' => 'replacement@example.test']);
    $this->plus->updateTexts($this->member->id, $this->plus->textSettings($this->member->id)['revision'], []);
    expect((bool) $this->plans->sole()->text_reminder)->toBeFalse();
    runGoingReminders();
    Http::assertNothingSent();
});

test('a confirmed Events subscriber can receive the RSVP text without saving the market or choosing email', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SMfixture'], 201)]);
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'text_reminder' => 1,
        'revision' => goingContact($this->member)])->assertSessionHasNoErrors();
    runGoingReminders();
    runGoingReminders();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550162' && str_contains($r['Body'], 'Winter market is tomorrow'));
    $this->assertDatabaseCount('marketplace_saved_events', 0);
});

test('withdrawn, cancelled, replaced, inactive, muted or late plans never send reminders', function (string $reason): void {
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1, 'text_reminder' => 1,
        'revision' => goingContact($this->member)])->assertSessionHasNoErrors();
    match ($reason) {
        'withdrawn' => $this->post($this->url, ['going' => 0])->assertRedirect(),
        'cancelled' => $this->event->update(['status' => 'cancelled']),
        'notice' => app(MarketNotices::class)->save('market:'.$this->event->id, $this->event->id,
            ['notice_text' => 'Closed for weather', 'notice_type' => 'cancelled'], false),
        'replaced' => $this->event->update(['superseded_by_market_id' => 191]),
        'inactive' => $this->member->update(['active' => false]),
        'muted' => config(['marketplace_alerts.sms_enabled' => false, 'marketplace_alerts.email_enabled' => false]),
        'late' => $this->travel(7)->hours(),
    };
    runGoingReminders();
    Http::assertNothingSent();
})->with(['withdrawn', 'cancelled', 'notice', 'replaced', 'inactive', 'muted', 'late']);

test('only a rate limited handoff retries and an uncertain result never duplicates', function (): void {
    Http::fake(['api.sendgrid.com/*' => Http::sequence()->push([], 429)->push([], 503)]);
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1])->assertSessionHasNoErrors();
    config(['marketplace.market_reminders' => false]);
    runGoingReminders();
    Http::assertNothingSent();
    config(['marketplace.market_reminders' => true]);
    runGoingReminders();
    $this->assertDatabaseCount('marketplace_alert_deliveries', 0);
    runGoingReminders();
    runGoingReminders();
    Http::assertSentCount(2);
    $this->assertDatabaseHas('marketplace_alert_deliveries', ['state' => 'unknown']);
});

test('an existing paid pickup leaves the email to transactional pickup delivery', function (): void {
    $this->withSession($this->session)->post($this->url, ['going' => 1, 'email_reminder' => 1])->assertSessionHasNoErrors();
    $checkout = Checkout::create(['uuid' => Str::uuid()->toString(), 'session_hash' => hash('sha256', 'going'),
        'group_key' => 'pickup:7', 'status' => 'paid', 'snapshot' => ['lines' => []], 'expires_at' => now()->addDay()]);
    $order = Order::create(['identity_id' => $this->member->id, 'checkout_id' => $checkout->id, 'provider' => 'stripe',
        'provider_order_gid' => 'cs_test_going', 'number' => 'MM-32', 'customer' => ['email' => $this->member->email],
        'email_hash' => hash('sha256', $this->member->email), 'group_key' => 'pickup:7', 'merchandise_cents' => 4500,
        'total_cents' => 4500, 'status' => 'paid', 'review_required' => false, 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => 1, 'listing_id' => 1, 'provider_line_gid' => 'li_going', 'title' => 'Cup',
        'quantity' => 1, 'unit_price_cents' => 4500, 'maker_unit_cents' => 3600, 'rate_id' => 1]);
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $this->event->id, 'organizer_assignment_id' => 1,
        'organizer_identity_id' => 1, 'status' => 'reserved', 'terms' => ['market_id' => $this->event->id],
        'reminder_at' => now(), 'resolve_at' => now()->addDays(2)]);
    runGoingReminders();
    $this->post($this->url, ['going' => 0])->assertRedirect()->assertSessionHas('status', 'Your RSVP was removed. Your paid pickup is still in My Markets.');
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    expect(app(\App\Services\Marketplace\PaidMarketAttendance::class)->hasPickup($this->member->id, $this->event->id))->toBeTrue();
    Http::assertNothingSent();
});
