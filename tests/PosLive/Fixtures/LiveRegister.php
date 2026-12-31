<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\PaymentsCore\PaymentJournal;
use App\Services\PaymentsCore\SqlitePaymentJournal;
use App\Services\Pos\PosStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function prepareLiveRegister(): Closure
{
    return function (): void {
        Http::preventStrayRequests();
        $fixtureId = (string) Str::uuid();
        $this->tenant = Tenant::create(['name' => 'Fictional POS shop', 'slug' => 'pos-fixture-'.$fixtureId, 'status' => 'active']);
        $this->actor = User::factory()->create(['email' => 'pos-live-'.$fixtureId.'@example.invalid', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actor->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
        TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'pos',
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped',
            'entitlement_source' => 'test', 'price_source' => 'catalog']);
        config()->set(['pos_live.enabled' => true, 'pos_live.collection_enabled' => true, 'pos_live.servicing_enabled' => true,
            'pos_live.native_client_enabled' => true, 'pos_live.runtime_id' => 'fixture_runtime',
            'pos_live.square_application_id' => 'sandbox-synthetic-app', 'pos_live.square_environment' => 'sandbox',
            'pos_live.tenant_ids' => [$this->tenant->id]]);
        $this->store = app(PosStore::class);
        $this->connection = str_repeat('c', 32);
        $this->register = str_repeat('a', 32);
        $this->item = str_repeat('b', 32);
        $this->store->rows('connections', $this->tenant->id)->insert($this->store->values($this->tenant->id, [
            'id' => $this->connection, 'merchant_id' => 'fixture_merchant', 'provider_location_id' => 'fixture_location',
            'environment' => 'sandbox', 'credentials' => $this->store->encrypt(['access_token' => 'fixture-token', 'expires_at' => now()->addDay()->toIso8601String()]),
            'active' => true, 'verified_at' => now(),
        ]));
        $this->store->rows('registers', $this->tenant->id)->insert($this->store->values($this->tenant->id, [
            'id' => $this->register, 'name' => 'Fictional counter', 'location_id' => 'fixture_counter', 'location_name' => 'Fictional store',
            'connection_id' => $this->connection, 'catalog_source' => 'native', 'active' => true, 'collection_enabled' => true,
            'servicing_enabled' => true, 'configuration' => $this->store->encrypt(['catalog_reviewed' => true, 'tax_reviewed' => true,
                'tax_valid_until' => now()->addDay()->toIso8601String()]),
        ]));
        $this->store->rows('assignments', $this->tenant->id)->insert($this->store->values($this->tenant->id, [
            'register_id' => $this->register, 'user_id' => $this->actor->id, 'device_id' => 'fixture_device_1234', 'role' => 'admin', 'active' => true,
        ]));
        $this->store->rows('items', $this->tenant->id)->insert($this->store->values($this->tenant->id, [
            'id' => $this->item, 'location_id' => 'fixture_counter', 'sku' => 'FICTIONAL-1', 'title' => 'Fictional merchandise',
            'kind' => 'merchandise', 'unit_amount_minor' => 1000, 'tax_bps' => 700, 'tax_basis' => 'Fictional test rate, not merchant tax advice',
            'tax_reviewed_at' => now(), 'reviewed_by' => $this->actor->id, 'revision' => str_repeat('d', 64), 'tracked' => true, 'quantity' => 1, 'active' => true,
        ]));
        $journal = DB::connection()->getDriverName() === 'mysql'
            ? new \App\Services\PaymentsCore\MySqlPaymentJournal(DB::connection(), app('encrypter'))
            : new SqlitePaymentJournal(new PDO('sqlite::memory:'));
        if ($journal instanceof SqlitePaymentJournal) {
            $journal->installForTesting();
        }
        app()->instance(PaymentJournal::class, $journal);
        $this->journal = $journal;
        $this->token = $this->actor->createToken('POS fixture', ['mobile:read', 'mobile:write', 'payments:read', 'payments:write'], now()->addDay())->plainTextToken;
        $this->withToken($this->token)->withHeader('X-Pos-Device', 'fixture_device_1234');
        $this->base = '/api/mobile/v1/workspaces/'.$this->tenant->slug.'/pos/registers/'.$this->register;
        Http::fake([
            '*/v2/locations/fixture_location' => Http::response(['location' => ['id' => 'fixture_location', 'merchant_id' => 'fixture_merchant',
                'country' => 'US', 'currency' => 'USD', 'status' => 'ACTIVE', 'capabilities' => ['CREDIT_CARD_PROCESSING']]]),
            '*/v2/merchants/fixture_merchant' => Http::response(['merchant' => ['id' => 'fixture_merchant', 'status' => 'ACTIVE']]),
        ]);
        $this->selection = ['request_id' => (string) Str::uuid(), 'items' => [['item_id' => $this->item, 'quantity' => 1, 'revision' => str_repeat('d', 64)]]];
    };
}

function posFixtureQuote($test): array
{
    return $test->postJson($test->base.'/quotes', $test->selection)->assertOk()->json();
}

function posFixtureDevelopment($test): array
{
    config()->set(['pos_live.square_environment' => 'production', 'pos_live.apple_team_id' => 'FICTIONALTEAM',
        'pos_live.onboarding_build' => 'development_build', 'pos_live.development_acceptance_enabled' => true,
        'pos_live.distribution_verified' => false, 'pos_live.collection_enabled' => false,
        'pos_live.tap_entitlement_verified' => true, 'pos_live.square_signature_verified' => true,
        'pos_live.webhooks_verified' => true, 'cache.default' => 'database']);
    $test->withHeader('X-Pos-Build', 'development_build');
    $test->store->rows('connections', $test->tenant->id)->update(['environment' => 'production']);
    $test->store->rows('items', $test->tenant->id)->update(['unit_amount_minor' => 300]);
    $review = ['tenant_id' => $test->tenant->id, 'register_id' => $test->register,
        'merchant_id' => 'fixture_merchant', 'location_id' => 'fixture_location',
        'application_id' => config('pos_live.square_application_id'), 'bundle_id' => config('pos_live.bundle_id'),
        'apple_team_id' => 'FICTIONALTEAM', 'build' => 'development_build', 'device_id' => 'fixture_device_1234',
        'development_profile_verified' => true, 'registered_device_verified' => true, 'installed_build_verified' => true,
        'apple_case_id' => 'FICTIONAL', 'profile_uuid' => 'FICTIONAL', 'profile_expires_at' => now()->addDay()->toIso8601String()];
    foreach (['grant_sha256', 'signature_report_sha256', 'installed_build_report_sha256', 'ipa_sha256', 'registered_udid_sha256'] as $key) {
        $review[$key] = str_repeat('f', 64);
    }
    $settings = $test->store->decrypt($test->store->rows('registers', $test->tenant->id)->first()->configuration);
    $settings['merchant_review'] = ['document_hash' => str_repeat('a', 64), 'markup_minor' => 0];
    $settings['shopify_acceptance_verified'] = false;
    $settings['development_acceptance'] = ['id' => str_repeat('e', 32), 'actor_id' => $test->actor->id,
        'device_id' => 'fixture_device_1234', 'build' => 'development_build', 'max_amount_minor' => 500,
        'issued_at' => now()->toIso8601String(), 'expires_at' => now()->addHour()->toIso8601String(), 'evidence' => $review];
    $test->store->rows('registers', $test->tenant->id)->update(['collection_enabled' => false, 'configuration' => $test->store->encrypt($settings)]);

    return $settings;
}

function posFixtureSquarePayment($test, string $sale, string $status = 'COMPLETED', array $changes = []): void
{
    $row = $test->store->rows('sales', $test->tenant->id)->where('id', $sale)->first();
    Http::fake(['*/v2/payments/fixture_payment' => Http::response(['payment' => array_replace_recursive([
        'id' => 'fixture_payment', 'reference_id' => $row->payment_request_id, 'location_id' => 'fixture_location',
        'amount_money' => ['amount' => 1070, 'currency' => 'USD'], 'total_money' => ['amount' => 1070, 'currency' => 'USD'],
        'status' => $status, 'source_type' => 'CARD',
    ], $changes)])]);
}

function posFixtureShopify($test, bool $loseCreate = false, bool $wrongLocation = false, bool $small = false): void
{
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $test->tenant->id, 'store_key' => 'fixture-store-'.$test->tenant->id,
        'shop_domain' => 'fictional-pos-'.$test->tenant->id.'.myshopify.com', 'access_token' => 'fixture-shopify-token']);
    $settings = $test->store->decrypt($test->store->rows('registers', $test->tenant->id)->first()->configuration);
    $settings['shopify_acceptance_verified'] = true;
    $settings['shopify'] = ['store_id' => $shop->id, 'shop_id' => 'gid://shopify/Shop/1', 'shop_domain' => $shop->shop_domain,
        'location_id' => 'gid://shopify/Location/2', 'variant_ids' => ['gid://shopify/ProductVariant/3'],
        'tax_address' => ['address1' => 'Fictional test address', 'city' => 'Test', 'provinceCode' => 'SC', 'countryCode' => 'US', 'zip' => '00000']];
    $test->store->rows('registers', $test->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $test->store->encrypt($settings)]);
    $profile = \App\Models\MarketingProfile::create(['tenant_id' => $test->tenant->id, 'first_name' => 'Fictional buyer']);
    $test->selection['customer_profile_id'] = $profile->id;
    $test->shopifyCustomerID = null;
    $test->shopifyCreates = 0;
    $test->shopifyPaid = false;
    $test->shopifyFulfilled = false;
    $test->shopifyCancelled = false;
    Http::fake(['https://fictional-pos-*.myshopify.com/*' => function ($request) use ($test, $loseCreate, $wrongLocation, $small) {
        // Shopify rejects [] as the variables parameter, including the shop
        // identity query before every mutation. Exercise the actual JSON body.
        $wire = json_decode($request->body());
        if (property_exists($wire, 'variables') && ! is_object($wire->variables)) {
            return Http::response(['errors' => [['message' => 'Invalid variables parameter.']]]);
        }
        $query = $request['query'];
        $shop = ['id' => 'gid://shopify/Shop/1', 'currencyCode' => 'USD'];
        $money = fn ($value) => ['shopMoney' => ['amount' => $small ? (['10.70' => '3.21', '0.70' => '0.21', '10.00' => '3.00'][$value] ?? $value) : $value, 'currencyCode' => 'USD']];
        $sale = $test->store->rows('sales', $test->tenant->id)->first();
        $order = fn () => ['customer' => $test->shopifyCustomerID ? ['id' => $test->shopifyCustomerID] : null, 'id' => 'gid://shopify/Order/4', 'displayFinancialStatus' => $test->shopifyPaid ? 'PAID' : 'PENDING', 'cancelledAt' => $test->shopifyCancelled ? '2026-10-31T19:00:00Z' : null,
            'totalPriceSet' => $money('10.70'), 'totalTaxSet' => $money('0.70'), 'totalOutstandingSet' => $money($test->shopifyPaid ? '0.00' : '10.70'),
            'tags' => ['EverbranchPOS-'.$sale?->id], 'transactions' => $test->shopifyPaid ? [['id' => 'gid://shopify/OrderTransaction/5',
                'kind' => 'SALE', 'status' => 'SUCCESS', 'gateway' => 'manual', 'amountSet' => $money('10.70')]] : [],
            'fulfillmentOrders' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [['id' => 'gid://shopify/FulfillmentOrder/6',
                'status' => $test->shopifyFulfilled ? 'CLOSED' : 'OPEN', 'assignedLocation' => ['location' => ['id' => $wrongLocation ? 'gid://shopify/Location/999' : 'gid://shopify/Location/2']],
                'lineItems' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [['id' => 'gid://shopify/FulfillmentOrderLineItem/7',
                    'remainingQuantity' => 1, 'totalQuantity' => 1, 'lineItem' => ['variant' => ['id' => 'gid://shopify/ProductVariant/3']]]]]]]]];
        if (str_contains($query, 'PosCatalog')) {
            $data = ['shop' => $shop, 'nodes' => [['id' => 'gid://shopify/ProductVariant/3', 'title' => 'Default', 'sku' => 'FICTIONAL-SHOPIFY',
                'price' => $small ? '3.00' : '10.00', 'updatedAt' => '2026-10-24T00:00:00Z', 'inventoryPolicy' => 'DENY',
                'product' => ['id' => 'gid://shopify/Product/8', 'title' => 'Fictional Shopify product', 'status' => 'ACTIVE', 'isGiftCard' => false],
                'inventoryItem' => ['tracked' => true, 'inventoryLevel' => ['quantities' => [['name' => 'available', 'quantity' => 1]]]]]]];
        } elseif (str_contains($query, 'PosCalculate')) {
            $data = ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => ['taxesIncluded' => false, 'totalPriceSet' => $money('10.70'), 'totalTaxSet' => $money('0.70'),
                'taxLines' => [['title' => 'Fictional tax', 'rate' => 0.07, 'priceSet' => $money('0.70')]],
                'lineItems' => [['variant' => ['id' => 'gid://shopify/ProductVariant/3'], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00')]]]]];
        } elseif (str_contains($query, 'mutation PosOrder')) {
            $test->shopifyCreates++;
            expect($request['variables']['options']['inventoryBehaviour'])->toBe('DECREMENT_OBEYING_POLICY');
            expect($request['variables']['order']['financialStatus'])->toBe('PENDING');
            if ($loseCreate) {
                throw new \Illuminate\Http\Client\ConnectionException('Fictional response lost after commit');
            }
            $data = ['orderCreate' => ['order' => $order(), 'userErrors' => []]];
        } elseif (str_contains($query, 'PosRecover')) {
            $data = ['shop' => $shop, 'orders' => ['nodes' => [$order()]]];
        } elseif (str_contains($query, 'PosOrderStatus')) {
            $data = ['shop' => $shop, 'order' => $order()];
        } elseif (str_contains($query, 'PosCancel')) {
            expect($request['query'])->toContain('refund:false,restock:true');
            $test->shopifyCancelled = true;
            $data = ['orderCancel' => ['job' => ['id' => 'fixture-cancel', 'done' => true], 'userErrors' => []]];
        } elseif (str_contains($query, 'PosPaid')) {
            $test->shopifyPaid = true;
            $data = ['orderMarkAsPaid' => ['order' => ['id' => 'gid://shopify/Order/4'], 'userErrors' => []]];
        } elseif (str_contains($query, 'PosFulfill')) {
            $test->shopifyFulfilled = true;
            $data = ['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/9', 'status' => 'SUCCESS'], 'userErrors' => []]];
        } else {
            $data = ['shop' => $shop];
        }

        return Http::response(['data' => $data]);
    }]);
    $item = $test->getJson($test->base.'/catalog')->assertOk()->json('items.0');
    $test->selection['items'] = [['item_id' => $item['item_id'], 'revision' => $item['revision'], 'quantity' => 1]];
}

function posFixtureUncollectedReview($test): array
{
    posFixtureShopify($test);
    $quote = posFixtureQuote($test);
    $test->postJson($test->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    $test->store->rows('sales', $test->tenant->id)->where('id', $quote['sale_id'])->update(['descriptor_issued_at' => gmdate('Y-m-d H:i:s', time() - 900)]);
    $test->lateSquarePayment = false;
    Http::fake(['*/v2/payments*' => function ($request) use ($test, $quote) {
        $sale = $test->store->rows('sales', $test->tenant->id)->where('id', $quote['sale_id'])->first();
        $payment = ['id' => 'fixture_payment', 'reference_id' => $sale->payment_request_id, 'location_id' => 'fixture_location',
            'source_type' => 'CARD', 'status' => 'COMPLETED', 'amount_money' => ['amount' => 1070, 'currency' => 'USD'], 'total_money' => ['amount' => 1070, 'currency' => 'USD']];
        if (str_contains($request->url(), '/payments/fixture_payment')) {
            return Http::response(['payment' => $payment]);
        }

        return Http::response(['payments' => $test->lateSquarePayment ? [$payment] : []]);
    }]);

    return [$quote, ['app_terminated_at' => gmdate('c', time() - 360), 'app_process_absent_at' => gmdate('c'),
        'owner_confirmed_no_card_presented' => true, 'app_device_id' => 'fixture_device_1234', 'process_evidence_sha256' => str_repeat('e', 64)]];
}

function posFixturePrintingQuote($test): \App\Models\WebsiteOrder
{
    $site = \App\Models\TenantSite::create(['tenant_id' => $test->tenant->id, 'subdomain' => $test->tenant->slug, 'status' => 'draft', 'settings' => []]);
    $settings = $test->store->decrypt($test->store->rows('registers', $test->tenant->id)->first()->configuration);
    $settings['website_site_id'] = $site->id;
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt($settings)]);
    $order = \App\Models\WebsiteOrder::create(['tenant_id' => $test->tenant->id, 'tenant_site_id' => $site->id,
        'number' => 'FICTIONAL-PRINT-'.Str::random(12), 'lookup_token' => Str::random(56), 'source' => 'staff_quote', 'currency' => 'usd',
        'subtotal_cents' => 1000, 'tax_cents' => 70, 'total_cents' => 1070, 'shipping_cents' => 0, 'refunded_cents' => 0,
        'service_request' => ['invoice' => ['version' => 1, 'issued_at' => now()->toIso8601String(), 'accepted_at' => now()->toIso8601String(),
            'manual_tax_confirmed' => true, 'tax_basis' => 'Fictional reviewed printing policy', 'inventory_committed' => false]]]);
    $order->lines()->create(['tenant_id' => $test->tenant->id, 'title' => 'Fictional printing service', 'product_type' => 'quote',
        'quantity' => 1, 'unit_price_cents' => 1000, 'line_total_cents' => 1000, 'snapshot' => ['track_inventory' => false]]);
    $test->selection = ['request_id' => (string) Str::uuid(), 'source_order_id' => $order->id];

    return $order;
}
