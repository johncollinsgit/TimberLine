<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketplaceEventAlerts;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 16:00:00 UTC');
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'marketplace_alerts.email_enabled' => true, 'marketplace_alerts.sms_enabled' => true,
        'marketplace_alerts.messaging_service' => 'MGfixture', 'marketing.twilio.account_sid' => 'ACfixture', 'marketing.twilio.auth_token' => 'fixture',
        'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->base = 'https://marketsandmakers.test';
    $this->shopper = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Paper Studio', 'slug' => 'paper-studio', 'city' => 'Easley', 'story' => 'Paper goods', 'status' => 'approved']);
    $this->event = Market::create(['slug' => 'paper-market', 'name' => 'Paper Market', 'kind' => 'market', 'status' => 'published', 'address' => 'Workshop square', 'created_by' => \App\Models\User::factory()->create()->id,
        'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(3)]);
    $this->event->makers()->attach($this->shop, ['status' => 'approved', 'booth' => 'C-6']);
    $this->plus = app(MakerPlus::class);
    $this->alerts = app(MarketplaceEventAlerts::class);
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    Http::preventStrayRequests();
    Http::fake(['api.sendgrid.com/*' => Http::response([], 202, ['X-Message-Id' => 'fixture']), 'api.twilio.com/*' => Http::response(['sid' => 'SMfixture'], 201)]);
});

afterEach(fn () => Carbon::setTestNow());

test('event changes notify just opted-in members and channels once per change including cancellation', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $mail = ['channel' => 'email', 'enabled' => 1];
    $sms = ['channel' => 'sms', 'enabled' => 1];
    $this->post($path.'/updates', $mail)->assertNotFound();
    $this->post($path)->assertRedirect();
    $another = Identity::create(['email' => 'another@example.test', 'active' => true]);
    $this->plus->saveEvent($another, $this->event, false);
    $this->event->update(['address' => 'First hall']);
    $this->alerts->run();
    Http::assertNothingSent();
    $this->post($path.'/updates', $sms)->assertUnprocessable();
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($this->shopper->id), '');
    foreach ([$mail, $sms, $mail] as $choice) {
        $this->post($path.'/updates', $choice)->assertRedirect();
    }
    $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('Turn off email updates for this event')->assertSee('Turn off text updates for this event');
    $this->alerts->run();
    Http::assertNothingSent();
    $this->event->update(['address' => 'New QA hall']);
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\NotifySavedMarketChange::class, fn ($job) => $job->marketId === $this->event->id);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendgrid') && $r['personalizations'][0]['to'][0]['email'] === 'shopper@example.test'
        && str_contains($r['content'][0]['value'], 'New QA hall') && str_contains($r['content'][0]['value'], 'signature='));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio') && $r['To'] === '+18645550123' && str_contains($r['Body'], 'New QA hall'));
    $this->event->update(['status' => 'cancelled']);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(4);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio') && str_contains($r['Body'], 'Paper Market was cancelled'));
    foreach (DB::table('marketplace_alert_deliveries')->get() as $delivery) {
        expect($delivery->state)->toBe('accepted')->and($delivery->identity_id)->toBe($this->shopper->id);
        $this->alerts->receipt($delivery->channel, $delivery->delivery_ref, 'delivered');
    }
    expect(DB::table('marketplace_alert_deliveries')->where('state', 'delivered')->count())->toBe(4);
});

test('a date corrected into the past still alerts and an ambiguous acknowledgement is not replayed', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    Http::fake(['api.sendgrid.com/*' => Http::response([], 503)]);
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $this->post($path)->assertRedirect();
    $this->post($path.'/updates', ['channel' => 'email', 'enabled' => 1])->assertRedirect();
    $this->event->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHours(3)]);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(1);
    expect(DB::table('marketplace_alert_deliveries')->value('state'))->toBe('unknown');
});

test('an unsubscribe or STOP clears change consent and queued sends cannot survive re-enrollment', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    Http::fake(['api.sendgrid.com/*' => Http::response([], 429), 'api.twilio.com/*' => Http::response([], 429)]);
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $this->post($path)->assertRedirect();
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($this->shopper->id), '');
    foreach (['email', 'sms'] as $channel) {
        $this->post($path.'/updates', ['channel' => $channel, 'enabled' => 1])->assertRedirect();
    }
    $this->event->update(['address' => 'Moved hall']);
    $this->alerts->run();
    expect(DB::table('marketplace_alert_deliveries')->where('state', 'queued')->count())->toBe(2);
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    $url = \Illuminate\Support\Facades\URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $this->shopper->id]);
    $this->get($url)->assertOk();
    expect(DB::table('marketplace_saved_events')->value('email_change_watch'))->not->toBeNull();
    $this->post($url)->assertOk();
    expect(DB::table('marketplace_saved_events')->value('email_change_watch'))->toBeNull()
        ->and(DB::table('marketplace_saved_events')->value('sms_change_watch'))->toBeNull();
    $this->post($path.'/updates', ['channel' => 'email', 'enabled' => 1])->assertRedirect();
    $this->alerts->run();
    expect(DB::table('marketplace_alert_deliveries')->where('state', 'cancelled')->count())->toBe(2);
    Http::assertSentCount(2);
    config(['marketplace.enabled' => false]);
    \Illuminate\Support\Facades\Queue::fake();
    $this->event->update(['address' => 'Venue changed while marketplace is paused']);
    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\NotifySavedMarketChange::class);
    app(\App\Services\Marketplace\MarketChangeAlerts::class)->run($this->event->id);
    $this->alerts->run();
    Http::assertSentCount(2);
    config(['marketplace.enabled' => true, 'marketplace_alerts.email_enabled' => false]);
    $this->event->update(['address' => 'Another venue']);
    $this->alerts->run();
    Http::assertSentCount(2);
    $this->post($path.'/updates', ['channel' => 'email', 'enabled' => 0])->assertRedirect();
    $this->post($path.'/updates', ['channel' => 'email', 'enabled' => 1])->assertUnprocessable();
});

test('a founding trial is idempotent and a weekly digest groups confirmed shops in the same event', function () {
    $second = Maker::create(['name' => 'Pottery Studio', 'slug' => 'pottery-studio', 'city' => 'Easley', 'story' => 'Ceramics', 'status' => 'approved']);
    $this->event->makers()->attach($second, ['status' => 'approved', 'booth' => 'D-2']);
    foreach ([$this->shop, $second] as $shop) {
        expect($this->plus->grant($shop->id))->toBeTrue()->and($this->plus->grant($shop->id))->toBeFalse();
        DB::table('maker_plus_appearances')->insert(['market_id' => $this->event->id, 'maker_id' => $shop->id]);
        $this->post($this->base.'/account/event-alerts/makers/'.$shop->id)->assertRedirect();
    }
    config(['marketplace.enabled' => false]);
    $this->alerts->run();
    Http::assertNothingSent();
    config(['marketplace.enabled' => true]);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['personalizations'][0]['to'][0]['email'] === 'shopper@example.test'
        && str_contains($r['subject'], 'Market Monday')
        && str_contains($r['content'][0]['value'], 'Market Monday')
        && str_contains($r['content'][1]['value'], 'Market Monday')
        && str_contains($r['content'][1]['value'], 'C-6') && str_contains($r['content'][1]['value'], 'D-2')
        && substr_count($r['content'][1]['value'], '<h2>Paper Market</h2>') === 1 && str_contains($r['content'][0]['value'], 'signature='));
    $record = DB::table('marketplace_alert_deliveries')->first();
    expect($record->state)->toBe('accepted');
    $this->alerts->receipt('email', $record->delivery_ref, 'delivered');
    expect(DB::table('marketplace_alert_deliveries')->value('state'))->toBe('delivered');
});

test('a shopper can save without SMS and only their verified phone receives a single combined reminder', function () {
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $this->post($path)->assertRedirect();
    $this->post($path, ['text_reminder' => 1])->assertUnprocessable();
    $code = $this->plus->phoneCode($this->shopper->id);
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$code, '');
    $this->post($path, ['text_reminder' => 1])->assertRedirect();
    $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('Turn off this reminder');
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'api.twilio.com') && $r['To'] === '+18645550123'
        && $r['MessagingServiceSid'] === 'MGfixture' && str_contains($r['Body'], 'STOP'));
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    expect(DB::table('marketplace_saved_events')->value('text_reminder'))->toBeFalsy();
    $this->get($this->base.'/account/event-alerts')->assertSee('Connect my phone');
});

test('saved events respect withdrawn attendance, date changes and cancellations at send time', function () {
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($this->shopper->id), '');
    $this->plus->saveEvent($this->shopper, $this->event, true);
    $this->event->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    $this->alerts->run();
    $this->event->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->event->update(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour()]);
    $this->alerts->run();
    $this->event->update(['starts_at' => now()->addDay(), 'status' => 'cancelled']);
    $this->alerts->run();
    Http::assertNothingSent();
    $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('This event was cancelled.');
});

test('expired trials and removed subscriptions are ineligible for digests, and an unrelated maker cannot feature an appearance', function () {
    $this->plus->grant($this->shop->id);
    DB::table('maker_plus_appearances')->insert(['market_id' => $this->event->id, 'maker_id' => $this->shop->id]);
    $subscription = $this->base.'/account/event-alerts/makers/'.$this->shop->id;
    $this->post($subscription)->assertRedirect();
    $this->post($this->base.'/maker/'.$this->shop->id.'/upcoming-markets/'.$this->event->id)->assertForbidden();
    DB::table('maker_plus_trials')->update(['ends_at' => now()->subMinute()]);
    $this->alerts->run();
    DB::table('maker_plus_trials')->update(['ends_at' => now()->addDay()]);
    $this->delete($subscription)->assertRedirect();
    $this->alerts->run();
    Http::assertNothingSent();
});
