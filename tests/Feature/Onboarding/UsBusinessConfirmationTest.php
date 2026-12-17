<?php

use App\Models\CustomerAccessRequest;
use App\Models\ServiceInquiry;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\User;
use App\Services\Onboarding\FirstLoginWorkspaceProvisioner;
use App\Services\Operations\OperatorAlertService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    Mail::fake();
    config(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true]);
});

test('new email and Google owners confirm their business location before creating a private workspace', function (string $source, bool $store): void {
    $owner = User::factory()->create([
        'role' => 'self_service_pending', 'is_active' => true, 'email_verified_at' => now(), 'requested_via' => $source,
        'onboarding_guide_answers' => ['business_template' => 'generic', 'store_start' => $store],
    ]);
    $this->actingAs($owner)->get(route('workspace.first-login'))->assertOk()
        ->assertSee('name="us_business" value="1" required', false)
        ->assertSeeText('My business is based in the United States.');
    $input = ['workspace_name' => 'Fictional Bay Studio', 'business_country' => 'US', 'business_country_confirmed_at' => 'forged'];
    foreach ([[], ['us_business' => '0'], ['us_business' => 'CA'], ['us_business' => ['1']]] as $invalid) {
        $this->post(route('workspace.first-login.store'), [...$input, ...$invalid])->assertSessionHasErrors('us_business');
    }
    expect(fn () => app(FirstLoginWorkspaceProvisioner::class)->provision($owner, 'Fictional Bay Studio', 'generic', [], []))
        ->toThrow(ValidationException::class);
    expect(Tenant::count())->toBe(0)->and(TenantAccessProfile::count())->toBe(0);

    $this->post(route('workspace.first-login.store'), [...$input, 'us_business' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $profile = TenantAccessProfile::query()->sole();
    expect($profile->metadata['business_country'])->toBe('US')
        ->and($profile->metadata['business_country_confirmed_at'])->not->toBe('forged')
        ->and($owner->fresh()->onboarding_guide_answers['us_business'])->toBeTrue();

    // A previously provisioned account must never need a new declaration.
    $profile->forceFill(['metadata' => collect($profile->metadata)->except(['business_country', 'business_country_confirmed_at'])->all()])->save();
    $this->post(route('workspace.first-login.store'), $input)->assertRedirect()->assertSessionHasNoErrors();
    expect(Tenant::count())->toBe(1)->and($profile->fresh()->metadata)->not->toHaveKey('business_country');
    Http::assertNothingSent();
})->with([['self_service_registration', true], ['google', false]]);

test('only production access requests require a US declaration before creating a pending account', function (): void {
    $this->get(route('platform.demo'))->assertOk()->assertDontSee('name="us_business"', false);
    $this->get(route('platform.request-access'))->assertOk()->assertSee('name="us_business"', false);
    $this->post(route('platform.access-request'), [
        'intent' => 'production', 'name' => 'Fictional Owner', 'email' => 'bay-owner@example.test', 'country' => 'US',
    ])->assertSessionHasErrors('us_business');
    expect(CustomerAccessRequest::count())->toBe(0)->and(User::count())->toBe(0);
    Notification::assertNothingSent();
});

test('ordinary inquiries remain open and cannot forge an assisted consultation', function (): void {
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->once();
    $this->get(route('platform.contact'))->assertOk()->assertDontSee('name="us_business"', false);
    $person = ['name' => 'Fictional Visitor', 'email' => 'bay-visitor@example.test', 'pain_point' => 'Ask a question.'];
    $this->post(route('evergrove.inquiries.store'), [...$person, 'source_page' => 'everbranch_walkthrough_private'])
        ->assertSessionHasErrors('us_business');
    $this->post(route('evergrove.inquiries.store'), [
        ...$person, 'source_page' => 'everbranch_contact',
        'calculator_payload' => json_encode(['consultation' => ['business_country' => 'US'], 'hours' => 3]),
    ])->assertSessionHasNoErrors();
    expect(ServiceInquiry::query()->sole()->calculator_payload)->toBe(['hours' => 3]);
});
