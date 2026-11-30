<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Community\CommunityWebPush;
use App\Services\Soccer\SoccerDeliveryService;
use App\Services\Soccer\SoccerEvents;
use App\Services\Soccer\SoccerLaunchReadiness;
use App\Services\Soccer\SoccerStore;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config()->set(['soccer.notification_mode' => 'email', 'soccer.sms_enabled' => false, 'soccer.groupme_notifications_enabled' => true, 'mail.default' => 'array', 'soccer.bridge_secret' => str_repeat('b', 32), 'soccer.stripe_webhook_secret' => str_repeat('w', 32)]);
    Mail::purge('array');
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Wren', 'slug' => 'wren-family-soccer']);
    app(\App\Support\Tenancy\TenantContext::class)->set($this->tenant->id);
    $this->admin = User::factory()->create(['is_active' => true]);
    $this->admin->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->store = app(SoccerStore::class);
    $this->groups = ['soccer' => '101', 'head_coaches' => '102', 'all_coaches' => '103'];
    $this->store->saveSettings($this->tenant->id, ['groupme_groups' => $this->groups, 'verified_group_ids' => $this->groups, 'verified_group_user_id' => $this->admin->id, 'launch_verified' => true, 'launch_verified_mode' => 'email']);
    $this->store->insert('groupme_connections', $this->tenant->id, ['user_id' => $this->admin->id, 'provider_user_id' => '999', 'token' => Crypt::encryptString('fictional-groupme-token')]);
    $this->family = $this->store->insert('families', $this->tenant->id, ['email' => 'parent@example.com', 'verified_at' => now(), 'profile' => $this->store->encrypt(['phone' => '2025550101', 'parentName' => 'Private Parent'])]);
    $this->events = app(SoccerEvents::class);
    $this->delivery = app(SoccerDeliveryService::class);
});

it('allows verified email launch without SMS while preserving all other readiness gates', function () {
    config()->set(['mail.default' => 'smtp', 'marketing.sms.enabled' => false]);
    $payments = $this->mock(\App\Services\Billing\TenantPaymentsReadinessService::class);
    $payments->shouldReceive('readinessFor')->andReturn(['blockers' => []]);
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toBe([]);
    $settings = $this->store->settings($this->tenant->id);
    unset($settings['launch_verified_mode']);
    $this->store->saveSettings($this->tenant->id, $settings);
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toContain('Admin delivery and payment smoke verification is incomplete.');
    config()->set('mail.default', 'array');
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toContain('Sign-in email delivery must use a verified live mail transport.');
    config()->set('soccer.notification_mode', 'unexpected');
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toContain('Select a supported soccer notification mode.');
    config()->set('soccer.notification_mode', 'sms');
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toContain('Wren SMS sender is not ready.');
});

it('does not bypass payment or GroupMe readiness in email mode', function () {
    config()->set('mail.default', 'smtp');
    $this->mock(\App\Services\Billing\TenantPaymentsReadinessService::class)->shouldReceive('readinessFor')->andReturn(['blockers' => ['Card verification required.']]);
    $this->store->query('groupme_connections', $this->tenant->id)->delete();
    expect(app(SoccerLaunchReadiness::class)->blockers($this->tenant))->toContain('Card verification required.', 'An admin must connect GroupMe and verify membership in all three mapped groups.');
});

it('emails verified parents without SMS consent, records Messages, and does not resend', function () {
    $this->events->record($this->tenant->id, null, $this->family, 'initial_registration', [], key: 'family-submit', familyText: 'Your places are reserved.');
    $this->events->record($this->tenant->id, null, $this->family, 'initial_registration', [], key: 'family-submit', familyText: 'Your places are reserved.');
    $this->delivery->run($this->tenant->id);
    $this->delivery->run($this->tenant->id);
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
    $delivery = $this->store->query('deliveries', $this->tenant->id)->sole();
    expect($delivery->status)->toBe('accepted')->and($delivery->attempts)->toBe(1)->and($delivery->provider_message_id)->not->toBeNull();
    expect(\App\Models\MessagingConversation::query()->forTenantId($this->tenant->id)->where('channel', 'email')->sole()->messages()->count())->toBe(1);
    Http::assertNothingSent();
});

it('sends generic Head Coaches alerts and private parent updates with replay-safe GroupMe requests', function () {
    Http::fake([
        'api.groupme.com/v3/groups/102' => Http::response(['response' => ['members' => [['user_id' => '999']]]]),
        'api.groupme.com/v3/groups/102/messages' => Http::sequence()->push([], 500)->push(['response' => ['message' => ['id' => '456']]], 201),
    ]);
    $this->events->record($this->tenant->id, null, $this->family, 'family_waitlisted', ['summary' => 'Private medical information and manual reason'], waitlist: true);
    $this->delivery->run($this->tenant->id);
    $this->store->query('deliveries', $this->tenant->id)->where('status', 'failed')->update(['retry_at' => now()->subMinute()]);
    $this->delivery->run($this->tenant->id);
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
    $posts = Http::recorded(fn ($request) => $request->method() === 'POST')->values();
    expect($posts)->toHaveCount(2)->and($posts[0][0]['message']['source_guid'])->toBe($posts[1][0]['message']['source_guid']);
    expect($posts[0][0]['message']['text'])->toContain('/soccer/messages')->not->toContain('Private', 'medical', 'parent@example.com', '?pay=');
    expect($this->store->query('deliveries', $this->tenant->id)->where('status', 'accepted')->count())->toBe(2);
});

it('checks current admin role and provider group membership before automatic alerts', function () {
    Http::fake(['api.groupme.com/v3/groups/102' => Http::response(['response' => ['members' => []]])]);
    $this->events->record($this->tenant->id, null, null, 'waitlist_reactivated', [], waitlist: true);
    $this->delivery->run($this->tenant->id);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    $this->admin->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->store->query('deliveries', $this->tenant->id)->update(['retry_at' => now()->subMinute()]);
    $this->delivery->run($this->tenant->id);
    Http::assertSentCount(1);
    expect($this->store->query('deliveries', $this->tenant->id)->sole()->status)->toBe('failed');
});

it('keeps parent emails and suppresses queued GroupMe alerts when notifications are disabled', function () {
    $this->events->record($this->tenant->id, null, $this->family, 'family_waitlisted', [], waitlist: true);
    $queued = $this->store->query('deliveries', $this->tenant->id)->get()->first(fn ($row) => ($this->store->decrypt($row->payload)['channel'] ?? null) === 'groupme');
    $this->store->query('deliveries', $this->tenant->id)->where('id', $queued->id)->update(['status' => 'failed']);
    config()->set('soccer.groupme_notifications_enabled', false);
    $this->events->record($this->tenant->id, null, $this->family, 'waitlist_reactivated', [], waitlist: true);
    $this->delivery->run($this->tenant->id);

    expect($this->store->row('deliveries', $this->tenant->id, $queued->id)->status)->toBe('suppressed');
    expect($this->store->row('deliveries', $this->tenant->id, $queued->id)->error)->toBe('groupme_notifications_disabled');
    expect($this->store->query('deliveries', $this->tenant->id)->count())->toBe(3);
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(2);
    Http::assertNothingSent();
});

it('suppresses stale invoice emails and changed family addresses before SMTP', function () {
    $season = $this->store->insert('seasons', $this->tenant->id, ['season_key' => 'spring-2027', 'name' => 'Spring', 'teams' => '{}']);
    $invoice = $this->store->insert('invoices', $this->tenant->id, ['season_id' => $season, 'family_id' => $this->family, 'offer_group' => (string) \Illuminate\Support\Str::uuid(), 'registration_ids' => '[]', 'amount_cents' => 3000, 'expires_at' => now()->addHour()]);
    $this->events->record($this->tenant->id, $season, $this->family, 'payment_reminder', ['invoice_id' => $invoice], familyText: 'Pay your invoice.');
    $this->store->query('invoices', $this->tenant->id)->where('id', $invoice)->update(['status' => 'paid']);
    $this->events->record($this->tenant->id, null, $this->family, 'payment_confirmed', [], familyText: 'Payment received.');
    $this->store->query('families', $this->tenant->id)->where('id', $this->family)->update(['email' => 'changed@example.com']);
    $this->delivery->run($this->tenant->id);
    expect($this->store->query('deliveries', $this->tenant->id)->where('status', 'suppressed')->count())->toBe(2)->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(0);
});

it('does not send to an unverified family or automatically retry ambiguous SMTP failures', function () {
    $this->store->query('families', $this->tenant->id)->where('id', $this->family)->update(['verified_at' => null]);
    $this->events->record($this->tenant->id, null, $this->family, 'initial_registration', [], familyText: 'Reserved.');
    expect($this->store->query('deliveries', $this->tenant->id)->count())->toBe(0);
    $this->store->query('families', $this->tenant->id)->where('id', $this->family)->update(['verified_at' => now()]);
    $this->events->record($this->tenant->id, null, $this->family, 'initial_registration', [], familyText: 'Reserved.');
    Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Ambiguous SMTP timeout'));
    $this->delivery->run($this->tenant->id);
    $this->delivery->run($this->tenant->id);
    expect($this->store->query('deliveries', $this->tenant->id)->sole()->status)->toBe('uncertain');
});

it('queues one Community soccer push per subscribed device only for a new family submission', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-30 22:00', 'America/New_York'));
    $tenant = $this->tenant->id;
    $season = $this->store->insert('seasons', $tenant, ['season_key' => 'spring-2027', 'name' => 'Spring', 'teams' => '{}']);
    $devices = [
        ['subscription_id' => 41, 'user_id' => $this->admin->id, 'revision' => (string) \Illuminate\Support\Str::uuid()],
        ['subscription_id' => 42, 'user_id' => $this->admin->id, 'revision' => (string) \Illuminate\Support\Str::uuid()],
    ];
    $transport = $this->mock(CommunityWebPush::class);
    $transport->shouldReceive('recipients')->twice()->with($tenant, 'soccer')->andReturn([], $devices);
    $earlier = fn () => $this->events->record($tenant, $season, $this->family, 'family_registration_submitted', ['registration_ids' => ['previous-player']], key: 'before-subscription');
    $earlier();
    $registrations = ['registration_ids' => ['child-one', 'child-two']];
    $submit = fn () => $this->events->record($tenant, $season, $this->family, 'family_registration_submitted', $registrations, key: 'submission', familyText: 'Application received');
    $id = $submit();
    expect($submit())->toBe($id);
    $earlier();
    foreach (['payment_confirmed', 'application_amended', 'organizer_fee_waived'] as $action) {
        $this->events->record($tenant, $season, $this->family, $action, $registrations);
    }
    $rows = $this->store->query('deliveries', $tenant)->where('recipient_key', 'like', 'push:%')->orderBy('recipient_key')->get();
    expect($rows)->toHaveCount(2);
    foreach ($rows as $i => $row) {
        $payload = $this->store->decrypt($row->payload);
        expect($row->event_id)->toBe($id)
            ->and($row->payload)->not->toContain($devices[$i]['revision'])
            ->and($payload)->toBe(['channel' => 'web_push', ...$devices[$i], 'season' => $season]);
        $transport->shouldReceive('deliver')->once()->with($tenant, 'soccer', $payload, 'soccer:signup-push:'.$row->id)
            ->andReturn(['status' => $i ? 'suppressed' : 'accepted', 'error' => $i ? 'subscription_changed' : null]);
    }
    $this->delivery->run($tenant);
    $this->delivery->run($tenant);
    expect($this->store->row('deliveries', $tenant, $rows[0]->id)->status)->toBe('accepted')
        ->and($this->store->row('deliveries', $tenant, $rows[1]->id)->status)->toBe('suppressed')
        ->and(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
    Http::assertNothingSent();
});

it('waits five minutes before retrying a rate-limited Community push and stops at five attempts', function () {
    $tenant = $this->tenant->id;
    $row = $this->store->insert('deliveries', $tenant, [
        'event_id' => (string) \Illuminate\Support\Str::uuid(), 'recipient_key' => 'push:27',
        'payload' => $this->store->encrypt(['channel' => 'web_push', 'subscription_id' => 27,
            'user_id' => $this->admin->id, 'revision' => (string) \Illuminate\Support\Str::uuid()]),
    ]);
    $transport = $this->mock(CommunityWebPush::class);
    $transport->shouldReceive('deliver')->times(5)->with($tenant, 'soccer', Mockery::type('array'), 'soccer:signup-push:'.$row)
        ->andReturn(['status' => 'failed', 'error' => 'rate_limited']);
    $this->delivery->run($tenant);
    $this->delivery->run($tenant);
    expect($this->store->row('deliveries', $tenant, $row)->attempts)->toBe(1);
    foreach (range(1, 5) as $tick) {
        $this->travel(5)->minutes();
        $this->delivery->run($tenant);
    }
    $done = $this->store->row('deliveries', $tenant, $row);
    expect($done->status)->toBe('rejected')->and($done->attempts)->toBe(5);
});
