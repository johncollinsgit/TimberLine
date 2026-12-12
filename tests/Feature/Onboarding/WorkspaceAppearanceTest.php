<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantBrandProfileService;

beforeEach(function () {
    $this->withoutVite();
    $this->tenant = Tenant::create(['name' => 'Alpha Arbor', 'slug' => 'alpha-arbor']);
    $this->actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'admin']);
    $this->actor->tenants()->attach($this->tenant, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->actor);
    $this->params = ['tenant' => $this->tenant->slug];
    $this->setupUrl = route('workspace-settings.setup', $this->params);
    $this->saveUrl = route('workspace-settings.appearance.save', $this->params);
});

test('old tenant and personal palettes render a single design and preserve the workspace identity', function (string $choice) {
    $brand = app(TenantBrandProfileService::class)->ensureForTenant($this->tenant, $this->actor);
    $brand->update(['metadata' => ['workspace_appearance' => $choice, 'custom' => 'retained'], 'primary_color' => '#123456']);
    $this->actor->forceFill(['ui_preferences' => ['appearance_theme' => $choice, 'compact_tables' => true]])->save();
    foreach ([$this->setupUrl, route('workspace-settings.personal', $this->params), route('appearance.edit', $this->params)] as $url) {
        $this->get($url)->assertOk()->assertSee('data-workspace-light', false)
            ->assertDontSee('data-workspace-palette=', false)->assertDontSee('name="theme"', false)
            ->assertDontSeeText('Sugar and Spice')->assertDontSeeText('Steve Jobs')->assertDontSeeText('Get Shit Done');
    }
    expect($brand->fresh()->metadata)->toMatchArray(['workspace_appearance' => $choice, 'custom' => 'retained'])
        ->and($brand->fresh()->primary_color)->toBe('#123456');
})->with(['forestry-green', 'sugar-and-spice', 'get-shit-done', 'steve-jobs']);

test('an old workspace theme form does not alter branding or grant member access', function () {
    $brand = app(TenantBrandProfileService::class)->ensureForTenant($this->tenant, $this->actor);
    $brand->update(['metadata' => ['custom' => 'keep']]);
    $this->put($this->saveUrl, ['theme' => 'sugar-and-spice'])->assertRedirect();
    expect($brand->fresh()->metadata)->toBe(['custom' => 'keep']);
    $this->put($this->saveUrl, ['theme' => 'inherit', 'tenant_id' => $this->tenant->id + 99])->assertForbidden();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->put($this->saveUrl, ['theme' => 'forestry-green'])->assertForbidden();
});

test('old preference requests preserve navigation independently of the shared design', function () {
    $this->actor->forceFill(['ui_preferences' => ['sidebar_order' => ['orders']]])->save();
    $endpoint = route('ui.preferences.theme');
    $this->postJson($endpoint, ['theme' => 'get-shit-done'])->assertExactJson(['ok' => true, 'theme' => 'get-shit-done']);
    $this->postJson($endpoint, ['theme' => 'steve-jobs', 'appearance_only' => 1])->assertExactJson(['ok' => true, 'theme' => 'everbranch']);
    $this->postJson($endpoint, ['theme' => 'bogus'])->assertUnprocessable();
    $this->get(route('appearance.edit', $this->params))->assertOk()->assertSeeText('Compact tables')
        ->assertSeeText('Wide layout (wider dashboards)')->assertSeeText('Save layout')
        ->assertDontSee('x-model="$flux.appearance"', false);
    $this->actingAs($this->actor->refresh())->post(route('ui.preferences.update'), ['wide_layout' => 1, 'compact_tables' => 1])->assertRedirect();
    expect($this->actor->fresh()->ui_preferences)->toMatchArray([
        'theme' => 'get-shit-done', 'sidebar_order' => ['orders'], 'compact_tables' => true, 'wide_layout' => true,
    ])->not->toHaveKey('appearance_theme');
});

test('the platform console keeps its own identity apart from an active tenant', function () {
    $host = parse_url(route('landlord.dashboard'), PHP_URL_HOST);
    config([
        'tenancy.landlord.primary_host' => $host,
        'tenancy.landlord.hosts' => [$host],
        'tenancy.landlord.operator_roles' => ['admin'],
        'tenancy.landlord.operator_emails' => [$this->actor->email],
    ]);
    $this->get(route('landlord.dashboard'))->assertOk()
        ->assertSee('data-workspace-light', false)->assertSee('data-eb-workspace="showcase"', false)
        ->assertSee('data-eb-landlord="showcase"', false)->assertDontSee('data-workspace-palette=', false);
});

test('workspace designs follow one person across workspaces without changing other preferences', function (string $theme) {
    $preferences = ['theme' => 'get-shit-done', 'sidebar_order' => ['orders'], 'wide_layout' => true];
    $this->actor->forceFill(['ui_preferences' => $preferences])->save();
    $other = User::factory()->create(['is_active' => true, 'role' => 'admin']);
    $other->tenants()->attach($this->tenant, ['role' => 'owner', 'membership_active' => true]);
    $second = Tenant::create(['name' => 'Second Workshop', 'slug' => 'second-workshop']);
    $this->actor->tenants()->attach($second, ['role' => 'owner', 'membership_active' => true]);

    $this->get($this->setupUrl)->assertOk()->assertSee('data-eb-design="studio"', false)
        ->assertSee('aria-label="Choose theme"', false);
    $this->postJson(route('ui.preferences.theme'), ['theme' => $theme, 'appearance_only' => true])
        ->assertExactJson(['ok' => true, 'theme' => $theme]);
    expect($this->actor->fresh()->ui_preferences)->toMatchArray([...$preferences, 'workspace_theme' => $theme]);
    $this->actingAs($this->actor->refresh())->get(route('workspace-settings.setup', ['tenant' => $second->slug]))
        ->assertOk()->assertSee('data-eb-design="'.$theme.'"', false)->assertSee('data-selected="'.$theme.'"', false);
    $this->actingAs($other)->get($this->setupUrl)->assertOk()->assertSee('data-eb-design="studio"', false);
})->with(['studio', 'evergreen', 'field-guide', 'workbench']);

test('invalid designs fall back safely and legacy navigation cannot overwrite a personal design', function () {
    $this->actor->forceFill(['ui_preferences' => ['workspace_theme' => 'unknown']])->save();
    $this->get($this->setupUrl)->assertOk()->assertSee('data-eb-design="studio"', false);
    $endpoint = route('ui.preferences.theme');
    $this->postJson($endpoint, ['theme' => 'unknown', 'appearance_only' => true])->assertUnprocessable();
    $this->postJson($endpoint, ['theme' => 'studio'])->assertUnprocessable();
    $this->postJson($endpoint, ['theme' => 'workbench', 'appearance_only' => true])->assertOk();
    $this->postJson($endpoint, ['theme' => 'forestry-green'])->assertOk();
    expect($this->actor->fresh()->ui_preferences)->toMatchArray(['workspace_theme' => 'workbench', 'theme' => 'forestry-green']);
});
