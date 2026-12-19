<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCardPricing;
use App\Services\Marketplace\MarketplaceCardWindow;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplacePilotCap;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceStock;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\MarketplaceTransferFunds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config([
        'services.stripe.secret' => 'sk_test_other',
        'services.stripe.account_id' => 'acct_other',
        'marketplace.stripe_platform' => [
            'enabled' => true, 'live' => false, 'account_id' => 'acct_pilot',
            'secret' => 'sk_test_pilot', 'publishable_key' => 'pk_test_pilot',
            'manual_cards' => true, 'pilot_gross_cap_cents' => '40000',
        ],
    ]);
    app(MarketplaceAccess::class)->settings();
    Http::preventStrayRequests();
});

function pilotCardAttempt(int $gross = 9844): Checkout
{
    return Checkout::create([
        'uuid' => (string) Str::uuid(), 'provider' => 'stripe', 'group_key' => 'shipping',
        'session_hash' => Str::random(64), 'status' => 'card_setup', 'expires_at' => now()->addMinutes(45),
        'snapshot' => [
            'merchant' => [
                'stripe_platform' => true, 'livemode' => false, 'account_id' => 'acct_pilot', 'store_id' => 1,
                'api_version' => '2025-06-30.basil', 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint(),
            ],
            'manual_card' => true, 'nonce' => Str::random(), 'shipping_cents' => 1200,
            'lines' => [['listing_id' => 1, 'quantity' => 1, 'net_unit_cents' => $gross - 1844]],
        ],
    ]);
}

function pilotCardPrices(): void
{
    $prices = Mockery::mock(MarketplaceCardPricing::class)->makePartial();
    $prices->shouldReceive('quote')->andReturnUsing(fn ($snapshot) => [
        'tax' => 644, 'total' => $snapshot['lines'][0]['net_unit_cents'] + $snapshot['shipping_cents'] + 644,
    ]);
    app()->instance(MarketplaceCardPricing::class, $prices);
}

function pilotListing(): Listing
{
    $maker = Maker::create(['name' => 'Pottery', 'slug' => 'pottery', 'city' => 'Easley', 'story' => 'Test goods', 'status' => 'approved']);

    return Listing::create(['maker_id' => $maker->id, 'title' => 'Mug', 'slug' => 'mug', 'category' => 'Ceramics',
        'description' => 'Test mug', 'price_cents' => 5000, 'shipping' => true, 'images' => [], 'status' => 'approved',
        'revision' => 1, 'published_revision' => 1]);
}

function pilotCardPayment($request)
{
    return Http::response([...$request->data(), 'amount' => (int) $request['amount'],
        'id' => 'pi_pilot', 'client_secret' => 'pi_pilot_secret_test',
        'status' => 'requires_payment_method', 'livemode' => false]);
}

test('pilot serializes new starts before dispatch, including shipping and tax, and preserves an interrupted retry', function () {
    pilotCardPrices();
    $first = pilotCardAttempt(30157);
    $other = pilotCardAttempt();
    $listing = pilotListing();
    $stock = app(MarketplaceStock::class);
    $stock->adjust($listing, $stock->location($listing, 'shipping'), 1);
    $stock->reserve($other, $listing, 1, 'shipping');
    expect($listing->fresh()->stock_quantity)->toBe(0);
    $start = app(MarketplaceCardWindow::class);
    $keys = [];
    Http::fake(function ($request) use (&$keys, $first, $other, $start) {
        if ($request->url() === 'https://api.stripe.com/v1/account') {
            return Http::response(['id' => 'acct_pilot', 'country' => 'US']);
        }
        expect($request->url())->toBe('https://api.stripe.com/v1/payment_intents');
        $keys[] = $request->header('Idempotency-Key')[0];
        if (count($keys) === 1) {
            // The competing buyer reaches the cap while the first response is still unknown.
            expect($first->fresh()->provider_cart['authorized_cents'])->toBe(30157);
            expect(fn () => $start->begin($other))->toThrow(ValidationException::class);
            expect($other->fresh()->status)->toBe('cancelled');

            return Http::response([], 503);
        }

        return pilotCardPayment($request);
    });
    expect(fn () => $start->begin($first))->toThrow(HttpException::class)
        ->and($first->fresh()->status)->toBe('card_setup');
    expect($listing->fresh()->stock_quantity)->toBe(1)
        ->and(StockReservation::where('checkout_id', $other->id)->sole()->released_at)->not->toBeNull();
    expect($start->begin($first->fresh())->status)->toBe('card_ready')
        ->and($keys)->toBe(array_fill(0, 2, 'mm-card-'.$first->uuid));
});

test('pilot stops unpriced hosted checkout without reserving stock or creating a session', function () {
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.host' => 'marketsandmakers.test', 'marketplace.fedex.enabled' => false, 'marketplace.seller_checks' => false,
        'marketplace.stripe_platform.webhook_secret' => 'whsec_pilot_fixture',
        'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => ['markets-and-makers']]]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Markets and Makers', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_pilot',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings()->update(['checkout_enabled' => true, 'support_email' => 'pilot@example.test',
        'shipping_policy' => 'US', 'return_policy' => 'Contact us', 'privacy_policy' => 'Private',
        'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true]]);
    $listing = pilotListing();
    RateAcceptance::create(['maker_id' => $listing->maker_id, 'identity_id' => 1, 'rate_id' => app(MarketplaceRates::class)->global()->id]);
    $request = Request::create('https://marketsandmakers.test/cart');
    $request->setLaravelSession(app('session.store'));
    $request->session()->put('marketplace_cart', [['listing_id' => $listing->id, 'quantity' => 1, 'group' => 'shipping']]);
    $native = app(MarketplaceNativeCheckout::class);
    expect($native->blockers())->toBeEmpty();
    expect(fn () => $native->begin($request, 'shipping', (string) Str::uuid()))
        ->toThrow(ValidationException::class, 'This delivery or pickup option');
    expect(Checkout::count())->toBe(0)->and(StockReservation::count())->toBe(0);
    config(['marketplace.stripe_platform.pilot_gross_cap_cents' => 'invalid']);
    expect($native->blockers())->toContain('Set a valid marketplace pilot limit and enable manual card checkout.');
    Http::assertNothingSent();
});

test('pilot retains authorizations until confirmed cancellation regardless of timers or reduced quotes', function (string $status) {
    pilotCardPrices();
    $hold = pilotCardAttempt();
    $hold->update(['status' => $status, 'expires_at' => now()->subDay(),
        'provider_cart' => ['authorized_cents' => 30157, 'quote' => ['total' => 5992]]]);
    expect(fn () => app(MarketplaceCardWindow::class)->begin(pilotCardAttempt()))->toThrow(ValidationException::class);
    Http::assertNothingSent();
})->with(['card_setup', 'card_ready', 'card_held', 'card_pricing', 'card_cancel', 'card_capture', 'unknown']);

test('pilot accepts the exact boundary without counting cancelled, verified expired, legacy or other-mode attempts', function () {
    pilotCardPrices();
    $held = pilotCardAttempt();
    $held->update(['status' => 'card_held', 'provider_cart' => ['authorized_cents' => 30156]]);
    foreach (['cancelled', 'expired'] as $status) {
        pilotCardAttempt()->update(['status' => $status, 'provider_cart' => ['authorized_cents' => 40000]]);
    }
    foreach ([['livemode' => false], ['stripe_platform' => true, 'livemode' => true]] as $merchant) {
        pilotCardAttempt()->update(['status' => 'unknown', 'snapshot' => ['merchant' => $merchant]]);
    }
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response(['id' => 'acct_pilot', 'country' => 'US']),
        'https://api.stripe.com/v1/payment_intents' => fn ($request) => pilotCardPayment($request),
    ]);
    expect(app(MarketplaceCardWindow::class)->begin(pilotCardAttempt())->status)->toBe('card_ready');
    Http::assertSentCount(2);
});

test('pilot fails closed on missing gross or invalid configuration and releases the unsent checkout', function () {
    pilotCardPrices();
    $pilot = app(MarketplacePilotCap::class);
    $unknown = pilotCardAttempt();
    $unknown->update(['status' => 'unknown']);
    expect(fn () => app(MarketplaceCardWindow::class)->begin(pilotCardAttempt()))->toThrow(ValidationException::class);
    $unknown->update(['status' => 'cancelled']);
    foreach ([0, -1, 40001, '100.00', '1e3', true, false, '40000 ', '', 500.1] as $invalid) {
        config(['marketplace.stripe_platform.pilot_gross_cap_cents' => $invalid]);
        $attempt = pilotCardAttempt();
        expect($pilot->limit())->toBeNull()
            ->and(fn () => app(MarketplaceCardWindow::class)->begin($attempt))->toThrow(ValidationException::class)
            ->and($attempt->fresh()->status)->toBe('cancelled');
    }
    config(['marketplace.stripe_platform.pilot_gross_cap_cents' => null]);
    expect($pilot->applies(['stripe_platform' => true, 'livemode' => true]))->toBeTrue()
        ->and($pilot->limit())->toBeNull()
        ->and($pilot->applies(['stripe_platform' => true, 'livemode' => false]))->toBeFalse()
        ->and($pilot->applies(['livemode' => true]))->toBeFalse();
    Http::assertNothingSent();
});

test('captured gross replaces the authorization once and only a fully matched refund frees it', function () {
    $checkout = pilotCardAttempt();
    $checkout->update(['status' => 'paid', 'provider_payment_ref' => 'pi_test',
        'provider_cart' => ['authorized_cents' => 9844, 'quote' => ['total' => 5992]]]);
    $order = Order::create([
        'checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_test',
        'number' => 'MM-1', 'group_key' => 'shipping', 'customer' => [], 'email_hash' => Str::random(64),
        'merchandise_cents' => 5000, 'shipping_cents' => 600, 'tax_cents' => 392, 'total_cents' => 5992, 'test_mode' => true,
    ]);
    $line = $order->lines()->create(['maker_id' => 1, 'listing_id' => 1, 'provider_line_gid' => 'li_test',
        'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 5000, 'maker_unit_cents' => 4325, 'rate_id' => 1]);
    $candidate = pilotCardAttempt();
    $admits = fn (int $amount) => app(MarketplacePilotCap::class)->admits($candidate, $amount);
    expect($admits(34008))->toBeTrue()->and($admits(34009))->toBeFalse();
    $refunded = [];
    foreach ([5350, 642] as $amount) {
        $uuid = (string) Str::uuid();
        $op = Operation::create(['uuid' => $uuid, 'kind' => 'native_refund', 'status' => 'completed', 'subject_id' => $line->id,
            'payload' => ['expected_cents' => $amount], 'result' => [
                'id' => 're_'.$amount, 'status' => 'succeeded', 'amount' => $amount, 'currency' => 'usd', 'payment_intent' => 'pi_test',
                'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_refund' => $uuid],
            ]]);
        expect($admits(34009))->toBeFalse();
        $refunded[$uuid] = 'tax_'.$amount;
        $checkout->update(['provider_cart' => [...$checkout->provider_cart, 'tax_reversals' => $refunded]]);
        if ($amount === 5350) {
            expect($admits(34009))->toBeFalse();
        }
    }
    expect($admits(40000))->toBeTrue();
    $op->update(['result' => [...$op->result, 'payment_intent' => 'pi_wrong']]);
    expect($admits(34009))->toBeFalse();
});

test('dedicated live card starts verify funding outside the reservation lock and release on failure', function () {
    pilotCardPrices();
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.publishable_key' => 'pk_live_fixture']);
    $row = pilotCardAttempt();
    $merchant = [...$row->snapshot['merchant'], 'livemode' => true];
    $row->update(['snapshot' => [...$row->snapshot, 'merchant' => $merchant]]);
    $depth = DB::transactionLevel();
    $funds = Mockery::mock(MarketplaceTransferFunds::class);
    $funds->shouldReceive('assertPilotFunded')->once()->with($merchant)->andReturnUsing(function () use ($depth) {
        expect(DB::transactionLevel())->toBe($depth);
        abort(409);
    });
    app()->instance(MarketplaceTransferFunds::class, $funds);
    expect(fn () => app(MarketplaceCardWindow::class)->begin($row))->toThrow(ValidationException::class)
        ->and($row->fresh()->status)->toBe('cancelled');
    Http::assertNothingSent();
});
