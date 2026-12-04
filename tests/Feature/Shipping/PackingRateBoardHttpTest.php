<?php

use App\Models\IntegrationConnection;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Services\Shipping\PackingRateComparison;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->studio = Tenant::create(['name' => 'Packing rate studio', 'slug' => 'packing-rate-studio']);
    $this->operator = User::factory()->tenantAdmin()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $this->operator->tenants()->attach($this->studio->id, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($this->operator)->withSession(['tenant_id' => $this->studio->id]);
    TenantModuleEntitlement::create(['tenant_id' => $this->studio->id, 'module_key' => 'managed_website',
        'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test']);
    $this->makeOrder = function (Tenant $tenant, string $productType = 'physical') {
        $site = TenantSite::firstOrCreate(['tenant_id' => $tenant->id], ['subdomain' => $tenant->slug, 'status' => 'draft']);
        $order = WebsiteOrder::create(['tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'source' => 'native',
            'number' => 'HTTP-'.Str::random(10), 'lookup_token' => Str::random(48), 'payment_status' => 'paid',
            'fulfillment_method' => 'ship', 'fulfillment_status' => 'unfulfilled', 'total_cents' => 2300, 'currency' => 'usd']);
        $order->lines()->create(['tenant_id' => $tenant->id, 'product_type' => $productType,
            'title' => 'Packing fixture item', 'quantity' => 1, 'unit_price_cents' => 2300, 'line_total_cents' => 2300, 'snapshot' => []]);

        return $order;
    };
    $this->packedOrder = ($this->makeOrder)($this->studio);
    $this->orderUrl = fn (string $route = 'show', ?WebsiteOrder $order = null) => route('operations-orders.'.$route, ['source' => 'native', 'order' => ($order ?? $this->packedOrder)->id, 'tenant' => $this->studio->id]);
    $this->parcel = ['from_zip' => '01001', 'to_zip' => '30303', 'length' => '8.50', 'width' => '6', 'height' => '4', 'weight_lb' => '1.625', 'ship_date' => today()->toDateString(), 'delivery_type' => 'residential'];
    $this->sendRates = fn (array $input) => $this->from(($this->orderUrl)())->post(($this->orderUrl)('rates'), $input + $this->parcel);
});

it('renders an authorized parcel form and an actionable link to its own workspace setup', function () {
    $setupUrl = route('workspace-settings.easypost', ['tenant' => $this->studio->slug]);
    $page = $this->get(($this->orderUrl)())->assertOk();
    $page->assertSee('Compare postage')->assertSee(($this->orderUrl)('rates'))
        ->assertSee('Open account setup')->assertSee($setupUrl);
    expect($page->viewData('rateBoard')['easy_ready'])->toBeFalse();
    $this->get($setupUrl)->assertOk()->assertSee('EasyPost shipping account')->assertSee($this->studio->name);
    Http::assertNothingSent();
});

it('keeps independent manual source quotes, replaces a refreshed source and renders prices and parcel inputs', function () {
    $path = ($this->orderUrl)();
    $capture = fn ($provider, $rates) => ($this->sendRates)(compact('provider', 'rates'))->assertSessionDoesntHaveErrors()->assertRedirect($path.'#postage');
    $capture('shopify', [['service' => 'Shopify ground fixture', 'postage' => '7.03'], ['service' => 'Shopify priority fixture', 'postage' => '12.93']]);
    $capture('pirate_ship', [['service' => 'Pirate ground fixture', 'postage' => '6.50', 'fees' => '1.50']]);
    $page = $this->get($path)->assertOk()->assertSeeText('Shopify ground fixture')->assertSeeText('Pirate ground fixture')
        ->assertSeeText('$7.03')->assertSeeText('$8.00')->assertSeeText('Includes $1.50 in fees')->assertSee('value="01001"', false)
        ->assertSee('value="1.625"', false);
    expect($page->viewData('rateBoard')['sources'])->toBe(['easypost' => 'unquoted', 'shopify' => 'ready', 'pirate_ship' => 'ready']);
    $capture('shopify', [['service' => 'Refreshed ground fixture', 'postage' => '9.10']]);
    $this->get($path)->assertOk()->assertSeeText('Refreshed ground fixture')->assertDontSeeText('Shopify priority fixture')
        ->assertDontSeeText('Shopify ground fixture')->assertSeeInOrder(['Pirate ground fixture', 'Refreshed ground fixture']);
    Http::assertNothingSent();
    $this->assertDatabaseCount('website_shipments', 0);
});

it('opens the named postage validation errors and preserves editable inputs without replacing quotes', function () {
    ($this->sendRates)(['provider' => 'shopify', 'rates' => [['service' => 'Kept ground quote', 'postage' => '7.00']]])->assertSessionDoesntHaveErrors();
    $invalid = ['provider' => 'pirate_ship', 'to_zip' => '999', 'rates' => [['service' => 'Repair this quote', 'postage' => '4.01', 'fees' => '-1']]];
    ($this->sendRates)($invalid)->assertRedirect(($this->orderUrl)().'#postage')
        ->assertSessionHasErrors(['to_zip', 'rates.0.fees'], null, 'postage')->assertSessionHas('errors', fn ($errors) => $errors->getBag('default')->isEmpty());
    $page = $this->get(($this->orderUrl)())->assertOk()->assertSee('role="alert"', false)
        ->assertSee('value="Repair this quote"', false)->assertSee('value="999"', false)->assertSeeText('Kept ground quote');
    $dom = new DOMDocument;
    @$dom->loadHTML($page->getContent());
    expect($dom->getElementById('postage')->hasAttribute('open'))->toBeTrue();
    Http::assertNothingSent();
});

it('renders a partial EasyPost result using only this tenant’s account and an explicitly requested rate', function () {
    IntegrationConnection::create(['tenant_id' => $this->studio->id, 'provider' => 'easypost', 'external_account_id' => 'fixture-account',
        'status' => 'connected', 'access_token' => 'fixture_rate_board_owner', 'metadata' => ['native_shipping' => ['mode' => 'production']]]);
    Http::fake(['https://api.easypost.com/beta/rates' => ['rates' => [['object' => 'Rate', 'mode' => 'production',
        'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'currency' => 'USD', 'rate' => '8.12', 'delivery_days' => 3]],
        'messages' => [['carrier' => 'Other', 'message' => 'Carrier unavailable']]]]);
    $this->get(($this->orderUrl)())->assertOk()->assertDontSeeText('Open account setup');
    Http::assertNothingSent();
    ($this->sendRates)(['provider' => 'easypost'])->assertSessionDoesntHaveErrors()->assertRedirect(($this->orderUrl)().'#postage');
    $this->get(($this->orderUrl)())->assertOk()->assertSeeText('Some services available')->assertSeeText('USPS Ground Advantage')
        ->assertSeeText('$8.12')->assertSeeText('Est. 3 days')->assertDontSee('fixture_rate_board_owner');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.easypost.com/beta/rates'
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('fixture_rate_board_owner:')));
    $this->assertDatabaseCount('website_shipments', 0);
});

it('refuses foreign records and revoked shipping membership on both the form and the POST route', function () {
    $other = Tenant::create(['name' => 'Other studio', 'slug' => 'other-board-studio']);
    $foreignOrder = ($this->makeOrder)($other);
    $input = $this->parcel + ['provider' => 'easypost'];
    $this->get(($this->orderUrl)('show', $foreignOrder))->assertNotFound();
    $this->post(($this->orderUrl)('rates', $foreignOrder), $input)->assertNotFound();
    $this->operator->tenants()->updateExistingPivot($this->studio->id, ['role' => 'pouring']);
    $this->get(($this->orderUrl)())->assertForbidden();
    $this->post(($this->orderUrl)('rates'), $input)->assertForbidden();
    expect(app(PackingRateComparison::class)->board($this->studio, 'native:'.$this->packedOrder->id)['parcel'])->toBeNull();
    Http::assertNothingSent();
});

it('keeps freight, pickup and nonphysical orders out of the parcel quote route', function (string $kind) {
    if ($kind === 'freight') {
        $this->packedOrder->update(['service_request' => ['freight' => ['status' => 'requested']]]);
    } elseif ($kind === 'pickup') {
        $this->packedOrder->update(['fulfillment_method' => 'pickup']);
    } else {
        $this->packedOrder->lines()->update(['product_type' => 'digital']);
    }
    $this->get(($this->orderUrl)())->assertOk()->assertDontSee('id="postage"', false);
    ($this->sendRates)(['provider' => 'easypost'])->assertUnprocessable();
    expect(app(PackingRateComparison::class)->board($this->studio, 'native:'.$this->packedOrder->id)['parcel'])->toBeNull();
    Http::assertNothingSent();
})->with(['freight', 'pickup', 'digital']);

it('renders malformed inputs safely and keeps validation feedback attached to its original order', function () {
    $another = ($this->makeOrder)($this->studio);
    $invalid = ['provider' => 'pirate_ship', 'from_zip' => ['malformed'], 'rates' => 'malformed'];
    ($this->sendRates)($invalid)->assertRedirect(($this->orderUrl)().'#postage')
        ->assertSessionHasErrors(['from_zip', 'rates'], null, 'postage')->assertSessionMissing('_old_input');
    $this->get(($this->orderUrl)())->assertOk()->assertSee('role="alert"', false)->assertDontSee('value="malformed"', false);
    $invalid = ['provider' => 'shopify', 'to_zip' => '999', 'rates' => [['service' => 'Private entered fixture rate', 'postage' => '3.03']]];
    ($this->sendRates)($invalid)->assertSessionHasErrors(['to_zip'], null, 'postage');
    $otherPage = $this->get(($this->orderUrl)('show', $another))->assertOk()
        ->assertDontSee('Private entered fixture rate')->assertDontSee('role="alert"', false);
    $dom = new DOMDocument;
    @$dom->loadHTML($otherPage->getContent());
    expect($dom->getElementById('postage')->hasAttribute('open'))->toBeFalse();
    Http::assertNothingSent();
});

it('accepts a Shopify standard-shipping order and keeps locally entered prices off Shopify', function () {
    ShopifyStore::create(['tenant_id' => $this->studio->id, 'store_key' => 'retail', 'shop_domain' => 'rate-board-fixture.myshopify.com',
        'access_token' => 'shopify-read-only-fixture', 'installed_at' => now()]);
    $record = Order::factory()->create(['tenant_id' => $this->studio->id, 'source' => 'shopify_retail', 'shopify_store_key' => 'retail',
        'shopify_order_id' => 920011, 'order_number' => '#4100']);
    $order = ['id' => 920011, 'name' => '#4100', 'financial_status' => 'paid', 'fulfillment_status' => null,
        'shipping_lines' => [['title' => 'Standard Shipping']], 'fulfillments' => [],
        'line_items' => [['id' => 123, 'title' => 'Shipping fixture item', 'variant_title' => null, 'quantity' => 1, 'fulfillable_quantity' => 1, 'requires_shipping' => true]]];
    Http::fake(['https://rate-board-fixture.myshopify.com/admin/api/*/orders/920011.json*' => Http::response(['order' => $order])]);
    $params = ['source' => 'shopify', 'order' => $record->id, 'tenant' => $this->studio->id];
    $show = route('operations-orders.show', $params);
    $this->get($show)->assertOk()->assertSee('id="postage"', false);
    $this->post(route('operations-orders.rates', $params), $this->parcel + ['provider' => 'shopify',
        'rates' => [['service' => 'Entered Shopify fixture', 'postage' => '6.75']]])->assertRedirect($show.'#postage');
    $this->get($show)->assertOk()->assertSeeText('Entered Shopify fixture')->assertSeeText('$6.75')
        ->assertSeeText('Provider estimate entered by staff');
    foreach (Http::recorded() as [$request]) {
        expect($request->method())->toBe('GET')->and($request->url())->toContain('/orders/920011.json');
    }
    $this->assertDatabaseCount('website_shipments', 0);
});

it('shows the lowest quote and all tied sources per delivery service inside the shipping card', function () {
    ($this->sendRates)(['provider' => 'pirate_ship', 'rates' => [
        ['service' => 'USPS Ground Advantage Cubic', 'postage' => '6.60'],
        ['service' => 'USPS Priority Mail', 'postage' => '8.20', 'fees' => '0.30'],
    ]])->assertSessionDoesntHaveErrors();
    ($this->sendRates)(['provider' => 'shopify', 'rates' => [
        ['service' => 'USPS Ground Advantage', 'postage' => '7.16'],
        ['service' => 'USPS Priority Mail Cubic', 'postage' => '8.50'],
        ['service' => 'UPS Ground', 'postage' => '9.97'],
    ]])->assertSessionDoesntHaveErrors();
    $page = $this->get(($this->orderUrl)())->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($page->getContent());
    $xpath = new DOMXPath($dom);
    $groups = $xpath->query('//aside//section[@aria-labelledby="rate-winners-title"]//li[@data-winning-group]');
    $titles = [];
    foreach ($groups as $group) {
        $label = $xpath->query('./span[@class="winner-service"]', $group)->item(0)->textContent;
        $titles[$label] = [
            'price' => trim($xpath->query('./strong', $group)->item(0)->textContent),
            'source' => trim($xpath->query('./span[@class="winner-source"]', $group)->item(0)->textContent),
        ];
    }
    expect($titles)->toHaveCount(3)
        ->and($titles['USPS Ground Advantage'])->toBe(['price' => '$6.60', 'source' => 'Pirate Ship'])
        ->and($titles['USPS Priority Mail']['price'])->toBe('$8.50')
        ->and($titles['USPS Priority Mail']['source'])->toContain('Shopify', 'Pirate Ship', 'Tied')
        ->and($titles['UPS Ground'])->toBe(['price' => '$9.97', 'source' => 'Shopify · Only source'])
        ->and($xpath->query('//details//li[@data-winning-group]')->length)->toBe(0)
        ->and($xpath->query('//details[@id="postage"]//li[@data-service-group]')->length)->toBe(5);
    $action = $xpath->query('//aside//a[contains(@class,"button")]')->item(0);
    expect($action->getAttribute('href'))->toBe(route('managed-website.orders.show', ['order' => $this->packedOrder->id, 'tenant' => $this->studio->slug]));
    $this->assertDatabaseCount('website_shipments', 0);
    Http::assertNothingSent();
});

it('keeps a recorded comparison dated and starts the next live rate request with today’s ship date', function () {
    $rows = [
        ['provider' => 'shopify', 'service' => 'USPS Priority Mail', 'total_cents' => 875, 'fees_cents' => null],
        ['provider' => 'pirate_ship', 'service' => 'USPS Priority Mail Cubic', 'total_cents' => 820, 'fees_cents' => null],
    ];
    $data = $this->get(($this->orderUrl)())->assertOk()->viewData('order');
    $result = $this->view('operations-orders.show', ['order' => $data, 'rateBoard' => [
        'recorded' => true, 'recorded_at' => '2025-01-03T12:00:00Z', 'service_groups' => \App\Services\Shipping\PackingRateGroups::forRows($rows),
        'parcel' => ['length' => 8, 'width' => 6, 'height' => 4, 'weight_lb' => 1, 'ship_date' => '2025-01-03'],
        'rows' => $rows, 'sources' => ['shopify' => 'ready', 'pirate_ship' => 'ready'], 'easy_ready' => false,
        'submit_url' => ($this->orderUrl)('rates'),
    ]]);
    $result->assertSeeText('Lowest recorded prices by service')->assertSeeText('Recorded Jan 3, 2025')
        ->assertSeeText('Pirate Ship')->assertSeeText('$8.20')->assertSee('value="'.today()->toDateString().'"', false)
        ->assertDontSee('value="2025-01-03"', false);
    Http::assertNothingSent();
});

it('keeps three service winners visible and puts remaining service winners behind one disclosure', function () {
    $services = ['USPS Ground Advantage', 'USPS Priority Mail', 'UPS Ground', 'FedEx Ground', 'UPS Ground Saver', 'USPS Priority Mail Express'];
    ($this->sendRates)(['provider' => 'shopify', 'rates' => collect($services)->map(fn ($name, $i) => ['service' => $name, 'postage' => (string) (7 + $i)])->all()])->assertSessionDoesntHaveErrors();
    $page = $this->get(($this->orderUrl)())->assertOk()->assertSeeText('3 more services');
    $dom = new DOMDocument;
    @$dom->loadHTML($page->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//aside//ul[@data-winner-list="primary"]/li')->length)->toBe(3)
        ->and($xpath->query('//aside//details[@class="more-winners" and not(@open) and not(@hidden)]/ul/li')->length)->toBe(3)
        ->and($xpath->query('//aside//ul[@data-winner-list="primary"]/li[1]/*[@class="winner-service"]')->item(0)->textContent)->toBe('USPS Ground Advantage');
    Http::assertNothingSent();
});
