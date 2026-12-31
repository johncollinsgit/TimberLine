<?php

use App\Services\Pos\PosStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/OwnedStock.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareOwnedStockRegister());
beforeEach(prepareOwnedStockInventory());

it('atomically binds one capped reward to the original quote and taxes the discounted subtotal', function (): void {
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 535)->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $receiptRules = app(\App\Services\Pos\PosReceiptRewards::class)->forSale($sale, $snapshot)['rules'];
    expect(implode(' ', $receiptRules))->toContain('Use up to $5.00')->not->toContain('redeemed online');
    expect($snapshot['customer_rewards']['redemption'])->toBe('in_person_and_online');
    expect($snapshot['terms']['discount_minor'])->toBe(500)->and($snapshot['terms']['tax_minor'])->toBe(35)
        ->and($snapshot['terms']['pos_candle_cash']['profile_id'])->toBe($this->profile->id)
        ->and(json_encode($snapshot))->not->toContain($credential['qr_payload'])
        ->and(\App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(5.0)
        ->and(DB::table('pos_candle_cash_reservations')->where('sale_id', $sale->id)->count())->toBe(1);
    $this->travel(3)->minutes();
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('sale_id', $sale->id);
    expect(DB::table('pos_candle_cash_reservations')->where('sale_id', $sale->id)->count())->toBe(1);
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk();
    expect(\App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(10.0);
});

it('rolls back the quote and proof when the wallet cannot cover its authorized amount', function (): void {
    $credential = ownedStockRewardCredential($this);
    \App\Models\CandleCashBalance::find($this->profile->id)->update(['balance' => 1]);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $this->postJson($this->base.'/quotes', $input)->assertStatus(422)->assertJsonPath('error.code', 'reward_amount_unavailable');
    expect($this->store->rows('sales', $this->tenant->id)->where('request_id', $input['request_id'])->count())->toBe(0)
        ->and(DB::table('pos_candle_cash_reservations')->where('tenant_id', $this->tenant->id)->count())->toBe(0)
        ->and(app(\App\Services\Pos\PosRewardCustomerProof::class)->preview($this->tenant->id, $credential['qr_payload'])->sale_id)->toBeNull();
});

it('keeps a post-quote identity conflict from redirecting the reward hold or starting collection', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $originalHold = DB::table('pos_candle_cash_reservations')->where('sale_id', $quote['sale_id'])->first();
    $proof = DB::table('pos_reward_authorizations')->where('id', $originalHold->authorization_reference)->first();
    $link = \App\Models\MarketingProfileLink::findOrFail($proof->account_link_id);
    $gid = $link->source_meta['shopify_customer_gid'];
    $other = \App\Models\MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Other']);
    \App\Models\CandleCashBalance::create(['marketing_profile_id' => $other->id, 'balance' => 12]);
    // Simulate out-of-band database corruption; first-party mapping writers now reject this conflict.
    DB::table('customer_external_profiles')->insert(['tenant_id' => $this->tenant->id, 'marketing_profile_id' => $other->id,
        'provider' => 'shopify', 'integration' => 'shopify_customer', 'store_key' => 'retail',
        'external_customer_id' => basename($gid), 'external_customer_gid' => $gid]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertStatus(409)
        ->assertJsonPath('error.code', 'customer_identity_review_required')->assertJsonMissingPath('collection');
    expect((int) DB::table('pos_candle_cash_reservations')->where('id', $originalHold->id)->value('marketing_profile_id'))->toBe($this->profile->id)
        ->and((float) \App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(5.0)
        ->and((float) \App\Models\CandleCashBalance::find($other->id)->balance)->toBe(12.0)
        ->and(DB::table('pos_payment_start_claims')->where('sale_id', $quote['sale_id'])->count())->toBe(0);
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk();
    expect((float) \App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(10.0)
        ->and((float) \App\Models\CandleCashBalance::find($other->id)->balance)->toBe(12.0);
});

it('starts the original reward-discounted payment only once when the verified account remains current', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk()->assertJsonPath('collection.amount_minor', 535);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertOk()->assertJsonMissingPath('collection');
    expect(DB::table('pos_candle_cash_reservations')->where('sale_id', $quote['sale_id'])->value('state'))->toBe('held')
        ->and(DB::table('payment_core_operations')->where('sale_id', $quote['sale_id'])->where('kind', 'payment')->count())->toBe(1);
});

it('safely cancels a native preparation that stopped before the journal handoff', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $claim = app(\App\Services\Pos\PosPaymentStartClaim::class)->beginNativePreparation($this->tenant->id, $sale->id, $snapshot['terms']['pos_candle_cash']);
    expect($claim->state)->toBe('preparing_native_v1');
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk();
    expect(DB::table('pos_payment_start_claims')->where('id', $claim->id)->value('state'))->toBe('cancelled')
        ->and((float) \App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(10.0);
    $binding = \App\Services\PaymentsCore\MerchantBinding::restore($snapshot['binding']);
    $frozen = new \App\Services\PaymentsCore\SaleSnapshot($sale->id, 'usd', $snapshot['sale']['lines']);
    expect(fn () => $this->journal->handoffNative($binding, $frozen, $sale->payment_request_id, $claim->id))
        ->toThrow(DomainException::class, 'Native handoff is no longer available');
    expect(DB::table('payment_core_operations')->where('sale_id', $sale->id)->count())->toBe(0);
});

it('does not upgrade or cancel an earlier legacy starting claim', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $claims = app(\App\Services\Pos\PosPaymentStartClaim::class);
    $legacy = $claims->beginCollection($this->tenant->id, $quote['sale_id']);
    expect($legacy->state)->toBe('starting');
    expect(fn () => $claims->cancel($this->tenant->id, $quote['sale_id']))
        ->toThrow(\App\Services\Pos\PosException::class, 'payment_claim_conflict');
    expect(fn () => $claims->beginNativePreparation($this->tenant->id, $quote['sale_id']))
        ->toThrow(\App\Services\Pos\PosException::class, 'payment_claim_conflict');
    expect(DB::table('pos_payment_start_claims')->where('id', $legacy->id)->value('state'))->toBe('starting');
});

it('automatically expires an interrupted native preparation without releasing an issued payment', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $claim = app(\App\Services\Pos\PosPaymentStartClaim::class)->beginNativePreparation($this->tenant->id, $sale->id, $snapshot['terms']['pos_candle_cash']);
    $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->update(['expires_at' => now()->subMinute()]);
    app(\App\Services\Pos\PosService::class)->expireUnstarted($sale);
    expect(DB::table('pos_payment_start_claims')->where('id', $claim->id)->value('state'))->toBe('cancelled')
        ->and($this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->value('state'))->toBe('cancelled')
        ->and((float) \App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(10.0)
        ->and(DB::table('payment_core_operations')->where('sale_id', $sale->id)->count())->toBe(0);
});

it('keeps a lost native handoff response tied to its one original payment', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $claim = app(\App\Services\Pos\PosPaymentStartClaim::class)->beginNativePreparation($this->tenant->id, $sale->id);
    $scope = ['tenant_id' => $this->tenant->id, 'actor_id' => $this->actor->id,
        'register' => $this->store->rows('registers', $this->tenant->id)->firstOrFail()];
    $binding = \App\Services\PaymentsCore\MerchantBinding::restore($snapshot['binding']);
    $frozen = new \App\Services\PaymentsCore\SaleSnapshot($sale->id, 'usd', $snapshot['sale']['lines']);
    expect(fn () => $this->journal->handoffNative($binding, $frozen, $sale->payment_request_id, $claim->id))
        ->toThrow(DomainException::class, 'Native inventory reservation requires review');
    expect(DB::table('payment_core_operations')->where('sale_id', $sale->id)->count())->toBe(0);
    app(\App\Services\Pos\StockPosCommerce::class)->lockCollection($scope, $sale, $snapshot);
    $original = $this->journal->handoffNative($binding, $frozen, $sale->payment_request_id, $claim->id);
    // The response is considered lost: a retry may inspect but never return a replacement descriptor.
    $this->postJson($this->base.'/sales/'.$sale->id.'/collect', [])->assertOk()->assertJsonMissingPath('collection');
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertConflict();
    expect($original['state'])->toBe('unknown')
        ->and(DB::table('pos_payment_start_claims')->where('id', $claim->id)->value('state'))->toBe('handed_off')
        ->and(DB::table('payment_core_operations')->where('sale_id', $sale->id)->count())->toBe(1)
        ->and($this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->value('attempt_id'))->toBe($original['id']);
});

it('rolls back the entire native handoff when persistence fails before commit', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Atomic native handoff requires the durable MySQL journal.');
    }
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $claim = app(\App\Services\Pos\PosPaymentStartClaim::class)->beginNativePreparation($this->tenant->id, $sale->id);
    $scope = ['tenant_id' => $this->tenant->id, 'actor_id' => $this->actor->id,
        'register' => $this->store->rows('registers', $this->tenant->id)->firstOrFail()];
    app(\App\Services\Pos\StockPosCommerce::class)->lockCollection($scope, $sale, $snapshot);
    $realCrypt = app('encrypter');
    $crypt = Mockery::mock(\Illuminate\Contracts\Encryption\Encrypter::class);
    $crypt->shouldReceive('decrypt')->andReturnUsing(fn (...$args) => $realCrypt->decrypt(...$args));
    $crypt->shouldReceive('encrypt')->andReturnUsing(function ($value, $serialize = true) use ($realCrypt) {
        if ($value === '[]') {
            throw new RuntimeException('fictional late journal failure');
        }

        return $realCrypt->encrypt($value, $serialize);
    });
    $failing = new \App\Services\PaymentsCore\MySqlPaymentJournal(DB::connection(), $crypt);
    $binding = \App\Services\PaymentsCore\MerchantBinding::restore($snapshot['binding']);
    $frozen = new \App\Services\PaymentsCore\SaleSnapshot($sale->id, 'usd', $snapshot['sale']['lines']);
    expect(fn () => $failing->handoffNative($binding, $frozen, $sale->payment_request_id, $claim->id))
        ->toThrow(RuntimeException::class, 'fictional late journal failure');
    $current = $this->store->rows('sales', $this->tenant->id)->where('id', $sale->id)->firstOrFail();
    expect($current->attempt_id)->toBeNull()->and($current->descriptor_issued_at)->toBeNull()
        ->and(DB::table('payment_core_operations')->where('sale_id', $sale->id)->count())->toBe(0)
        ->and(DB::table('pos_payment_start_claims')->where('id', $claim->id)->value('state'))->toBe('preparing_native_v1');
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk();
});

it('serializes native handoff against cancellation without issuing a replacement charge', function (): void {
    $db = DB::connection();
    if ($db->getDriverName() !== 'mysql' || getenv('POS_LIVE_DISPOSABLE_MYSQL') !== '1' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires explicitly authorized local disposable MySQL and process forking.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Refusing unsafe native handoff race.');
    }
    config(['pos_live.durable_start_claims_enabled' => true]);
    $quote = $this->postJson($this->base.'/quotes', $this->selection)->assertOk()->json();
    $sale = $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->firstOrFail();
    $snapshot = app(\App\Services\Pos\PosService::class)->snapshot($sale);
    $claim = app(\App\Services\Pos\PosPaymentStartClaim::class)->beginNativePreparation($this->tenant->id, $sale->id);
    $scope = ['tenant_id' => $this->tenant->id, 'actor_id' => $this->actor->id,
        'register' => $this->store->rows('registers', $this->tenant->id)->firstOrFail()];
    app(\App\Services\Pos\StockPosCommerce::class)->lockCollection($scope, $sale, $snapshot);
    $binding = \App\Services\PaymentsCore\MerchantBinding::restore($snapshot['binding']);
    $frozen = new \App\Services\PaymentsCore\SaleSnapshot($sale->id, 'usd', $snapshot['sale']['lines']);
    $directory = sys_get_temp_dir().'/pos-handoff-race-'.bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    DB::purge();
    $pids = [];
    try {
        foreach (['handoff', 'cancel'] as $i => $action) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('Cannot fork native handoff race.');
            }
            if ($pid === 0) {
                try {
                    while (! file_exists($directory.'/go')) {
                        usleep(1000);
                        clearstatcache();
                    }
                    try {
                        if ($action === 'handoff') {
                            $journal = new \App\Services\PaymentsCore\MySqlPaymentJournal(DB::connection(), app('encrypter'));
                            $journal->handoffNative($binding, $frozen, $sale->payment_request_id, $claim->id);
                        } else {
                            $claims = new \App\Services\Pos\PosPaymentStartClaim(new PosStore(DB::connection(), app('encrypter')));
                            $claims->cancel($this->tenant->id, $sale->id);
                        }
                        $result = 'won';
                    } catch (DomainException $error) {
                        $result = 'refused';
                    }
                    file_put_contents($directory.'/'.$i, $result);
                    DB::disconnect();
                    exit(0);
                } catch (Throwable) {
                    exit(1);
                }
            }
            $pids[] = $pid;
        }
        touch($directory.'/go');
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            expect(pcntl_wexitstatus($status))->toBe(0);
        }
        $results = [file_get_contents($directory.'/0'), file_get_contents($directory.'/1')];
        expect($results)->toBeIn([['won', 'refused'], ['refused', 'won']]);
        $state = DB::table('pos_payment_start_claims')->where('id', $claim->id)->value('state');
        $operationCount = DB::table('payment_core_operations')->where('sale_id', $sale->id)->count();
        expect($state)->toBe($results[0] === 'won' ? 'handed_off' : 'cancelled')
            ->and($operationCount)->toBe($results[0] === 'won' ? 1 : 0);
    } finally {
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status, WNOHANG);
        }
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

it('does not collect a previously quoted reward after the global gate is turned off', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Production payment bindings require the durable MySQL journal.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $quote = $this->postJson($this->base.'/quotes', $input)->assertOk()->json();
    config(['pos_live.in_person_rewards_enabled' => false]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect', [])->assertStatus(503)
        ->assertJsonPath('error.code', 'reward_payment_fence_not_ready')->assertJsonMissingPath('collection');
    expect(DB::table('pos_payment_start_claims')->where('sale_id', $quote['sale_id'])->count())->toBe(0)
        ->and(DB::table('pos_candle_cash_reservations')->where('sale_id', $quote['sale_id'])->value('state'))->toBe('held');
});

it('sends the capped reward as a discounted price before Shopify calculates tax', function (): void {
    $credential = ownedStockRewardCredential($this);
    $shop = \App\Models\ShopifyStore::create(['tenant_id' => $this->tenant->id, 'store_key' => 'retail',
        'shop_domain' => 'reward-fixture.myshopify.com', 'access_token' => 'fixture-token']);
    $variant = 'gid://shopify/ProductVariant/101';
    $this->stock->rows('provider_items', $this->tenant->id)->insert(['tenant_id' => $this->tenant->id, 'store_id' => $shop->id,
        'item_id' => $this->item, 'variant_id' => $variant, 'location_id' => 'gid://shopify/Location/301',
        'unit_amount_minor' => 1000, 'revision' => str_repeat('d', 64)]);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['shopify'] = ['store_id' => $shop->id, 'shop_domain' => $shop->shop_domain,
        'location_id' => 'gid://shopify/Location/301', 'tax_address' => ['countryCode' => 'US', 'zip' => '00000']];
    $this->store->rows('registers', $this->tenant->id)->update(['catalog_source' => 'shopify', 'configuration' => $this->store->encrypt($settings)]);
    $received = [];
    Http::fake(['https://reward-fixture.myshopify.com/*' => function ($request) use (&$received, $variant) {
        $received = $request['variables']['input'];
        $money = fn ($amount) => ['shopMoney' => ['amount' => $amount, 'currencyCode' => 'USD']];

        return Http::response(['data' => ['draftOrderCalculate' => ['userErrors' => [], 'calculatedDraftOrder' => [
            'taxesIncluded' => false, 'totalPriceSet' => $money('5.35'), 'totalTaxSet' => $money('0.35'),
            'lineItems' => [['variant' => ['id' => $variant], 'quantity' => 1, 'originalUnitPriceSet' => $money('10.00'),
                'discountedTotalSet' => $money('5.00')]],
        ]]]]);
    }]);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $this->postJson($this->base.'/quotes', $input)->assertOk()->assertJsonPath('amount_minor', 535);
    expect($received['lineItems'][0]['appliedDiscount']['value'])->toEqual(5)
        ->and($received['acceptAutomaticDiscounts'])->toBeFalse();
});

it('binds one scanned reward to only one of two concurrent quote requests on MySQL', function (): void {
    $db = DB::connection();
    if ($db->getDriverName() !== 'mysql' || getenv('POS_LIVE_DISPOSABLE_MYSQL') !== '1' || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requires explicitly authorized local disposable MySQL and process forking.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Refusing unsafe reward quote race.');
    }
    $credential = ownedStockRewardCredential($this);
    $input = [...$this->selection, 'reward_redemption' => ['proof' => $credential['qr_payload'], 'amount_minor' => 500]];
    $directory = sys_get_temp_dir().'/pos-reward-quote-'.bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    DB::purge();
    $pids = [];
    try {
        foreach (range(0, 1) as $i) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new RuntimeException('Cannot fork reward quote race.');
            }
            if ($pid === 0) {
                try {
                    while (! file_exists($directory.'/go')) {
                        usleep(1000);
                        clearstatcache();
                    }
                    $request = [...$input, 'request_id' => (string) Str::uuid()];
                    $response = $this->postJson($this->base.'/quotes', $request);
                    file_put_contents($directory.'/'.$i, (string) $response->getStatusCode());
                    DB::disconnect();
                    exit(0);
                } catch (Throwable) {
                    exit(1);
                }
            }
            $pids[] = $pid;
        }
        touch($directory.'/go');
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            expect(pcntl_wexitstatus($status))->toBe(0);
        }
        $statuses = [file_get_contents($directory.'/0'), file_get_contents($directory.'/1')];
        sort($statuses);
        expect($statuses)->toBe(['200', '403'])
            ->and($this->store->rows('sales', $this->tenant->id)->count())->toBe(1)
            ->and(DB::table('pos_candle_cash_reservations')->where('tenant_id', $this->tenant->id)->count())->toBe(1)
            ->and((float) \App\Models\CandleCashBalance::find($this->profile->id)->balance)->toBe(5.0);
    } finally {
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status, WNOHANG);
        }
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});
