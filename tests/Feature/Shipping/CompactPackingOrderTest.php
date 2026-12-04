<?php

use App\Models\CommerceExternalRecord;
use App\Models\CommerceSource;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteFulfillment;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderLine;
use App\Models\WebsiteShipment;
use App\Models\WebsiteShipmentEvent;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteLabelDocumentService;
use App\Services\ManagedWebsite\WebsiteLabelPdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->tenant = Tenant::create(['name' => 'Studio', 'slug' => 'compact-studio']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($this->actor)->withSession(['tenant_id' => $this->tenant->id]);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website',
        'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test']);
    config(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id],
        'managed_website.commerce_imports_enabled' => true, 'managed_website.commerce_imports_tenant_ids' => [$this->tenant->id]]);
    $this->path = fn ($source, $id) => route('operations-orders.show', ['source' => $source, 'order' => $id, 'tenant' => $this->tenant->id]);
});

function compactShopifyFixture($tenant): array
{
    $store = ShopifyStore::create(['tenant_id' => $tenant->id, 'store_key' => 'retail', 'shop_domain' => 'packing-fixture.myshopify.com',
        'access_token' => 'fixture-order-reads', 'installed_at' => now()]);
    $record = Order::create(['tenant_id' => $tenant->id, 'source' => 'shopify_retail', 'shopify_store_key' => 'retail',
        'shopify_order_id' => '9000000042713', 'shopify_name' => '#42713', 'ordered_at' => now()]);
    $record->lines()->create(['scent_name' => 'Production rollup', 'ordered_qty' => 2]);
    $names = ['Alpine Frost', '3 Wax Melts Bundle', 'Carolina Spring', 'Wax Melt Mystery Bundle'];
    $items = [];
    foreach ($names as $i => $name) {
        $items[] = ['id' => 100 + $i, 'title' => $name, 'variant_title' => ['8oz Cotton Wick', null, 'Wax Melt', '3 Wax Melts'][$i],
            'quantity' => 1, 'fulfillable_quantity' => 1, 'requires_shipping' => true,
            'properties' => $i === 1 ? [['name' => 'Scent 1', 'value' => 'Cozy Cabin'], ['name' => 'Scent 2', 'value' => 'Enchanted Forest'], ['name' => 'Scent 3', 'value' => 'River Birch']] : []];
    }
    $payload = ['id' => 9000000042713, 'name' => '#42713', 'line_items' => $items, 'financial_status' => 'paid',
        'fulfillment_status' => null, 'shipping_lines' => [['title' => 'Ground Advantage']], 'fulfillments' => []];

    return [$store, $record, $payload];
}

it('reads every purchased Shopify line by original store and order identity without changing a shipment', function () {
    [$store, $record, $payload] = compactShopifyFixture($this->tenant);
    Http::fake(['https://packing-fixture.myshopify.com/admin/api/*/orders/9000000042713.json*' => Http::response(['order' => $payload])]);
    $response = $this->get(($this->path)('shopify', $record->id))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $order = $response->viewData('order');
    expect(array_column($order['lines'], 'title'))->toBe(array_column($payload['line_items'], 'title'))
        ->and($order['lines'][1]['choices'])->toHaveCount(3)->and($order['lines'][3]['choices'])->toBe([])
        ->and($order['lines'][3]['remaining'])->toBe(1)->and($order['planning_lines'])->toHaveCount(1)
        ->and($order['shipping']['labels'])->toBe([])->and($order['source_url'])->toBe('https://packing-fixture.myshopify.com/admin/orders/9000000042713');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->hasHeader('X-Shopify-Access-Token', 'fixture-order-reads'));
    $this->assertDatabaseCount('website_shipments', 0);
});

it('reopens the verified Shopify order to print a hosted label without converting a tracking number to a document', function () {
    [, $record, $payload] = compactShopifyFixture($this->tenant);
    $payload['fulfillment_status'] = 'fulfilled';
    $payload['fulfillments'] = [['status' => 'success', 'tracking_number' => 'FIXTURE-TRACKING']];
    Http::fake(['packing-fixture.myshopify.com/*' => Http::response(['order' => $payload])]);

    foreach (range(1, 2) as $attempt) {
        $shipping = $this->get(($this->path)('shopify', $record->id))->assertOk()->viewData('order')['shipping'];
        expect($shipping['action']['url'])->toBe('https://packing-fixture.myshopify.com/admin/orders/9000000042713')
            ->and($shipping['labels'])->toBe([])->and($shipping['note'])->toContain('Print label')
            ->and($shipping['tracking'])->toBe('FIXTURE-TRACKING');
    }
    Http::assertSentCount(2);
    foreach (Http::recorded() as [$request]) {
        expect($request->method())->toBe('GET')->and($request->url())->toContain('/orders/9000000042713.json');
    }
    $this->assertDatabaseCount('website_shipments', 0);
});

it('distinguishes a stored source snapshot from current packing and refuses unmatched tenant or store evidence', function () {
    [$store, $record, $payload] = compactShopifyFixture($this->tenant);
    Http::fake(['*' => Http::response([], 403)]);
    $source = CommerceSource::create(['tenant_id' => $this->tenant->id, 'provider' => 'shopify',
        'external_account_id' => 'other-shop.myshopify.com', 'status' => 'ready_for_dry_run']);
    $retained = CommerceExternalRecord::create(['tenant_id' => $this->tenant->id, 'commerce_source_id' => $source->id, 'resource_type' => 'orders',
        'external_id' => '9000000042713', 'fingerprint' => str_repeat('a', 64), 'snapshot' => $payload, 'imported_at' => now()]);
    $path = ($this->path)('shopify', $record->id);
    expect($this->get($path)->assertOk()->viewData('order')['lines'])->toBe([]);
    $source->update(['external_account_id' => $store->shop_domain]);
    $stored = $this->get($path)->assertOk()->viewData('order');
    expect($stored['lines'])->toHaveCount(4)->and($stored['lines'][0]['remaining'])->toBeNull()
        ->and($stored['status'])->toContain('unavailable')->and($stored['lines_note'])->toContain('Retained Shopify snapshot');
    $connection = [
        'nodes' => [['id' => 'gid://shopify/LineItem/100', 'title' => 'Source wax melt', 'variantTitle' => 'Melt', 'quantity' => 1,
            'requiresShipping' => true, 'customAttributes' => [['key' => 'Scent 1', 'value' => 'Cedar']]]],
        'pageInfo' => ['hasNextPage' => false, 'hasPreviousPage' => false],
    ];
    $graphOrder = ['id' => 'gid://shopify/Order/9000000042713', 'lineItems' => $connection];
    $retained->update(['snapshot' => $graphOrder]);
    $graphLines = $this->get($path)->assertOk()->viewData('order')['lines'];
    expect($graphLines)->toHaveCount(1)->and($graphLines[0]['choices'])->toBe([['name' => 'Scent 1', 'value' => 'Cedar']])
        ->and($graphLines[0]['remaining'])->toBeNull()->and($graphLines[0]['variant'])->toBe('Melt');
    $graphOrder['lineItems']['pageInfo']['hasNextPage'] = true;
    $retained->update(['snapshot' => $graphOrder]);
    expect($this->get($path)->assertOk()->viewData('order')['lines'])->toBe([]);
    $other = Tenant::create(['name' => 'Other', 'slug' => 'other-compact']);
    $record->update(['tenant_id' => $other->id]);
    $this->get($path)->assertNotFound();
});

it('offers only the existing purchased label and keeps freight and unresolved postage in their original workflows', function () {
    $site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->actor);
    $record = WebsiteOrder::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $site->id, 'source' => 'native',
        'number' => 'WEB-01', 'lookup_token' => Str::random(48), 'payment_status' => 'paid', 'fulfillment_method' => 'ship',
        'fulfillment_status' => 'unfulfilled', 'total_cents' => 2500, 'currency' => 'usd']);
    WebsiteOrderLine::create(['website_order_id' => $record->id, 'tenant_id' => $this->tenant->id, 'product_type' => 'physical',
        'title' => 'Native original item', 'quantity' => 1, 'unit_price_cents' => 2500, 'line_total_cents' => 2500, 'snapshot' => []]);
    $fulfillment = WebsiteFulfillment::create(['tenant_id' => $this->tenant->id, 'website_order_id' => $record->id, 'method' => 'ship', 'status' => 'pending']);
    $shipment = WebsiteShipment::create(['tenant_id' => $this->tenant->id, 'website_order_id' => $record->id, 'website_fulfillment_id' => $fulfillment->id,
        'provider' => 'easypost', 'provider_shipment_id' => 'shp_fixture', 'status' => 'label_purchased', 'carrier' => 'USPS',
        'tracking_number' => 'TEST-TRACKING', 'parcel' => ['_native' => ['version' => 1, 'buy_state' => 'purchased']]]);
    $path = ($this->path)('native', $record->id);
    $shipping = $this->get($path)->assertOk()->viewData('order')['shipping'];
    expect($shipping['labels'])->toHaveCount(1)->and($shipping['labels'][0]['url'])->toBe(route('managed-website.labels.show', ['shipment' => $shipment->id, 'tenant' => $this->tenant->slug]))
        ->and($shipping['test_url'])->toContain('/printing/test.pdf');
    Storage::fake('local');
    $original = 'https://easypost-files.s3.us-west-2.amazonaws.com/files/postage_label/20261015/compact-fixture.png';
    WebsiteShipmentEvent::create(['tenant_id' => $this->tenant->id, 'website_shipment_id' => $shipment->id,
        'provider_event_id' => 'snapshot-compact', 'event_type' => 'provider_snapshot', 'occurred_at' => now(),
        'payload' => ['shipment' => ['id' => 'shp_fixture', 'postage_label' => ['id' => 'pl_fixture', 'label_url' => $original,
            'label_file_type' => 'image/png', 'label_size' => '4x6', 'label_resolution' => 200]]]]);
    Http::fake([$original => Http::response(app(WebsiteLabelPdf::class)->testPng(), 200, ['Content-Type' => 'image/png'])]);
    app(WebsiteLabelDocumentService::class)->prepare($shipment);
    $readyPage = $this->get($path)->assertOk()->assertSeeText('Reprint original 4 × 6 label');
    $ready = $readyPage->viewData('order')['shipping']['labels'];
    $readyPage->assertSee($ready[0]['url']);
    expect($ready[0]['url'])->toContain('/label.pdf', 'layout=thermal_4x6');
    $this->get($ready[0]['url'])->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($this->get($path)->assertOk()->viewData('order')['shipping']['labels'])->toBe($ready);
    $shipment->update(['status' => 'purchase_unknown', 'parcel' => ['_native' => ['version' => 1, 'buy_state' => 'unknown']]]);
    $unknown = $this->get($path)->assertOk()->viewData('order')['shipping'];
    expect($unknown['labels'])->toBe([])->and($unknown['action']['label'])->toBe('Review existing shipment');
    $record->update(['shipping_rate_snapshot' => ['shipping_mode' => 'ltl']]);
    $freight = $this->get($path)->assertOk()->viewData('order')['shipping'];
    expect($freight['mode'])->toBe('freight')->and($freight['labels'])->toBe([]);
    $record->update(['source' => 'pos_simulation']);
    $this->get($path)->assertNotFound();
    $this->assertDatabaseCount('website_shipments', 1);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === $original);
});

it('allows a null-owner reference only after the viewer’s unique Shopify store proves the exact order and suppresses all local metadata', function () {
    [$store, $record, $payload] = compactShopifyFixture($this->tenant);
    $record->update(['tenant_id' => null, 'shopify_store_key' => null, 'shopify_store' => null, 'shopify_name' => 'Private local alias']);
    $payload['line_items'][1]['properties'] = ['Scent 1' => 'Cozy Cabin', 'Scent 2' => 'Enchanted Forest', 'Scent 3' => 'River Birch', '_internal' => 'private'];
    $payload['line_items'][2]['customAttributes'] = [['key' => 'Wick', 'value' => 'Cotton']];
    unset($payload['line_items'][2]['properties']);
    Http::fake(['*/orders/9000000042713.json*' => Http::sequence()->push(['order' => ['id' => 850]])->push(['order' => $payload])]);
    $path = ($this->path)('shopify', $record->id);
    $this->get($path)->assertNotFound();
    $result = $this->get($path)->assertOk()->assertDontSee('Private local alias')->assertDontSee('Production rollup')->viewData('order');
    expect($result['planning_lines'])->toBe([])->and($result['number'])->toBe('#42713')
        ->and($result['date'])->toBeNull()->and(array_column($result['lines'][1]['choices'], 'value'))->toBe(['Cozy Cabin', 'Enchanted Forest', 'River Birch'])
        ->and($result['lines'][2]['choices'])->toBe([['name' => 'Wick', 'value' => 'Cotton']])->and($result['lines'][3]['choices'])->toBe([]);
});

it('returns a 4 by 6 calibration page for active shipping managers without a native Website entitlement', function () {
    TenantModuleEntitlement::where('tenant_id', $this->tenant->id)->delete();
    $path = route('operations-orders.print-test', ['tenant' => $this->tenant->id]);
    $pdf = $this->get($path)->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF')->toContain('/MediaBox [0 0 288 432]');
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'pouring']);
    $this->get($path)->assertForbidden();
    Http::assertNothingSent();
    $this->assertDatabaseCount('website_shipments', 0);
});

it('scopes the shipping queue to eligible workspaces and retains an explicit workspace on Livewire updates', function () {
    $second = Tenant::create(['name' => 'Second workspace', 'slug' => 'second-packing-workspace']);
    $outsider = Tenant::create(['name' => 'Outside workspace', 'slug' => 'outside-packing-workspace']);
    $this->actor->tenants()->attach($second->id, ['role' => 'manager', 'membership_active' => true]);
    foreach ([$this->tenant->id => 'OWN-910', $second->id => 'TWO-911', $outsider->id => 'FOREIGN-912'] as $id => $number) {
        Order::factory()->create(['tenant_id' => $id, 'order_number' => $number]);
    }
    Order::factory()->create(['tenant_id' => null, 'order_number' => 'UNOWNED-913']);
    session()->forget('tenant_id');
    \Livewire\Livewire::test(\App\Livewire\Shipping\Orders::class)->assertSee('OWN-910')->assertSee('TWO-911')
        ->assertDontSee('FOREIGN-912')->assertDontSee('UNOWNED-913');
    $page = \Livewire\Livewire::withQueryParams(['tenant' => $second->slug])->test(\App\Livewire\Shipping\Orders::class)
        ->assertSee('TWO-911')->assertDontSee('OWN-910')->assertDontSee('FOREIGN-912');
    $page->call('setViewMode', 'list')->assertSee('TWO-911')->assertDontSee('OWN-910');
    session()->put('tenant_id', $this->tenant->id);
    $page->set('search', 'TWO-')->assertDontSee('TWO-911')->assertDontSee('OWN-910');
    session()->put('tenant_id', $second->id);
    $this->actor->tenants()->updateExistingPivot($second->id, ['membership_active' => false]);
    $page->set('search', '911')->assertDontSee('TWO-911');
    session()->put('tenant_id', $this->tenant->id);
    \Livewire\Livewire::withQueryParams([])->test(\App\Livewire\Shipping\Orders::class)->assertSee('OWN-910')->assertDontSee('TWO-911');
});
