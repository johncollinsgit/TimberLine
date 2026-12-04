<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantBrandProfileService;
use App\Services\Tenancy\TenantExperienceProfileService;
use App\Services\Tenancy\WorkspaceAppearance;

beforeEach(function () {
    $this->withoutVite();
    $this->tenant = Tenant::create(['name' => 'Alpha Arbor', 'slug' => 'alpha-arbor']);
    $this->actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'admin']);
    $this->actor->tenants()->attach($this->tenant, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->actor);
    $this->setupUrl = route('workspace-settings.setup', ['tenant' => $this->tenant->slug]);
    $this->saveUrl = route('workspace-settings.appearance.save', ['tenant' => $this->tenant->slug]);
});

test('workspace owners can select or reset the default without overwriting brand or other workspace data', function () {
    $brand = app(TenantBrandProfileService::class)->ensureForTenant($this->tenant, $this->actor);
    $brand->update(['metadata' => ['custom' => 'retained'], 'primary_color' => '#123456']);
    $other = Tenant::create(['name' => 'Second Business', 'slug' => 'second-business']);
    $this->actor->tenants()->attach($other, ['role' => 'admin', 'membership_active' => true]);

    $this->get($this->setupUrl)->assertOk()->assertSee('Save workspace theme')->assertSee('Save my theme');
    $this->put($this->saveUrl, ['theme' => 'sugar-and-spice'])->assertRedirect($this->setupUrl.'#workspace-appearance');
    $this->get($this->setupUrl)->assertOk()->assertSee('data-workspace-palette="sugar-and-spice"', false);
    $this->get(route('workspace-settings.setup', ['tenant' => $other->slug]))->assertOk()->assertSee('data-workspace-palette="inherit"', false);
    expect($brand->fresh()->metadata)->toMatchArray(['custom' => 'retained', 'workspace_appearance' => 'sugar-and-spice'])
        ->and($brand->fresh()->metadata['workspace_appearance_confirmed_at'])->not->toBeEmpty();
    expect($brand->fresh()->primary_color)->toBe('#123456');
    $this->put($this->saveUrl, ['theme' => 'inherit'])->assertRedirect();
    expect($brand->fresh()->metadata)->toMatchArray(['custom' => 'retained'])->not->toHaveKey('workspace_appearance')
        ->and(WorkspaceAppearance::hasSavedDefault($this->tenant->fresh()))->toBeTrue();
});

test('membership determines default editing and active members can choose their own palette even with global admin role', function () {
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->get($this->setupUrl)->assertOk()->assertSee('Save my theme')->assertDontSee('Save workspace theme')
        ->assertSee('Forestry Green')->assertSee('Sugar and Spice')->assertSee('Get Shit Done')->assertSee('Steve Jobs');
    $this->put($this->saveUrl, ['theme' => 'get-shit-done'])->assertForbidden();
    $this->from($this->setupUrl)->post(route('ui.preferences.theme'), ['appearance_only' => 1, 'theme' => 'get-shit-done'])->assertRedirect($this->setupUrl);
    $this->get($this->setupUrl)->assertSee('data-workspace-palette="get-shit-done"', false);
    expect(data_get(app(TenantExperienceProfileService::class)->forTenant($this->tenant->id, $this->actor->fresh(), $this->tenant), 'power_user_mode'))->toBeFalse();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'owner', 'membership_active' => false]);
    $this->put($this->saveUrl, ['theme' => 'steve-jobs'])->assertForbidden();
});

test('explicit personal theme wins; visual-only changes preserve legacy operations preferences and JSON callers', function () {
    $this->actor->forceFill(['ui_preferences' => ['sidebar_order' => ['orders']]])->save();
    $this->put($this->saveUrl, ['theme' => 'forestry-green'])->assertRedirect();
    $endpoint = route('ui.preferences.theme');
    $this->postJson($endpoint, ['theme' => 'get-shit-done'])->assertExactJson(['ok' => true, 'theme' => 'get-shit-done']);
    expect(WorkspaceAppearance::personal(['theme' => 'get-shit-done']))->toBe('get-shit-done');
    $this->postJson($endpoint, ['theme' => 'steve-jobs', 'appearance_only' => 1])->assertOk();
    $this->get($this->setupUrl)->assertSee('data-workspace-palette="steve-jobs"', false);
    $this->postJson($endpoint, ['theme' => 'inherit', 'appearance_only' => 1])->assertOk();
    $this->get($this->setupUrl)->assertSee('data-workspace-palette="forestry-green"', false);
    expect($this->actor->fresh()->ui_preferences)->toMatchArray(['theme' => 'get-shit-done', 'sidebar_order' => ['orders'], 'appearance_theme' => 'inherit']);
    $this->postJson($endpoint, ['theme' => 'inherit'])->assertUnprocessable();
    $this->putJson($this->saveUrl, ['theme' => 'url(invalid)'])->assertUnprocessable();
    $this->put($this->saveUrl, ['theme' => 'forestry-green', 'tenant_id' => $this->tenant->id + 99])->assertForbidden();
    $this->get(route('appearance.edit', ['tenant' => $this->tenant->slug]))->assertOk()->assertSee('Save my theme')->assertSee('Light')->assertSee('Dark')->assertSee('System');
});

test('owner console keeps its separate identity with a workspace or personal theme selected', function () {
    $this->put($this->saveUrl, ['theme' => 'forestry-green'])->assertRedirect();
    $this->postJson(route('ui.preferences.theme'), ['appearance_only' => 1, 'theme' => 'sugar-and-spice'])->assertOk();
    $host = parse_url(route('landlord.dashboard'), PHP_URL_HOST);
    config([
        'tenancy.landlord.primary_host' => $host,
        'tenancy.landlord.hosts' => [$host],
        'tenancy.landlord.operator_roles' => ['admin'],
        // Workspace membership alone never grants access to the separate owner console.
        'tenancy.landlord.operator_emails' => [$this->actor->email],
    ]);
    $this->get(route('landlord.dashboard'))->assertOk()
        ->assertSee('data-eb-landlord="showcase"', false)->assertDontSee('data-workspace-palette=', false);
});
