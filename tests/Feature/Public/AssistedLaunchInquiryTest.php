<?php

use App\Models\ServiceInquiry;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantBillingReceipt;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\Operations\OperatorAlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('assisted setup survives editing the inquiry, refuses forged pricing and never grants a login', function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    Mail::fake();
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->twice();
    $people = User::query()->count();
    $workspaces = Tenant::query()->count();
    $before = ServiceInquiry::query()->count();

    DB::beginTransaction();
    try {
        foreach (['solo' => ['Solo Trades', 15000, 10000, 30], 'signature' => ['Everbranch Signature', 49900, 29900, 120]] as $key => [$name, $setup, $monthly, $minutes]) {
            $url = '/platform/contact?intent=walkthrough&offer='.$key;
            $source = 'everbranch_walkthrough_'.$key;
            $email = 'launch-'.$key.'@example.test';
            $this->get($url)->assertOk()->assertSeeText($name)
                ->assertSeeText('My business is based in the United States.')
                ->assertSeeText('A website and your own customized web app')
                ->assertSeeText('No charge today.')->assertSee('value="'.$source.'"', false);
            $input = ['source_page' => $source, 'name' => 'Fictional Owner', 'email' => $email,
                'calculator_payload' => ['consultation' => ['setup_cents' => 0, 'monthly_minutes' => 9999, 'paid' => true]]];
            $this->from($url)->post(route('evergrove.inquiries.store'), $input)->assertSessionHasErrors(['pain_point', 'us_business']);
            $input['pain_point'] = 'Connect my service calls and customer history.';
            $this->from($url)->post(route('evergrove.inquiries.store'), [...$input, 'us_business' => '0'])->assertSessionHasErrors('us_business');
            expect(ServiceInquiry::query()->where('email', $email)->exists())->toBeFalse();
            $this->from($url)->post(route('evergrove.inquiries.store'), [...$input, 'us_business' => '1'])
                ->assertRedirect($url)->assertSessionHasNoErrors();
            $this->flushSession();
            $inquiry = ServiceInquiry::query()->where('email', $email)->sole();
            $launch = $inquiry->calculator_payload['consultation'];
            expect($launch['business_country'])->toBe('US')->and($launch['business_country_confirmed_at'])->not->toBeEmpty();
            expect($launch)->toMatchArray(['setup_cents' => $setup, 'monthly_cents' => $monthly, 'monthly_minutes' => $minutes,
                'offer' => $key, 'name' => $name, 'currency' => 'USD', 'setup_includes' => 'A website and your own customized web app'])
                ->not->toHaveKey('paid')
                ->and($inquiry->status)->toBe('new');
            if ($key === 'solo') {
                expect($launch['seats'])->toBe(1)
                    ->and($launch['module_keys'])->toContain('field_service', 'customers', 'documents', 'managed_website');
            }
        }

        expect(ServiceInquiry::query()->count())->toBe($before + 2)
            ->and(Tenant::query()->count())->toBe($workspaces)
            ->and(User::query()->count())->toBe($people);
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    } finally {
        DB::rollBack();
    }

    expect(ServiceInquiry::query()->count())->toBe($before);
});

test('invalid consultation links stay on the ordinary form', function (): void {
    $this->withoutVite();
    $this->get('/platform/contact?intent=walkthrough&offer=private')->assertOk()
        ->assertSeeText('Everbranch Signature')->assertSee('value="everbranch_walkthrough_signature"', false);
    $this->get('/platform/contact?intent=walkthrough&offer[]=solo')->assertOk()
        ->assertSeeText('Request a meeting')->assertDontSeeText('No charge today.')->assertDontSee('name="us_business"', false);
});

test('Enterprise collects a US pricing request without commercial terms or activation', function (): void {
    $this->withoutVite();
    $this->freezeTime();
    Http::preventStrayRequests();
    Notification::fake();
    Mail::fake();
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->once()
        ->with('service_inquiry.created', 'Everbranch: New Enterprise pricing request from Fictional Bay Group.',
            Mockery::on(fn (array $data): bool => $data['request_intent'] === 'Enterprise pricing'));
    $url = '/platform/contact?intent=walkthrough&offer=enterprise';
    $this->get($url)->assertOk()->assertSeeText('Everbranch Enterprise')->assertSeeText('Tell us about your team')
        ->assertSeeText('Priced per department workspace. Unlimited seats per department.')
        ->assertSeeText('Which departments and tools do you want to connect?')
        ->assertSeeText('Request Enterprise pricing')->assertSeeText('My business is based in the United States.')
        ->assertSeeText('no charge to request pricing')->assertSee('value="everbranch_walkthrough_enterprise"', false)
        ->assertDontSeeText('setup fee')->assertDontSeeText('/month')->assertDontSeeText('before work begins');

    $data = [
        'source_page' => 'everbranch_walkthrough_enterprise', 'name' => 'Fictional Owner',
        'email' => 'enterprise@example.test', 'company' => 'Fictional Bay Group',
        'calculator_payload' => [
            'pricing_request' => ['offer' => 'signature', 'monthly_cents' => 1, 'paid' => true, 'billing_unit' => 'seat', 'unlimited_seats_per_department' => false],
            'consultation' => ['module_keys' => ['teams'], 'setup_cents' => 1],
        ],
        'timeline' => array_key_first(config('evergrove.timeline_options', [])),
        'budget_range' => array_key_first(config('evergrove.budget_ranges', [])),
    ];
    $this->from($url)->post(route('evergrove.inquiries.store'), $data)->assertSessionHasErrors(['pain_point', 'us_business']);
    $data['pain_point'] = 'Connect field service and dispatch with our scheduling software.';
    $this->from($url)->post(route('evergrove.inquiries.store'), [...$data, 'us_business' => '0'])->assertSessionHasErrors('us_business');
    expect(ServiceInquiry::count())->toBe(0);
    $this->from($url)->post(route('evergrove.inquiries.store'), [...$data, 'us_business' => '1'])
        ->assertRedirect($url)->assertSessionHasNoErrors()->assertSessionHas('status', 'Thanks. We received your Enterprise pricing request.');
    $inquiry = ServiceInquiry::query()->sole();
    expect($inquiry->source_page)->toBe('everbranch_walkthrough_enterprise')
        ->and($inquiry->status)->toBe('new')->and($inquiry->company)->toBe($data['company'])
        ->and($inquiry->pain_point)->toBe($data['pain_point'])->and($inquiry->timeline)->toBeNull()->and($inquiry->budget_range)->toBeNull()
        ->and($inquiry->calculator_payload)->toEqual(['pricing_request' => [
            'offer' => 'enterprise', 'currency' => 'USD', 'business_country' => 'US',
            'billing_unit' => 'department_workspace', 'unlimited_seats_per_department' => true,
            'business_country_confirmed_at' => now()->toIso8601String(),
        ]]);
    foreach ([User::class, Tenant::class, TenantAccessProfile::class, TenantModuleEntitlement::class, TenantBillingReceipt::class] as $model) {
        expect($model::query()->count())->toBe(0);
    }
    Http::assertNothingSent();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

test('ordinary contact cannot manufacture an Enterprise pricing record', function (): void {
    $this->withoutVite();
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->once();
    $this->get('/platform/contact?offer=enterprise')->assertOk()->assertDontSee('name="us_business"', false);
    $this->post(route('evergrove.inquiries.store'), [
        'name' => 'Fictional Visitor', 'email' => 'visitor@example.test', 'source_page' => 'everbranch_contact',
        'calculator_payload' => ['pricing_request' => ['offer' => 'enterprise', 'business_country' => 'US']],
    ])->assertSessionHasNoErrors();
    expect(ServiceInquiry::query()->sole()->calculator_payload)->not->toHaveKey('pricing_request');
});
