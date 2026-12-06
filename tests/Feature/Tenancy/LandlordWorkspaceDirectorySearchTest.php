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
            ->assertSeeText('Open console')
            ->assertSeeText('Manage')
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
            ->assertSeeText('Manage')
            ->assertSee('/landlord/tenants/'.$tenant->id.'?tab=overview', false)
            ->assertDontSeeText('Open console')
            ->assertDontSee('/landlord/tenants/'.$tenant->id.'/pin', false);
    }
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
