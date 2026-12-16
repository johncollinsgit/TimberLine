<?php

use App\Models\ServiceInquiry;
use App\Models\Tenant;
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
                ->assertSeeText('A website and your own customized web app')
                ->assertSeeText('No charge today.')->assertSee('value="'.$source.'"', false);
            $input = ['source_page' => $source, 'name' => 'Fictional Owner', 'email' => $email,
                'calculator_payload' => ['consultation' => ['setup_cents' => 0, 'monthly_minutes' => 9999, 'paid' => true]]];
            $this->from($url)->post(route('evergrove.inquiries.store'), $input)->assertSessionHasErrors('pain_point');
            expect(ServiceInquiry::query()->where('email', $email)->exists())->toBeFalse();
            $this->from($url)->post(route('evergrove.inquiries.store'), [...$input, 'pain_point' => 'Connect my service calls and customer history.'])
                ->assertRedirect($url)->assertSessionHasNoErrors();
            $this->flushSession();
            $inquiry = ServiceInquiry::query()->where('email', $email)->sole();
            $launch = $inquiry->calculator_payload['consultation'];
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
        ->assertSeeText('Request a meeting')->assertDontSeeText('No charge today.');
});
