<?php

use App\Models\LandlordOperatorAction;
use App\Models\Tenant;
use App\Models\TenantBillingReceipt;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\Billing\StorePricing;
use App\Services\Navigation\WorkspaceConsoleUrl;
use App\Services\Onboarding\SelfServiceTrialService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    config(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true, 'managed_website.editor_enabled' => true,
        'tenancy.domains.canonical.base_domain' => 'theeverbranch.com', 'tenancy.domains.canonical.landlord_host' => 'app.theeverbranch.com']);
    $this->travelTo(StorePricing::cutoff()->subHour());
    $this->owner = User::factory()->create(['role' => 'self_service_pending', 'is_active' => true, 'email_verified_at' => now(),
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['store_start' => true]]);
    $this->actingAs($this->owner)->post(route('workspace.first-login.store'), [
        'workspace_name' => 'Blue Heron', 'address' => 'blue-heron', 'us_business' => '1',
    ])->assertSessionHasNoErrors()->assertRedirectContains('/website/products/create');
    $this->first = $this->owner->tenants()->sole();
    $this->owner->refresh();
    $this->actingAs($this->owner);
    $this->additional = ['workspace_name' => 'Blue Heron', 'address' => 'second-heron',
        'us_business' => '1', 'request_id' => (string) Str::uuid()];
    $this->addUrl = route('workspace.first-login.additional.store');
});

test('an owner with a different global role can follow billing links for the selected store', function () {
    $this->owner->forceFill(['role' => 'manager'])->save();
    $this->post($this->addUrl, $this->additional)->assertRedirect()->assertSessionHasNoErrors();
    $second = $this->owner->tenants()->where('slug', 'second-heron')->sole();
    $this->get('https://app.theeverbranch.com/workspace/purchase?tenant=second-heron')
        ->assertOk()->assertSee('tenant_id='.$second->id, false)->assertSeeText('Everbranch Store');
    $this->owner->tenants()->updateExistingPivot($second->id, ['role' => 'member']);
    $this->get('https://app.theeverbranch.com/workspace/purchase?tenant_id='.$second->id)->assertForbidden();
    expect($this->owner->fresh()->role)->toBe('manager');
    Http::assertNothingSent();
});

test('an existing owner can add an independent Store once and keep the original price and trial', function () {
    $original = $this->first->accessProfile->metadata;
    $onboarding = $this->owner->onboarding_guide_answers;
    $this->travel(2)->hours();
    $this->get(route('platform.start', ['intent' => 'store']))->assertRedirect(route('workspace.first-login.additional'));
    $this->get(route('workspace.first-login.additional'))->assertOk()->assertSeeText('Add store')
        ->assertSeeText('$39/month')->assertSeeText('No automatic charge')->assertSeeText('Store address')
        ->assertDontSeeText('Change template')->assertDontSeeText('Account');
    $this->post($this->addUrl, $this->additional)->assertSessionHasNoErrors()->assertRedirectContains('/website/products/create');
    $second = $this->owner->tenants()->where('slug', 'second-heron')->sole();
    $this->travel(2)->days();
    $this->post($this->addUrl, $this->additional)->assertRedirectContains('tenant_id='.$second->id);
    $this->post($this->addUrl, ['workspace_name' => 'Changed'] + $this->additional)->assertConflict();
    expect($this->owner->tenants()->count())->toBe(2)
        ->and($this->owner->fresh()->onboarding_guide_answers)->toBe($onboarding)
        ->and($this->first->fresh()->accessProfile->metadata)->toBe($original)
        ->and($second->accessProfile->metadata['self_service_offer'])->toBe('store')
        ->and($second->pivot->role)->toBe('owner')
        ->and(app(SelfServiceTrialService::class)->status($second)['remaining_days'])->toBe(12)
        ->and(StorePricing::forProfile($this->first->accessProfile)['monthly_cents'])->toBe(2400)
        ->and(StorePricing::forProfile($second->accessProfile)['monthly_cents'])->toBe(3900)
        ->and(LandlordOperatorAction::withoutGlobalScopes()->where('action_type', 'self_service.trial_started')->count())->toBe(2)
        ->and(TenantBillingReceipt::withoutGlobalScopes()->count())->toBe(0)
        ->and(TenantModuleEntitlement::withoutGlobalScopes()->count())->toBe(0);
    Http::assertNothingSent();
});

test('new store address lookup and validation agree on occupied and reserved names', function () {
    $this->getJson(route('workspace.first-login.availability', ['name' => 'Blue Heron']))
        ->assertOk()->assertJson(['address' => 'blue-heron-2', 'url' => 'https://blue-heron-2.theeverbranch.com', 'available' => true]);
    foreach (['app', 'blue-heron', '1234'] as $taken) {
        $this->getJson(route('workspace.first-login.availability', ['address' => $taken]))
            ->assertOk()->assertJson(['available' => false]);
        $this->postJson($this->addUrl, ['address' => $taken] + $this->additional)->assertUnprocessable()->assertJsonValidationErrors('address');
    }
    $this->postJson($this->addUrl, ['us_business' => '0'] + $this->additional)->assertUnprocessable()->assertJsonValidationErrors('us_business');
    expect($this->owner->tenants()->count())->toBe(1);
});

test('add store remains available after expiry but requires a verified, active owner', function () {
    $this->travel(16)->days();
    $this->get(route('workspace.first-login.additional'))->assertOk();
    $this->owner->tenants()->updateExistingPivot($this->first->id, ['role' => 'member']);
    $this->post($this->addUrl, $this->additional)->assertForbidden();
    $this->owner->tenants()->updateExistingPivot($this->first->id, ['role' => 'owner', 'membership_active' => false]);
    $this->post($this->addUrl, $this->additional)->assertForbidden();
    $this->owner->tenants()->updateExistingPivot($this->first->id, ['membership_active' => true]);
    $this->owner->forceFill(['email_verified_at' => null])->save();
    $this->post($this->addUrl, $this->additional)->assertForbidden();
    expect(Tenant::count())->toBe(1);
});

test('the member menu shows addresses, omits revoked memberships and switches to a clean list only', function () {
    $this->post($this->addUrl, $this->additional)->assertRedirect();
    $second = $this->owner->tenants()->where('slug', 'second-heron')->sole();
    $other = Tenant::create(['name' => 'Revoked store', 'slug' => 'missing-shop']);
    $this->owner->tenants()->attach($other, ['role' => 'owner', 'membership_active' => false]);
    $this->post('https://app.theeverbranch.com/website/products?tenant_id='.$second->id, ['title' => 'Private mug'])->assertRedirect();
    $url = app(WorkspaceConsoleUrl::class)->open($second->fresh(), 'products');
    $this->get('https://app.theeverbranch.com/website/products/create?tenant_id='.$this->first->id.'&q=old-search')
        ->assertOk()->assertSee('id="eb-stores"', false)->assertSeeText('Add store')
        ->assertSeeText('blue-heron.theeverbranch.com')->assertSeeText('second-heron.theeverbranch.com')
        ->assertDontSee('missing-shop')->assertSee($url);
    $this->get($url)->assertRedirectContains('/website/products?tenant_id='.$second->id);
    $this->get('https://second-heron.theeverbranch.com/website/products?tenant_id='.$second->id)
        ->assertOk()->assertSeeText('Private mug');
    expect(data_get($this->owner->fresh()->ui_preferences, 'workspace_switcher.recent.0'))->toBe($second->id);
    $this->get(app(WorkspaceConsoleUrl::class)->open($second, 'orders'))->assertRedirectContains('/dashboard?tenant_id='.$second->id);
    $this->get(app(WorkspaceConsoleUrl::class)->open($other, 'products'))->assertForbidden();
});

test('native mobile keeps the existing workspace accessible and isolates unpaid stores', function () {
    $legacy = Tenant::create(['name' => 'Established workshop', 'slug' => 'established-workshop']);
    $this->owner->tenants()->attach($legacy, ['role' => 'owner', 'membership_active' => true]);
    $this->post($this->addUrl, $this->additional)->assertRedirect();
    $second = $this->owner->tenants()->where('slug', 'second-heron')->sole();
    $this->owner->forceFill(['password' => bcrypt('Testing-only-2')])->save();
    auth()->logout();
    $session = $this->postJson('/api/mobile/v1/auth/password', [
        'email' => $this->owner->email, 'password' => 'Testing-only-2',
    ])->assertOk();
    $this->withToken($session->json('access_token'));
    $this->getJson('/api/mobile/v1/workspaces')->assertOk()->assertJsonCount(1, 'workspaces')
        ->assertJsonPath('workspaces.0.id', $legacy->id);
    $this->getJson('/api/mobile/v1/workspaces/'.$legacy->slug.'/bootstrap')->assertOk()->assertJsonPath('workspace.id', $legacy->id);
    $this->getJson('/api/mobile/v1/workspaces/'.$this->first->id.'/bootstrap')->assertStatus(423);
    $this->getJson('/api/mobile/v1/workspaces/'.$second->slug.'/bootstrap')->assertStatus(423);
    $this->postJson('/api/mobile/v1/workspaces/'.$second->id.'/customers', ['first_name' => 'Private'])->assertStatus(423);
    $this->owner->tenants()->updateExistingPivot($legacy->id, ['membership_active' => false]);
    $this->getJson('/api/mobile/v1/workspaces')->assertStatus(423);
    $this->getJson('/api/mobile/v1/workspaces/'.$legacy->slug.'/bootstrap')->assertNotFound();
});
