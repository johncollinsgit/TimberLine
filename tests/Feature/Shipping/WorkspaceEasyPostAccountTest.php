<?php

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\ManagedWebsite\WebsiteShippingPlanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->north = Tenant::create(['name' => 'North studio', 'slug' => 'north-studio']);
    $this->south = Tenant::create(['name' => 'South studio', 'slug' => 'south-studio']);
    $this->northManager = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $this->southManager = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $this->northManager->tenants()->attach($this->north->id, ['role' => 'manager', 'membership_active' => true]);
    $this->southManager->tenants()->attach($this->south->id, ['role' => 'owner', 'membership_active' => true]);
    $this->values = ['label' => 'Northern test credentials', 'mode' => 'test', 'api_key' => 'EZTK_fixture_only_north_test', 'webhook_secret' => 'fixture_only_webhook_secret'];
    config()->set(['managed_website.editor_enabled' => false, 'managed_website.commerce_shipping_enabled' => false]);
});

it('lets either workspace stage its own account before a website or shipping rollout', function () {
    $accounts = app(WebsiteEasyPostService::class);
    $this->actingAs($this->northManager);
    $this->get(route('workspace-settings.index', ['tenant' => $this->north->slug, 'q' => 'EasyPost']))->assertOk()->assertSee('EasyPost shipping account');
    $this->get(route('workspace-settings.easypost', ['tenant' => $this->north->slug]))->assertOk()
        ->assertSee('No credential set saved')->assertSee('Paused for this workspace')->assertDontSee('Open native shipping setup');
    $this->post(route('workspace-settings.easypost.save', ['tenant' => $this->north->slug]), $this->values)
        ->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get(route('workspace-settings.easypost', ['tenant' => $this->north->slug]))->assertOk()
        ->assertSee('Northern test credentials')->assertDontSee($this->values['api_key'])->assertDontSee($this->values['webhook_secret']);
    $this->actingAs($this->southManager)->get(route('workspace-settings.easypost', ['tenant' => $this->south->slug]))
        ->assertOk()->assertDontSee('Northern test credentials');
    $south = ['label' => 'Southern test credentials', 'api_key' => 'EZTK_fixture_only_south_test'] + $this->values;
    $this->post(route('workspace-settings.easypost.save', ['tenant' => $this->south->slug]), $south)->assertSessionDoesntHaveErrors();
    expect($accounts->latestCredentials($this->south->id)->access_token)->toBe($south['api_key'])
        ->and($accounts->latestCredentials($this->north->id)->access_token)->toBe($this->values['api_key'])
        ->and($accounts->latestCredentials($this->north->id, ['id', 'status'])->getAttributes())->not->toHaveKey('access_token')
        ->and(app(WebsiteCommerceShippingService::class)->enabledFor($this->south))->toBeFalse()
        ->and(TenantSite::count())->toBe(0);
    Http::assertNothingSent();
});

it('rejects a key already held by a different workspace without leaking the secret or the owner', function () {
    $this->actingAs($this->northManager)->post(route('workspace-settings.easypost.save', ['tenant' => $this->north->id]), $this->values)->assertSessionDoesntHaveErrors();
    $this->actingAs($this->southManager)->post(route('workspace-settings.easypost.save', ['tenant' => $this->south->id]), $this->values)
        ->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input.api_key')->assertSessionMissing('_old_input.webhook_secret');
    expect(app(WebsiteEasyPostService::class)->latestCredentials($this->south->id))->toBeNull();
    $this->actingAs($this->northManager)->post(route('workspace-settings.easypost.save', ['tenant' => $this->north->id]), $this->values + ['mode' => 'test'])
        ->assertSessionDoesntHaveErrors();
    expect(DB::table('workspace_carrier_key_owners')->count())->toBe(1)
        ->and(DB::table('workspace_carrier_key_owners')->value('key_digest'))->not->toContain($this->values['api_key']);
    Http::assertNothingSent();
});

it('never selects a predecessor or another tenant when current credentials are paused', function () {
    $url = route('workspace-settings.easypost.save', ['tenant' => $this->north->id]);
    $this->actingAs($this->northManager)->post($url, $this->values)->assertSessionDoesntHaveErrors();
    $currentValues = ['api_key' => 'EZTK_fixture_only_north_rotated', 'label' => 'Rotated set'] + $this->values;
    $this->post($url, $currentValues)->assertSessionDoesntHaveErrors();
    $accounts = app(WebsiteEasyPostService::class);
    $current = $accounts->latestCredentials($this->north->id);
    $current->update(['status' => IntegrationConnection::STATUS_DISCONNECTED]);
    expect($accounts->latestCredentials($this->north->id)->id)->toBe($current->id)
        ->and($accounts->latestCredentials($this->south->id))->toBeNull()
        ->and(fn () => app(WebsiteShippingPlanService::class)->connection($this->north->id))->toThrow(HttpException::class)
        ->and(fn () => app(WebsiteShippingPlanService::class)->connection($this->south->id))->toThrow(HttpException::class);
    $this->get(route('workspace-settings.easypost', ['tenant' => $this->north->id]))->assertOk()->assertSee('Disconnected');
    Http::assertNothingSent();
});

it('requires active authorized membership for viewing or changing carrier credentials', function () {
    $this->actingAs($this->northManager)->post(route('workspace-settings.easypost.save', ['tenant' => $this->north->id]), ['tenant_id' => $this->south->id] + $this->values)->assertForbidden();
    $this->northManager->tenants()->updateExistingPivot($this->north->id, ['role' => 'pouring']);
    $this->get(route('workspace-settings.easypost', ['tenant' => $this->north->id]))->assertForbidden();
    $this->post(route('workspace-settings.easypost.save', ['tenant' => $this->north->id]), $this->values)->assertForbidden();
    $this->northManager->tenants()->updateExistingPivot($this->north->id, ['membership_active' => false, 'role' => 'manager']);
    expect(app(WebsiteEasyPostService::class)->canConfigure($this->north, $this->northManager))->toBeFalse()
        ->and(app(WebsiteEasyPostService::class)->canConfigure($this->south, $this->northManager))->toBeFalse()
        ->and(DB::table('integration_connections')->count())->toBe(0);
    Http::assertNothingSent();
});

it('backfills legacy key ownership without changing connection statuses, errors or ciphertext', function () {
    $row = fn (Tenant $tenant, string $id, string $key) => IntegrationConnection::create([
        'tenant_id' => $tenant->id, 'provider' => 'easypost', 'external_account_id' => $id,
        'status' => IntegrationConnection::STATUS_CONNECTED, 'last_error_code' => 'original_note',
        'access_token' => $key, 'external_account_secret' => 'legacy_fixture_hook_secret',
    ]);
    $first = $row($this->north, 'legacy_n', 'EZTK_legacy_shared_fixture');
    $second = $row($this->south, 'legacy_s', 'EZTK_legacy_shared_fixture');
    $broken = $row($this->south, 'legacy_corrupt', 'EZTK_legacy_unique_fixture');
    DB::table('integration_connections')->where('id', $broken->id)->update(['access_token' => 'unreadable fixture']);
    $before = DB::table('integration_connections')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    $migration = require database_path('migrations/2026_12_04_200000_create_workspace_carrier_key_owners.php');
    $migration->down();
    $migration->up();
    expect(DB::table('integration_connections')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->toBe($before);
    $accounts = app(WebsiteEasyPostService::class);
    expect($accounts->latestCredentials($this->north->id, ['id', 'status'])->ownership_review)->toBe('shared_key')
        ->and($accounts->latestCredentials($this->south->id)->ownership_review)->toBe('unreadable_key')
        ->and($accounts->canUseForNewPostage($second->fresh()))->toBeFalse()
        ->and($accounts->canUseForNewPostage($first->fresh()))->toBeFalse()
        ->and($accounts->currentForRates($this->north->id))->toBeNull()
        ->and($accounts->currentForRates($this->south->id))->toBeNull();
    $this->actingAs($this->northManager)->get(route('workspace-settings.easypost', ['tenant' => $this->north->id]))->assertOk()->assertSee('Account ownership needs review');
    $url = route('workspace-settings.easypost.save', ['tenant' => $this->north->id]);
    $this->post($url, ['api_key' => 'EZTK_legacy_shared_fixture'] + $this->values)->assertSessionHasErrors('api_key');
    $this->post($url, $this->values)->assertSessionDoesntHaveErrors();
    expect($accounts->currentForRates($this->north->id)->access_token)->toBe($this->values['api_key'])
        ->and($accounts->currentForRates($this->south->id))->toBeNull();
    Http::assertNothingSent();
});
