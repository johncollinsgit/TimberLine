<?php

use App\Models\FieldServiceJob;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSetupStatus;
use App\Models\User;
use App\Services\Tenancy\TenantBlueprintProfileService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    $this->tenant = Tenant::create(['name' => 'Sample Studio', 'slug' => 'sample-studio']);
    $this->user = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $this->user->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->user);
    $this->params = ['tenant' => $this->tenant->slug];
});

test('the home invitation resumes actual saved owner settings and finishes with confirmed tenant data', function (string $role, string $theme, bool $review) {
    $this->user->tenants()->updateExistingPivot($this->tenant->id, ['role' => $role]);
    $access = TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test',
        'metadata' => ['custom_flag' => 'keep', 'tenant_blueprint' => ['business_template' => 'generic']]]);
    if ($review) {
        TenantSetupStatus::create(['tenant_id' => $this->tenant->id, 'landlord_review_status' => 'waiting_on_everbranch']);
    }
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'field_service', 'enabled_status' => 'enabled', 'availability_status' => 'available', 'billing_status' => 'included']);
    $guide = route('workspace-settings.setup', $this->params);
    $appearance = route('workspace-settings.setup', [...$this->params, 'stage' => 'appearance']);
    $business = fn (string $step) => route('workspace-settings.business', [...$this->params, 'step' => $step, 'setup' => 1]);
    $this->get($review ? route('app.start', $this->params) : route('dashboard', $this->params))->assertOk()->assertSee('Set up workspace');
    $this->post(route('workspace-settings.invitation', $this->params), ['choice' => 'start'])->assertRedirect($business('business'));

    $fields = [
        'business' => ['category' => 'field_service', 'specialty' => 'Electrical'],
        'model' => ['model' => 'both', 'channels' => ['on_site'], 'customer_types' => ['businesses']],
        'goal' => ['goal' => 'job'],
    ];
    foreach ($fields as $step => $input) {
        $form = $this->get($business($step))->assertOk()->assertSee('name="setup" value="1"', false);
        preg_match('/name="revision" value="([a-f0-9]{64})"/', $form->getContent(), $matches);
        expect($matches)->toHaveCount(2);
        $expected = match ($step) {
            'business' => $business('model'), 'model' => $business('goal'), 'goal' => $appearance
        };
        $this->put(route('workspace-settings.business.save', $this->params), [...$input, 'setup' => '1', 'step' => $step, 'revision' => $matches[1]])
            ->assertSessionHasNoErrors()->assertRedirect($expected);
        $this->get($guide)->assertOk()->assertSee($expected);
    }
    $this->get($appearance)->assertOk()->assertSee('Step 4 of 4')->assertSee('name="finish_setup" value="1"', false)->assertSee('Finish workspace setup');
    $this->put(route('workspace-settings.appearance.save', $this->params), ['theme' => $theme, 'finish_setup' => 1])->assertRedirect($guide.'#workspace-setup-summary');
    $saved = $this->tenant->fresh();
    $context = app(TenantBlueprintProfileService::class)->companyContext($saved);
    expect($context)->toMatchArray(['category' => 'field_service', 'specialty' => 'Electrical', 'model' => 'both', 'channels' => ['on_site'], 'customer_types' => ['businesses'], 'goal' => 'job'])
        ->and($context['confirmed_at'])->not->toBeEmpty()
        ->and($saved->brandProfile->metadata['workspace_appearance_confirmed_at'])->not->toBeEmpty()
        ->and($saved->brandProfile->metadata['workspace_appearance'] ?? 'inherit')->toBe($theme)
        ->and($access->fresh()->metadata['custom_flag'])->toBe('keep')->and($access->fresh()->operating_mode)->toBe('direct');
    $summary = $this->get($guide)->assertOk()->assertSee($review ? 'Workspace settings saved' : 'Workspace setup complete')->assertSee('Go to workspace')
        ->assertSee('Products and services')->assertSee('Electrical')->assertSee('Create your first job');
    if ($review) {
        $summary->assertSee('Everbranch review is still pending.');
        expect($saved->setupStatus->landlord_review_status)->toBe('waiting_on_everbranch');
    }
    $this->get($appearance)->assertRedirect($guide);
    $this->post(route('workspace-settings.invitation', $this->params), ['choice' => 'start'])->assertRedirect($guide);
    $this->get($business('model'))->assertSee('value="both" selected', false);
    expect(FieldServiceJob::query()->where('tenant_id', $saved->id)->count())->toBe(0);
    $this->assertDatabaseCount('tenant_module_entitlements', 1);
    Http::assertNothingSent();
})->with([['owner', 'steve-jobs', false], ['admin', 'inherit', true]]);

test('an unprovisioned owner and an ordinary member cannot submit fabricated setup completion', function () {
    $this->get(route('workspace-settings.setup', $this->params))->assertOk()->assertSee('Business profile setup needs a workspace record')->assertSee('Open account help');
    $finish = route('workspace-settings.appearance.save', $this->params);
    $this->put($finish, ['theme' => 'inherit', 'finish_setup' => 1])->assertSessionHasErrors('theme');
    $this->assertDatabaseCount('tenant_access_profiles', 0);
    $this->user->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->get(route('workspace-settings.business', $this->params))->assertForbidden();
    $this->put($finish, ['theme' => 'forestry-green', 'finish_setup' => 1])->assertForbidden();
    expect($this->tenant->fresh()->brandProfile?->metadata['workspace_appearance_confirmed_at'] ?? null)->toBeNull();
});

test('deciding later finishes with the previously saved brand and leaves available operational work optional', function () {
    $profile = TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'metadata' => ['tenant_blueprint' => ['company_context' => ['category' => 'field_service', 'model' => 'services']]]]);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'field_service', 'enabled_status' => 'enabled', 'availability_status' => 'available', 'billing_status' => 'included']);
    $this->put(route('workspace-settings.appearance.save', $this->params), ['theme' => 'inherit'])->assertSessionHasNoErrors();
    $this->get(route('workspace-settings.business', [...$this->params, 'step' => 'goal', 'setup' => 1]))->assertSee('Step 3 of 3');
    $this->put(route('workspace-settings.business.save', $this->params), ['step' => 'goal', 'setup' => 1, 'goal' => '',
        'revision' => app(TenantBlueprintProfileService::class)->companyContextRevision($this->tenant->fresh())])
        ->assertSessionHasNoErrors()->assertRedirect(route('workspace-settings.setup', $this->params));
    $guide = app(\App\Services\Onboarding\WorkspaceSetupGuide::class)->forTenant($this->tenant->fresh(), $this->user);
    expect($guide['owner_setup']['stage'])->toBe('complete')->and($guide['next'])->toBeNull()
        ->and(collect($guide['steps'])->firstWhere('id', 'job')['required'])->toBeFalse();
    $this->get(route('workspace-settings.setup', $this->params))->assertSee('Workspace setup complete')->assertSee('Decide later');
});
