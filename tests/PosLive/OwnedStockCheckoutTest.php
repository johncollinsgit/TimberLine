<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/OwnedStock.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareOwnedStockRegister());
beforeEach(prepareOwnedStockInventory());

it('rejects a changed reviewed event address before quote without creating a sale or calling the tax provider', function (): void {
    [$link, $metadata] = ownedStockReviewedEventTax($this);
    $providerCalls = Http::recorded()->count();
    $this->stock->rows('event_links', $this->tenant->id)->where('id', $link)->update(['metadata' => json_encode([...$metadata, 'address' => '456 Other St'])]);
    $this->postJson($this->base.'/quotes', $this->selection)->assertStatus(503)->assertJsonPath('error.code', 'tax_location_changed');
    expect($this->store->rows('sales', $this->tenant->id)->count())->toBe(0)
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(2)
        ->and(Http::recorded()->count())->toBe($providerCalls);
});

it('preserves the original recoverable sale when a reviewed event address changes before collection', function (): void {
    [$link, $metadata] = ownedStockReviewedEventTax($this);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->assertJsonPath('amount_minor', 1070)->json();
    $saleId = $quote['sale_id'];
    $before = $this->store->rows('sales', $this->tenant->id)->where('id', $saleId)->firstOrFail();
    $providerCalls = Http::recorded()->count();
    $this->stock->rows('event_links', $this->tenant->id)->where('id', $link)->update(['metadata' => json_encode([...$metadata, 'address' => '456 Other St'])]);
    $this->postJson($this->base.'/sales/'.$saleId.'/collect', [])->assertStatus(503)->assertJsonPath('error.code', 'tax_location_changed');
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $saleId)->firstOrFail();
    expect($sale->state)->toBe('quoted')->and($sale->attempt_id)->toBeNull()->and($sale->descriptor_issued_at)->toBeNull()
        ->and($sale->snapshot_hash)->toBe($before->snapshot_hash)->and(Http::recorded()->count())->toBe($providerCalls)
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(1);
    $this->getJson($this->base.'/sales/'.$saleId)->assertOk()->assertJsonPath('state', 'quoted');
    $this->stock->rows('event_links', $this->tenant->id)->where('id', $link)->update(['metadata' => json_encode($metadata)]);
    $this->postJson($this->base.'/sales/'.$saleId.'/collect', [])->assertOk()->assertJsonPath('state', 'unknown')
        ->assertJsonPath('collection.amount_minor', 1070);
});

it('quotes guests, reserves event stock once and hands off without creating a Shopify order', function (): void {
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->assertJsonPath('customer', null)->assertJsonPath('amount_minor', 1070)->assertJsonPath('collection_ready', true)->json();
    $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->assertJsonPath('sale_id', $quote['sale_id']);
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(1);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk()->assertJsonPath('state', 'unknown')->assertJsonPath('collection.amount_minor', 1070);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'myshopify.com'));
    expect(DB::table('orders')->where('tenant_id', $this->tenant->id)->count())->toBe(0)
        ->and($this->stock->rows('reservations', $this->tenant->id)->whereNotNull('collection_locked_at')->count())->toBe(1);
});

it('shows and sells only the reviewed event selection without changing another register catalog', function (): void {
    $hidden = bin2hex(random_bytes(16));
    $this->stock->rows('items', $this->tenant->id)->insert(['id' => $hidden, 'tenant_id' => $this->tenant->id,
        'sku' => 'NOT-AT-THIS-SHOW', 'title' => 'Fictional mug', 'product_key' => $hidden, 'unit_amount_minor' => 1500,
        'tracked' => false, 'revision' => str_repeat('e', 64)]);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['catalog_item_ids'] = [$this->item];
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->getJson($this->base.'/catalog')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.item_id', $this->item);
    $this->postJson($this->base.'/quotes', ['request_id' => (string) Str::uuid(), 'items' => [
        ['item_id' => $hidden, 'quantity' => 1, 'revision' => str_repeat('e', 64)]]])->assertConflict()->assertJsonPath('error.code', 'catalog_changed');
    expect($this->stock->item($this->tenant->id, $hidden)->active)->toBe(1);
    $this->postJson($this->base.'/quotes', $this->selection)->assertOk();
});

it('requires shared stock publication acknowledgment before collection without a network call in handoff', function (): void {
    ownedStockOnlineBinding($this);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->assertJsonPath('collection_ready', false)->json();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertConflict()->assertJsonPath('error.code', 'stock_availability_update_pending');
    expect($this->store->rows('sales', $this->tenant->id)->first()->attempt_id)->toBeNull();
    Http::fake(['https://*.myshopify.com/*' => Http::response(['data' => ['inventorySetQuantities' => ['inventoryAdjustmentGroup' => ['referenceDocumentUri' => 'fixture'], 'userErrors' => []]]])]);
    app(\App\Services\Inventory\StockShopifyPublisher::class)->drain($this->tenant->id);
    $this->getJson($this->base.'/sales/'.$quote['sale_id'])->assertOk()->assertJsonPath('collection_ready', true);
    $before = Http::recorded()->count();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk()->assertJsonPath('state', 'unknown');
    expect(Http::recorded()->count())->toBe($before);
    Http::assertSent(fn ($r) => str_contains($r['query'] ?? '', 'inventorySetQuantities') && $r['variables']['input']['quantities'][0]['quantity'] === 1 && $r['variables']['input']['quantities'][0]['changeFromQuantity'] === 2);
});

it('lets an accepted competing online order cancel an unissued quote but never reuses that quote for charging', function (): void {
    config(['pos_live.durable_start_claims_enabled' => true]);
    ownedStockOnlineBinding($this);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $payload = ['id' => 901, 'created_at' => now()->subMinute()->toIso8601String(), 'updated_at' => now()->toIso8601String(),
        'line_items' => [['id' => 1001, 'variant_id' => 101, 'quantity' => 2, 'current_quantity' => 2]], 'fulfillments' => [], 'refunds' => []];
    app(\App\Services\Inventory\StockOnlineOrders::class)->ingest($this->tenant->id, $this->shopKey, $payload);
    app(\App\Services\Inventory\StockOnlineOrders::class)->ingest($this->tenant->id, $this->shopKey, $payload);
    $this->getJson($this->base.'/sales/'.$quote['sale_id'])->assertOk()->assertJsonPath('state', 'cancelled')->assertJsonPath('stock_state', 'released');
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertConflict();
    expect($this->store->rows('sales', $this->tenant->id)->first()->attempt_id)->toBeNull()
        ->and(DB::table('pos_payment_start_claims')->where('tenant_id', $this->tenant->id)->where('sale_id', $quote['sale_id'])->value('state'))->toBe('cancelled')
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(0)
        ->and($this->stock->rows('online_orders', $this->tenant->id)->count())->toBe(1);
});

it('does not preempt the stock hold after a durable payment start claim', function (): void {
    config(['pos_live.durable_start_claims_enabled' => true]);
    ownedStockOnlineBinding($this);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    app(\App\Services\Pos\PosPaymentStartClaim::class)->beginCollection($this->tenant->id, $quote['sale_id']);
    $payload = ['id' => 901, 'created_at' => now()->subMinute()->toIso8601String(), 'updated_at' => now()->toIso8601String(),
        'line_items' => [['id' => 1001, 'variant_id' => 101, 'quantity' => 2, 'current_quantity' => 2]], 'fulfillments' => [], 'refunds' => []];
    expect(fn () => app(\App\Services\Inventory\StockOnlineOrders::class)->ingest($this->tenant->id, $this->shopKey, $payload))
        ->toThrow(\App\Services\Inventory\StockException::class, 'stock_balance_conflict');
    expect(DB::table('pos_payment_start_claims')->where('tenant_id', $this->tenant->id)->where('sale_id', $quote['sale_id'])->value('state'))->toBe('starting')
        ->and($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->value('state'))->toBe('quoted')
        ->and((int) $this->stock->rows('balances', $this->tenant->id)->where('item_id', $this->item)->value('reserved'))->toBe(1);
});

it('releases guest quote stock on explicit discard without a Shopify order or implicit restock on refund', function (): void {
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard', [])->assertOk()->assertJsonPath('discarded', true);
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(2)
        ->and(DB::table('orders')->where('tenant_id', $this->tenant->id)->count())->toBe(0);
    Http::assertNothingSent();
});

it('recovers canonical fake Square payment evidence after the native atomic handoff', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = ownedStockComplete($this);
    expect(DB::table('pos_payment_start_claims')->where('sale_id', $quote['sale_id'])->value('state'))->toBe('handed_off')
        ->and($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->value('state'))->toBe('succeeded')
        ->and(DB::table('payment_core_operations')->where('sale_id', $quote['sale_id'])->where('kind', 'payment')->count())->toBe(1);
});

it('confirms from fresh Square evidence, issues its own receipt and never creates an in-person Shopify order', function (): void {
    $quote = ownedStockComplete($this);
    $receipt = $this->getJson($this->base.'/sales/'.$quote['sale_id'].'/receipt')->assertOk()->assertJsonPath('payment_reference', 'fixture_payment')
        ->assertJsonPath('payment_details.last_four', '1111')->assertJsonPath('payment_details.application_name', 'VISA CREDIT')->json();
    expect($receipt['customer'])->toBeNull()->and($receipt['payment_details'])->not->toHaveKey('fingerprint')
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(1)
        ->and($this->stock->rows('movements', $this->tenant->id)->where('reason', 'sale')->count())->toBe(1)
        ->and(DB::table('orders')->where('tenant_id', $this->tenant->id)->count())->toBe(0);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'myshopify.com'));
});

it('keeps receipt contact separate and associates a paid guest once without changing the original payment snapshot', function (): void {
    $quote = ownedStockComplete($this);
    $url = $this->base.'/sales/'.$quote['sale_id'].'/receipt/customer';
    $original = $this->store->rows('sales', $this->tenant->id)->first()->snapshot;
    $this->postJson($url, ['request_id' => (string) Str::uuid(), 'name' => 'Receipt recipient', 'phone' => '(864) 555-0101'])->assertOk()->assertJsonPath('associated', false);
    $input = ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $this->profile->id];
    $this->postJson($url, $input)->assertOk()->assertJsonPath('associated', true)->assertJsonPath('receipt.customer.id', $this->profile->id)->assertJsonPath('receipt.contact.phone', '(864) 555-0101');
    $this->postJson($url, $input)->assertOk();
    expect($this->store->rows('sales', $this->tenant->id)->first()->snapshot)->toBe($original)
        ->and($this->stock->rows('receipt_associations', $this->tenant->id)->count())->toBe(1);
    $other = \App\Models\MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Different', 'email' => 'different@example.invalid']);
    $this->postJson($url, ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $other->id])->assertConflict()->assertJsonPath('error.code', 'receipt_customer_already_associated');
});

it('lets an owner count remaining units from the phone and rejects stale counts after other activity', function (): void {
    $item = $this->getJson($this->base.'/catalog')->assertOk()->json('items.0');
    $body = ['request_id' => (string) Str::uuid(), 'item_id' => $this->item, 'quantity' => 3,
        'expected_version' => $item['balance_version'], 'physically_confirmed' => true];
    $this->postJson($this->base.'/stock-counts', $body)->assertOk()->assertJsonPath('items.0.available_quantity', 3);
    $this->postJson($this->base.'/stock-counts', $body)->assertOk()->assertJsonPath('items.0.available_quantity', 3);
    $body['request_id'] = (string) Str::uuid();
    $body['quantity'] = 99;
    $this->postJson($this->base.'/stock-counts', $body)->assertConflict()->assertJsonPath('error.code', 'stock_count_changed_by_activity');
    DB::table('tenant_user')->where('tenant_id', $this->tenant->id)->where('user_id', $this->actor->id)->update(['role' => 'member']);
    $body['expected_version'] = $this->stock->listing($this->tenant->id, $this->pool)[0]['balance_version'];
    $this->postJson($this->base.'/stock-counts', $body)->assertForbidden();
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(3);
});

it('settles the original physical hold even if its product is archived after collection starts', function (): void {
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk();
    $this->stock->rows('items', $this->tenant->id)->where('id', $this->item)->update(['active' => false]);
    ownedStockComplete($this, $quote);
    expect((int) $this->stock->rows('balances', $this->tenant->id)->where('item_id', $this->item)->value('on_hand'))->toBe(1)
        ->and($this->store->rows('sales', $this->tenant->id)->first()->stock_state)->toBe('committed');
});

it('prices a reviewed bundle once and reserves its exact chosen components without overselling overlapping basket lines', function (): void {
    $parent = bin2hex(random_bytes(16));
    $other = bin2hex(random_bytes(16));
    foreach ([$parent => ['Bundle', 2500], $other => ['Other candle', 1000]] as $id => [$title, $price]) {
        $this->stock->rows('items', $this->tenant->id)->insert(['id' => $id, 'tenant_id' => $this->tenant->id, 'title' => $title,
            'sku' => $id, 'product_key' => $id, 'unit_amount_minor' => $price, 'revision' => str_repeat('e', 64)]);
    }
    $this->stock->count($this->tenant->id, 'other-count', $this->actor->id, $this->pool, [$other => 1], 'opening_count');
    $bundles = app(\App\Services\Inventory\StockBundles::class);
    $bundles->review($this->tenant->id, 'bundle-review', $this->actor->id, $parent, 3, [$this->item, $other], str_repeat('e', 64));
    $catalog = collect($this->getJson($this->base.'/catalog')->assertOk()->json('items'))->keyBy('item_id');
    $choice = ['item_id' => $parent, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'], 'components' => [
        ['item_id' => $this->item, 'quantity' => 2, 'revision' => $catalog[$this->item]['revision']],
        ['item_id' => $other, 'quantity' => 1, 'revision' => $catalog[$other]['revision']]]];
    $bad = ['request_id' => (string) Str::uuid(), 'items' => [$choice, $this->selection['items'][0]]];
    $this->postJson($this->base.'/quotes', $bad)->assertConflict()->assertJsonPath('error.code', 'stock_unavailable');
    $input = ['request_id' => (string) Str::uuid(), 'items' => [$choice]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 2675)->json();
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('sale_id', $quote['sale_id']);
    expect((int) $this->stock->rows('balances', $this->tenant->id)->where('item_id', $this->item)->value('reserved'))->toBe(2)
        ->and((int) $this->stock->rows('balances', $this->tenant->id)->where('item_id', $other)->value('reserved'))->toBe(1)
        ->and($this->stock->rows('reservations', $this->tenant->id)->where('item_id', $parent)->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('allocates online stock once, ignores reordered events and restocks only explicit merchandise returns', function (): void {
    ownedStockOnlineBinding($this);
    $service = app(\App\Services\Inventory\StockOnlineOrders::class);
    $time = now();
    $order = ['id' => 901, 'created_at' => $time->copy()->subMinute()->toIso8601String(), 'updated_at' => $time->toIso8601String(),
        'line_items' => [['id' => 1001, 'variant_id' => 101, 'quantity' => 2]], 'fulfillments' => [], 'refunds' => []];
    $service->ingest($this->tenant->id, $this->shopKey, $order);
    $sent = $order;
    $sent['updated_at'] = $time->copy()->addSecond()->toIso8601String();
    $sent['fulfillments'] = [['id' => 9011, 'created_at' => $sent['updated_at'], 'status' => 'success', 'location_id' => 301, 'line_items' => [['id' => 1001, 'quantity' => 2]]]];
    $service->ingest($this->tenant->id, $this->shopKey, $sent);
    $financial = $sent;
    $financial['updated_at'] = $time->copy()->addSeconds(2)->toIso8601String();
    $financial['refunds'] = [['id' => 9021, 'created_at' => $financial['updated_at'], 'refund_line_items' => [['line_item_id' => 1001, 'quantity' => 2, 'restock_type' => 'no_restock']]]];
    $service->ingest($this->tenant->id, $this->shopKey, $financial);
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['on_hand'])->toBe(0);
    $returned = $financial;
    $returned['updated_at'] = $time->copy()->addSeconds(3)->toIso8601String();
    $returned['refunds'][] = ['id' => 9022, 'created_at' => $returned['updated_at'], 'refund_line_items' => [['line_item_id' => 1001, 'quantity' => 1, 'restock_type' => 'return', 'location_id' => 301]]];
    $service->ingest($this->tenant->id, $this->shopKey, $returned);
    $service->ingest($this->tenant->id, $this->shopKey, $returned);
    $service->ingest($this->tenant->id, $this->shopKey, $order);
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['on_hand'])->toBe(1)
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['reserved_quantity'])->toBe(0);
    $cancel = $order;
    $cancel['id'] = 902;
    $cancel['cancelled_at'] = $time->toIso8601String();
    expect(fn () => $service->ingest($this->tenant->id, $this->shopKey, $cancel))->toThrow(\App\Services\Inventory\StockException::class, 'stock_cancellation_restock_evidence_required');
});

it('sells reviewed bundles with explicitly untracked components while retaining limits on counted components', function (): void {
    $parent = bin2hex(random_bytes(16));
    $unknown = bin2hex(random_bytes(16));
    foreach ([$parent => ['Show trio', 1800], $unknown => ['Uncounted show scent', 700]] as $id => [$title, $price]) {
        $this->stock->rows('items', $this->tenant->id)->insert(['id' => $id, 'tenant_id' => $this->tenant->id,
            'title' => $title, 'sku' => $id, 'product_key' => $id, 'unit_amount_minor' => $price, 'tracked' => false, 'revision' => str_repeat('e', 64)]);
    }
    app(\App\Services\Inventory\StockBundles::class)->review($this->tenant->id, 'untracked-bundle', $this->actor->id,
        $parent, 3, [$this->item, $unknown], str_repeat('e', 64));
    $catalog = collect($this->getJson($this->base.'/catalog')->assertOk()->json('items'))->keyBy('item_id');
    expect($catalog[$parent]['available_quantity'])->toBeNull()->and($catalog[$parent]['availability'])->toBe('available');
    $choice = ['item_id' => $parent, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'], 'components' => [
        ['item_id' => $this->item, 'quantity' => 3, 'revision' => $catalog[$this->item]['revision']]]];
    $this->postJson($this->base.'/quotes', ['request_id' => (string) Str::uuid(), 'items' => [$choice]])
        ->assertConflict()->assertJsonPath('error.code', 'stock_bundle_choices_changed');
    $choice['components'] = [['item_id' => $unknown, 'quantity' => 3, 'revision' => $catalog[$unknown]['revision']]];
    $quote = $this->postJson($this->base.'/quotes', ['request_id' => (string) Str::uuid(), 'items' => [$choice]])
        ->assertOk()->assertJsonPath('amount_minor', 1926)->json();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 1926);
    expect($this->stock->rows('balances', $this->tenant->id)->where('item_id', $unknown)->exists())->toBeFalse()
        ->and($this->stock->rows('reservations', $this->tenant->id)->where('item_id', $unknown)->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('previews opening stock without writes and seeds old commitments without deducting past shipments twice', function (): void {
    $shop = ownedStockOnlineBinding($this);
    $shop->update(['scopes' => $shop->scopes.',read_orders']);
    $this->stock->rows('bindings', $this->tenant->id)->where('channel', 'shopify')->update(['settings' => '{}', 'publish_enabled' => false]);
    $order = ['id' => 901, 'created_at' => now()->subDays(2)->toIso8601String(), 'updated_at' => now()->subDay()->toIso8601String(),
        'line_items' => [['id' => 1001, 'variant_id' => 101, 'quantity' => 2]],
        'fulfillments' => [['id' => 991, 'created_at' => now()->subDay()->toIso8601String(), 'status' => 'success', 'location_id' => 301, 'line_items' => [['id' => 1001, 'quantity' => 1]]]], 'refunds' => []];
    $variant = ['id' => 'gid://shopify/ProductVariant/101', 'inventoryPolicy' => 'DENY', 'requiresComponents' => false,
        'product' => ['status' => 'ACTIVE', 'isGiftCard' => false], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/201', 'tracked' => true,
            'inventoryLevel' => ['quantities' => [['name' => 'available', 'quantity' => 1], ['name' => 'committed', 'quantity' => 1]]]]];
    Http::fake(['*/orders/901.json*' => Http::response(['order' => $order]), '*/graphql.json' => Http::response(['data' => [
        'shop' => ['id' => 'gid://shopify/Shop/401', 'currencyCode' => 'USD'], 'productVariants' => ['nodes' => [$variant], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]]])]);
    $input = ['request_id' => (string) Str::uuid(), 'store_id' => $shop->id, 'shop_id' => 'gid://shopify/Shop/401', 'location_id' => 'gid://shopify/Location/301',
        'pool_id' => $this->pool, 'physical_counts_reviewed' => true, 'expected_versions' => [$this->item => 1], 'opening_order_ids' => ['901']];
    $opening = app(\App\Services\Inventory\StockOnlineOpening::class);
    expect($opening->review($this->tenant->id, $this->actor->id, $input, false)['applied'])->toBeFalse()
        ->and($this->stock->rows('online_orders', $this->tenant->id)->count())->toBe(0);
    $opening->review($this->tenant->id, $this->actor->id, $input, true);
    $opening->review($this->tenant->id, $this->actor->id, $input, true);
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['on_hand'])->toBe(2)
        ->and($this->stock->listing($this->tenant->id, $this->pool)[0]['reserved_quantity'])->toBe(1)
        ->and($this->stock->rows('online_orders', $this->tenant->id)->count())->toBe(1);
    Http::assertNotSent(fn ($r) => str_contains($r['query'] ?? '', 'inventorySetQuantities'));
});

it('never restores missing online commitments and retains the original inventory key after an uncertain response', function (): void {
    $shop = ownedStockOnlineBinding($this);
    $this->stock->count($this->tenant->id, 'more-physical-stock', $this->actor->id, $this->pool, [$this->item => 3], 'physical_count');
    $keys = [];
    Http::fake(['*/graphql.json' => function ($r) use (&$keys) {
        if (str_contains($r['query'], 'query StockLevel')) {
            return Http::response(['data' => ['inventoryItem' => ['id' => 'gid://shopify/InventoryItem/201', 'tracked' => true,
                'inventoryLevel' => ['quantities' => [['name' => 'available', 'quantity' => 2], ['name' => 'committed', 'quantity' => 1]]]]]]);
        }
        $keys[] = $r['variables']['key'];
        if (count($keys) === 1) {
            throw new \Illuminate\Http\Client\ConnectionException('Synthetic lost response');
        }

        return Http::response(['data' => ['inventorySetQuantities' => ['inventoryAdjustmentGroup' => ['referenceDocumentUri' => 'fixture'], 'userErrors' => []]]]);
    }]);
    $publisher = app(\App\Services\Inventory\StockShopifyPublisher::class);
    $publisher->drain($this->tenant->id);
    expect($this->stock->rows('publications', $this->tenant->id)->value('error_code'))->toBe('stock_online_commitments_unreconciled');
    Http::assertNotSent(fn ($r) => str_contains($r['query'] ?? '', 'inventorySetQuantities'));
    // A separate reviewed decrease can safely retry the SAME mutation after its first response is lost.
    $this->stock->rows('publications', $this->tenant->id)->update(['state' => 'superseded']);
    $this->stock->count($this->tenant->id, 'count-one', $this->actor->id, $this->pool, [$this->item => 1], 'physical_count');
    $publisher->drain($this->tenant->id);
    expect($this->stock->rows('publications', $this->tenant->id)->where('state', 'dispatching')->count())->toBe(1);
    $publisher->drain($this->tenant->id);
    $publisher->drain($this->tenant->id);
    expect($keys)->toHaveCount(2)->and($keys[0])->toBe($keys[1])
        ->and($this->stock->rows('publications', $this->tenant->id)->where('state', 'completed')->count())->toBe(1);
});
