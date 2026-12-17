<?php

use App\Jobs\ProcessWebsiteShippingEvent;
use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Models\WebsitePayment;
use App\Models\WebsiteShipment;
use App\Models\WebsiteShipmentEvent;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\ManagedWebsite\WebsiteShipmentLifecycleService;
use App\Services\ManagedWebsite\WebsiteShippingPlanService;
use App\Services\ManagedWebsite\WebsiteShippingSetupService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WebsiteEasyPostFixture;

beforeEach(function (): void {
    $this->withoutVite();
    $this->tenant = Tenant::query()->create(['name' => 'Parcel pilot', 'slug' => 'parcel-pilot']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.publishing_enabled' => true, 'managed_website.commerce_enabled' => true,
        'managed_website.commerce_shipping_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id], 'managed_website.commerce_shipping_tenant_ids' => [$this->tenant->id]]);
    $this->site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->actor);
    $this->connection = IntegrationConnection::query()->create(['tenant_id' => $this->tenant->id, 'provider' => 'easypost', 'external_account_id' => 'native:'.Str::uuid(),
        'status' => IntegrationConnection::STATUS_CONNECTED, 'access_token' => 'EZTK_fixture', 'external_account_secret' => 'carrier-secret']);
    $setup = app(WebsiteShippingSetupService::class);
    $setup->savePolicy($this->site, ['mode' => 'test', 'services' => ['USPS:GroundAdvantage']], $this->actor);
    $setup->saveLocation($this->site, ['name' => 'Warehouse', 'street1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'is_default' => true], $this->actor);
    $setup->savePackage($this->site, ['name' => 'Parcel', 'length_inches' => 12, 'width_inches' => 10, 'height_inches' => 6, 'weight_ounces' => 3,
        'inner_length_inches' => 10, 'inner_width_inches' => 8, 'inner_height_inches' => 4, 'max_items' => 4, 'max_weight_ounces' => 64, 'is_default' => true], $this->actor);
    $commerce = app(WebsiteCommerceService::class);
    $this->shipping = app(WebsiteCommerceShippingService::class);
    $this->lifecycle = app(WebsiteShipmentLifecycleService::class);
    $product = $commerce->saveProduct($this->site, ['title' => 'Notebook', 'product_type' => 'physical', 'status' => 'active', 'price' => '20.00', 'shipping_weight_ounces' => 12,
        'shipping_length_inches' => 3, 'shipping_width_inches' => 2, 'shipping_height_inches' => 1, 'is_available' => true]);
    $cart = $commerce->addToCart($commerce->cartFor($this->site, null), $product->variants->first(), 1);
    $this->remote = [];
    $this->buyCalls = $this->refundCalls = $this->replacementCalls = 0;
    $this->losePurchase = $this->unreachedPurchase = $this->loseRefund = false;
    $this->postageAlreadyExists = false;
    $this->eventAccount = 'user_parcel';
    $this->eventOverride = $this->trackerOverride = [];
    $this->interleaveRefund = null;
    $this->eventUnavailable = false;
    $this->buyRefundState = null;
    $this->failPreflight = false;
    $this->interleavePreflight = null;
    $this->override = [];
    $this->purchasedAddress = [];
    $this->standardizedAddress = ['street1' => '10 DR MARKET CENTER ST', 'zip' => '78702-4603', 'verifications' => ['delivery' => ['success' => true]]];
    $this->baseTransactionLevel = DB::transactionLevel();
    Http::preventStrayRequests();
    Http::fake(['https://api.easypost.com/*' => function ($request) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v2/shipments' && empty($request['shipment']['reference'])) {
            $this->quotedAddress = ['id' => 'adr_123'] + $request['shipment']['to_address'];

            return Http::response(['id' => 'shp_parcel', 'mode' => 'test', 'to_address' => $this->quotedAddress,
                'rates' => [['id' => 'rate_parcel', 'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '5.25', 'currency' => 'USD']]]);
        }
        if ($path === '/v2/shipments') {
            $this->replacementCalls++;
            if ($this->loseReplacement ?? false) {
                throw new ConnectionException('Replacement rate response lost');
            }
            $data = ['id' => 'shp_replacement', 'object' => 'Shipment', 'mode' => 'test', 'from_address' => $request['shipment']['from_address'], 'to_address' => ['id' => 'adr_456'] + $request['shipment']['to_address'],
                'parcel' => $request['shipment']['parcel'], 'postage_label' => null, 'rates' => [['id' => 'rate_replacement', 'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '6.25', 'currency' => 'USD', 'mode' => 'test', 'shipment_id' => 'shp_replacement']]];

            return Http::response($this->remote['shp_replacement'] = $data);
        }
        if (str_starts_with($path, '/v2/events/')) {
            if ($this->eventUnavailable) {
                return Http::response(['error' => ['code' => 'TEMPORARY']], 503);
            }

            return Http::response(array_replace_recursive(['id' => basename($path), 'object' => 'Event', 'description' => 'tracker.updated',
                'mode' => 'test', 'user_id' => $this->eventAccount, 'result' => $this->remote['shp_parcel']['tracker']], $this->eventOverride));
        }
        if (str_starts_with($path, '/v2/trackers/')) {
            return Http::response(array_replace($this->remote[str_replace('trk_', '', basename($path))]['tracker'], $this->trackerOverride));
        }
        $id = explode('/', $path)[3];
        $shipment = WebsiteShipment::query()->where('provider_shipment_id', $id)->firstOrFail();
        if (str_ends_with($path, '/buy')) {
            expect(DB::transactionLevel())->toBe($this->baseTransactionLevel);
            expect(data_get($shipment->parcel, '_native.buy_state'))->toBe('purchasing');
            $this->buyCalls++;
            if ($this->unreachedPurchase) {
                throw new ConnectionException('Fixture request did not reach carrier');
            }
            $data = WebsiteEasyPostFixture::shipment($shipment, true);
            $data['to_address'] = $this->purchasedAddress + ($this->remote[$id]['to_address'] ?? $this->quotedAddress);
            $data['refund_status'] = $this->buyRefundState;
            $data['tracker'] = ['id' => 'trk_'.$id, 'object' => 'Tracker', 'mode' => 'test', 'shipment_id' => $id, 'tracking_code' => 'TEST9400', 'carrier' => 'USPS',
                'status' => 'pre_transit', 'updated_at' => now()->toIso8601String(), 'public_url' => 'https://track.easypost.com/fixture'];
            $this->remote[$id] = $data;
            if ($this->postageAlreadyExists) {
                return Http::response(['error' => ['code' => 'SHIPMENT.POSTAGE.EXISTS']], 422);
            }
            if ($this->losePurchase) {
                throw new ConnectionException('Fixture response lost after purchase');
            }

            return Http::response($data);
        }
        if (str_ends_with($path, '/refund')) {
            $this->refundCalls++;
            $this->remote[$id]['refund_status'] = 'submitted';
            if ($callback = $this->interleaveRefund) {
                $this->interleaveRefund = null;
                $callback();
            }
            if ($this->loseRefund) {
                throw new ConnectionException('Fixture refund response lost');
            }

            return Http::response($this->remote[$id]);
        }

        if ($this->failPreflight) {
            throw new ConnectionException('Fixture preliminary GET unavailable');
        }
        if ($callback = $this->interleavePreflight) {
            $this->interleavePreflight = null;
            $callback();
        }

        $current = $this->remote[$id] ?? (['to_address' => $this->quotedAddress] + WebsiteEasyPostFixture::shipment($shipment));

        return Http::response(array_replace_recursive($current, $this->override));
    }]);
    $destination = ['name' => 'Buyer', 'street1' => '10 Market Center St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78702', 'country' => 'US'];
    $this->quote = $this->shipping->quote($cart, $destination)[0];
    // Established, verified native payment is the shipping boundary. Payment
    // collection and inventory commitment have their own integration suite.
    $this->order = WebsiteOrder::query()->create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id, 'number' => 'WEB-TEST0001', 'lookup_token' => Str::random(56),
        'source' => 'native', 'currency' => 'usd', 'payment_status' => 'paid', 'fulfillment_status' => 'unfulfilled', 'fulfillment_method' => 'ship', 'order_status' => 'open',
        'subtotal_cents' => 2000, 'shipping_cents' => 525, 'total_cents' => 2525, 'customer_snapshot' => ['name' => 'Buyer', 'email' => 'buyer@example.test'],
        'shipping_address' => $destination, 'shipping_rate_snapshot' => app(WebsiteShippingPlanService::class)->orderSnapshot($this->quote, 525)]);
    $this->order->lines()->create(['tenant_id' => $this->tenant->id, 'website_product_variant_id' => $product->variants->first()->id, 'title' => 'Notebook', 'product_type' => 'physical', 'quantity' => 1, 'unit_price_cents' => 2000, 'line_total_cents' => 2000, 'snapshot' => []]);
    WebsitePayment::query()->create(['tenant_id' => $this->tenant->id, 'website_order_id' => $this->order->id, 'provider' => 'stripe', 'status' => 'paid', 'amount_cents' => 2525, 'currency' => 'usd', 'metadata' => ['checkout_version' => 1, 'paid_confirmed' => true, 'inventory_committed' => true]]);
    $this->purchase = fn () => $this->shipping->purchaseLabel($this->order, $this->quote, $this->actor);
    $this->advance = function (string $status) {
        $this->travel(10)->seconds();
        $this->remote['shp_parcel']['tracker']['updated_at'] = now()->toIso8601String();
        $this->remote['shp_parcel']['tracker']['status'] = $status;

        return $this->lifecycle->reconcile(WebsiteShipment::query()->where('provider_shipment_id', 'shp_parcel')->firstOrFail());
    };
});

test('a durable postage attempt recovers its label without buying again or fulfilling the order', function (): void {
    $shipment = ($this->purchase)();
    expect(($this->purchase)()->id)->toBe($shipment->id)->and($this->buyCalls)->toBe(1)->and($this->order->fresh()->fulfillment_status)->toBe('unfulfilled')->and($shipment->label_url)->toBeNull();
    expect(data_get($this->lifecycle->providerEvidence($shipment), 'postage_label.id'))->toBe('pl_fixture_shp_parcel');
    expect(DB::table('website_shipment_events')->where('event_type', 'provider_snapshot')->value('payload'))->not->toContain('Market Center St')->not->toContain('label.png');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.easypost.com/v2/shipments' && $r['shipment']['options'] === ['label_format' => 'PNG', 'label_size' => '4x6']);
});

test('rotation before the first label retains the paid orders original account even when the new account is incomplete', function (): void {
    IntegrationConnection::query()->create(['tenant_id' => $this->tenant->id, 'provider' => 'easypost', 'external_account_id' => 'native:new-account',
        'status' => 'connected', 'access_token' => 'EZTK_new_account_without_webhook']);
    $shipment = ($this->purchase)();
    expect(data_get($shipment->parcel, '_native.connection_id'))->toBe($this->connection->id)->and($this->buyCalls)->toBe(1);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/buy')
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('EZTK_fixture:')));
    ($this->purchase)();
    expect($this->buyCalls)->toBe(1);
});

test('a missing original credential cannot retarget paid postage to a new account', function (): void {
    $this->connection->update(['access_token' => '']);
    IntegrationConnection::query()->create(['tenant_id' => $this->tenant->id, 'provider' => 'easypost', 'external_account_id' => 'native:new-account',
        'status' => 'connected', 'access_token' => 'EZTK_new_account', 'external_account_secret' => 'new-secret']);
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class, 'original carrier credential');
    expect($this->buyCalls)->toBe(0)->and(WebsiteShipment::query()->count())->toBe(0);
});

test('lost purchase responses recover with GET only while new commerce is paused', function (): void {
    $this->losePurchase = true;
    expect(fn () => ($this->purchase)())->toThrow(ConnectionException::class);
    $shipment = WebsiteShipment::query()->sole();
    expect(data_get($shipment->parcel, '_native.buy_state'))->toBe('unknown');
    config()->set('managed_website.commerce_enabled', false);
    config()->set('managed_website.commerce_shipping_enabled', false);
    expect(data_get($this->lifecycle->reconcile($shipment)->parcel, '_native.buy_state'))->toBe('purchased')->and($this->buyCalls)->toBe(1);
    $this->artisan('website:reconcile-shipments')->assertSuccessful();
    expect($this->buyCalls)->toBe(1);
});

test('a preliminary GET outage keeps approved postage resumable without risking duplicate buy requests', function (): void {
    $this->failPreflight = true;
    expect(fn () => ($this->purchase)())->toThrow(ConnectionException::class);
    $shipment = WebsiteShipment::query()->sole();
    expect(data_get($shipment->parcel, '_native.buy_state'))->toBe('prepared')->and($this->buyCalls)->toBe(0);
    $this->failPreflight = false;
    config()->set('managed_website.commerce_shipping_enabled', false);
    expect(fn () => $this->lifecycle->resumePurchase($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0)->and(data_get($shipment->fresh()->parcel, '_native.buy_state'))->toBe('prepared');
    config()->set('managed_website.commerce_shipping_enabled', true);
    expect(data_get($this->lifecycle->resumePurchase($shipment, $this->actor)->parcel, '_native.buy_state'))->toBe('purchased')->and($this->buyCalls)->toBe(1);
});

test('interleaved preliminary retrievals can claim only one postage purchase', function (): void {
    $this->interleavePreflight = fn () => ($this->purchase)();
    $shipment = ($this->purchase)();
    expect($this->buyCalls)->toBe(1)->and(WebsiteShipment::query()->count())->toBe(1)->and(data_get($shipment->parcel, '_native.buy_state'))->toBe('purchased');
});

test('an ambiguous unpaid purchase never silently submits another buy or replacement', function (): void {
    $this->unreachedPurchase = true;
    expect(fn () => ($this->purchase)())->toThrow(ConnectionException::class);
    expect(data_get(($this->purchase)()->parcel, '_native.buy_state'))->toBe('unknown')->and($this->buyCalls)->toBe(1);
    expect(fn () => $this->lifecycle->resumePurchase(WebsiteShipment::query()->sole(), $this->actor))->toThrow(HttpException::class);
    expect(fn () => $this->lifecycle->prepareReplacement(WebsiteShipment::query()->sole(), $this->actor, true))->toThrow(HttpException::class);
    expect($this->replacementCalls)->toBe(0);
});

test('already purchased carrier errors recover the existing postage through retrieval', function (): void {
    $this->postageAlreadyExists = true;
    expect(data_get(($this->purchase)()->parcel, '_native.buy_state'))->toBe('purchased')->and($this->buyCalls)->toBe(1);
});

test('a verified carrier address standardization survives retries, refund and replacement without changing the order', function (bool $lostResponse): void {
    $destination = $this->order->shipping_address;
    $this->purchasedAddress = $this->standardizedAddress;
    if ($lostResponse) {
        $this->losePurchase = true;
        expect(fn () => ($this->purchase)())->toThrow(ConnectionException::class);
        $this->losePurchase = false;
    }
    $original = ($this->purchase)();
    expect(data_get($original->parcel, '_native.buy_state'))->toBe('purchased')
        ->and(($this->purchase)()->id)->toBe($original->id)
        ->and($this->buyCalls)->toBe(1)
        ->and($original->destination)->toEqual($destination)
        ->and(data_get($this->lifecycle->providerEvidence($original), 'to_address'))->toEqual($this->standardizedAddress + $this->quotedAddress);

    $original = $this->lifecycle->refund($original, $this->actor);
    expect(data_get($original->parcel, '_native.refund_state'))->toBe('submitted');
    $this->remote['shp_parcel']['refund_status'] = 'refunded';
    $original = $this->lifecycle->refund($original, $this->actor);
    expect($original->voided_at)->not->toBeNull()->and($this->refundCalls)->toBe(1);

    $replacement = $this->lifecycle->prepareReplacement($original, $this->actor, true);
    expect($this->remote['shp_replacement']['to_address'])->toEqual(['id' => 'adr_456'] + $destination)
        ->and($this->buyCalls)->toBe(1);
    $replacement = $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 625, $this->actor);
    $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 625, $this->actor);
    expect(data_get($replacement->parcel, '_native.buy_state'))->toBe('purchased')
        ->and(data_get($this->lifecycle->providerEvidence($replacement), 'to_address.id'))->toBe('adr_456')
        ->and($this->buyCalls)->toBe(2)->and($this->replacementCalls)->toBe(1)
        ->and($this->order->fresh()->shipping_address)->toEqual($destination)
        ->and($this->order->fresh()->fulfilled_at)->toBeNull();
})->with(['normal purchase' => [false], 'lost purchase response' => [true]]);

test('a verified ZIP extension alone is accepted once and the confirmed address is pinned on later reads', function (array $change): void {
    $this->purchasedAddress = ['zip' => '78702-4603', 'verifications' => ['delivery' => ['success' => true]]];
    $shipment = ($this->purchase)();
    expect(data_get($this->lifecycle->reconcile($shipment)->parcel, '_native.buy_state'))->toBe('purchased');

    $this->override = ['to_address' => $change];
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(HttpException::class);
    expect(data_get($this->lifecycle->providerEvidence($shipment), 'to_address.zip'))->toBe('78702-4603')
        ->and($this->order->fresh()->shipping_address['zip'])->toBe('78702')
        ->and($this->buyCalls)->toBe(1)->and($this->refundCalls)->toBe(0);
})->with([
    'different ZIP extension' => [['zip' => '78702-4604']],
    'different address ID' => [['id' => 'adr_other']],
    'missing address ID' => [['id' => null]],
    'verification withdrawn' => [['verifications' => ['delivery' => ['success' => false]]]],
]);

test('carrier address standardization never authorizes a changed or unverified destination', function (array $change): void {
    $this->purchasedAddress = $change + $this->standardizedAddress;
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class);
    $shipment = WebsiteShipment::query()->sole();
    expect(fn () => $this->lifecycle->reconcile($shipment))->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(1)->and($shipment->fresh()->purchased_at)->toBeNull()
        ->and($this->lifecycle->providerEvidence($shipment))->toBeEmpty()
        ->and($this->order->fresh()->fulfilled_at)->toBeNull();
})->with([
    'another ZIP' => [['zip' => '78703-4603']],
    'another house' => [['street1' => '101 DR MARKET CENTER ST']],
    'another city' => [['city' => 'Houston']],
    'another street' => [['street1' => '10 DR MARKET RIDGE ST']],
    'another recipient' => [['name' => 'Other buyer']],
    'changed contact' => [['phone' => '5125550100']],
    'new apartment' => [['street2' => 'Apt 4']],
    'changed address ID' => [['id' => 'adr_other']],
    'absent address ID' => [['id' => null]],
    'missing verification' => [['verifications' => []]],
    'failed verification' => [['verifications' => ['delivery' => ['success' => false]]]],
    'non-boolean verification' => [['verifications' => ['delivery' => ['success' => 'false']]]],
]);

test('carrier address standardization cannot bypass an exact preflight match before postage is purchased', function (): void {
    $this->override = ['to_address' => $this->standardizedAddress];
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0)
        ->and(data_get(WebsiteShipment::query()->sole()->parcel, '_native.buy_state'))->toBe('prepared');
});

test('provider mode parcel address and original credential mismatches fail closed', function (string $change): void {
    if ($change === 'key') {
        $shipment = ($this->purchase)();
        $this->connection->update(['access_token' => 'EZTK_rotated']);
        expect(fn () => $this->lifecycle->reconcile($shipment))->toThrow(HttpException::class);
        expect($this->buyCalls)->toBe(1);

        return;
    }
    $this->override = match ($change) {
        'mode' => ['mode' => 'production'], 'parcel' => ['parcel' => ['weight' => 999]], 'address' => ['to_address' => ['zip' => '90210']], 'origin' => ['from_address' => ['street1' => 'Wrong origin']]
    };
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0);
})->with(['key', 'mode', 'parcel', 'address', 'origin']);

test('packing and handoff are explicit once-only actions', function (): void {
    $shipment = ($this->purchase)();
    expect(fn () => $this->lifecycle->handoff($shipment, $this->actor))->toThrow(HttpException::class);
    $this->lifecycle->pack($shipment, $this->actor);
    $this->lifecycle->pack($shipment, $this->actor);
    expect($this->order->fresh()->fulfillment_status)->toBe('packed');
    $this->lifecycle->handoff($shipment, $this->actor);
    $this->lifecycle->handoff($shipment, $this->actor);
    expect($this->order->fresh()->fulfillment_status)->toBe('fulfilled')->and(WebsiteOrderNotification::query()->where('kind', 'preparing')->count())->toBe(1)->and(WebsiteOrderNotification::query()->where('kind', 'shipped')->count())->toBe(1);
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->refundCalls)->toBe(0);
});

test('postage refund submission remains distinct from confirmation after a lost response', function (): void {
    $shipment = ($this->purchase)();
    $this->loseRefund = true;
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(ConnectionException::class);
    $shipment = $this->lifecycle->refund($shipment, $this->actor);
    expect(data_get($shipment->parcel, '_native.refund_state'))->toBe('submitted')->and(data_get($shipment->parcel, '_native.retired'))->toBeTrue()->and($shipment->voided_at)->toBeNull()->and($this->refundCalls)->toBe(1);
    $this->remote['shp_parcel']['refund_status'] = 'refunded';
    expect($this->lifecycle->reconcile($shipment)->voided_at)->not->toBeNull();
    expect(fn () => $this->lifecycle->pack($shipment, $this->actor))->toThrow(HttpException::class);
});

test('an unrequested not-applicable refund status does not retire valid postage', function (): void {
    $this->buyRefundState = 'not_applicable';
    $shipment = ($this->purchase)();
    expect(data_get($shipment->parcel, '_native.retired'))->toBeFalse()->and(data_get($shipment->parcel, '_native.refund_state'))->toBeNull();
    $shipment = $this->lifecycle->reconcile($shipment);
    expect(data_get($shipment->parcel, '_native.retired'))->toBeFalse();
    $this->lifecycle->refund($shipment, $this->actor);
    $this->remote['shp_parcel']['refund_status'] = 'not_applicable';
    $shipment = $this->lifecycle->reconcile($shipment);
    expect(data_get($shipment->parcel, '_native.refund_state'))->toBe('not_applicable')->and(data_get($shipment->parcel, '_native.retired'))->toBeTrue();
});

test('replacement preparation never buys and approval binds its separate current cost', function (): void {
    $original = ($this->purchase)();
    $this->lifecycle->refund($original, $this->actor);
    expect(fn () => $this->lifecycle->prepareReplacement($original, $this->actor))->toThrow(HttpException::class);
    $replacement = $this->lifecycle->prepareReplacement($original, $this->actor, true);
    expect($this->replacementCalls)->toBe(1)->and($this->buyCalls)->toBe(1)->and(data_get($replacement->parcel, '_native.buy_state'))->toBe('approval_required');
    expect(data_get($this->lifecycle->reconcile($replacement)->parcel, '_native.buy_state'))->toBe('approval_required');
    expect(fn () => $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 1, $this->actor))->toThrow(HttpException::class);
    $replacement = $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 625, $this->actor);
    $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 625, $this->actor);
    expect($this->buyCalls)->toBe(2)->and($replacement->website_fulfillment_id)->toBe($original->website_fulfillment_id)->and($this->order->fulfillments()->count())->toBe(1)->and($replacement->label_cost_cents)->toBe(625);
    ($this->advance)('in_transit');
    expect(fn () => $this->lifecycle->pack($replacement, $this->actor))->toThrow(HttpException::class);
});

test('carrier acceptance of a retired original blocks replacement preparation and later cost approval', function (bool $prepareFirst): void {
    $original = ($this->purchase)();
    $this->lifecycle->refund($original, $this->actor);
    $replacement = $prepareFirst ? $this->lifecycle->prepareReplacement($original, $this->actor, true) : null;
    ($this->advance)('in_transit');
    expect(data_get($original->fresh()->parcel, '_native.carrier_accepted_at'))->not->toBeNull();
    if ($replacement) {
        expect(fn () => $this->lifecycle->approveReplacement($replacement, 'rate_replacement', 625, $this->actor))->toThrow(HttpException::class);
    } else {
        expect(fn () => $this->lifecycle->prepareReplacement($original, $this->actor, true))->toThrow(HttpException::class);
    }
    expect($this->buyCalls)->toBe(1);
})->with([false, true]);

test('carrier chronology preserves microsecond updates within the same second', function (): void {
    $shipment = ($this->purchase)();
    $stamp = now()->utc()->format('Y-m-d\TH:i:s');
    $this->remote['shp_parcel']['tracker']['updated_at'] = $stamp.'.100000Z';
    $this->lifecycle->reconcile($shipment);
    $this->remote['shp_parcel']['tracker']['updated_at'] = $stamp.'.900000Z';
    $this->remote['shp_parcel']['tracker']['status'] = 'delivered';
    $shipment = $this->lifecycle->reconcile($shipment);
    expect($shipment->status)->toBe('delivered')->and(data_get($shipment->parcel, '_native.carrier_updated_at'))->toBe($stamp.'.900000Z');
});

test('a lost parcel after handoff stays fulfilled without duplicate postage or an unused label refund', function (): void {
    $shipment = ($this->purchase)();
    $this->lifecycle->pack($shipment, $this->actor);
    $this->lifecycle->handoff($shipment, $this->actor);
    $fulfilledAt = DB::table('website_fulfillments')->where('id', $shipment->website_fulfillment_id)->value('fulfilled_at');
    ($this->advance)('in_transit');
    $this->remote['shp_parcel']['tracker']['status_detail'] = 'lost';
    ($this->advance)('failure');
    ($this->advance)('failure');
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(HttpException::class);
    expect(fn () => $this->lifecycle->prepareReplacement($shipment, $this->actor, true))->toThrow(HttpException::class);
    expect($this->order->fresh()->fulfillment_status)->toBe('fulfilled')
        ->and($this->order->fresh()->exception_status)->toBe('shipping_exception')
        ->and($this->refundCalls)->toBe(0)->and($this->buyCalls)->toBe(1)
        ->and(WebsiteOrderNotification::query()->where('kind', 'exception')->count())->toBe(1)
        ->and(WebsiteOrderNotification::query()->where('kind', 'shipped')->count())->toBe(1)
        ->and($fulfilledAt)->not->toBeNull()
        ->and(DB::table('website_fulfillments')->where('id', $shipment->website_fulfillment_id)->value('fulfilled_at'))->toBe($fulfilledAt);
    unset($this->remote['shp_parcel']['tracker']['status_detail']);
    ($this->advance)('delivered');
    expect($this->order->fresh()->exception_status)->toBe('none');
});

test('tracking cannot regress delivery and exceptions notify once per episode', function (): void {
    ($this->purchase)();
    ($this->advance)('failure');
    ($this->advance)('failure');
    expect(WebsiteOrderNotification::query()->where('kind', 'exception')->count())->toBe(1);
    ($this->advance)('in_transit');
    ($this->advance)('failure');
    expect(WebsiteOrderNotification::query()->where('kind', 'exception')->count())->toBe(2);
    $shipment = ($this->advance)('delivered');
    expect($shipment->status)->toBe('delivered')->and($this->order->fresh()->exception_status)->toBe('none');
    expect(fn () => $this->lifecycle->pack($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->order->fresh()->fulfillment_status)->toBe('fulfilled');
    ($this->advance)('in_transit');
    expect($shipment->fresh()->status)->toBe('delivered')->and(WebsiteOrderNotification::query()->where('kind', 'delivered')->count())->toBe(1);
    $count = $shipment->events()->where('event_type', 'tracking_correction_review')->count();
    $this->lifecycle->reconcile($shipment);
    expect($shipment->events()->where('event_type', 'tracking_correction_review')->count())->toBe($count);
});

test('signed events queue durably bind the original account and reject unauthenticated replay', function (): void {
    Queue::fake([ProcessWebsiteShippingEvent::class]);
    $shipment = ($this->purchase)();
    $raw = json_encode(['id' => 'evt_carrier', 'description' => 'tracker.updated', 'mode' => 'test', 'user_id' => 'user_parcel', 'result' => ['id' => 'trk_shp_parcel', 'shipment_id' => 'shp_parcel', 'weight' => 15.0]], JSON_PRESERVE_ZERO_FRACTION);
    $headers = ['X-Hmac-Signature' => 'hmac-sha256-hex='.hash_hmac('sha256', $raw, 'carrier-secret')];
    $this->lifecycle->ingest($raw, $headers, 'POST', '/webhooks/website-easypost');
    $this->lifecycle->ingest($raw, $headers, 'POST', '/webhooks/website-easypost');
    $event = WebsiteShipmentEvent::query()->where('event_type', 'provider_event')->sole();
    Queue::assertPushed(ProcessWebsiteShippingEvent::class);
    ($this->advance)('delivered');
    $this->lifecycle->processEvent($event->id);
    $this->lifecycle->processEvent($event->id);
    expect($event->fresh()->status)->toBe('processed')->and($shipment->fresh()->status)->toBe('delivered');
    expect(data_get($this->connection->fresh()->metadata, 'native_shipping.user_id'))->toBe('user_parcel');
    $this->connection->update(['external_account_secret' => 'rotated-secret']);
    expect(fn () => $this->lifecycle->ingest($raw, $headers, 'POST', '/webhooks/website-easypost'))->toThrow(HttpException::class);
    $this->lifecycle->ingest('{"description":"tracker.updated","result":{}}', [], 'POST', '/webhooks/website-easypost');
    expect($shipment->fresh()->status)->toBe('delivered');
});

test('signed events still require canonical provider account ownership', function (): void {
    Queue::fake([ProcessWebsiteShippingEvent::class]);
    ($this->purchase)();
    $this->connection->update(['metadata' => ['native_shipping' => ['user_id' => 'user_parcel']]]);
    $raw = json_encode(['id' => 'evt_wrong_account', 'description' => 'tracker.updated', 'mode' => 'test', 'result' => ['shipment_id' => 'shp_parcel']]);
    $this->lifecycle->ingest($raw, ['X-Hmac-Signature' => 'hmac-sha256-hex='.hash_hmac('sha256', $raw, 'carrier-secret')], 'POST', '/webhooks/website-easypost');
    $this->eventAccount = 'user_foreign';
    $event = WebsiteShipmentEvent::query()->where('event_type', 'provider_event')->sole();
    expect(fn () => $this->lifecycle->processEvent($event->id))->toThrow(HttpException::class);
    expect($event->fresh()->status)->toBe('received');
});

test('v2 signatures enforce freshness path raw bytes and prevent downgrade', function (): void {
    $client = app(WebsiteEasyPostService::class);
    $raw = '{"weight":15.0}';
    $path = '/webhooks/website-easypost';
    $time = now()->format('D, d M Y H:i:s O');
    $headers = ['x-timestamp' => $time, 'x-path' => $path, 'x-hmac-signature-v2' => 'hmac-sha256-hex='.hash_hmac('sha256', $time.'POST'.$path.$raw, 'secret'), 'x-hmac-signature' => 'hmac-sha256-hex='.hash_hmac('sha256', $raw, 'secret')];
    expect($client->validSignature($raw, $headers, 'POST', $path, 'secret'))->toBeTrue()->and($client->validSignature($raw, $headers, 'POST', '/wrong', 'secret'))->toBeFalse()
        ->and($client->validSignature('{"weight":15}', $headers, 'POST', $path, 'secret'))->toBeFalse();
    $duplicates = ['x-hmac-signature-v2' => [$headers['x-hmac-signature-v2'], 'tampered']] + $headers;
    expect($client->validSignature($raw, $duplicates, 'POST', $path, 'secret'))->toBeFalse();
    $this->travel(2)->minutes();
    expect($client->validSignature($raw, $headers, 'POST', $path, 'secret'))->toBeFalse();
    $this->travelBack();
    $headers['x-hmac-signature-v2'] = 'bad';
    expect($client->validSignature($raw, $headers, 'POST', $path, 'secret'))->toBeFalse();
});

test('inactive foreign and marketing-only operators cannot buy postage', function (string $role): void {
    $actor = $role === 'foreign' ? User::factory()->tenantAdmin()->create(['is_active' => true]) : $this->actor;
    if ($role !== 'foreign') {
        $actor->tenants()->updateExistingPivot($this->tenant->id, $role === 'inactive' ? ['membership_active' => false] : ['role' => 'marketing_manager']);
    }
    expect(fn () => $this->shipping->purchaseLabel($this->order, $this->quote, $actor))->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0)->and(WebsiteShipment::query()->count())->toBe(0);
})->with(['foreign', 'inactive', 'marketing']);

test('a flagged credential cannot buy against a previously accepted rate', function (): void {
    DB::table('workspace_carrier_key_reviews')->insert(['connection_id' => $this->connection->id, 'reason' => 'shared_key']);
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class)
        ->and($this->buyCalls)->toBe(0)
        ->and(WebsiteShipment::count())->toBe(0);
});

test('existing label evidence, signed events and refunds remain available during account ownership review', function (): void {
    Queue::fake();
    $shipment = ($this->purchase)();
    DB::table('workspace_carrier_key_reviews')->insert(['connection_id' => $this->connection->id, 'reason' => 'shared_key']);
    expect(data_get($this->lifecycle->providerEvidence($shipment), 'postage_label.id'))->toBe('pl_fixture_shp_parcel');
    $payload = json_encode(['id' => 'evt_review', 'description' => 'tracker.updated', 'user_id' => 'user_parcel', 'mode' => 'test',
        'result' => ['id' => 'trk_shp_parcel', 'shipment_id' => 'shp_parcel']], JSON_THROW_ON_ERROR);
    $this->lifecycle->ingest($payload, ['X-Hmac-Signature' => 'hmac-sha256-hex='.hash_hmac('sha256', $payload, 'carrier-secret')], 'POST', '/webhooks/website-easypost');
    Queue::assertPushed(ProcessWebsiteShippingEvent::class);
    $refunded = $this->lifecycle->refund($shipment, $this->actor);
    expect(data_get($refunded->parcel, '_native.refund_state'))->toBe('submitted')
        ->and(fn () => $this->lifecycle->prepareReplacement($refunded, $this->actor, true))->toThrow(HttpException::class)
        ->and($this->refundCalls)->toBe(1)->and($this->buyCalls)->toBe(1)->and($this->replacementCalls)->toBe(0);
});

test('a carrier exception before acceptance blocks stale packing and handoff actions', function (string $status, bool $packed) {
    $shipment = ($this->purchase)();
    if ($packed) {
        $this->lifecycle->pack($shipment, $this->actor);
    }
    ($this->advance)($status);
    expect(fn () => app(\App\Services\ManagedWebsite\WebsiteLabelDocumentService::class)->assertPrintable($shipment))->toThrow(HttpException::class)
        ->and(app(\App\Services\ManagedWebsite\WebsiteShippingInstructionsService::class)->forOrder($this->order->fresh())['heading'])->toBe('Review delivery exception');
    $action = $packed ? 'handoff' : 'pack';
    expect(fn () => $this->lifecycle->{$action}($shipment, $this->actor))->toThrow(HttpException::class)
        ->and(data_get($shipment->refresh()->parcel, '_native.handed_over_at'))->toBeNull()
        ->and($this->order->fresh()->fulfilled_at)->toBeNull()
        ->and(WebsiteOrderNotification::query()->where('kind', 'shipped')->count())->toBe(0);
})->with(['cancelled', 'failure', 'error'])->with([true, false]);

test('a fresh pre-transit scan clears a temporary exception but cannot reactivate a cancelled label', function () {
    $shipment = ($this->purchase)();
    ($this->advance)('error');
    expect($shipment->fresh()->carrierHold())->toBeTrue();
    ($this->advance)('pre_transit');
    expect($shipment->fresh()->carrierHold())->toBeFalse();
    $this->lifecycle->pack($shipment, $this->actor);
    ($this->advance)('cancelled');
    ($this->advance)('failure');
    ($this->advance)('error');
    ($this->advance)('unknown');
    ($this->advance)('pre_transit');
    expect($shipment->fresh()->carrierHold())->toBeTrue()
        ->and($shipment->fresh()->status)->toBe('cancelled')
        ->and($this->order->fresh()->exception_status)->toBe('shipping_exception')
        ->and(WebsiteOrderNotification::query()->where('kind', 'exception')->count())->toBe(2);
    expect(fn () => $this->lifecycle->handoff($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(1)->and($this->refundCalls)->toBe(0);
});

test('preflight rejects a stale or mixed rate before requesting postage', function (array $change) {
    $this->override = ['rates' => [$change]];
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0)
        ->and(data_get(WebsiteShipment::query()->sole()->parcel, '_native.buy_state'))->toBe('prepared');
    $this->override = [];
    $this->lifecycle->resumePurchase(WebsiteShipment::query()->sole(), $this->actor);
    expect($this->buyCalls)->toBe(1);
})->with([
    'different amount' => [['rate' => '18.99']],
    'different currency' => [['currency' => 'EUR']],
    'different approved service' => [['service' => 'Priority']],
    'different rate' => [['id' => 'rate_other']],
    'different parcel' => [['shipment_id' => 'shp_other']],
    'different mode' => [['mode' => 'production']],
]);

test('a preflight address change or cancellation closes the purchase window', function (string $change) {
    $this->interleavePreflight = function () use ($change) {
        $this->order->update($change === 'address'
            ? ['shipping_address' => ['street2' => 'Suite 402'] + $this->order->shipping_address]
            : ['order_status' => 'cancelled', 'cancelled_at' => now()]);
    };
    expect(fn () => ($this->purchase)())->toThrow(HttpException::class);
    expect($this->buyCalls)->toBe(0)
        ->and(WebsiteShipment::query()->sole()->purchased_at)->toBeNull();
})->with(['address', 'cancellation']);

test('a refund confirmed by readback survives loss of the original response', function () {
    $shipment = ($this->purchase)();
    $this->loseRefund = true;
    $this->interleaveRefund = function () use ($shipment) {
        $this->remote['shp_parcel']['refund_status'] = 'refunded';
        $this->lifecycle->reconcile($shipment);
    };
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(ConnectionException::class);
    expect(data_get($shipment->refresh()->parcel, '_native.refund_state'))->toBe('refunded')
        ->and($shipment->voided_at)->not->toBeNull()->and($shipment->carrierHold())->toBeTrue();
    $this->lifecycle->refund($shipment, $this->actor);
    expect($this->refundCalls)->toBe(1)->and($this->order->fresh()->payment_status)->toBe('paid');
});

test('a different canonical parcel cannot authorize staff actions using a stale tracker', function (string $action) {
    $shipment = ($this->purchase)();
    if ($action === 'handoff') {
        $shipment = $this->lifecycle->pack($shipment, $this->actor);
    }
    $this->trackerOverride = ['shipment_id' => 'shp_another', 'status' => 'delivered'];
    expect(fn () => $this->lifecycle->{$action}($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->refundCalls)->toBe(0)->and($shipment->fresh()->voided_at)->toBeNull()
        ->and($this->order->fresh()->fulfilled_at)->toBeNull();
})->with(['pack', 'handoff', 'refund']);

test('missing or unreadable current carrier evidence cannot approve a stale refund', function (string $issue) {
    $shipment = ($this->purchase)();
    $this->trackerOverride = ['status' => 'delivered'];
    match ($issue) {
        'label' => $this->override = ['postage_label' => null],
        'tracking number' => $this->override = ['tracking_code' => 'UNRELATED'],
        'unsupported status' => $this->trackerOverride['status'] = 'unrecognized',
        'invalid time' => $this->trackerOverride['updated_at'] = 'invalid',
        'future time' => $this->trackerOverride['updated_at'] = now()->addDay()->toIso8601String(),
    };
    expect(fn () => $this->lifecycle->refund($shipment, $this->actor))->toThrow(HttpException::class);
    expect($this->refundCalls)->toBe(0)->and(data_get($shipment->fresh()->parcel, '_native.refund_state'))->toBeNull();
})->with(['label', 'tracking number', 'unsupported status', 'invalid time', 'future time']);

test('a signed carrier event retries retrieval and requires the original tracker before delivery', function () {
    Queue::fake([ProcessWebsiteShippingEvent::class]);
    $shipment = ($this->purchase)();
    $this->travel(1)->minute();
    $path = '/webhooks/website-easypost';
    $time = now()->format('D, d M Y H:i:s O');
    $body = json_encode(['id' => 'evt_signature', 'object' => 'Event', 'user_id' => 'user_parcel', 'mode' => 'test',
        'description' => 'tracker.updated', 'result' => ['shipment_id' => 'shp_parcel', 'id' => 'trk_shp_parcel']], JSON_THROW_ON_ERROR);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $time, 'HTTP_X_PATH' => $path,
        'HTTP_X_HMAC_SIGNATURE_V2' => 'hmac-sha256-hex='.hash_hmac('sha256', $time.'POST'.$path.$body, 'carrier-secret')];
    $this->call('POST', $path, [], [], [], $headers, $body.' ')->assertStatus(400);
    $this->call('POST', $path, [], [], [], $headers, $body)->assertOk();
    $event = WebsiteShipmentEvent::query()->where('event_type', 'provider_event')->sole();
    $job = new ProcessWebsiteShippingEvent($event->id);
    $this->eventUnavailable = true;
    expect(fn () => $job->handle($this->lifecycle))->toThrow(HttpException::class);
    $this->eventUnavailable = false;
    $this->remote['shp_parcel']['tracker']['status'] = 'delivered';
    $this->remote['shp_parcel']['tracker']['updated_at'] = now()->toIso8601String();
    foreach ([['id' => 'trk_foreign'], ['shipment_id' => 'shp_other']] as $wrong) {
        $this->eventOverride = ['result' => $wrong];
        expect(fn () => $job->handle($this->lifecycle))->toThrow(HttpException::class);
        expect($event->fresh()->status)->toBe('received')
            ->and($shipment->fresh()->status)->toBe('label_purchased')
            ->and(data_get($this->connection->fresh()->metadata, 'native_shipping.user_id'))->toBeNull();
    }
    $this->eventOverride = [];
    $job->handle($this->lifecycle);
    $this->call('POST', $path, [], [], [], $headers, $body)->assertOk();
    $job->handle($this->lifecycle);
    expect($event->fresh()->status)->toBe('processed')->and($shipment->fresh()->status)->toBe('delivered')
        ->and(WebsiteOrderNotification::query()->where('kind', 'delivered')->count())->toBe(1)
        ->and($this->buyCalls)->toBe(1);
});

test('merchant routes recover carrier timeouts without buying or refunding twice', function (string $failure) {
    $this->actor->update(['email_verified_at' => now(), 'approved_at' => now()]);
    $tenant = ['tenant' => $this->tenant->id];
    $show = route('managed-website.orders.show', [$this->order] + $tenant);
    $buy = route('managed-website.orders.labels.purchase', [$this->order] + $tenant);
    $this->actingAs($this->actor)->get($show)->assertOk()->assertSeeText('Purchase label');
    $this->failPreflight = $failure === 'preflight';
    $this->losePurchase = $failure === 'purchase';
    $this->loseRefund = $failure === 'refund';
    $result = $this->from($show)->post($buy, ['shipping_rate_quote_id' => $this->quote->id]);
    $shipment = WebsiteShipment::query()->sole();
    $action = fn ($action) => route('managed-website.shipments.'.$action, [$shipment] + $tenant);
    if ($failure === 'refund') {
        $result->assertRedirect($show)->assertSessionHasNoErrors();
        $result = $this->from($show)->post($action('void'), ['confirm_unused' => 1]);
    }
    $result->assertRedirect($show)->assertSessionHasErrors('shipping')->assertSessionMissing('status');
    $this->get($show)->assertOk()->assertSeeText('Check shipment')->assertDontSeeText('Purchase label');
    $this->failPreflight = false;
    if ($failure === 'preflight') {
        expect($this->buyCalls)->toBe(0);
        $this->get($show)->assertSeeText('Resume approved postage');
        $this->from($show)->post($action('resume'))->assertRedirect($show)->assertSessionHasNoErrors();
    }
    foreach ([1, 2] as $retry) {
        $this->from($show)->post($action('check'))->assertRedirect($show)->assertSessionHasNoErrors();
    }
    $order = $this->get($show)->assertOk();
    if ($failure === 'refund') {
        $order->assertSeeText('Unused-label refund: Submitted')->assertDontSeeText('Mark packed')->assertDontSeeText('Print or download label');
        expect($this->refundCalls)->toBe(1);
    } else {
        $order->assertSeeText('Mark packed')->assertSeeText('Print or download label');
    }
    expect($this->buyCalls)->toBe(1)->and($this->order->fresh()->fulfillment_status)->toBe('unfulfilled')
        ->and(WebsiteShipment::query()->count())->toBe(1);
})->with(['preflight', 'purchase', 'refund']);

test('the order page withholds postage and handoff for a stopped sale but retains unused-label recovery', function (string $stop, bool $label) {
    $this->actor->update(['email_verified_at' => now(), 'approved_at' => now()]);
    $tenant = ['tenant' => $this->tenant->id];
    $show = route('managed-website.orders.show', [$this->order] + $tenant);
    if ($label) {
        $shipment = ($this->purchase)();
        $this->lifecycle->pack($shipment, $this->actor);
    }
    if ($stop === 'pending refund') {
        $payment = $this->order->payments()->sole();
        $payment->update(['metadata' => $payment->metadata + ['refunds' => ['pending' => ['amount_cents' => 100, 'requested_at' => now()->timestamp, 'status' => 'pending']]]]);
    } else {
        $this->order->update(['order_status' => 'cancelled']);
    }
    $page = $this->actingAs($this->actor)->get($show)->assertOk()->assertDontSeeText('Purchase label')
        ->assertDontSeeText('Record carrier handoff')->assertDontSeeText('Print or download label');
    if ($label) {
        $page->assertSeeText('Request unused-label refund');
        $this->postJson(route('managed-website.shipments.handoff', [$shipment] + $tenant), ['confirm_handoff' => 1])->assertUnprocessable();
        $this->from($show)->post(route('managed-website.shipments.void', [$shipment] + $tenant), ['confirm_unused' => 1])
            ->assertRedirect($show)->assertSessionHasNoErrors();
        $this->get($show)->assertDontSeeText('Prepare replacement rates');
        expect($this->refundCalls)->toBe(1)->and($this->order->fresh()->fulfillment_status)->not->toBe('fulfilled');
    } else {
        $this->postJson(route('managed-website.orders.labels.purchase', [$this->order] + $tenant), ['shipping_rate_quote_id' => $this->quote->id])
            ->assertUnprocessable();
        expect($this->buyCalls)->toBe(0)->and($this->order->shipments()->count())->toBe(0);
    }
})->with(['cancelled', 'pending refund'])->with([true, false]);

test('a repeated replacement request cannot turn a lost quote into an approval or another charge', function () {
    $this->actor->update(['email_verified_at' => now(), 'approved_at' => now()]);
    $original = $this->lifecycle->refund(($this->purchase)(), $this->actor);
    $this->loseReplacement = true;
    $tenant = ['tenant' => $this->tenant->id];
    $show = route('managed-website.orders.show', [$this->order] + $tenant);
    $replace = route('managed-website.shipments.replacement', [$original] + $tenant);
    $this->actingAs($this->actor);
    foreach ([1, 2] as $attempt) {
        $this->from($show)->post($replace, ['confirm_retired_label' => 1])
            ->assertRedirect($show)->assertSessionHasErrors('shipping')->assertSessionMissing('status');
        $this->get($show)->assertOk()->assertSeeText('Replacement rates need staff review.')
            ->assertDontSeeText('Buy replacement label')->assertDontSeeText('Prepare replacement rates');
    }
    $replacement = $this->order->shipments()->whereKeyNot($original->id)->sole();
    $this->get($show)->assertDontSee(route('managed-website.shipments.check', $replacement), false);
    expect($this->replacementCalls)->toBe(1)->and($this->refundCalls)->toBe(1)->and($this->buyCalls)->toBe(1)
        ->and($replacement->provider_shipment_id)->toBeNull()->and($this->order->fresh()->fulfillment_status)->toBe('unfulfilled');
});
