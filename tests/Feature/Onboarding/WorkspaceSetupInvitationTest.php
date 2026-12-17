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
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    Queue::fake();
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

test('during setup the included guide can hand a question to a person without granting paid AI', function () {
    [$tenant, $user] = invitationFixture('member');
    $params = ['tenant' => $tenant->id];
    $home = route('account-help.index', $params);
    $ask = route('account-help.bud.ask', $params);
    $this->actingAs($user)->get($home)->assertOk()
        ->assertSee($ask, false)->assertSeeText('Ask Bud')->assertDontSeeText('Request Bud AI');
    $question = 'What needs my attention?';
    $this->from($home)->post($ask, ['question' => $question, 'workflow' => 'branches'])
        ->assertRedirect($home)->assertSessionHas('bud_answer');
    $this->get($home)->assertOk()->assertSeeText($question);
    $this->assertDatabaseCount('tenant_support_tickets', 0);
    $this->from($home)->post($ask, ['question' => $question, 'workflow' => 'branches', 'escalate' => 1])
        ->assertRedirect($home)->assertSessionHas('bud_answer.ticket_id');
    $this->assertDatabaseCount('tenant_support_tickets', 1);
    $this->assertDatabaseHas('tenant_support_tickets', ['tenant_id' => $tenant->id]);
    $this->post(route('account-help.bud.ai.request', $params))->assertRedirect();
    expect($tenant->setupStatus->fresh()->landlord_review_status)->toBe('waiting_on_everbranch');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
});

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
    $this->get(route('workspace-settings.setup', $params))->assertOk()->assertSee('My setup preferences')->assertDontSee('name="theme"', false)->assertDontSee('Confirm your business profile');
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
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.personal', $params));
    $this->get(route('workspace-settings.setup', $params))->assertOk()->assertSee('My setup preferences')->assertDontSee('name="theme"', false)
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
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.personal', $params));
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
    $this->actingAs($user)->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'Trial Workspace', 'template_key' => 'generic', 'start_path' => 'self'])->assertRedirectContains('/workspace/guide');
    $user->refresh();
    $tenant = $user->tenants()->firstOrFail();
    $params = ['tenant' => $tenant->slug];
    $this->actingAs($user)->get(route('workspace.guide', $params))->assertOk()->assertSee('data-workspace-invitation', false);
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'skip'])->assertRedirect(route('workspace.guide', $params));
    $this->get(route('workspace-settings.setup', $params))->assertOk();
    $this->get(route('workspace-settings.business', [...$params, 'step' => 'business', 'setup' => 1]))->assertOk()->assertSee('Step 1 of 3');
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
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirectContains('/workspace/settings/business');
    $this->get(route('workspace-settings.setup', $params))->assertOk();
    $this->get(route('field-service.index', $params))->assertRedirectContains('/soccer');
});

test('the workspace member can finish personal setup, return, reload and request help when the workspace lacks an administrator', function () {
    [$tenant, $user] = invitationFixture();
    $params = ['tenant' => $tenant->slug];
    $user->forceFill(['ui_preferences' => ['sidebar_order' => ['orders'], 'theme' => 'forestry-green']])->save();
    $this->actingAs($user)->get(route('app.start', $params))->assertOk()->assertSee('Choose your table spacing and set a reminder for this workspace')
        ->assertDontSee('Open your tailored setup guide');
    $this->post(route('workspace-settings.invitation', $params), ['choice' => 'start'])->assertRedirect(route('workspace-settings.personal', $params));
    $this->get(route('workspace-settings.personal', $params))->assertOk()->assertSee('Set up your workspace view')->assertSee('Compact tables')
        ->assertSee('Save my setup and open workspace')->assertSee('Open setup support')->assertSee('no active workspace owner or administrator')
        ->assertDontSee('Save workspace theme');
    $this->from(route('workspace-settings.personal', $params))->put(route('workspace-settings.personal.save', $params), ['show_reminder' => 'maybe'])->assertSessionHasErrors('show_reminder');
    expect(data_get($user->fresh()->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id.'.personal_setup_saved_at'))->toBeNull();
    $this->put(route('workspace-settings.personal.save', $params), ['compact_tables' => '1', 'show_reminder' => '0'])
        ->assertRedirect(route('dashboard', $params))->assertSessionHas('personal_setup_saved');
    $this->get(route('dashboard', $params))->assertOk()->assertSee('Your table spacing and setup reminder have been saved.')
        ->assertDontSee('data-workspace-invitation', false);
    $this->get(route('workspace-settings.personal', $params))->assertOk()->assertSee('Your personal setup is saved.');
    $this->get(route('workspace-settings.setup', $params))->assertOk()->assertSee(route('workspace-settings.personal', $params));
    $this->get(route('app.start', $params))->assertOk()->assertDontSee('Open your tailored setup guide')->assertDontSee('data-workspace-invitation', false);
    expect($user->fresh()->ui_preferences)->toEqual(['sidebar_order' => ['orders'], 'theme' => 'forestry-green', 'compact_tables' => true])
        ->and(data_get($user->fresh()->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id.'.hidden'))->toBeTrue()
        ->and(data_get($user->fresh()->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id.'.personal_setup_saved_at'))->not->toBeNull()
        ->and($user->tenants()->first()->pivot->role)->toBe('member')
        ->and($tenant->setupStatus->fresh()->landlord_review_status)->toBe('waiting_on_everbranch');
    $this->get(route('account-help.index', $params))->assertOk()->assertSee('id="setup-support"', false)->assertSee('Send to Everbranch');
    $this->assertDatabaseCount('tenant_support_tickets', 0);
    $this->from(route('account-help.index', $params))->post(route('account-help.store', $params), [
        'subject' => 'Fixture workspace setup review', 'body' => 'Please review who can manage setup.', 'category' => 'account', 'priority' => 'normal',
    ])->assertSessionHasNoErrors()->assertRedirect(route('account-help.index', $params));
    $this->assertDatabaseHas('tenant_support_tickets', ['tenant_id' => $tenant->id, 'subject' => 'Fixture workspace setup review']);
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
});

test('member setup shares compact tables with account layout and older reminder forms preserve existing spacing', function () {
    [$tenant, $member] = invitationFixture();
    $member->forceFill(['ui_preferences' => ['wide_layout' => true, 'compact_tables' => true]])->save();
    $params = ['tenant' => $tenant->slug];
    $form = route('workspace-settings.personal', $params);
    $save = route('workspace-settings.personal.save', $params);
    $this->actingAs($member)->get($form)->assertOk()->assertSee('name="compact_tables" value="1" checked', false);
    $this->put($save, ['theme' => 'steve-jobs', 'show_reminder' => '0'])->assertSessionHas('personal_setup_saved', 'Your setup reminder has been saved.');
    expect($member->fresh()->ui_preferences)->toEqual(['wide_layout' => true, 'compact_tables' => true]);
    $this->from($form)->put($save, ['compact_tables' => 'yes please', 'show_reminder' => '1'])->assertSessionHasErrors('compact_tables');
    $this->put($save, ['compact_tables' => '0', 'show_reminder' => '1'])->assertSessionHasNoErrors();
    $this->get($form)->assertOk()->assertDontSee('name="compact_tables" value="1" checked', false);
    $this->get(route('appearance.edit', $params))->assertOk()->assertSeeText('Compact tables')->assertDontSee('name="compact_tables" value="1" checked', false);
    expect($member->fresh()->ui_preferences)->toEqual(['wide_layout' => true, 'compact_tables' => false])
        ->and(data_get($member->fresh()->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id.'.hidden'))->toBeFalse();
});

test('an existing workspace administrator removes the unassigned support notice and forged personal setup requests never write', function () {
    [$tenant, $member] = invitationFixture();
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    $other = Tenant::create(['name' => 'Private Workspace', 'slug' => 'private-workspace']);
    $this->actingAs($member)->get(route('workspace-settings.personal', ['tenant' => $tenant->slug]))->assertOk()->assertDontSee('Open setup support');
    $this->get(route('workspace-settings.personal', ['tenant' => $other->slug]))->assertForbidden();
    $this->put(route('workspace-settings.personal.save', ['tenant' => $tenant->slug]),
        ['tenant_id' => $other->id, 'show_reminder' => '1'])->assertForbidden();
    $member->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    $this->put(route('workspace-settings.personal.save', ['tenant' => $tenant->slug]), ['show_reminder' => '1'])->assertForbidden();
    expect(data_get($member->fresh()->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id.'.personal_setup_saved_at'))->toBeNull();
    $this->assertDatabaseCount('tenant_support_tickets', 0);
});

test('a restricted member can explicitly send a workspace setup request while ticket history stays private', function () {
    [$tenant, $member] = invitationFixture('pouring', 'pouring');
    $other = Tenant::create(['name' => 'Other Workspace', 'slug' => 'other-workspace']);
    $params = ['tenant' => $tenant->slug];
    $existing = \App\Models\TenantSupportTicket::create(['tenant_id' => $tenant->id, 'created_by_user_id' => $member->id,
        'subject' => 'Private unrelated ticket', 'status' => 'open', 'priority' => 'normal', 'category' => 'help']);
    $url = route('workspace-settings.personal.support', $params);
    $this->actingAs($member)->get(route('workspace-settings.personal', $params))->assertOk()->assertSee('Open setup support')
        ->assertSee('Send setup request')->assertSee($url)->assertDontSee('Private unrelated ticket')->assertDontSee('Your tickets');
    $this->get(route('account-help.index', $params))->assertForbidden();
    $this->get(route('account-help.show', ['ticket' => $existing->id, ...$params]))->assertForbidden();
    $this->post($url, ['setup_message' => ''])->assertSessionHasErrors('setup_message');
    $fields = ['setup_message' => 'Please review workspace setup access for my team.'];
    $this->post($url, ['tenant_id' => $other->id, ...$fields])->assertForbidden();
    $this->post(route('workspace-settings.personal.support', ['tenant' => $other->slug]), $fields)->assertForbidden();
    $this->assertDatabaseCount('tenant_support_tickets', 1);
    foreach ([1, 2] as $attempt) {
        $this->post($url, [...$fields, 'priority' => 'urgent', 'subject' => 'Untrusted subject', 'ticket' => $existing->id,
            'created_by_user_id' => $member->id + 200])->assertRedirect(route('workspace-settings.personal', $params))
            ->assertSessionHas('status', 'Your setup request is in the Everbranch support queue.');
    }
    $this->assertDatabaseCount('tenant_support_tickets', 2);
    $this->assertDatabaseCount('tenant_support_ticket_messages', 1);
    $this->assertDatabaseHas('tenant_support_tickets', ['tenant_id' => $tenant->id, 'created_by_user_id' => $member->id,
        'subject' => 'Workspace setup access review', 'priority' => 'normal', 'source_type' => 'workspace_setup']);
    $this->assertDatabaseHas('tenant_support_ticket_messages', ['tenant_id' => $tenant->id, 'user_id' => $member->id, 'body' => $fields['setup_message']]);
    $this->assertDatabaseMissing('tenant_support_ticket_messages', ['tenant_support_ticket_id' => $existing->id]);
    $this->get(route('account-help.index', $params))->assertForbidden();
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'admin']);
    $admin->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    $this->post($url, $fields)->assertStatus(409);
    $this->get(route('workspace-settings.personal', $params))->assertOk()->assertDontSee('Send setup request');
    $member->tenants()->updateExistingPivot($tenant, ['membership_active' => false]);
    $this->post($url, $fields)->assertForbidden();
    $this->assertDatabaseCount('tenant_support_tickets', 2);
    Http::assertNothingSent();
});
