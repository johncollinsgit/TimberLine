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

function prepareOwnedStockRegister(): Closure
{
    return function (): void {
        Http::preventStrayRequests();
        $this->tenant = Tenant::create(['name' => 'Fictional POS shop', 'slug' => 'pos-fixture-'.Str::lower(Str::random(8)), 'status' => 'active']);
        $this->actor = User::factory()->create(['email' => 'pos-stock-'.Str::uuid().'@example.invalid', 'is_active' => true, 'email_verified_at' => now()]);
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
        $this->profile = \App\Models\MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Ada', 'last_name' => 'Buyer', 'email' => 'ada@example.invalid']);
        $this->selection = ['customer_profile_id' => $this->profile->id, 'request_id' => (string) Str::uuid(), 'items' => [['item_id' => $this->item, 'quantity' => 1, 'revision' => str_repeat('d', 64)]]];
    };
}

function configureCheckoutOffers($test): array
{
    $rules = [
        ['id' => 'addon', 'name' => 'Add-on', 'kind' => 'addon', 'value' => 800, 'scopes' => ['item'], 'channels' => ['in_person'], 'active' => true, 'eligible_item_ids' => [$test->item], 'requires_other_item' => true],
        ['id' => 'fixed', 'name' => 'Item discount', 'kind' => 'fixed', 'value' => 100, 'scopes' => ['item'], 'channels' => ['in_person'], 'active' => true],
        ['id' => 'percent', 'name' => 'Sale discount', 'kind' => 'percent', 'value' => 1000, 'scopes' => ['sale'], 'channels' => ['in_person'], 'active' => true],
    ];
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->insert(['tenant_id' => $test->tenant->id, 'rules' => json_encode($rules),
        'version' => $version, 'updated_by' => $test->actor->id, 'created_at' => now(), 'updated_at' => now()]);
    $register = $test->store->rows('registers', $test->tenant->id)->first();
    $settings = $test->store->decrypt($register->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt($settings)]);
    config(['pos_live.checkout_rules_enabled' => true]);

    return ['checkout_rules_version' => $version, 'addons' => [['rule_id' => 'addon', 'item_id' => $test->item, 'quantity' => 1]],
        'discounts' => [['rule_id' => 'fixed', 'scope' => 'item', 'item_id' => $test->item], ['rule_id' => 'percent', 'scope' => 'sale']]];
}

function configureProtectedAddon($test, int $fixed = 100, bool $allowAdditionalDiscounts = false): array
{
    $offers = configureCheckoutOffers($test);
    $row = DB::table('tenant_commerce_rule_sets')->where('tenant_id', $test->tenant->id)->first();
    $rules = json_decode($row->rules, true);
    $rules[0]['allow_additional_discounts'] = $allowAdditionalDiscounts;
    $rules[1]['value'] = $fixed;
    $rules[1]['scopes'] = ['item', 'sale'];
    $version = app(\App\Services\Pos\PosCommerceRules::class)->validate($rules)['version'];
    DB::table('tenant_commerce_rule_sets')->where('tenant_id', $test->tenant->id)->update(['rules' => json_encode($rules), 'version' => $version]);
    $row = $test->store->rows('registers', $test->tenant->id)->first();
    $settings = $test->store->decrypt($row->configuration);
    $settings['checkout_rules_reviewed_version'] = $version;
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt($settings)]);
    $offers['checkout_rules_version'] = $version;

    return $offers;
}

function prepareOwnedStockInventory(): Closure
{
    return function (): void {
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\StockSyncTenant::class]);
        config(['pos_live.owned_inventory_enabled' => true, 'pos_live.inventory_publication_enabled' => true]);
        $this->stock = app(\App\Services\Inventory\StockLedger::class);
        $this->pool = $this->stock->createPool($this->tenant->id, 'fixture-pool', $this->actor->id, 'Fictional shared stock', 'shared')['pool_id'];
        $this->item = bin2hex(random_bytes(16));
        $this->stock->rows('items', $this->tenant->id)->insert(['id' => $this->item, 'tenant_id' => $this->tenant->id,
            'sku' => 'STOCK-FIXTURE', 'title' => 'Fictional finished item', 'product_key' => 'stock-fixture',
            'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
        $this->stock->count($this->tenant->id, 'opening', $this->actor->id, $this->pool, [$this->item => 2], 'opening_count');
        $this->stock->bind($this->tenant->id, 'register-pool', $this->actor->id, 'pos', 'fixture_runtime:'.$this->register, $this->pool);
        $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
        $settings += ['commerce_adapter' => \App\Services\Pos\StockPosCommerce::VERSION, 'inventory_pool_id' => $this->pool, 'native_tax_reviewed' => true, 'native_tax_bps' => 700];
        $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
        $this->selection = ['request_id' => (string) Str::uuid(), 'items' => [['item_id' => $this->item, 'quantity' => 1, 'revision' => str_repeat('d', 64)]]];
    };
}

function ownedStockOnlineBinding($test): object
{
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $test->tenant->id, 'store_key' => 'stock-fixture-'.$test->tenant->id, 'shop_domain' => 'stock-'.$test->tenant->id.'.myshopify.com',
        'access_token' => 'fixture-shopify-token', 'scopes' => 'read_inventory,write_inventory,read_products']);
    $test->stock->rows('provider_items', $test->tenant->id)->insert(['tenant_id' => $test->tenant->id, 'store_id' => $shop->id,
        'item_id' => $test->item, 'variant_id' => 'gid://shopify/ProductVariant/101', 'inventory_item_id' => 'gid://shopify/InventoryItem/201',
        'inventory_policy' => 'DENY', 'location_id' => 'gid://shopify/Location/301', 'acknowledged_quantity' => 2, 'acknowledged_version' => 1]);
    $test->stock->bind($test->tenant->id, 'online-pool', $test->actor->id, 'shopify', (string) $shop->id, $test->pool,
        ['opening_reviewed_at' => now()->toIso8601String(), 'cutover_at' => now()->subHour()->toIso8601String(), 'location_id' => 'gid://shopify/Location/301'], true);

    $test->shopKey = $shop->store_key;

    return $shop;
}

function ownedStockReviewedEventTax($test): array
{
    config(['pos_live.tax_location_management_enabled' => true]);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $test->tenant->id, 'store_key' => 'tax-event-'.$test->tenant->id,
        'shop_domain' => 'tax-event-'.$test->tenant->id.'.myshopify.com', 'access_token' => 'fixture-token']);
    $variant = 'gid://shopify/ProductVariant/101';
    $test->stock->rows('provider_items', $test->tenant->id)->insert(['tenant_id' => $test->tenant->id, 'store_id' => $shop->id,
        'item_id' => $test->item, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301',
        'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
    $test->stock->rows('pools', $test->tenant->id)->where('id', $test->pool)->update(['kind' => 'show', 'event_key' => 'event:123']);
    $metadata = ['name' => 'Fictional show', 'address' => '123 Example St', 'city' => 'Columbus', 'state' => 'GA',
        'postal_code' => '31901', 'end_on' => now()->addDays(30)->format('Y-m-d')];
    $link = $test->stock->rows('event_links', $test->tenant->id)->insertGetId(['tenant_id' => $test->tenant->id,
        'event_id' => 123, 'provider' => 'manual', 'external_id' => 'tax-fixture', 'metadata' => json_encode($metadata),
        'reviewed_by' => $test->actor->id, 'created_at' => now(), 'updated_at' => now()]);
    $settings = $test->store->decrypt($test->store->rows('registers', $test->tenant->id)->first()->configuration);
    $settings['shopify'] = ['store_id' => $shop->id, 'shop_id' => 'gid://shopify/Shop/123',
        'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $test->store->rows('registers', $test->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $test->store->encrypt($settings)]);
    Http::fake([
        'https://tax-event-*.myshopify.com/*' => function ($request) use ($variant) {
            $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

            return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
                'taxesIncluded' => false, 'totalPriceSet' => $money('10.70'), 'totalTaxSet' => $money('0.70'),
                'lineItems' => [['variant' => ['id' => $variant], 'quantity' => 1,
                    'originalUnitPriceSet' => $money('10.00'), 'discountedTotalSet' => $money('10.00')]],
            ]]]]);
        },
        '*/v2/locations/fixture_location' => Http::response(['location' => ['id' => 'fixture_location', 'merchant_id' => 'fixture_merchant',
            'country' => 'US', 'currency' => 'USD', 'status' => 'ACTIVE', 'capabilities' => ['CREDIT_CARD_PROCESSING']]]),
        '*/v2/merchants/fixture_merchant' => Http::response(['merchant' => ['id' => 'fixture_merchant', 'status' => 'ACTIVE']]),
    ]);
    $locations = $test->getJson($test->base.'/tax-locations')->assertOk()->json();
    $candidate = $locations['locations'][0];
    $test->postJson($test->base.'/tax-locations/publish', ['key' => $candidate['key'], 'version' => $candidate['version'],
        'previous_version' => $locations['current_version'], 'valid_until' => now()->addDay()->utc()->format('Y-m-d\TH:i:s\Z'),
        'confirmed' => true])->assertOk();

    return [$link, $metadata];
}

function ownedStockComplete($test, ?array $existing = null, string $paymentId = 'fixture_payment'): array
{
    $quote = $existing ?? $test->postJson($test->base.'/quotes', $test->selection)->assertOk()->json();
    if ($existing === null) {
        $test->postJson($test->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk();
    }
    $sale = $test->store->rows('sales', $test->tenant->id)->where('id', $quote['sale_id'])->first();
    Http::fake(['*/v2/payments/'.$paymentId => Http::response(['payment' => ['id' => $paymentId, 'status' => 'COMPLETED',
        'reference_id' => $sale->payment_request_id, 'location_id' => 'fixture_location', 'source_type' => 'CARD',
        'amount_money' => ['amount' => 1070, 'currency' => 'USD'], 'total_money' => ['amount' => 1070, 'currency' => 'USD'],
        'card_details' => ['card' => ['card_brand' => 'VISA', 'last_4' => '1111', 'cardholder_name' => 'Card Receipt Name', 'fingerprint' => 'MUST_NOT_SAVE'],
            'entry_method' => 'CONTACTLESS', 'application_name' => 'VISA CREDIT', 'application_identifier' => 'A0000000031010']]])]);
    $test->postJson($test->base.'/sales/'.$sale->id.'/reconcile', ['payment_id' => $paymentId])->assertOk()->assertJsonPath('canonical_confirmation', true)->assertJsonPath('receipt_available', true);

    return $quote;
}

// Fictional live-mode fixtures exercise financial gates without provider traffic.
function ownedStockRewardsProgram($test, bool $multipliers = false): void
{
    config(['pos_live.square_environment' => 'production', 'pos_live.apple_team_id' => 'FICTIONALTEAM',
        'pos_live.distribution_verified' => true, 'pos_live.tap_entitlement_verified' => true,
        'pos_live.square_signature_verified' => true, 'pos_live.webhooks_verified' => true, 'cache.default' => 'database']);
    $test->withHeader('X-Pos-Build', 'fixture_build');
    $test->store->rows('connections', $test->tenant->id)->update(['environment' => 'production', 'acceptance_at' => now(), 'acceptance_build' => 'fixture_build']);
    $rules = ['first_order_reward_amount' => 3.50, 'event_rewards_enabled' => true, 'enable_milestone_rewards' => true,
        'enable_order_based_earning' => true, 'rewardable_channels' => 'show_issued_online_redeemed',
        'candle_club_multiplier_enabled' => $multipliers, 'candle_club_multiplier_value' => 2];
    foreach (['candle_cash_program_config' => ['redeem_increment_dollars' => 10, 'second_order_reward_amount' => 1.25], 'candle_cash_policy_config' => ['earning_rules' => $rules], 'candle_cash_access_state' => ['launch_state' => 'published', 'test_mode' => false]] as $key => $value) {
        \App\Models\TenantMarketingSetting::create(['tenant_id' => $test->tenant->id, 'key' => $key, 'value' => $value]);
    }
    $settings = $test->store->decrypt($test->store->rows('registers', $test->tenant->id)->first()->configuration);
    $settings['merchant_review'] = ['document_hash' => str_repeat('a', 64), 'markup_minor' => 0];
    $settings['customer_rewards'] = ['enabled' => true, 'threshold_mode' => 'highest_per_purchase',
        'policy_version' => app(\App\Services\Pos\PosCustomerRewards::class)->policy($test->tenant->id)['version']];
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt($settings)]);
}

function ownedStockRewardCredential($test): array
{
    ownedStockRewardsProgram($test);
    config(['pos_live.in_person_rewards_enabled' => true, 'pos_live.durable_start_claims_enabled' => true]);
    $policy = ['enabled' => true, 'max_minor' => 500, 'refund_policy' => 'restore_full_review_partial'];
    $program = app(\App\Services\Pos\PosCustomerRewards::class)->policy($test->tenant->id);
    $version = app(\App\Services\Pos\PosRewardRedemptionSettings::class)->version($policy, $program['version']);
    \App\Models\TenantMarketingSetting::create(['tenant_id' => $test->tenant->id, 'key' => \App\Services\Pos\PosRewardRedemptionSettings::SETTING_KEY,
        'value' => [...$policy, 'reviewed_version' => $version, 'reviewed_by' => $test->actor->id, 'reviewed_at' => now()->toIso8601String()]]);
    $register = $test->store->rows('registers', $test->tenant->id)->first();
    $settings = $test->store->decrypt($register->configuration);
    $settings['pos_candle_cash_reviewed_version'] = $version;
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt($settings)]);
    \App\Models\CandleCashBalance::create(['marketing_profile_id' => $test->profile->id, 'balance' => 10]);
    $link = \Tests\Support\PosVerifiedAccountFixture::create($test->profile);
    $accepted = ['max_minor' => 500, 'policy_version' => $version, 'disclosure_version' => \App\Services\Pos\PosRewardCustomerProof::DISCLOSURE_VERSION];

    return app(\App\Services\Pos\PosRewardCustomerProof::class)->issueForAuthenticatedProfile($test->profile, $accepted, $link);
}

function connectedEventRegister($test): void
{
    config(['pos_live.cash_enabled' => true, 'pos_live.staff_rewards_enabled' => true]);
    $register = $test->store->rows('registers', $test->tenant->id)->firstOrFail();
    $settings = $test->store->decrypt($register->configuration);
    $test->store->rows('registers', $test->tenant->id)->update(['configuration' => $test->store->encrypt([...$settings, 'cash_enabled' => true, 'staff_rewards_enabled' => true])]);
}
