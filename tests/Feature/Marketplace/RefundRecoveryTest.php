<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteStripeService;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCancellationTerms;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceRefundRecovery;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true,
        'marketplace.host' => 'makers.test', 'marketplace.checkout_provider' => 'everbranch',
        'services.stripe.account_id' => 'acct_everbranch', 'services.stripe.secret' => 'sk_test_saas',
        'marketplace.stripe_platform' => ['enabled' => true, 'account_id' => 'acct_market', 'secret' => 'sk_test_market',
            'webhook_secret' => 'whsec_market', 'automatic_payouts' => true, 'live' => false],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'makers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();

    $tenant = Tenant::create(['name' => 'Marketplace', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'makers.test', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings();
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->operator->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Pear', 'slug' => 'pear', 'city' => 'Easley', 'story' => 'Fictional pottery', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->terms = app(MarketplaceCancellationTerms::class);
    $this->service = app(MarketplaceRefundRecovery::class);
    $this->orders = app(MarketplaceOrders::class);

    $this->sell = function (bool $agreed = true, bool $transferred = true) use ($store, $tenant) {
        if ($agreed) {
            $this->terms->accept($this->maker, $this->owner, $this->terms->digest());
        }
        $listing = new Listing(['id' => 41, 'maker_id' => $this->maker->id, 'price_cents' => 2500]);
        $rates = app(MarketplaceRates::class);
        $item = $rates->checkoutAmounts($listing, $rates->global());
        $lines = $rates->allocateOrderFees([['maker_id' => $this->maker->id, 'quantity' => 2, 'listing_id' => $listing->id] + $item]);
        $this->checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'sandbox'),
            'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now(),
            'provider_payment_ref' => 'pi_pear', 'provider_cart' => ['payment_intent_id' => 'pi_pear', 'shipping_tax_cents' => 0],
            'snapshot' => ['lines' => $lines, 'merchant' => ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $tenant->id,
                'account_id' => 'acct_market', 'livemode' => false, 'api_version' => WebsiteStripeService::API_VERSION,
                'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()]]]);
        $this->order = Order::create(['checkout_id' => $this->checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_test_pear',
            'number' => 'MM-1', 'customer' => [], 'email_hash' => hash('sha256', 'buyer@example.test'), 'group_key' => 'shipping',
            'merchandise_cents' => 5000, 'total_cents' => 5600, 'shipping_cents' => 600, 'currency' => 'USD', 'status' => 'paid', 'test_mode' => true,
            'shipping_allocated_at' => now()]);
        $this->line = OrderLine::create(['order_id' => $this->order->id, 'maker_id' => $this->maker->id, 'listing_id' => $listing->id,
            'provider_line_gid' => 'li_pear', 'title' => 'Mugs', 'quantity' => 2, 'unit_price_cents' => 2500, 'maker_unit_cents' => 2162,
            'rate_id' => $item['rate_id'], 'maker_total_cents' => 4325, 'shipping_credit_cents' => 600, 'fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
        $provider = $this->provider = (object) ['reversals' => [], 'fee_credit' => -10, 'destination' => 'acct_pear'];
        if ($transferred) {
            $statement = Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $this->maker->id,
                'amount_cents' => 4925, 'status' => 'paid', 'bank_reference' => 'tr_pear', 'paid_at' => now()]);
            $provider->group = 'mm_statement_'.$statement->uuid;
            Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceMakerSettlements::KIND, 'subject_id' => $statement->id,
                'status' => 'deposited', 'payload' => ['source' => 'acct_market', 'live' => false, 'maker_id' => $this->maker->id,
                    'request' => ['amount' => 4925, 'transfer_group' => $provider->group, 'destination' => 'acct_pear']],
                'result' => ['transfer_id' => 'tr_pear']]);
        }
        foreach (['sale' => 4325, 'shipping' => 600] as $key => $amount) {
            LedgerEntry::create(['source_key' => $key.':'.$this->line->id, 'maker_id' => $this->maker->id, 'order_line_id' => $this->line->id,
                'kind' => $key === 'sale' ? 'merchandise' : 'shipping', 'amount_cents' => $amount, 'eligible_at' => now(), 'statement_id' => $statement->id ?? null]);
        }
        $operation = Operation::create(['kind' => 'native_refund', 'subject_id' => $this->line->id, 'uuid' => (string) Str::uuid(), 'status' => 'sending',
            'payload' => ['quantity' => 1, 'expected_cents' => 2500, 'payment_intent' => 'pi_pear', 'shipping_cents' => 0]]);
        $provider->refund = ['id' => 're_item', 'status' => 'succeeded', 'amount' => 2500, 'payment_intent' => 'pi_pear', 'currency' => 'usd',
            'charge' => 'ch_pear', 'metadata' => ['marketplace_checkout' => $this->checkout->uuid, 'marketplace_refund' => $operation->uuid]];
        Http::fake(function ($request) use ($provider) {
            expect($request->method())->toBe('GET')->and($request->header('Authorization'))->toBe(['Bearer sk_test_market']);

            return Http::response(match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/account' => ['id' => 'acct_market', 'country' => 'US'],
                '/v1/refunds' => ['data' => [$provider->refund], 'has_more' => false],
                '/v1/refunds/re_item' => [...$provider->refund, 'balance_transaction' => ['id' => 'txn_return', 'source' => 're_item',
                    'amount' => -2500, 'currency' => 'usd', 'fee' => $provider->fee_credit]],
                '/v1/charges/ch_pear' => ['id' => 'ch_pear', 'livemode' => false, 'payment_intent' => 'pi_pear', 'amount_captured' => 5600,
                    'currency' => 'usd', 'payment_method_details' => ['type' => 'card'], 'paid' => true, 'disputed' => false,
                    'balance_transaction' => ['id' => 'txn_charge', 'source' => 'ch_pear', 'amount' => 5600, 'currency' => 'usd', 'fee' => 205,
                        'fee_details' => [['type' => 'stripe_fee', 'amount' => 192, 'currency' => 'usd'], ['type' => 'tax', 'amount' => 13, 'currency' => 'usd']]]],
                '/v1/transfers/tr_pear' => ['id' => 'tr_pear', 'transfer_group' => $provider->group, 'amount' => 4925, 'currency' => 'usd',
                    'destination' => $provider->destination, 'livemode' => false, 'amount_reversed' => array_sum(array_column($provider->reversals, 'amount'))],
                '/v1/transfers/tr_pear/reversals' => ['has_more' => false, 'data' => $provider->reversals],
            });
        });
        app(MarketplaceNativeCheckout::class)->reconcileRefunds($this->order);

        return Operation::where('kind', MarketplaceRefundRecovery::KIND)->first();
    };
});

it('accepts a separate agreement only for an active owner with the current version', function () {
    $screen = 'https://makers.test/maker/'.$this->maker->id;
    $url = $screen.'/refund-terms';
    $this->post($url)->assertForbidden();
    $payload = ['digest' => $this->terms->digest(), 'accepted' => '1'];
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($screen.'?tab=agreements')->assertOk()->assertSee('Accept cancellation terms');
    $this->post($url, ['digest' => str_repeat('x', 64)] + $payload)->assertConflict();
    $this->post($url, $payload)->assertRedirect();
    $this->post($url, $payload)->assertRedirect();
    expect(Operation::where('kind', MarketplaceCancellationTerms::KIND)->count())->toBe(1)
        ->and($this->terms->receipt($this->maker->id)->payload['identity_id'])->toBe($this->owner->id);
    $this->get($screen.'?tab=agreements')->assertOk()->assertDontSee('Accept cancellation terms');
    config(['marketplace.stripe_platform.account_id' => 'acct_elsewhere']);
    expect($this->terms->receipt($this->maker->id))->toBeNull();
    Http::assertNothingSent();
});

it('pauses cancellation terms for new checkouts without changing accepted receipts or earlier orders', function () {
    // Exercise the live approval switch without loading credentials or contacting Stripe.
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.refund_terms_approved' => true]);
    $this->partialMock(MarketplaceStripePlatform::class, fn ($mock) => $mock->shouldReceive('enabled')->andReturn(true));
    $terms = app(MarketplaceCancellationTerms::class);
    $receipt = $terms->accept($this->maker, $this->owner, $terms->digest());
    $listing = new Listing(['id' => 41, 'maker_id' => $this->maker->id, 'price_cents' => 2500]);
    $rates = app(MarketplaceRates::class);
    $rate = $rates->global();
    $item = $rates->checkoutAmounts($listing, $rate);
    expect($item['recovery_receipt'])->toBe($receipt->uuid);
    $keys = ['maker_id' => $this->maker->id, 'listing_id' => $listing->id, 'rate_id' => $rate->id];
    $checkout = new Checkout(['created_at' => now(), 'snapshot' => [
        'lines' => $rates->allocateOrderFees([['quantity' => 1] + $keys + $item]),
        'merchant' => ['platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()],
    ]]);
    $line = (new OrderLine($keys))->setRelation('order', (new Order)->setRelation('checkout', $checkout));

    config(['marketplace.stripe_platform.refund_terms_approved' => false]);
    expect($rates->checkoutAmounts($listing, $rate))->not->toHaveKey('recovery_receipt')
        ->and($terms->agreedAtCheckout($line))->toBe($receipt->uuid)
        ->and($terms->receipt($this->maker->id)->payload)->toBe($receipt->payload);

    config(['marketplace.stripe_platform.refund_terms_approved' => true]);
    expect($rates->checkoutAmounts($listing, $rate))->toBe($item)
        ->and(Operation::where('kind', MarketplaceCancellationTerms::KIND)->count())->toBe(1);
    Http::assertNothingSent();
});

it('holds only the affected maker until the operator checks fees and reconciles the reversed transfer once', function () {
    $case = ($this->sell)();
    $this->provider->reversals = [['id' => 'trr_pear', 'transfer' => 'tr_pear', 'currency' => 'usd', 'amount' => 1000,
        'metadata' => ['marketplace_recovery' => $case->uuid]]];
    $this->orders->assertSupplierReady($this->maker->id, false);
    $this->orders->assertSupplierReady($this->maker->id + 1, true);
    expect(fn () => $this->orders->assertSupplierReady($this->maker->id, true))->toThrow(HttpException::class);
    $desk = 'https://app.theeverbranch.test/marketplace/operations';
    $url = $desk.'/refunds/'.$case->id.'/recovery';
    $input = ['cause' => 'incorrect', 'evidence' => 'Proof of the wrong size in the parcel'];
    $this->actingAs($this->operator)->get($desk.'?tab=orders&include_test=1')->assertOk()->assertSee('Refund review')->assertSee($case->uuid);
    $this->post($url, $input)->assertRedirect();
    $this->post($url, $input)->assertRedirect();
    $this->post($url, ['cause' => 'buyer'] + $input)->assertConflict();
    $this->orders->assertSupplierReady($this->maker->id, true);
    app(MarketplaceNativeCheckout::class)->reconcileRefunds($this->order);
    $this->service->verifyBeforeTransfer($this->order);
    expect(Operation::where('kind', MarketplaceRefundRecovery::KIND)->count())->toBe(1)
        ->and($case->fresh()->result['fee_cents'])->toBe(75)
        ->and(LedgerEntry::whereNull('statement_id')->count())->toBe(3)
        ->and($this->orders->unassignedEarnings($this->maker->id, true)['eligible'])->toBe(-1237)
        ->and(Statement::sole()->amount_cents)->toBe(4925);
});

it('keeps earlier sales on the original agreement and lets the marketplace absorb the fee', function () {
    $case = ($this->sell)(false);
    $this->terms->accept($this->maker, $this->owner, $this->terms->digest());
    expect(fn () => $this->service->resolve($case->id, $this->operator, 'incorrect', 'The wrong item was sent.'))->toThrow(HttpException::class);
    $this->service->resolve($case->id, $this->operator, 'marketplace', 'Sale predates acceptance.');
    expect($case->fresh()->result['fee_cents'])->toBe(0)->and(LedgerEntry::where('kind', 'cancellation_fee')->count())->toBe(0);
});

it('keeps pre-transfer refunds without a new agreement on the existing ledger', function () {
    expect(($this->sell)(false, false))->toBeNull();
    $this->orders->assertSupplierReady($this->maker->id, true);
    expect($this->orders->unassignedEarnings($this->maker->id, true)['eligible'])->toBe(2763);
});

it('rejects unconfirmed reversals and ownership mismatches then credits a late reversal once', function () {
    $case = ($this->sell)();
    $this->service->resolve($case->id, $this->operator, 'buyer', 'Customer changed their mind.');
    expect($case->fresh()->result['fee_cents'])->toBe(0);
    $this->provider->destination = 'acct_wrong';
    expect(fn () => $this->service->syncTransfer('tr_pear'))->toThrow(HttpException::class);
    $this->provider->destination = 'acct_pear';
    $this->provider->reversals = [['id' => 'trr_late', 'transfer' => 'tr_pear', 'currency' => 'usd', 'amount' => 2163, 'metadata' => ['marketplace_recovery' => $case->uuid]]];
    expect(fn () => $this->service->syncTransfer('tr_pear'))->toThrow(HttpException::class);
    expect(fn () => $this->orders->assertSupplierReady($this->maker->id, true))->toThrow(HttpException::class);
    $this->provider->reversals[0]['amount'] = 2162;
    $raw = json_encode(['id' => 'evt_reversal', 'type' => 'transfer.reversed', 'livemode' => false, 'data' => ['object' => ['id' => 'tr_pear']]]);
    $time = time();
    $signature = "t={$time},v1=".hash_hmac('sha256', $time.'.'.$raw, 'whsec_market');
    foreach ([1, 2] as $attempt) {
        $this->call('POST', '/webhooks/marketplace/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature], $raw)->assertOk();
    }
    $this->orders->assertSupplierReady($this->maker->id, true);
    expect(LedgerEntry::where('kind', 'transfer_reversal')->count())->toBe(1)
        ->and($this->orders->unassignedEarnings($this->maker->id, true)['eligible'])->toBe(0);
});

it('blocks an unauthorized operator and missing fee evidence without changing maker earnings', function () {
    $case = ($this->sell)(true, false);
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    expect(fn () => $this->service->resolve($case->id, $other, 'incorrect', 'Wrong goods shipped.'))->toThrow(HttpException::class);
    $this->provider->fee_credit = null;
    expect(fn () => $this->service->resolve($case->id, $this->operator, 'incorrect', 'Wrong goods shipped.'))->toThrow(HttpException::class);
    expect($case->fresh()->status)->toBe('review')->and(LedgerEntry::where('kind', 'cancellation_fee')->count())->toBe(0);
});

it('credits only the original shipping reversal on a separate shipping adjustment', function () {
    $original = ($this->sell)();
    $this->service->resolve($original->id, $this->operator, 'buyer', 'Buyer cancellation.');
    $this->order->update(['shipping_refunds' => ['re_shipping' => ['amount_cents' => 600, 'status' => 'review']]]);
    $this->orders->allocateShippingRefund($this->order, 're_shipping', [$this->line->id => 600], 0, $this->operator->id);
    $review = Operation::where('kind', MarketplaceRefundRecovery::KIND)->where('status', 'review')->sole();
    expect($review->payload['receipt'])->toBeNull()->and($review->payload['refund_id'])->toBe('re_shipping');
    $this->provider->reversals = [['id' => 'trr_shipping', 'amount' => 600, 'currency' => 'usd', 'transfer' => 'tr_pear',
        'metadata' => ['marketplace_recovery' => $review->uuid]]];
    $this->service->resolve($review->id, $this->operator, 'marketplace', 'Shipping reversed at Stripe.');
    expect($this->orders->unassignedEarnings($this->maker->id, true)['eligible'])->toBe(-2162)
        ->and(LedgerEntry::where('kind', 'shipping_refund')->sole()->amount_cents)->toBe(-600)
        ->and(LedgerEntry::where('kind', 'transfer_reversal')->sole()->amount_cents)->toBe(600);
});

it('holds a manually captured refund until the tax reversal is recorded', function () {
    ($this->sell)(false, false);
    $operation = Operation::where('kind', 'native_refund')->sole();
    $this->checkout->update(['snapshot' => [...$this->checkout->snapshot, 'manual_card' => true]]);
    expect($this->orders->providerWorkPending($this->order->fresh()))->toBeTrue();
    $this->checkout->update(['provider_cart' => [...$this->checkout->provider_cart, 'tax_reversals' => [$operation->uuid => 'tax_pear']]]);
    expect($this->orders->providerWorkPending($this->order->fresh()))->toBeFalse();
});
