<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\InventoryLevel;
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
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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
        if ($item['options'] && empty($item['optional'])) {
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
    $companion = $this->get($this->base.'/products/'.$this->candle->slug)->assertOk()
        ->assertSee('data-repeat-return="'.$page->viewData('draftOwner').'"', false)->assertDontSee($this->again, false);
    shopAgainCapture('companion', $companion);
    $payload = shopAgainForm($page);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSee($this->tool->title)->assertDontSee($this->candle->title);
    $bag->assertSee('data-repeat-finished="'.$page->viewData('draftKey').'"', false)
        ->assertSeeInOrder(['Before savings', '$15.00', 'After savings', '$13.50', 'Items before savings', '$15.00', 'Market savings', '$1.50', 'Before tax', '$19.50']);
    shopAgainCapture('bag', $bag);
    expect($bag->viewData('prices')['shipping']['discount'])->toBe(150)
        ->and($bag->viewData('groups')['shipping']['subtotal_cents'])->toBe(1500);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    expect(session('marketplace_cart'))->toBe([$this->tool->id.':shipping' => ['listing_id' => $this->tool->id, 'quantity' => 1, 'group' => 'shipping']])
        ->and($this->line->fresh()->unit_price_cents)->toBe(1400)->and(Checkout::count())->toBe(1)
        ->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    $again = $this->get($this->again)->assertOk()->assertSee('Already in your bag.');
    expect(shopAgainForm($again)['items'])->toBe([]);
    Http::assertNothingSent();
});

test('a signed-out buyer returns to the same order without replaying a shopping action', function (string $target, string $method) {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    Mail::fake();
    $this->flushSession();
    $account = $this->base.'/account';
    if ($target === 'pickup') {
        $this->order->update(['group_key' => 'pickup:6']);
        $this->line->update(['fulfillment_status' => 'ready', 'fulfilled_at' => null]);
    }
    $path = match ($target) {
        'again' => $this->again,
        'again-session' => $this->again.'?session_expired=1',
        'receipt' => $this->receipt,
        'orders' => $account.'/orders',
        'pickup' => $this->receipt.'?pickup='.$this->line->id.'#pickup-item-'.$this->line->id,
    };
    $destination = $target === 'orders' ? $target : $target.'-'.$this->order->id;
    $context = ['role' => 'customer', 'return_to' => $target === 'pickup' ? $destination.'-'.$this->line->id : $destination];
    $login = $account.'?'.http_build_query($context);
    $guest = $this->get($path);
    $guest->assertRedirect($login);
    $view = $this->get($login)->assertOk()->assertSee('name="return_to" value="'.$context['return_to'].'"', false)
        ->assertDontSee($this->order->number)->assertDontSee($this->tool->title)->assertDontSee($this->buyer->email);
    shopAgainCapture('login-'.$target, $view);
    $alternative = $this->get($login.'&access=email')->assertOk()->assertSee('name="return_to" value="'.$context['return_to'].'"', false);
    shopAgainCapture('email-'.$target, $alternative);
    $email = $this->buyer->email;
    if (in_array($target, ['again', 'again-session'], true)) {
        $this->tool->update(['price_cents' => 1800]);
    }
    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
        $this->from($login)->post($account.'/password', [...$context, 'email' => $email, 'password' => 'mistyped'])->assertRedirect($login);
        $result = $this->post($account.'/password', [...$context, 'email' => $email, 'password' => 'local-only-example']);
    } else {
        $this->post($account.'/link', [...$context, 'email' => $email, 'entry' => 'signin'])->assertRedirect($login);
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->flushSession();
        $this->get($link)->assertOk()->assertSee('name="return_to" value="'.$context['return_to'].'"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
    }
    $result->assertRedirect($path);
    $page = $this->get($path)->assertOk();
    if (in_array($target, ['again', 'again-session'], true)) {
        $page->assertSee('$16.20 each')->assertSee('Last time $14.00');
    }
    if ($target === 'again-session') {
        $page->assertSee('Your page expired.');
    }
    shopAgainCapture('resumed-'.$target, $page);
    expect(session('marketplace_cart', []))->toBe([])->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
})->with(['receipt', 'again', 'again-session', 'orders', 'pickup'])->with(['password', 'email']);

test('a ready order opens its exact pickup item directly and resumes safely after sign-in', function (): void {
    $fixture = getenv('PICKUP_SHORTCUT_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    $capture = function (string $name, TestResponse $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/pickup-shortcut-'.$name.'.html', $response->getContent());
        }
    };
    $this->order->update(['group_key' => 'pickup:6', 'fulfillment_details' => ['pickup' => [
        'name' => 'Cedar Grove Studio', 'address' => '10 Example Lane, Easley, SC', 'instructions' => 'Use the studio door.',
    ]]]);
    $this->line->update(['fulfillment_status' => 'ready', 'fulfilled_at' => null]);
    $pending = shopAgainPurchase($this->order, $this->candle, 2400);
    $pending->update(['fulfillment_status' => 'unfulfilled', 'fulfilled_at' => null]);
    $orders = $this->base.'/account/orders';
    $page = $this->get($orders)->assertOk();
    $code = app(MarketplaceFulfillment::class)->pickupCode($this->line);
    $url = $this->receipt.'?pickup='.$this->line->id.'#pickup-item-'.$this->line->id;
    $capture('orders', $page->assertHeaderContains('Cache-Control', 'no-store')->assertSee('class="buyer-quick-pickup"', false)
        ->assertSee($url, false)->assertDontSee($code));
    $capture('code', $this->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')->assertSee($code)
        ->assertSeeText('Directions')->assertSeeText('Use the studio door.'));
    $this->get($this->receipt.'?pickup=99999999')->assertNotFound();
    $this->get($this->receipt.'?pickup[]=1')->assertUnprocessable();
    $pending->update(['fulfillment_status' => 'ready']);
    $this->get($orders)->assertOk()->assertSeeText('Show pickup codes')->assertDontSee($code);
    $pending->update(['fulfillment_status' => 'unfulfilled']);
    $this->flushSession();
    $return = 'pickup-'.$this->order->id.'-'.$this->line->id;
    $site = $this->base.'/account';
    $login = $site.'?role=customer&return_to='.$return;
    $this->get($url)->assertRedirect($login)->assertDontSee($code);
    $capture('login', $this->get($login)->assertOk()->assertDontSee($code));
    IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
    $this->post($site.'/password', ['role' => 'customer', 'return_to' => $return, 'email' => $this->buyer->email, 'password' => 'local-only-example'])
        ->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee($code);
    $this->line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $capture('stale', $this->get($url)->assertOk()->assertDontSee($code)->assertSeeText('Pickup code no longer available.')
        ->assertSeeText('Collected'));
    $capture('collected', $this->get($orders)->assertOk()->assertDontSeeText('Show pickup code')->assertDontSee($code));
    $this->line->update(['fulfillment_status' => 'ready', 'fulfilled_at' => null, 'refunded_quantity' => 1]);
    $this->get($url)->assertOk()->assertDontSee($code)->assertSeeText('Pickup code no longer available.');
    $this->flushSession();
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($url)->assertNotFound()->assertDontSee($code);
    expect(session('marketplace_cart', []))->toBe([])->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('a private order link never grants access or adds to a bag', function (string $case) {
    $account = $this->base.'/account';
    $target = 'again-'.$this->order->id;
    $this->flushSession();
    $this->get($this->again)->assertRedirect($account.'?role=customer&return_to='.$target);
    $member = $case === 'wrong member' ? $this->seller : $this->buyer;
    if ($case === 'paused') {
        config(['marketplace.shop_again' => false]);
    } elseif ($case === 'guest receipt') {
        $this->order->update(['identity_id' => null]);
    } elseif ($case === 'refunded') {
        $this->line->update(['refunded_quantity' => $this->line->quantity]);
    }
    IdentityFactor::create(['identity_id' => $member->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
    $login = $this->post($account.'/password', ['role' => 'customer', 'return_to' => $target, 'email' => $member->email, 'password' => 'local-only-example']);
    if ($case === 'wrong member') {
        $login->assertRedirect($account.'/orders')->assertSessionHas('status');
        $this->get($account.'/orders')->assertOk()->assertDontSee($this->order->number)->assertDontSee($this->tool->title);
    } elseif ($case === 'refunded') {
        $login->assertRedirect($this->again);
        $this->get($this->again)->assertRedirect($this->receipt)->assertSessionHas('status');
    } else {
        $login->assertRedirect($this->receipt);
        $this->get($this->receipt)->assertOk()->assertDontSee('Shop again');
    }
    expect(session('marketplace_cart', []))->toBe([])->and(Order::count())->toBe(1);
})->with(['wrong member', 'paused', 'guest receipt', 'refunded']);

test('only allow a read-only account destination after sign-in', function () {
    $session = \App\Services\Marketplace\MemberSession::class;
    foreach (['again-0', 'again-session-0', 'receipt--2', 'orders/2', 'again-1?add=1', 'again-session-1?add=1', 'https://outside.test', 'receipt-2#pay', ['orders']] as $view) {
        expect($session::shopperIntent(['return_to' => $view]))->toBe([]);
    }
    $account = $this->base.'/account?role=customer&return_to=';
    $this->get($account.'receipt-'.$this->order->id)->assertRedirect($this->receipt);
    $this->get($account.'again-'.$this->order->id)->assertRedirect($this->again);
    $this->get($account.'orders')->assertRedirect($this->base.'/account/orders');
    $this->get($account.'receipt-9999999')->assertRedirect($this->base.'/account/orders');
    expect(session('marketplace_cart', []))->toBe([]);
});

test('only the signed-in buyer may open or submit an order', function (): void {
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $this->flushSession();
    $this->getJson($this->again)->assertForbidden();
    $this->getJson($this->receipt)->assertForbidden();
    $this->postJson($this->again, $payload)->assertForbidden();
    $this->post($this->again, $payload)
        ->assertRedirect($this->base.'/account?role=customer&return_to=again-session-'.$this->order->id)->assertStatus(303);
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

test('a reconciled partial refund starts a fresh review with the units the shopper kept', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $returned = shopAgainPurchase($this->order, $this->other, 1200);
    $returned->update(['refunded_quantity' => 1]);
    $this->line->update(['quantity' => 3, 'refunded_quantity' => 1]);
    $checkout = $this->order->checkout;
    $snapshot = $checkout->snapshot;
    $snapshot['lines'][0]['quantity'] = 3;
    $checkout->update(compact('snapshot'));
    $this->order->update(['status' => 'partially_refunded', 'total_cents' => 5400, 'merchandise_cents' => 5400]);
    $receipt = $this->get($this->receipt)->assertOk();
    shopAgainCapture('retained-receipt', $receipt);
    $receipt->assertSee('Shop again')->assertSee($this->again, false);

    $review = $this->get($this->again)->assertOk()->assertSee('$13.50 each')->assertDontSee($this->other->title);
    $items = $review->viewData('items');
    expect($items->has($returned->id))->toBeFalse()->and($items->get($this->line->id)['units'])->toBe(2);
    $key = $this->line->id;
    $selection = shopAgainForm($review);
    $selection['items'] = [$key => array_replace($selection['items'][$key], ['quantity' => 2])];

    $this->tool->update(['price_cents' => 1800]);
    $this->postJson($this->again, $selection)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
    $latest = $this->get($this->again)->assertOk()->assertSee('$16.20 each')->assertDontSee($this->other->title);
    shopAgainCapture('retained-review', $latest);
    $fresh = shopAgainForm($latest);
    $fresh['items'] = [$key => array_replace($fresh['items'][$key], ['quantity' => 2])];

    $this->order->update(['fulfillment_details' => ['stripe_disputes' => ['pending']]]);
    $this->post($this->again, $fresh)->assertRedirect($this->receipt);
    expect(session('marketplace_cart', []))->toBe([]);
    $this->order->update(['fulfillment_details' => []]);
    $this->post($this->again, $fresh)->assertRedirect($this->bag);
    $this->post($this->again, $fresh)->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSee($this->tool->title)->assertDontSee($this->other->title);
    shopAgainCapture('retained-bag', $bag);
    expect(session('marketplace_cart'))->toBe([
        $this->tool->id.':shipping' => ['listing_id' => $this->tool->id, 'quantity' => 2, 'group' => 'shipping'],
    ])->and($bag->viewData('groups')['shipping']['subtotal_cents'])->toBe(3600)
        ->and($this->order->fresh()->total_cents)->toBe(5400)->and($returned->fresh()->refunded_quantity)->toBe(1)
        ->and(Checkout::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('an expired repeat pickup can switch to the available shipping quantity after fresh confirmation', function (): void {
    [, , $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $payload['items'][$this->line->id] = array_replace($payload['items'][$this->line->id], [
        'quantity' => 2, 'group' => $group, 'accepted' => [$group => '1'],
    ]);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $shipping = $this->tool->levels()->where('shopify_location_gid', 'eb:shipping:'.$this->maker->id);
    $shipping->update(['quantity' => 1]);

    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer), function () use ($shipping, $group): void {
        $key = $this->tool->id.':'.$group;
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $this->withVite();
            shopAgainCapture('delivery-smaller', $this->get($this->bag)->assertOk());
            $this->withoutVite();
        }
        $page = $this->get($this->bag)->assertOk()->assertSee('Ship 1 instead')->assertDontSee('Secure checkout');
        $options = $page->viewData('delivery')['items'][$key]['options'];
        expect($options)->toHaveCount(1);
        expect($options[0]['lines'][0])->toMatchArray(['target' => 'shipping', 'quantity' => 1, 'previous_quantity' => 2]);
        $choice = ['choice' => $options[0]['token']];
        $shipping->update(['quantity' => 0]);
        $this->postJson($this->base.'/cart/delivery', $choice)->assertUnprocessable()->assertJsonValidationErrors('choice');
        expect(session('marketplace_cart')[$key])->toMatchArray(['quantity' => 2, 'group' => $group]);

        $shipping->update(['quantity' => 1]);
        $this->post($this->base.'/cart/delivery', $choice + ['quantity' => 99])->assertRedirect('/cart');
        $this->postJson($this->base.'/cart/delivery', $choice)->assertUnprocessable()->assertJsonValidationErrors('choice');
        expect(session('marketplace_cart'))->toBe([$this->tool->id.':shipping' => [
            'listing_id' => $this->tool->id, 'quantity' => 1, 'group' => 'shipping',
        ]]);
        $bag = $this->get($this->bag)->assertOk()->assertSee('Ship to you')->assertSee('Before tax')->assertSee('Secure checkout');
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $this->withVite();
            shopAgainCapture('delivery-shipping', $this->get($this->bag)->assertOk());
            $this->withoutVite();
        }
        expect($bag->viewData('groups')['shipping']['subtotal_cents'])->toBe(1500);
        expect($this->order->fresh()->total_cents)->toBe(1400);
        expect(Checkout::count())->toBe(1);
        Http::assertNothingSent();
    });
});

test('a smaller market pickup keeps its current terms and requires the shopper to accept them', function (): void {
    [, $market, $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $payload['items'][$this->line->id]['quantity'] = 3;
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $key = $this->tool->id.':shipping';
    $this->tool->levels()->where('shopify_location_gid', 'eb:shipping:'.$this->maker->id)->update(['quantity' => 0]);

    $page = $this->get($this->bag)->assertOk()->assertSee('Pick up 2 instead')->assertSee('I agree to these pickup terms.');
    $choice = ['choice' => $page->viewData('delivery')['items'][$key]['options'][0]['token']];
    $this->postJson($this->base.'/cart/delivery', $choice)->assertUnprocessable()->assertJsonValidationErrors('accept');
    $market->update(['address' => '300 Market Street, Easley, SC']);
    $this->postJson($this->base.'/cart/delivery', $choice + ['accept' => '1'])->assertUnprocessable()->assertJsonValidationErrors('choice');
    expect(session('marketplace_cart')[$key])->toMatchArray(['quantity' => 3, 'group' => 'shipping']);

    $fresh = $this->get($this->bag)->assertOk()->assertSee('300 Market Street');
    $token = $fresh->viewData('delivery')['items'][$key]['options'][0]['token'];
    $this->post($this->base.'/cart/delivery', ['choice' => $token, 'accept' => '1'])->assertRedirect('/cart');
    expect(session('marketplace_cart')[$this->tool->id.':'.$group])->toMatchArray([
        'quantity' => 2, 'group' => $group, 'agreement' => app(EventPickupOffers::class)->agreement($offer),
    ]);
    Http::assertNothingSent();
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
    $unavailable = $this->get($this->again)->assertOk()->assertSee('Unavailable');
    expect(shopAgainForm($unavailable)['items'])->toBe([]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->tool->update(['status' => 'approved']);
    $this->tool->levels()->update(['quantity' => 0]);
    $noDelivery = $this->get($this->again)->assertOk()->assertSee('No delivery available');
    expect(shopAgainForm($noDelivery)['items'])->toBe([]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->tool->levels()->update(['quantity' => 5]);
    config(['marketplace.checkout_enabled' => false]);
    $this->get($this->again)->assertOk()->assertSee('Checkout is paused')->assertDontSee('Add to bag')->assertDontSee('Pair it with a candle');
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
});

test('a multi-item repeat review retains an explicit include control when only one item can be added', function (): void {
    $second = shopAgainPurchase($this->order, $this->other, 1200);
    $this->tool->levels()->update(['quantity' => 0]);
    $this->get($this->again)->assertOk()
        ->assertSee('data-include name="items['.$second->id.'][include]"', false)->assertSee('No delivery available');
});

test('a repeat purchase can return to its own open checkout before starting over', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $owner = 'repeat-checkout-owner';
    $this->withSession(['marketplace_cart_owner' => $owner]);
    $original = shopAgainForm($this->get($this->again)->assertOk());
    $hold = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', $owner), 'provider' => 'stripe',
        'identity_id' => $this->buyer->id, 'group_key' => 'shipping', 'status' => 'unknown',
        'snapshot' => ['lines' => []], 'expires_at' => now()->addMinutes(5)]);
    $payment = $this->base.'/checkout/'.$hold->uuid;
    $page = $this->get($this->again)->assertOk()->assertSeeText('Checkout in progress')->assertSeeText('Open checkout')
        ->assertSee($payment)->assertSeeText('Delivery on hold')->assertDontSeeText('No delivery available')
        ->assertDontSeeText('Ship to me')->assertDontSeeText('Add to bag')->assertDontSeeText('Explore the shop');
    shopAgainCapture('held', $page);
    shopAgainCapture('held-status', $this->get($payment)->assertOk()
        ->assertSee('data-repeat-return', false)->assertSeeText('Checking your order.'));
    $this->postJson($this->again, $original)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);

    $this->withSession(['marketplace_cart_owner' => 'another-bag'])
        ->get($this->again)->assertOk()->assertSeeText('Ship to me')->assertDontSee($payment);
    $this->get($payment)->assertNotFound();
    $this->withSession(['marketplace_cart_owner' => $owner]);
    $hold->update(['identity_id' => $this->seller->id]);
    $this->get($this->again)->assertOk()->assertDontSee($payment)->assertDontSeeText('Add to bag');
    $this->get($payment)->assertNotFound();
    $hold->update(['identity_id' => $this->buyer->id]);

    [, , , $pickup] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $alternative = $this->get($this->again)->assertOk()->assertSee($payment)->assertSeeText('Pickup · Saturday Market');
    $line = $alternative->viewData('items')->get($this->line->id);
    expect($line['preferred'])->toBeNull()->and(array_keys($line['options']))->toBe([$pickup]);
    $selection = shopAgainForm($alternative);
    $selection['items'][$this->line->id]['group'] = $pickup;
    $this->postJson($this->again, $selection)->assertUnprocessable()->assertJsonValidationErrors('items');
    $selection['items'][$this->line->id]['accepted'] = [$pickup => '1'];
    $this->post($this->again, $selection)->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->tool->id.':'.$pickup])
        ->and($hold->refresh()->status)->toBe('unknown');
    $this->post($this->bag.'/remove', ['key' => $this->tool->id.':'.$pickup])->assertRedirect($this->bag);

    $hold->update(['status' => 'cancelled']);
    $this->tool->update(['price_cents' => 2000]);
    $fresh = $this->get($this->again)->assertOk()->assertSeeText('$18.00 each')
        ->assertSeeText('Ship to me')->assertDontSeeText('Open checkout');
    shopAgainCapture('held-reopened', $fresh);
    $this->postJson($this->again, $original)->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->post($this->again, shopAgainForm($fresh))->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->tool->id.':shipping'])
        ->and(Order::count())->toBe(1)->and(Checkout::count())->toBe(2)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('a pending pickup stays open while a shopper explicitly adds a differently delivered refill', function (): void {
    [, , , $pickup] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $this->tool->update(['shipping' => false]);
    $this->order->update(['group_key' => $pickup]);
    $owner = 'pickup-review-owner';
    $this->withSession(['marketplace_cart_owner' => $owner]);
    $hold = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', $owner), 'provider' => 'stripe',
        'identity_id' => $this->buyer->id, 'group_key' => $pickup, 'status' => 'unknown',
        'snapshot' => ['lines' => []], 'expires_at' => now()->addMinutes(5)]);

    $page = $this->get($this->again)->assertOk()->assertSee($this->base.'/checkout/'.$hold->uuid)
        ->assertSeeText('Delivery on hold')->assertSeeText('Pair it with a candle');
    $payload = shopAgainForm($page);
    expect($payload['items'])->toBe([]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');

    $key = 'companion-'.$this->candle->id;
    $offer = $page->viewData('items')->get($key)['options']['shipping']['token'];
    $payload['items'][$key] = ['include' => '1', 'quantity' => 1, 'group' => 'shipping', 'offers' => ['shipping' => $offer]];
    $this->candle->update(['price_cents' => 2600]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);

    $fresh = $this->get($this->again)->assertOk()->assertSee('$23.40');
    $payload['attempt'] = $fresh->viewData('attempt');
    $payload['items'][$key]['offers']['shipping'] = $fresh->viewData('items')->get($key)['options']['shipping']['token'];
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->candle->id.':shipping'])
        ->and($hold->fresh()->status)->toBe('unknown')
        ->and($this->line->fresh()->unit_price_cents)->toBe(1400)
        ->and(Checkout::count())->toBe(2)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('a repeat purchase opens the held delivery in the bag when it differs from the receipt', function (): void {
    [, , , $pickup] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $owner = 'changed-delivery-bag';
    $cart = [$this->tool->id.':'.$pickup => ['listing_id' => $this->tool->id, 'quantity' => 1, 'group' => $pickup]];
    $this->withSession(['marketplace_cart_owner' => $owner, 'marketplace_cart' => $cart]);
    $hold = Checkout::create(['uuid' => Str::uuid(), 'session_hash' => hash('sha256', $owner), 'provider' => 'stripe',
        'identity_id' => $this->buyer->id, 'group_key' => $pickup, 'status' => 'unknown',
        'snapshot' => ['lines' => []], 'expires_at' => now()->addMinutes(5)]);

    $page = $this->get($this->again)->assertOk()->assertSeeText('Already in your bag.')->assertSeeText('Open checkout')
        ->assertSee($this->base.'/checkout/'.$hold->uuid);
    shopAgainCapture('held-different', $page);
    shopAgainCapture('held-different-status', $this->get($this->base.'/checkout/'.$hold->uuid)->assertOk());
    expect($this->order->group_key)->toBe('shipping')->and(shopAgainForm($page)['items'])->toBe([]);
    config(['marketplace.checkout_enabled' => false]);
    $this->get($this->again)->assertOk()->assertSee($this->base.'/checkout/'.$hold->uuid);
    expect(session('marketplace_cart'))->toBe($cart)->and(Checkout::count())->toBe(2);
    Http::assertNothingSent();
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
    $this->candle->levels()->update(['quantity' => 0]);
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
    $reviewUrl = $this->post($this->again, $payload)->assertRedirectContains($this->again.'?review=')->headers->get('Location');
    $revised = $this->get($reviewUrl)->assertOk()->assertSee('300 Market Street')->assertSee('value="2" required', false);
    $this->get($reviewUrl)->assertOk()->assertSee('value="2" required', false)->assertSeeText('Review the updated pickup details');
    shopAgainCapture('revised', $revised);
    $market->update(['address' => $location->address]);
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer), function () use ($payload): void {
        $this->get($this->again)->assertOk()->assertDontSee('Pickup · Saturday Market')->assertSee('Ship to me');
        $reviewUrl = $this->post($this->again, $payload)->assertRedirectContains($this->again.'?review=')->headers->get('Location');
        $closed = $this->get($reviewUrl)->assertOk()->assertSee('Choose a new delivery option.')->assertDontSee('I agree to these pickup terms');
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

test('an expired repeat order form returns to a fresh review without replaying the add or its pickup consent', function (): void {
    [, $market, , $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $this->order->update(['group_key' => $group]);
    $this->post($this->bag.'/add', ['listing_id' => $this->candle->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect();
    $cart = session('marketplace_cart');
    $this->app->instance(ValidateCsrfToken::class, new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->withSession(['_token' => 'current-review-token']);
    $first = shopAgainForm($this->get($this->again)->assertOk()) + ['_token' => session()->token()];
    $revision = $this->post($this->again, $first)->assertRedirect();
    $oldUrl = $revision->headers->get('Location');
    expect($oldUrl)->toStartWith($this->again.'?review=');
    $old = $this->get($oldUrl)->assertOk()->assertSee('$13.50 each');
    shopAgainCapture('session-original', $old);
    $payload = shopAgainForm($old) + ['_token' => 'expired-review-token'];
    $line = $this->line->id;
    $payload['items'][$line]['quantity'] = 2;
    $payload['items'][$line]['accepted'] = [$group => '1'];
    $this->tool->update(['price_cents' => 1800]);
    $market->update(['address' => '300 Market Street, Easley, SC']);
    $resume = $this->again.'?session_expired=1';
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        config(['marketplace.shop_again' => false]);
        shopAgainCapture('session-before', $this->post($oldUrl, $payload)->assertStatus(419));
        config(['marketplace.shop_again' => true]);
    }
    $this->post($oldUrl, $payload)->assertRedirect($resume)->assertStatus(303)
        ->assertHeader('Cache-Control', 'no-store, private')->assertSessionMissing('_old_input');
    $this->postJson($oldUrl, $payload)->assertStatus(419);
    $this->post($this->bag.'/add', ['_token' => 'expired-review-token'])->assertStatus(419);
    $this->get($resume)->assertOk()->assertSee('Your page expired.')->assertSee('$16.20 each');
    expect(session('marketplace_cart'))->toBe($cart);

    IdentityFactor::create(['identity_id' => $this->buyer->id, 'version' => 1, 'password_hash' => Hash::make('repeat-fixture-password')]);
    $target = ['role' => 'customer', 'return_to' => 'again-session-'.$this->order->id];
    $account = $this->base.'/account';
    $login = $account.'?'.http_build_query($target);
    $this->withSession(['marketplace_identity' => null])->get($resume)->assertRedirect($login);
    shopAgainCapture('session-login', $this->get($login)->assertOk());
    $this->post($account.'/password', $target + ['email' => $this->buyer->email, 'password' => 'repeat-fixture-password',
        '_token' => session()->token()])->assertRedirect($resume);
    $fresh = $this->get($resume)->assertOk()->assertSee('300 Market Street')->assertSee('$16.20 each');
    shopAgainCapture('session-fresh', $fresh);
    $items = shopAgainForm($fresh) + ['_token' => session()->token()];
    $items['items'][$line]['quantity'] = 2;
    expect($items['attempt'])->not->toBe($payload['attempt'])
        ->and($items['items'][$line]['offers'][$group])->not->toBe($payload['items'][$line]['offers'][$group]);
    $this->postJson($this->again, $items)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart'))->toBe($cart);
    $items['items'][$line]['accepted'] = [$group => '1'];
    $this->post($this->again, $items)->assertRedirect($this->bag);
    $this->get($this->bag)->assertOk()->assertSee('Added to your bag.');
    expect(session('marketplace_cart'))->toHaveCount(2)
        ->and(session('marketplace_cart')[$this->tool->id.':'.$group]['quantity'])->toBe(2)
        ->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('a repeat buyer can recover a bag when market pickup changes and fewer units are available', function (): void {
    [, $market, $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $this->tool->update(['shipping' => false]);
    $page = $this->get($this->again)->assertOk();
    $payload = shopAgainForm($page);
    $payload['items'][$this->line->id] = array_replace($payload['items'][$this->line->id], [
        'group' => $group, 'quantity' => 2, 'accepted' => [$group => '1'],
    ]);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $key = $this->tool->id.':'.$group;
    $original = session('marketplace_cart')[$key];
    expect($original)->toMatchArray(['quantity' => 2, 'agreement' => app(EventPickupOffers::class)->agreement($offer)]);
    $this->get($this->bag)->assertOk()->assertSeeText('Secure checkout');
    $market->update(['address' => '300 Market Street, Easley, SC']);
    $this->tool->update(['price_cents' => 1600]);
    InventoryLevel::where('listing_id', $this->tool->id)->where('shopify_location_gid', 'eb:'.$group)->update(['quantity' => 1]);

    $bag = $this->get($this->bag)->assertOk()->assertSeeText('Only 1 available.')
        ->assertSeeText('300 Market Street, Easley, SC')->assertSeeText('Confirm pickup for 1')->assertDontSeeText('Secure checkout');
    $choice = $bag->viewData('delivery')['items'][$key]['options'][0];
    expect($choice['lines'][0])->toMatchArray(['quantity' => 1, 'previous_quantity' => 2, 'target' => $group]);
    $this->postJson($this->bag.'/delivery', ['choice' => $choice['token']])->assertUnprocessable()->assertJsonValidationErrors('accept');
    $request = ['choice' => $choice['token'], 'accept' => 1];
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer), function () use ($request): void {
        $this->postJson($this->bag.'/delivery', $request)->assertUnprocessable()->assertJsonValidationErrors('choice');
    });
    expect(session('marketplace_cart')[$key])->toBe($original);

    $this->post($this->bag.'/delivery', $request)->assertRedirect('/cart');
    $updated = session('marketplace_cart')[$key];
    expect($updated)->toMatchArray(['quantity' => 1, 'agreement' => $choice['lines'][0]['agreement']])
        ->and($updated['agreement'])->not->toBe($original['agreement']);
    $this->postJson($this->bag.'/delivery', $request)->assertUnprocessable()->assertJsonValidationErrors('choice');
    expect(session('marketplace_cart')[$key])->toBe($updated);
    $this->get($this->bag)->assertOk()->assertSeeText('Secure checkout')->assertSeeText('$14.40')->assertDontSeeText('Confirm pickup for 1');
    expect(Order::count())->toBe(1)->and(Checkout::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('expired pickup can move fewer units to shipping without moving another bag line', function (): void {
    [, , $offer, $group] = shopAgainEvent($this->maker, $this->tool, $this->seller);
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    $payload['items'][$this->line->id] = array_replace($payload['items'][$this->line->id], [
        'group' => $group, 'quantity' => 2, 'accepted' => [$group => '1'],
    ]);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $this->post($this->bag.'/add', ['listing_id' => $this->other->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $otherKey = $this->other->id.':shipping';
    $other = session('marketplace_cart')[$otherKey];
    InventoryLevel::where('listing_id', $this->tool->id)->where('shopify_location_gid', 'eb:shipping:'.$this->maker->id)->update(['quantity' => 1]);

    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer));
    $pickupKey = $this->tool->id.':'.$group;
    $page = $this->get($this->bag)->assertOk()->assertSeeText('Ship 1 instead')->assertDontSeeText('Confirm pickup for 1');
    $choice = $page->viewData('delivery')['items'][$pickupKey]['options'][0];
    $this->post($this->bag.'/delivery', ['choice' => $choice['token']])->assertRedirect('/cart');
    expect(session('marketplace_cart'))->not->toHaveKey($pickupKey)
        ->and(session('marketplace_cart')[$otherKey])->toBe($other)
        ->and(session('marketplace_cart')[$this->tool->id.':shipping'])->toBe([
            'listing_id' => $this->tool->id, 'quantity' => 1, 'group' => 'shipping',
        ]);
    $this->get($this->bag)->assertOk()->assertSeeText('2 items')->assertSeeText('Secure checkout');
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
test('a stale price keeps the same selection and quantities through refresh with fresh offers', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $second = shopAgainPurchase($this->order, $this->other, 1200);
    $payload = shopAgainForm($this->get($this->again)->assertOk());
    unset($payload['items'][$this->line->id]);
    $payload['items'][$second->id]['quantity'] = '3';
    $this->other->update(['price_cents' => 1800]);
    $url = $this->from($this->again)->post($this->again, $payload)->assertRedirectContains($this->again.'?review=')->headers->get('Location');
    $this->get($url)->assertOk()->assertSee('Review the updated price and delivery for Ceramic candle holder.');
    $normal = $this->get($this->again)->assertOk()->assertDontSee('Review the updated price and delivery');
    expect($normal->viewData('review'))->toBeNull();
    shopAgainCapture('stale-before', $normal);
    $review = $this->get($url)->assertOk();
    shopAgainCapture('stale', $review);
    $review->assertSee('Review the updated price and delivery for Ceramic candle holder.')->assertSee('$16.20 each')->assertSee('value="3" required', false);
    expect($review->viewData('review'))->toBe([$second->id => ['quantity' => '3', 'group' => 'shipping']]);
    expect(session('marketplace_cart', []))->toBe([]);
    $fresh = shopAgainForm($review);
    expect($fresh['items'][$second->id]['offers']['shipping'])->not->toBe($payload['items'][$second->id]['offers']['shipping']);
    unset($fresh['items'][$this->line->id]);
    $fresh['items'][$second->id]['quantity'] = '3';
    $this->post($url, $fresh)->assertRedirect($this->bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->other->id.':shipping'])
        ->and(session('marketplace_cart')[$this->other->id.':shipping']['quantity'])->toBe(3);
    $this->get($url)->assertOk()->assertSeeText('This review expired.')->assertDontSeeText('Review the updated price and delivery');
    $this->post($url, $fresh)->assertRedirect($this->bag);
    expect(session('marketplace_cart')[$this->other->id.':shipping']['quantity'])->toBe(3);
});

test('repeat purchase recovery is scoped to a single form in the signed-in browser and expires', function (): void {
    $first = shopAgainForm($this->get($this->again)->assertOk());
    $second = shopAgainForm($this->get($this->again)->assertOk());
    $first['items'][$this->line->id]['quantity'] = '3';
    $second['items'][$this->line->id]['quantity'] = '4';
    $this->tool->update(['price_cents' => 1800]);
    $a = $this->post($this->again, $first)->assertRedirectContains('?review=')->headers->get('Location');
    $b = $this->post($this->again, $second)->assertRedirectContains('?review=')->headers->get('Location');
    expect($a)->not->toBe($b);
    $this->get($b)->assertOk()->assertSee('$16.20 each')->assertSee('value="4" required', false);
    $this->tool->update(['price_cents' => 2000]);
    $this->get($a)->assertOk()->assertSee('$18.00 each')->assertSee('value="3" required', false)->assertDontSee('value="4" required', false);
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($a)->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->buyer->id]);
    $this->travel(30)->minutes();
    $expired = $this->get($a)->assertOk()->assertSeeText('This review expired. Choose what you’d like to add.');
    expect($expired->viewData('review'))->toBe([])
        ->and($expired->viewData('reviewId'))->toBeNull()->and(session('marketplace_cart', []))->toBe([]);
    Http::assertNothingSent();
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
    $this->candle->levels()->update(['quantity' => 0]);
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

test('a refill goes into the bag separately and offers a private way to resume the original review', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $review = $this->get($this->again)->assertOk()->assertSee('View candle');
    $this->post($this->bag.'/add', ['listing_id' => $this->candle->id, 'quantity' => 1, 'group' => 'shipping'])
        ->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSeeText($this->candle->title)->assertDontSeeText($this->tool->title)
        ->assertSee('data-repeat-return="'.$review->viewData('draftOwner').'" data-repeat-bag hidden', false)
        ->assertDontSee($this->again, false);
    shopAgainCapture('companion-bag', $bag);
    $current = $this->get($this->again)->assertOk()->assertSeeText('View bag')->assertDontSeeText('View candle');
    expect(shopAgainForm($current)['items'])->toHaveCount(1);
    $cart = session('marketplace_cart');
    expect(array_column($cart, 'listing_id'))->toBe([$this->candle->id])
        ->and(Checkout::count())->toBe(1);
    $this->flushSession();
    $this->withSession(['marketplace_cart' => $cart])->get($this->bag)->assertOk()->assertDontSee('data-repeat-bag');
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

test('a shopper can add a refill from the review when the original item is unavailable', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->tool->update(['status' => 'pending']);
    $checkout = $this->order->checkout;
    $snapshot = $checkout->snapshot;
    $snapshot['lines'][0]['images'] = [];
    $checkout->update(['snapshot' => $snapshot]);
    $key = 'companion-'.$this->candle->id;
    $page = $this->get($this->again)->assertOk()->assertSeeText('Unavailable')->assertSeeText('Include refill');
    expect(shopAgainForm($page)['items'])->toBe([])
        ->and($page->viewData('items')[$key]['preferred'])->toBeNull()
        ->and(session('marketplace_cart', []))->toBe([]);
    if (getenv('BASKET_PREVIEW_FIXTURES') && ($baseline = getenv('SHOP_AGAIN_REFILL_BASELINE_VIEW'))) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        $data = $page->baseResponse->original->getData();
        $data['items'] = clone $data['items'];
        $data['suggestion'] = $data['items']->pull($key);
        File::put($dir.'/again-refill-before.html', view()->file($baseline, $data)->render());
    }
    shopAgainCapture('refill', $page);
    $payload = shopAgainForm($page);
    $payload['items'][$key] = ['quantity' => 1, 'group' => 'shipping', 'offers' => [
        'shipping' => $page->viewData('items')[$key]['options']['shipping']['token'],
    ]];
    $this->postJson($this->again, $payload)->assertUnprocessable();
    $payload['items'][$key]['include'] = '1';
    $this->candle->update(['price_cents' => 3000]);
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect(session('marketplace_cart', []))->toBe([]);
    $next = $this->post($this->again, $payload)->assertRedirectContains($this->again.'?review=')->headers->get('Location');
    $fresh = $this->get($next)->assertOk()->assertSeeText('$27.00 each');
    expect($fresh->viewData('review'))->toBe([$key => ['quantity' => 1, 'group' => 'shipping']]);
    $payload['items'][$key]['offers']['shipping'] = $fresh->viewData('items')[$key]['options']['shipping']['token'];
    $this->post($next, $payload)->assertRedirect($this->bag);
    $this->post($next, $payload)->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSee($this->candle->title)->assertDontSee($this->tool->title);
    shopAgainCapture('refill-bag', $bag);
    expect(array_keys(session('marketplace_cart')))->toBe([$this->candle->id.':shipping'])
        ->and(Checkout::count())->toBe(1)->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0)
        ->and($this->line->fresh()->unit_price_cents)->toBe(1400);
    Http::assertNothingSent();
});

test('Shop again skips a missing first pairing and rechecks a later refill’s pickup terms', function () {
    $this->other->update(['title' => 'Handmade soap dish']);
    shopAgainPurchase($this->order, $this->other, 1200);
    $this->candle->update(['title' => 'Rosemary bar soap', 'category' => 'Soap', 'shipping' => false]);
    [, , $offer, $group] = shopAgainEvent($this->maker, $this->candle, $this->seller);
    $key = 'companion-'.$this->candle->id;
    $page = $this->get($this->again)->assertOk()->assertSeeText('A fresh bar for your dish')->assertSeeText('Rosemary bar soap');
    $payload = shopAgainForm($page);
    $token = $page->viewData('items')[$key]['options'][$group]['token'];
    $payload['items'][$key] = ['include' => '1', 'quantity' => 1, 'group' => $group, 'offers' => [$group => $token]];
    $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
    $payload['items'][$key]['accepted'] = [$group => '1'];
    $this->travelTo(app(EventPickupOffers::class)->offerCutoff($offer), function () use ($payload) {
        $this->postJson($this->again, $payload)->assertUnprocessable()->assertJsonValidationErrors('items');
        expect(session('marketplace_cart', []))->toBe([]);
        $this->get($this->again)->assertOk()->assertDontSeeText('Rosemary bar soap')->assertSeeText('Wick trimmer');
    });
    unset($payload['items'][$this->order->lines()->where('listing_id', $this->other->id)->sole()->id]);
    $this->post($this->again, $payload)->assertRedirect($this->bag);
    $cart = session('marketplace_cart');
    expect(array_keys($cart))->toBe([$this->tool->id.':shipping', $this->candle->id.':'.$group])
        ->and($cart[$this->candle->id.':'.$group]['agreement'])->toBe(app(EventPickupOffers::class)->agreement($offer))
        ->and(Order::count())->toBe(1)->and(StockReservation::count())->toBe(0);
    Http::assertNothingSent();
});

test('a repeat purchase finds an available gift for a later item and asks before including it', function () {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->candle->update(['shipping' => false]);
    $this->other->update(['title' => 'Speckled stoneware cup', 'category' => 'Ceramics']);
    shopAgainPurchase($this->order, $this->other, 1200);

    $coasters = $this->other->replicate();
    $coasters->fill(['title' => 'Woven coaster set', 'slug' => 'woven-coaster-set',
        'category' => 'Home goods', 'price_cents' => 2000, 'images' => ['/images/marketplace/categories/handwoven.jpg']])->save();
    app(MarketplaceCatalog::class)->allocate($coasters, 5, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->seller);

    $noDelivery = $coasters->replicate();
    $noDelivery->fill(['title' => 'Glazed coasters', 'slug' => 'glazed-coasters'])->save();
    app(MarketplaceCatalog::class)->allocate($noDelivery, 1, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->seller);
    $noDelivery->update(['shipping' => false]);

    $page = $this->get($this->again)->assertOk();
    shopAgainCapture('gift', $page);
    $page->assertSeeText('Pair it with coasters')->assertSeeText('Woven coaster set')->assertSeeText('$18.00')
        ->assertSeeText('Include gift')
        ->assertSee(route('marketplace.public.product', $coasters->slug), false)->assertDontSeeText('Glazed coasters')
        ->assertDontSeeText('View candle');
    expect(shopAgainForm($page)['items'])->toHaveCount(2)
        ->and(session('marketplace_cart', []))->toBe([]);

    $product = $this->get(route('marketplace.public.product', $coasters->slug))->assertOk()->assertSeeText($coasters->title);
    shopAgainCapture('gift-item', $product);
    $this->post($this->bag.'/add', ['listing_id' => $coasters->id, 'quantity' => 1, 'group' => 'shipping'])
        ->assertRedirect($this->bag);
    $bag = $this->get($this->bag)->assertOk()->assertSeeText($coasters->title)->assertDontSeeText($this->other->title);
    shopAgainCapture('gift-bag', $bag);
    $this->get($this->again)->assertOk()->assertSeeText('View bag')->assertDontSeeText('View coasters');
    expect(array_column(session('marketplace_cart'), 'listing_id'))->toBe([$coasters->id]);

    $this->withSession(['marketplace_cart' => []]);
    $page = $this->get($this->again)->assertOk();
    $key = 'companion-'.$coasters->id;
    $selection = shopAgainForm($page);
    $selection['items'] = [$key => [
        'include' => '1', 'quantity' => 1, 'group' => 'shipping',
        'offers' => ['shipping' => $page->viewData('items')[$key]['options']['shipping']['token']],
    ]];
    $this->post($this->again, $selection)->assertRedirect($this->bag);
    expect(array_column(session('marketplace_cart'), 'listing_id'))->toBe([$coasters->id]);
});

test('a repeat review can suggest a refill for a later item when the first has sold out', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->other->update(['title' => 'Stoneware soap dish', 'category' => 'Soap']);
    shopAgainPurchase($this->order, $this->other, 1200);
    $soap = Listing::create(['maker_id' => $this->maker->id, 'title' => 'Apple cider bar soap', 'slug' => 'apple-cider-bar-soap',
        'category' => 'Soap', 'description' => 'Small-batch apple cider soap.', 'price_cents' => 800, 'shipping' => true,
        'images' => ['/images/marketplace/tr/double-blessing-farm-inc-dba-red-clay-soap.webp'],
        'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
    app(MarketplaceCatalog::class)->allocate($soap, 5, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->seller);

    $before = $this->get($this->again)->assertOk()->assertSeeText('View candle')->assertDontSeeText('View soap');
    shopAgainCapture('first-refill', $before);

    $this->candle->levels()->update(['quantity' => 0]);
    $review = $this->get($this->again)->assertOk();
    shopAgainCapture('fallback-refill', $review);
    $review->assertSeeText('Apple cider bar soap')->assertSeeText('View soap')->assertDontSeeText('View candle');
    expect(shopAgainForm($review)['items'])->toHaveCount(2)->and(session('marketplace_cart', []))->toBe([]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        shopAgainCapture('soap', $this->get($this->base.'/products/'.$soap->slug)->assertOk());
    }

    $soap->levels()->update(['quantity' => 0]);
    $this->get($this->again)->assertOk()->assertDontSeeText('View soap')->assertDontSeeText('View candle');
});

test('a missing first refill leaves room for the next retained tool without changing the bag', function () {
    $this->other->update(['title' => 'Stoneware soap dish', 'category' => 'Soap']);
    $dish = shopAgainPurchase($this->order, $this->other, 1200);
    $this->candle->update(['title' => 'Rosemary bar soap', 'category' => 'Soap']);

    $page = $this->get($this->again)->assertOk()->assertSee('Rosemary bar soap')->assertSee('View soap')->assertDontSee('View candle');
    expect($page->viewData('items')->whereNotNull('line.listing_id')->pluck('line.listing_id')->all())->toEqualCanonicalizing([$this->tool->id, $this->other->id]);
    $dish->update(['refunded_quantity' => 1]);
    $this->get($this->again)->assertOk()->assertDontSee('View soap')->assertDontSee('Rosemary bar soap');
    expect(session('marketplace_cart', []))->toBe([]);
});
