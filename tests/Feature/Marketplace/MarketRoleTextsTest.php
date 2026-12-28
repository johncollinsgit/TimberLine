<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketChangeAlerts;
use App\Services\Marketplace\MarketplaceEventAlerts;
use App\Services\Marketplace\MarketRoleTexts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-14 16:00:00 UTC');
    config(['marketplace.enabled' => true, 'marketplace.host' => 'role-texts.market.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace_alerts.email_enabled' => false, 'marketplace_alerts.sms_enabled' => true,
        'marketplace.support_phone' => '+12025550103', 'marketplace_alerts.messaging_service' => 'MG'.str_repeat('3', 32),
        'marketplace_alerts.account' => 'AC'.str_repeat('4', 32), 'marketplace_alerts.token' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('5', 32)], 201)]);
    $this->event = Market::create(['slug' => 'role-market', 'name' => 'Winter market', 'kind' => 'market', 'status' => 'published',
        'address' => 'Town hall', 'created_by' => 1, 'timezone' => 'America/New_York',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(3)]);
    $this->roles = app(MarketRoleTexts::class);
});

afterEach(fn () => Carbon::setTestNow());

function marketTextMember(int $n, bool $events = true, bool $cancellations = true): Identity
{
    $user = Identity::create(['email' => 'role'.$n.'@example.test', 'active' => true]);
    $number = '+120255501'.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    DB::table('marketplace_alert_phones')->insert(['identity_id' => $user->id, 'phone_hash' => hash_hmac('sha256', $number, config('app.key')),
        'phone' => Crypt::encryptString($number), 'consented_at' => now()->subHour(),
        'events_at' => $events ? now()->subHour() : null, 'cancellations_at' => $cancellations ? now()->subHour() : null]);

    return $user;
}

function marketTextRsvp(Identity $identity, Market $market): void
{
    DB::table('marketplace_market_rsvps')->insert(['identity_id' => $identity->id, 'market_id' => $market->id, 'going_at' => now()]);
}

function marketTextMaker(Identity $identity, Market $market, string $status = 'approved'): Maker
{
    $maker = Maker::create(['slug' => 'studio-'.$identity->id, 'name' => 'Sage Studio', 'city' => 'Easley', 'story' => 'Pottery', 'status' => 'approved']);
    Membership::create(['identity_id' => $identity->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    $market->makers()->attach($maker->id, ['status' => $status]);

    return $maker;
}

function marketTextOrganizer(Identity $identity, Market $market, string $status = 'approved'): void
{
    MarketOrganizer::create(['identity_id' => $identity->id, 'market_id' => $market->id, 'requested_name' => 'Local market', 'status' => $status]);
}

test('a member gets one local day-before reminder across approved roles and saved events', function (): void {
    $buyer = marketTextMember(11);
    $vendor = marketTextMember(12);
    $organizer = marketTextMember(13);
    marketTextRsvp($buyer, $this->event);
    marketTextMaker($vendor, $this->event);
    marketTextOrganizer($organizer, $this->event);
    marketTextRsvp($vendor, $this->event);
    marketTextOrganizer($vendor, $this->event);
    marketTextOrganizer(marketTextMember(14), $this->event, 'requested');
    marketTextMaker(marketTextMember(15), $this->event, 'invited');
    marketTextRsvp(marketTextMember(16, events: false), $this->event);
    marketTextMember(17);
    $inactive = marketTextMember(18);
    marketTextRsvp($inactive, $this->event);
    $inactive->update(['active' => false]);
    app(MakerPlus::class)->saveEvent($buyer, $this->event, true, app(MakerPlus::class)->textSettings($buyer->id)['revision']);
    app(MarketplaceEventAlerts::class)->run();
    $this->roles->run();
    $this->roles->run();
    app(MarketplaceEventAlerts::class)->run();

    Http::assertSentCount(3);
    foreach ([11, 12, 13] as $recipient) {
        Http::assertSent(fn ($r) => $r['To'] === '+120255501'.$recipient && str_contains($r['Body'], 'Winter market')
            && str_contains($r['Body'], 'tomorrow') && str_contains($r['Body'], '11:00 am EST'));
    }
    expect(DB::table('marketplace_alert_deliveries')->distinct()->pluck('delivery_key')->all())
        ->toBe(['event-'.$this->event->id.'-2026-12-15']);
});

test('per-event changes take precedence while role texts follow separate consent for schedule and cancellation', function (): void {
    $this->event->update(['starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(3)]);
    $buyer = marketTextMember(20);
    marketTextRsvp($buyer, $this->event);
    marketTextMaker(marketTextMember(21, cancellations: false), $this->event);
    marketTextOrganizer(marketTextMember(22, events: false), $this->event);
    app(MakerPlus::class)->saveEvent($buyer, $this->event, false);
    app(MarketChangeAlerts::class)->preference($buyer, $this->event->id, 'sms', true, app(MakerPlus::class)->textSettings($buyer->id)['revision']);

    $this->event->update(['address' => 'School courtyard']);
    Http::assertNothingSent();
    $this->roles->run();
    app(MarketChangeAlerts::class)->run();
    $this->roles->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550121' && str_contains($r['Body'], 'School courtyard'));
    $this->event->update(['name' => 'Winter makers']);
    $this->roles->run();
    Http::assertSentCount(2);

    $this->event->update(['status' => 'cancelled']);
    app(MarketChangeAlerts::class)->run();
    $this->roles->run();
    $this->roles->run();
    Http::assertSentCount(4);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550122' && str_contains($r['Body'], 'was cancelled'));
    Http::assertNotSent(fn ($r) => $r['To'] === '+12025550121' && str_contains($r['Body'], 'cancelled'));
});

test('a later edit replaces an unseen change and stale or newly consented members are skipped', function (): void {
    $this->event->update(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3)]);
    $previous = marketTextMember(30);
    marketTextRsvp($previous, $this->event);
    marketTextRsvp(marketTextMember(31), $this->event);
    $vendor = marketTextMaker(marketTextMember(32), $this->event);
    $this->roles->run();
    Http::assertNothingSent();

    $this->event->update(['address' => 'Obsolete location']);
    $this->event->update(['address' => 'New meeting place']);
    $this->travel(1)->minutes();
    marketTextRsvp(marketTextMember(33), $this->event);
    DB::table('marketplace_alert_phones')->where('identity_id', $previous->id)->update(['events_at' => now()]);
    $this->event->makers()->updateExistingPivot($vendor->id, ['status' => 'withdrawn']);
    $this->roles->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550131' && str_contains($r['Body'], 'New meeting place'));

    Market::whereKey($this->event->id)->update(['address' => 'Imported site']);
    $this->roles->run();
    Http::assertSentCount(4);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'Imported site'));
    $this->event->update(['status' => 'cancelled']);
    $this->travel(25)->hours();
    $this->roles->run();
    Http::assertSentCount(4);
});

test('paused sending allows verified saved text choices and never sends early, late or to withdrawn attendees', function (): void {
    config(['marketplace_alerts.sms_enabled' => false]);
    $buyer = marketTextMember(40);
    marketTextRsvp($buyer, $this->event);
    app(MakerPlus::class)->saveEvent($buyer, $this->event, false);
    app(MarketChangeAlerts::class)->preference($buyer, $this->event->id, 'sms', true, app(MakerPlus::class)->textSettings($buyer->id)['revision']);
    expect(DB::table('marketplace_saved_events')->value('sms_change_watch'))->not->toBeNull();
    $this->roles->run();
    Http::assertNothingSent();
    config(['marketplace_alerts.sms_enabled' => true]);
    $this->event->update(['timezone' => 'America/Los_Angeles']);
    $this->roles->run();
    $this->travel(11)->hours();
    $this->roles->run();
    Http::assertNothingSent();
    $this->travel(-8)->hours();
    DB::table('marketplace_market_rsvps')->where('identity_id', $buyer->id)->delete();
    $this->roles->run();
    Http::assertNothingSent();
});

test('a cancellation during a reminder sweep halts the old message, with one cancellation for each remaining attendee', function (): void {
    $event = $this->event;
    marketTextRsvp(marketTextMember(51), $event);
    marketTextRsvp(marketTextMember(52), $event);
    $departing = marketTextMember(53);
    marketTextRsvp($departing, $event);
    DB::table('marketplace_market_rsvps')->where('market_id', $event->id)->update(['text_reminder' => true]);

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    Http::fake(['api.twilio.com/*' => function ($request) use ($event, $departing) {
        if (str_contains($request['Body'], 'tomorrow')) {
            $event->update(['status' => 'cancelled']);
            DB::table('marketplace_market_rsvps')->where('identity_id', $departing->id)->delete();
        }

        return Http::response(['sid' => 'SM'.str_repeat('e', 32)], 201);
    }]);
    $this->roles->run();
    Http::assertSentCount(1);
    $event->update(['address' => 'Corrected town hall']);
    $this->roles->run();
    $this->roles->run();
    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550152' && str_contains($r['Body'], 'was cancelled'));
    Http::assertNotSent(fn ($r) => $r['To'] === '+12025550153');
});

test('explicit SMS preferences require a verified phone even while the sender is paused', function (): void {
    config(['marketplace_alerts.sms_enabled' => false]);
    $buyer = marketTextMember(60);
    app(MakerPlus::class)->saveEvent($buyer, $this->event, false);
    DB::table('marketplace_alert_phones')->where('identity_id', $buyer->id)->update(['consented_at' => null]);
    expect(fn () => app(MarketChangeAlerts::class)->preference($buyer, $this->event->id, 'sms', true))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(DB::table('marketplace_saved_events')->value('sms_change_watch'))->toBeNull();
});

test('day-before reminders require an explicit shopper choice or current confirmed role and link to the date', function (): void {
    config(['marketplace_alerts.sms_enabled' => false, 'marketplace_alerts.day_before_sms' => true]);
    $going = marketTextMember(71);
    marketTextRsvp($going, $this->event);
    $seller = marketTextMember(72);
    $maker = marketTextMaker($seller, $this->event);
    marketTextRsvp($seller, $this->event);
    $this->event->makers()->updateExistingPivot($maker->id, ['status' => 'withdrawn']);
    $admin = marketTextMember(73);
    marketTextOrganizer($admin, $this->event);
    $inactive = marketTextMember(74);
    marketTextMaker($inactive, $this->event);
    Membership::where('identity_id', $inactive->id)->update(['active' => false]);
    $noConsent = marketTextMember(75, events: false);
    marketTextOrganizer($noConsent, $this->event);
    $this->event->update(['address' => 'New square']);
    $this->roles->run();
    $this->roles->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+12025550173' && str_contains($r['Body'], 'tomorrow')
        && str_contains($r['Body'], route('marketplace.public.markets.show', $this->event->slug)));
});

test('muting one confirmed work date suppresses all text paths without subscribing to another date', function (): void {
    $this->withoutVite();
    $member = marketTextMember(80);
    $date = $this->event;
    $other = $date->replicate();
    $other->slug = 'second-market';
    $other->name = 'Second market';
    $other->save();
    marketTextOrganizer($member, $date);
    marketTextOrganizer($member, $other);
    marketTextMaker($member, $date);
    marketTextRsvp($member, $date);
    DB::table('marketplace_market_rsvps')->update(['text_reminder' => true]);
    $plus = app(MakerPlus::class);
    $plus->saveEvent($member, $date, true, $plus->textSettings($member->id)['revision']);
    $revision = $plus->textSettings($member->id)['revision'];
    $url = route('marketplace.public.plus.work-reminder', $date->id);
    $this->withSession(['marketplace_identity' => marketTextMember(81)->id])->post($url, ['mute' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $member->id])->get(route('marketplace.public.plus.preferences'))
        ->assertOk()->assertSee('Confirmed work dates')->assertSee('Mute this date');
    $this->post($url, ['mute' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($url, ['mute' => 0, 'revision' => $revision])->assertUnprocessable();
    app(MarketplaceEventAlerts::class)->run();
    $this->roles->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'Second market'));
    $this->get(route('marketplace.public.plus.preferences'))->assertOk()->assertSee('Restore reminder');
    $this->post($url, ['mute' => 0, 'revision' => $plus->textSettings($member->id)['revision']])->assertRedirect()->assertSessionHasNoErrors();
    $this->roles->run();
    app(MarketplaceEventAlerts::class)->run();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'Winter market'));
});

test('an explicit RSVP mute overrides a saved reminder and a work role while schedule updates stay independent', function (): void {
    config(['marketplace.market_reminders' => true]);
    $member = marketTextMember(84);
    $market = $this->event;
    marketTextOrganizer($member, $market);
    $plus = app(MakerPlus::class);
    $plus->saveEvent($member, $market, true, $plus->textSettings($member->id)['revision']);
    app(\App\Services\Marketplace\MarketReminders::class)->attend($member, $market->id, ['text_reminder' => false]);
    $this->roles->run();
    app(MarketplaceEventAlerts::class)->run();
    Http::assertNothingSent();
    $market->update(['status' => 'cancelled']);
    $this->roles->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], 'cancelled'));
});

test('local reminders respect daylight saving time and the channel pause', function (): void {
    Carbon::setTestNow('2027-03-13 14:59:00 UTC');
    $this->event->update(['starts_at' => '2027-03-14 14:00:00', 'ends_at' => '2027-03-14 18:00:00']);
    marketTextOrganizer(marketTextMember(85), $this->event);
    $this->roles->run();
    Http::assertNothingSent();
    $this->travel(1)->minutes();
    config(['marketplace_alerts.day_before_sms' => false]);
    $this->roles->run();
    Http::assertNothingSent();
    config(['marketplace_alerts.day_before_sms' => true]);
    $this->roles->run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r['Body'], '10:00 am EDT'));
});
