<?php

use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
    $this->directory = 'http://app.theeverbranch.com/landlord/tenants';
    config([
        'tenancy.landlord.primary_host' => 'app.theeverbranch.com',
        'tenancy.landlord.hosts' => ['app.theeverbranch.com'],
        'tenancy.landlord.operator_roles' => ['platform_admin', 'admin'],
        'tenancy.landlord.operator_emails' => [],
    ]);
    $this->operator = User::factory()->platformAdmin()->create();
});

test('an operator can find a company beyond the first page by its name or slug', function (): void {
    for ($index = 1; $index <= 26; $index++) {
        Tenant::create(['name' => sprintf('Acme %02d', $index), 'slug' => 'acme-'.$index]);
    }
    $tenant = Tenant::create(['name' => 'Zephyr & Finch', 'slug' => 'west-coast-office']);
    $this->operator->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($this->operator)->get($this->directory)
        ->assertOk()
        ->assertSeeText('Acme 01')
        ->assertViewHas('tenants', fn ($rows) => $rows->count() === 25 && ! $rows->contains('id', $tenant->id));

    foreach (['zephyr', 'west-coast'] as $query) {
        $this->get($this->directory.'?q='.$query)
            ->assertOk()
            ->assertSeeText('Zephyr & Finch')
            ->assertSeeText('Open workspace')
            ->assertSee('aria-label="Open workspace for Zephyr &amp; Finch"', false)
            ->assertSee('aria-label="Pin Zephyr &amp; Finch"', false)
            ->assertSee('class="ws-directory-name" href="https://west-coast-office.theeverbranch.com/dashboard?tenant=west-coast-office"', false)
            ->assertSeeText('Client admin')
            ->assertSee('href="https://west-coast-office.theeverbranch.com/dashboard?tenant=west-coast-office"', false)
            ->assertDontSeeText('Acme 01');
    }
    $this->get($this->directory.'?q=no-such-company')->assertOk()->assertDontSeeText('Zephyr & Finch');
});

test('operators can manage a workspace without a console membership and cannot pin or enter it from the directory', function (): void {
    $a = Tenant::create(['name' => 'Cedar Studios', 'slug' => 'cedar-studios']);
    $b = Tenant::create(['name' => 'Juniper Studios', 'slug' => 'juniper-studios']);
    $this->operator->tenants()->attach($b, ['role' => 'admin', 'membership_active' => false]);

    foreach ([$a, $b] as $tenant) {
        $this->actingAs($this->operator)->get($this->directory.'?q='.$tenant->slug)
            ->assertOk()
            ->assertSeeText($tenant->name)
            ->assertSeeText('Client admin')
            ->assertSee('class="ws-directory-name" href="'.route('landlord.tenants.show', ['tenant' => $tenant->id, 'tab' => 'overview']).'"', false)
            ->assertSee('aria-label="Client admin for '.$tenant->name.'"', false)
            ->assertDontSeeText('Open workspace')
            ->assertDontSee('/landlord/tenants/'.$tenant->id.'/pin', false);
    }
});

test('the live directory returns filtered rows and a matching full page at the same url', function (): void {
    Tenant::create(['name' => 'Carolina Barrel Co.', 'slug' => 'carolina-barrel-co']);
    Tenant::create(['name' => 'Hi-Lo', 'slug' => 'hi-lo']);
    $url = $this->directory.'?q=caro&onboarding_filter=no_telemetry';

    $this->actingAs($this->operator)->get($url, ['X-Workspace-Results' => '1'])
        ->assertOk()->assertViewIs('landlord.tenants.partials.directory-results')
        ->assertHeader('Vary', 'X-Workspace-Results')->assertSeeText('Carolina Barrel Co.')
        ->assertDontSeeText('Hi-Lo')->assertDontSee('data-directory-filter', false);
    $this->get($url)->assertOk()->assertViewIs('landlord.tenants.index')
        ->assertHeader('Vary', 'X-Workspace-Results')->assertSee('data-directory-filter', false);
});

test('tenant administrators keep their workspace switcher without an operator directory link', function (): void {
    $tenantAdmin = User::factory()->tenantAdmin()->create();
    $current = Tenant::create(['name' => 'Cedar Workshop', 'slug' => 'cedar-workshop']);
    $other = Tenant::create(['name' => 'Maple Workshop', 'slug' => 'maple-workshop']);
    $tenantAdmin->tenants()->attach([$current->id, $other->id], ['role' => 'admin', 'membership_active' => true]);

    $this->actingAs($tenantAdmin)->get('http://cedar-workshop.theeverbranch.com/dashboard')
        ->assertOk()
        ->assertSeeText('Maple Workshop')
        ->assertDontSee('data-sidebar-key="workspaces"', false)
        ->assertDontSee('data-console-key="workspace-directory"', false);
    $this->get($this->directory)->assertForbidden();
});

test('workspace suggestions search the whole directory from an authorized client console and rank the results', function (): void {
    $home = Tenant::create(['name' => 'Juniper Workshop', 'slug' => 'juniper-workshop']);
    $target = Tenant::create(['name' => 'Carolina Barrel Co.', 'slug' => 'carolina-barrel-co']);
    foreach ([$home, $target] as $member) {
        $this->operator->tenants()->attach($member, ['role' => 'admin', 'membership_active' => true]);
    }
    $exact = Tenant::create(['name' => 'Car', 'slug' => 'car']);
    Tenant::create(['name' => 'Atlas Cartography', 'slug' => 'atlas-room']);
    $results = $this->actingAs($this->operator)->getJson('http://juniper-workshop.theeverbranch.com/ui/workspace-search?q=CAR')
        ->assertOk()->assertJsonPath('matches.0.name', $exact->name)->assertJsonPath('matches.0.console', null)
        ->assertJsonPath('matches.1.name', $target->name)->assertJsonPath('matches.2.name', 'Atlas Cartography');
    expect($results->json('matches.1.console'))->toBe('https://carolina-barrel-co.theeverbranch.com/dashboard?tenant=carolina-barrel-co')
        ->and(parse_url($results->json('matches.1.manage'), PHP_URL_HOST))->toBe('app.theeverbranch.com');
    $this->getJson('http://app.theeverbranch.com/ui/workspace-search?q=atlas-room')->assertOk()->assertJsonCount(1, 'matches');
    $this->getJson('http://app.theeverbranch.com/ui/workspace-search?q=%25')->assertOk()->assertJsonCount(0, 'matches');

    foreach (range(1, 6) as $index) {
        Tenant::create(['name' => 'Car shop '.$index, 'slug' => 'car-shop-'.$index]);
    }
    $this->getJson('http://app.theeverbranch.com/ui/workspace-search?q=car')->assertOk()->assertJsonCount(5, 'matches');
});

test('workspace lookup requires an operator and an authorized console host', function (): void {
    $tenant = Tenant::create(['name' => 'Field Studio', 'slug' => 'field-studio']);
    $tenantAdmin = User::factory()->tenantAdmin()->create();
    $tenantAdmin->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($tenantAdmin)->getJson('http://field-studio.theeverbranch.com/ui/workspace-search?q=field')->assertForbidden();
    $this->getJson('http://app.theeverbranch.com/ui/workspace-search?q=field')->assertForbidden();

    $this->actingAs($this->operator)->getJson('http://field-studio.theeverbranch.com/ui/workspace-search?q=field')->assertForbidden();
    $this->getJson('http://unknown-example.test/ui/workspace-search?q=field')->assertNotFound();
    $this->operator->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    \App\Models\TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => $tenant->slug, 'status' => 'published', 'public_enabled' => true]);
    $this->getJson('http://field-studio.theeverbranch.com/ui/workspace-search?q=field')->assertNotFound();
    $this->getJson('http://app.theeverbranch.com/ui/workspace-search?q=field')->assertOk()
        ->assertJsonPath('matches.0.console', 'https://app.theeverbranch.com/dashboard?tenant=field-studio');
});

test('directory photos and the dashboard attention filter preserve each workspace access decision', function (): void {
    $ready = Tenant::create(['name' => 'Maple Workshop', 'slug' => 'maple-workshop']);
    $pending = Tenant::create(['name' => 'Maple Studio', 'slug' => 'modern-forestry']);
    $other = Tenant::create(['name' => 'Birch Lane', 'slug' => 'birch-lane']);
    $this->operator->tenants()->attach([$ready->id, $other->id], ['role' => 'owner', 'membership_active' => true]);
    foreach ([$ready, $pending, $other] as $tenant) {
        \App\Models\TenantAccessProfile::create(['tenant_id' => $tenant->id, 'operating_mode' => $tenant->is($other) ? 'shopify' : 'direct', 'plan_key' => 'base', 'source' => 'test']);
    }

    $this->actingAs($this->operator)->get($this->directory)
        ->assertOk()->assertSeeText('Search by name')
        ->assertSee('aria-controls="directory-results"', false)
        ->assertViewHas('directoryCounts', ['all' => 3, 'needs_attention' => 2, 'pinned' => 0])
        ->assertSee('aria-label="Manage Maple Studio"', false)
        ->assertSee('popovertarget="workspace-details-'.$pending->id.'"', false)
        ->assertSee('aria-labelledby="workspace-title-'.$pending->id.'"', false)
        ->assertSee('form="workspace-filter"', false)
        ->assertSeeText('Add workspace')->assertSeeText('Review EasyPost connections')
        ->assertSee('name="directory-layout"', false)
        ->assertSee('brand/workspace-photos/modern-forestry.webp', false)
        ->assertDontSee('maple-workshop.webp', false);
    $this->get($this->directory.'?onboarding_filter=needs_attention')
        ->assertOk()->assertSeeText('Birch Lane')->assertSeeText('Maple Studio')
        ->assertViewHas('tenants', fn ($rows) => $rows->count() === 2 && ! $rows->contains('id', $ready->id));
    $this->get($this->directory.'?onboarding_filter=needs_attention&q=maple', ['X-Workspace-Results' => '1'])
        ->assertOk()->assertSeeText('Maple Studio')->assertDontSeeText('Maple Workshop')->assertDontSeeText('Birch Lane')
        ->assertDontSeeText('Open workspace')->assertDontSee('/landlord/tenants/'.$pending->id.'/pin', false);
    expect(is_file(public_path(\App\Support\Tenancy\WorkspacePhoto::path('maple-workshop'))))->toBeTrue();
});

test('the directory shows my current shortcuts without stale memberships', function (): void {
    $saved = Tenant::create(['name' => 'Saved Oak', 'slug' => 'saved-oak']);
    $last = Tenant::create(['name' => 'Last Fern', 'slug' => 'last-fern']);
    $old = Tenant::create(['name' => 'Old Fir', 'slug' => 'old-fir']);
    $this->operator->tenants()->attach([$saved->id, $last->id], ['role' => 'owner', 'membership_active' => true]);
    $this->operator->tenants()->attach($old->id, ['role' => 'owner', 'membership_active' => false]);
    $this->operator->forceFill(['ui_preferences' => ['workspace_switcher' => [
        'pinned' => [$saved->id, $old->id], 'recent' => [$last->id, $old->id, $saved->id],
    ]]])->save();
    $this->actingAs($this->operator);
    $this->get($this->directory)->assertOk()
        ->assertSee('popovertarget="eb-bud-workspaces"', false)
        ->assertSee('href="/account-help?tenant='.$saved->id.'"', false)
        ->assertDontSee('href="/account-help?tenant='.$old->id.'"', false)
        ->assertSeeText('Support inbox')->assertDontSee('href="/assistant"', false);
    $this->get($this->directory.'?q=Saved&onboarding_filter=pinned')
        ->assertOk()->assertViewHas('directoryCounts', ['all' => 3, 'needs_attention' => 3, 'pinned' => 1])
        ->assertSee('aria-label="Unpin Saved Oak"', false)->assertSee('data-pinned', false);
    foreach (['pinned' => $saved, 'recent' => $last] as $filter => $expected) {
        $this->get($this->directory.'?onboarding_filter='.$filter, ['X-Workspace-Results' => '1'])
            ->assertOk()->assertSeeText($expected->name)->assertDontSeeText('Old Fir')
            ->assertViewHas('tenants', fn ($rows) => $rows->pluck('id')->all() === [$expected->id]);
    }
});
