<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSetupStatus;
use App\Models\User;
use App\Services\Onboarding\WorkspaceSetupInvitation;
use App\Support\Auth\HomeRedirect;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
});

function invitationFixture(string $global = 'admin', string $pivot = 'member', bool $pendingReview = true): array
{
    $tenant = Tenant::create(['name' => 'Fixture Printing', 'slug' => 'fixture-printing']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test',
        'metadata' => ['tenant_blueprint' => ['business_template' => 'custom']]]);
    if ($pendingReview) {
        TenantSetupStatus::create(['tenant_id' => $tenant->id, 'landlord_review_status' => 'waiting_on_everbranch']);
    }
    $user = User::factory()->create(['role' => $global, 'is_active' => true, 'email_verified_at' => now(), 'requested_via' => 'google',
        'onboarding_guide_answers' => ['other_answer' => 'preserved']]);
    $user->tenants()->attach($tenant, ['role' => $pivot, 'membership_active' => true]);

    return [$tenant, $user];
}

test('a staff account with ordinary workspace membership can skip from its tenant home and resume setup later', function () {
    [$tenant, $user] = invitationFixture();
    $params = ['tenant' => $tenant->slug];
    expect(HomeRedirect::pathFor($user, $tenant))->toBe('/start');
    $this->actingAs($user)->get(route('dashboard', $params))->assertRedirectContains('/start');
    $this->get(route('app.start', $params))->assertOk()->assertSee('data-workspace-invitation', false)
        ->assertSee('Set up workspace')->assertSee('Skip for now')->assertSee('images/onboarding/workspace-watercolor.webp')
        ->assertDontSee('Open your tailored setup guide')->assertDontSee('Open setup guide');
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'skip'])->assertRedirect(route('dashboard', $params));
    $this->get(route('dashboard', $params))->assertOk()->assertDontSee('data-workspace-invitation', false)->assertSee('Continue setup');
    $this->get(route('app.start', $params))->assertOk()->assertDontSee('Open setup guide')
        ->assertDontSee('Open your tailored setup guide')->assertDontSee('data-workspace-invitation', false);
    $this->get(route('workspace-settings.setup', $params))->assertOk()->assertSee('Save my theme')->assertDontSee('Confirm your business profile');
    expect(HomeRedirect::pathFor($user->fresh(), $tenant))->toBe('/dashboard?tenant=fixture-printing')
        ->and(data_get($user->fresh()->onboarding_guide_answers, 'other_answer'))->toBe('preserved')
        ->and($tenant->setupStatus->fresh()->landlord_review_status)->toBe('waiting_on_everbranch');
    $this->get(route('app.search', $params))->assertRedirectContains('/start');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
    Http::assertNothingSent();
});

test('an active ordinary member receives a usable invitation on the correct landing and can start personal setup', function (bool $pending, string $landing) {
    [$tenant, $user] = invitationFixture('member', 'member', $pending);
    $params = ['tenant' => $tenant->slug];
    expect(HomeRedirect::pathFor($user, $tenant))->toBe(route($landing, $params, false));
    $this->actingAs($user)->get(route($landing, $params))->assertOk()->assertSee('data-workspace-invitation', false);
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.setup', $params));
    $this->get(route('workspace-settings.setup', $params))->assertOk()->assertSee('Save my theme')
        ->assertDontSee('data-workspace-invitation', false);
    $this->get(route($landing, $params))->assertOk()->assertDontSee('data-workspace-invitation', false);
    $this->get(route('workspace-settings.business', $params))->assertForbidden();
})->with([[true, 'workspace-settings.index'], [false, 'field-service.index']]);

test('a saved choice belongs to this active member and workspace and respects prior hidden guidance', function () {
    [$tenant, $user] = invitationFixture();
    $other = Tenant::create(['name' => 'Another Workspace', 'slug' => 'another-workspace']);
    $user->tenants()->attach($other, ['role' => 'member', 'membership_active' => true]);
    $coworker = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $coworker->tenants()->attach($tenant, ['role' => 'member', 'membership_active' => true]);
    $service = app(WorkspaceSetupInvitation::class);
    $params = ['tenant' => $tenant->slug];
    $this->actingAs($user)->post(route('workspace-settings.invitation', $params), ['choice' => 'skip', 'tenant_id' => $other->id])->assertForbidden();
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'skip', 'tenant_id' => [$other->id]])->assertForbidden();
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'of-course'])->assertSessionHasErrors('choice');
    expect($service->pending($tenant, $user->fresh()))->toBeTrue();
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.setup', $params));
    expect($service->pending($tenant, $user->fresh()))->toBeFalse()->and($service->pending($other, $user->fresh()))->toBeTrue()
        ->and($service->pending($tenant, $coworker))->toBeTrue();
    $coworker->update(['onboarding_guide_answers' => ['workspace_guidance' => [$tenant->id => ['hidden' => true]]]]);
    expect($service->pending($tenant, $coworker->fresh()))->toBeFalse()->and($service->answered($tenant, $coworker->fresh()))->toBeTrue();
    $this->actingAs($coworker)->post(route('workspace-settings.invitation', ['tenant' => $other->slug]), ['choice' => 'skip'])->assertForbidden();
    $user->tenants()->updateExistingPivot($tenant, ['membership_active' => false]);
    $this->actingAs($user)->post(route('workspace-settings.invitation', $params), ['choice' => 'skip'])->assertForbidden();
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
});

test('a memberless account keeps its creation form and no workspace is provisioned on a visit', function () {
    config()->set(['features.first_login_modal' => true, 'self_service.registration_enabled' => false]);
    $user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    expect(HomeRedirect::pathFor($user))->toBe(route('workspace.first-login', absolute: false));
    $this->actingAs($user)->get(route('workspace.first-login'))->assertOk()->assertSee('data-flw', false)
        ->assertDontSee('data-workspace-invitation', false);
    $this->assertDatabaseCount('tenants', 0);
    $this->post(route('workspace-settings.invitation'), ['choice' => 'skip'])->assertForbidden();
});

test('trial members can answer and resume personal setup without changing trial access', function () {
    config()->set(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['business_template' => 'generic']]);
    $this->actingAs($user)->post(route('workspace.first-login.store'), ['workspace_name' => 'Trial Workspace', 'template_key' => 'generic', 'start_path' => 'self'])->assertRedirectContains('/workspace/guide');
    $user->refresh();
    $tenant = $user->tenants()->firstOrFail();
    $params = ['tenant' => $tenant->slug];
    $this->actingAs($user)->get(route('workspace.guide', $params))->assertOk()->assertSee('data-workspace-invitation', false);
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'skip'])->assertRedirect(route('workspace.guide', $params));
    $this->get(route('workspace-settings.setup', $params))->assertOk();
    $this->put(route('workspace-settings.appearance.save', $params), ['theme' => 'forestry-green'])->assertRedirectContains('/workspace/setup');
    $this->get(route('workspace.guide', $params))->assertOk()->assertDontSee('data-workspace-invitation', false);
    $this->get(route('app.search', $params))->assertStatus(423);
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
    Http::assertNothingSent();
});

test('a soccer workspace member can start setup from its own home without leaving its access boundaries', function () {
    [$tenant, $user] = invitationFixture('admin', 'owner', false);
    config()->set(['soccer.enabled' => true, 'soccer.tenant_slug' => $tenant->slug]);
    TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => 'soccer', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test']);
    $params = ['tenant' => $tenant->slug];
    expect(HomeRedirect::pathFor($user, $tenant))->toBe(route('soccer.workspace', $params, false));
    $this->actingAs($user)->get(route('soccer.workspace', $params))->assertOk()->assertSee('data-workspace-invitation', false);
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.setup', $params));
    $this->get(route('workspace-settings.setup', $params))->assertOk();
    $this->get(route('field-service.index', $params))->assertRedirectContains('/soccer');
});
