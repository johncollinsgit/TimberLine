<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantMessagingAccount;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\Marketing\Messaging\TenantMessagingUsageService;
use App\Services\Soccer\SoccerDeliveryService;
use App\Services\Soccer\SoccerEvents;
use App\Services\Soccer\SoccerSmsConsent;
use App\Services\Soccer\SoccerStore;
use App\Services\Soccer\WrenOrganizerConfirmation;
use App\Services\Soccer\WrenOrganizerConsent;
use App\Services\Soccer\WrenOrganizerSmsSender;
use App\Services\Soccer\WrenSignupSms;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'America/New_York'));
    config([
        'soccer.enabled' => true,
        'watershed.enabled' => true,
        'watershed.leaders' => ['organizer@example.test'],
        'soccer.notification_mode' => 'email',
        'soccer.sms_enabled' => false,
        'soccer.admin_notification_emails' => [],
        'features.tenant_messaging_platform' => false,
        'marketing.messaging.platform.legacy_tenant_ids' => [],
        'marketing.sms.dry_run' => false,
        'marketing.sms.enabled' => false,
        'marketing.twilio.enabled' => false,
        'marketing.twilio.verify_signature' => true,
        'services.twilio.account_sid' => 'AC'.str_repeat('a', 32),
    ]);
    $this->tenant = Tenant::create(['name' => 'Wren', 'slug' => 'wren-family-soccer']);
    $this->store = app(SoccerStore::class);
    $this->phone = '+12025550123';
    $this->store->saveSettings($this->tenant->id, ['roster_signup_sms_phone' => $this->phone]);
    TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['workspace_focus' => 'soccer']]);
    TenantModuleState::create(['tenant_id' => $this->tenant->id, 'module_key' => 'soccer', 'enabled_override' => true]);
    $this->organizer = User::factory()->create(['email' => 'organizer@example.test', 'is_active' => true, 'approved_at' => now()]);
    $this->organizer->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->store->insert('families', $this->tenant->id, ['email' => $this->organizer->email, 'verified_at' => now(), 'profile' => $this->store->encrypt(['phone' => $this->phone])]);
    $this->season = $this->store->insert('seasons', $this->tenant->id, [
        'season_key' => 'spring-2027', 'name' => 'Spring', 'teams' => json_encode(config('soccer.teams')),
    ]);
    $this->family = $this->store->insert('families', $this->tenant->id, [
        'email' => 'fixture-family@example.com', 'profile' => $this->store->encrypt(['parentName' => 'Private Family']),
    ]);
    $this->account = TenantMessagingAccount::query()->forAllTenants()->create([
        'tenant_id' => $this->tenant->id, 'channel' => 'sms', 'provider' => 'twilio_subaccount',
        'mode' => 'platform_managed', 'status' => 'ready', 'verified_at' => now(),
        'provider_account_id' => 'AC'.str_repeat('b', 32), 'credentials' => ['auth_token' => 'fixture-child-auth'],
        'provider_resource_id' => 'MG'.str_repeat('c', 32), 'sender_identifier' => '+12025550124',
        'registration' => [
            'secondary_customer_profile_sid' => 'BU'.str_repeat('d', 32),
            'brand_sid' => 'BN'.str_repeat('e', 32), 'campaign_sid' => 'QE'.str_repeat('f', 32),
            'messaging_service_sid' => 'MG'.str_repeat('c', 32), 'phone_number' => '+12025550124',
        ],
    ]);
    $this->signup = app(WrenSignupSms::class);
    $this->consent = app(WrenOrganizerConsent::class);
    $this->signupRows = fn () => $this->store->query('deliveries', $this->tenant->id)->where('recipient_key', hash('sha256', 'roster_sms'));
    $this->confirmationRows = fn () => $this->store->query('deliveries', $this->tenant->id)->where('recipient_key', hash('sha256', WrenOrganizerConfirmation::CHANNEL));
    $this->enroll = function () {
        $sender = $this->mock(WrenOrganizerSmsSender::class);
        $sender->shouldReceive('send')->once()->andReturn(['status' => 'accepted', 'provider_message_id' => 'SM'.str_repeat('c', 32), 'error' => null]);
        $revision = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
        $this->consent->confirm($this->tenant->id, $revision);
        $this->app->forgetInstance(WrenOrganizerSmsSender::class);
    };
    $this->submit = function (string $key = 'submission-one', string $event = 'family_registration_submitted') {
        return app(SoccerEvents::class)->record($this->tenant->id, $this->season, $this->family,
            $event, ['registration_ids' => ['fictional-first-child', 'fictional-second-child']], key: $key);
    };
});

it('sends one organizer text for a soccer family submission with the correct private season roster', function () {
    ($this->enroll)();
    $providerId = 'SM'.str_repeat('1', 32);
    $endpoint = 'https://api.twilio.com/2010-04-01/Accounts/'.$this->account->provider_account_id.'/Messages.json';
    Http::fake([$endpoint => Http::response(['sid' => $providerId, 'status' => 'queued'], 201)]);
    app(TenantMessagingUsageService::class)->fund($this->tenant->id, 5000000, 'sms-fixture-credit');
    ($this->submit)();
    ($this->submit)();
    ($this->submit)('amendment', 'application_amended');
    ($this->submit)('payment', 'payment_confirmed');
    $row = ($this->signupRows)()->sole();
    $payload = $this->store->decrypt($row->payload);
    expect($payload['channel'])->toBe('roster_sms')
        ->and($payload['phone'])->toBe($this->phone)
        ->and($row->payload)->not->toContain($this->phone)
        ->and($payload['body'])->not->toContain('Private Family', 'fixture-family@example.com', 'fictional-first-child');
    preg_match('~https://[^\s]+~', $payload['body'], $links);
    $link = parse_url($links[0]);
    parse_str($link['query'], $query);
    expect($link['host'])->toBe(parse_url(config('soccer.backend_origin'), PHP_URL_HOST))
        ->and($link['path'])->toBe('/soccer/players')
        ->and($query)->toMatchArray(['tenant' => 'wren-family-soccer', 'season' => $this->season]);

    $worker = app(SoccerDeliveryService::class);
    $this->travelTo(CarbonImmutable::parse('2026-11-30 21:00', 'America/New_York'));
    $worker->run($this->tenant->id);
    expect($this->store->row('deliveries', $this->tenant->id, $row->id)->status)->toBe('pending');
    Http::assertNothingSent();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00', 'America/New_York'));
    $worker->run($this->tenant->id);
    $worker->run($this->tenant->id);
    $sent = $this->store->row('deliveries', $this->tenant->id, $row->id);
    expect($sent->status)->toBe('accepted')->and($sent->provider_message_id)->toBe($providerId);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === $endpoint && $request['To'] === $this->phone
        && $request['MessagingServiceSid'] === $this->account->provider_resource_id && $request['Body'] === $payload['body']);
});

it('requires a verified Wren sender and recipient even when a legacy sender is configured', function () {
    ($this->enroll)();
    $tenant = $this->tenant->id;
    expect($this->signup->payload($tenant, 'soccer', $this->season))->not->toBeNull();
    $other = Tenant::create(['name' => 'Other', 'slug' => 'other-program']);
    $this->store->saveSettings($other->id, ['roster_signup_sms_phone' => $this->phone]);
    $copy = $this->account->replicate();
    $copy->tenant_id = $other->id;
    $copy->provider_account_id = 'AC'.str_repeat('9', 32);
    $copy->save();
    expect($this->signup->payload($other->id, 'soccer', $this->season))->toBeNull();

    config(['marketing.sms.dry_run' => true]);
    expect($this->signup->payload($tenant, 'soccer', $this->season))->toBeNull();
    config(['marketing.sms.dry_run' => false]);
    $this->store->saveSettings($tenant, []);
    expect($this->signup->payload($tenant, 'soccer', $this->season))->toBeNull();
    $this->store->saveSettings($tenant, ['roster_signup_sms_phone' => $this->phone]);
    $this->account->update(['status' => 'awaiting_business_profile']);
    expect($this->signup->payload($tenant, 'soccer', $this->season))->toBeNull();
    $this->account->update(['status' => 'ready', 'provider_account_id' => config('services.twilio.account_sid')]);
    expect($this->signup->payload($tenant, 'soccer', $this->season))->toBeNull();
    $this->account->delete();
    config(['marketing.messaging.platform.legacy_tenant_ids' => [$tenant]]);
    ($this->submit)();
    expect(($this->signupRows)()->count())->toBe(0);
    Http::assertNothingSent();
});

it('suppresses a queued signup after recipient changes without redirecting it to the new phone', function () {
    ($this->enroll)();
    ($this->submit)();
    $this->store->saveSettings($this->tenant->id, ['roster_signup_sms_phone' => '+12025550125']);
    app(SoccerDeliveryService::class)->run($this->tenant->id);
    expect(($this->signupRows)()->sole()->status)->toBe('suppressed');
    Http::assertNothingSent();
});

it('honors a verified organizer STOP across both programs without requiring the organizer to register for either program', function () {
    ($this->enroll)();
    ($this->submit)();
    $url = url('/api/soccer/sms');
    $input = ['AccountSid' => $this->account->provider_account_id, 'Body' => 'STOP', 'From' => $this->phone,
        'MessageSid' => 'SM'.str_repeat('2', 32), 'To' => $this->account->sender_identifier];
    $this->post($url, $input)->assertForbidden();
    expect($this->signup->payload($this->tenant->id, 'soccer', $this->season))->not->toBeNull();
    ksort($input);
    $signed = $url;
    foreach ($input as $key => $value) {
        $signed .= $key.$value;
    }
    $signature = base64_encode(hash_hmac('sha1', $signed, 'fixture-child-auth', true));
    $this->post($url, $input, ['X-Twilio-Signature' => $signature])->assertOk();
    expect($this->signup->payload($this->tenant->id, 'soccer', $this->season))->toBeNull()
        ->and($this->signup->payload($this->tenant->id, 'watershed'))->toBeNull();
    ($this->submit)('next-signup');
    app(SoccerDeliveryService::class)->run($this->tenant->id);
    expect(($this->signupRows)()->sole()->status)->toBe('suppressed');
    Http::assertNothingSent();
});

it('enqueues only future submissions after opt-in and suppresses queued alerts across withdrawal and re-enrollment', function () {
    $consent = app(WrenOrganizerConsent::class);
    ($this->submit)('before-consent');
    expect($this->signup->payload($this->tenant->id, 'watershed'))->toBeNull();
    ($this->enroll)();
    ($this->submit)('before-consent');
    expect(($this->signupRows)()->count())->toBe(0);
    ($this->submit)('after-consent');
    $consent->revoke($this->tenant->id, $this->phone, $this->organizer);
    ($this->enroll)();
    app(SoccerDeliveryService::class)->run($this->tenant->id);
    expect(($this->signupRows)()->sole()->status)->toBe('suppressed');

    $this->organizer->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    expect($this->signup->payload($this->tenant->id, 'soccer'))->toBeNull();
    Http::assertNothingSent();
});

it('durably confirms a fresh opt-in immediately even at night and holds signup alerts until provider acceptance', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 01:00', 'America/New_York'));
    $providerId = 'SM'.str_repeat('8', 32);
    $endpoint = 'https://api.twilio.com/2010-04-01/Accounts/'.$this->account->provider_account_id.'/Messages.json';
    Http::fake([$endpoint => Http::response(['sid' => $providerId, 'status' => 'queued'], 201)]);
    app(TenantMessagingUsageService::class)->fund($this->tenant->id, 5000000, 'confirm-fixture-credit');
    $revision = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    expect($this->signup->payload($this->tenant->id, 'soccer'))->toBeNull();
    $this->consent->confirm($this->tenant->id, $revision);
    $replay = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    $this->consent->confirm($this->tenant->id, $replay);
    // Simulate a crash after the provider receipt settled but before the delivery row was updated.
    ($this->confirmationRows)()->update(['status' => 'sending', 'provider_message_id' => null, 'updated_at' => now()->subMinutes(11)]);
    app(SoccerDeliveryService::class)->run($this->tenant->id);
    expect($replay)->toBe($revision)->and($this->consent->activeRevision($this->tenant->id, $this->phone))->toBe($revision)
        ->and(($this->confirmationRows)()->sole()->provider_message_id)->toBe($providerId);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === $endpoint && $request['To'] === $this->phone && $request['Body'] === WrenOrganizerConsent::CONFIRMATION);
});

it('recovers an unsent confirmation and retries only a definite throttle with a bounded delay', function () {
    $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    $sender = $this->mock(WrenOrganizerSmsSender::class);
    $sender->shouldReceive('send')->twice()->andReturn(
        ['status' => 'failed', 'error' => '429', 'provider_message_id' => null],
        ['status' => 'accepted', 'error' => null, 'provider_message_id' => 'SM'.str_repeat('b', 32)],
    );
    $worker = app(SoccerDeliveryService::class);
    $worker->run($this->tenant->id);
    $worker->run($this->tenant->id);
    expect(($this->confirmationRows)()->sole()->attempts)->toBe(1)->and($this->consent->activeRevision($this->tenant->id, $this->phone))->toBeNull();
    $this->travel(6)->minutes();
    $worker->run($this->tenant->id);
    expect(($this->confirmationRows)()->sole()->status)->toBe('accepted');
    Http::assertNothingSent();
});

it('never replays an ambiguous confirmation or sends to a changed recipient', function () {
    $revision = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    ($this->confirmationRows)()->update(['status' => 'sending', 'attempts' => 1, 'updated_at' => now()->subMinutes(15)]);
    app(SoccerDeliveryService::class)->run($this->tenant->id);
    $this->consent->confirm($this->tenant->id, $revision);
    expect($this->consent->enrollment($this->tenant->id, $this->phone)['confirmation_status'])->toBe('uncertain');
    $this->consent->revoke($this->tenant->id, $this->phone, $this->organizer);
    $revision = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    $this->store->saveSettings($this->tenant->id, ['roster_signup_sms_phone' => '+12025550129']);
    $this->consent->confirm($this->tenant->id, $revision);
    expect(($this->confirmationRows)()->where('status', 'suppressed')->count())->toBe(1);
    Http::assertNothingSent();
});

it('records no opt-in or confirmation while carrier registration is pending', function () {
    $this->account->update(['status' => 'awaiting_business_profile']);
    expect(fn () => $this->consent->grant($this->tenant, $this->organizer, $this->phone))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(($this->confirmationRows)()->count())->toBe(0)
        ->and(\Illuminate\Support\Facades\DB::table('wren_organizer_sms_consents')->count())->toBe(0);
    Http::assertNothingSent();
});

it('preserves a recorded organizer STOP received while the configured mobile is changed', function () {
    ($this->enroll)();
    $this->store->saveSettings($this->tenant->id, ['roster_signup_sms_phone' => '+12025550129']);
    app(SoccerSmsConsent::class)->revokePhone($this->tenant->id, $this->phone, 'SM'.str_repeat('e', 32));
    $this->store->saveSettings($this->tenant->id, ['roster_signup_sms_phone' => $this->phone]);
    expect($this->consent->enrollment($this->tenant->id, $this->phone))->toBeNull()
        ->and($this->consent->blocked($this->tenant->id, $this->phone))->toBeTrue();
    Http::assertNothingSent();
});

it('retains a definitive receipt returned after a recovery worker marks the same attempt uncertain', function () {
    $revision = $this->consent->grant($this->tenant, $this->organizer, $this->phone);
    $sender = $this->mock(WrenOrganizerSmsSender::class);
    $sender->shouldReceive('send')->once()->andReturnUsing(function () {
        ($this->confirmationRows)()->update(['status' => 'uncertain']);

        return ['status' => 'accepted', 'error' => null, 'provider_message_id' => 'SM'.str_repeat('a', 32)];
    });
    $this->consent->confirm($this->tenant->id, $revision);
    expect($this->consent->activeRevision($this->tenant->id, $this->phone))->toBe($revision);
});
