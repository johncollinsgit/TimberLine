<?php

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\BagDelivery;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\EventPickupStock;
use App\Services\Marketplace\ExternalOrderStores;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCardPricing;
use App\Services\Marketplace\MarketplaceCardWindow;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceStock;
use App\Services\Marketplace\SellerLaunch;
use App\Services\Marketplace\SquarespaceReservations;
use App\Services\Marketplace\SquarespaceStock;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.squarespace' => ['enabled' => true, 'client_id' => 'test', 'client_secret' => 'test'],
        'marketplace.stripe_platform' => ['enabled' => true, 'secret' => 'sk_test_market', 'account_id' => 'acct_market',
            'live' => false, 'manual_cards' => true, 'publishable_key' => 'pk_test_fixture', 'webhook_secret' => 'whsec_market'],
        'services.stripe.secret' => 'sk_test_platform', 'services.stripe.account_id' => 'acct_platform',
        'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => ['markets-and-makers']]]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings()->update(['checkout_enabled' => true, 'support_email' => 'help@example.test',
        'shipping_policy' => 'US', 'return_policy' => 'Contact us', 'privacy_policy' => 'Private',
        'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true]]);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Pine Pottery', 'slug' => 'pine-pottery', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Local pottery',
        'tenant_id' => Tenant::create(['name' => 'Pine Pottery', 'slug' => 'pine-pottery'])->id]);
    RateAcceptance::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'rate_id' => app(MarketplaceRates::class)->global()->id]);
    $pickup = PickupLocation::create(['name' => 'Gallery', 'active' => true, 'instructions' => 'Ask at the desk.', 'address' => '10 Example Street', 'shopify_location_gid' => 'eb:gallery',
        'tax_address' => ['line1' => '10 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29642', 'country' => 'US']]);
    $this->group = 'pickup:'.$pickup->id;
    $this->listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'blue-cup', 'title' => 'Cup', 'variant_label' => 'Blue',
        'stock_quantity' => 3, 'price_cents' => 1200, 'description' => 'Glazed', 'images' => [], 'category' => 'Home',
        'status' => 'approved', 'revision' => 1, 'shipping' => true, 'pickup_location_ids' => [$pickup->id]]);
    $this->site = SquarespaceStore::create(['maker_id' => $this->maker->id, 'website_id' => 'site', 'name' => 'Pottery',
        'status' => 'connected', 'access_token' => 'access', 'access_token_expires_at' => now()->addMinutes(30),
        'refresh_token' => 'refresh', 'refresh_token_expires_at' => now()->addDays(5)]);
    $this->variant = SquarespaceVariant::create(['store_id' => $this->site->id, 'listing_id' => $this->listing->id,
        'product_id' => 'product1', 'variant_id' => 'blue', 'sku' => '001', 'confirmed_at' => now()]);
    $this->stock = app(MarketplaceStock::class);
    $this->remote = app(SquarespaceStock::class);
    $this->bag = app(MarketplaceCheckout::class);
    request()->setLaravelSession(app('session')->driver());
    $this->prepare = function (int $quantity = 1, ?Listing $extra = null) {
        request()->session()->flush();
        $this->bag->add(request(), $this->listing->fresh(), $quantity, $this->group);
        if ($extra) {
            $this->bag->add(request(), $extra, 1, $this->group);
        }

        return app(MarketplaceNativeCheckout::class)->prepare(request(), $this->group, (string) Str::uuid());
    };
    $this->state = $state = (object) ['units' => 3, 'price' => '12.00', 'visible' => true, 'unlimited' => false,
        'lost' => false, 'conflict' => null, 'brokenPage' => false, 'attempts' => [], 'applied' => [], 'intents' => 0];
    Http::fake(function ($request) use ($state) {
        $url = $request->url();
        $path = parse_url($url, PHP_URL_PATH);
        if (str_starts_with($url, 'https://api.stripe.com/')) {
            expect($state->applied)->not->toBeEmpty();
            if ($path === '/v1/account') {
                return Http::response(['id' => 'acct_market', 'country' => 'US']);
            }
            if ($path === '/v1/tax/calculations') {
                $line = $request['line_items'][0];

                $state->tax = ['id' => 'taxcalc_test', 'livemode' => false, 'currency' => 'usd', 'expires_at' => now()->addDay()->timestamp,
                    'amount_total' => (int) $line['amount'], 'line_items' => ['has_more' => false, 'data' => [[...$line,
                        'quantity' => (int) $line['quantity'], 'id' => 'tax_li_test', 'amount' => (int) $line['amount'], 'amount_tax' => 0]]]];

                return Http::response($state->tax);
            }
            if ($path === '/v1/tax/transactions/create_from_calculation') {
                return Http::response([...$state->tax, 'id' => 'tax_final', 'type' => 'transaction', 'reference' => $request['reference']]);
            }
            if ($path === '/v1/refunds') {
                return Http::response(['data' => [], 'has_more' => false]);
            }
            if ($path === '/v1/payment_intents/pi_market/capture') {
                $amount = (int) $request['amount_to_capture'];
                $state->intent['latest_charge'] = [...$state->intent['latest_charge'], 'captured' => true, 'amount_captured' => $amount];
                $state->intent = [...$state->intent, 'status' => 'succeeded', 'amount_received' => $amount, 'amount_capturable' => 0];

                return Http::response($state->intent);
            }
            if ($path === '/v1/payment_intents/pi_market') {
                return Http::response($state->intent);
            }
            expect($path)->toBe('/v1/payment_intents')->and($request['capture_method'])->toBe('manual');
            $state->intents++;
            $state->intent = [...$request->data(), 'amount' => (int) $request['amount'], 'livemode' => false,
                'id' => 'pi_market', 'client_secret' => 'pi_market_secret_test', 'status' => 'requires_payment_method'];

            return Http::response($state->intent);
        }
        expect(parse_url($url, PHP_URL_HOST))->toBe('api.squarespace.com')->and($request->header('Authorization'))->toBe(['Bearer access']);
        if ($path === '/v2/commerce/products/product1') {
            return Http::response(['products' => [['id' => 'product1', 'name' => 'Cup', 'type' => 'PHYSICAL', 'isVisible' => $state->visible,
                'variants' => [['id' => 'blue', 'attributes' => ['Color' => 'Blue'], 'sku' => '001',
                    'stock' => ['unlimited' => $state->unlimited, 'quantity' => $state->units],
                    'pricing' => ['basePrice' => ['currency' => 'USD', 'value' => $state->price]]]]]]]);
        }
        $item = ['variantId' => 'blue', 'quantity' => $state->units, 'isUnlimited' => $state->unlimited];
        if ($path === '/1.0/commerce/inventory') {
            if (! isset($request['cursor']) || $state->brokenPage) {
                return Http::response(['inventory' => [['variantId' => 'other', 'quantity' => 999, 'isUnlimited' => false]],
                    'pagination' => ['hasNextPage' => true, 'nextPageCursor' => 'next', 'nextPageUrl' => 'https://invalid.example.test']]);
            }
            expect($request['cursor'])->toBe('next');

            return Http::response(['inventory' => [$item], 'pagination' => ['hasNextPage' => false]]);
        }
        if ($path === '/1.0/commerce/inventory/blue') {
            return Http::response(['inventory' => [$item]]);
        }
        expect($path)->toBe('/1.0/commerce/inventory/adjustments')->and($request->method())->toBe('POST');
        $key = $request->header('Idempotency-Key')[0];
        $body = $request->data();
        $state->attempts[] = [$key, $body];
        $method = array_key_first($body);
        expect(Str::isUuid($key))->toBeTrue()->and($method)->toBeIn(['incrementOperations', 'decrementOperations'])
            ->and($body)->toHaveCount(1)->and($body[$method][0]['variantId'])->toBe('blue');
        if (isset($state->applied[$key])) {
            return Http::response('', 204);
        }
        if ($state->conflict) {
            return Http::response(['type' => 'CONFLICT', 'subtype' => $state->conflict], 409);
        }
        $delta = $body[$method][0]['quantity'] * ($method === 'incrementOperations' ? 1 : -1);
        $state->units += $delta;
        $state->applied[$key] = $delta;
        if ($state->lost) {
            $state->lost = false;
            throw new ConnectionException('Simulated lost adjustment');
        }

        return Http::response('', 204);
    });
});

it('uses one finite pool across delivery options and fails closed on a broken page, unlimited or stale stock', function () {
    $this->state->units = 2;
    $this->remote->refresh($this->site);
    $listing = $this->listing->fresh();
    expect(SquarespaceStock::levels($listing))->toBe(['eb:'.$this->group => 2, 'eb:shipping:'.$this->maker->id => 2])
        ->and($listing->stock_quantity)->toBe(2)->and(InventoryLevel::count())->toBe(0);
    $this->bag->add(request(), $listing, 2, $this->group);
    $plan = app(BagDelivery::class)->choices(request(), $this->bag->groups(request()));
    expect($plan['items'][$listing->id.':'.$this->group]['maximum'])->toBe(2)
        ->and(fn () => $this->bag->add(request(), $listing, 1, $this->group))->toThrow(ValidationException::class);
    $this->state->brokenPage = true;
    expect(fn () => $this->remote->refresh($this->site))->toThrow(HttpException::class)
        ->and(SquarespaceStock::levels($listing->fresh()))->toBe([])->and($this->variant->fresh()->confirmed_at)->toBeNull();
    $this->state->brokenPage = false;
    $this->state->unlimited = true;
    $this->remote->refresh($this->site);
    expect($listing->fresh()->stock_quantity)->toBe(0);
    $this->state->unlimited = false;
    $this->remote->refresh($this->site);
    $this->travel(15)->minutes();
    expect(app(SellerLaunch::class)->allowed($listing, 'shipping'))->toBeFalse()
        ->and(fn () => ($this->prepare)())->toThrow(ValidationException::class)->and($this->state->attempts)->toBeEmpty();
});

it('excludes unavailable options from saved suggestions and video purchases while preserving the save', function (string $case) {
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    $favorites = app(CustomerFavorites::class);
    $favorites->setPreference($this->owner, $this->listing, 'saved', true);
    $tag = fn () => app(MakerVideoCatalog::class)->resolve($this->maker, 'marketplace:'.$this->listing->id);
    expect($favorites->forEmptyBag($this->owner))->toHaveCount(1)->and($tag()['available'])->toBeTrue();
    match ($case) {
        'stale' => $this->travel(15)->minutes(),
        'disconnected' => $this->site->clearGrant('disconnected'),
        'disabled' => config(['marketplace.squarespace.enabled' => false]),
        'wrong maker' => SquarespaceStore::whereKey($this->site)->update(['maker_id' => 999]),
    };
    expect($favorites->forEmptyBag($this->owner))->toBeEmpty()
        ->and($favorites->productPreferences($this->owner, $this->listing))->toContain('saved')
        ->and($tag())->toMatchArray(['available' => false, 'href' => null, 'preview_url' => null]);
    Http::assertNothingSent();
})->with(['stale', 'disconnected', 'disabled', 'wrong maker']);

it('holds before Stripe and commits the last units once without creating a store order', function () {
    $first = ($this->prepare)(3);
    $second = ($this->prepare)();
    expect($this->state->attempts)->toBeEmpty()->and($first->expires_at->diffInMinutes($first->created_at, true))->toBe(15.0)
        ->and($this->remote->hasPending($this->site))->toBeTrue();
    $checkout = app(MarketplaceCardWindow::class)->begin($first);
    expect($checkout->status)->toBe('card_ready')->and($this->state->intents)->toBe(1)->and($this->listing->fresh()->stock_quantity)->toBe(0)
        ->and(fn () => app(MarketplaceCardWindow::class)->begin($second))->toThrow(ValidationException::class)
        ->and($second->fresh()->status)->toBe('cancelled');
    $this->state->intent = [...$this->state->intent, 'status' => 'requires_capture', 'amount_capturable' => 3600,
        'latest_charge' => ['id' => 'ch_market', 'payment_intent' => 'pi_market', 'currency' => 'usd', 'amount' => 3600,
            'billing_details' => ['email' => 'buyer@example.test'], 'created' => now()->timestamp,
            'payment_method_details' => ['card' => ['capture_before' => now()->addDay()->timestamp]]]];
    $native = app(MarketplaceNativeCheckout::class);
    expect($native->reconcile($checkout))->toBeNull()->and($checkout->fresh()->status)->toBe('card_held');
    $this->travel(31)->minutes();
    $paid = $native->reconcile($checkout);
    expect($paid->status)->toBe('paid')->and($native->reconcile($checkout)->id)->toBe($paid->id)
        ->and($paid->lines()->sole()->quantity)->toBe(3)->and(LedgerEntry::where('kind', 'merchandise')->count())->toBe(1);
    $this->stock->settle($checkout, false);
    expect($this->remote->recover())->toBe(0)->and($this->remote->hasPending($this->site))->toBeFalse()
        ->and(array_values($this->state->applied))->toBe([-3])->and(InventoryLevel::count())->toBe(0)
        ->and(StockReservation::whereNotNull('committed_at')->count())->toBe(1)
        ->and(Operation::where('kind', ExternalOrderStores::DELIVERY)->exists())->toBeFalse();
});

it('releases on confirmed card cancellation even after the product is hidden', function () {
    $card = app(MarketplaceCardWindow::class);
    $checkout = $card->begin(($this->prepare)());
    $this->state->visible = false;
    $this->state->intent['status'] = 'canceled';
    $card->sync($checkout);
    $card->sync($checkout);
    expect($checkout->fresh()->status)->toBe('cancelled')->and($this->remote->recover())->toBe(0)
        ->and(array_values($this->state->applied))->toBe([-1, 1])->and($this->listing->fresh()->stock_quantity)->toBe(3);
});

it('returns only removed units, including a lost increment response', function () {
    $row = ($this->prepare)(3);
    $this->stock->confirmReservations($row);
    $this->stock->confirmReservations($row);
    $reduced = app(MarketplaceCardPricing::class)->reduced($row->snapshot, [$this->listing->id => 2]);
    DB::transaction(function () use ($row, $reduced) {
        $this->stock->reduce($row, $reduced['lines']);
        $row->update(['snapshot' => $reduced]);
    });
    $this->stock->settle($row, true);
    $this->state->lost = true;
    expect($this->state->units)->toBe(0)->and($this->remote->recover())->toBe(1)
        ->and($this->remote->hasPending($this->site))->toBeTrue()->and($this->remote->recover())->toBe(0)
        ->and($this->remote->hasPending($this->site))->toBeFalse()->and($this->state->attempts[1])->toBe($this->state->attempts[2])
        ->and(array_values($this->state->applied))->toBe([-3, 2])->and($this->listing->fresh()->stock_quantity)->toBe(2);
});

it('credits inspected event goods once after a confirmed refund and no sooner', function () {
    $row = ($this->prepare)(2);
    $this->stock->confirmReservations($row);
    $this->stock->settle($row, true);
    $refund = (string) Str::uuid();
    $row->update(['status' => 'paid', 'paid_at' => now(), 'provider_cart' => ['tax_reversals' => [$refund => 'tax_reversal']]]);
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => $row->id, 'provider_order_gid' => 'pi_market',
        'number' => '1', 'group_key' => $row->group_key, 'merchandise_cents' => 2400, 'total_cents' => 2400,
        'customer' => [], 'email_hash' => str_repeat('a', 64), 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => $this->listing->id, 'quantity' => 2,
        'refunded_quantity' => 2, 'title' => 'Cup', 'provider_line_gid' => 'market_line', 'unit_price_cents' => 1200,
        'maker_unit_cents' => 1000, 'rate_id' => $row->snapshot['lines'][0]['rate_id']]);
    EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => 10, 'status' => 'refunded', 'refund_key' => $refund,
        'terms' => ['kind' => 'resellable'], 'private_details' => ['no_show_units' => 2], 'organizer_assignment_id' => 1,
        'organizer_identity_id' => 1, 'reminder_at' => now(), 'resolve_at' => now()]);
    $inspect = fn () => app(EventPickupStock::class)->review($this->maker, $this->owner, $line->id, 1);
    expect($inspect)->toThrow(HttpException::class);
    Operation::create(['kind' => 'native_refund', 'status' => 'completed', 'subject_id' => $line->id, 'uuid' => $refund,
        'payload' => ['quantity' => 2], 'result' => ['id' => 're_market', 'status' => 'succeeded']]);
    LedgerEntry::create(['kind' => 'refund', 'maker_id' => $this->maker->id, 'order_line_id' => $line->id,
        'source_key' => 'native-refund:re_market:'.$line->id, 'amount_cents' => -2000]);
    expect($this->remote->recover())->toBe(0)->and($this->state->units)->toBe(1);
    $inspect();
    $inspect();
    expect($this->remote->recover())->toBe(0)->and($this->remote->recover())->toBe(0)
        ->and(array_values($this->state->applied))->toBe([-2, 1])->and(InventoryLevel::count())->toBe(0);
});

it('cancels expired setups and restores an interrupted hold only after proving it', function (bool $sent) {
    $row = ($this->prepare)();
    if ($sent) {
        $this->state->lost = true;
        expect(fn () => app(MarketplaceCardWindow::class)->begin($row))->toThrow(ValidationException::class)
            ->and(fn () => $this->stock->settle($row, true))->toThrow(HttpException::class);
    }
    $this->travelTo($row->expires_at);
    app(MarketplaceCardWindow::class)->sync($row);
    app(MarketplaceCardWindow::class)->sync($row);
    $this->state->visible = false;
    expect($row->fresh()->status)->toBe('cancelled')->and($this->remote->recover())->toBe(0)
        ->and($this->remote->recover())->toBe(0)->and($this->state->units)->toBe(3)->and($this->state->intents)->toBe(0)
        ->and(array_values($this->state->applied))->toBe($sent ? [-1, 1] : [])
        ->and($this->remote->hasPending($this->site))->toBeFalse();
    if ($sent) {
        expect($this->state->attempts[0])->toBe($this->state->attempts[1]);
    }
})->with(['unsubmitted hold' => false, 'lost acknowledgement' => true]);

it('releases native reservations on a refused decrement and never invents a return', function () {
    $local = $this->listing->replicate()->fill(['slug' => 'local', 'stock_quantity' => 0]);
    $local->save();
    $this->stock->adjust($local, 'eb:'.$this->group, 1);
    $row = ($this->prepare)(1, $local);
    $this->state->conflict = 'INSUFFICIENT_STOCK';
    expect($local->fresh()->stock_quantity)->toBe(0)
        ->and(fn () => app(MarketplaceCardWindow::class)->begin($row))->toThrow(ValidationException::class)
        ->and($row->fresh()->status)->toBe('cancelled')->and($this->state->intents)->toBe(0)
        ->and($this->remote->recover())->toBe(0)->and($local->fresh()->stock_quantity)->toBe(1)
        ->and($this->state->applied)->toBeEmpty()->and($this->state->attempts)->toHaveCount(1);
});

it('does not mutate remote stock on stale or unauthorized terms', function (string $case) {
    $row = ($this->prepare)();
    match ($case) {
        'price' => $this->state->price = '17.00',
        'hidden' => $this->state->visible = false,
        'unlimited' => $this->state->unlimited = true,
        'revoked' => $this->site->clearGrant('disconnected'),
        'paused' => config(['marketplace.squarespace.enabled' => false]),
        'owner' => $this->maker->update(['tenant_id' => null]),
        'revision' => $this->listing->increment('revision'),
        'expired' => $this->travelTo($row->expires_at),
    };
    expect(fn () => $this->stock->confirmReservations($row))->toThrow(ValidationException::class)
        ->and($this->state->attempts)->toBeEmpty()->and($this->state->intents)->toBe(0);
})->with(['price', 'hidden', 'unlimited', 'revoked', 'paused', 'owner', 'revision', 'expired']);

it('retains a concurrent attempt for review before its idempotency guarantee expires', function () {
    $row = ($this->prepare)();
    $this->state->conflict = 'CONCURRENT_MODIFICATION';
    expect(fn () => $this->stock->confirmReservations($row))->toThrow(ValidationException::class);
    $this->travel(47)->hours();
    expect($this->remote->recover())->toBe(1)->and($this->state->attempts)->toHaveCount(1)
        ->and(Operation::where('kind', SquarespaceReservations::HOLD)->sole()->status)->toBe('review')
        ->and($this->remote->hasPending($this->site))->toBeTrue();
});

it('does not reopen changed commercial terms on a lost response', function () {
    $row = ($this->prepare)(3);
    $this->state->lost = true;
    expect(fn () => $this->stock->confirmReservations($row))->toThrow(ValidationException::class);
    $this->state->price = '25.00';
    expect(fn () => $this->stock->confirmReservations($row))->toThrow(ValidationException::class)
        ->and($this->state->attempts)->toHaveCount(1)->and($this->state->intents)->toBe(0);
    $this->travelTo($row->expires_at);
    app(MarketplaceCardWindow::class)->sync($row);
    expect($this->remote->recover())->toBe(0)->and(array_values($this->state->applied))->toBe([-3, 3]);
});

it('never writes before commit or retries an adjustment against a different website', function () {
    $row = ($this->prepare)();
    expect(fn () => DB::transaction(fn () => $this->stock->confirmReservations($row)))->toThrow(ValidationException::class);
    Http::assertNothingSent();
    $this->stock->confirmReservations($row);
    $this->stock->settle($row, false);
    $row->update(['status' => 'cancelled']);
    SquarespaceStore::whereKey($this->site)->update(['website_id' => 'different-site']);
    expect($this->remote->recover())->toBe(1)->and($this->state->attempts)->toHaveCount(1)
        ->and(Operation::where('kind', SquarespaceReservations::RELEASE)->sole()->status)->toBe('prepared');
});

it('blocks both a local adjustment and a competing external fulfillment connection', function () {
    $listing = $this->listing;
    $stores = app(ExternalOrderStores::class);
    config(['marketplace.squarespace.enabled' => false]);
    expect(fn () => $this->stock->adjust($listing, 'eb:'.$this->group, 1))->toThrow(HttpException::class)
        ->and(fn () => $stores->bind($this->maker, $listing, 1, 'product1', 'blue', $this->owner->id))->toThrow(HttpException::class);
    Operation::create(['uuid' => $stores->key($listing), 'kind' => ExternalOrderStores::BINDING,
        'subject_id' => $this->maker->id, 'status' => 'active', 'payload' => []]);
    expect($stores->available($listing))->toBeFalse()->and(InventoryLevel::count())->toBe(0);
    Http::assertNothingSent();
});
