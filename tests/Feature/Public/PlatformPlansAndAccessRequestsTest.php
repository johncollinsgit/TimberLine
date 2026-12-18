<?php

use App\Models\CustomerAccessRequest;
use App\Models\OperatorAlertLog;
use App\Models\User;
use App\Notifications\WholesaleApplicationReviewNotification;
use App\Services\Marketing\TwilioProviderClient;
use App\Support\Wholesale\WholesaleApplicationInboxUrl;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->withoutVite();
});

test('public plans page renders the current offer and separate add-ons', function (): void {
    $this->get(route('platform.plans'))
        ->assertOk()
        ->assertSee('data-premium-motion="public"', false)
        ->assertSeeText('Plans')
        ->assertSeeText('Included with Store')
        ->assertSeeText('Compare plans')
        ->assertSeeText('Separate premium software')
        ->assertSeeText('Teams')
        ->assertSeeText('$299/month per business')
        ->assertSeeText('$499 one-time setup')
        ->assertSeeText('Additional text, email, and AI usage fees may apply.')
        ->assertDontSeeText('$89/mo')
        ->assertDontSeeText('$149/mo')
        ->assertDontSeeText('$249/mo');
});

test('public demo request page renders access request form', function (): void {
    $this->get(route('platform.demo'))
        ->assertOk()
        ->assertSee('name="intent" value="demo"', false)
        ->assertSeeText('Request demo access')
        ->assertSeeText('See Everbranch in action.')
        ->assertSeeText('Business type')
        ->assertSeeText('Team size')
        ->assertSeeText('Already have access? Sign in')
        ->assertSeeText('Electrician')
        ->assertDontSeeText('We only ask for the basics on this screen.')
        ->assertDontSeeText('What happens next')
        ->assertDontSeeText('Need a different path?');
});

test('assisted access remains available behind the branch builder', function (): void {
    $this->get(route('platform.request-access'))
        ->assertOk()
        ->assertSee('name="intent" value="production"', false)
        ->assertSeeText('Simplify your life,')
        ->assertSeeText('Get more time with your family.')
        ->assertSeeText('Full name')
        ->assertSeeText('Company name')
        ->assertSeeText('Email')
        ->assertSeeText('Business type')
        ->assertSeeText('Team size')
        ->assertSeeText('Choose branches and more details')
        ->assertSeeText('Your workspace')
        ->assertSeeText('Preferred offer')
        ->assertSeeText('Choose your core branches')
        ->assertSeeText('Already have access? Sign in')
        ->assertSeeText('Pricing')
        ->assertSeeText('Everbranch pricing')
        ->assertSeeText('$299')
        ->assertSeeText('$499 one-time')
        ->assertSeeText('$798')
        ->assertSeeText('Additional text, email, and AI usage fees may apply.')
        ->assertDontSeeText('$89/mo')
        ->assertDontSeeText('$149/mo')
        ->assertDontSeeText('Limited to 10')
        ->assertDontSeeText('Starter includes everything')
        ->assertSeeText('Electrician')
        ->assertDontSeeText('CLIENT SIGNUP')
        ->assertDontSeeText('Production access request')
        ->assertDontSeeText('Just the basics to start. Optional details stay hidden until you need them.')
        ->assertDontSeeText('We only ask for the basics on this screen.')
        ->assertDontSeeText('Optional fields only')
        ->assertDontSeeText('Nothing bills from this page.')
        ->assertDontSeeText('We review the request first, then send one setup email if approved.')
        ->assertDontSeeText('What happens next')
        ->assertDontSeeText('Need a different path?')
        ->assertDontSeeText('Production path')
        ->assertDontSeeText('Demo path');
});

test('demo access request submission persists a pending request', function (): void {
    config()->set('tenancy.onboarding.demo_tenant_slug', 'demo');

    $this->post(route('platform.access-request'), [
        'intent' => 'demo',
        'name' => 'Demo User',
        'email' => 'demo-user@example.com',
        'company' => 'Demo Co',
        'message' => 'I want to see the demo workspace.',
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'demo'], absolute: false));

    $request = CustomerAccessRequest::query()->first();
    expect($request)->not->toBeNull();

    expect($request->intent)->toBe('demo')
        ->and($request->status)->toBe('pending')
        ->and($request->requested_tenant_slug)->toBe('demo');
    expect((string) data_get($request->metadata, 'preferred_plan_key', ''))->toBe('');
    expect((string) data_get($request->metadata, 'business_type', ''))->toBe('');

    $user = User::query()->where('email', 'demo-user@example.com')->first();
    expect($user)->not->toBeNull()
        ->and((bool) $user->is_active)->toBeFalse()
        ->and((string) $user->requested_via)->toBe('customer_demo');
});

test('a real guided walkthrough request sends one production safe operator text', function (): void {
    Notification::fake();
    config()->set('everbranch.operator_alert_sms_enabled', true);
    config()->set('everbranch.operator_alert_phone', '+1 (555) 010-0101');

    $twilio = \Mockery::mock(TwilioProviderClient::class);
    $twilio->shouldReceive('sendSms')
        ->once()
        ->with(
            '15550100101',
            'Everbranch: New guided walkthrough request from Ridge Workshop.',
            \Mockery::on(fn (array $options): bool => ($options['source_type'] ?? null) === 'operator_alert')
        )
        ->andReturn(['success' => true, 'provider' => 'twilio', 'error_code' => null]);
    app()->instance(TwilioProviderClient::class, $twilio);

    $url = 'https://theeverbranch.com/platform/access-request';
    $payload = [
        'intent' => 'demo',
        'name' => 'Riley Morgan',
        'email' => 'owner@ridgeworkshop.co',
        'company' => 'Ridge Workshop',
        'message' => 'I would like a walkthrough.',
    ];

    $this->post($url, $payload)
        ->assertRedirect(route('platform.request-submitted', ['intent' => 'demo'], absolute: false));
    $this->post($url, $payload)
        ->assertRedirect(route('platform.request-submitted', ['intent' => 'demo'], absolute: false));

    expect(OperatorAlertLog::query()->where('event_key', 'platform_access_request.created')->count())->toBe(1)
        ->and(OperatorAlertLog::query()->where('event_key', 'platform_access_request.created')->value('status'))->toBe('sent');
});

test('demo request captures business context without production commercial writes', function (): void {
    config()->set('tenancy.onboarding.demo_tenant_slug', 'demo');

    $this->post(route('platform.access-request'), [
        'intent' => 'demo',
        'name' => 'Demo Context User',
        'email' => 'demo-context@example.com',
        'business_type' => 'landscaper',
        'team_size' => '1_5',
        'timeline' => 'researching',
        'website' => 'https://demo-context.example.com',
        'preferred_plan_key' => 'standard',
        'branches_interest' => ['sms'],
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'demo'], absolute: false));

    $request = CustomerAccessRequest::query()->where('email', 'demo-context@example.com')->firstOrFail();

    expect((string) data_get($request->metadata, 'business_type'))->toBe('landscaper')
        ->and((string) data_get($request->metadata, 'team_size'))->toBe('1_5')
        ->and((string) data_get($request->metadata, 'timeline'))->toBe('researching')
        ->and((string) data_get($request->metadata, 'website'))->toBe('https://demo-context.example.com')
        ->and((string) data_get($request->metadata, 'preferred_plan_key'))->toBe('standard')
        ->and((array) data_get($request->metadata, 'branches_interest'))->toBe(['sms']);
});

test('public access request accepts electrician business type while the customer tutorial is hidden', function (): void {
    $this->from(route('platform.start'))
        ->post(route('platform.access-request'), [
            'intent' => 'production',
            'us_business' => '1',
            'name' => 'Acme Ops',
            'email' => 'ops-electrician@acme.example.com',
            'business_type' => 'electrician',
        ])
        ->assertRedirect(route('platform.request-submitted', ['intent' => 'production'], absolute: false))
        ->assertSessionHasNoErrors();
    expect(CustomerAccessRequest::query()->sole()->metadata['business_type'])->toBe('electrician');
});

test('public access request can still accept electrician business type when the customer tutorial flag is enabled', function (): void {
    config()->set('features.customer_electrician_tutorial', true);
    config()->set('tenancy.onboarding.demo_tenant_slug', 'demo');

    $this->post(route('platform.access-request'), [
        'intent' => 'demo',
        'name' => 'Demo Electrician',
        'email' => 'demo-electrician@example.com',
        'business_type' => 'electrician',
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'demo'], absolute: false));

    $request = CustomerAccessRequest::query()->where('email', 'demo-electrician@example.com')->firstOrFail();

    expect((string) data_get($request->metadata, 'business_type'))->toBe('electrician');
});

test('production access request submission preserves requested tenant slug', function (): void {
    $this->post(route('platform.access-request'), [
        'intent' => 'production',
        'us_business' => '1',
        'name' => 'Acme Ops',
        'email' => 'ops@acme.example.com',
        'company' => 'Acme Candle Co',
        'requested_tenant_slug' => 'acme',
        'business_type' => 'landscaper',
        'team_size' => '6_20',
        'timeline' => '30_days',
        'website' => 'https://acme.example.com',
        'message' => 'Please approve us for production.',
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'production'], absolute: false));

    $request = CustomerAccessRequest::query()->where('email', 'ops@acme.example.com')->first();
    expect($request)->not->toBeNull()
        ->and($request->intent)->toBe('production')
        ->and($request->application_kind)->toBe(CustomerAccessRequest::KIND_PLATFORM_ACCESS)
        ->and($request->requested_tenant_slug)->toBe('acme')
        ->and((string) data_get($request->metadata, 'business_type'))->toBe('landscaper')
        ->and((string) data_get($request->metadata, 'team_size'))->toBe('6_20')
        ->and((string) data_get($request->metadata, 'timeline'))->toBe('30_days')
        ->and((string) data_get($request->metadata, 'website'))->toBe('https://acme.example.com');
});

test('production access request submission notifies wholesale reviewers with a direct admin link', function (): void {
    Notification::fake();

    $this->post(route('platform.access-request'), [
        'intent' => 'production',
        'us_business' => '1',
        'name' => 'Acme Ops',
        'email' => 'ops-review@acme.example.com',
        'company' => 'Acme Candle Co',
        'requested_tenant_slug' => 'acme',
        'message' => 'Please approve us for production.',
    ])->assertRedirect(route('platform.request-submitted', ['intent' => 'production'], absolute: false));

    $requestRecord = CustomerAccessRequest::query()->where('email', 'ops-review@acme.example.com')->firstOrFail();

    Notification::assertSentOnDemand(WholesaleApplicationReviewNotification::class, function (
        WholesaleApplicationReviewNotification $notification,
        array $channels,
        \Illuminate\Notifications\AnonymousNotifiable $notifiable
    ) use ($requestRecord): bool {
        $mailMessage = $notification->toMail($notifiable);
        $expectedUrl = app(WholesaleApplicationInboxUrl::class)->detailUrl($requestRecord);

        expect($channels)->toContain('mail')
            ->and($notifiable->routes['mail'] ?? null)->toBe('modernforestryteam@gmail.com')
            ->and((string) $mailMessage->subject)->toBe('New wholesale application submitted')
            ->and((string) $mailMessage->actionUrl)->toBe($expectedUrl)
            ->and(implode(' ', $mailMessage->introLines))->toContain('ops-review@acme.example.com');

        return true;
    });
});

test('duplicate public submissions reuse the existing pending request', function (): void {
    $this->post(route('platform.access-request'), [
        'intent' => 'production',
        'us_business' => '1',
        'name' => 'Acme Ops',
        'email' => 'ops2@acme.example.com',
        'company' => 'Acme Candle Co',
        'requested_tenant_slug' => 'acme',
        'message' => 'First request.',
    ])->assertRedirect();

    $this->post(route('platform.access-request'), [
        'intent' => 'production',
        'us_business' => '1',
        'name' => 'Acme Ops Updated',
        'email' => 'ops2@acme.example.com',
        'company' => 'Acme Candle Co',
        'requested_tenant_slug' => 'acme',
        'message' => 'Second request.',
    ])->assertRedirect();

    expect(CustomerAccessRequest::query()->count())->toBe(1);
    $request = CustomerAccessRequest::query()->first();
    expect((string) $request->name)->toBe('Acme Ops Updated')
        ->and((string) $request->message)->toBe('Second request.');
});
