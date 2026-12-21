<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\StockReservation;
use App\Services\ManagedWebsite\WebsiteStripeService;
use App\Services\Marketplace\MarketplaceCardPricing;
use App\Services\Marketplace\MarketplaceCardWindow;
use App\Services\Marketplace\MarketplaceStock;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.stripe_platform' => ['account_id' => 'acct_pickupfixture', 'secret' => 'sk_test_pickupfixture',
        'live' => false, 'publishable_key' => 'pk_test_pickupfixture']]);
    $this->account = ['id' => 'acct_pickupfixture', 'country' => 'US'];
    $this->address = ['line1' => '100 Example Road', 'line2' => 'Suite 8', 'city' => 'Easley',
        'state' => 'SC', 'postal_code' => '29642', 'country' => 'US'];
    $this->snapshot = ['manual_card' => true, 'pickup' => ['tax_address' => $this->address], 'shipping_cents' => 0,
        'merchant' => ['stripe_platform' => true, 'account_id' => $this->account['id'], 'livemode' => false,
            'api_version' => WebsiteStripeService::API_VERSION, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()],
        'lines' => [['listing_id' => 33, 'quantity' => 1, 'net_unit_cents' => 1200]]];
});

it('accepts US pickup addresses including ZIP+4 and optional suites', function () {
    $location = new PickupLocation(['tax_address' => $this->address]);
    expect($location->hasValidTaxAddress())->toBeTrue();
    $location->tax_address = [...$this->address, 'line2' => null, 'city' => 'Boston', 'state' => 'MA', 'postal_code' => '02108-1234'];
    expect($location->hasValidTaxAddress())->toBeTrue();
});

it('rejects invalid pickup addresses before requesting a tax quote', function (array $changes) {
    Http::fake();
    $location = new PickupLocation(['tax_address' => [...$this->address, ...$changes]]);
    expect($location->hasValidTaxAddress())->toBeFalse();
    $snapshot = [...$this->snapshot, 'pickup' => ['tax_address' => $location->tax_address]];
    expect(fn () => app(MarketplaceCardPricing::class)->quote($snapshot, 'invalid'))->toThrow(ValidationException::class);
    Http::assertNothingSent();
})->with([
    'non-US' => [['country' => 'CA']], 'empty street' => [['line1' => ' ']], 'missing city' => [['city' => null]],
    'unknown state' => [['state' => 'ZZ']], 'short ZIP' => [['postal_code' => '2964']], 'invalid ZIP+4' => [['postal_code' => '29642-123']],
]);

it('quotes a single $12 trimmer at the frozen studio address without shipping charges', function () {
    Http::fake([
        'https://api.stripe.com/v1/account' => Http::response($this->account),
        'https://api.stripe.com/v1/tax/calculations' => Http::response([
            'id' => 'taxcalc_pickup', 'livemode' => false, 'currency' => 'usd', 'expires_at' => now()->addDay()->timestamp,
            'amount_total' => 1284, 'line_items' => ['has_more' => false, 'data' => [['id' => 'tax_li_pickup', 'reference' => '33',
                'amount' => 1200, 'amount_tax' => 84, 'quantity' => 1, 'tax_behavior' => 'exclusive']]],
        ]),
    ]);
    $quote = app(MarketplaceCardPricing::class)->quote($this->snapshot, 'trimmer');
    expect($quote['total'])->toBe(1284)->and($quote['tax'])->toBe(84)->and($quote['shipping_tax'])->toBe(0);
    [$request] = Http::recorded(fn (Request $request) => $request->url() === 'https://api.stripe.com/v1/tax/calculations')->sole();
    expect($request->method())->toBe('POST')->and($request->header('Idempotency-Key'))->toBe(['mm-tax-trimmer'])
        ->and($request['currency'])->toBe('usd')->and($request->data())->not->toHaveKey('shipping_cost')
        ->and($request['customer_details'])->toBe(['address_source' => 'shipping', 'address' => $this->address])
        ->and($request['line_items'])->toBe([['amount' => 1200, 'quantity' => 1, 'reference' => '33', 'tax_behavior' => 'exclusive']]);
    Http::assertSentCount(2);
});

it('returns held stock once and gives only a safe, relevant error when setup fails', function (bool $taxFailure) {
    Http::fake([
        'https://api.stripe.com/v1/account' => $taxFailure ? Http::response($this->account) : Http::response(['error' => 'private details'], 403),
        'https://api.stripe.com/v1/tax/calculations' => Http::response(['error' => 'private details'], 503),
    ]);
    $listing = Listing::create(['id' => 33, 'maker_id' => 1, 'title' => 'Wick Trimmer', 'slug' => 'trimmer', 'category' => 'Home',
        'description' => 'Fixture', 'images' => [], 'price_cents' => 1200, 'pickup_location_ids' => [1]]);
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'provider' => 'stripe', 'status' => 'card_setup',
        'session_hash' => str_repeat('a', 64), 'group_key' => 'pickup:1', 'snapshot' => $this->snapshot, 'expires_at' => now()->addMinutes(15)]);
    $stock = app(MarketplaceStock::class);
    $stock->adjust($listing, 'eb:pickup:1', 1);
    $stock->reserve($checkout, $listing, 1, 'pickup:1');
    expect($listing->refresh()->stock_quantity)->toBe(0);
    $cards = app(MarketplaceCardWindow::class);
    try {
        $cards->begin($checkout);
        $this->fail('The checkout should stop before creating a card payment.');
    } catch (ValidationException $error) {
        $message = $error->errors()['checkout'][0];
        expect($error->redirectTo)->toBe('/cart')
            ->and($message)->toContain('hasn’t been charged')->not->toContain('private details', 'delivery details')
            ->and(str_contains($message, 'tax for this pickup location'))->toBe($taxFailure);
    }
    expect($cards->begin($checkout->refresh())->status)->toBe('cancelled')
        ->and(StockReservation::sole()->released_at)->not->toBeNull()
        ->and(StockReservation::sole()->committed_at)->toBeNull()
        ->and($listing->refresh()->stock_quantity)->toBe(1);
    Http::assertSentCount($taxFailure ? 2 : 1);
})->with(['tax calculation' => true, 'unrelated payment account error' => false]);
