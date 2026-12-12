<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSetupStatus;
use App\Models\User;

beforeEach(function (): void {
    $landlordHost = parse_url(route('landlord.dashboard'), PHP_URL_HOST) ?: 'localhost';

    config()->set('tenancy.landlord.primary_host', $landlordHost);
    config()->set('tenancy.landlord.hosts', [$landlordHost]);
    config()->set('tenancy.landlord.operator_roles', ['platform_admin', 'admin']);
    config()->set('tenancy.landlord.operator_emails', []);
    config()->set('tenancy.auth.flagship_tenant_slug', 'modern-forestry');
    config()->set('tenancy.domains.tenant_base_domains', ['theeverbranch.com']);
});

function pr27ShellTenant(string $slug, string $name, string $accountMode = 'production'): Tenant
{
    $tenant = Tenant::query()->create([
        'name' => $name,
        'slug' => $slug,
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => (int) $tenant->id,
        'plan_key' => 'base',
        'operating_mode' => 'direct',
        'source' => 'test',
        'metadata' => ['account_mode' => $accountMode],
    ]);

    TenantSetupStatus::query()->create([
        'tenant_id' => (int) $tenant->id,
        'business_profile_status' => 'ready',
        'import_path' => 'manual',
        'shopify_connection_status' => 'not_applicable',
        'mobile_interest' => 'undecided',
        'landlord_review_status' => 'reviewed',
    ]);

    return $tenant;
}

test('tenant app shell keeps Home first and renders the cleaned sidebar shell', function (): void {
    $tenant = pr27ShellTenant('shell-client', 'Shell Client');
    $user = User::factory()->tenantAdmin()->create();
    $user->tenants()->attach((int) $tenant->id, ['role' => 'admin']);

    $response = $this->actingAs($user)
        ->get('http://shell-client.theeverbranch.com/dashboard')
        ->assertOk()
        ->assertSee('data-app-shell-topbar', false)
        ->assertSee('Search or ask what you want to do...', false)
        ->assertSee('data-assistant-entry', false)
        ->assertSee('href="/account-help?tenant='.$tenant->id.'"', false)
        ->assertSee('href="/account-help?tenant='.$tenant->id.'#setup-support"', false)
        ->assertSee('data-shell-context="tenant"', false)
        ->assertSee('mf-sidebar-brand-wordmark', false)
        ->assertSeeText('Everbranch')
        ->assertSeeText('Shell Client')
        ->assertSeeText('Everbranch Admin')
        ->assertSeeText('Marketing')
        ->assertSeeText('Work')
        ->assertSeeText($user->email)
        ->assertDontSee('data-sidebar-sortable', false)
        ->assertDontSee('mf-console-switches', false)
        ->assertDontSee('mf-sidebar-context', false)
        ->assertDontSee('data-sidebar-key="modules"', false)
        ->assertDontSeeText('Current Console')
        ->assertDontSeeText('Shortcuts')
        ->assertDontSeeText('Workspaces')
        ->assertDontSeeText('Forestry Backstage');

    $html = $response->getContent();
    $homePosition = strpos($html, 'data-sidebar-key="home"');
    $workPosition = strpos($html, 'data-sidebar-key="field-service"');

    expect($homePosition)->not->toBeFalse()
        ->and($workPosition)->not->toBeFalse()
        ->and($homePosition)->toBeLessThan($workPosition);
});

test('entitled Website lives in the compact Branches group near Settings', function (): void {
    $tenant = pr27ShellTenant('website-client', 'Website Client');
    $user = User::factory()->tenantAdmin()->create();
    $user->tenants()->attach((int) $tenant->id, ['role' => 'admin']);
    TenantModuleEntitlement::query()->create([
        'tenant_id' => $tenant->id,
        'module_key' => 'managed_website',
        'availability_status' => 'available',
        'enabled_status' => 'enabled',
        'billing_status' => 'add_on_paid',
        'entitlement_source' => 'test',
        'price_source' => 'catalog',
    ]);

    $html = $this->actingAs($user)
        ->get('http://website-client.theeverbranch.com/dashboard')
        ->assertOk()
        ->assertSee('data-sidebar-key="branches"', false)
        ->assertSee('data-sidebar-child-key="branch-website"', false)
        ->getContent();

    preg_match_all('/data-sidebar-key="([^"]+)"/', $html, $matches);
    $keys = $matches[1];
    $homeIndex = array_search('home', $keys, true);
    $branchesIndex = array_search('branches', $keys, true);
    $settingsIndex = array_search('administration', $keys, true);

    expect($homeIndex)->not->toBeFalse()
        ->and($branchesIndex)->not->toBeFalse()
        ->and($settingsIndex)->not->toBeFalse()
        ->and($homeIndex)->toBeLessThan($branchesIndex)
        ->and($branchesIndex)->toBeLessThan($settingsIndex);
});

test('landlord shell keeps Home first and uses Everbranch Admin navigation', function (): void {
    $user = User::factory()->platformAdmin()->create();

    $response = $this->actingAs($user)
        ->get(route('landlord.dashboard'))
        ->assertOk()
        ->assertSee('data-app-shell-topbar', false)
        ->assertSee('data-shell-context="landlord"', false)
        ->assertDontSee('class="eb-nav-photo"', false)
        ->assertSeeText('Everbranch Admin')
        ->assertSeeText('Clients')
        ->assertSeeText('Access Requests')
        ->assertSeeText('Setup Reviews')
        ->assertSeeText('Branches')
        ->assertSee('data-sidebar-child-key="branches"', false)
        ->assertSee('href="'.route('landlord.branches.index').'"', false)
        ->assertSeeText('Features')
        ->assertSeeText('Custom Requests')
        ->assertSeeText('Plan / Billing Readiness')
        ->assertSee('data-sidebar-child-key="invoices"', false)
        ->assertSee('href="'.route('landlord.invoices.index').'"', false)
        ->assertSeeText('System Readiness')
        ->assertSee('Search or ask what you want to do...', false)
        ->assertSee('data-assistant-entry', false)
        ->assertSee('popovertarget="eb-bud-workspaces"', false)
        ->assertDontSee('href="/assistant"', false)
        ->assertSee(route('landlord.support-tickets.index'), false)
        ->assertSee('mf-sidebar-brand-wordmark', false)
        ->assertDontSee('data-sidebar-sortable', false)
        ->assertDontSee('mf-sidebar-context', false)
        ->assertDontSeeText('Current Console')
        ->assertDontSeeText('Shortcuts')
        ->assertDontSeeText('Forestry Backstage');

    $html = $response->getContent();
    $expectedOrder = ['home', 'clients', 'money', 'support', 'platform'];
    $positions = collect($expectedOrder)->mapWithKeys(
        fn (string $key): array => [$key => strpos($html, 'data-sidebar-key="'.$key.'"')]
    );

    foreach ($expectedOrder as $key) {
        expect($positions->get($key))->not->toBeFalse();
    }

    $orderedPositions = $positions->values()->all();
    $sortedPositions = $orderedPositions;
    sort($sortedPositions);

    expect($orderedPositions)->toBe($sortedPositions);
});

test('demo and sandbox banners remain visible inside the premium shell', function (string $slug, string $name, string $mode, string $banner): void {
    $tenant = pr27ShellTenant($slug, $name, $mode);
    $user = $mode === 'demo'
        ? User::factory()->demoUser()->create()
        : User::factory()->sandboxUser()->create();
    $user->tenants()->attach((int) $tenant->id, ['role' => 'admin']);

    $this->actingAs($user)
        ->get("http://{$slug}.theeverbranch.com/dashboard")
        ->assertOk()
        ->assertSee($banner)
        ->assertSee("data-access-lane-banner=\"{$mode}\"", false)
        ->assertSee('data-app-shell-topbar', false);
})->with([
    ['everbranch-demo', 'Everbranch Demo', 'demo', 'Viewing Demo Tenant'],
    ['sandbox-test-client', 'Sandbox Test Client', 'sandbox', 'Viewing Sandbox Test Tenant'],
]);

test('Modern Forestry remains tenant context rather than generic legacy branding', function (): void {
    $tenant = pr27ShellTenant('modern-forestry', 'Modern Forestry');
    $user = User::factory()->tenantAdmin()->create();
    $user->tenants()->attach((int) $tenant->id, ['role' => 'admin']);

    $this->actingAs($user)
        ->get('http://modern-forestry.theeverbranch.com/dashboard')
        ->assertOk()
        ->assertSeeText('Modern Forestry')
        ->assertSee('data-shell-context="tenant"', false)
        ->assertSee('mf-sidebar-brand-wordmark', false)
        ->assertSeeText('Everbranch')
        ->assertSeeText('Everbranch Admin')
        ->assertSeeText('Marketing')
        ->assertDontSee('mf-console-switches', false)
        ->assertDontSee('mf-sidebar-context', false)
        ->assertDontSeeText('Current Console')
        ->assertDontSeeText('Forestry Backstage')
        ->assertDontSeeText('Workspaces');
});

test('department navigation links the active tenant photo and logo to the correct home', function () {
    $user = User::factory()->tenantAdmin()->create();
    $fixtures = [
        'alpha-printing' => ['print-room.webp', []],
        'shell-client' => ['shared-studio.webp', ['workspace_presentation' => ['template' => 'generic']]],
        'service-team' => ['everbranch-industry-field-service-exterior.jpg', []],
        'retail-team' => ['everbranch-industry-retail.jpg', ['workspace_focus' => 'website_sales']],
    ];
    foreach ($fixtures as $slug => [$photo, $metadata]) {
        $tenant = pr27ShellTenant($slug, ucwords(str_replace('-', ' ', $slug)));
        $profile = $tenant->accessProfile;
        $profile->update(['metadata' => [...(array) $profile->metadata, ...$metadata]]);
        $user->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
        $response = $this->actingAs($user)->get("http://{$slug}.theeverbranch.com/settings/profile?tenant={$slug}")->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//a[.//img[@class="eb-nav-photo"]]');
        expect($links->length)->toBe(2);
        foreach ($links as $link) {
            $url = parse_url($link->getAttribute('href'));
            parse_str($url['query'] ?? '', $params);
            expect($url['path'])->toBe('/dashboard')->and($params['tenant'] ?? null)->toBe($slug)
                ->and($link->getAttribute('aria-label'))->toContain($tenant->name)
                ->and($xpath->query('.//img[@class="eb-nav-photo"]', $link)->item(0)->getAttribute('src'))->toEndWith('/'.$photo);
        }
        expect($xpath->query('//a[.//img[@class="eb-nav-photo-logo"]]')->length)->toBe(1);
        $settings = $this->get("http://{$slug}.theeverbranch.com/workspace/settings?tenant={$slug}")->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML($settings->getContent());
        $headerPhoto = (new DOMXPath($dom))->query('//div[@class="eb-photo-header__frame"]/img')->item(0);
        expect($headerPhoto?->getAttribute('src'))->toEndWith('/'.$photo);
    }
});
