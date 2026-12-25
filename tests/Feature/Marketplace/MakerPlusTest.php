<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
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
        'marketplace_alerts.messaging_service' => ('MG'.str_repeat('a', 32)), 'marketing.twilio.account_sid' => 'AC'.str_repeat('b', 32), 'marketing.twilio.auth_token' => 'fixture',
        'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Text alerts', 'slug' => 'text-alerts-qa']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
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

test('only a new verified shopper can choose pickup emails during signup', function (string $case) {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace_alerts.sms_enabled' => false,
        'marketplace.support_phone' => '+18645550100']);
    $this->flushSession();
    $email = $case === 'reset' ? $this->shopper->email : 'joining@example.test';
    $token = \Illuminate\Support\Str::random(64);
    \App\Models\Marketplace\LoginLink::create(['email' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);
    $url = $this->base.'/account/set-password';
    $this->post($this->base.'/account/verify/'.$token, ['role' => 'customer', 'password_setup' => 1,
        'remember_workspace' => 1, 'return_to' => 'orders'])->assertRedirect($url);
    $buyer = Identity::where('email', $email)->sole();
    $preferences = app(\App\Services\Marketplace\PickupReminders::class);
    $page = $this->get($url)->assertOk();
    if ($case === 'reset') {
        $page->assertDontSee('Sign up with pickup emails')->assertSee('Save password and continue');
    } else {
        $page->assertSee('Sign up with pickup emails')->assertSee('Sign up without pickup emails')
            ->assertSee('name="setup_pickup_texts" value="1"', false)->assertDontSee('checked', false);
    }
    expect($preferences->settings($buyer)['enabled'])->toBeFalse();
    $password = \Illuminate\Support\Str::random(22);
    $response = $this->post($url, ['password' => $password, 'password_confirmation' => $password,
        'pickup_revision' => $preferences->settings($buyer)['revision'], 'pickup_email' => $case === 'skip' ? '0' : '1',
        'setup_pickup_texts' => in_array($case, ['setup', 'reset'], true) ? '1' : '0']);
    expect($preferences->settings($buyer)['enabled'])->toBe(in_array($case, ['join', 'setup'], true))
        ->and($this->plus->textSettings($buyer->id))->toBeNull();
    if ($case === 'setup') {
        $response->assertRedirect($this->base.'/account/event-alerts#texts-title');
        $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('Text me a code')->assertDontSee('MARKETS JOIN')->assertSee('Continue without setting up texts');
        $this->post($this->base.'/account/event-alerts/pickup-skip')->assertRedirect($this->base.'/account/orders');
        $this->get($this->base.'/account/event-alerts')->assertSee('Turn off pickup emails');
    } else {
        $response->assertRedirect($this->base.'/account/orders');
    }
    Http::assertNothingSent();
})->with(['join', 'skip', 'setup', 'reset']);

test('a requested pickup code confirms once, returns to the bag and never subscribes other topics', function () {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace_alerts.sms_enabled' => false, 'marketplace.support_phone' => '+18645550100']);
    $url = $this->base.'/account/event-alerts';
    $id = $this->shopper->id;
    $this->withSession(['pickup_setup_return' => ['member' => $id, 'url' => $this->base.'/bag', 'expires' => now()->addMinutes(10)->timestamp]]);
    $this->post($url.'/pickup-code', ['mobile' => '(864) 555-0123'])->assertRedirect($url.'#texts-title');
    $this->get($url)->assertOk()->assertSee('autocomplete="one-time-code"', false)->assertSee('Confirm pickup texts')->assertDontSee('MARKETS JOIN');
    expect($this->plus->textSettings($id))->toBeNull();
    Http::assertSentCount(1);
    $payload = Http::recorded()[0][0];
    expect($payload['To'])->toBe('+18645550123');
    preg_match('/code is (\d{6})/', $payload['Body'], $matches);
    $code = $matches[1];
    $this->post($url.'/pickup-code', ['mobile' => '8645550123'])->assertSessionHasErrors('pickup_phone');
    $this->post($url.'/pickup-confirm', ['pickup_code' => '000000'])->assertSessionHasErrors('pickup_phone');
    expect($this->plus->textSettings($id))->toBeNull();
    $this->post($url.'/pickup-confirm', ['pickup_code' => $code])->assertRedirect($this->base.'/bag');
    app(\App\Services\Marketplace\TextEnrollment::class)->run();
    expect(array_keys($this->plus->textSettings($id)['choices']))->toBe(['pickups']);
    $this->post($url.'/pickup-confirm', ['pickup_code' => $code])->assertSessionHasErrors('pickup_phone');
    Http::assertSentCount(2);
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    expect($this->plus->textSettings($id))->toBeNull();
});

test('pickup code cannot restore a stopped or expired number or be used by a different shopper', function (string $case) {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace_alerts.sms_enabled' => false, 'marketplace.support_phone' => '+18645550100']);
    $url = $this->base.'/account/event-alerts';
    $this->post($url.'/pickup-code', ['mobile' => '8645550164'])->assertRedirect($url.'#texts-title');
    preg_match('/code is (\d{6})/', Http::recorded()[0][0]['Body'], $matches);
    if ($case === 'stop') {
        $this->plus->incoming('+18645550164', 'STOP', 'STOP');
    } elseif ($case === 'expired') {
        Carbon::setTestNow(now()->addMinutes(11));
    } elseif ($case === 'attempts') {
        for ($i = 0; $i < 5; $i++) {
            $this->post($url.'/pickup-confirm', ['pickup_code' => '000000'])->assertSessionHasErrors('pickup_phone');
        }
    } else {
        $other = Identity::create(['email' => 'another-shopper@example.test', 'name' => 'Another', 'active' => true]);
        $this->withSession(['marketplace_identity' => $other->id]);
    }
    $this->post($url.'/pickup-confirm', ['pickup_code' => $matches[1]])->assertSessionHasErrors('pickup_phone');
    expect(DB::table('marketplace_alert_phones')->whereNotNull('pickups_at')->exists())->toBeFalse();
    Http::assertSentCount(1);
})->with(['stop', 'expired', 'attempts', 'other']);

test('pickup emails require a separate address-bound choice and reject stale opt-ins', function () {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace_alerts.sms_enabled' => false,
        'marketplace.support_phone' => '+18645550100']);
    $url = $this->base.'/account/event-alerts';
    $settings = app(\App\Services\Marketplace\PickupReminders::class);
    $initial = $settings->settings($this->shopper);
    expect($initial['enabled'])->toBeFalse();
    $this->get($url)->assertOk()->assertSee('Turn on pickup emails')->assertDontSee('Text delivery is paused');
    $on = ['revision' => $initial['revision'], 'enabled' => '1'];
    $this->post($url.'/pickup-email', $on)->assertRedirect();
    $this->get($url)->assertOk()->assertSee('Turn off pickup emails');
    $this->post($url.'/pickup-email', ['revision' => $settings->settings($this->shopper)['revision'], 'enabled' => '0'])->assertRedirect();
    $this->post($url.'/pickup-email', $on)->assertSessionHasErrors('pickup_email');
    expect($settings->settings($this->shopper)['enabled'])->toBeFalse();
    $settings->save($this->shopper, $settings->settings($this->shopper)['revision'], true);
    $this->shopper->update(['email' => 'another@example.test']);
    expect($settings->settings($this->shopper)['enabled'])->toBeFalse()
        ->and(DB::table('marketplace_alert_phones')->count())->toBe(0);
    $this->flushSession();
    $this->post($url.'/pickup-email', $on)->assertForbidden();
    Http::assertNothingSent();
});

test('a verified phone needs Pickups consent even when pickup delivery is on', function () {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace_alerts.sms_enabled' => false,
        'marketplace.support_phone' => '+18645550100']);
    $member = $this->shopper->id;
    $url = $this->base.'/account/event-alerts';
    $number = '+18645550123';
    $this->plus->incoming($number, 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $this->get($url)->assertOk()->assertSee('name="choices[]" value="pickups"', false);
    $texts = app(\App\Services\Marketplace\MarketplaceMemberTexts::class);
    $send = fn () => $texts->send($member, 'pickups', 'order:1:reminder::123', 'Pickup is coming up.', now());
    $send();
    Http::assertNothingSent();
    $this->post($url.'/texts', ['revision' => $this->plus->textSettings($member)['revision'], 'choices' => ['pickups']])->assertRedirect();
    app(\App\Services\Marketplace\TextEnrollment::class)->run();
    $send();
    $send();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'signed up for texts about pickups.'));
    $this->plus->incoming($number, 'STOP', 'STOP');
    $texts->send($member, 'pickups', 'order:2:reminder::456', 'Pickup is coming up.', now());
    Http::assertSentCount(2);
    $this->flushSession();
    $this->post($url.'/pickup-email', ['enabled' => '1'])->assertForbidden();
});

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
    $sms['revision'] = $this->plus->textSettings($this->shopper->id)['revision'];
    foreach ([$mail, $sms, $mail] as $choice) {
        $this->post($path.'/updates', $choice)->assertRedirect();
    }
    $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('Turn off email updates for this event')->assertSee('Turn off text updates for this event');
    $this->alerts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'saved event changes and cancellations'));
    $this->event->update(['address' => 'New QA hall']);
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\NotifySavedMarketChange::class, fn ($job) => $job->marketId === $this->event->id);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendgrid') && $r['personalizations'][0]['to'][0]['email'] === 'shopper@example.test'
        && str_contains($r['content'][0]['value'], 'New QA hall') && str_contains($r['content'][0]['value'], 'signature='));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio') && $r['To'] === '+18645550123' && str_contains($r['Body'], 'New QA hall'));
    $this->event->update(['status' => 'cancelled']);
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(5);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'twilio') && str_contains($r['Body'], 'Paper Market was cancelled'));
    foreach (DB::table('marketplace_alert_deliveries')->get() as $delivery) {
        expect($delivery->state)->toBe('accepted')->and($delivery->identity_id)->toBe($this->shopper->id);
        $this->alerts->receipt($delivery->channel, $delivery->delivery_ref, 'delivered');
    }
    expect(DB::table('marketplace_alert_deliveries')->where('state', 'delivered')->count())->toBe(5);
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
        $this->post($path.'/updates', ['channel' => $channel, 'enabled' => 1, 'revision' => $this->plus->textSettings($this->shopper->id)['revision']])->assertRedirect();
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
    Http::assertSentCount(3);
    config(['marketplace.enabled' => false]);
    \Illuminate\Support\Facades\Queue::fake();
    $this->event->update(['address' => 'Venue changed while marketplace is paused']);
    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\NotifySavedMarketChange::class);
    app(\App\Services\Marketplace\MarketChangeAlerts::class)->run($this->event->id);
    $this->alerts->run();
    Http::assertSentCount(3);
    config(['marketplace.enabled' => true, 'marketplace_alerts.email_enabled' => false]);
    $this->event->update(['address' => 'Another venue']);
    $this->alerts->run();
    Http::assertSentCount(3);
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
    $this->post($path, ['text_reminder' => 1, 'revision' => $this->plus->textSettings($this->shopper->id)['revision']])->assertRedirect();
    $this->get($this->base.'/account/event-alerts')->assertOk()->assertSee('Turn off this reminder');
    $this->alerts->run();
    $this->alerts->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'saved event reminders'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'api.twilio.com') && $r['To'] === '+18645550123'
        && $r['MessagingServiceSid'] === ('MG'.str_repeat('a', 32)) && str_contains($r['Body'], 'tomorrow') && str_contains($r['Body'], 'STOP'));
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    expect(DB::table('marketplace_saved_events')->value('text_reminder'))->toBeFalsy();
    $this->get($this->base.'/account/event-alerts')->assertSee('Connect my phone');
});

test('saved events respect withdrawn attendance, date changes and cancellations at send time', function () {
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($this->shopper->id), '');
    $this->plus->saveEvent($this->shopper, $this->event, true, $this->plus->textSettings($this->shopper->id)['revision']);
    $this->event->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    $this->alerts->run();
    $this->event->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->event->update(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour()]);
    $this->alerts->run();
    $this->event->update(['starts_at' => now()->addDay(), 'status' => 'cancelled']);
    $this->alerts->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'saved event reminders'));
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

test('text topics require a personal verified phone, remain optional and work while delivery is paused', function () {
    config(['marketplace_alerts.sms_enabled' => false, 'marketplace_alerts.messaging_service' => null]);
    $url = $this->base.'/account/event-alerts';
    $this->get($url)->assertOk()->assertSee('Text delivery is paused')->assertSee('Connect my phone')
        ->assertSee('Message frequency varies')->assertSee('Message and data rates may apply')
        ->assertSee('STOP')->assertSee('HELP')->assertSee('/policies/privacy')->assertSee('/policies/terms')
        ->assertDontSee('name="choices[]"', false);
    $this->from($url)->post($url.'/texts', ['revision' => str_repeat('0', 64), 'choices' => ['events']])->assertSessionHasErrors('choices');
    $this->from($url)->post($url.'/phone')->assertRedirect($url)->assertSessionHas('plus_code');
    $code = session('plus_code');
    $this->get($url)->assertSee('MARKETS JOIN '.$code)->assertSee('Open text message');
    $this->get($url)->assertSee('MARKETS JOIN '.$code);
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$code, '');
    $page = $this->get($url)->assertOk()->assertDontSee('MARKETS JOIN')->assertDontSee('+18645550123')
        ->assertSee('Save text preferences')->assertDontSee('checked', false);
    $phone = $this->plus->textSettings($this->shopper->id);
    expect($phone['choices'])->toBe([]);
    $page->assertSee($phone['revision']);
    $this->post($url.'/texts', ['revision' => $phone['revision'], 'choices' => ['promotions']])->assertSessionHasErrors('choices.0');
    $this->post($url.'/texts', ['revision' => $phone['revision'], 'choices' => ['pickups', 'events']])->assertRedirect();
    $first = $this->plus->textSettings($this->shopper->id);
    expect(array_keys($first['choices']))->toBe(['events', 'pickups']);
    $audit = \App\Models\Marketplace\Audit::where('action', 'text_alerts.choices')->sole();
    expect($audit->details['changes'])->toEqual(['events' => true, 'pickups' => true])
        ->and($audit->details['source'])->toBe('/account/event-alerts')
        ->and($audit->details['version'])->not->toBeEmpty()
        ->and($audit->details['recorded_at'])->not->toBeEmpty()
        ->and(json_encode($audit->details))->not->toContain('+18645550123');
    $this->travel(5)->minutes();
    $this->post($url.'/texts', ['revision' => $first['revision'], 'choices' => ['events', 'deliveries', 'cancellations']])->assertRedirect();
    $second = $this->plus->textSettings($this->shopper->id);
    expect(array_keys($second['choices']))->toBe(['events', 'deliveries', 'cancellations'])
        ->and($second['choices']['events'])->toBe($first['choices']['events'])
        ->and($second['choices']['deliveries'])->not->toBe($first['choices']['events']);
    $this->post($url.'/texts', ['revision' => $second['revision']])->assertRedirect();
    // An old page with all switches off must not restore choices after a later opt-out.
    $this->post($url.'/texts', ['revision' => $phone['revision'], 'choices' => ['events']])->assertSessionHasErrors('choices');
    expect($this->plus->textSettings($this->shopper->id)['choices'])->toBe([]);
    Http::assertNothingSent();
});

test('a replacement phone, STOP and disconnect clear text choices without removing email or saved dates', function () {
    config(['marketplace_alerts.sms_enabled' => false]);
    $url = $this->base.'/account/event-alerts';
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $member = $this->shopper->id;
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $this->post($path, ['text_reminder' => 1, 'revision' => $this->plus->textSettings($this->shopper->id)['revision']])->assertRedirect();
    foreach (['sms', 'email'] as $channel) {
        $this->post($path.'/updates', ['channel' => $channel, 'enabled' => 1, 'revision' => $this->plus->textSettings($this->shopper->id)['revision']])->assertRedirect();
    }
    $topics = array_keys(MakerPlus::TEXT_TOPICS);
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], $topics);
    $first = $this->plus->textSettings($member);
    $this->plus->incoming('+18645550124', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    expect($this->plus->textSettings($member)['choices'])->toBe([])
        ->and(DB::table('marketplace_saved_events')->value('text_reminder'))->toBeFalsy()
        ->and(DB::table('marketplace_saved_events')->value('sms_change_watch'))->toBeNull()
        ->and(DB::table('marketplace_saved_events')->value('email_change_watch'))->not->toBeNull();
    $this->from($url)->post($url.'/texts', ['revision' => $first['revision'], 'choices' => $topics])->assertSessionHasErrors('choices');
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], $topics);
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    expect(array_keys($this->plus->textSettings($member)['choices']))->toBe($topics);
    $this->plus->incoming('+18645550124', 'STOP', 'STOP');
    expect($this->plus->textSettings($member))->toBeNull();
    $this->plus->incoming('+18645550124', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    expect($this->plus->textSettings($member)['choices'])->toBe([]);
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], $topics);
    $this->delete($url.'/phone')->assertRedirect();
    expect($this->plus->textSettings($member))->toBeNull()
        ->and(DB::table('marketplace_saved_events')->value('email_change_watch'))->not->toBeNull();
    Http::assertNothingSent();
});

test('the same personal alert settings are accessible to shoppers, makers and organizers only for their own number', function () {
    $url = $this->base.'/account/event-alerts';
    $maker = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    \App\Models\Marketplace\Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $this->event->id, 'identity_id' => $organizer->id, 'status' => 'approved', 'requested_name' => 'Paper Market']);
    foreach ([$this->shopper, $maker, $organizer] as $index => $identity) {
        $this->withSession(['marketplace_identity' => $identity->id])->get($url)->assertOk()->assertSee('Connect my phone');
        $this->plus->incoming('+1864555012'.$index, 'MARKETS JOIN '.$this->plus->phoneCode($identity->id), '');
        $settings = $this->plus->textSettings($identity->id);
        $this->post($url.'/texts', ['revision' => $settings['revision'], 'choices' => ['events']])->assertRedirect();
        expect(array_keys($this->plus->textSettings($identity->id)['choices']))->toBe(['events']);
    }
    $other = $this->plus->textSettings($maker->id);
    $this->post($url.'/texts', ['revision' => $other['revision'], 'choices' => ['pickups']])->assertSessionHasErrors('choices');
    expect($this->plus->textSettings($maker->id))->toBe($other)
        ->and(array_keys($this->plus->textSettings($organizer->id)['choices']))->toBe(['events']);
    Http::assertSentCount(3);
});

test('phone verification stays unavailable until the storefront, inbound account and support number are configured', function () {
    $url = $this->base.'/account/event-alerts';
    $store = Store::sole();
    $store->update(['verified_at' => null]);
    $this->get($url)->assertOk()->assertDontSee('Connect my phone')->assertSee('Phone verification is unavailable');
    $this->post($url.'/phone')->assertUnprocessable();
    $store->update(['verified_at' => now()]);
    config(['marketplace_alerts.account' => 'AC'.str_repeat('a', 32), 'marketplace_alerts.token' => null]);
    $this->get($url)->assertOk()->assertDontSee('Connect my phone');
    $this->post($url.'/phone')->assertUnprocessable();
    config(['marketplace_alerts.token' => 'fixture', 'marketplace.support_phone' => 'invalid']);
    $this->get($url)->assertOk()->assertDontSee('Connect my phone');
    $this->post($url.'/phone')->assertUnprocessable();
    expect(DB::table('marketplace_alert_phones')->exists())->toBeFalse();
    Http::assertNothingSent();
});

test('an old tab cannot add saved-event texts to a new phone or reverse an opt-out', function () {
    $url = $this->base.'/account/event-alerts';
    $path = $this->base.'/account/saved-events/'.$this->event->id;
    $member = $this->shopper->id;
    $this->post($path)->assertRedirect();
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $original = $this->plus->textSettings($member)['revision'];
    $this->get($url)->assertOk()->assertSee($original)->assertSee('Choose extra texts');
    $this->plus->disconnectPhone($member);
    $this->plus->incoming('+18645550124', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $schedule = ['channel' => 'sms', 'enabled' => 1];
    foreach ([[], ['revision' => $original]] as $bad) {
        $this->from($url)->post($path, $bad + ['text_reminder' => 1])->assertSessionHasErrors('revision');
        $this->from($url)->post($path.'/updates', $bad + $schedule)->assertSessionHasErrors('revision');
    }
    $saved = DB::table('marketplace_saved_events');
    expect($saved->value('text_reminder'))->toBeFalsy()->and($saved->value('sms_change_watch'))->toBeNull();
    $current = $this->plus->textSettings($member)['revision'];
    $this->post($path, ['text_reminder' => 1, 'revision' => $current])->assertRedirect();
    expect($saved->value('text_reminder'))->toBeTruthy();
    $this->post($path, ['text_reminder' => 0])->assertRedirect();
    $this->post($path, ['text_reminder' => 1, 'revision' => $current])->assertSessionHasErrors('revision');
    $latest = $this->plus->textSettings($member)['revision'];
    $this->post($path.'/updates', $schedule + ['revision' => $latest])->assertRedirect();
    expect($saved->value('sms_change_watch'))->not->toBeNull();
    $this->post($path.'/updates', ['channel' => 'sms', 'enabled' => 0])->assertRedirect();
    $this->post($path.'/updates', $schedule + ['revision' => $latest])->assertSessionHasErrors('revision');
    expect($saved->value('text_reminder'))->toBeFalsy()->and($saved->value('sms_change_watch'))->toBeNull();
    expect(\App\Models\Marketplace\Audit::where('action', 'text_alerts.event')->count())->toBe(4);
    $beforeRemoval = $this->plus->textSettings($member)['revision'];
    $this->delete($path)->assertRedirect();
    $this->post($path, ['text_reminder' => 1, 'revision' => $beforeRemoval])->assertSessionHasErrors('revision');
    expect($saved->exists())->toBeFalse();
    Http::assertSentCount(2);
});

test('verified enrollment sends one branded confirmation after the first choice and none for verification or STOP', function () {
    $member = $this->shopper->id;
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $confirm = app(\App\Services\Marketplace\TextEnrollment::class);
    $confirm->run();
    Http::assertNothingSent();
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], ['events', 'deliveries']);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550123'
        && str_contains($r['Body'], 'Markets & Makers')
        && str_contains($r['Body'], 'events and deliveries')
        && str_contains($r['Body'], 'Message frequency varies')
        && str_contains($r['Body'], 'Message and data rates may apply')
        && str_contains($r['Body'], 'HELP') && str_contains($r['Body'], 'STOP'));
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], ['events', 'deliveries']);
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], ['events', 'pickups']);
    $this->plus->saveEvent($this->shopper, $this->event, true, $this->plus->textSettings($member)['revision']);
    $confirm->run();
    $this->plus->incoming('+18645550123', 'STOP', 'STOP');
    $confirm->run();
    Http::assertSentCount(1);
});

test('confirmation deferred while paused checks the latest selected topics and cancels after STOP, opt-out or replacement', function () {
    config(['marketplace_alerts.sms_enabled' => false]);
    $confirm = app(\App\Services\Marketplace\TextEnrollment::class);
    foreach (['keep', 'disconnect', 'stop', 'replace', 'clear', 'inactive'] as $index => $scenario) {
        $identity = Identity::create(['email' => $scenario.'@example.test', 'active' => true]);
        $number = '+1864555011'.$index;
        $this->plus->incoming($number, 'MARKETS JOIN '.$this->plus->phoneCode($identity->id), '');
        $this->plus->updateTexts($identity->id, $this->plus->textSettings($identity->id)['revision'], ['events']);
        match ($scenario) {
            'keep' => $this->plus->updateTexts($identity->id, $this->plus->textSettings($identity->id)['revision'], ['pickups']),
            'disconnect' => $this->plus->disconnectPhone($identity->id),
            'stop' => $this->plus->incoming($number, 'STOP', 'STOP'),
            'replace' => $this->plus->incoming('+18645550127', 'MARKETS JOIN '.$this->plus->phoneCode($identity->id), ''),
            'clear' => $this->plus->updateTexts($identity->id, $this->plus->textSettings($identity->id)['revision'], []),
            'inactive' => $identity->update(['active' => false]),
        };
    }
    $confirm->run();
    Http::assertNothingSent();
    config(['marketplace_alerts.sms_enabled' => true]);
    $confirm->run();
    $confirm->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+18645550110' && str_contains($r['Body'], 'pickups') && ! str_contains($r['Body'], 'events'));
});

test('enrollment retries an explicit rate limit but never repeats an ambiguous confirmation', function () {
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    Http::fake(['api.twilio.com/*' => Http::sequence()->push([], 429)->push([], 503)]);
    $member = $this->shopper->id;
    $this->plus->incoming('+18645550123', 'MARKETS JOIN '.$this->plus->phoneCode($member), '');
    $this->plus->updateTexts($member, $this->plus->textSettings($member)['revision'], ['events']);
    Http::assertSentCount(1);
    $confirm = app(\App\Services\Marketplace\TextEnrollment::class);
    $confirm->run();
    $confirm->run();
    Http::assertSentCount(2);
    expect(DB::table('marketplace_alert_deliveries')->sole()->state)->toBe('unknown');
});
