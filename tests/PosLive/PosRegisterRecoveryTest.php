<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require_once __DIR__.'/Fixtures/LiveRegister.php';

// Real provider boundaries must be exercised without a test-owned outer transaction.
uses(Tests\Support\PosLiveTestCase::class);

beforeEach(prepareLiveRegister());

it('releases inventory only after canonical failed or cancelled outcomes', function (string $status): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id, $status);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('stock_state', 'released');
    expect((int) $this->store->rows('holds', $this->tenant->id)->where('state', 'held')->count())->toBe(0);
})->with(['FAILED', 'CANCELED']);

it('prevents two reserved baskets from selling the same final stock unit', function (): void {
    $first = posFixtureQuote($this);
    $this->selection['request_id'] = (string) Str::uuid();
    $second = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$first['sale_id'].'/collect')->assertOk();
    $this->postJson($this->base.'/sales/'.$second['sale_id'].'/collect')->assertConflict();
    expect((int) $this->store->rows('holds', $this->tenant->id)->where('state', 'held')->sum('quantity'))->toBe(1);
});

it('keeps recovery available while new collection is paused', function (): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    config()->set('pos_live.collection_enabled', false);
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('state', 'succeeded');
});

it('blocks a live binding without Apple distribution and physical acceptance proof', function (): void {
    $this->store->rows('connections', $this->tenant->id)->update(['environment' => 'production']);
    config()->set('pos_live.square_environment', 'production');
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertStatus(503);
    Http::assertNothingSent();
});

it('rejects unsigned webhook hints before recording any work', function (): void {
    config()->set(['pos_live.square_webhook_signature_key' => 'fixture-key', 'pos_live.square_webhook_url' => 'https://example.invalid/api/pos/square/webhook']);
    $this->postJson('/api/pos/square/webhook', ['event_id' => 'fake_event', 'merchant_id' => 'fixture_merchant'])->assertForbidden();
    expect($this->store->rows('outbox', $this->tenant->id)->count())->toBe(0);
});

it('isolates records even when a second runtime has the same tenant identity', function (): void {
    config()->set('pos_live.runtime_id', 'another_fixture_runtime');
    $this->getJson($this->base.'/catalog')->assertNotFound();
});

it('discards an unstarted quote while refusing to clear an issued native attempt', function (): void {
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertOk()->assertJsonPath('discarded', true);
    $this->getJson($this->base.'/sales/'.$quote['sale_id'])->assertOk()->assertJsonPath('state', 'cancelled')->assertJsonPath('stock_state', 'released');
    $this->selection['request_id'] = (string) Str::uuid();
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    $this->postJson($this->base.'/requests/'.$quote['request_id'].'/discard')->assertConflict();
});

it('expires an unstarted quote without releasing an uncertain native collection', function (): void {
    $quote = posFixtureQuote($this);
    $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->update(['expires_at' => now()->subMinute()]);
    app(\App\Services\Pos\PosService::class)->expireUnstarted($this->store->rows('sales', $this->tenant->id)->first());
    expect($this->store->rows('sales', $this->tenant->id)->first()->state)->toBe('cancelled');
    $this->selection['request_id'] = (string) Str::uuid();
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    $this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->update(['expires_at' => now()->subMinute()]);
    app(\App\Services\Pos\PosService::class)->expireUnstarted($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first());
    expect($this->store->rows('sales', $this->tenant->id)->where('id', $quote['sale_id'])->first()->stock_state)->toBe('held');
});

it('serializes partial refunds against the original paid budget without restocking', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Durable refund receipt requires the MySQL journal.');
    }
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk();
    $request = (string) Str::uuid();
    $refund = ['id' => 'fixture_refund', 'payment_id' => 'fixture_payment', 'location_id' => 'fixture_location',
        'reason' => 'Everbranch '.$request, 'amount_money' => ['amount' => 500, 'currency' => 'USD'], 'status' => 'COMPLETED'];
    Http::fake(['*/v2/refunds' => Http::response(['refund' => $refund, 'refunds' => [$refund]]),
        '*/v2/refunds?*' => Http::response(['refunds' => [$refund]]), '*/v2/refunds/fixture_refund' => Http::response(['refund' => $refund])]);
    $input = ['request_id' => $request, 'amount_minor' => 500, 'reason' => 'requested_by_customer'];
    $this->postJson($this->base.'/sales/'.$id.'/refunds', $input)->assertOk()->assertJsonPath('state', 'succeeded');
    $this->postJson($this->base.'/sales/'.$id.'/refunds', $input)->assertOk()->assertJsonPath('state', 'succeeded');
    $this->getJson($this->base.'/sales/'.$id.'/receipt')->assertOk()->assertJsonPath('refunded_minor', 500);
    $input['request_id'] = (string) Str::uuid();
    $input['amount_minor'] = 571;
    $this->postJson($this->base.'/sales/'.$id.'/refunds', $input)->assertConflict();
    expect((int) $this->store->rows('items', $this->tenant->id)->first()->quantity)->toBe(0);
    Http::assertSentCount(6); // Three original-payment audits, one refund POST, list and canonical refund GET.
});

it('correlates one pending Shopify order with Square and finalizes the same order without native stock mutations', function (): void {
    posFixtureShopify($this);
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk()->assertJsonPath('stock_state', 'held');
    expect($this->shopifyCreates)->toBe(1)->and($this->shopifyPaid)->toBeFalse();
    \App\Models\Order::create(['tenant_id' => $this->tenant->id, 'source' => 'shopify', 'shopify_order_id' => 4,
        'shopify_store_key' => 'fixture-store-'.$this->tenant->id, 'ordered_at' => now(), 'total_price' => '10.70']);
    $summary = app(\App\Services\Reporting\SalesChannelSummaryService::class);
    expect($summary->forTenant($this->tenant, now()->subDay(), now()->addDay())['order_count'])->toBe(0);
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('stock_state', 'committed');
    $this->postJson($this->base.'/sales/'.$id.'/reconcile')->assertOk();
    expect($summary->forTenant($this->tenant, now()->subDay(), now()->addDay())['order_count'])->toBe(1);
    expect($this->shopifyCreates)->toBe(1)->and($this->shopifyPaid)->toBeTrue()->and($this->shopifyFulfilled)->toBeTrue()
        ->and((int) $this->store->rows('items', $this->tenant->id)->first()->quantity)->toBe(1)
        ->and($this->store->rows('holds', $this->tenant->id)->count())->toBe(0);
});

it('recovers an ambiguous Shopify creation by correlation without creating another order', function (): void {
    posFixtureShopify($this, loseCreate: true);
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertStatus(503);
    expect($this->shopifyCreates)->toBe(1)->and($this->journal->findByRequest($this->tenant->id, $this->store->rows('sales', $this->tenant->id)->first()->payment_request_id))->toBeNull();
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    expect($this->shopifyCreates)->toBe(1);
});

it('blocks collection when Shopify commits fulfillment to a different location', function (): void {
    posFixtureShopify($this, wrongLocation: true);
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertConflict();
    expect($this->store->rows('sales', $this->tenant->id)->first()->descriptor_issued_at)->toBeNull();
});

it('closes a reviewed unpaid legacy order without inventing a terminal financial result and preserves late payment recovery', function (): void {
    [$quote, $proof] = posFixtureUncollectedReview($this);
    $review = app(\App\Services\Pos\PosUncollectedClosure::class);
    expect($review->review($this->tenant->id, $quote['sale_id'], $this->actor->id, $proof)['applied'])->toBeFalse()
        ->and($this->shopifyCancelled)->toBeFalse();
    $review->review($this->tenant->id, $quote['sale_id'], $this->actor->id, $proof, true);
    $sale = $this->store->rows('sales', $this->tenant->id)->first();
    expect($sale->state)->toBe('unknown')->and($sale->stock_state)->toBe('released')
        ->and($this->journal->get($this->tenant->id, $sale->attempt_id)['provider_id'])->toBeNull()
        ->and((bool) $this->store->rows('registers', $this->tenant->id)->first()->active)->toBeFalse()
        ->and($this->shopifyCancelled)->toBeTrue();
    $this->getJson($this->base.'/sales/'.$sale->id)->assertOk()->assertJsonPath('operational_review_closed', true)->assertJsonPath('canonical_confirmation', false);
    $this->lateSquarePayment = true;
    $this->postJson($this->base.'/sales/'.$sale->id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()
        ->assertJsonPath('canonical_confirmation', true)->assertJsonPath('operational_review_closed', false);
    expect($this->store->rows('events', $this->tenant->id)->where('code', 'late_payment_after_reviewed_closure')->count())->toBe(1)
        ->and($this->shopifyCreates)->toBe(1);
});

it('refuses uncollected cleanup without fresh device evidence or when the Shopify order has payment activity', function (): void {
    [$quote, $proof] = posFixtureUncollectedReview($this);
    $review = app(\App\Services\Pos\PosUncollectedClosure::class);
    expect(fn () => $review->review($this->tenant->id, $quote['sale_id'], $this->actor->id, [...$proof, 'owner_confirmed_no_card_presented' => false], true))
        ->toThrow(\App\Services\Pos\PosException::class, 'fresh_device_end_evidence_required');
    $this->shopifyPaid = true;
    expect(fn () => $review->review($this->tenant->id, $quote['sale_id'], $this->actor->id, $proof, true))
        ->toThrow(\App\Services\Pos\PosException::class, 'shopify_cancel_payment_review');
    expect($this->shopifyCancelled)->toBeFalse()->and((bool) $this->store->rows('registers', $this->tenant->id)->first()->active)->toBeTrue();
});

it('collects one immutable accepted printing quote in full with no merchandise decrement', function (): void {
    $order = posFixturePrintingQuote($this);
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->selection['request_id'] = (string) Str::uuid();
    $this->postJson($this->base.'/quotes', $this->selection)->assertConflict();
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk()->assertJsonPath('collection.amount_minor', 1070);
    expect(data_get($order->fresh()->service_request, 'invoice.pos_sale_id'))->toBe($id);
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('stock_state', 'committed');
    $this->postJson($this->base.'/sales/'.$id.'/reconcile')->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->payments()->count())->toBe(1)
        ->and(app(\App\Services\ManagedWebsite\WebsiteInvoicePaymentService::class)->balance($order->fresh()))->toBe(0)
        ->and((int) $this->store->rows('items', $this->tenant->id)->first()->quantity)->toBe(1);
});

it('blocks counter collection when an online payment already owns the printing quote', function (): void {
    $order = posFixturePrintingQuote($this);
    $quote = posFixtureQuote($this);
    $order->payments()->create(['tenant_id' => $this->tenant->id, 'provider' => 'stripe', 'status' => 'unknown',
        'amount_cents' => 1070, 'currency' => 'usd', 'metadata' => ['checkout_version' => 2]]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertConflict();
    expect($this->store->rows('sales', $this->tenant->id)->first()->descriptor_issued_at)->toBeNull();
});

it('rejects changed accepted printing terms before invoking native collection', function (): void {
    $order = posFixturePrintingQuote($this);
    $quote = posFixtureQuote($this);
    $order->update(['total_cents' => 2070]);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertConflict();
    expect($this->store->rows('sales', $this->tenant->id)->first()->descriptor_issued_at)->toBeNull();
});

it('deduplicates signed event delivery while reconciling with current credentials after rotation', function (): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    $sale = $this->store->rows('sales', $this->tenant->id)->first();
    config()->set(['pos_live.square_webhook_signature_key' => 'fictional-webhook-key',
        'pos_live.square_webhook_url' => 'https://app.theeverbranch.com/api/pos/square/webhook']);
    $raw = json_encode(['event_id' => 'fictional_event', 'merchant_id' => 'fixture_merchant',
        'data' => ['object' => ['payment' => ['reference_id' => $sale->payment_request_id, 'status' => 'COMPLETED']]]]);
    $signature = base64_encode(hash_hmac('sha256', config('pos_live.square_webhook_url').$raw, config('pos_live.square_webhook_signature_key'), true));
    for ($i = 0; $i < 2; $i++) {
        $this->call('POST', '/api/pos/square/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SQUARE_HMACSHA256_SIGNATURE' => $signature], $raw)->assertOk();
    }
    expect($this->store->rows('outbox', $this->tenant->id)->count())->toBe(1)
        ->and($this->store->rows('sales', $this->tenant->id)->first()->state)->toBe('unknown');
    $this->store->rows('connections', $this->tenant->id)->update(['credentials' => $this->store->encrypt([
        'access_token' => 'rotated-fictional-token', 'expires_at' => now()->addDay()->toIso8601String()])]);
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk()->assertJsonPath('state', 'succeeded');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v2/payments/fixture_payment') && $r->hasHeader('Authorization', 'Bearer rotated-fictional-token'));
});

it('counts a native sale and its Square order representation once in consolidated reporting', function (): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id, 'COMPLETED', ['order_id' => 'fixture_square_order']);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk();
    \App\Models\SquareOrder::create(['tenant_id' => $this->tenant->id, 'square_order_id' => 'fixture_square_order',
        'state' => 'COMPLETED', 'location_id' => 'fixture_location', 'total_money_amount' => 1070, 'total_money_currency' => 'USD', 'closed_at' => now()]);
    $report = app(\App\Services\Reporting\SalesChannelSummaryService::class)->forTrajectory($this->tenant, now()->subDay(), now()->addDay());
    expect($report['order_count'])->toBe(1)->and($report['revenue_cents'])->toBe(1070);
});

it('connects a verified owner merchant without enabling collection or assigning staff', function (): void {
    config()->set(['pos_live.square_oauth_redirect_uri' => 'https://app.theeverbranch.com/pos/setup/square/callback',
        'pos_live.square_application_secret' => 'fictional-client-secret']);
    $this->actingAs($this->actor);
    $response = $this->post('/pos/setup/square', ['tenant_id' => $this->tenant->id])->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
    expect($params['scope'])->toContain('PAYOUTS_READ')->and($params['state'])->not->toBeEmpty();
    Http::fake(['*/oauth2/token' => Http::response(['access_token' => 'fictional-owner-token', 'refresh_token' => 'fictional-refresh',
        'expires_at' => now()->addDays(30)->toIso8601String(), 'merchant_id' => 'fixture_merchant']),
        '*/v2/locations' => Http::response(['locations' => [['id' => 'fixture_location', 'merchant_id' => 'fixture_merchant',
            'status' => 'ACTIVE', 'country' => 'US', 'currency' => 'USD']]])]);
    $this->getJson('/pos/setup/square/callback?'.http_build_query(['state' => $params['state'], 'code' => 'fictional-code']))
        ->assertOk()->assertJsonPath('collection_enabled', false)->assertJsonPath('connected_locations', 1);
    expect($this->store->rows('merchants', $this->tenant->id)->count())->toBe(1)
        ->and($this->store->rows('assignments', $this->tenant->id)->count())->toBe(1);
    $this->getJson('/pos/setup/square/callback?'.http_build_query(['state' => $params['state'], 'code' => 'fictional-code']))->assertForbidden();
});

it('audits terminal payments against Square without rewriting paid evidence on a discrepancy', function (): void {
    $quote = posFixtureQuote($this);
    $id = $quote['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk();
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    posFixtureSquarePayment($this, $id, 'FAILED');
    $this->artisan('pos:reconcile', ['--tenant' => $this->tenant->id, '--all' => true])->assertExitCode(1);
    expect($this->store->rows('sales', $this->tenant->id)->first()->state)->toBe('succeeded')
        ->and($this->store->rows('events', $this->tenant->id)->where('code', 'reconciliation_needs_review')->exists())->toBeTrue();
});

it('renews stale merchant evidence through provider retrieval while retaining independent production gates', function (): void {
    config()->set(['pos_live.square_environment' => 'production', 'pos_live.apple_team_id' => 'FICTIONALTEAM',
        'pos_live.distribution_verified' => true, 'pos_live.tap_entitlement_verified' => true,
        'pos_live.square_signature_verified' => true, 'pos_live.webhooks_verified' => true, 'cache.default' => 'database']);
    $this->withHeader('X-Pos-Build', 'fixture_build');
    $this->store->rows('connections', $this->tenant->id)->update(['environment' => 'production', 'verified_at' => now()->subDays(2),
        'acceptance_at' => now(), 'acceptance_build' => 'fixture_build']);
    $settings = $this->store->decrypt($this->store->rows('registers', $this->tenant->id)->first()->configuration);
    $settings['merchant_review'] = ['document_hash' => str_repeat('a', 64), 'markup_minor' => 0];
    $this->store->rows('registers', $this->tenant->id)->update(['configuration' => $this->store->encrypt($settings)]);
    $this->postJson($this->base.'/authorize-device')->assertOk()->assertJsonPath('merchant_id', 'fixture_merchant');
    expect(strtotime($this->store->rows('connections', $this->tenant->id)->first()->verified_at))->toBeGreaterThan(time() - 60);
    config()->set('pos_live.tap_entitlement_verified', false);
    $this->postJson($this->base.'/authorize-device')->assertStatus(503);
});

it('associates only the explicitly linked Shopify customer and leaves marketing consent untouched', function (): void {
    posFixtureShopify($this);
    $shop = \App\Models\ShopifyStore::forTenantId($this->tenant->id)->firstOrFail();
    \App\Models\MarketingProfileLink::create(['tenant_id' => $this->tenant->id,
        'marketing_profile_id' => $this->selection['customer_profile_id'], 'source_type' => 'shopify_customer',
        'source_id' => $shop->store_key.':77', 'match_method' => 'manual_review']);
    $this->shopifyCustomerID = 'gid://shopify/Customer/77';
    $quote = posFixtureQuote($this);
    $this->postJson($this->base.'/sales/'.$quote['sale_id'].'/collect')->assertOk();
    Http::assertSent(fn ($r) => str_contains((string) ($r['query'] ?? ''), 'mutation PosOrder')
        && data_get($r->data(), 'variables.order.customer.toAssociate.id') === 'gid://shopify/Customer/77'
        && ! array_key_exists('buyerAcceptsMarketing', data_get($r->data(), 'variables.order', []))
        && ! array_key_exists('toUpsert', data_get($r->data(), 'variables.order.customer', [])));
});

it('recovers the same full refund request after its remaining payment budget reaches zero', function (): void {
    $id = posFixtureQuote($this)['sale_id'];
    $this->postJson($this->base.'/sales/'.$id.'/collect')->assertOk();
    posFixtureSquarePayment($this, $id);
    $this->postJson($this->base.'/sales/'.$id.'/reconcile', ['payment_id' => 'fixture_payment'])->assertOk();
    $request = (string) Str::uuid();
    $value = ['id' => 'full_refund', 'payment_id' => 'fixture_payment', 'location_id' => 'fixture_location',
        'reason' => 'Everbranch '.$request, 'amount_money' => ['amount' => 1070, 'currency' => 'USD'], 'status' => 'COMPLETED'];
    Http::fake(['*/v2/refunds*' => fn ($r) => Http::response($r->method() === 'POST' ? ['refund' => ['id' => 'full_refund']]
        : (str_contains($r->url(), '/full_refund') ? ['refund' => $value] : ['refunds' => [$value]]))]);
    $body = ['request_id' => $request, 'amount_minor' => 1070, 'reason' => 'requested_by_customer'];
    $this->postJson($this->base.'/sales/'.$id.'/refunds', $body)->assertOk()->assertJsonPath('state', 'succeeded');
    $this->postJson($this->base.'/sales/'.$id.'/refunds', $body)->assertOk()->assertJsonPath('state', 'succeeded');
    Http::assertSentCount(5);
});
