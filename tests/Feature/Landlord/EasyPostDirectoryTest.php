<?php

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    Http::fake();
    $this->directory = route('landlord.tenants.easypost');
    $this->operator = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    config()->set([
        'tenancy.landlord.primary_host' => parse_url($this->directory, PHP_URL_HOST),
        'tenancy.landlord.hosts' => [parse_url($this->directory, PHP_URL_HOST)],
        'tenancy.landlord.operator_roles' => ['admin'],
        'tenancy.landlord.operator_emails' => [$this->operator->email],
        'tenancy.domains.canonical.scheme' => 'https',
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com',
        'tenancy.auth.host_map' => [],
        'managed_website.commerce_shipping_enabled' => false,
    ]);
});

function directoryCarrierAccount(Tenant $tenant, array $data = []): IntegrationConnection
{
    return IntegrationConnection::query()->create($data + [
        'tenant_id' => $tenant->id, 'provider' => 'easypost',
        'external_account_id' => 'native:'.fake()->uuid(), 'external_account_label' => 'Sensitive account label',
        'access_token' => 'private-account-token', 'external_account_secret' => 'private-webhook-secret',
        'status' => 'connected', 'metadata' => ['native_shipping' => ['version' => 1, 'mode' => 'test']],
    ]);
}

test('landlord directory shows current tenant-owned status, rate evidence and independent native rollout', function (): void {
    $forest = Tenant::query()->create(['name' => 'Forest Supply', 'slug' => 'forest-supply']);
    $pine = Tenant::query()->create(['name' => 'Pine Store', 'slug' => 'pine-store']);
    $oak = Tenant::query()->create(['name' => 'Oak Workshop', 'slug' => 'oak-workshop']);
    $bay = Tenant::query()->create(['name' => 'Bay Workshop', 'slug' => 'bay-workshop']);
    $this->operator->tenants()->attach($forest->id, ['role' => 'manager', 'membership_active' => true]);
    $this->operator->tenants()->attach($pine->id, ['role' => 'member', 'membership_active' => true]);
    $this->operator->tenants()->attach($oak->id, ['role' => 'manager', 'membership_active' => false]);
    TenantSite::query()->create(['tenant_id' => $forest->id, 'subdomain' => $forest->slug, 'status' => 'draft']);
    TenantSite::query()->create(['tenant_id' => $pine->id, 'subdomain' => $pine->slug, 'status' => 'draft']);
    TenantModuleEntitlement::query()->create(['tenant_id' => $forest->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$forest->id], 'managed_website.commerce_enabled' => true,
        'managed_website.commerce_shipping_enabled' => true, 'managed_website.commerce_shipping_tenant_ids' => [$forest->id]]);
    directoryCarrierAccount($forest, ['metadata' => ['native_shipping' => ['version' => 1, 'mode' => 'production', 'verified_mode' => 'production', 'verified_at' => '2026-11-13T07:30:00+00:00']]]);
    directoryCarrierAccount($pine);
    directoryCarrierAccount($pine, ['status' => 'disconnected']);
    $review = directoryCarrierAccount($oak, ['external_account_secret' => null]);
    \Illuminate\Support\Facades\DB::table('workspace_carrier_key_reviews')->insert(['connection_id' => $review->id, 'reason' => 'shared_key']);
    directoryCarrierAccount($bay, ['provider' => 'square']);
    $directory = $this->actingAs($this->operator)->get($this->directory)
        ->assertOk()->assertViewHas('isLandlordMode', true)
        ->assertViewHas('tenants', function ($tenants) use ($forest, $pine, $oak, $bay): bool {
            $rows = $tenants->getCollection()->keyBy('id');
            expect($rows[$forest->id])->toMatchArray(['account' => 'Credentials saved', 'mode' => 'Production', 'last_rate' => 'Production · Nov 13, 2026 UTC', 'rollout' => 'Rollout enabled'])
                ->and($rows[$pine->id])->toMatchArray(['account' => 'Disconnected', 'last_rate' => null, 'rollout' => 'Rollout off', 'setup_url' => null])
                ->and($rows[$oak->id])->toMatchArray(['account' => 'Incomplete credentials', 'mode' => 'Test', 'setup_url' => null, 'ownership_review' => true])
                ->and($rows[$bay->id])->toMatchArray(['account' => 'No account saved', 'mode' => null, 'rollout' => 'No native website', 'setup_url' => null]);

            return true;
        })
        ->assertSee('https://forest-supply.theeverbranch.com'.route('workspace-settings.easypost', ['tenant' => $forest->slug], false), false)
        ->assertSeeText('Account ownership review required for new rates')
        ->assertDontSee('private-account-token')->assertDontSee('private-webhook-secret')->assertDontSee('Sensitive account label');
    expect($directory->headers->get('Cache-Control'))->toContain('no-store');
    $setup = $directory->viewData('tenants')->getCollection()->firstWhere('id', $forest->id)['setup_url'];
    $this->get($setup)->assertOk()->assertViewIs('workspace-settings.easypost')->assertViewHas('tenant', fn ($tenant) => $tenant->is($forest));
    $this->assertDatabaseCount('integration_connections', 5);
    $this->assertDatabaseCount('tenant_sites', 2);
    Http::assertNothingSent();
});

test('operator can search and page all workspaces before any EasyPost account is saved', function (): void {
    for ($i = 1; $i <= 22; $i++) {
        $number = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        Tenant::query()->create(['name' => 'Directory Workspace '.$number, 'slug' => 'directory-'.$number]);
    }
    $this->actingAs($this->operator)->get($this->directory.'?q=directory')
        ->assertOk()->assertSeeText('Directory Workspace 01')->assertDontSeeText('Directory Workspace 22')
        ->assertSee('q=directory', false);
    $this->get($this->directory.'?q=directory&page=2')->assertOk()->assertSeeText('Directory Workspace 22')->assertDontSeeText('Directory Workspace 01');
    $this->get($this->directory.'?q=directory-22')->assertOk()->assertSeeText('Directory Workspace 22')->assertDontSeeText('Directory Workspace 01');
    $this->get($this->directory.'?q=%25')->assertOk()->assertSeeText('No workspaces match this search.');
    $this->get(route('landlord.tenants.index'))->assertOk()->assertSee($this->directory, false);
    $matches = $this->getJson(route('landlord.search', ['q' => 'EasyPost']))->assertOk()->json('results');
    expect(collect($matches)->pluck('url'))->toContain($this->directory);
    $this->assertDatabaseCount('integration_connections', 0);
    $this->assertDatabaseCount('tenant_sites', 0);
    Http::assertNothingSent();
});

test('directory requires the landlord host and an authorized operator', function (): void {
    $tenant = Tenant::query()->create(['name' => 'Forest Supply', 'slug' => 'forest-supply']);
    $member = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now()]);
    $member->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($member)->get($this->directory)->assertForbidden()->assertDontSee('Workspace carrier accounts');
    $this->actingAs($this->operator)->get('https://forest-supply.theeverbranch.com/landlord/tenants/easypost')
        ->assertNotFound()->assertDontSee('Workspace carrier accounts');
    Http::assertNothingSent();
});
