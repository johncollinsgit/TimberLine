<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\PickupOffer;
use App\Models\Marketplace\PickupProgram;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    $this->withoutVite();
    config([
        'app.url' => 'https://app.again.test', 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.enabled' => true, 'marketplace.checkout_enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.basket_design_preview' => true, 'marketplace.shop_again' => true,
        'marketplace.market_reminders' => true,
        'marketplace.stripe_webhook_secret' => 'whsec_again_fixture', 'services.stripe.secret' => 'sk_test_again_fixture',
        'services.stripe.account_id' => 'acct_platformfixture',
        'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => ['markets-and-makers']],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => config('marketplace.host'), 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_againfixture',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings()->update(['checkout_enabled' => true, 'support_email' => 'support@example.test',
        'shipping_policy' => 'US shipping', 'return_policy' => 'Contact the maker', 'privacy_policy' => 'Private orders',
        'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true,
            'promotion_bps' => 1000, 'promotion_subsidy_limit_cents' => 400, 'shipping_per_maker_cents' => 600]]);
    $this->buyer = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->seller = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Cedar Grove Studio', 'slug' => 'cedar-grove-studio', 'city' => 'Easley',
        'story' => 'Soy candles poured in small batches.', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->seller->id, 'role' => 'owner', 'active' => true]);
    RateAcceptance::create(['maker_id' => $this->maker->id, 'identity_id' => $this->seller->id, 'rate_id' => app(MarketplaceRates::class)->global()->id]);

    $create = function (string $title, int $price, string $image): Listing {
        $listing = Listing::create(['maker_id' => $this->maker->id, 'title' => $title, 'slug' => Str::slug($title),
            'category' => 'Candles', 'description' => 'From our studio in Easley.', 'price_cents' => $price, 'shipping' => true,
            'images' => ['/images/marketplace/'.$image], 'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
        app(MarketplaceCatalog::class)->allocate($listing, 5, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->seller);

        return $listing->refresh();
    };
    $this->tool = $create('Wick trimmer', 1500, 'modern-forestry/pouring-candles.webp');
    $this->candle = $create('Cedar & pine soy candle', 2400, 'categories/candles.jpg');
    $this->other = $create('Ceramic candle holder', 1200, 'categories/ceramics.jpg');
    $checkout = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
        'group_key' => 'shipping', 'status' => 'paid', 'snapshot' => ['lines' => []], 'expires_at' => now()->subDay()]);
    $this->order = Order::create(['checkout_id' => $checkout->id, 'identity_id' => $this->buyer->id, 'provider' => 'stripe',
        'number' => 'MB-1042', 'provider_order_gid' => 'fixture-1042', 'customer' => ['email' => $this->buyer->email],
        'email_hash' => hash('sha256', $this->buyer->email), 'group_key' => 'shipping', 'total_cents' => 1400,
        'merchandise_cents' => 1400, 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()->subWeek()]);
    $this->line = shopAgainPurchase($this->order, $this->tool, 1400);
    $this->base = 'https://marketsandmakers.test';
    $this->receipt = $this->base.'/account/orders/'.$this->order->id;
    $this->again = $this->receipt.'/shop-again';
    $this->bag = $this->base.'/cart';
    $this->withSession(['marketplace_identity' => $this->buyer->id]);
});

function shopAgainPurchase(Order $order, Listing $listing, int $price): OrderLine
{
    $checkout = $order->checkout;
    $checkout->update(['snapshot' => ['lines' => [...$checkout->snapshot['lines'], ['listing_id' => $listing->id,
        'maker_id' => $listing->maker_id, 'images' => $listing->images, 'price_cents' => $price, 'quantity' => 1]]]]);

    return $order->lines()->create(['maker_id' => $listing->maker_id, 'listing_id' => $listing->id, 'title' => $listing->title,
        'provider_line_gid' => 'fixture-'.$listing->id, 'quantity' => 1, 'unit_price_cents' => $price,
        'maker_unit_cents' => $price - 200, 'rate_id' => app(MarketplaceRates::class)->global()->id,
        'fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()->subDay()]);
}

function shopAgainForm(TestResponse $page): array
{
    $items = [];
    foreach ($page->viewData('items') as $id => $item) {
        if ($item['options']) {
            $items[$id] = ['include' => '1', 'quantity' => 1, 'group' => $item['preferred'],
                'offers' => array_map(fn ($option) => $option['token'], $item['options'])];
        }
    }

    return ['attempt' => $page->viewData('attempt'), 'items' => $items];
}

function shopAgainCapture(string $name, TestResponse $page): void
{
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/again-'.$name.'.html', $page->getContent());
    }
}

test('a retained tool uses the current discount and a candle suggestion stays out of the bag even on retry', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    config(['marketplace.shop_again' => false]);
    shopAgainCapture('before', $this->get($this->receipt)->assertOk()->assertDontSee('Shop again'));
    $this->get($this->again)->assertNotFound();
    $this->post($this->again)->assertNotFound();
    config(['marketplace.shop_again' => true]);
    shopAgainCapture('receipt', $this->get($this->receipt)->assertOk()->assertSee('Shop again')->assertSee($this->again));
    $page = $this->get($this->again)->assertOk()->assertSee('$13.50 each')->assertSee('Last time $14.00')
        ->assertSee('Ship to me')->assertSee('Pair it with a candle')->assertSee($this->candle->title)->assertSee('$21.60')
        ->assertDontSee($this->other->title)->assertSee('data-repeat-item="1350"', false);
    shopAgainCapture('form', $page);
    $payload = shopAgainForm($page);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSee($this->tool->title)->assertDontSee($this->candle->title);
    shopAgainCapture('bag', $bag);
    expect($bag->viewData('prices')['shipping']['discount'])->toBe(150)
        ->and($bag->viewData('groups')['shipping']['subtotal_cents'])->toBe(1500);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    expect(session('marketplace_cart'))->toBe([$this->tool->id.':shipping' => ['listing_id' => $this->tool->id, 'quantity' => 1, 'group' => 'shipping']])
        ->and($this->line->fresh()->unit_price_cents)->toBe(1400)->and(Checkout::count())->toBe(1)
        ->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    $this->get($this->again)->assertOk()->assertSee('Already in your bag.')->assertDontSee('Add to bag');
    Http::assertNothingSent();
});

test('only the signed-in buyer may open or submit an order', function (): void {
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $this->flushSession();
    $this->get($this->again)->assertForbidden();
    $this->post($this->again, $payload)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->again)->assertNotFound();
    $this->post($this->again, $payload)->assertNotFound();
    $this->order->update(['identity_id' => null]);
    $this->withSession(['marketplace_identity' => $this->buyer->id])->post($this->again, $payload)->assertNotFound();
    expect(session('marketplace_cart', []))->toBe([]);
});

test('receipt eligibility is checked again on submit', function (): void {
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    foreach ([
        [$this->order, 'status', 'cancelled'], [$this->order, 'test_mode', true], [$this->order, 'review_required', true],
        [$this->order->checkout, 'provider', MarketplaceHostedShopify::PROVIDER], [$this->line, 'refunded_quantity', 1],
        [$this->line, 'fulfillment_status', 'ready'], [$this->line, 'fulfilled_at', now()->addHour()],
    ] as [$model, $field, $value]) {
        $old = $model->refresh()->$field;
        $model->update([$field => $value]);
        $this->get($this->receipt)->assertOk()->assertDontSee('Shop again');
        $this->post($this->again, $payload)->assertRedirect($this->receipt);
        expect(session('marketplace_cart', []))->toBe([]);
        $model->update([$field => $old]);
    }
});

test('all selected items are reviewed together and a separate bag line survives every attempt', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $second = shopAgainPurchase($this->order, $this->other, 1200);
    $this->post($this->bag.'/add', ['listing_id' => $this->candle->id, 'quantity' => 2, 'group' => 'shipping'])->assertRedirect();
    $existing = session('marketplace_cart');
    $page = $this->get($this->again)->assertOk()->assertSee('data-include', false)->assertDontSee('Pair it with a candle');
    shopAgainCapture('multi', $page);
    $payload = shopAgainForm($page);
    expect($payload['items'])->toHaveCount(2);
    $invalid = $payload;
    $invalid['items'][$second->id]['quantity'] = 6;
    $this->postJson($this->again, $invalid)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart'))->toBe($existing);
    $this->other->update(['price_cents' => 1800]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart'))->toBe($existing);
    $fresh = shopAgainForm($this->get($this->again)->assertOk()->assertSee('$16.20 each'));
    $fresh['items'][$second->id]['quantity'] = 3;
    $this->post($this->again, $fresh)->assertRedirect($this->bag);
    expect(session('marketplace_cart'))->toBe([...$existing,
        $this->tool->id.':shipping' => ['listing_id' => $this->tool->id, 'quantity' => 1, 'group' => 'shipping'],
        $this->other->id.':shipping' => ['listing_id' => $this->other->id, 'quantity' => 3, 'group' => 'shipping'],
    ]);
});

test('newly unavailable merchandise and a paused store cannot be added from a saved form', function (): void {
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $this->tool->update(['status' => 'pending']);
    $this->get($this->again)->assertOk()->assertSee('Unavailable')->assertDontSee('Add to bag');
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->tool->update(['status' => 'approved']);
    $this->tool->levels()->update(['quantity' => 0]);
    $this->get($this->again)->assertOk()->assertSee('No delivery available')->assertDontSee('Add to bag');
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->tool->levels()->update(['quantity' => 5]);
    config(['marketplace.checkout_enabled' => false]);
    $this->get($this->again)->assertOk()->assertSee('Checkout is paused')->assertDontSee('Add to bag')->assertDontSee('Pair it with a candle');
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
});

test('retained quantities and a changed promotion need fresh choices and omitted items stay out', function (): void {
    $second = shopAgainPurchase($this->order, $this->other, 1200);
    $this->line->update(['quantity' => 3, 'refunded_quantity' => 1]);
    $first = $this->get($this->again)->assertOk();
    expect($first->viewData('items')[$this->line->id]['units'])->toBe(2);
    $payload = shopAgainForm($first);
    $this->line->update(['refunded_quantity' => 2]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'promotion_bps' => 0]]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
    $fresh = shopAgainForm($this->get($this->again)->assertOk()->assertSee('$15.00 each'));
    unset($fresh['items'][$second->id]['include']);
    $this->post($this->again, $fresh)->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->tool->id.':shipping']);
});

function shopAgainEvent(Maker $maker, Listing $tool, Identity $seller): array
{
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        test()->withVite();
    }
    $host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $location = PickupLocation::create(['name' => 'Saturday Market', 'address' => '200 Market Street, Easley, SC',
        'instructions' => 'Booth 2', 'shopify_location_gid' => 'eb:event:again', 'active' => true]);
    $start = now('America/New_York')->next('Saturday')->addWeek()->setTime(9, 0)->utc();
    $market = Market::create(['name' => $location->name, 'slug' => 'saturday', 'address' => $location->address,
        'status' => 'published', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4),
        'timezone' => 'America/New_York', 'pickup_location_id' => $location->id, 'created_by' => 1]);
    $market->makers()->attach($maker->id, ['status' => 'approved']);
    $claim = MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $market->id,
        'status' => 'approved', 'requested_name' => $market->name]);
    PickupProgram::create(['market_id' => $market->id, 'organizer_assignment_id' => $claim->id, 'active' => true]);
    $tool->update(['pickup_location_ids' => [$location->id]]);
    $offer = PickupOffer::create(['market_id' => $market->id, 'listing_id' => $tool->id, 'maker_id' => $maker->id,
        'kind' => 'resellable', 'accepted_by' => $seller->id, 'active' => true]);
    $group = 'pickup:'.$location->id;
    app(MarketplaceCatalog::class)->allocate($tool->fresh(), 2, 'eb:'.$group, (string) Str::uuid(), null, $seller);

    return [$location, $market, $offer, $group];
}

test('expired pickup cannot enter the new bag and another item needs its own delivery choice', function (bool $mixed): void {
    [, , $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $this->order->update(['group_key' => $group]);
    $this->tool->update(['shipping' => false]);
    if ($mixed) {
        $second = shopAgainPurchase($this->order, $this->other, 1200);
    }
    $page = $this->get($this->again)->assertOk()->assertSee('Pickup · Saturday Market');
    shopAgainCapture($mixed ? 'partial' : 'only', $page);
    $payload = shopAgainForm($page);
    $id = $this->line->id;
    expect(array_keys($payload['items'][$id]['offers']))->toBe([$group])
        ->and($payload['items'][$id]['group'])->toBe($group);
    $payload['items'][$id]['accepted'] = [$group => '1'];
    if ($mixed) {
        $payload['items'][$second->id]['group'] = 'shipping';
    }
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer));
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
    $shop = $this->base.'/makers/'.$this->maker->slug.'?section=products';
    $this->get($this->again)->assertOk()->assertDontSee('Pickup · Saturday Market')->assertSee($shop)->assertSeeText('Visit shop');
    $destination = $this->get($shop)->assertOk()->assertSeeText($this->maker->name)->assertSeeText($this->candle->title);
    shopAgainCapture('shop', $destination);
    if ($mixed) {
        unset($payload['items'][$id]);
        $this->post($this->again, $payload)->assertRedirect($this->bag);
        expect(array_keys(session('marketplace_cart')))->toBe([$this->other->id.':shipping']);
    }
    expect(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
})->with([false, true]);

test('event pickup requires fresh terms, valid quantities and an open deadline and matches the resulting bag', function (): void {
    [$location, $market, $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $page = $this->get($this->again)->assertOk()->assertSee('Ship to me')->assertSee('Pickup · Saturday Market')
        ->assertSee('I agree to these pickup terms')->assertSee('Start checkout by');
    shopAgainCapture('event', $page);
    $id = $this->line->id;
    $options = $page->viewData('items')[$id]['options'];
    $payload = shopAgainForm($page);
    expect(array_keys($options))->toBe(['shipping', $group])->and($options[$group]['limit'])->toBe(2)
        ->and($options['shipping']['limit'])->toBe(5)->and($payload['items'][$id]['group'])->toBe('shipping');
    $payload['items'][$id]['group'] = $group;
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $payload['items'][$id]['accepted'] = [$group => '1'];
    $payload['items'][$id]['quantity'] = 3;
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $payload['items'][$id]['quantity'] = 2;
    $market->update(['address' => '300 Market Street, Easley, SC']);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->post($this->again, $payload)->assertRedirect($this->again);
    $revised = $this->get($this->again)->assertOk()->assertSee('300 Market Street')->assertSee('value="2" required', false);
    shopAgainCapture('revised', $revised);
    $market->update(['address' => $location->address]);
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer), function () use ($payload): void {
        $this->get($this->again)->assertOk()->assertDontSee('Pickup · Saturday Market')->assertSee('Ship to me');
        $this->post($this->again, $payload)->assertRedirect($this->again);
        $closed = $this->get($this->again)->assertOk()->assertSee('Choose a new delivery option.')->assertDontSee('I agree to these pickup terms');
        shopAgainCapture('closed', $closed);
        $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    });
    expect(session('marketplace_cart', []))->toBe([]);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSee('Saturday Market');
    $key = $this->tool->id.':'.$group;
    $delivery = $bag->viewData('delivery')['items'][$key];
    expect(session('marketplace_cart')[$key]['agreement'])->toBe(app(EventPickupOffers::class)->agreement($offer))
        ->and($delivery['current']['agreement'])->toBe($options[$group]['agreement'])
        ->and($delivery['current']['cutoff_at'])->toBe($options[$group]['cutoff_at'])
        ->and($delivery['review'])->toBeFalse()->and($delivery['maximum'])->toBe(2)
        ->and($bag->viewData('prices')[$group]['discount'])->toBe(300);
    Http::assertNothingSent();
});

test('a repeat shipping checkout freezes fresh amounts and leaves the original paid receipt untouched', function (): void {
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    Http::assertNothingSent();

    $uuid = (string) Str::uuid();
    $session = 'cs_test_againfixture';
    $redirect = 'https://checkout.stripe.com/c/pay/'.$session;
    $sessions = 'https://api.stripe.com/v1/checkout/sessions';
    Http::fake([
        $sessions => Http::response(['id' => $session, 'url' => $redirect, 'status' => 'open', 'livemode' => false,
            'currency' => 'usd', 'client_reference_id' => $uuid]),
        $sessions.'/'.$session.'/line_items*' => Http::response(['has_more' => false, 'data' => [[
            'id' => 'li_againfixture', 'quantity' => 1, 'amount_total' => 1445,
            'price' => ['unit_amount' => 1350, 'product' => ['metadata' => ['marketplace_listing_id' => (string) $this->tool->id]]],
        ]]]),
        $sessions.'/'.$session.'?*' => fn () => Http::response([
            'id' => $session, 'status' => 'complete', 'payment_status' => 'paid', 'currency' => 'usd', 'livemode' => false,
            'metadata' => ['marketplace_checkout' => $uuid, 'marketplace_nonce' => Checkout::where('uuid', $uuid)->sole()->snapshot['nonce']],
            'automatic_tax' => ['status' => 'complete'], 'amount_subtotal' => 1350, 'amount_total' => 2087,
            'total_details' => ['amount_tax' => 137, 'amount_shipping' => 600], 'shipping_cost' => ['amount_tax' => 42],
            'customer_details' => ['email' => $this->buyer->email, 'name' => 'Test buyer'],
            'collected_information' => ['shipping_details' => ['name' => 'Test buyer', 'address' => [
                'line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US',
            ]]],
            'payment_intent' => ['id' => 'pi_againfixture', 'status' => 'succeeded', 'amount_received' => 2087,
                'currency' => 'usd', 'latest_charge' => ['disputed' => false, 'balance_transaction' => ['fee' => 90]]],
        ]),
        'https://api.stripe.com/v1/disputes*' => Http::response(['has_more' => false, 'data' => []]),
        'https://api.stripe.com/v1/refunds*' => Http::response(['has_more' => false, 'data' => []]),
    ]);
    $this->post($this->base.'/checkout', ['group' => 'shipping', 'uuid' => $uuid])->assertRedirect($redirect);
    $checkout = Checkout::where('uuid', $uuid)->sole();
    $line = $checkout->snapshot['lines'][0];
    expect($line['receipt_option'])->toBe($this->tool->receiptOption());
    expect($checkout->identity_id)->toBe($this->buyer->id)->and($checkout->snapshot['lines'])->toHaveCount(1)
        ->and($line['listing_id'])->toBe($this->tool->id)->and($line['price_cents'])->toBe(1500)
        ->and($line['discount_unit_cents'])->toBe(150)->and($line['net_unit_cents'])->toBe(1350)
        ->and($checkout->snapshot['shipping_cents'])->toBe(600);
    $paid = app(\App\Services\Marketplace\MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($paid->test_mode)->toBeTrue()->and($paid->total_cents)->toBe(2087)->and($paid->discount_cents)->toBe(150)
        ->and($paid->tax_cents)->toBe(137)->and($paid->shipping_cents)->toBe(600)
        ->and($paid->lines()->sole()->listing_id)->toBe($this->tool->id)
        ->and(Order::count())->toBe(2)->and($this->order->fresh()->total_cents)->toBe(1400);
    $this->getJson($this->base.'/checkout/'.$uuid)->assertOk()->assertJson(['finished' => true]);
    $this->get($this->bag)->assertOk()->assertDontSee($this->tool->title);
});
test('a stale price sends the shopper back to the same selection and quantities with fresh offers', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $second = shopAgainPurchase($this->order, $this->other, 1200);
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    unset($payload['items'][$this->line->id]);
    $payload['items'][$second->id]['quantity'] = '3';
    $this->other->update(['price_cents' => 1800]);
    $this->from($this->again)->post($this->again, $payload)->assertRedirect($this->again)->assertSessionHasErrorsIn('repeat', 'items');
    $review = $this->get($this->again)->assertOk();
    shopAgainCapture('stale', $review);
    $review->assertSee('Review the updated price and delivery for Ceramic candle holder.')->assertSee('$16.20 each')->assertSee('value="3" required', false);
    expect(session('marketplace_cart', []))->toBe([]);
    $fresh = shopAgainForm($review);
    expect($fresh['items'][$second->id]['offers']['shipping'])->not->toBe($payload['items'][$second->id]['offers']['shipping']);
    unset($fresh['items'][$this->line->id]);
    $fresh['items'][$second->id]['quantity'] = '3';
    $this->post($this->again, $fresh)->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->other->id.':shipping'])
        ->and(session('marketplace_cart')[$this->other->id.':shipping']['quantity'])->toBe(3);
});

test('a previous pickup never silently becomes shipping', function (): void {
    $this->order->update(['group_key' => 'pickup:77']);
    $page = $this->get($this->again)->assertOk()->assertSee('Choose a new delivery option.');
    expect($page->viewData('items')[$this->line->id]['preferred'])->toBeNull();
    $data = shopAgainForm($page);
    $this->postJson($this->again, $data)->assertUnprocessable();
    expect(session('marketplace_cart', []))->toBe([]);
    $data['items'][$this->line->id]['group'] = 'shipping';
    $this->post($this->again, $data)->assertRedirect($this->bag);
});

test('a changed listing or variant cannot substitute for the original item', function () {
    $this->tool->update(['variant_label' => 'Small']);
    $this->get($this->again)->assertOk()->assertSee('Check the current options.')->assertDontSee('Add to bag');
    $checkout = $this->order->checkout;
    $snapshot = $checkout->snapshot;
    $snapshot['lines'][0]['receipt_option'] = $this->tool->receiptOption();
    $checkout->update(['snapshot' => $snapshot]);
    $first = $this->get($this->again)->assertOk()->assertSee('Small')->assertSee('Add to bag');
    $payload = shopAgainForm($first);
    foreach ([
        ['variant_label' => 'Large'],
        ['source_variant_id' => 11],
        ['shopify_variant_gid' => 'gid://shopify/ProductVariant/99'],
        ['title' => 'New product'],
    ] as $change) {
        $previous = $this->tool->refresh()->only(array_keys($change));
        $this->tool->update($change);
        $this->get($this->again)->assertOk()->assertSee('Small')->assertSee('Check the current options.')
            ->assertSee('View item')->assertDontSee('Add to bag');
        $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->tool->update($previous);
    }
    expect(session('marketplace_cart', []))->toBe([]);
    $this->tool->update(['shopify_variant_gid' => 'gid://shopify/ProductVariant/8']);
    unset($snapshot['lines'][0]['receipt_option']);
    $snapshot['lines'][0]['variant_gid'] = $this->tool->shopify_variant_gid;
    $checkout->update(['snapshot' => $snapshot]);
    $this->get($this->again)->assertOk()->assertSee('Add to bag');
    $this->tool->update(['shopify_variant_gid' => 'gid://shopify/ProductVariant/9']);
    $this->get($this->again)->assertOk()->assertDontSee('Add to bag');
});

test('a tool can pair with a named scent or soap refill from its maker without adding it', function () {
    $this->candle->update(['title' => 'Autumn No. 9', 'variant_label' => '8 oz Cotton Wick']);
    $this->get($this->again)->assertOk()->assertSee('Autumn No. 9')->assertSee('8 oz Cotton Wick')
        ->assertSee('View candle')->assertDontSee($this->other->title);
    $this->candle->update(['variant_label' => 'Wax Melt']);
    $this->get($this->again)->assertOk()->assertDontSee('View candle');
    $this->tool->update(['title' => 'Stoneware soap dish']);
    $this->line->update(['title' => 'Stoneware soap dish']);
    $this->candle->update(['title' => 'Rosemary bar soap', 'variant_label' => 'Lemon', 'category' => 'Soap']);
    $page = $this->get($this->again)->assertOk()->assertSee('A fresh bar for your dish')
        ->assertSee('Rosemary bar soap')->assertSee('View soap');
    expect(shopAgainForm($page)['items'])->toHaveCount(1);
    $this->candle->levels()->update(['quantity' => 0]);
    $this->get($this->again)->assertOk()->assertDontSee('View soap');
    expect(session('marketplace_cart', []))->toBe([]);
});
