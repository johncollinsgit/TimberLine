<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantSetupStatus;
use App\Models\User;
use App\Services\Navigation\ProductionSidebar;
use App\Services\Navigation\UnifiedAppNavigationService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['tenancy.domains.tenant_base_domains' => ['theeverbranch.com']]);
    $tenant = Tenant::create(['slug' => 'modern-forestry', 'name' => 'Modern Forestry']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    TenantSetupStatus::create([
        'tenant_id' => $tenant->id, 'business_profile_status' => 'ready', 'import_path' => 'manual',
        'shopify_connection_status' => 'not_applicable', 'mobile_interest' => 'undecided', 'landlord_review_status' => 'reviewed',
    ]);
    $this->maker = User::factory()->tenantAdmin()->create();
    $this->maker->tenants()->attach($tenant->id, ['role' => 'admin']);
    $this->actingAs($this->maker);
});

test('the production menu keeps each authorized sidebar destination once, including the customer and shipping tools', function () {
    $response = $this->get('http://modern-forestry.theeverbranch.com/dashboard')->assertOk()
        ->assertSeeText('Review pour lists')->assertSeeText('Pouring queue')
        ->assertSeeText('Setup and additional tools')->assertDontSeeText('Field service workspace')
        ->assertSee('data-eb-design="studio"', false)->assertSeeText('Ask Bud')->assertSeeText('Talk to a person');
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//*[@data-production-sidebar]//a');
    $actual = collect($links)->map(fn ($link) => $link->getAttribute('href'));
    $shell = app(UnifiedAppNavigationService::class)->build(request(), $this->maker);
    $expected = collect($shell['items'])->flatMap(fn ($item) => $item['key'] === 'administration'
        ? $shell['admin_sub_items'] : ($item['children'] ?? [$item]))
        ->concat($shell['wiki_sections'])->pluck('href');

    expect($actual->sort()->values()->all())->toBe($expected->sort()->values()->all())
        ->and($xpath->query('//*[@data-sidebar-group-key="marketing"]/div/*')->length)->toBeLessThanOrEqual(8)
        ->and($xpath->query('//*[@data-sidebar-group-key="production"]//a[@data-sidebar-child-key="shipping"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-sidebar-group-key="administration"]//a[@data-sidebar-child-key="user-agreements"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-sidebar-group-key="wiki-sections"]//a[@data-sidebar-child-key="account-help"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-production-sidebar]//details[@open]')->length)->toBe(0);
});

test('production deep links expand only their active menu and topic', function ($path, $menu, $topic, $page) {
    $response = $this->get('http://modern-forestry.theeverbranch.com/'.$path)->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $open = $xpath->query('//*[@data-sidebar-group-key and @open]');
    $topics = $xpath->query('//*[@data-sidebar-topic and @open]');
    $current = $xpath->query('//*[@data-production-sidebar]//a[@aria-current="page"]');

    expect($open->length)->toBe(1)
        ->and($open->item(0)->getAttribute('data-sidebar-group-key'))->toBe($menu)
        ->and($topics->length)->toBe($topic === null ? 0 : 1)
        ->and($topics->item(0)?->getAttribute('data-sidebar-topic'))->toBe($topic)
        ->and($current->length)->toBe(1)
        ->and($current->item(0)->getAttribute('data-sidebar-child-key'))->toBe($page);
})->with([
    ['marketing/modules', 'branches', null, 'branches-browse'],
    ['marketing/customers', 'marketing', null, 'customers'],
    ['marketing/campaigns', 'marketing', 'audiences-messaging', 'campaigns'],
    ['shipping/orders', 'production', null, 'shipping'],
]);

test('grouping respects the authorized menu including standalone team launches and employee preview', function () {
    $items = collect(['home', 'production', 'analytics', 'administration', 'marketing', 'team-work', 'events-central',
        'customers', 'trajectory', 'accounting-command-center', 'branches', 'user-agreements', 'account-help', 'workspace-settings'])
        ->map(fn ($key) => ['key' => $key, 'label' => $key, 'href' => '/'.$key, 'standalone_app' => in_array($key, ['team-work', 'events-central'])]);
    $sidebar = app(ProductionSidebar::class);
    $menu = $sidebar->arrange($items, [['key' => 'users', 'href' => '/users']], [['key' => 'guide', 'href' => '/guide']]);
    $teams = $menu->firstWhere('key', 'teams-events')['children'];
    $money = $menu->firstWhere('key', 'reports-money')['children'];
    expect($menu)->toHaveCount(10)
        ->and(array_column($teams, 'key'))->toBe(['team-work', 'events-central'])
        ->and(array_column($money, 'key'))->toBe(['analytics', 'trajectory', 'accounting-command-center'])
        ->and(view('layouts.app.sidebar-links', ['links' => $teams])->render())->toContain('href="/team-work"', 'href="/events-central"')->not->toContain('wire:navigate');

    $this->get('http://modern-forestry.theeverbranch.com/dashboard?employee_view=1')
        ->assertOk()->assertDontSee('data-sidebar-key="administration"', false)
        ->assertDontSee('data-sidebar-child-key="users"', false)
        ->assertSee('data-sidebar-key="user-agreements"', false);
});
