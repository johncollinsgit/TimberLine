<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\User;
use App\Services\Navigation\UnifiedAppNavigationService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->workspace = Tenant::create(['name' => 'Paper Mill', 'slug' => 'paper-mill']);
    TenantAccessProfile::create(['tenant_id' => $this->workspace->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    $this->help = route('account-help.index', ['tenant' => $this->workspace->id], absolute: false);
});

test('workspace help links keep the selected workspace and follow account help role fallback', function (string $role, string $membership): void {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);
    $user->tenants()->attach($this->workspace, ['role' => $membership, 'membership_active' => true]);

    $this->actingAs($user)->get($this->help)
        ->assertOk()->assertSee('data-assistant-entry', false)
        ->assertSee('#setup-support', false)->assertSee('id="setup-support"', false);

    $shell = app(UnifiedAppNavigationService::class)->build(request(), $user);
    expect($shell['can_use_account_help'])->toBeTrue()
        ->and(collect($shell['items'])->firstWhere('key', 'account-help')['href'])->toBe($this->help);
})->with([
    ['admin', 'pouring'],
    ['manager', 'manager'],
    ['marketing_manager', 'marketing_manager'],
    ['member', 'member'],
    ['platform_admin', 'owner'],
    ['employee', 'tenant_owner'],
]);

test('restricted staff retain setup support without links to workspace ticket history', function (string $role): void {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);
    $user->tenants()->attach($this->workspace, ['role' => $role, 'membership_active' => true]);

    $this->actingAs($user)->get(route('workspace-settings.personal', ['tenant' => $this->workspace->slug]))
        ->assertOk()->assertSeeText('Send setup request')
        ->assertDontSee('data-assistant-entry', false)->assertDontSee('class="eb-person-help"', false);

    $shell = app(UnifiedAppNavigationService::class)->build(request(), $user);
    expect($shell['can_use_account_help'])->toBeFalse()
        ->and(collect($shell['items'])->contains('key', 'account-help'))->toBeFalse();

    $this->get($this->help)->assertForbidden();
})->with(['pouring', 'employee']);

test('a workspace without an active membership does not offer tenant help', function (): void {
    $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $user->tenants()->attach($this->workspace, ['role' => 'owner', 'membership_active' => false]);
    $this->actingAs($user);
    request()->attributes->set('current_tenant', $this->workspace);

    $shell = app(UnifiedAppNavigationService::class)->build(request(), $user);
    expect($shell['can_use_account_help'])->toBeFalse()
        ->and(collect($shell['items'])->contains('key', 'account-help'))->toBeFalse();
});
