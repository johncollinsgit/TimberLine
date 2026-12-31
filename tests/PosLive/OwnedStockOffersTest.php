<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/OwnedStock.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareOwnedStockRegister());
beforeEach(prepareOwnedStockInventory());

it('freezes server rules, taxes the discounted price and reserves both addon and ordinary units', function (): void {
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1637)->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    expect($snapshot['terms']['discount_minor'])->toBe(470)->and($snapshot['terms']['tax_minor'])->toBe(107)
        ->and($snapshot['terms']['rewardable_subtotal_minor'])->toBe(1530)
        ->and($snapshot['terms']['stock'][$this->item])->toBe(2)
        ->and($snapshot['terms']['checkout_rules_version'])->toBe($offers['checkout_rules_version']);
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('sale_id', $quote['sale_id']);
});

it('blocks a new collection if reviewed offers are disabled or changed after the quote', function (): void {
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $id = $quote['sale_id'];
    $before = $this->store->rows('sales', $this->tenant->id)->where('id', $id)->first()->snapshot_hash;
    config(['pos_live.checkout_rules_enabled' => false]);
    $this->postJson($this->base.'/sales/'.$id.'/collect', [])->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_unavailable');
    config(['pos_live.checkout_rules_enabled' => true]);
    $row = DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->first();
    $rules = json_decode($row->rules, true);
    $rules[1]['value'] = 200;
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->update(['rules' => json_encode($rules), 'version' => $version]);
    $this->postJson($this->base.'/sales/'.$id.'/collect', [])->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_review_required');
    $register = $this->store->rows('registers', $this->tenant->id)->first();
    $settings = $this->store->decrypt($register->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->postJson($this->base.'/sales/'.$id.'/collect', [])->assertStatus(409)->assertJsonPath('error.code', 'checkout_rules_changed');
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $id)->first();
    expect($sale->attempt_id)->toBeNull()->and($sale->descriptor_issued_at)->toBeNull()->and($sale->snapshot_hash)->toBe($before);
});

it('serializes rule changes and offer collection with the database tenant lock', function (): void {
    config(['cache.default' => 'database']);
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $rules = app(\App\Services\Pos\PosCommerceRuleStore::class);
    $scope = ['tenant_id' => $this->tenant->id, 'actor_id' => $this->actor->id, 'admin' => true];
    $existing = $rules->get($scope);
    $changed = $existing['rules'][1];
    $changed['value'] = 200;
    $held = \Illuminate\Support\Facades\Cache::lock($rules->lockKey($this->tenant->id), 30);
    expect($held->get())->toBeTrue();
    try {
        expect(fn () => $rules->save($scope, $changed, $existing['version']))
            ->toThrow(\App\Services\Pos\PosException::class, 'checkout_rules_busy');
        $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])
            ->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_busy');
        $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first();
        expect($sale->attempt_id)->toBeNull()->and($sale->descriptor_issued_at)->toBeNull()
            ->and($rules->get($scope)['version'])->toBe($existing['version']);
    } finally {
        $held->release();
    }
    expect($rules->save($scope, $changed, $existing['version'])['version'])->not->toBe($existing['version']);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])
        ->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_review_required');
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first();
    expect($sale->attempt_id)->toBeNull()->and($sale->descriptor_issued_at)->toBeNull();
});

it('does not activate draft offers or allow a standalone addon', function (): void {
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, ...$offers];
    $this->postJson($this->base.'/quotes', $input)->assertStatus(422)->assertJsonPath('error.code', 'checkout_addon_requires_purchase');
    $input['items'][0]['quantity'] = 2;
    config(['pos_live.checkout_rules_enabled' => false]);
    $this->postJson($this->base.'/quotes', $input)->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_unavailable');
    config(['pos_live.checkout_rules_enabled' => true]);
    $input['checkout_rules_version'] = str_repeat('0', 64);
    $this->postJson($this->base.'/quotes', $input)->assertStatus(409)->assertJsonPath('error.code', 'checkout_rules_changed');
    $input['checkout_rules_version'] = $offers['checkout_rules_version'];
    $register = $this->store->rows('registers', $this->tenant->id)->first();
    $settings = $this->store->decrypt($register->configuration);
    unset($settings['checkout_rules_reviewed_version']);
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->postJson($this->base.'/quotes', $input)->assertStatus(503)->assertJsonPath('error.code', 'checkout_rules_review_required');
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(2);
});

it('limits required add-ons across selections to one per regular product unit', function (): void {
    configureCheckoutOffers($this);
    $draft = DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->firstOrFail();
    $rules = json_decode($draft->rules, true, 512, JSON_THROW_ON_ERROR);
    $secondRule = $rules[0];
    $secondRule['id'] = 'other_addon';
    $secondRule['name'] = 'Other add-on';
    $rules[] = $secondRule;
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->update(['rules' => json_encode($rules), 'version' => $version]);
    $register = $this->store->rows('registers', $this->tenant->id)->firstOrFail();
    $settings = $this->store->decrypt($register->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $input = [...$this->selection, 'checkout_rules_version' => $version,
        'addons' => [
            ['rule_id' => 'addon', 'item_id' => $this->item, 'quantity' => 1],
            ['rule_id' => 'other_addon', 'item_id' => $this->item, 'quantity' => 1],
        ]];
    $input['items'][0]['quantity'] = 3; // One ordinary item cannot qualify two add-ons.
    $this->stock->count($this->tenant->id, 'more-units', $this->actor->id, $this->pool, [$this->item => 4], 'physical_count');
    $this->postJson($this->base.'/quotes', $input)->assertStatus(422)->assertJsonPath('error.code', 'checkout_addon_requires_purchase');
    $input['request_id'] = (string) Str::uuid();
    $input['items'][0]['quantity'] = 4;
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 3852);
});

it('does not count a custom amount or a bundle as a qualifying product for an add-on', function (): void {
    $offers = configureCheckoutOffers($this);
    $bundle = str_repeat('e', 32);
    $scope = ['tenant_id' => $this->tenant->id, 'register' => $this->store->rows('registers', $this->tenant->id)->firstOrFail()];
    $input = ['checkout_rules_version' => $offers['checkout_rules_version'], 'items' => [
        ['item_id' => $this->item, 'quantity' => 1], ['item_id' => $bundle, 'quantity' => 1],
    ], 'custom_charge' => ['description' => 'Other', 'amount_minor' => 500],
        'addons' => [['rule_id' => 'addon', 'item_id' => $this->item, 'quantity' => 1]]];
    $catalog = [$this->item => ['kind' => 'merchandise', 'unit_amount_minor' => 1000], $bundle => ['kind' => 'bundle', 'unit_amount_minor' => 2000]];
    expect(fn () => app(\App\Services\Pos\PosCheckoutOffers::class)->apply($scope, $input, $catalog, [$this->item => 1000, $bundle => 2000, 'custom' => 500]))
        ->toThrow(\App\Services\Pos\PosException::class, 'checkout_addon_requires_purchase');
});

it('applies repeated percentage discounts in their selected order', function (): void {
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, 'checkout_rules_version' => $offers['checkout_rules_version'],
        'discounts' => [['rule_id' => 'percent', 'scope' => 'sale'], ['rule_id' => 'percent', 'scope' => 'sale']]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 867)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([100, 90])
        ->and($snapshot['terms']['tax_minor'])->toBe(57);
});

it('targets selected units in order, including a mixed regular and addon variant', function (): void {
    $offers = configureCheckoutOffers($this);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $input['discounts'] = [
        ['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $this->item, 'quantity' => 1],
        ['rule_id' => 'percent', 'scope' => 'sale'],
        ['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $this->item, 'quantity' => 1],
    ];
    $invalid = $input;
    $invalid['discounts'][0]['quantity'] = 3;
    $this->postJson($this->base.'/quotes', $invalid)->assertStatus(422)->assertJsonPath('error.code', 'checkout_discount_invalid');
    $invalid = $input;
    $invalid['discounts'][1]['quantity'] = 1;
    $this->postJson($this->base.'/quotes', $invalid)->assertStatus(422)->assertJsonPath('error.code', 'checkout_discount_invalid');
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1530)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([200, 100, 170, 100])
        ->and($snapshot['terms']['tax_minor'])->toBe(100)->and($snapshot['terms']['rewardable_subtotal_minor'])->toBe(1430)
        ->and($snapshot['terms']['applied_offers'][1]['quantity'])->toBe(1)
        ->and($snapshot['terms']['display'][0]['unit_net_minor'])->toBe([710, 720]);
});

it('sends exact selected-unit discounts to Shopify tax calculation', function (): void {
    $offers = configureCheckoutOffers($this);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $this->tenant->id, 'store_key' => 'unit-test-'.$this->tenant->id,
        'shop_domain' => 'unit-test-'.$this->tenant->id.'.myshopify.com', 'access_token' => 'fixture-token']);
    $variant = 'gid://shopify/ProductVariant/101';
    $this->stock->rows('provider_items', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'store_id' => $shop->id,
        'item_id' => $this->item, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301',
        'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['shopify'] = ['store_id' => $shop->id, 'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $this->store->rows('registers', $this->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $this->store->encrypt($settings)]);
    $received = [];
    Http::fake(['https://unit-test-*.myshopify.com/*' => function ($request) use (&$received, $variant) {
        $received = $request['variables']['input'];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

        return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
            'taxesIncluded' => false, 'totalPriceSet' => $money('20.33'), 'totalTaxSet' => $money('1.33'),
            'lineItems' => [
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('9.00')],
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('10.00')],
            ],
        ]]]]);
    }]);
    $input = [...$this->selection, 'checkout_rules_version' => $offers['checkout_rules_version'],
        'discounts' => [['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $this->item, 'quantity' => 1]]];
    $input['items'][0]['quantity'] = 2;
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 2033);
    expect($received['lineItems'])->toHaveCount(2)->and($received['lineItems'][0]['quantity'])->toBe(1)
        ->and($received['lineItems'][0]['appliedDiscount']['value'])->toBe(1)
        ->and($received['lineItems'][1]['quantity'])->toBe(1)->and($received['lineItems'][1])->not->toHaveKey('appliedDiscount');
});

it('only exposes reviewed in-person rules to assigned cashiers', function (): void {
    $offers = configureCheckoutOffers($this);
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->store->rows('assignments', $this->tenant->id)->update(['role' => 'cashier']);
    $available = $this->getJson($this->base.'/checkout-rules/available')->assertOk()->assertJsonPath('version', $offers['checkout_rules_version'])->json('rules');
    expect(array_column($available, 'id'))->toBe(['addon', 'fixed', 'percent']);
    $this->getJson($this->base.'/checkout-rules')->assertStatus(403);
    config(['pos_live.checkout_rules_enabled' => false]);
    $this->getJson($this->base.'/checkout-rules/available')->assertOk()->assertJsonPath('rules', [])->assertJsonPath('version', null);
});

it('discounts a typed amount before calculating tax without treating it as rewardable merchandise', function (): void {
    $offers = configureCheckoutOffers($this);
    $register = $this->store->rows('registers', $this->tenant->id)->first();
    $settings = $this->store->decrypt($register->configuration);
    $settings += ['custom_amount_enabled' => true, 'custom_taxable' => true, 'custom_taxable_reviewed' => true];
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $input = ['request_id' => (string) Str::uuid(), 'checkout_rules_version' => $offers['checkout_rules_version'],
        'custom_charge' => ['description' => 'Custom amount', 'amount_minor' => 1000],
        'discounts' => [['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => 'custom'], ['rule_id' => 'percent', 'scope' => 'sale']]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 867)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect($snapshot['terms']['discount_minor'])->toBe(190)->and($snapshot['terms']['tax_minor'])->toBe(57)
        ->and($snapshot['terms']['rewardable_subtotal_minor'])->toBe(0)->and($snapshot['terms']['stock'])->toBe([]);
});

it('sends per-unit allocated offers to Shopify and verifies discounted tax totals', function (): void {
    $offers = configureCheckoutOffers($this);
    $row = DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->first();
    $rules = json_decode($row->rules, true);
    $rules[1]['value'] = 101;
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->update(['rules' => json_encode($rules), 'version' => $version]);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $this->tenant->id, 'store_key' => 'offer-test-'.$this->tenant->id,
        'shop_domain' => 'offer-test-'.$this->tenant->id.'.myshopify.com', 'access_token' => 'fixture-token']);
    $variant = 'gid://shopify/ProductVariant/101';
    $this->stock->rows('provider_items', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'store_id' => $shop->id,
        'item_id' => $this->item, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301',
        'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $settings['shopify'] = ['store_id' => $shop->id, 'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $this->store->rows('registers', $this->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $this->store->encrypt($settings)]);
    $received = [];
    $wrong = true;
    Http::fake(['https://offer-test-*.myshopify.com/*' => function ($request) use (&$received, &$wrong, $variant) {
        $received = $request['variables']['input'];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

        return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
            'taxesIncluded' => false, 'totalPriceSet' => $money('16.36'), 'totalTaxSet' => $money('1.07'),
            'lineItems' => [
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('7.64')],
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money($wrong ? '7.66' : '7.65')],
            ],
        ]]]]);
    }]);
    $input = [...$this->selection, ...$offers, 'checkout_rules_version' => $version];
    $input['items'][0]['quantity'] = 2;
    $this->postJson($this->base.'/quotes', $input)->assertStatus(409)->assertJsonPath('error.code', 'total_changed');
    expect($this->stock->listing($this->tenant->id, $this->pool)[0]['available_quantity'])->toBe(2);
    $wrong = false;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1636)->json();
    expect($received['acceptAutomaticDiscounts'])->toBeFalse()->and($received['lineItems'])->toHaveCount(2)
        ->and($received['lineItems'][0]['appliedDiscount']['value'])->toBe(2.35)
        ->and($received['lineItems'][1]['appliedDiscount']['value'])->toBe(2.36);
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect($snapshot['terms']['discount_minor'])->toBe(471)->and($snapshot['terms']['tax_minor'])->toBe(107);
});

it('protects the add-on unit while ordered item and sale discounts affect the regular unit and tax', function (): void {
    $offers = configureProtectedAddon($this);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $input['discounts'][] = ['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $this->item, 'quantity' => 2];
    $input['discounts'][] = ['rule_id' => 'percent', 'scope' => 'sale'];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1540)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([200, 100, 90, 100, 71])
        ->and($snapshot['terms']['display'][0]['unit_net_minor'])->toBe([639, 800])
        ->and($snapshot['terms']['tax_minor'])->toBe(101);
});

it('allows an owner-configured add-on to receive later discounts when stacking is explicitly enabled', function (): void {
    $offers = configureProtectedAddon($this, 100, true);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1637)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([200, 100, 170]);
});

it('clamps sale and item discounts to regular units without discounting the protected add-on', function (): void {
    $offers = configureProtectedAddon($this, 5000);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $input['discounts'] = [['rule_id' => 'fixed', 'scope' => 'sale'],
        ['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $this->item, 'quantity' => 2],
        ['rule_id' => 'percent', 'scope' => 'sale']];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 856)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([200, 1000, 0, 0])
        ->and($snapshot['terms']['display'][0]['unit_net_minor'])->toBe([0, 800])
        ->and($snapshot['terms']['tax_minor'])->toBe(56);
});

it('records a zero sale discount when every unit is protected', function (): void {
    $offers = configureProtectedAddon($this);
    $row = DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->first();
    $rules = json_decode($row->rules, true);
    $rules[0]['requires_other_item'] = false;
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->where('tenant_id', $this->tenant->id)->update(['rules' => json_encode($rules), 'version' => $version]);
    $row = $this->store->rows('registers', $this->tenant->id)->first();
    $settings = $this->store->decrypt($row->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $input = [...$this->selection, ...$offers, 'checkout_rules_version' => $version,
        'discounts' => [['rule_id' => 'percent', 'scope' => 'sale']]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 856)->json();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect(array_column($snapshot['terms']['applied_offers'], 'amount_minor'))->toBe([200, 0])
        ->and($snapshot['terms']['display'][0]['unit_net_minor'])->toBe([800]);
});

it('sends separate protected add-on and regular prices to Shopify for tax calculation', function (): void {
    $offers = configureProtectedAddon($this);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $this->tenant->id, 'store_key' => 'protected-addon-'.$this->tenant->id,
        'shop_domain' => 'protected-addon-'.$this->tenant->id.'.myshopify.com', 'access_token' => 'fixture-token']);
    $variant = 'gid://shopify/ProductVariant/101';
    $this->stock->rows('provider_items', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'store_id' => $shop->id,
        'item_id' => $this->item, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301',
        'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['shopify'] = ['store_id' => $shop->id, 'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $this->store->rows('registers', $this->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $this->store->encrypt($settings)]);
    $received = [];
    Http::fake(['https://protected-addon-*.myshopify.com/*' => function ($request) use (&$received, $variant) {
        $received = $request['variables']['input'];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

        return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
            'taxesIncluded' => false, 'totalPriceSet' => $money('17.23'), 'totalTaxSet' => $money('1.13'),
            'lineItems' => [
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('8.10')],
                ['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('8.00')],
            ],
        ]]]]);
    }]);
    $input = [...$this->selection, ...$offers];
    $input['items'][0]['quantity'] = 2;
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 1723)->json();
    $values = array_column(array_column($received['lineItems'], 'appliedDiscount'), 'value');
    sort($values);
    expect($values)->toEqual([1.9, 2.0]);
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail());
    expect($snapshot['terms']['display'][0]['unit_net_minor'])->toBe([810, 800])
        ->and($snapshot['terms']['tax_minor'])->toBe(113);
});
