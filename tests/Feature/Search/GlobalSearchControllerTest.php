<?php

use App\Models\MarketingImportRun;
use App\Models\MarketingProfile;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderLine;
use Illuminate\Support\Str;

test('global search is tenant scoped and returns mixed result types', function () {
    $tenant = Tenant::query()->create([
        'name' => 'Search Tenant',
        'slug' => 'search-tenant',
    ]);
    $otherTenant = Tenant::query()->create([
        'name' => 'Other Search Tenant',
        'slug' => 'other-search-tenant',
    ]);

    foreach ([$tenant, $otherTenant] as $index => $currentTenant) {
        TenantAccessProfile::query()->create([
            'tenant_id' => $currentTenant->id,
            'plan_key' => 'starter',
            'operating_mode' => 'direct',
            'source' => 'test-'.$index,
        ]);
    }

    $user = User::factory()->create(['role' => 'admin']);
    $user->tenants()->attach($tenant->id, ['role' => 'owner']);

    $customer = MarketingProfile::query()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Jordan',
        'last_name' => 'Lake',
        'email' => 'jordan@example.test',
    ]);

    MarketingProfile::query()->create([
        'tenant_id' => $otherTenant->id,
        'first_name' => 'Jordan',
        'last_name' => 'Leak',
        'email' => 'jordan.other@example.test',
    ]);

    Order::query()->create([
        'tenant_id' => $tenant->id,
        'order_number' => 'JORD-100',
        'order_label' => 'Jordan follow-up order',
        'status' => 'paid',
        'total_price' => 89.00,
        'ordered_at' => now()->subDay(),
    ]);

    MarketingImportRun::query()->create([
        'tenant_id' => $tenant->id,
        'type' => 'customer_csv',
        'status' => 'completed',
        'source_label' => 'Jordan import',
        'file_name' => 'jordan.csv',
        'started_at' => now()->subHour(),
        'finished_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('app.search', ['q' => 'Jordan']));

    $response->assertOk()
        ->assertJsonPath('query', 'Jordan');

    $results = collect($response->json('results'));

    expect($results->pluck('type')->all())->toContain('customer', 'order', 'import')
        ->and($results->pluck('title')->all())->toContain('Jordan Lake')
        ->and($results->pluck('title')->all())->not->toContain('Jordan Leak');

    $customerResult = $results->firstWhere('type', 'customer');
    expect(data_get($customerResult, 'meta.profile_id'))->toBe($customer->id);
});

test('global search returns navigation and action suggestions for empty queries', function () {
    $tenant = Tenant::query()->create([
        'name' => 'Suggestion Tenant',
        'slug' => 'suggestion-tenant',
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'starter',
        'operating_mode' => 'direct',
        'source' => 'test',
    ]);

    $user = User::factory()->create(['role' => 'marketing_manager']);
    $user->tenants()->attach($tenant->id, ['role' => 'owner']);

    $response = $this->actingAs($user)->getJson(route('app.search'));

    $response->assertOk();

    $results = collect($response->json('results'));

    expect($results->pluck('type')->all())->toContain('navigation', 'action');
});

test('global search fails closed for non marketing users on marketing entities while preserving scoped ops results', function () {
    $tenant = Tenant::query()->create([
        'name' => 'Ops Search Tenant',
        'slug' => 'ops-search-tenant',
    ]);

    TenantAccessProfile::query()->create([
        'tenant_id' => $tenant->id,
        'plan_key' => 'starter',
        'operating_mode' => 'direct',
        'source' => 'test',
    ]);

    MarketingProfile::query()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Morgan',
        'last_name' => 'Reed',
        'email' => 'morgan@example.test',
    ]);

    Order::query()->create([
        'tenant_id' => $tenant->id,
        'order_number' => 'OPS-100',
        'order_label' => 'Morgan order',
        'status' => 'reviewed',
        'total_price' => 44,
        'ordered_at' => now()->subDay(),
    ]);

    $user = User::factory()->create(['role' => 'manager']);
    $user->tenants()->attach($tenant->id, ['role' => 'owner']);

    $response = $this->actingAs($user)
        ->getJson(route('app.search', ['q' => 'Morgan']));

    $response->assertOk();

    $results = collect($response->json('results'));

    expect($results->pluck('type')->all())->toContain('order')
        ->and($results->pluck('type')->all())->not->toContain('customer', 'module');
});
test('shipping search pins the selected workspace and opens the exact authorized packing order', function () {
    $tenant = Tenant::query()->create(['name' => 'Candle studio', 'slug' => 'search-candle-studio']);
    $other = Tenant::query()->create(['name' => 'Another studio', 'slug' => 'another-workspace']);
    $user = User::factory()->create(['role' => 'member', 'is_active' => true]);
    $user->tenants()->attach($tenant->id, ['role' => 'manager', 'membership_active' => true]);
    $user->tenants()->attach($other->id, ['role' => 'member', 'membership_active' => true]);
    $own = Order::query()->create(['tenant_id' => $tenant->id, 'source' => 'shopify_retail', 'order_number' => '42713', 'shopify_order_id' => '100001', 'order_label' => 'Matched parcel']);
    Order::query()->create(['tenant_id' => $other->id, 'source' => 'shopify_retail', 'order_number' => '42713', 'shopify_order_id' => '100002', 'order_label' => 'Other studio parcel']);
    $this->actingAs($user)->withSession(['tenant_id' => $other->id]);
    $response = $this->getJson(route('app.search', ['tenant' => $tenant->slug, 'q' => '#42713']))->assertOk()
        ->assertJsonPath('audience.tenant_id', $tenant->id)->assertJsonPath('audience.user_id', $user->id);
    expect(collect($response->json('results'))->firstWhere('type', 'order'))->toMatchArray([
        'title' => 'Matched parcel', 'url' => route('operations-orders.show', ['source' => 'shopify', 'order' => $own->id, 'tenant' => $tenant->id]),
    ]);
    $response->assertDontSee('Other studio parcel');
    $this->getJson(route('app.search', ['tenant' => $tenant->slug]))->assertOk()->assertSee('Shipping orders')->assertDontSee('Matched parcel');
    $this->getJson(route('app.search', ['tenant' => $other->slug, 'q' => '#42713']))->assertOk()->assertDontSee('Other studio parcel');
    $user->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    $this->getJson(route('app.search', ['tenant' => $tenant->slug, 'q' => '#42713']))->assertForbidden()->assertJsonMissingPath('results');
});

test('authorized Website sales managers can open exact native physical orders and simulation stays private', function () {
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Website sales', 'slug' => 'search-website-sales']);
    $other = Tenant::create(['name' => 'Other workspace', 'slug' => 'search-other-website']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct',
        'source' => 'fixture', 'metadata' => ['workspace_focus' => 'website_sales']]);
    $grant = TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website',
        'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    $seller = User::factory()->create(['role' => 'member', 'is_active' => true]);
    $seller->tenants()->attach($tenant->id, ['role' => 'manager', 'membership_active' => true]);
    $site = TenantSite::create(['tenant_id' => $tenant->id, 'subdomain' => 'search-website-sales']);
    $otherSite = TenantSite::create(['tenant_id' => $other->id, 'subdomain' => 'search-other-website']);
    $make = function (TenantSite $site, string $number, string $source = 'staff_draft', string $type = 'physical') {
        $order = WebsiteOrder::create(['tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'number' => $number,
            'source' => $source, 'lookup_token' => Str::random(40), 'fulfillment_method' => 'ship']);
        WebsiteOrderLine::create(['tenant_id' => $site->tenant_id, 'website_order_id' => $order->id, 'product_type' => $type,
            'title' => 'Catalog item', 'quantity' => 1, 'unit_price_cents' => 700, 'line_total_cents' => 700, 'snapshot' => []]);

        return $order;
    };
    $record = $make($site, 'WEB-SALE-900');
    $make($site, 'SIM-900', 'pos_simulation');
    $make($site, 'DIGITAL-900', 'native', 'digital');
    $make($otherSite, 'FOREIGN-900');
    $search = fn ($q) => $this->getJson(route('app.search', ['tenant' => $tenant->id, 'q' => $q]))->assertOk();
    $this->actingAs($seller);
    foreach (['web-sale-900', '#'.$record->id] as $lookup) {
        $result = collect($search($lookup)->json('results'))->firstWhere('badge', 'Website order');
        expect($result)->toMatchArray(['title' => $record->number,
            'url' => route('operations-orders.show', ['source' => 'native', 'order' => $record->id, 'tenant' => $tenant->id])]);
        $this->get($result['url'])->assertOk()->assertSeeText($record->number);
    }
    foreach (['SIM-900', 'FOREIGN-900', 'DIGITAL-900'] as $hidden) {
        expect(collect($search($hidden)->json('results'))->where('badge', 'Website order'))->toBeEmpty();
    }
    $seller->tenants()->updateExistingPivot($tenant->id, ['role' => 'member']);
    $search($record->number)->assertJsonMissing(['badge' => 'Website order']);
    $seller->tenants()->updateExistingPivot($tenant->id, ['role' => 'manager']);
    $grant->delete();
    $search($record->number)->assertJsonMissing(['badge' => 'Website order']);
});
