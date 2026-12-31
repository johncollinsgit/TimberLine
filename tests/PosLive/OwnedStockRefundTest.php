<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/OwnedStock.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareOwnedStockRegister());
beforeEach(prepareOwnedStockInventory());

it('reviews amount-only partial refunds once and reverses rewards after the full refund', function (string $scenario): void {
    config(['pos_live.partial_refund_reward_review_enabled' => true]);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $snapshot['binding']['environment'] = 'live';
    $snapshot['customer'] = ['id' => $this->profile->id, 'name' => 'Ada Buyer', 'shopify_customer_id' => null];
    $snapshot['customer_rewards'] = ['enabled' => true, 'version' => str_repeat('a', 64), 'order_number' => 1,
        'member' => false, 'program' => [], 'rules' => ['enable_order_based_earning' => true,
            'enable_milestone_rewards' => true, 'first_order_reward_amount' => 3.50]];
    $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->update([
        'state' => 'succeeded', 'attempt_id' => 'fixture-payment-operation', 'snapshot' => $this->store->encrypt($snapshot),
        'snapshot_hash' => \App\Services\PaymentsCore\Contract::hash($snapshot),
    ]);
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->firstOrFail();
    $payment = ['id' => $sale->attempt_id, 'kind' => 'payment', 'state' => 'succeeded', 'sale_id' => $sale->id,
        'provider_id' => 'fixture-provider-payment', 'request_id' => $sale->payment_request_id,
        'amount_minor' => (int) $sale->amount_minor, 'binding' => $snapshot['binding']];
    $partial = ['id' => 'fixture-refund-one', 'kind' => 'refund', 'state' => 'succeeded', 'original_id' => $sale->attempt_id,
        'original_provider_id' => $payment['provider_id'], 'provider_id' => 'fixture-provider-refund-one', 'amount_minor' => 500];
    $remainder = [...$partial, 'id' => 'fixture-refund-two', 'provider_id' => 'fixture-provider-refund-two', 'amount_minor' => 570];
    $journal = \Mockery::mock(\App\Services\PaymentsCore\PaymentJournal::class);
    $journal->shouldReceive('get')->andReturnUsing(fn ($tenant, $id) => match ($id) {
        $payment['id'] => $payment, $partial['id'] => $partial, $remainder['id'] => $remainder,
        default => throw new \RuntimeException('Unexpected fixture operation'),
    });
    app()->instance(\App\Services\PaymentsCore\PaymentJournal::class, $journal);
    $rewards = app(\App\Services\Pos\PosCustomerRewards::class);
    if ($scenario !== 'unawarded') {
        $rewards->apply($sale);
    }
    expect((float) (\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->value('balance') ?? 0))
        ->toBe($scenario === 'unawarded' ? 0.0 : 3.50);

    app(\App\Services\Pos\PosService::class)->enqueue($this->tenant->id, $sale->id, 'customer_refund_fixture', ['operation_id' => $partial['id']]);
    $scope = ['tenant_id' => $this->tenant->id, 'register' => $this->store->rows('registers', $this->tenant->id)->firstOrFail()];
    app(\App\Services\Pos\PosOutbox::class)->drainSale($scope, $sale->id);
    $effect = $this->store->rows('outbox', $this->tenant->id)->where('sale_id', $sale->id)->where('effect_key', 'customer_refund_fixture')->firstOrFail();
    expect($effect->state)->toBe('review')->and($effect->error_code)->toBe('customer_rewards_refund_allocation_review')
        ->and((float) (\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->value('balance') ?? 0))
        ->toBe($scenario === 'unawarded' ? 0.0 : 3.50);
    expect(fn () => $rewards->apply($sale, $partial))->toThrow(\App\Services\Pos\PosException::class, 'customer_rewards_refund_allocation_review');
    expect($this->store->rows('events', $this->tenant->id)->where('sale_id', $sale->id)->where('code', 'customer_refund_allocation_review')->count())->toBe(1);
    config(['pos_live.partial_refund_reward_review_enabled' => false]);
    app(\App\Services\Pos\PosOutbox::class)->drainSale($scope, $sale->id);
    expect($this->store->rows('outbox', $this->tenant->id)->where('id', $effect->id)->value('state'))->toBe('review')
        ->and((float) (\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->value('balance') ?? 0))
        ->toBe($scenario === 'unawarded' ? 0.0 : 3.50);
    config(['pos_live.partial_refund_reward_review_enabled' => true]);

    if ($scenario === 'spent') {
        \App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->update(['balance' => 0]);
        expect(fn () => $rewards->apply($sale, $remainder))->toThrow(\App\Services\Pos\PosException::class, 'customer_rewards_shortfall_review');
        expect($this->store->rows('outbox', $this->tenant->id)->where('id', $effect->id)->value('state'))->toBe('review')
            ->and($this->store->rows('events', $this->tenant->id)->where('sale_id', $sale->id)->where('code', 'customer_rewards_shortfall')->count())->toBe(1);
        \App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->update(['balance' => 3.50]);
    }
    $rewards->apply($sale, $remainder);
    expect(\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->first()->balance)->toBe(0.0)
        ->and($this->store->rows('outbox', $this->tenant->id)->where('id', $effect->id)->value('state'))->toBe('completed')
        ->and($this->store->rows('events', $this->tenant->id)->where('sale_id', $sale->id)->where('code', 'customer_refund_review_superseded')->count())->toBe(1)
        ->and(\App\Models\CandleCashTransaction::where('marketing_profile_id', $this->profile->id)->where('source', 'everbranch_pay')->count())
        ->toBe($scenario === 'unawarded' ? 0 : 2);
})->with(['available', 'spent', 'unawarded']);

it('confirms partial and full Square refunds without returning merchandise to stock', function (string $association): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Durable refund journal requires disposable MySQL.');
    }
    if ($association !== 'unassociated') {
        ownedStockRewardsProgram($this);
    }
    $quote = ownedStockComplete($this);
    $associationUrl = $this->base.'/sales/'.$quote['sale_id'].'/receipt/customer';
    $customer = ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $this->profile->id];
    if (in_array($association, ['before', 'spent'], true)) {
        $this->postJson($associationUrl, $customer)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
        expect(\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->first()->balance)->toBe(3.50);
        if ($association === 'spent') {
            \App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->update(['balance' => 0]);
        }
    }
    $refunds = [];
    Http::fake(['*/v2/refunds*' => function ($r) use (&$refunds) {
        if ($r->method() === 'POST') {
            $id = 'fixture_refund_'.count($refunds);
            $refunds[$id] = ['id' => $id, 'payment_id' => 'fixture_payment', 'location_id' => 'fixture_location',
                'reason' => $r['reason'], 'amount_money' => $r['amount_money'], 'status' => 'COMPLETED'];

            return Http::response(['refund' => ['id' => $id]]);
        }
        $id = basename(parse_url($r->url(), PHP_URL_PATH));

        return Http::response(isset($refunds[$id]) ? ['refund' => $refunds[$id]] : ['refunds' => array_values($refunds)]);
    }]);
    foreach ([500, 570] as $amount) {
        $input = ['request_id' => (string) Str::uuid(), 'amount_minor' => $amount, 'reason' => 'requested_by_customer'];
        $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/refunds', $input)->assertOk()->assertJsonPath('state', 'succeeded');
        $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/refunds', $input)->assertOk()->assertJsonPath('state', 'succeeded');
    }
    $this->getJson($this->base.'/sales/'.$quote['sale_id'].'/receipt')->assertOk()->assertJsonPath('refunded_minor', 1070);
    expect($refunds)->toHaveCount(2)->and($this->stock->listing($this->tenant->id, $this->pool)[0]['on_hand'])->toBe(1)
        ->and($this->stock->rows('movements', $this->tenant->id)->where('reason', 'sale')->count())->toBe(1);
    if ($association === 'after') {
        $this->postJson($associationUrl, $customer)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
    }
    if ($association !== 'unassociated') {
        expect(\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->first()->balance)->toBe(0.0);
        $expected = ['before' => 2, 'after' => 0, 'spent' => 1][$association];
        expect(\App\Models\CandleCashTransaction::where('marketing_profile_id', $this->profile->id)->where('source', 'everbranch_pay')->count())->toBe($expected);
    }
    if ($association === 'spent') {
        $this->getJson($this->base.'/sales/'.$quote['sale_id'].'/receipt')->assertOk()->assertJsonPath('customer_rewards_status', 'review_required');
    }
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'myshopify.com'));
})->with(['unassociated', 'before', 'after', 'spent']);

it('awards a guest purchase once after association and lets an owner resolve original-time eligibility review', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('The reference SQLite journal deliberately rejects live-mode collection; this integration runs in the MySQL gate.');
    }
    ownedStockRewardsProgram($this, true);
    $quote = ownedStockComplete($this);
    $url = $this->base.'/sales/'.$quote['sale_id'].'/receipt/customer';
    $input = ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $this->profile->id];
    $this->postJson($url, $input)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'review_required');
    expect(\App\Models\CandleCashTransaction::where('marketing_profile_id', $this->profile->id)->where('source', 'everbranch_pay')->count())->toBe(0);
    $review = ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $this->profile->id,
        'reward_evidence' => ['member_at_purchase' => false, 'prior_confirmed_orders' => 0, 'reason' => 'Fictional original purchase history reviewed']];
    $this->postJson($url, $review)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
    $this->postJson($url, $review)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
    expect(\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->first()->balance)->toBe(3.50)
        ->and(\App\Models\CandleCashTransaction::where('marketing_profile_id', $this->profile->id)->where('source', 'everbranch_pay')->count())->toBe(1);
    $view = app(\App\Services\Marketing\CustomerCommerceSnapshotService::class)->forProfile($this->profile, $this->tenant->id);
    expect(collect($view['purchases'])->where('channel', 'in_person'))->toHaveCount(1);
});

it('verifies prior in-person history before associating the next guest purchase and earns the second milestone once', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('This regression exercises committed MySQL journal boundaries.');
    }
    ownedStockRewardsProgram($this);
    $first = ownedStockComplete($this);
    $input = ['request_id' => (string) Str::uuid(), 'customer_profile_id' => $this->profile->id];
    $this->postJson($this->base.'/sales/'.$first['sale_id'].'/receipt/customer', $input)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
    $this->travel(2)->seconds();
    $this->selection['request_id'] = (string) Str::uuid();
    $second = ownedStockComplete($this, null, 'fixture_second_payment');
    $input['request_id'] = (string) Str::uuid();
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/receipt/customer', $input)->assertOk()->assertJsonPath('receipt.customer_rewards_status', 'processed');
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/receipt/customer', $input)->assertOk();
    expect(\App\Models\CandleCashBalance::where('marketing_profile_id', $this->profile->id)->first()->balance)->toBe(4.75)
        ->and(\App\Models\CandleCashTransaction::where('marketing_profile_id', $this->profile->id)->where('source', 'everbranch_pay')->count())->toBe(2);
});

it('parks an explicitly ended no-card interaction without financial cancellation and admits only a different sale', function (): void {
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first();
    Http::fake(['*/v2/payments?*' => Http::response(['payments' => []])]);
    $body = ['sdk_attempt_id' => $sale->sdk_attempt_id, 'sdk_flow_ended' => true, 'no_card_presented' => true];
    foreach (['sdk_flow_ended', 'no_card_presented'] as $key) {
        $this->postJson($this->base.'/sales/'.$sale->id.'/leave-for-review', [...$body, $key => false])->assertConflict();
    }
    $this->postJson($this->base.'/sales/'.$sale->id.'/leave-for-review', [...$body, 'sdk_attempt_id' => (string) Str::uuid()])->assertConflict();
    $this->withHeader('X-Pos-Device', 'other-device');
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    $this->postJson($this->base.'/sales/'.$sale->id.'/leave-for-review', $body)->assertNotFound();
    $this->withHeader('X-Pos-Device', 'fixture_device_1234');
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    for ($i = 0; $i < 2; $i++) {
        $this->postJson($this->base.'/sales/'.$sale->id.'/leave-for-review', $body)->assertOk()
            ->assertJsonPath('state', 'unknown')->assertJsonPath('parked_for_review', true)
            ->assertJsonPath('receipt_available', false)->assertJsonPath('stock_state', 'held');
    }
    expect($this->journal->get($this->tenant->id, $sale->attempt_id)['parked_for_review'])->toBeTrue()
        ->and($this->store->rows('events', $this->tenant->id)->where('code', 'payment_parked_for_review')->count())->toBe(1);
    $this->postJson($this->base.'/sales/'.$sale->id.'/collect')->assertOk()->assertJsonMissingPath('collection');
    $this->selection['request_id'] = (string) Str::uuid();
    $next = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $this->postJson($this->base.'/sales/'.$next['sale_id'].'/collect')->assertOk()->assertJsonPath('state', 'unknown');
    ownedStockComplete($this, $quote);
    $this->postJson($this->base.'/sales/'.$sale->id.'/leave-for-review', $body)->assertOk()->assertJsonPath('state', 'succeeded')->assertJsonPath('parked_for_review', false);
    expect(DB::table('orders')->where('tenant_id', $this->tenant->id)->count())->toBe(0);
});

it('keeps two mixes of one bundle distinct while pricing, discounting and reserving shared stock', function (): void {
    $parent = bin2hex(random_bytes(16));
    $other = bin2hex(random_bytes(16));
    foreach ([$parent => ['Bundle', 2500], $other => ['Other candle', 1000]] as $id => [$title, $price]) {
        $this->stock->rows('items', $this->tenant->id)->insert(['id' => $id, 'tenant_id' => $this->tenant->id, 'title' => $title,
            'sku' => $id, 'product_key' => $id, 'unit_amount_minor' => $price, 'revision' => str_repeat('e', 64)]);
    }
    $this->stock->count($this->tenant->id, 'multiple-mix-count', $this->actor->id, $this->pool,
        [$this->item => 4, $other => 4], 'opening_count');
    app(\App\Services\Inventory\StockBundles::class)->review($this->tenant->id, 'multiple-mix-review', $this->actor->id,
        $parent, 3, [$this->item, $other], str_repeat('e', 64));
    $catalog = collect($this->getJson($this->base.'/catalog')->assertOk()->json('items'))->keyBy('item_id');
    $firstId = bin2hex(random_bytes(16));
    $secondId = bin2hex(random_bytes(16));
    $first = ['item_id' => $parent, 'line_id' => $firstId, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'],
        'components' => [['item_id' => $this->item, 'quantity' => 3, 'revision' => $catalog[$this->item]['revision']]]];
    $second = ['item_id' => $parent, 'line_id' => $secondId, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'],
        'components' => [['item_id' => $other, 'quantity' => 3, 'revision' => $catalog[$other]['revision']]]];
    $offers = configureCheckoutOffers($this);
    $input = ['request_id' => (string) Str::uuid(), 'items' => [$first, $second, $this->selection['items'][0]],
        'checkout_rules_version' => $offers['checkout_rules_version'],
        'discounts' => [['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $firstId, 'quantity' => 1]]];
    $ambiguous = $input;
    $ambiguous['request_id'] = (string) Str::uuid();
    $ambiguous['discounts'][0]['item_id'] = $parent;
    $this->postJson($this->base.'/quotes', $ambiguous)->assertStatus(422)->assertJsonPath('error.code', 'checkout_discount_line_ambiguous');
    $duplicate = $input;
    $duplicate['request_id'] = (string) Str::uuid();
    $duplicate['items'][1]['line_id'] = $firstId;
    $this->postJson($this->base.'/quotes', $duplicate)->assertStatus(422);
    $stale = $input;
    $stale['request_id'] = (string) Str::uuid();
    $stale['items'][1]['revision'] = str_repeat('0', 64);
    $this->postJson($this->base.'/quotes', $stale)->assertConflict()->assertJsonPath('error.code', 'catalog_changed');
    $insufficient = $input;
    $insufficient['request_id'] = (string) Str::uuid();
    $insufficient['items'][2]['quantity'] = 2;
    $this->postJson($this->base.'/quotes', $insufficient)->assertConflict()->assertJsonPath('error.code', 'stock_unavailable');
    expect($this->store->rows('sales', $this->tenant->id)->count())->toBe(0);
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 6313)->json();
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('sale_id', $quote['sale_id']);
    $this->getJson($this->base.'/sales/'.$quote['sale_id'])->assertOk()
        ->assertJsonPath('lines.0.line_id', $firstId)->assertJsonPath('lines.1.line_id', $secondId)
        ->assertJsonPath('lines.0.components.0.quantity', 3)->assertJsonPath('lines.1.components.0.quantity', 3);
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['display'], 'line_id'))->toBe([$firstId, $secondId, $this->item])
        ->and(array_column($snapshot['terms']['display'], 'discount_minor'))->toBe([100, 0, 0])
        ->and($snapshot['terms']['stock'])->toBe([$this->item => 4, $other => 3]);
    $edited = $input;
    $edited['items'][0]['components'] = [
        ['item_id' => $this->item, 'quantity' => 2, 'revision' => $catalog[$this->item]['revision']],
        ['item_id' => $other, 'quantity' => 1, 'revision' => $catalog[$other]['revision']],
    ];
    $this->postJson($this->base.'/quotes', $edited)->assertConflict()->assertJsonPath('error.code', 'request_conflict');
    $this->postJson($this->base.'/requests/'.$input['request_id'].'/discard', [])->assertOk()->assertJsonPath('discarded', true);
    $edited['request_id'] = (string) Str::uuid();
    $next = $this->postJson($this->base.'/quotes', $edited)->assertOk()->assertJsonPath('amount_minor', 6313)->json();
    expect($next['sale_id'])->not->toBe($quote['sale_id']);
    $this->getJson($this->base.'/sales/'.$next['sale_id'])->assertOk()
        ->assertJsonPath('lines.0.line_id', $firstId)->assertJsonPath('lines.1.line_id', $secondId)
        ->assertJsonPath('lines.0.components.0.quantity', 2)->assertJsonPath('lines.1.components.0.quantity', 3);
    $saved = $this->store->rows('sales', $this->tenant->id)->where('id', $next['sale_id'])->first();
    expect($saved->attempt_id)->toBeNull()->and($saved->descriptor_issued_at)->toBeNull();
});

it('checks each Shopify-priced bundle line and rejects wrong aggregate tax totals', function (): void {
    $parent = bin2hex(random_bytes(16));
    $other = bin2hex(random_bytes(16));
    foreach ([$parent => ['Bundle', 2500], $other => ['Other candle', 1000]] as $id => [$title, $price]) {
        $this->stock->rows('items', $this->tenant->id)->insert(['id' => $id, 'tenant_id' => $this->tenant->id, 'title' => $title,
            'sku' => $id, 'product_key' => $id, 'unit_amount_minor' => $price, 'revision' => str_repeat('e', 64)]);
    }
    $this->stock->count($this->tenant->id, 'shopify-mixes-count', $this->actor->id, $this->pool,
        [$this->item => 3, $other => 3], 'opening_count');
    app(\App\Services\Inventory\StockBundles::class)->review($this->tenant->id, 'shopify-mixes-review', $this->actor->id,
        $parent, 3, [$this->item, $other], str_repeat('e', 64));
    $offers = configureCheckoutOffers($this);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $this->tenant->id, 'store_key' => 'mix-test-'.$this->tenant->id,
        'shop_domain' => 'mix-test-'.$this->tenant->id.'.myshopify.com', 'access_token' => 'fixture-token']);
    $parentVariant = 'gid://shopify/ProductVariant/301';
    foreach ([$parent => [$parentVariant, 2500], $this->item => ['gid://shopify/ProductVariant/302', 1000], $other => ['gid://shopify/ProductVariant/303', 1000]] as $id => [$variant, $price]) {
        $this->stock->rows('provider_items', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'store_id' => $shop->id,
            'item_id' => $id, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301', 'unit_amount_minor' => $price, 'revision' => str_repeat('e', 64)]);
    }
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['shopify'] = ['store_id' => $shop->id, 'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $this->store->rows('registers', $this->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $this->store->encrypt($settings)]);
    $catalog = collect($this->getJson($this->base.'/catalog')->assertOk()->json('items'))->keyBy('item_id');
    $firstId = bin2hex(random_bytes(16));
    $secondId = bin2hex(random_bytes(16));
    $input = ['request_id' => (string) Str::uuid(), 'items' => [
        ['item_id' => $parent, 'line_id' => $firstId, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'],
            'components' => [['item_id' => $this->item, 'quantity' => 3, 'revision' => $catalog[$this->item]['revision']]]],
        ['item_id' => $parent, 'line_id' => $secondId, 'quantity' => 1, 'revision' => $catalog[$parent]['revision'],
            'components' => [['item_id' => $other, 'quantity' => 3, 'revision' => $catalog[$other]['revision']]]],
    ], 'checkout_rules_version' => $offers['checkout_rules_version'],
        'discounts' => [['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $firstId, 'quantity' => 1]]];
    $received = [];
    $wrong = true;
    Http::fake(['https://mix-test-*.myshopify.com/*' => function ($request) use (&$received, &$wrong, $parentVariant) {
        $received = $request['variables']['input'];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

        return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
            'taxesIncluded' => false, 'totalPriceSet' => $money('52.43'), 'totalTaxSet' => $money('3.43'),
            'lineItems' => [
                ['variant' => ['id' => $parentVariant], 'quantity' => 1, 'originalUnitPriceSet' => $money('25.00'), 'discountedTotalSet' => $money($wrong ? '23.00' : '24.00')],
                ['variant' => ['id' => $parentVariant], 'quantity' => 1, 'originalUnitPriceSet' => $money('25.00'), 'discountedTotalSet' => $money($wrong ? '26.00' : '25.00')],
            ],
        ]]]]);
    }]);
    $this->postJson($this->base.'/quotes', $input)->assertStatus(409)->assertJsonPath('error.code', 'total_changed');
    expect($this->store->rows('sales', $this->tenant->id)->count())->toBe(0);
    $wrong = false;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 5243)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect($received['lineItems'])->toHaveCount(2)->and($received['lineItems'][0]['appliedDiscount']['value'])->toBe(1)
        ->and($received['lineItems'][1])->not->toHaveKey('appliedDiscount')
        ->and(array_column($snapshot['terms']['display'], 'line_id'))->toBe([$firstId, $secondId])
        ->and($snapshot['terms']['stock'])->toBe([$this->item => 3, $other => 3]);
});

it('requires complete fresh Square coverage before a refund allocation can be reviewed', function (string $scenario): void {
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $snapshot['binding']['environment'] = 'live';
    $this->store->rows('connections', $this->tenant->id)->where('id', $this->connection)->update(['environment' => 'production']);
    $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->update(['state' => 'succeeded',
        'attempt_id' => 'fixture-payment-operation', 'snapshot' => $this->store->encrypt($snapshot),
        'snapshot_hash' => \App\Services\PaymentsCore\Contract::hash($snapshot)]);
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->firstOrFail();
    $operation = ['id' => $sale->attempt_id, 'kind' => 'payment', 'state' => 'succeeded', 'sale_id' => $sale->id,
        'provider_id' => 'fixture-payment', 'request_id' => $sale->payment_request_id, 'amount_minor' => (int) $sale->amount_minor,
        'currency' => 'usd', 'binding' => $snapshot['binding']];
    $journal = \Mockery::mock(\App\Services\PaymentsCore\PaymentJournal::class);
    $journal->shouldReceive('get')->andReturn($operation);
    app()->instance(\App\Services\PaymentsCore\PaymentJournal::class, $journal);
    $payment = ['id' => 'fixture-payment', 'status' => 'COMPLETED', 'source_type' => 'CARD', 'reference_id' => $sale->payment_request_id,
        'location_id' => 'fixture_location', 'amount_money' => ['amount' => 1070, 'currency' => 'USD'],
        'total_money' => ['amount' => 1070, 'currency' => 'USD'], 'refunded_money' => ['amount' => 500, 'currency' => 'USD'],
        'refund_ids' => ['fixture-refund']];
    $refund = ['id' => 'fixture-refund', 'payment_id' => 'fixture-payment', 'location_id' => 'fixture_location',
        'status' => 'COMPLETED', 'destination_type' => 'SQUARE_GIFT_CARD', 'amount_money' => ['amount' => 500, 'currency' => 'USD']];
    if ($scenario === 'missing') {
        unset($payment['refund_ids']);
    } elseif ($scenario === 'pending') {
        $refund['status'] = 'PENDING';
    } elseif ($scenario === 'mismatch') {
        $refund['amount_money']['amount'] = 499;
    } elseif ($scenario === 'wrong_payment') {
        $refund['payment_id'] = 'different-payment';
    } elseif ($scenario === 'old_api') {
        config(['pos_live.square_api_version' => '2024-08-20']);
    }
    $reads = 0;
    Http::fake(['*/v2/payments/fixture-payment' => function () use (&$reads, $payment, $scenario) {
        $reads++;
        if ($scenario === 'changed' && $reads === 2) {
            $payment['refunded_money']['amount'] = 600;
        }

        return Http::response(['payment' => $payment]);
    }, '*/v2/refunds/fixture-refund' => Http::response(['refund' => $refund])]);
    $coverage = app(\App\Services\Pos\PosRefundCoverage::class);
    if ($scenario === 'cross_method') {
        $result = $coverage->verify($sale);
        expect($result['refunded_minor'])->toBe(500)->and($result['refunds'])->toBe(['fixture-refund' => 500])
            ->and(strlen($result['fingerprint']))->toBe(64);
    } else {
        expect(fn () => $coverage->verify($sale))->toThrow(\App\Services\Pos\PosException::class, 'square_refund_coverage_requires_review');
    }
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
})->with(['cross_method', 'missing', 'pending', 'mismatch', 'wrong_payment', 'old_api', 'changed']);
