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

test('the home invitation resumes actual saved owner settings and finishes with confirmed tenant data', function (string $role, bool $review) {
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
        $form->assertSee('Step '.(['business' => 1, 'model' => 2, 'goal' => 3][$step]).' of 3')->assertDontSee('name="theme"', false);
        if ($step === 'goal') {
            $form->assertSee('Finish workspace setup');
        }
        $expected = match ($step) {
            'business' => $business('model'), 'model' => $business('goal'), 'goal' => $guide
        };
        $this->put(route('workspace-settings.business.save', $this->params), [...$input, 'setup' => '1', 'step' => $step, 'revision' => $matches[1]])
            ->assertSessionHasNoErrors()->assertRedirect($expected);
        if ($step !== 'goal') {
            $this->get($guide)->assertOk()->assertSee($expected);
            $this->get($appearance)->assertRedirect($expected);
        }
    }
    $saved = $this->tenant->fresh();
    $context = app(TenantBlueprintProfileService::class)->companyContext($saved);
    expect($context)->toMatchArray(['category' => 'field_service', 'specialty' => 'Electrical', 'model' => 'both', 'channels' => ['on_site'], 'customer_types' => ['businesses'], 'goal' => 'job'])
        ->and($context['confirmed_at'])->not->toBeEmpty()
        ->and($saved->brandProfile?->metadata['workspace_appearance_confirmed_at'] ?? null)->toBeNull()
        ->and($access->fresh()->metadata['custom_flag'])->toBe('keep')->and($access->fresh()->operating_mode)->toBe('direct');
    $summary = $this->get($guide)->assertOk()->assertSee('Workspace settings saved')->assertDontSee('Workspace setup complete')
        ->assertSee('1 of 2 starting steps complete')->assertSee('Go to workspace')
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
})->with([['owner', false], ['admin', true]]);

test('an unprovisioned owner and an ordinary member cannot submit fabricated setup completion', function () {
    $this->get(route('workspace-settings.setup', $this->params))->assertOk()->assertSee('Business profile setup needs a workspace record')->assertSee('Open account help');
    $finish = route('workspace-settings.business.save', $this->params);
    $payload = ['step' => 'goal', 'goal' => '', 'revision' => app(TenantBlueprintProfileService::class)->companyContextRevision($this->tenant)];
    $this->put($finish, $payload)->assertConflict();
    $this->assertDatabaseCount('tenant_access_profiles', 0);
    $this->user->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->get(route('workspace-settings.business', $this->params))->assertForbidden();
    $this->put($finish, $payload)->assertForbidden();
    expect($this->tenant->fresh()->brandProfile?->metadata['workspace_appearance_confirmed_at'] ?? null)->toBeNull();
});

test('deciding later confirms an existing unfinished profile and leaves operational tasks optional', function () {
    TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'metadata' => ['tenant_blueprint' => ['company_context' => ['category' => 'field_service', 'model' => 'services']]]]);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'field_service', 'enabled_status' => 'enabled', 'availability_status' => 'available', 'billing_status' => 'included']);
    $this->get(route('workspace-settings.setup', [...$this->params, 'stage' => 'appearance']))
        ->assertRedirect(route('workspace-settings.business', [...$this->params, 'step' => 'goal', 'setup' => 1]));
    $this->get(route('workspace-settings.business', [...$this->params, 'step' => 'goal', 'setup' => 1]))->assertSee('Step 3 of 3');
    $this->put(route('workspace-settings.business.save', $this->params), ['step' => 'goal', 'setup' => 1, 'goal' => '',
        'revision' => app(TenantBlueprintProfileService::class)->companyContextRevision($this->tenant->fresh())])
        ->assertSessionHasNoErrors()->assertRedirect(route('workspace-settings.setup', $this->params));
    $guide = app(\App\Services\Onboarding\WorkspaceSetupGuide::class)->forTenant($this->tenant->fresh(), $this->user);
    expect($guide['owner_setup']['stage'])->toBe('complete')->and($guide['next'])->toBeNull()
        ->and(collect($guide['steps'])->firstWhere('id', 'job')['required'])->toBeFalse();
    $this->get(route('workspace-settings.setup', $this->params))->assertSee('Workspace setup complete')->assertSee('Decide later');
});

test('an existing business profile resumes according to its saved fields without an appearance step', function (array $context, ?string $step) {
    $profile = TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct',
        'metadata' => ['tenant_blueprint' => ['company_context' => $context]]]);
    $summary = route('workspace-settings.setup', $this->params);
    $expected = $step ? route('workspace-settings.business', [...$this->params, 'step' => $step, 'setup' => 1]) : $summary;
    $this->get(route('workspace-settings.setup', [...$this->params, 'stage' => 'appearance']))->assertRedirect($expected);
    $this->put(route('workspace-settings.appearance.save', $this->params), ['finish_setup' => 1, 'theme' => 'inherit'])->assertRedirect($expected);
    $this->post(route('workspace-settings.invitation', $this->params), ['choice' => 'start'])->assertRedirect($expected);
    $response = $this->get($summary)->assertOk()->assertDontSee('name="theme"', false);
    if ($step) {
        $response->assertSee($expected)->assertDontSee('Workspace setup complete');
    } else {
        $response->assertSee('Workspace setup complete')->assertSee('Products')->assertSee('Decide later');
    }
    expect(data_get($profile->fresh()->metadata, 'tenant_blueprint.company_context'))->toBe($context);
})->with([
    'no profile answers' => [[], 'business'],
    'type already saved' => [['category' => 'retail'], 'model'],
    'previously interrupted at the goal' => [['category' => 'retail', 'model' => 'products'], 'goal'],
    'existing confirmed profile with no saved theme' => [['category' => 'retail', 'model' => 'products', 'confirmed_at' => '2025-12-01T09:00:00Z'], null],
]);
