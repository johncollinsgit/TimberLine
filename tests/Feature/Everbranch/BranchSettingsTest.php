<?php

use App\Models\CustomModuleRequest;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleAccessRequest;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\Operations\OperatorAlertService;
use App\Services\Tenancy\TenantModuleCatalogService;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    config()->set('commercial.billing_readiness.checkout_active', false);
    config()->set('commercial.billing_readiness.lifecycle_mutations_enabled', false);
});

function branchSettingsFixture(string $role = 'admin', string $pivot = 'owner'): array
{
    $tenant = Tenant::query()->create(['name' => 'Fictional Quality Workspace', 'slug' => 'branch-settings-quality']);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'direct_starter', 'operating_mode' => 'direct', 'source' => 'test']);
    $user = User::factory()->create(['role' => $role, 'is_active' => true, 'email_verified_at' => now()]);
    $user->tenants()->attach($tenant->id, ['role' => $pivot]);

    return [$tenant, $user];
}

function branchSettingsCards(string $html): \Illuminate\Support\Collection
{
    preg_match_all('/data-branch-card="([^"]+)"/', $html, $matches);

    return collect($matches[1])->map(fn (string $value) => json_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5), true, flags: JSON_THROW_ON_ERROR))->keyBy('key');
}

test('branch reviews keep the selected workspace and product through a request with no access changes', function (): void {
    [$tenant, $user] = branchSettingsFixture();
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->once();
    $response = $this->actingAs($user)->get('http://branch-settings-quality.theeverbranch.com/marketing/modules?tab[]=add&module[]=sms');
    $response->assertOk()->assertSeeText('Request plan review')->assertDontSeeText('Locked');
    $cards = branchSettingsCards($response->getContent());
    expect($cards['documents']['action']['kind'])->toBe('add')
        ->and($cards['documents']['price'])->toBe('Included with your plan')
        ->and($cards['sms']['price'])->toBe('$99.00/month + $99.00 setup');
    foreach (['sms', 'managed_website', 'messaging'] as $key) {
        $action = $cards[$key]['action'];
        expect($action['kind'])->toBe('assisted')
            ->and($action['url'])->toContain('tenant='.$tenant->slug, 'related_module_key='.$key);
        $this->get($action['url'])->assertOk()->assertViewHas('relatedModuleKey', $key)->assertSeeText('Send review request')->assertDontSeeText('Budget range');
    }
    $this->get(route('custom-module-requests.create', ['tenant' => $tenant->slug, 'intent' => 'branch_review', 'premium' => 'markets_makers']))
        ->assertOk()->assertViewHas('reviewName', 'Markets & Makers');
    $this->get(route('custom-module-requests.create', ['tenant' => $tenant->slug, 'intent' => 'branch_review', 'premium' => 'invented']))
        ->assertOk()->assertViewHas('reviewName', null)->assertSeeText('Request something custom');
    expect(CustomModuleRequest::count())->toBe(0);
    $this->post(route('custom-module-requests.store', ['tenant' => $tenant->slug]), [
        'related_module_key' => 'sms', 'title' => 'Review SMS pricing and setup', 'problem_summary' => 'What is included in setup?',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $review = CustomModuleRequest::query()->sole();
    expect($review->tenant_id)->toBe($tenant->id)
        ->and($review->related_module_key)->toBe('sms')
        ->and(TenantModuleEntitlement::count())->toBe(0);
    Http::assertNothingSent();
});

test('legacy upgrades submit a scoped access request and return to the pending Branch without activation', function (): void {
    [$tenant, $user] = branchSettingsFixture();
    $this->mock(OperatorAlertService::class)->shouldReceive('notify')->once();
    $response = $this->actingAs($user)->get('http://branch-settings-quality.theeverbranch.com/marketing/modules')->assertOk();
    $cards = branchSettingsCards($response->getContent());
    foreach (['ai', 'campaigns', 'wishlist', 'birthdays'] as $key) {
        expect($cards[$key]['action']['kind'])->toBe('request')
            ->and($cards[$key]['action']['url'])->toContain('/'.$key.'/request', 'tenant='.$tenant->slug);
    }
    $result = $this->post($cards['wishlist']['action']['url'])->assertRedirect()->assertSessionHasNoErrors();
    $redirect = $result->headers->get('Location');
    expect($redirect)->toContain('module=wishlist', 'tenant='.$tenant->slug);
    $pending = branchSettingsCards($this->get($redirect)->assertOk()->getContent())['wishlist'];
    expect($pending['state_label'])->toBe('Awaiting review')->and($pending['action'])->toBeNull()
        ->and(TenantModuleAccessRequest::query()->where('tenant_id', $tenant->id)->where('module_key', 'wishlist')->sole()->status)->toBe('pending')
        ->and(TenantModuleEntitlement::query()->where('enabled_status', 'enabled')->count())->toBe(0);
    Http::assertNothingSent();
});

test('hosted purchases in the directory require a matching plan and complete recurring pricing', function (): void {
    [$tenant, $user] = branchSettingsFixture();
    config()->set([
        'commercial.billing_readiness.checkout_active' => true,
        'services.stripe.secret' => 'sk_test_local_fixture',
        'module_catalog.plans.direct_starter.eligible_addons' => ['messaging', 'sms'],
        'module_catalog.addons.messaging.stripe.recurring_price_lookup_key' => 'test_messaging',
        'module_catalog.addons.sms.stripe.recurring_price_lookup_key' => 'test_sms',
    ]);
    $url = 'http://branch-settings-quality.theeverbranch.com/marketing/modules';
    $response = $this->actingAs($user)->get($url)->assertOk()->assertViewHas('hostedBillingReady', true);
    $cards = branchSettingsCards($response->getContent());
    expect($cards['messaging']['action']['kind'])->toBe('purchase')
        ->and($cards['messaging']['action']['url'])->toContain('messaging', 'tenant='.$tenant->slug)
        ->and($cards['sms']['action']['kind'])->toBe('assisted')
        ->and($cards['workflow_automations']['action']['kind'])->toBe('assisted');
    config()->set('module_catalog.addons.messaging.stripe.recurring_price_lookup_key', '');
    expect(branchSettingsCards($this->get($url)->assertOk()->getContent())['messaging']['action']['kind'])->toBe('assisted');
    config()->set('module_catalog.addons.messaging.purchase_enabled', false);
    $card = branchSettingsCards($this->get($url)->assertOk()->getContent())['messaging'];
    expect($card['action']['kind'])->toBe('request')->and($card['state_label'])->toBe('By request')
        ->and(TenantModuleEntitlement::count())->toBe(0);
    Http::assertNothingSent();
});

test('branch settings reads isolate pending requests and never activate access', function (): void {
    [$tenant, $user] = branchSettingsFixture();
    $other = Tenant::query()->create(['name' => 'Foreign Workspace', 'slug' => 'foreign-branch-settings']);
    foreach ([[$tenant->id, 'diagnostics_advanced'], [$other->id, 'sms']] as [$id, $module]) {
        TenantModuleAccessRequest::query()->create(['tenant_id' => $id, 'module_key' => $module, 'status' => 'pending', 'requested_by' => $user->id, 'source' => 'test']);
    }
    $response = $this->actingAs($user)->get('http://branch-settings-quality.theeverbranch.com/marketing/modules?tab=invalid');
    $response->assertOk()->assertSeeText('Your plan')->assertSeeText('Your branches')->assertSeeText('Add software')->assertSeeText('Setup')->assertSeeText('Review your agreement and receipts');
    $modules = collect($response->viewData('moduleStorePayload')['modules'])->keyBy('module_key');
    expect($modules['diagnostics_advanced']['request_pending'])->toBeTrue()
        ->and($modules['sms']['request_pending'])->toBeFalse()
        ->and($response->viewData('hostedBillingReady'))->toBeFalse()
        ->and(TenantModuleAccessRequest::query()->count())->toBe(2)
        ->and(TenantModuleEntitlement::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('branch settings members can review guides without financial or mutation controls', function (): void {
    [$tenant, $user] = branchSettingsFixture('member', 'member');
    $response = $this->actingAs($user)->get('http://branch-settings-quality.theeverbranch.com/marketing/modules');
    $response->assertOk()->assertDontSeeText('Review your agreement and receipts')->assertDontSee(route('custom-module-requests.create'), false)->assertSeeText('Ask your workspace administrator to make changes.');
    $cards = branchSettingsCards($response->getContent());
    expect($cards->where('owned', false)->pluck('action')->filter())->toBeEmpty();
    expect($response->viewData('canManageBranches'))->toBeFalse()->and($response->viewData('canViewAgreement'))->toBeFalse();
    $this->post(route('marketing.modules.activate', ['moduleKey' => 'sms']))->assertForbidden();
    expect(TenantModuleEntitlement::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('messaging quotes its exact product and never substitutes the sms bundle when disabled', function (): void {
    [$tenant] = branchSettingsFixture();
    $service = app(TenantModuleCatalogService::class);
    $modules = collect($service->tenantStorePayload($tenant->id, 'marketing')['modules'])->keyBy('module_key');
    expect($modules['messaging']['purchase'])->toMatchArray(['addon_key' => 'messaging', 'recurring_price_cents' => 1999, 'setup_price_cents' => 0])
        ->and($modules['sms']['purchase'])->toMatchArray(['addon_key' => 'sms', 'recurring_price_cents' => 9900, 'setup_price_cents' => 9900]);
    config()->set('module_catalog.addons.messaging.purchase_enabled', false);
    $modules = collect($service->tenantStorePayload($tenant->id, 'marketing')['modules'])->keyBy('module_key');
    expect($modules['messaging']['purchase'])->toBe([]);
    Http::assertNothingSent();
});

test('export synthetic branch settings browser fixtures', function (string $name): void {
    if (! getenv('BRANCH_SETTINGS_FIXTURES')) {
        $this->markTestSkipped('Fixture export is opt-in for isolated browser verification.');
    }
    $this->withVite();
    [$tenant, $user] = branchSettingsFixture(in_array($name, ['owner', 'premium-owner', 'premium-unknown'], true) ? 'admin' : 'member', in_array($name, ['owner', 'premium-owner', 'premium-unknown'], true) ? 'owner' : 'member');
    if (str_starts_with($name, 'premium-')) {
        foreach (['team_work', 'teams_wholesale_workspace', 'markets_and_makers', 'trajectory'] as $key) {
            TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => $key, 'enabled_status' => 'enabled', 'availability_status' => 'available', 'billing_status' => 'included']);
            \App\Models\TenantModuleState::create(['tenant_id' => $tenant->id, 'module_key' => $key, 'setup_status' => $key === 'teams_wholesale_workspace' ? 'not_started' : 'configured']);
        }
        config(['team_work.enabled' => true, 'team_work.tenant_allowlist' => [(string) $tenant->id], 'trajectory.enabled' => true, 'marketplace.enabled' => false]);
        \App\Models\Trajectory\Space::create(['tenant_id' => $tenant->id, 'owner_user_id' => $user->id, 'kind' => 'business', 'name' => 'Private synthetic finance space', 'enabled' => true]);
        if ($name === 'premium-unknown') {
            config()->set('module_catalog.offers.standard.premium_products.2.module_keys', ['invalid_fixture_mapping']);
        }
    }
    TenantModuleAccessRequest::query()->create(['tenant_id' => $tenant->id, 'module_key' => 'diagnostics_advanced', 'status' => 'pending', 'requested_by' => $user->id, 'source' => 'test']);
    $directory = storage_path('framework/testing/branch-settings');
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }
    $response = $this->actingAs($user)->get('http://branch-settings-quality.theeverbranch.com/marketing/modules');
    $response->assertOk();
    file_put_contents($directory.'/'.$name.'.html', $response->getContent());
    Http::assertNothingSent();
})->with(['owner', 'member', 'premium-owner', 'premium-member', 'premium-unknown']);

test('additional store connections require review before an otherwise eligible add-on checkout', function (): void {
    [$tenant, $owner] = branchSettingsFixture();
    config()->set([
        'commercial.billing_readiness.checkout_active' => true,
        'services.stripe.secret' => 'sk_test_local_fixture',
        'module_catalog.plans.direct_starter.eligible_addons' => ['additional_channels'],
    ]);

    $url = 'http://branch-settings-quality.theeverbranch.com/marketing/modules';
    $card = branchSettingsCards($this->actingAs($owner)->get($url)->assertOk()->getContent())['additional_channels'];
    expect($card['action']['kind'])->toBe('request')->and($card['state_label'])->toBe('By request');
    $checkout = app(\App\Services\Billing\StripeHostedBillingService::class)
        ->createAddonCheckoutSession($tenant, $owner, 'additional_channels');
    expect($checkout['ok'])->toBeFalse()->and($checkout['url'])->toBeNull()
        ->and($checkout['message'])->toContain('paused')
        ->and(TenantModuleEntitlement::count())->toBe(0);
    Http::assertNothingSent();
});
