<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCashControl;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplacePilotReview;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'marketsandmakers.test', 'marketplace.stripe_webhook_secret' => 'whsec_native_fixture', 'app.url' => 'https://app.theeverbranch.test', 'services.stripe.secret' => 'sk_test_native_fixture', 'services.stripe.account_id' => 'acct_platformfixture', 'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => ['markets-and-makers']]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'marketplace.public.')) {
            $routes->add($route);
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
});

function nativeMarketFixture(): array
{
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'name' => 'Markets and Makers', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $account = TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_marketsfixture', 'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    $identity = Identity::create(['email' => 'maker@native.example.test', 'active' => true]);
    $maker = Maker::create(['name' => 'Native Maker', 'slug' => 'native-maker', 'city' => 'Easley', 'story' => 'Test goods', 'status' => 'approved']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'role' => 'owner', 'active' => true]);
    $listing = Listing::create(['maker_id' => $maker->id, 'title' => 'Native ceramic mug', 'slug' => 'native-mug', 'category' => 'Ceramics', 'description' => 'Made here', 'price_cents' => 5000, 'shipping' => true, 'images' => ['https://example.test/mug.jpg'], 'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
    $rate = app(MarketplaceRates::class)->global();
    RateAcceptance::create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'rate_id' => $rate->id]);
    app(MarketplaceCatalog::class)->allocate($listing, 5, 'eb:shipping:'.$maker->id, (string) Str::uuid(), null, $identity);
    app(MarketplaceAccess::class)->settings()->update(['checkout_enabled' => true, 'support_email' => 'support@native.example.test', 'shipping_policy' => 'US shipping', 'return_policy' => 'Contact us', 'privacy_policy' => 'Private orders', 'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true, 'promotion_bps' => 1000, 'promotion_subsidy_limit_cents' => 400, 'shipping_per_maker_cents' => 600]]);

    return compact('tenant', 'store', 'account', 'identity', 'maker', 'listing', 'rate');
}

function nativeMarketFake(array $f, array &$refunds = [], string &$state = 'complete', int $lineTotal = 4815, ?array &$disputes = [], ?Closure $transfers = null): void
{
    $live = str_starts_with((string) config('services.stripe.secret'), 'sk_live_');
    $sessionId = $live ? 'cs_live_nativefixture' : 'cs_test_nativefixture';
    Http::fake(function ($request) use ($f, &$refunds, &$state, $lineTotal, &$disputes, $live, $sessionId, $transfers) {
        if ($transfers && ! $request->hasHeader('Stripe-Account')) {
            return $transfers($request);
        }
        if (config('marketplace.stripe_platform.enabled')) {
            expect($request->hasHeader('Stripe-Account'))->toBeFalse()
                ->and($request->header('Authorization'))->toBe(['Bearer sk_test_marketfixture']);
            if ($request->url() === 'https://api.stripe.com/v1/account') {
                return Http::response(['id' => 'acct_marketsfixture', 'country' => 'US']);
            }
        } else {
            expect($request->header('Stripe-Account'))->toBe(['acct_marketsfixture']);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/customers')) {
            return Http::response(['id' => 'cus_pickupfixture']);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/checkout/sessions')) {
            return Http::response(['id' => $sessionId, 'url' => 'https://checkout.stripe.com/c/pay/'.$sessionId,
                'status' => 'open', 'livemode' => $live, 'currency' => 'usd',
                'metadata' => $request['metadata'], 'client_reference_id' => $request['client_reference_id']]);
        }
        $checkout = Checkout::first();
        $shipping = $checkout?->snapshot['shipping_cents'] ?? 600;
        $tax = $shipping === 0 ? 315 : 357;
        $total = 4500 + $shipping + $tax;
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/checkout/sessions/'.$sessionId.'/expire')) {
            expect($request->header('Idempotency-Key'))->toBe(['marketplace-close-'.$checkout->uuid]);
            if ($state === 'close_lost') {
                $state = 'expired';
                throw new \Illuminate\Http\Client\ConnectionException('Fictional lost close response');
            }

            return $state === 'complete' ? Http::response([], 400) : Http::response(['status' => 'expired']);
        }
        if ($state === 'close_unknown') {
            return Http::response([], 503);
        }
        if ($request->method() === 'GET' && str_contains($request->url(), '/checkout/sessions/'.$sessionId.'/line_items')) {
            return Http::response(['has_more' => false, 'data' => [['id' => 'li_nativefixture', 'quantity' => 1, 'amount_total' => $lineTotal, 'price' => ['unit_amount' => 4500, 'product' => ['metadata' => ['marketplace_listing_id' => (string) $f['listing']->id]]]]]]);
        }
        if ($request->method() === 'GET' && str_contains($request->url(), '/checkout/sessions/'.$sessionId)) {
            return Http::response(['id' => $sessionId, 'livemode' => $live, 'currency' => 'usd', 'status' => $state, 'payment_status' => $state === 'expired' ? 'unpaid' : 'paid', 'automatic_tax' => ['status' => 'complete'], 'amount_subtotal' => 4500, 'amount_total' => $total, 'customer' => ['shipping' => ['address' => $checkout->snapshot['pickup']['tax_address'] ?? []]], 'total_details' => ['amount_tax' => $tax, 'amount_shipping' => $shipping], 'shipping_cost' => ['amount_tax' => $shipping === 0 ? 0 : 42], 'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce']], 'customer_details' => ['email' => 'buyer@native.example.test', 'name' => 'Fictional buyer'], 'collected_information' => ['shipping_details' => ['name' => 'Fictional buyer', 'address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US']]], 'payment_intent' => ['id' => 'pi_nativefixture', 'status' => 'succeeded', 'amount_received' => $total, 'currency' => 'usd', 'latest_charge' => ['disputed' => $disputes !== [], 'balance_transaction' => ['fee' => 188]]]]);
        }
        if ($request->method() === 'GET' && str_contains($request->url(), '/v1/disputes')) {
            expect($request['payment_intent'])->toBe('pi_nativefixture');

            return $disputes === null ? Http::response([], 503) : Http::response(['has_more' => false, 'data' => $disputes]);
        }
        if ($request->method() === 'GET' && str_contains($request->url(), '/v1/refunds')) {
            return Http::response(['has_more' => false, 'data' => $refunds]);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/refunds')) {
            $refunds[] = ['id' => 're_nativefixture'.($refunds ? count($refunds) : ''), 'status' => 'succeeded', 'currency' => 'usd', 'payment_intent' => 'pi_nativefixture', 'amount' => $request['amount'], 'metadata' => $request['metadata']];
            if ($state === 'refund_lost') {
                $state = 'complete';
                throw new \Illuminate\Http\Client\ConnectionException('Fictional lost card refund response');
            }

            return Http::response(end($refunds));
        }
        throw new RuntimeException('Unexpected native fixture request');
    });
}

function nativeMarketBegin($test, array $f): Checkout
{
    $test->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $test->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertRedirect('https://checkout.stripe.com/c/pay/'.(str_starts_with((string) config('services.stripe.secret'), 'sk_live_') ? 'cs_live_nativefixture' : 'cs_test_nativefixture'));

    return Checkout::first();
}

/** Recreate a direct merchant session opened before the dedicated platform was required. */
function historicDirectMerchantCheckout($test, array $f): Checkout
{
    expect(config('services.stripe.secret'))->toBe('sk_live_native_fixture')
        ->and(config('marketplace.stripe_platform.enabled'))->toBeFalsy();

    // Only the old session creation predates treasury checks. Reconciliation, mail,
    // refunds, disputes and supplier payments all run under the current controls.
    $historical = Mockery::mock(MarketplaceCashControl::class)->makePartial();
    $historical->shouldReceive('required')->andReturn(false);
    app()->instance(MarketplaceCashControl::class, $historical);
    try {
        $checkout = nativeMarketBegin($test, $f);
    } finally {
        app()->forgetInstance(MarketplaceCashControl::class);
    }
    expect(app(MarketplaceCashControl::class)->required())->toBeTrue()
        ->and($checkout->snapshot['merchant']['stripe_platform'] ?? false)->toBeFalse()
        ->and($checkout->snapshot['merchant']['livemode'])->toBeTrue();

    return $checkout;
}

test('the dedicated Everbranch merchant workspace owns management without granting maker workspace access', function (): void {
    $f = nativeMarketFixture();
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($owner)->get('https://app.theeverbranch.test/marketplace/operations')->assertForbidden();
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    config(['tenant_payments.setup_enabled' => true, 'tenant_payments.tenant_slugs' => ['markets-and-makers']]);
    \App\Models\TenantModuleEntitlement::create(['tenant_id' => $f['tenant']->id, 'module_key' => 'markets_and_makers', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included']);
    $this->get('https://app.theeverbranch.test/marketplace/operations?tab=payments')->assertOk()->assertSee('Your Everbranch merchant store.')->assertSee('Set up this store');
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id)->assertOk()->assertSee('Your products');
});

test('native payment and refund reconciliation queue transactional mail once without sending from the webhook', function (): void {
    $f = nativeMarketFixture();
    config(['services.stripe.secret' => 'sk_live_native_fixture', 'marketplace.stripe_live_verified' => true,
        'commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => true, 'tenant_payments.stripe_direct_webhooks_verified' => true,
        'marketplace-mail.order_updates_enabled' => true, 'marketplace-mail.order_from_address' => 'orders@marketsandmakers.test',
        'marketplace-mail.order_reply_to' => 'help@marketsandmakers.test', 'mail.default' => 'array']);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'stripe_test_store_id' => $f['store']->id,
        'stripe_test_account_id' => $f['account']->provider_account_id]]);
    $transport = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = historicDirectMerchantCheckout($this, $f);
    $emails = app(\App\Services\Marketplace\OrderUpdateEmails::class);
    $native = app(MarketplaceNativeCheckout::class);
    expect(\App\Models\Marketplace\Operation::where('kind', $emails::KIND)->count())->toBe(0);
    $order = $native->reconcile($checkout);
    $native->reconcile($checkout->fresh());
    expect($order->test_mode)->toBeFalse()->and($transport->messages())->toHaveCount(0)
        ->and(\App\Models\Marketplace\Operation::where('kind', $emails::KIND)->count())->toBe(2)
        ->and($emails->run())->toBe(2);
    $transport->flush();
    $line = $order->lines()->first();
    $uuid = (string) Str::uuid();
    $native->refund($line, 1, 600, 5457, $uuid, null);
    $native->refund($line, 1, 600, 5457, $uuid, null);
    expect(count($refunds))->toBe(1)->and($transport->messages())->toHaveCount(0)
        ->and(\App\Models\Marketplace\Operation::where('kind', $emails::KIND)->count())->toBe(4)
        ->and($emails->run())->toBe(2)->and($emails->run())->toBe(0);
    expect($transport->messages()->first()->getOriginalMessage()->getSubject())->toContain('Refund confirmed')
        ->and($transport->messages()->first()->getOriginalMessage()->getTextBody())->toContain('$54.57 USD');
});

test('enabling order email after an original capture and refund never backfills on reconciliation', function (): void {
    $f = nativeMarketFixture();
    config(['services.stripe.secret' => 'sk_live_native_fixture', 'marketplace.stripe_live_verified' => true,
        'commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => true, 'tenant_payments.stripe_direct_webhooks_verified' => true,
        'marketplace-mail.order_updates_enabled' => false, 'marketplace-mail.order_from_address' => 'orders@marketsandmakers.test',
        'marketplace-mail.order_reply_to' => 'help@marketsandmakers.test', 'mail.default' => 'array']);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'stripe_test_store_id' => $f['store']->id,
        'stripe_test_account_id' => $f['account']->provider_account_id]]);
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = historicDirectMerchantCheckout($this, $f);
    $native = app(MarketplaceNativeCheckout::class);
    $order = $native->reconcile($checkout);
    $line = $order->lines()->first();
    $uuid = (string) Str::uuid();
    $native->refund($line, 1, 600, 5457, $uuid, null);
    config(['marketplace-mail.order_updates_enabled' => true]);
    $native->reconcile($checkout->fresh());
    $native->refund($line, 1, 600, 5457, $uuid, null);
    expect(\App\Models\Marketplace\Operation::where('kind', \App\Services\Marketplace\OrderUpdateEmails::KIND)->count())->toBe(0)
        ->and(app(\App\Services\Marketplace\OrderUpdateEmails::class)->run())->toBe(0)
        ->and(\Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0)
        ->and(count($refunds))->toBe(1);
});

test('native checkout reserves only allocated stock and pays the dedicated merchant without Shopify catalog requests', function (): void {
    $f = nativeMarketFixture();
    $f['listing']->update(['lead_time' => 'Ready in five days']);
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    expect($checkout->provider)->toBe('stripe')->and($checkout->connection_id)->toBeNull()->and(StockReservation::count())->toBe(1)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['line_items'][0]['price_data']['unit_amount'] === 4500 && ! isset($r['payment_intent_data']['transfer_data']));
    expect(Order::count())->toBe(0);
    expect($checkout->snapshot['lines'][0]['lead_time'])->toBe('Ready in five days');
    $f['listing']->update(['lead_time' => 'Ready in September']);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh());
    expect(Order::count())->toBe(1)->and($order->merchandise_cents)->toBe(5000)->and($order->discount_cents)->toBe(500)->and($order->lines()->first()->maker_unit_cents)->toBe(4325)->and($order->processing_cost_cents)->toBe(188)->and(StockReservation::first()->committed_at)->not->toBeNull()->and((string) InventoryLevel::sum('quantity'))->toBe('4')->and(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0);
    $buyer = Identity::create(['email' => 'buyer@native.example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $buyer->id])->get('https://marketsandmakers.test/account/orders/'.$order->id)
        ->assertOk()->assertSee('Ready in five days')->assertDontSee('Ready in September');
});

test('new shipping orders keep their original item estimate in the selected time zone', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-10 00:45:00 UTC'));
    $f = nativeMarketFixture();
    $setup = ['shipping_timezone' => 'America/Los_Angeles', 'processing_days' => 5, 'processing_days_by_listing' => [$f['listing']->id => 2]];
    $f['maker']->update(['private_details' => ['delivery' => $setup]]);
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    expect($checkout->snapshot['lines'][0]['shipping_estimate'])->toBe([
        'version' => 1, 'weekdays' => 2, 'timezone' => 'America/Los_Angeles',
    ]);
    expect(\App\Services\Marketplace\MakerShippingSetup::shipBy($checkout, $checkout->snapshot['lines'][0]))->toBeNull();
    $f['maker']->update(['private_details' => ['delivery' => ['shipping_timezone' => 'America/New_York', 'processing_days' => 7]]]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-10 01:05:00 UTC'));
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $checkout->refresh();
    $snapshot = $checkout->snapshot;
    $line = $snapshot['lines'][0];
    $estimate = \App\Services\Marketplace\MakerShippingSetup::shipBy($checkout, $line);
    expect($estimate?->format('Y-m-d H:i:s T'))->toBe('2027-04-13 23:59:59 PDT');
    $buyer = Identity::create(['email' => 'buyer@native.example.test', 'active' => true]);
    $receipt = 'https://marketsandmakers.test/account/orders/'.$order->id;
    $this->withSession(['marketplace_identity' => $buyer->id])->get($receipt)->assertOk()
        ->assertSeeText('Estimated ship date')->assertSeeText('Preparing to ship')
        ->assertSee('datetime="2027-04-13"', false)->assertDontSeeText('7 business days');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $legacy = $snapshot;
        unset($legacy['lines'][0]['shipping_estimate']);
        $checkout->update(['snapshot' => $legacy]);
        sellerPilotExport($this, 'ship-estimate-receipt-before', $receipt);
        $checkout->update(['snapshot' => $snapshot]);
    }
    sellerPilotExport($this, 'ship-estimate-receipt-after', $receipt);
    expect($checkout->fresh()->snapshot)->toBe($snapshot);
});

test('a same-day shipping estimate rolls a weekend payment to the next weekday', function (): void {
    $checkout = new Checkout(['group_key' => 'shipping', 'paid_at' => '2027-04-10 22:10:00']);
    $line = ['shipping_estimate' => ['version' => 1, 'weekdays' => 0, 'timezone' => 'America/New_York']];
    expect(\App\Services\Marketplace\MakerShippingSetup::shipBy($checkout, $line)?->format('Y-m-d H:i:s T'))->toBe('2027-04-12 23:59:59 EDT');
    expect(\App\Services\Marketplace\MakerShippingSetup::shipBy($checkout, ['lead_time' => 'Same day']))->toBeNull();
});

test('bag quantity changes keep the original delivery and recover from double clicks and changed stock', function (): void {
    $base = 'https://marketsandmakers.test';
    $f = nativeMarketFixture();
    $key = $f['listing']->id.':shipping';
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSee('Increase quantity of Native ceramic mug');
    $change = ['key' => $key, 'previous' => 1, 'quantity' => 2, 'group' => 'pickup:123', 'price' => 1];
    $this->post($base.'/cart/quantity', $change)->assertRedirect('/cart');
    $this->post($base.'/cart/quantity', $change)->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSee('$96.00');
    $this->post($base.'/cart/quantity', [...$change, 'previous' => 3, 'quantity' => 4])->assertSessionHasErrors('quantity');
    $this->post($base.'/cart/quantity', [...$change, 'previous' => 2, 'quantity' => 6])->assertSessionHasErrors('quantity');
    expect(session('marketplace_cart')[$key])->toMatchArray(['group' => 'shipping', 'quantity' => 2]);
    InventoryLevel::where('listing_id', $f['listing']->id)->update(['quantity' => 1]);
    $this->get($base.'/cart')->assertSee('Only 1 available.')->assertDontSee('Secure checkout');
    $this->post($base.'/cart/quantity', [...$change, 'previous' => 2, 'quantity' => 1])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertSee('$51.00')->assertSee('Secure checkout');
    $this->post($base.'/cart/remove', ['key' => $key])->assertRedirect('/cart');
    $this->post($base.'/cart/quantity', $change)->assertSessionHasErrors('quantity');
    expect(session('marketplace_cart'))->toBeEmpty();
    Http::assertNothingSent();
});

test('a guest sees discounts and can resume or close checkout without losing the bag', function (): void {
    $base = 'https://marketsandmakers.test';
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'close_unknown';
    nativeMarketFake($f, $refunds, $state);
    $item = ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'];
    $this->post($base.'/cart/add', $item)->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSeeInOrder(['$50.00', 'Market savings', '$5.00', 'Shipping', '$6.00', 'Before tax', '$51.00', 'Secure checkout']);
    sellerPilotExport($this, 'buyer-bag', $base.'/cart');
    $this->post($base.'/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_nativefixture');
    Http::assertSent(fn ($r) => $r['billing_address_collection'] === 'auto'
        && $r['automatic_tax']['enabled'] === 'true'
        && in_array('automatic_tax%5Benabled%5D=true', explode('&', $r->body()), true)
        && $r['shipping_address_collection']['allowed_countries'] === ['US']);
    $checkout = Checkout::firstOrFail();
    $url = $base.'/checkout/'.$checkout->uuid;
    $this->getJson($url)->assertExactJson(['finished' => false]);
    $this->get($base.'/cart')->assertOk()->assertSee('Resume secure checkout')->assertSee('Close checkout and edit bag')->assertDontSee('Secure checkout');
    sellerPilotExport($this, 'buyer-hold', $base.'/cart');
    sellerPilotExport($this, 'buyer-pending', $url);
    $this->post($base.'/cart/add', $item)->assertRedirect('/cart')->assertSessionHasErrors('checkout');
    $key = $f['listing']->id.':shipping';
    $this->post($base.'/cart/quantity', ['key' => $key, 'previous' => 1, 'quantity' => 2])->assertRedirect('/cart')->assertSessionHasErrors('checkout');
    $this->post($base.'/cart/remove', ['key' => $key])->assertRedirect('/cart')->assertSessionHasErrors('checkout');
    $this->post($url.'/close')->assertRedirect('/cart')->assertSessionHasErrors('checkout');
    expect($checkout->fresh()->status)->toBe('ready')->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    $state = 'close_lost';
    $this->post($url.'/close')->assertRedirect('/cart');
    $this->post($url.'/close')->assertRedirect('/cart');
    expect($checkout->fresh()->status)->toBe('expired')->and((string) InventoryLevel::sum('quantity'))->toBe('5')
        ->and(session('marketplace_cart')[$key]['quantity'])->toBe(1);
    $this->getJson($url)->assertExactJson(['finished' => true]);
    $this->get($base.'/cart')->assertSee('Secure checkout')->assertDontSee('Resume secure checkout');
    $this->post($base.'/cart/remove', ['key' => $key])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertSee('Your bag is empty.');
});

test('payment wins a close race and the guest receipt leads back to the unpaid group', function (): void {
    $base = 'https://marketsandmakers.test';
    $f = nativeMarketFixture();
    $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'Saturday Market', 'address' => '100 Example Street, Easley, SC', 'instructions' => 'Meet at the tent.', 'shopify_location_gid' => 'eb:pickup:saturday', 'active' => true]);
    $f['listing']->update(['pickup_location_ids' => [$pickup->id]]);
    app(MarketplaceCatalog::class)->allocate($f['listing']->fresh(), 2, 'eb:pickup:'.$pickup->id, (string) Str::uuid(), null, $f['identity']);
    nativeMarketFake($f);
    $checkout = nativeMarketBegin($this, $f);
    $url = $base.'/checkout/'.$checkout->uuid;
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'pickup:'.$pickup->id])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSee('2 checkout groups')->assertSee('Saturday Market');
    sellerPilotExport($this, 'buyer-mixed', $base.'/cart');
    $this->get($url.'?success=true')->assertSee('Checking your order.')->assertDontSee('Order confirmed');
    $this->post($url.'/close')->assertRedirect($url);
    $this->getJson($url)->assertExactJson(['finished' => true]);
    $this->get($url)->assertOk()->assertSee('Order confirmed')->assertSee('$54.57')->assertSee('Continue with 1 more checkout')
        ->assertDontSee('100 Example Street')->assertDontSee('buyer@native.example.test')->assertDontSee('View order details');
    sellerPilotExport($this, 'buyer-paid', $url);
    $this->get($base.'/cart')->assertOk()->assertSee('Saturday Market')->assertDontSee('Resume secure checkout');
    expect(array_column(session('marketplace_cart'), 'group'))->toBe(['pickup:'.$pickup->id])
        ->and(Order::count())->toBe(1)->and(StockReservation::first()->committed_at)->not->toBeNull();
    $this->flushSession();
    $this->getJson($url)->assertNotFound();
    $this->post($url.'/close')->assertNotFound();
});

test('a signed in buyer’s open checkout is not handed to another member in the same bag', function (): void {
    $base = 'https://marketsandmakers.test';
    $f = nativeMarketFixture();
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    nativeMarketFake($f);
    $checkout = nativeMarketBegin($this, $f);
    Http::assertSent(fn ($r) => $r['customer_email'] === $f['identity']->email);
    $viewer = Identity::create(['email' => 'another@native.example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($base.'/cart')->assertOk()
        ->assertDontSee('checkout.stripe.com/c/pay')->assertDontSee('Close checkout and edit bag');
    $this->get($base.'/checkout/'.$checkout->uuid)->assertNotFound();
    $this->getJson($base.'/checkout/'.$checkout->uuid)->assertNotFound();
    $this->post($base.'/checkout/'.$checkout->uuid.'/close')->assertNotFound();
    foreach ([$checkout->uuid, (string) Str::uuid()] as $uuid) {
        $this->post($base.'/checkout', ['group' => 'shipping', 'uuid' => $uuid])->assertNotFound();
    }
    foreach (['paypal', 'shop_pay'] as $provider) {
        $checkout->update(['provider' => $provider]);
        $this->get($base.'/checkout/'.$checkout->uuid)->assertNotFound();
        $this->getJson($base.'/checkout/'.$checkout->uuid)->assertNotFound();
    }
    Http::assertSentCount(1);
});

test('another shopper taking the last unit returns the loser to their own unchanged bag', function (): void {
    $f = nativeMarketFixture();
    $url = 'https://marketsandmakers.test';
    $f['listing']->update(['stock_quantity' => 1]);
    InventoryLevel::where('listing_id', $f['listing']->id)->update(['quantity' => 1]);
    $this->post($url.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $otherBag = session('marketplace_cart');
    $this->flushSession();
    nativeMarketFake($f);
    $winner = nativeMarketBegin($this, $f);
    $this->flushSession();
    $this->withSession(['marketplace_cart' => $otherBag, 'marketplace_cart_owner' => Str::random(64)])
        ->post($url.'/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])
        ->assertRedirect('/cart')->assertSessionHasErrors('checkout')->assertSessionHas('marketplace_cart', $otherBag);
    $this->get($url.'/cart')->assertOk()->assertSeeText('sold out or reserved')->assertSeeText($f['listing']->title);
    expect(Checkout::sole()->id)->toBe($winner->id)->and((string) InventoryLevel::sum('quantity'))->toBe('0')
        ->and(StockReservation::sole()->checkout_id)->toBe($winner->id);
    Http::assertSentCount(1);
});

test('reservation contention offers a bag review before the first payment request', function (): void {
    $f = nativeMarketFixture();
    $url = 'https://marketsandmakers.test';
    $this->post($url.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $bag = session('marketplace_cart');
    $this->mock(\App\Services\Marketplace\MarketplaceStock::class, function ($mock) {
        $mock->makePartial();
        $mock->shouldReceive('reserve')->once()->andThrow(new \PDOException('database is locked'));
    });
    $this->post($url.'/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])
        ->assertRedirect('/cart')->assertSessionHasErrors('checkout')->assertSessionHas('marketplace_cart', $bag);
    $this->get($url.'/cart')->assertOk()->assertSeeText('Stock is changing.');
    expect(Checkout::count())->toBe(0)->and(StockReservation::count())->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('5');
    Http::assertNothingSent();
});

test('a maker return confirms the original refund once through the operator preview and buyer receipt', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $line = $order->lines()->sole();
    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $buyer = Identity::create(['email' => 'buyer@native.example.test', 'active' => true]);
    $home = 'https://marketsandmakers.test';
    $this->withSession(['marketplace_identity' => $buyer->id])->post($home.'/account/orders/'.$order->id.'/lines/'.$line->id.'/returns', [
        'request_key' => (string) Str::uuid(), 'quantity' => 1, 'message' => 'The glaze chipped.',
    ])->assertRedirect();
    $case = $line->returns()->sole();
    $desk = $home.'/maker/'.$f['maker']->id.'/returns/'.$case->id;
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post($desk, [
        'status' => 'approved', 'message' => 'Please bring the mug to our shop.',
    ])->assertRedirect();
    $this->post($desk, ['status' => 'received'])->assertRedirect();
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $staff->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $refund = 'https://app.theeverbranch.test/marketplace/operations/refunds/'.$line->id;
    $this->actingAs($staff)->post($refund.'/preview', ['return_id' => $case->id, 'quantity' => 1, 'shipping_amount' => '0.00'])
        ->assertOk()->assertSee($case->refundKey());
    $confirmation = ['return_id' => $case->id, 'quantity' => 1, 'shipping_cents' => 0, 'expected_cents' => 4815, 'uuid' => $case->refundKey(), 'confirm' => '1'];
    $this->post($refund, $confirmation)->assertRedirect();
    $this->post($refund, $confirmation)->assertRedirect();
    expect($refunds)->toHaveCount(1)->and($refunds[0]['amount'])->toBe(4815)
        ->and($case->fresh()->refundConfirmed())->toBeTrue()->and($line->fresh()->refunded_quantity)->toBe(1);
    $this->withSession(['marketplace_identity' => $buyer->id])->get($home.'/account/orders/'.$order->id)->assertOk()->assertSee('Refund confirmed');
});

test('a video sale uses the accepted native fee, commits stock once and credits only net verified merchandise', function (): void {
    $f = nativeMarketFixture();
    $video = \App\Models\Marketplace\MakerVideo::create(['maker_id' => $f['maker']->id, 'title' => 'Glazing the mug', 'format' => 'short',
        'status' => 'approved', 'publish_at' => now()->subMinute(), 'source_path' => 'source.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4']);
    $tag = $video->tags()->create(['product_key' => 'marketplace:'.$f['listing']->id, 'label' => 'Mug']);
    $sales = app(\App\Services\Marketplace\MakerVideoSales::class);
    $this->withSession(['marketplace.video_tags.'.$f['listing']->id => $tag->id]);
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    expect($checkout->snapshot['lines'][0]['video_tag_id'])->toBe($tag->id)
        ->and($sales->summary($f['maker'], [$tag->id])['orders'])->toBe(0);
    $service = app(MarketplaceNativeCheckout::class);
    $order = $service->reconcile($checkout);
    $service->reconcile($checkout->fresh());
    $line = $order->lines()->sole();
    expect($line->video_tag_id)->toBe($tag->id)->and($line->maker_unit_cents)->toBe(4325)
        ->and($sales->forTags($f['maker'], [$tag->id]))->toBe([])->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    // The reporting fixture now represents a verified live payment. Provider calls remain faked.
    $order->update(['test_mode' => false, 'review_required' => false]);
    expect($sales->forTags($f['maker'], [$tag->id])[$tag->id])->toBe(['orders' => 1, 'net_merchandise_cents' => 4500]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Other']);
    expect($sales->forTags($other, [$tag->id]))->toBe([]);
    $service->refund($line, 1, 600, 5457, (string) Str::uuid(), 1);
    expect($sales->summary($f['maker'], [$tag->id]))->toBe(['orders' => 0, 'net_merchandise_cents' => 0])
        ->and((string) InventoryLevel::sum('quantity'))->toBe('4');
});

test('confirmed checkout expiry releases native allocations once without returning them to the source channel', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    $state = 'expired';
    app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh());
    expect($checkout->fresh()->status)->toBe('expired')->and((string) InventoryLevel::sum('quantity'))->toBe('5')->and(Order::count())->toBe(0);
});

test('native refunds include verified tax and reverse original supplier terms without automatic restocking', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    $service = app(MarketplaceNativeCheckout::class);
    $order = $service->reconcile($checkout);
    $line = $order->lines()->first();
    $preview = $service->refundPreview($line, 1, 600);
    expect($preview['amount_cents'])->toBe(5457);
    $uuid = (string) Str::uuid();
    $service->refund($line, 1, 600, 5457, $uuid, 1);
    $service->refund($line, 1, 600, 5457, $uuid, 1);
    expect(count($refunds))->toBe(1)->and($line->fresh()->refunded_quantity)->toBe(1)->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4325')->and((string) InventoryLevel::sum('quantity'))->toBe('4')->and($order->fresh()->shipping_refunds['re_nativefixture']['status'])->toBe('review');
});

test('support refunds shipping only through the original charge with cumulative tax and no item changes', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    nativeMarketFake($f, $refunds);
    $checkout = nativeMarketBegin($this, $f);
    $service = app(MarketplaceNativeCheckout::class);
    $order = $service->reconcile($checkout);
    $line = $order->lines()->sole();
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $desk = 'https://app.theeverbranch.test/marketplace/operations';
    $endpoint = $desk.'/refunds/'.$line->id;
    $request = ['quantity' => 0, 'shipping_amount' => '1.99'];
    $this->actingAs($staff)->post($endpoint.'/preview', $request)->assertForbidden();
    $staff->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $report = $desk.'?tab=orders&include_test=1';
    $this->get($report)->assertOk()->assertSee('Refund shipping only')->assertSee('$6.00 remaining');
    $preview = $this->post($endpoint.'/preview', $request)->assertOk()
        ->assertSee('Shipping $1.99')->assertSee('Tax $0.13')->assertSee('Issue $2.12 refund');
    preg_match('/name="uuid" value="([^"]+)"/', $preview->getContent(), $matches);
    $confirm = ['quantity' => 0, 'shipping_cents' => 199, 'remaining_shipping_cents' => 600, 'expected_cents' => 212, 'uuid' => $matches[1], 'confirm' => '1'];
    $this->post($endpoint, [...$confirm, 'expected_cents' => 213])->assertConflict();
    $this->post($endpoint, [...$confirm, 'return_id' => 1])->assertUnprocessable();
    $this->post($endpoint.'/preview', ['quantity' => 0, 'shipping_amount' => '0.00'])->assertUnprocessable();
    $this->post($endpoint.'/preview', ['quantity' => 0, 'shipping_amount' => '6.01'])->assertUnprocessable();
    expect($refunds)->toBeEmpty();
    $this->post($endpoint, $confirm)->assertRedirect();
    $this->post($endpoint, $confirm)->assertRedirect();
    $this->post($endpoint, [...$confirm, 'shipping_cents' => 200])->assertConflict();
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    expect($refunds)->toHaveCount(1)->and($refunds[0]['amount'])->toBe(212)
        ->and($order->fresh()->shipping_refunds['re_nativefixture']['tax_cents'])->toBe(13)
        ->and($orders->providerWorkPending($order->fresh()))->toBeFalse()
        ->and($orders->financialReviewPending($order->fresh()))->toBeTrue();
    $this->get($report)->assertOk()->assertSee('Review refunded shipping')->assertSee('$4.01 remaining');
    $orders->allocateShippingRefund($order, 're_nativefixture', [$line->id => 100], 99, $staff->id);
    $this->post($endpoint, ['quantity' => 0, 'shipping_cents' => 100, 'remaining_shipping_cents' => 600, 'expected_cents' => 107, 'uuid' => (string) Str::uuid(), 'confirm' => '1'])->assertConflict();
    $this->post($endpoint.'/preview', ['quantity' => 0, 'shipping_amount' => '4.02'])->assertUnprocessable();
    $service->refund($line->fresh(), 0, 401, 430, (string) Str::uuid(), $staff->id);
    $this->post($endpoint, $confirm)->assertRedirect();
    $this->get($report)->assertOk()->assertDontSee('Refund shipping only');
    $this->post($endpoint.'/preview', $request)->assertUnprocessable();
    $buyer = Identity::create(['email' => 'buyer@native.example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $buyer->id])->get('https://marketsandmakers.test/account/orders/'.$order->id)
        ->assertOk()->assertSeeText('Shipping refunded $6.42 including $0.42 tax')->assertDontSee($matches[1]);
    expect(array_sum(array_column($refunds, 'amount')))->toBe(642)
        ->and($order->fresh()->shipping_refunds['re_nativefixture']['status'])->toBe('allocated')
        ->and($order->fresh()->remainingShippingCents())->toBe(0)
        ->and($line->fresh()->refunded_quantity)->toBe(0)
        ->and(LedgerEntry::where('kind', 'refund')->count())->toBe(0)
        ->and((string) LedgerEntry::where('kind', 'shipping_refund')->sum('amount_cents'))->toBe('-100')
        ->and((string) InventoryLevel::sum('quantity'))->toBe('4');
});

test('shipping only can follow a full item refund and rejects unsupported or unverified allocations', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    nativeMarketFake($f, $refunds);
    $checkout = nativeMarketBegin($this, $f);
    $service = app(MarketplaceNativeCheckout::class);
    $order = $service->reconcile($checkout);
    $line = $order->lines()->sole();
    $service->refund($line, 1, 0, 4815, (string) Str::uuid(), 1);
    $order->update(['review_required' => true]);
    expect(fn () => $service->refundPreview($line->fresh(), 0, 600))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $order->update(['review_required' => false, 'group_key' => 'pickup:1']);
    expect(fn () => $service->refundPreview($line->fresh(), 0, 600))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $order->update(['group_key' => 'shipping', 'provider' => 'shop_pay']);
    expect(fn () => app(\App\Services\Marketplace\MarketplaceFulfillment::class)->refund($line->fresh(), 0, 600, 642, (string) Str::uuid(), 1))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $order->update(['provider' => 'stripe']);
    $snapshot = $checkout->fresh()->provider_cart;
    $checkout->update(['provider_cart' => [...$snapshot, 'shipping_tax_cents' => 43]]);
    expect(fn () => $service->refundAmounts($line->fresh(), 0, 600))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $service->refundPreview($line->fresh(), 0, 600))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $checkout->update(['provider_cart' => $snapshot]);
    $service->refund($line->fresh(), 0, 600, 642, (string) Str::uuid(), 1);
    expect($refunds)->toHaveCount(2)->and(array_sum(array_column($refunds, 'amount')))->toBe($order->total_cents)
        ->and($line->fresh()->refunded_quantity)->toBe(1)->and((string) InventoryLevel::sum('quantity'))->toBe('4')
        ->and(LedgerEntry::where('kind', 'refund')->count())->toBe(1);
});

test('a shipping reversal after bank recording leaves the paid statement intact and carries the debit once', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    nativeMarketFake($f, $refunds);
    $checkout = nativeMarketBegin($this, $f);
    $payments = app(MarketplaceNativeCheckout::class);
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    $order = $payments->reconcile($checkout);
    // Exercise the live-only ledger paths with a fictional order, isolated inventory and HTTP fakes.
    $order->update(['test_mode' => false]);
    $line = $order->lines()->sole();
    $line->update(['fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    $orders->releaseEarnings($order);
    $statement = $orders->statement($f['maker']->id, 1);
    $orders->approveStatement($statement, 1, $statement->amount_cents);
    $orders->recordPayment($statement, 1, 'FICTIONAL-PAID-SHIPMENT', $statement->amount_cents);
    $uuid = (string) Str::uuid();
    $payments->refund($line, 0, 600, 642, $uuid, 1);
    $allocate = fn () => $orders->allocateShippingRefund($order, 're_nativefixture', [$line->id => 500], 100, 1);
    $allocate();
    $payments->refund($line->fresh(), 0, 600, 642, $uuid, 1);
    expect($allocate)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($statement->fresh()->status)->toBe('paid')
        ->and($statement->fresh()->amount_cents)->toBe(4925)
        ->and($orders->unassignedEarnings($f['maker']->id))->toBe(['pending' => 0, 'eligible' => -500])
        ->and($order->fresh()->shipping_refunds['re_nativefixture']['platform_cost_cents'])->toBe(100)
        ->and($refunds)->toHaveCount(1);
});

test('a lost card refund response is resolved against its original payment without sending another request', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    $service = app(MarketplaceNativeCheckout::class);
    $order = $service->reconcile($checkout);
    $line = $order->lines()->sole();
    $uuid = (string) Str::uuid();
    $state = 'refund_lost';
    $submit = fn () => $service->refund($line->fresh(), 0, 600, 642, $uuid, 1);
    expect($submit)->toThrow(\Illuminate\Validation\ValidationException::class);
    $original = array_pop($refunds);
    expect($submit)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $refunds[] = [...$original, 'metadata' => [...$original['metadata'], 'marketplace_checkout' => (string) Str::uuid()]];
    expect($submit)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($order->fresh()->remainingShippingCents())->toBe(600);
    $refunds = [$original];
    $submit();
    $submit();
    expect($refunds)->toHaveCount(1)->and($order->fresh()->remainingShippingCents())->toBe(0)
        ->and($line->fresh()->refunded_quantity)->toBe(0)
        ->and(\App\Models\Marketplace\Operation::where('uuid', $uuid)->value('status'))->toBe('completed');
});

test('an approved supplier statement checks the original Stripe dispute history before recording a bank payment', function (): void {
    $f = nativeMarketFixture();
    config(['services.stripe.secret' => 'sk_live_native_fixture', 'marketplace.stripe_live_verified' => true,
        'commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => true, 'tenant_payments.stripe_direct_webhooks_verified' => true]);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'stripe_test_store_id' => $f['store']->id, 'stripe_test_account_id' => $f['account']->provider_account_id]]);
    $refunds = $disputes = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state, disputes: $disputes);
    $checkout = historicDirectMerchantCheckout($this, $f);
    $native = app(MarketplaceNativeCheckout::class);
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    $order = $native->reconcile($checkout);
    $order->lines()->update(['fulfilled_at' => now()]);
    $orders->releaseEarnings($order->fresh());
    $case = ['id' => 'dp_native', 'payment_intent' => 'pi_nativefixture', 'livemode' => true, 'status' => 'under_review'];
    $original = $orders->unassignedEarnings($f['maker']->id);
    $disputes = [[...$case, 'id' => 'dp_inquiry']];
    $native->reconcile($checkout->fresh());
    expect($original['eligible'])->toBeGreaterThan(0)->and($orders->unassignedEarnings($f['maker']->id))
        ->toBe(['pending' => $original['eligible'], 'eligible' => 0]);
    $disputes[0]['status'] = 'warning_closed';
    $native->reconcile($checkout->fresh());
    expect($orders->unassignedEarnings($f['maker']->id))->toBe($original);
    $statement = $orders->statement($f['maker']->id, 1);
    $orders->approveStatement($statement, 1);
    $disputes = [$case];
    expect(fn () => $orders->recordPayment($statement, 1, 'BANK-TEST', $statement->amount_cents))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($statement->fresh()->status)->toBe('review')->and($statement->fresh()->bank_reference)->toBeNull()
        ->and($order->fresh()->review_required)->toBeTrue()->and($order->fresh()->fulfillment_details['stripe_disputes']['cases'])->toBe(['dp_native' => 'under_review']);
    $disputes = [[...$case, 'status' => 'lost']];
    expect(fn () => $orders->approveStatement($statement, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $disputes = [];
    expect(fn () => $orders->approveStatement($statement, 1))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($order->fresh()->review_required)->toBeTrue();
    $disputes = [[...$case, 'status' => 'won']];
    $orders->approveStatement($statement, 1);
    expect($order->fresh()->review_required)->toBeFalse();
    $disputes = null;
    expect(fn () => $orders->recordPayment($statement, 1, 'BANK-TEST', $statement->amount_cents))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($order->fresh()->fulfillment_details['stripe_disputes']['verified'])->toBeFalse();
    $disputes = [[...$case, 'status' => 'won']];
    $orders->approveStatement($statement, 1);
    $orders->recordPayment($statement, 1, 'BANK-TEST', $statement->amount_cents);
    $disputes[] = [...$case, 'id' => 'dp_next', 'status' => 'needs_response'];
    $native->reconcile($checkout->fresh());
    $orders->recordPayment($statement, 1, 'BANK-TEST', $statement->amount_cents);
    expect($order->fresh()->review_required)->toBeTrue()->and($statement->fresh()->status)->toBe('paid')
        ->and($statement->fresh()->bank_reference)->toBe('BANK-TEST')->and(LedgerEntry::where('kind', 'refund')->count())->toBe(0);
});

test('dispute webhooks require the original merchant payment and retain independent order reviews', function (): void {
    $f = nativeMarketFixture();
    $refunds = $disputes = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state, disputes: $disputes);
    $checkout = nativeMarketBegin($this, $f);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $order->update(['review_required' => true, 'review_reason' => 'A separate shipping adjustment is under review.']);
    $case = ['id' => 'dp_native', 'payment_intent' => 'pi_nativefixture', 'livemode' => false, 'status' => 'needs_response'];
    $event = ['id' => 'evt_carddispute', 'account' => $f['account']->provider_account_id, 'type' => 'charge.dispute.created',
        'livemode' => false, 'data' => ['object' => $case]];
    $raw = json_encode($event);
    $time = (string) time();
    $send = fn () => $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, 'whsec_native_fixture')], $raw);
    $disputes = [[...$case, 'payment_intent' => 'pi_unrelated']];
    $send()->assertStatus(202);
    expect($order->fresh()->fulfillment_details['stripe_disputes']['verified'])->toBeFalse();
    foreach (['ch_unrelated', 'du_', ['du_malformed']] as $invalidId) {
        $disputes = [[...$case, 'id' => $invalidId, 'status' => 'won']];
        expect(fn () => app(\App\Services\Marketplace\MarketplaceCardDisputes::class)->refresh($order->fresh()))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        expect($order->fresh()->fulfillment_details['stripe_disputes']['verified'])->toBeFalse()
            ->and($order->fresh()->review_required)->toBeTrue();
    }
    $disputes = [];
    expect(fn () => app(\App\Services\Marketplace\MarketplaceCardDisputes::class)->refresh($order->fresh()))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($order->fresh()->fulfillment_details['stripe_disputes']['cases'])->toBe(['dp_native' => 'reported']);
    $disputes = [$case];
    $send()->assertOk();
    $send()->assertOk();
    expect($order->fresh()->fulfillment_details['stripe_disputes']['cases'])->toBe(['dp_native' => 'needs_response']);
    $disputes = [[...$case, 'status' => 'warning_closed']];
    app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh());
    expect($order->fresh()->fulfillment_details)->not->toHaveKey('stripe_disputes')
        ->and($order->fresh()->review_required)->toBeTrue()->and($order->fresh()->review_reason)->toBe('A separate shipping adjustment is under review.');
});

test('signed native events reject other merchant accounts and browser returns cannot record payment', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    $this->get('https://marketsandmakers.test/checkout/'.$checkout->uuid.'?success=1')->assertOk();
    expect(Order::count())->toBe(0);
    $payload = ['id' => 'evt_nativefixture', 'type' => 'checkout.session.completed', 'account' => 'acct_wrongmerchant', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_test_nativefixture', 'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce']]]]];
    $send = function (array $event) {
        $raw = json_encode($event);
        $time = (string) time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, 'whsec_native_fixture');

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $raw);
    };
    $send($payload)->assertOk();
    $payload['account'] = $f['account']->provider_account_id;
    $send([...$payload, 'livemode' => true])->assertOk();
    $send([...$payload, 'data' => ['object' => ['id' => 'pi_unrelated', 'customer_email' => 'unrelated@example.test']]])->assertOk();
    expect(Order::count())->toBe(0)->and(\App\Models\Marketplace\PaymentEvent::count())->toBe(0);
    $send($payload)->assertOk();
    $send($payload)->assertOk();
    expect(Order::count())->toBe(1)->and(\App\Models\Marketplace\PaymentEvent::count())->toBe(1);
});

test('a dedicated marketplace signs its own multi-party payment events and never borrows billing credentials', function () {
    $fixture = nativeMarketFixture();
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'live' => false,
    ]]);
    $refunds = [];
    nativeMarketFake($fixture, $refunds);
    $checkout = nativeMarketBegin($this, $fixture);
    expect($checkout->snapshot['merchant']['stripe_platform'])->toBeTrue();
    $event = ['id' => 'evt_multimaker', 'type' => 'checkout.session.completed', 'livemode' => false,
        'data' => ['object' => ['id' => $checkout->provider_session_ref, 'metadata' => [
            'marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce'],
        ]]]];
    $send = function (array $event, string $secret = 'whsec_marketfixture') {
        $raw = json_encode($event);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, $secret);

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $raw);
    };
    $connected = [...$event, 'account' => 'acct_marketsfixture'];
    $send($connected)->assertBadRequest();
    $send($event, 'whsec_native_fixture')->assertBadRequest();
    $send($connected, 'whsec_native_fixture')->assertOk();
    $send([...$event, 'livemode' => true])->assertBadRequest();
    expect(Order::count())->toBe(0);
    $send($event)->assertOk();
    $send($event)->assertOk();
    expect(Order::count())->toBe(1)->and(Order::first()->test_mode)->toBeTrue()
        ->and(\App\Models\Marketplace\PaymentEvent::count())->toBe(1)
        ->and(app(MarketplaceAccess::class)->settings()->readiness)->not->toHaveKey('stripe_test_order_id');
    $refunds[] = ['payment_intent' => 'pi_nativefixture', 'status' => 'pending'];
    expect(fn () => app(MarketplaceNativeCheckout::class)->reconcileRefunds(Order::first(), true))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    config(['marketplace.stripe_platform.account_id' => 'acct_changed']);
    expect(fn () => app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh()))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

function sendNativePlatformEvent($test, array $event): \Illuminate\Testing\TestResponse
{
    $raw = json_encode($event, JSON_THROW_ON_ERROR);
    $time = time();
    $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, 'whsec_marketfixture');

    return $test->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $raw);
}

function replayNativePlatformEvent($test, string $type, array $object): void
{
    $id = 'evt_'.Str::random(24);
    $event = ['id' => $id, 'type' => $type, 'livemode' => false, 'data' => ['object' => $object]];
    foreach ([1, 2] as $attempt) {
        sendNativePlatformEvent($test, $event)->assertOk();
    }
    $event = \App\Models\Marketplace\PaymentEvent::where('event_id', $id)->sole();
    expect($event->status)->toBe('processed')->and($event->merchant_key)->toBe('acct_marketsfixture');
}

test('signed platform expiry releases the original stock reservation exactly once', function () {
    $f = nativeMarketFixture();
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'live' => false,
    ]]);
    $refunds = [];
    $state = 'open';
    nativeMarketFake($f, $refunds, $state);
    $checkout = nativeMarketBegin($this, $f);
    expect((string) InventoryLevel::sum('quantity'))->toBe('4');
    $state = 'expired';
    replayNativePlatformEvent($this, 'checkout.session.expired', [
        'id' => $checkout->provider_session_ref, 'livemode' => false,
        'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce']],
    ]);
    expect($checkout->fresh()->status)->toBe('expired')->and((string) InventoryLevel::sum('quantity'))->toBe('5')
        ->and(StockReservation::sole()->released_at)->not->toBeNull()
        ->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0);
});

test('signed platform disputes hold maker earnings through updates and only release verified wins', function (string $outcome) {
    $f = nativeMarketFixture();
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'live' => false, 'automatic_payouts' => true,
    ]]);
    $refunds = $disputes = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state, disputes: $disputes);
    $checkout = nativeMarketBegin($this, $f);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    $order->lines()->update(['fulfilled_at' => now()]);
    $orders->releaseEarnings($order->fresh());
    $maker = $f['maker']->id;
    $balance = fn () => $orders->unassignedEarnings($maker, true);
    $original = $balance();
    expect($original['eligible'])->toBeGreaterThan(0);
    $held = ['pending' => $original['eligible'], 'eligible' => 0];
    $case = ['id' => 'du_native', 'payment_intent' => $checkout->fresh()->provider_payment_ref, 'livemode' => false];
    foreach (['charge.dispute.created' => 'needs_response', 'charge.dispute.updated' => 'under_review'] as $type => $status) {
        $disputes = [[...$case, 'status' => $status]];
        replayNativePlatformEvent($this, $type, $disputes[0]);
        expect($order->fresh()->review_required)->toBeTrue()->and($balance())->toBe($held)
            ->and($order->fresh()->fulfillment_details['stripe_disputes']['cases'])->toBe(['du_native' => $status])
            ->and(fn () => $orders->assertSupplierReady($maker, true))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    }
    // Even a signed event can be stale. Re-read Stripe before releasing the hold.
    $disputes = [[...$case, 'status' => $outcome]];
    replayNativePlatformEvent($this, 'charge.dispute.closed', [...$case, 'status' => 'won']);
    expect($order->fresh()->review_required)->toBe($outcome === 'lost')
        ->and($balance())->toBe($outcome === 'won' ? $original : $held)
        ->and(LedgerEntry::where('kind', 'refund')->count())->toBe(0);
})->with(['won', 'lost']);

test('platform rollout rejects a misbound account, another environment and reused callback secrets', function () {
    nativeMarketFixture();
    $platform = app(\App\Services\Marketplace\MarketplaceStripePlatform::class);
    $config = ['enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_platform', 'live' => false];
    foreach ([
        ['account_id' => 'acct_platformfixture'], ['account_id' => 'acct_other'],
        ['secret' => 'sk_live_fixture'], ['live' => true], ['secret' => config('services.stripe.secret')],
        ['webhook_secret' => config('marketplace.stripe_webhook_secret')],
    ] as $bad) {
        config(['marketplace.stripe_platform' => [...$config, ...$bad]]);
        expect(app(MarketplaceNativeCheckout::class)->blockers())->toContain('Verify the dedicated marketplace account and payment callbacks.');
    }
    Http::assertNothingSent();
    config(['marketplace.stripe_platform' => $config]);
    Http::fake(['https://api.stripe.com/v1/account' => Http::response(['id' => 'acct_other', 'country' => 'US'])]);
    expect(fn () => $platform->client())->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertSentCount(1);
});

test('a mismatched initial Stripe session stays reserved without sending the guest to payment', function (string $mismatch) {
    $f = nativeMarketFixture();
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'live' => false,
    ]]);
    Http::fake(function ($r) use ($mismatch) {
        if ($r->method() === 'GET') {
            return Http::response(['id' => 'acct_marketsfixture', 'country' => 'US']);
        }
        $session = ['id' => 'cs_test_right', 'url' => 'https://checkout.stripe.com/g/pay/cs_test_right#example',
            'livemode' => false, 'currency' => 'usd', 'status' => 'open', 'metadata' => $r['metadata'], 'client_reference_id' => $r['client_reference_id']];
        data_set($session, $mismatch, match ($mismatch) {
            'livemode' => true,
            'url' => 'https://checkout.stripe.com/g/pay/cs_test_wrong',
            default => 'different',
        });

        return Http::response($session);
    });
    $base = 'https://marketsandmakers.test';
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->post($base.'/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertSessionHasErrors('checkout');
    expect(Checkout::sole()->status)->toBe('unknown')->and(Checkout::sole()->provider_session_ref)->toBeNull()
        ->and(StockReservation::whereNull('released_at')->count())->toBe(1)->and(Order::count())->toBe(0);
})->with(['livemode', 'url', 'client_reference_id', 'metadata.marketplace_nonce', 'metadata.marketplace_checkout']);

test('one guest purchase from two enrolled shops pays each fulfilled maker once from the collecting account', function () {
    $f = nativeMarketFixture();
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'promotion_bps' => 0]]);
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'automatic_payouts' => true, 'live' => false, 'initial_hold_days' => 14,
    ]]);
    $second = Maker::create(['name' => 'Tea Shop', 'slug' => 'tea-shop', 'story' => 'Loose leaf', 'city' => 'Easley', 'status' => 'approved']);
    $owner = Identity::create(['email' => 'tea@example.test', 'active' => true]);
    Membership::create(['maker_id' => $second->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $other = $f['listing']->replicate()->fill(['maker_id' => $second->id, 'title' => 'Black tea', 'price_cents' => 3000, 'slug' => 'black-tea']);
    $other->save();
    RateAcceptance::create(['maker_id' => $second->id, 'identity_id' => $owner->id, 'rate_id' => $f['rate']->id]);
    app(MarketplaceCatalog::class)->allocate($other, 2, 'eb:shipping:'.$second->id, (string) Str::uuid(), null, $owner);
    $recipients = $transfers = [];
    $sessions = 0;
    Http::fake(function ($r) use (&$recipients, &$sessions, &$transfers, $other, $f) {
        expect($r->header('Authorization'))->toBe(['Bearer sk_test_marketfixture']);
        $path = parse_url($r->url(), PHP_URL_PATH);
        if ($path === '/v1/balance_settings') {
            expect($r->header('Stripe-Account')[0])->toBeIn(array_keys($recipients));

            return Http::response(['object' => 'balance_settings', 'payouts' => ['status' => 'enabled', 'schedule' => ['interval' => 'daily']]]);
        }
        expect($r->hasHeader('Stripe-Account'))->toBeFalse();
        if ($path === '/v2/core/accounts') {
            expect($r->header('Stripe-Version'))->toBe(['2026-10-28.endive']);
            $id = 'acct_shop'.$r['metadata']['marketplace_maker_id'];

            return Http::response($recipients[$id] = [
                'id' => $id, 'object' => 'v2.core.account', 'livemode' => false, 'dashboard' => 'express', 'identity' => ['country' => 'us'],
                'applied_configurations' => ['recipient'], 'requirements' => ['entries' => []], 'metadata' => $r['metadata'],
                'defaults' => ['currency' => 'usd', 'responsibilities' => [...$r['defaults']['responsibilities'], 'requirements_collector' => 'stripe']],
                'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => ['payouts' => ['status' => 'active'], 'stripe_transfers' => ['status' => 'active']]]]],
            ]);
        }
        if (str_starts_with($path, '/v2/core/accounts/')) {
            return Http::response($recipients[basename($path)]);
        }
        if ($path === '/v1/transfers') {
            expect($r->method())->toBe('POST');
            $transfers[] = [$r['destination'], (int) $r['amount']];

            return Http::response(['id' => 'tr_shop'.count($transfers), 'amount' => (int) $r['amount'], 'currency' => 'usd',
                'transfer_group' => $r['transfer_group'], 'destination' => $r['destination'], 'livemode' => false,
                'destination_payment' => 'py_shop'.count($transfers), 'amount_reversed' => 0, 'reversed' => false, 'created' => now()->timestamp]);
        }
        if ($path === '/v1/checkout/sessions') {
            $sessions++;
            expect($r['line_items'])->toHaveCount(2);

            return Http::response(['id' => 'cs_test_both', 'url' => 'https://checkout.stripe.com/g/pay/cs_test_both#example',
                'status' => 'open', 'livemode' => false, 'currency' => 'usd',
                'metadata' => $r['metadata'], 'client_reference_id' => $r['client_reference_id']]);
        }
        $checkout = Checkout::first();
        $item = fn ($listing) => ['id' => 'li_'.$listing->id, 'quantity' => 1, 'amount_total' => (int) ($listing->price_cents * 107 / 100),
            'price' => ['unit_amount' => $listing->price_cents, 'product' => ['metadata' => ['marketplace_listing_id' => (string) $listing->id]]]];

        return Http::response(match ($path) {
            '/v1/account' => ['id' => 'acct_marketsfixture', 'country' => 'US'],
            '/v1/balance' => ['livemode' => false, 'available' => [['currency' => 'usd', 'amount' => 9844]]],
            '/v1/refunds', '/v1/disputes' => ['has_more' => false, 'data' => []],
            '/v1/checkout/sessions/cs_test_both/line_items' => ['has_more' => false, 'data' => [$item($other), $item($f['listing'])]],
            '/v1/checkout/sessions/cs_test_both' => ['id' => 'cs_test_both', 'livemode' => false, 'currency' => 'usd',
                'status' => 'complete', 'payment_status' => 'paid', 'automatic_tax' => ['status' => 'complete'],
                'amount_subtotal' => 8000, 'amount_total' => 9844, 'total_details' => ['amount_tax' => 644, 'amount_shipping' => 1200],
                'shipping_cost' => ['amount_tax' => 84], 'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce']],
                'customer_details' => ['email' => 'buyer@example.test', 'name' => 'Buyer'],
                'collected_information' => ['shipping_details' => ['name' => 'Buyer', 'address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US']]],
                'payment_intent' => ['id' => 'pi_both', 'status' => 'succeeded', 'amount_received' => 9844, 'currency' => 'usd', 'latest_charge' => ['disputed' => false, 'balance_transaction' => ['fee' => 315]]]],
        });
    });
    foreach ([[$f['maker'], $f['identity'], $f['listing']], [$second, $owner, $other]] as [$maker, $identity, $listing]) {
        app(\App\Services\Marketplace\MakerStripeOnboarding::class)->open($maker, $identity, 'start', 'https://marketsandmakers.test/{action}');
        $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $listing->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    }
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])
        ->assertRedirect('https://checkout.stripe.com/g/pay/cs_test_both#example');
    $native = app(MarketplaceNativeCheckout::class);
    $order = $native->reconcile(Checkout::sole());
    expect($sessions)->toBe(1)->and($order->total_cents)->toBe(9844)->and($order->lines)->toHaveCount(2);
    $first = $order->lines->sole('maker_id', $f['maker']->id);
    $last = $order->lines->sole('maker_id', $second->id);
    expect($first->makerTotalCents())->toBe(4335)->and($last->makerTotalCents())->toBe(2600);
    $native->fulfill($first, 'shipped', ['tracking_number' => 'TESTFIRST'], (string) Str::uuid());
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect($transfers)->toBeEmpty();
    $this->travel(15)->days();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect($transfers)->toBe([['acct_shop'.$first->maker_id, $first->makerTotalCents() + 600]]);
    $native->fulfill($last, 'shipped', ['tracking_number' => 'TESTLAST'], (string) Str::uuid());
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    $this->artisan('marketplace:settle-makers')->assertSuccessful();
    expect($transfers)->toBe([['acct_shop'.$first->maker_id, $first->makerTotalCents() + 600], ['acct_shop'.$last->maker_id, $last->makerTotalCents() + 600]])
        ->and(Order::count())->toBe(1)->and(LedgerEntry::whereNull('statement_id')->count())->toBe(0);
});

function nativeWalletFixture(): array
{
    $f = nativeMarketFixture();
    $connection = \App\Models\Marketplace\Connection::create(['uuid' => (string) Str::uuid(), 'shop_domain' => 'markets-wallet.myshopify.com', 'shop_gid' => 'gid://shopify/Shop/12345', 'publication_gid' => 'wallet', 'created_by' => 1, 'test_mode' => true, 'verified_at' => now(), 'credentials' => ['wallet' => true, 'client_id' => (string) Str::uuid(), 'admin_token' => 'wallet_admin_fixture', 'storefront_token' => 'wallet_storefront_fixture', 'webhook_secret' => 'wallet_signing_fixture']]);
    $f['store']->update(['settings' => ['wallet_connection_id' => $connection->id, 'wallet_origin_verified' => true]]);
    config(['marketplace.shop_pay_enabled' => true]);

    return [...$f, 'connection' => $connection];
}
function nativeWalletBegin($test, array $f): Checkout
{
    $test->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect();
    $test->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid(), 'payment_method' => 'shop_pay'])->assertRedirect();

    return Checkout::firstOrFail();
}
function nativeWalletContact(): array
{
    return ['address1' => '100 Example Street', 'city' => 'Easley', 'provinceCode' => 'SC', 'postalCode' => '29640', 'countryCode' => 'US', 'firstName' => 'Fictional', 'lastName' => 'Buyer'];
}
function nativeWalletProvider(Checkout $checkout): array
{
    return ['id' => 'gid://shopify/Order/800', 'name' => 'MM-WALLET', 'sourceIdentifier' => $checkout->uuid, 'currencyCode' => 'USD', 'test' => true, 'displayFinancialStatus' => 'PAID', 'taxesIncluded' => false, 'email' => 'buyer@wallet.example.test', 'shippingAddress' => ['name' => 'Fictional Buyer', 'address1' => '100 Example Street', 'city' => 'Easley', 'provinceCode' => 'SC', 'zip' => '29640', 'countryCodeV2' => 'US'], 'totalPriceSet' => ['shopMoney' => ['amount' => '54.57', 'currencyCode' => 'USD']], 'totalTaxSet' => ['shopMoney' => ['amount' => '3.57']], 'shippingLines' => ['nodes' => [['discountedPriceSet' => ['shopMoney' => ['amount' => '6.00']]]], 'pageInfo' => ['hasNextPage' => false]], 'transactions' => [['status' => 'SUCCESS', 'kind' => 'SALE', 'amountSet' => ['shopMoney' => ['amount' => '54.57']]]], 'lineItems' => ['nodes' => [['id' => 'gid://shopify/LineItem/801', 'sku' => 'MM-'.$checkout->snapshot['lines'][0]['listing_id'], 'quantity' => 1, 'originalUnitPriceSet' => ['shopMoney' => ['amount' => '50.00']], 'discountedTotalSet' => ['shopMoney' => ['amount' => '45.00']]]], 'pageInfo' => ['hasNextPage' => false]], 'fulfillmentOrders' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]], 'fulfillments' => [], 'refunds' => []];
}
function nativeWalletFake(?array &$provider = null, bool $unknownSubmit = false): void
{
    Http::fake(function ($r) use (&$provider, $unknownSubmit) {
        $checkout = Checkout::firstOrFail();
        if (str_contains($r->url(), 'api.stripe.com')) {
            expect($r->header('Stripe-Account'))->toBe(['acct_marketsfixture']);
            if (str_ends_with($r->url(), '/tax/calculations')) {
                return Http::response(['id' => 'taxcalc_walletfixture', 'amount_total' => 5457, 'tax_amount_inclusive' => 0, 'tax_amount_exclusive' => 357, 'expires_at' => now()->addHour()->timestamp]);
            }
            if (str_contains($r->url(), '/tax/transactions/')) {
                return Http::response(['id' => str_ends_with($r->url(), 'create_reversal') ? 'tax_refund_fixture' : 'tax_sale_fixture']);
            }
        }
        expect(parse_url($r->url(), PHP_URL_HOST))->toBe('markets-wallet.myshopify.com');
        if (str_contains($r['query'], 'MarketplaceWalletSession')) {
            expect($r->header('X-Shopify-Storefront-Access-Token'))->toBe(['wallet_storefront_fixture']);
            expect($r['variables'])->toBe(['source' => $checkout->uuid])
                ->and($r['query'])->toContain('shopPayPaymentRequestSessionCreate(sourceIdentifier: $source)')->not->toContain('paymentRequest');

            return Http::response(['data' => ['shopPayPaymentRequestSessionCreate' => ['shopPayPaymentRequestSession' => ['token' => 'wallet_session_fixture', 'sourceIdentifier' => $checkout->uuid, 'checkoutUrl' => 'https://shop.app/checkout/12345/walletfixture'], 'userErrors' => []]]]);
        }
        if (str_contains($r['query'], 'MarketplaceWalletSubmit')) {
            expect($r['variables']['input']['total']['amount'])->toBe('54.57')->and($r['variables']['input']['lineItems'][0]['finalItemPrice']['amount'])->toBe('45.00');
            if ($unknownSubmit) {
                throw new \Illuminate\Http\Client\ConnectionException('Fictional network uncertainty');
            }

            return Http::response(['data' => ['shopPayPaymentRequestSessionSubmit' => ['paymentRequestReceipt' => ['token' => 'receipt_fixture', 'processingStatusType' => 'PROCESSING'], 'userErrors' => []]]]);
        }
        if (str_contains($r['query'], 'MarketplaceWalletReceipts')) {
            return Http::response(['data' => ['shopPayPaymentRequestReceipts' => ['nodes' => [['token' => 'receipt_fixture', 'sourceIdentifier' => $checkout->uuid, 'processingStatus' => ['state' => 'COMPLETED'], 'order' => ['id' => 'gid://shopify/Order/800']]], 'pageInfo' => ['hasNextPage' => false]]]]);
        }
        if (str_contains($r['query'], 'query MarketplaceOrder')) {
            return Http::response(['data' => ['order' => $provider ?? nativeWalletProvider($checkout)]]);
        }
        throw new RuntimeException('Unexpected Wallet fixture request');
    });
}

test('Shop Pay is merchant gated uses server priced tax quotes and protects the shopper session', function (): void {
    $f = nativeWalletFixture();
    nativeWalletFake();
    $checkout = nativeWalletBegin($this, $f);
    $endpoint = 'https://marketsandmakers.test/checkout/'.$checkout->uuid.'/shop-pay';
    $this->get($endpoint)->assertOk()->assertSee('Shop Pay')->assertSee('"testMode":true', false)->assertDontSee('wallet_admin_fixture')->assertDontSee('wallet_storefront_fixture');
    $session = $this->postJson($endpoint, ['event' => 'session'])->assertOk()->assertJsonPath('sourceIdentifier', $checkout->uuid);
    $this->postJson($endpoint, ['event' => 'session'])->assertOk()->assertExactJson($session->json());
    Http::assertSentCount(1);
    $this->postJson($endpoint, ['event' => 'quote', 'contact' => nativeWalletContact(), 'total' => '0.01'])->assertOk()->assertJsonPath('payment_request.total.amount', '54.57');
    $hash = $checkout->fresh()->provider_cart['quote']['hash'];
    $this->postJson($endpoint, ['event' => 'submit', 'payment_method_token' => 'one_use_method_fixture', 'quote_hash' => str_repeat('x', 64), 'request_uuid' => (string) Str::uuid()])->assertConflict();
    $this->postJson($endpoint, ['event' => 'submit', 'payment_method_token' => 'one_use_method_fixture', 'quote_hash' => $hash, 'request_uuid' => (string) Str::uuid(), 'total' => '0.01'])->assertOk();
    expect($checkout->fresh()->status)->toBe('wallet_submitted')->and(Order::count())->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    $this->post($endpoint.'/cancel')->assertConflict();
    $checkout->update(['session_hash' => hash('sha256', 'another shopper')]);
    $this->get($endpoint)->assertNotFound();
    config(['marketplace.shop_pay_enabled' => false]);
    expect(app(\App\Services\Marketplace\MarketplaceWallet::class)->ready())->toBeFalse();
});

test('card pilot retires an open Shop Pay form without sending or trapping the reservation', function (): void {
    $f = nativeWalletFixture();
    nativeWalletFake();
    $checkout = nativeWalletBegin($this, $f);
    $url = 'https://marketsandmakers.test/checkout/'.$checkout->uuid.'/shop-pay';
    $this->postJson($url, ['event' => 'session'])->assertOk();
    $this->postJson($url, ['event' => 'quote', 'contact' => nativeWalletContact()])->assertOk();
    $hash = $checkout->fresh()->provider_cart['quote']['hash'];
    config(['marketplace.stripe_platform.pilot_buyer_ids' => '42']);
    // A fully open card pilot must block this even when all other launch checks pass.
    $this->partialMock(MarketplaceNativeCheckout::class, fn ($mock) => $mock->shouldReceive('blockers')->andReturn([]));

    $this->get($url)->assertOk()->assertSee('Return to bag')->assertDontSee('marketplace-wallet-config')->assertDontSee('shop-pay-payment-request.js');
    $this->postJson($url, ['event' => 'submit', 'payment_method_token' => 'one_use_method_fixture', 'quote_hash' => $hash, 'request_uuid' => (string) Str::uuid()])->assertStatus(423);
    $this->postJson($url, ['event' => 'session'])->assertConflict();
    $this->postJson($url, ['event' => 'quote', 'contact' => nativeWalletContact()])->assertStatus(423);
    Http::assertSentCount(2);
    expect($checkout->fresh()->status)->toBe('wallet_session')->and(Order::count())->toBe(0);
    $this->post($url.'/cancel')->assertRedirect('/cart');
    $this->post($url.'/cancel')->assertConflict();
    expect((int) InventoryLevel::sum('quantity'))->toBe(5);
});

test('ambiguous Wallet submission remains durable and cannot charge or restore stock twice', function (): void {
    $f = nativeWalletFixture();
    nativeWalletFake(unknownSubmit: true);
    $checkout = nativeWalletBegin($this, $f);
    $wallet = app(\App\Services\Marketplace\MarketplaceWallet::class);
    $wallet->session($checkout);
    $checkout->refresh();
    $quote = $wallet->quote($checkout, nativeWalletContact());
    $uuid = (string) Str::uuid();
    expect(fn () => $wallet->submit($checkout->fresh(), 'one_use_method_fixture', $quote['quote_hash'], $uuid))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($checkout->fresh()->status)->toBe('wallet_unknown')->and(\App\Models\Marketplace\Operation::where('uuid', $uuid)->value('status'))->toBe('unknown');
    expect(fn () => $wallet->submit($checkout->fresh(), 'one_use_method_fixture', $quote['quote_hash'], $uuid))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $wallet->cancel($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertSentCount(2);
    expect((string) InventoryLevel::sum('quantity'))->toBe('4')->and(Order::count())->toBe(0);
});

test('canonical Wallet receipts settle native stock once and post tax before supplier earnings', function (): void {
    $f = nativeWalletFixture();
    nativeWalletFake();
    $checkout = nativeWalletBegin($this, $f);
    $wallet = app(\App\Services\Marketplace\MarketplaceWallet::class);
    $wallet->session($checkout);
    $checkout->refresh();
    $quote = $wallet->quote($checkout, nativeWalletContact());
    $wallet->submit($checkout->fresh(), 'one_use_method_fixture', $quote['quote_hash'], (string) Str::uuid());
    config(['marketplace.checkout_enabled' => false, 'marketplace.shop_pay_enabled' => false, 'marketplace.stripe_platform.live' => true]);
    $order = $wallet->reconcile($checkout->fresh());
    $wallet->reconcile($checkout->fresh());
    expect(Order::count())->toBe(1)->and($order->provider)->toBe('shop_pay')->and($order->review_required)->toBeFalse()->and($order->discount_cents)->toBe(500)->and($order->lines()->first()->maker_unit_cents)->toBe(4325)->and(StockReservation::first()->committed_at)->not->toBeNull()->and((string) InventoryLevel::sum('quantity'))->toBe('4')->and(\App\Models\Marketplace\Operation::where('kind', 'wallet_tax_sale')->count())->toBe(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'create_from_calculation') && $r['calculation'] === 'taxcalc_walletfixture');
});

test('Wallet merchant order or quote mismatches cannot create paid orders', function (): void {
    $f = nativeWalletFixture();
    $provider = null;
    nativeWalletFake($provider);
    $checkout = nativeWalletBegin($this, $f);
    $wallet = app(\App\Services\Marketplace\MarketplaceWallet::class);
    $wallet->session($checkout);
    $quote = $wallet->quote($checkout->fresh(), nativeWalletContact());
    $wallet->submit($checkout->fresh(), 'one_use_method_fixture', $quote['quote_hash'], (string) Str::uuid());
    $provider = nativeWalletProvider($checkout);
    $provider['sourceIdentifier'] = (string) Str::uuid();
    expect(fn () => $wallet->reconcile($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $provider = nativeWalletProvider($checkout);
    $provider['totalPriceSet']['shopMoney']['amount'] = '54.58';
    expect(fn () => $wallet->reconcile($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $provider = nativeWalletProvider($checkout);
    $provider['lineItems']['nodes'][0]['sku'] = 'MM-999';
    expect(fn () => $wallet->reconcile($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Order::count())->toBe(0)->and(StockReservation::first()->committed_at)->toBeNull();
});

test('unsubmitted Wallet cancellation safely restores allocated availability only once', function (): void {
    $f = nativeWalletFixture();
    $checkout = nativeWalletBegin($this, $f);
    $wallet = app(\App\Services\Marketplace\MarketplaceWallet::class);
    $wallet->cancel($checkout);
    expect((string) InventoryLevel::sum('quantity'))->toBe('5')->and($checkout->fresh()->status)->toBe('cancelled');
    expect(fn () => $wallet->cancel($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
});

test('native pickup freezes the physical tax location and holds late payment after market changes', function (): void {
    $f = nativeMarketFixture();
    $address = ['line1' => '100 Example Market Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'];
    $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'Market pickup', 'address' => '100 Example Market Street, Easley, SC', 'instructions' => 'Saturday 9–1 at the collection tent.', 'tax_address' => $address, 'shopify_location_gid' => 'eb:pickup:fixture', 'active' => true]);
    $f['listing']->update(['shipping' => false, 'pickup_location_ids' => [$pickup->id]]);
    app(MarketplaceCatalog::class)->allocate($f['listing']->fresh(), 2, 'eb:pickup:'.$pickup->id, (string) Str::uuid(), null, $f['identity']);
    nativeMarketFake($f);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'pickup:'.$pickup->id])->assertRedirect();
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'pickup:'.$pickup->id, 'uuid' => (string) Str::uuid()])->assertRedirect();
    $checkout = Checkout::firstOrFail();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/customers') && \Illuminate\Support\Arr::sortRecursive($r['shipping']['address']) === \Illuminate\Support\Arr::sortRecursive($address));
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['customer'] === 'cus_pickupfixture' && ! isset($r['shipping_address_collection']) && ! isset($r['customer_update']));
    $pickup->update(['active' => false]);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($order->review_required)->toBeTrue()->and($order->pickupDetails()['instructions'])->toBe('Saturday 9–1 at the collection tent.')->and($checkout->fresh()->status)->toBe('paid');
});

test('free shipping requires approved marketplace funding and snapshots maker shipping credits', function (): void {
    $f = nativeMarketFixture();
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'free_shipping_promotion' => true]]);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping']);
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertStatus(422);
    expect(Checkout::count())->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('5');
    $settings->update(['readiness' => [...$settings->readiness, 'free_shipping_credit_per_maker_cents' => 600, 'free_shipping_approved_by' => 1, 'promotion_subsidy_limit_cents' => 755]]);
    nativeMarketFake($f);
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertRedirect();
    $checkout = Checkout::firstOrFail();
    expect($checkout->snapshot['shipping_cents'])->toBe(0)->and($checkout->snapshot['shipping_subsidy_cents'])->toBe(600);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($order->shipping_cents)->toBe(0)->and($order->shipping_subsidy_cents)->toBe(600)->and($order->lines()->first()->shipping_credit_cents)->toBe(600);
});

test('signed Wallet callbacks work with checkout off and refunded supplier and tax entries are idempotent', function (): void {
    $f = nativeWalletFixture();
    $provider = null;
    nativeWalletFake($provider);
    $checkout = nativeWalletBegin($this, $f);
    $wallet = app(\App\Services\Marketplace\MarketplaceWallet::class);
    $wallet->session($checkout);
    $quote = $wallet->quote($checkout->fresh(), nativeWalletContact());
    $wallet->submit($checkout->fresh(), 'one_use_method_fixture', $quote['quote_hash'], (string) Str::uuid());
    config(['marketplace.checkout_enabled' => false, 'marketplace.shop_pay_enabled' => false]);
    $raw = json_encode(['id' => '800']);
    $event = (string) Str::uuid();
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $f['connection']->shop_domain, 'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, 'wallet_signing_fixture', true)), 'HTTP_X_SHOPIFY_WEBHOOK_ID' => $event, 'HTTP_X_SHOPIFY_TOPIC' => 'orders/create'];
    $endpoint = 'https://app.theeverbranch.test/webhooks/marketplace/shopify/'.$f['connection']->uuid;
    $this->call('POST', $endpoint, [], [], [], $headers, $raw)->assertOk();
    $this->call('POST', $endpoint, [], [], [], $headers, $raw)->assertOk();
    expect(Order::count())->toBe(1)->and($f['store']->fresh()->settings['wallet_test_shop_gid'])->toBe($f['connection']->shop_gid);
    $provider = nativeWalletProvider($checkout);
    $provider['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
    $provider['refunds'] = [['id' => 'gid://shopify/Refund/850', 'totalRefundedSet' => ['shopMoney' => ['amount' => '48.15']], 'refundLineItems' => ['nodes' => [['quantity' => 1, 'lineItem' => ['id' => 'gid://shopify/LineItem/801']]], 'pageInfo' => ['hasNextPage' => false]], 'refundShippingLines' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]], 'transactions' => ['nodes' => [['kind' => 'REFUND', 'status' => 'SUCCESS', 'amountSet' => ['shopMoney' => ['amount' => '48.15']]]], 'pageInfo' => ['hasNextPage' => false]]]];
    $wallet->reconcile($checkout->fresh());
    $wallet->reconcile($checkout->fresh());
    expect(Order::first()->lines()->first()->refunded_quantity)->toBe(1)->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4325')->and(\App\Models\Marketplace\Operation::where('kind', 'wallet_tax_refund')->count())->toBe(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'create_reversal') && $r['flat_amount'] === -4815);
});

test('merchant preparation grants an audited internal module usable in existing workspace modes', function (): void {
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->artisan('marketplace:prepare-store', ['--owner' => $owner->id])->assertSuccessful();
    $this->artisan('marketplace:prepare-store', ['--owner' => $owner->id])->assertSuccessful();
    $store = Store::firstOrFail();
    expect(Store::count())->toBe(1)->and(app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->canAccess($store->tenant_id, 'markets_and_makers'))->toBeTrue()->and(\App\Models\LandlordOperatorAction::where('action_type', 'marketplace.module_granted')->count())->toBe(1);
    $stranger = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    expect(fn () => $this->artisan('marketplace:prepare-store', ['--owner' => $stranger->id])->run())->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('split refunds return every original tax cent and reject stale shipping allocations', function (): void {
    $f = nativeMarketFixture();
    nativeMarketFake($f);
    $checkout = nativeMarketBegin($this, $f);
    $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $line = $order->lines()->first();
    $line->update(['quantity' => 3]);
    $checkout->refresh();
    $cart = $checkout->provider_cart;
    $cart['settled_lines'][$line->listing_id]['amount_total'] = 15001;
    $cart['shipping_tax_cents'] = 43;
    $checkout->update(['provider_cart' => $cart]);
    // Canonical reads are covered above. This exercises the original paid snapshot's cumulative allocation.
    $service = Mockery::mock(MarketplaceNativeCheckout::class)->makePartial();
    $service->shouldReceive('reconcile')->andReturn($order);
    $amounts = [];
    for ($i = 0; $i < 3; $i++) {
        $line->update(['refunded_quantity' => $i]);
        $order->update(['shipping_refunds' => $i ? ['previous' => ['amount_cents' => $i * 200]] : []]);
        $amounts[] = $service->refundPreview($line->fresh(), 1, 200)['amount_cents'];
    }
    expect(array_sum($amounts))->toBe(15644)->and($amounts)->toBe([5214, 5214, 5216]);
});

function nativePayPalFixture(): array
{
    $f = nativeMarketFixture();
    config(['marketplace.paypal_enabled' => true, 'marketplace.paypal_webhook_id' => 'WEBHOOKFIXTURE01', 'marketplace.paypal_webhook_verified' => true, 'tenant_payments.setup_enabled' => true, 'tenant_payments.tenant_slugs' => ['markets-and-makers'], 'tenant_payments.paypal.enabled' => true, 'tenant_payments.paypal.environment' => 'sandbox', 'tenant_payments.paypal.client_id' => 'paypal_client_fixture', 'tenant_payments.paypal.client_secret' => 'paypal_secret_fixture', 'tenant_payments.paypal.partner_id' => 'PARTNERFIXTURE01', 'tenant_payments.paypal.bn_code' => 'BN_FIXTURE']);
    \App\Models\TenantModuleEntitlement::create(['tenant_id' => $f['tenant']->id, 'module_key' => 'markets_and_makers', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included']);
    $connection = \App\Models\IntegrationConnection::create(['tenant_id' => $f['tenant']->id, 'provider' => 'tenant_paypal', 'external_account_id' => hash('sha256', 'sandbox|paypal_client_fixture|PARTNERFIXTURE01'), 'status' => 'connected', 'external_account_secret' => json_encode(['merchant_id' => 'MERCHANTFIXTURE01', 'tracking_id' => 'tracking_fixture']), 'last_synced_at' => now(), 'metadata' => ['purpose' => 'payment_processing', 'environment' => 'sandbox', 'permissions_verified' => true, 'payments_receivable' => true, 'email_confirmed' => true]]);

    return [...$f, 'paypal_connection' => $connection];
}
function nativePayPalFake(array &$state): void
{
    $state += ['creates' => 0, 'captures' => 0, 'refund_calls' => 0, 'refunds' => [], 'provider' => null, 'mode' => 'normal', 'verified' => true];
    Http::fake(function ($r) use (&$state) {
        $checkout = Checkout::first();
        if (str_contains($r->url(), 'api.stripe.com')) {
            expect($r->header('Stripe-Account'))->toBe(['acct_marketsfixture']);
            if (str_ends_with($r->url(), '/tax/calculations')) {
                $lines = array_map(fn ($l) => ['reference' => 'MM-'.$l['listing_id'], 'amount' => $l['net_unit_cents'] * $l['quantity'], 'quantity' => $l['quantity'], 'amount_tax' => intdiv($l['net_unit_cents'] * $l['quantity'] * 7 + 50, 100)], $checkout->snapshot['lines']);
                $shippingTax = intdiv($checkout->snapshot['shipping_cents'] * 7 + 50, 100);
                $tax = collect($lines)->sum('amount_tax') + $shippingTax;
                $total = collect($lines)->sum('amount') + $checkout->snapshot['shipping_cents'] + $tax;

                return Http::response(['id' => 'taxcalc_paypalfixture', 'amount_total' => $total, 'tax_amount_exclusive' => $tax, 'tax_amount_inclusive' => 0, 'expires_at' => now()->addHour()->timestamp, 'line_items' => ['has_more' => false, 'data' => $lines], 'shipping_cost' => ['amount_tax' => $shippingTax]]);
            }
            if ($state['mode'] === 'tax_failure' && str_contains($r->url(), '/tax/transactions/')) {
                return Http::response(['error' => ['message' => 'Fictional tax posting failure']], 500);
            }
            if (str_contains($r->url(), '/tax/transactions/')) {
                return Http::response(['id' => str_ends_with($r->url(), 'create_reversal') ? 'tax_paypalreversal' : 'tax_paypalsale']);
            }
        }
        expect(parse_url($r->url(), PHP_URL_HOST))->toBe('api-m.sandbox.paypal.com');
        if (str_ends_with($r->url(), '/v1/oauth2/token')) {
            return Http::response(['access_token' => 'paypal_oauth_fixture']);
        }
        if (str_contains($r->url(), '/merchant-integrations')) {
            return Http::response(['merchant_id' => 'MERCHANTFIXTURE01', 'tracking_id' => 'tracking_fixture', 'payments_receivable' => true, 'primary_email_confirmed' => true, 'oauth_integrations' => [['oauth_third_party' => [['partner_client_id' => 'paypal_client_fixture', 'scopes' => ['https://uri.paypal.com/services/payments/payment/authcapture', 'https://uri.paypal.com/services/payments/refund']]]]]]);
        }
        if (str_contains($r->url(), 'verify-webhook-signature')) {
            return Http::response(['verification_status' => $state['verified'] ? 'SUCCESS' : 'FAILURE']);
        }
        $jwt = $r->header('PayPal-Auth-Assertion')[0] ?? '';
        $parts = explode('.', $jwt);
        expect(json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true)['payer_id'] ?? null)->toBe('MERCHANTFIXTURE01');
        if ($r->method() === 'POST' && str_ends_with($r->url(), '/v2/checkout/orders')) {
            $state['creates']++;
            $state['provider'] = ['id' => 'ORDERFIXTURE01', 'status' => 'CREATED', 'intent' => 'CAPTURE', 'purchase_units' => $r['purchase_units'], 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDERFIXTURE01']]];

            return Http::response($state['provider']);
        }
        if ($r->method() === 'POST' && str_ends_with($r->url(), '/capture')) {
            $state['captures']++;
            $state['provider']['status'] = 'COMPLETED';
            $state['provider']['purchase_units'][0]['payments']['captures'] = [['id' => 'CAPTUREFIXTURE01', 'status' => $state['mode'] === 'pending' ? 'PENDING' : ($state['mode'] === 'declined' ? 'DECLINED' : 'COMPLETED'), 'final_capture' => true, 'amount' => ['currency_code' => 'USD', 'value' => \App\Services\Marketplace\MarketplaceShopify::decimal($checkout->provider_cart['tax_quote']['total_cents'])], 'seller_receivable_breakdown' => ['paypal_fee' => ['currency_code' => 'USD', 'value' => '1.90']]]];
            if ($state['mode'] === 'capture_lost') {
                throw new \Illuminate\Http\Client\ConnectionException('Fictional lost capture response');
            }

            return Http::response($state['provider']);
        }
        if ($r->method() === 'GET' && str_ends_with($r->url(), '/v2/checkout/orders/ORDERFIXTURE01')) {
            return Http::response($state['provider']);
        }
        if ($r->method() === 'POST' && str_ends_with($r->url(), '/refund')) {
            $state['refund_calls']++;
            $id = 'REFUNDFIXTURE'.str_pad((string) $state['refund_calls'], 2, '0', STR_PAD_LEFT);
            $data = ['id' => $id, 'status' => 'COMPLETED', 'amount' => $r['amount'], 'invoice_id' => $r['invoice_id'], 'links' => [['rel' => 'up', 'href' => 'https://api-m.sandbox.paypal.com/v2/payments/captures/CAPTUREFIXTURE01']]];
            $state['refunds'][$id] = $data;
            $state['provider']['purchase_units'][0]['payments']['refunds'][] = ['id' => $id];
            $state['provider']['purchase_units'][0]['payments']['captures'][0]['status'] = 'PARTIALLY_REFUNDED';
            if ($state['mode'] === 'refund_lost') {
                throw new \Illuminate\Http\Client\ConnectionException('Fictional lost refund response');
            }

            return Http::response($data);
        }
        if ($r->method() === 'GET' && str_contains($r->url(), '/v2/payments/refunds/')) {
            return Http::response($state['refunds'][basename(parse_url($r->url(), PHP_URL_PATH))]);
        }
        throw new RuntimeException('Unexpected PayPal fixture request');
    });
}
function nativePayPalBegin($test, array $f): Checkout
{
    $test->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect();
    $test->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid(), 'payment_method' => 'paypal'])->assertRedirect();

    return Checkout::firstOrFail();
}
function nativePayPalCreate($test, Checkout $checkout): void
{
    $test->post('https://marketsandmakers.test/checkout/'.$checkout->uuid.'/paypal', ['action' => 'create', 'name' => 'Fictional Buyer', 'email' => 'buyer@paypal.example.test', 'address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'], 'total' => '0.01'])->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDERFIXTURE01');
}
test('native PayPal is unavailable without its independent merchant gates and buyer returns never mark paid', function (): void {
    $f = nativePayPalFixture();
    config(['marketplace.paypal_enabled' => false]);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping']);
    $this->get('https://marketsandmakers.test/cart')->assertOk()->assertDontSee('Continue with PayPal');
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid(), 'payment_method' => 'paypal'])->assertStatus(423);
    expect(Checkout::count())->toBe(0);
    Http::assertNothingSent();
    $this->withSession(['marketplace_cart' => []]);
    config(['marketplace.paypal_enabled' => true]);
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $this->get('https://marketsandmakers.test/checkout/'.$checkout->uuid.'/paypal?token=OTHERORDER01&success=1')->assertOk();
    expect(Order::count())->toBe(0)->and($state['captures'])->toBe(0)->and($state['creates'])->toBe(1);
    $checkout->update(['session_hash' => hash('sha256', 'different browser')]);
    $this->get('https://marketsandmakers.test/checkout/'.$checkout->uuid.'/paypal')->assertNotFound();
});
test('card pilot retires an older PayPal approval before capture and allows cancellation', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $state['provider']['status'] = 'APPROVED';
    $url = 'https://marketsandmakers.test/checkout/'.$checkout->uuid.'/paypal';
    $requests = Http::recorded()->count();
    config(['marketplace.stripe_platform.pilot_maker_listings' => '1:2']);
    $this->partialMock(MarketplaceNativeCheckout::class, fn ($mock) => $mock->shouldReceive('blockers')->andReturn([]));

    $this->get($url)->assertOk()->assertSee('Return to bag')->assertDontSee('value="capture"', false);
    $this->post($url, ['action' => 'capture'])->assertStatus(423);
    Http::assertSentCount($requests);
    expect($checkout->fresh()->status)->toBe('paypal_approval')->and(Order::count())->toBe(0);
    $this->post($url, ['action' => 'cancel'])->assertRedirect('/cart');
    $this->post($url, ['action' => 'cancel'])->assertConflict();
    expect((int) InventoryLevel::sum('quantity'))->toBe(5);
});

test('PayPal approval captures only server-priced merchant orders and preserves original supplier earnings', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    expect($state['provider']['purchase_units'][0]['amount']['value'])->toBe('54.57')->and($state['provider']['purchase_units'][0]['items'][0]['unit_amount']['value'])->toBe('45.00');
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    $order = $service->capture($checkout);
    $service->capture($checkout->fresh());
    expect($state['captures'])->toBe(1)->and(Order::count())->toBe(1)->and($order->provider)->toBe('paypal')->and($order->review_required)->toBeFalse()->and($order->processing_cost_cents)->toBe(190)->and($order->lines()->first()->maker_unit_cents)->toBe(4325)->and((string) InventoryLevel::sum('quantity'))->toBe('4')->and(StockReservation::first()->committed_at)->not->toBeNull();
});
test('PayPal merchant delivery or price changes fail before capture', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $original = $state['provider'];
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    $state['provider']['purchase_units'][0]['payee']['merchant_id'] = 'FOREIGNMERCHANT';
    expect(fn () => $service->capture($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $state['provider'] = $original;
    $state['provider']['purchase_units'][0]['shipping']['address']['postal_code'] = '10001';
    expect(fn () => $service->capture($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $state['provider'] = $original;
    $state['provider']['purchase_units'][0]['amount']['value'] = '0.01';
    expect(fn () => $service->capture($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($state['captures'])->toBe(0)->and(Order::count())->toBe(0);
});
test('an uncertain PayPal capture cannot be replaced or cancelled and canonical recovery settles once', function (): void {
    $f = nativePayPalFixture();
    $state = ['mode' => 'capture_lost'];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    expect(fn () => $service->capture($checkout))->toThrow(\Illuminate\Http\Client\ConnectionException::class);
    expect($checkout->fresh()->status)->toBe('paypal_capture_unknown')->and(Order::count())->toBe(0);
    expect(fn () => $service->cancel($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    config(['marketplace.paypal_enabled' => false, 'marketplace.checkout_enabled' => false, 'marketplace.stripe_platform.live' => true]);
    $service->reconcile($checkout->fresh());
    $service->reconcile($checkout->fresh());
    expect($state['captures'])->toBe(1)->and(Order::count())->toBe(1)->and(StockReservation::first()->committed_at)->not->toBeNull();
});
test('original PayPal refunds reconcile lost responses with tax and supplier reversals without replay', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    $order = $service->capture($checkout);
    $line = $order->lines()->first();
    $uuid = (string) Str::uuid();
    $state['mode'] = 'refund_lost';
    expect(app(MarketplaceNativeCheckout::class)->refundPreview($line, 1, 600)['amount_cents'])->toBe(5457);
    expect(fn () => $service->refund($line, 1, 600, 5457, $uuid, 1))->toThrow(\Illuminate\Http\Client\ConnectionException::class);
    expect($order->fresh()->review_required)->toBeTrue()->and(\App\Models\Marketplace\Operation::where('uuid', $uuid)->value('status'))->toBe('unknown');
    $service->reconcile($checkout->fresh());
    $service->refund($line->fresh(), 1, 600, 5457, $uuid, 1);
    expect($state['refund_calls'])->toBe(1)->and($line->fresh()->refunded_quantity)->toBe(1)->and((string) LedgerEntry::where('kind', 'refund')->sum('amount_cents'))->toBe('-4325')->and($order->fresh()->shipping_refunds['REFUNDFIXTURE01']['amount_cents'])->toBe(600)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'create_reversal') && $r['flat_amount'] === -5457);
});
test('PayPal shipping only recovers an uncertain response and reverses only shipping and its tax once', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    $order = $service->capture($checkout->fresh());
    $line = $order->lines()->sole();
    $uuid = (string) Str::uuid();
    $state['mode'] = 'refund_lost';
    expect(fn () => $service->refund($line, 0, 600, 642, $uuid, 1))->toThrow(\Illuminate\Http\Client\ConnectionException::class);
    $service->refund($line->fresh(), 0, 600, 642, $uuid, 1);
    $service->reconcile($checkout->fresh());
    expect($state['refund_calls'])->toBe(1)->and($order->fresh()->review_required)->toBeFalse()
        ->and($order->fresh()->shipping_refunds['REFUNDFIXTURE01']['tax_cents'])->toBe(42)
        ->and($line->fresh()->refunded_quantity)->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('4')
        ->and(LedgerEntry::where('kind', 'refund')->count())->toBe(0)
        ->and(app(\App\Services\Marketplace\MarketplaceOrders::class)->providerWorkPending($order->fresh()))->toBeFalse();
    Http::assertSent(fn ($r) => str_contains($r->url(), 'create_reversal') && $r['flat_amount'] === -642);
});

test('PayPal verified callbacks deduplicate while collection is off and reject invalid verification', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    app(\App\Services\Marketplace\MarketplacePayPal::class)->capture($checkout);
    config(['marketplace.paypal_enabled' => false, 'marketplace.checkout_enabled' => false]);
    $data = ['id' => 'WH-PAYPALFIXTURE01', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAPTUREFIXTURE01', 'supplementary_data' => ['related_ids' => ['order_id' => 'ORDERFIXTURE01']]]];
    $headers = [];
    foreach (['AUTH-ALGO', 'CERT-URL', 'TRANSMISSION-ID', 'TRANSMISSION-SIG', 'TRANSMISSION-TIME'] as $key) {
        $headers['PAYPAL-'.$key] = 'fixture';
    }
    $state['verified'] = false;
    $this->withHeaders($headers)->postJson('https://app.theeverbranch.test/webhooks/marketplace/paypal', $data)->assertUnauthorized();
    $state['verified'] = true;
    $this->withHeaders($headers)->postJson('https://app.theeverbranch.test/webhooks/marketplace/paypal', $data)->assertOk();
    $this->withHeaders($headers)->postJson('https://app.theeverbranch.test/webhooks/marketplace/paypal', $data)->assertOk();
    expect(\App\Models\Marketplace\PaymentEvent::where('provider', 'paypal')->count())->toBe(1)->and(Order::count())->toBe(1)->and($f['store']->fresh()->settings['paypal_test_store_id'])->toBe($f['store']->id);
});
test('unsubmitted PayPal cancellation restores only marketplace allocations once', function (): void {
    $f = nativePayPalFixture();
    $checkout = nativePayPalBegin($this, $f);
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    $service->cancel($checkout);
    expect((string) InventoryLevel::sum('quantity'))->toBe('5');
    expect(fn () => $service->cancel($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
});

test('pending PayPal captures keep stock held and definitive declines release it once', function (): void {
    $f = nativePayPalFixture();
    $state = ['mode' => 'pending'];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    expect($service->capture($checkout))->toBeNull()->and(Order::count())->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    expect(fn () => $service->cancel($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $state['provider']['purchase_units'][0]['payments']['captures'][0]['status'] = 'DENIED';
    $service->reconcile($checkout->fresh());
    $service->reconcile($checkout->fresh());
    expect($checkout->fresh()->status)->toBe('paypal_declined')->and((string) InventoryLevel::sum('quantity'))->toBe('5')->and(Order::count())->toBe(0);
});
test('captured PayPal funds survive a tax posting failure with supplier earnings held', function (): void {
    $f = nativePayPalFixture();
    $state = ['mode' => 'tax_failure'];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $service = app(\App\Services\Marketplace\MarketplacePayPal::class);
    expect(fn () => $service->capture($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($checkout->fresh()->status)->toBe('paid')->and(Order::first()->review_required)->toBeTrue()->and(LedgerEntry::whereNotNull('eligible_at')->count())->toBe(0)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    expect(fn () => $service->reconcile($checkout->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($state['captures'])->toBe(1)->and(\App\Models\Marketplace\Operation::where('kind', 'paypal_tax_sale')->count())->toBe(1);
});

test('multiple maker PayPal shipping has one charge and balanced maker obligations', function (): void {
    $f = nativePayPalFixture();
    $maker = Maker::create(['name' => 'Second PayPal maker', 'slug' => 'second-paypal-maker', 'city' => 'Greer', 'story' => 'Fictional second maker', 'status' => 'approved']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $f['identity']->id, 'role' => 'owner', 'active' => true]);
    RateAcceptance::create(['maker_id' => $maker->id, 'identity_id' => $f['identity']->id, 'rate_id' => $f['rate']->id]);
    $listing = $f['listing']->replicate();
    $listing->fill(['maker_id' => $maker->id, 'slug' => 'second-paypal-mug', 'title' => 'Second maker mug', 'stock_quantity' => 0])->save();
    app(MarketplaceCatalog::class)->allocate($listing, 3, 'eb:shipping:'.$maker->id, (string) Str::uuid(), null, $f['identity']);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $listing->id, 'quantity' => 1, 'group' => 'shipping']);
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $order = app(\App\Services\Marketplace\MarketplacePayPal::class)->capture($checkout);
    expect($order->lines()->count())->toBe(2)->and($state['captures'])->toBe(1)->and($order->shipping_cents)->toBe(1200)->and((string) $order->lines()->sum('shipping_credit_cents'))->toBe('1200')->and((string) LedgerEntry::where('kind', 'merchandise')->sum('amount_cents'))->toBe('8675')->and($order->total_cents)->toBe(10914);
});
test('PayPal pickup uses the frozen market address for tax instead of the buyers billing location', function (): void {
    $f = nativePayPalFixture();
    $address = ['line1' => '200 Example Market Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'];
    $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'PayPal pickup market', 'address' => '200 Example Market Street, Easley', 'instructions' => 'Saturday collection tent', 'tax_address' => $address, 'shopify_location_gid' => 'eb:fixture', 'active' => true]);
    $f['listing']->update(['shipping' => false, 'pickup_location_ids' => [$pickup->id]]);
    app(MarketplaceCatalog::class)->allocate($f['listing']->fresh(), 2, 'eb:pickup:'.$pickup->id, (string) Str::uuid(), null, $f['identity']);
    $state = [];
    nativePayPalFake($state);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'pickup:'.$pickup->id]);
    $this->post('https://marketsandmakers.test/checkout', ['group' => 'pickup:'.$pickup->id, 'uuid' => (string) Str::uuid(), 'payment_method' => 'paypal'])->assertRedirect();
    $checkout = Checkout::firstOrFail();
    nativePayPalCreate($this, $checkout);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/tax/calculations') && \Illuminate\Support\Arr::sortRecursive($r['customer_details']['address']) === \Illuminate\Support\Arr::sortRecursive($address));
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $order = app(\App\Services\Marketplace\MarketplacePayPal::class)->capture($checkout);
    expect($order->total_cents)->toBe(4815)->and($order->shipping_cents)->toBe(0)->and($order->pickupDetails()['name'])->toBe($pickup->name);
});
test('unknown original-provider refunds block bank payment even if a review flag was cleared', function (): void {
    $f = nativePayPalFixture();
    $state = [];
    nativePayPalFake($state);
    $checkout = nativePayPalBegin($this, $f);
    nativePayPalCreate($this, $checkout);
    $checkout->refresh();
    $state['provider']['status'] = 'APPROVED';
    $order = app(\App\Services\Marketplace\MarketplacePayPal::class)->capture($checkout);
    $order->update(['test_mode' => false]);
    $line = $order->lines()->first();
    $line->update(['fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    $orders->releaseEarnings($order->fresh());
    $statement = $orders->statement($f['maker']->id, 1);
    $orders->approveStatement($statement, 1);
    \App\Models\Marketplace\Operation::create(['uuid' => (string) Str::uuid(), 'connection_id' => null, 'kind' => 'paypal_refund', 'subject_id' => $line->id, 'status' => 'unknown', 'payload' => ['merchant' => $checkout->snapshot['paypal']]]);
    expect(fn () => $orders->recordPayment($statement->fresh(), 1, 'FICTIONAL-BANK-REFERENCE', $statement->amount_cents))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($statement->fresh()->status)->toBe('approved');
});

test('native maker connections recognize active tenant owners and reject ordinary members', function (): void {
    $f = nativeMarketFixture();
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'tenant_owner', 'membership_active' => true]);
    expect(app(MarketplaceAccess::class)->assertWorkspaceManager($owner, $f['tenant']->id)->id)->toBe($f['tenant']->id);
    $owner->tenants()->updateExistingPivot($f['tenant']->id, ['role' => 'member']);
    expect(fn () => app(MarketplaceAccess::class)->assertWorkspaceManager($owner, $f['tenant']->id))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

function nativeEventPickup($test, array &$state, bool $pay = true): array
{
    $f = nativePayPalFixture();
    $address = ['line1' => '200 Test Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'];
    $location = \App\Models\Marketplace\PickupLocation::create(['name' => 'Spring market', 'address' => '200 Test Street', 'instructions' => 'Booth 2', 'tax_address' => $address, 'shopify_location_gid' => 'eb:event:test', 'active' => true]);
    $buyer = Identity::create(['email' => 'buyer@paypal.example.test', 'active' => true]);
    $host = Identity::create(['email' => 'host-event@example.test', 'active' => true]);
    $market = \App\Models\Marketplace\Market::create(['name' => 'Spring market', 'slug' => 'spring', 'address' => '200 Test Street', 'status' => 'published', 'starts_at' => now()->addWeek(),
        'ends_at' => now()->addWeek()->addHours(3), 'timezone' => 'America/New_York', 'pickup_location_id' => $location->id, 'created_by' => 1]);
    if (! $pay) {
        $market->update(['pickup_cutoff_at' => now()->addMinutes(55)]);
    }
    $market->makers()->attach($f['maker']->id, ['status' => 'approved']);
    $claim = \App\Models\Marketplace\MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $market->id, 'status' => 'approved', 'requested_name' => $market->name]);
    \App\Models\Marketplace\PickupProgram::create(['market_id' => $market->id, 'organizer_assignment_id' => $claim->id, 'active' => true]);
    $f['listing']->update(['pickup_location_ids' => [$location->id]]);
    $offer = \App\Models\Marketplace\PickupOffer::create(['market_id' => $market->id, 'listing_id' => $f['listing']->id, 'maker_id' => $f['maker']->id, 'kind' => 'resellable', 'accepted_by' => $f['identity']->id, 'active' => true]);
    app(MarketplaceCatalog::class)->allocate($f['listing']->fresh(), 2, 'eb:pickup:'.$location->id, (string) Str::uuid(), null, $f['identity']);
    $state = [];
    nativePayPalFake($state);
    $group = 'pickup:'.$location->id;
    $test->withSession(['marketplace_identity' => $buyer->id])->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group,
        'agreement' => app(\App\Services\Marketplace\EventPickupOffers::class)->agreement($offer)])->assertRedirect();
    $test->post('https://marketsandmakers.test/checkout', ['group' => $group, 'uuid' => (string) Str::uuid(), 'payment_method' => 'paypal'])->assertRedirect();
    $checkout = Checkout::sole();
    expect($checkout->snapshot['lines'][0]['pickup_terms']['market_id'])->toBe($market->id)
        ->and(\App\Models\Marketplace\EventPickupLine::count())->toBe(0);
    if (! $pay) {
        return [$f, $checkout, $buyer, $location, $offer];
    }
    $test->post('https://marketsandmakers.test/checkout/'.$checkout->uuid.'/paypal', ['action' => 'create', 'email' => 'different-payer@example.test', 'name' => 'Fixture payer'])->assertRedirect();
    $state['provider']['status'] = 'APPROVED';
    $order = app(\App\Services\Marketplace\MarketplacePayPal::class)->capture($checkout->fresh());
    expect($order->email_hash)->toBe(hash('sha256', $buyer->email));
    $line = $order->lines()->sole();
    $record = \App\Models\Marketplace\EventPickupLine::findOrFail($line->id);

    return [$f, $order, $line, $record, $location, $buyer];
}

test('an opted-in event reserves only allocated stock, freezes accepted terms and records the code-verified collector after provider payment', function (): void {
    $state = [];
    [$f, $order, $line, $record] = nativeEventPickup($this, $state);
    $orderPage = 'https://marketsandmakers.test/account/orders/'.$order->id;
    $handoff = 'https://marketsandmakers.test/maker/'.$f['maker']->id.'/orders/'.$line->id;
    $this->get($orderPage)->assertOk()->assertSee('48 hours');
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'ready'])->assertRedirect();
    $code = app(\App\Services\Marketplace\MarketplaceFulfillment::class)->pickupCode($line);
    $this->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'pickup_code' => 'WRONG', 'collector_name' => 'Delegate'])->assertUnprocessable();
    $this->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'pickup_code' => $code])->assertUnprocessable();
    $this->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'pickup_code' => $code, 'collector_name' => 'Delegate'])->assertRedirect();
    expect($record->fresh()->status)->toBe('collected')->and($record->fresh()->private_details['collector'])->toBe('Delegate')
        ->and($record->fresh()->collected_by)->toBe($f['identity']->id)->and($record->fresh()->organizer_accrued_cents)->toBe(0);
});

test('an uncollected purchase reconciles a lost original refund once and releases only physical stock the maker inspects', function (): void {
    $state = [];
    [$f, $order, $line, $record, $location, $buyer] = nativeEventPickup($this, $state);
    $inventory = fn () => InventoryLevel::where('listing_id', $line->listing_id)->where('shopify_location_gid', 'eb:pickup:'.$location->id)->value('quantity');
    $this->travelTo($record->resolve_at->copy()->subSecond());
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($inventory())->toBe(1)->and($state['refund_calls'])->toBe(0);
    $this->travelTo($record->resolve_at->copy()->addSecond());
    $state['mode'] = 'refund_lost';
    $this->artisan('marketplace:event-pickups')->assertFailed();
    expect($record->fresh()->status)->toBe('refund_due')->and($state['refund_calls'])->toBe(1)
        ->and($order->fresh()->review_required)->toBeTrue()->and($inventory())->toBe(1);
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    expect($record->fresh()->status)->toBe('refunded')->and($line->fresh()->refunded_quantity)->toBe(1)
        ->and($state['refund_calls'])->toBe(1)->and($state['refunds']['REFUNDFIXTURE01']['amount']['value'])->toBe('48.15')
        ->and((string) LedgerEntry::where('order_line_id', $line->id)->sum('amount_cents'))->toBe('0')
        ->and($record->fresh()->organizer_accrued_cents)->toBe(0)->and($inventory())->toBe(1);
    $route = 'https://marketsandmakers.test/maker/'.$f['maker']->id.'/event-pickup';
    $post = $route.'/'.$line->id.'/return-stock';
    $this->withSession(['marketplace_identity' => $buyer->id])->post($post, ['quantity' => '1', 'inspected' => '1'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($route)->assertSee('Uncollected items to inspect');
    $this->post($post, ['quantity' => '2', 'inspected' => '1'])->assertConflict();
    $this->post($post, ['quantity' => '1', 'inspected' => '1'])->assertRedirect();
    $this->post($post, ['quantity' => '1', 'inspected' => '1'])->assertRedirect();
    $this->post($post, ['quantity' => '0', 'inspected' => '1'])->assertConflict();
    expect($inventory())->toBe(2)->and(\App\Models\Marketplace\Audit::where('action', 'pickup.stock_reviewed')->count())->toBe(1)
        ->and($state['refund_calls'])->toBe(1)->and($state['captures'])->toBe(1);
    $this->get($route)->assertDontSee('Uncollected items to inspect');
});

test('an earlier event deadline caps checkout and safely releases an unpaid pickup hold exactly once', function (): void {
    $state = [];
    [$f, $checkout, $buyer, $location,$offer] = nativeEventPickup($this, $state, false);
    $cutoff = $offer->market->pickup_cutoff_at;
    $stock = fn () => InventoryLevel::where('listing_id', $f['listing']->id)->where('shopify_location_gid', 'eb:pickup:'.$location->id)->value('quantity');
    expect($checkout->expires_at->equalTo($checkout->created_at->copy()->addMinutes(15)))->toBeTrue()->and($stock())->toBe(1);
    $this->travelTo($cutoff->copy()->addSecond());
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect($checkout->fresh()->status)->toBe('cancelled')->and($stock())->toBe(2)->and(Order::count())->toBe(0)->and($state['captures'])->toBe(0);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $f['listing']->id, 'group' => 'pickup:'.$location->id, 'quantity' => '1', 'agreement' => app(\App\Services\Marketplace\EventPickupOffers::class)->agreement($offer)])->assertUnprocessable();
});

test('a captured payment with an unbalanced refundable breakdown cannot settle stock or maker earnings', function (): void {
    $f = nativeMarketFixture();
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state, 4900);
    $checkout = nativeMarketBegin($this, $f);
    expect(fn () => app(MarketplaceNativeCheckout::class)->reconcile($checkout))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0)->and(StockReservation::first()->committed_at)->toBeNull();
});

test('only an independently signed captured sandbox checkout verifies the current merchant while checkout stays closed', function (): void {
    $f = nativeMarketFixture();
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['checkout_enabled' => false]);
    config(['marketplace.checkout_enabled' => false, 'services.stripe.secret' => 'sk_live_fixture',
        'marketplace.stripe_webhook_secret' => null,
        'marketplace.stripe_sandbox' => ['store_id' => $f['store']->id, 'account_id' => 'acct_sandboxfixture',
            'live_account_id' => $f['account']->provider_account_id, 'webhook_secret' => 'whsec_sandboxfixture', 'key' => 'sk_test_fixture']]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $uuid = (string) Str::uuid();
    $url = 'https://app.theeverbranch.test/marketplace/operations/stripe-sandbox';
    $this->actingAs($owner)->post($url, ['uuid' => $uuid])->assertForbidden();
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $metadata = [];
    $amount = 99;
    $providerError = false;
    Http::fake(function ($request) use (&$metadata, &$amount, &$providerError, $uuid) {
        expect($request->hasHeader('Stripe-Account', 'acct_sandboxfixture'))->toBeTrue()
            ->and($request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_fixture:')))->toBeTrue();
        if ($request->method() === 'POST') {
            expect($request->url())->toBe('https://api.stripe.com/v1/checkout/sessions')
                ->and($request['line_items'][0]['price_data']['unit_amount'])->toEqual(100)
                ->and($request['metadata'])->toBe($request['payment_intent_data']['metadata'])
                ->and($request->hasHeader('Idempotency-Key', 'stripe_sandbox_checkout-'.$uuid))->toBeTrue();
            $metadata = $request['metadata'];

            return Http::response(['id' => 'cs_test_verify', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_verify']);
        }
        if ($providerError) {
            return Http::response([], 503);
        }
        expect($request->url())->toStartWith('https://api.stripe.com/v1/checkout/sessions/cs_test_verify?');

        return Http::response(['id' => 'cs_test_verify', 'metadata' => $metadata, 'livemode' => false, 'currency' => 'usd', 'amount_total' => 100,
            'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_verify', 'livemode' => false,
                'currency' => 'usd', 'status' => 'succeeded', 'amount_received' => $amount, 'metadata' => $metadata]]);
    });
    $this->post($url, ['uuid' => $uuid])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_verify');
    $this->post($url, ['uuid' => $uuid])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_verify');
    $op = \App\Models\Marketplace\Operation::where('uuid', $uuid)->sole();
    $sandbox = app(\App\Services\Marketplace\MarketplaceStripeSandbox::class);
    expect($op->status)->toBe('awaiting_callback')->and($sandbox->requestId($f['store'], $owner))->toBe($uuid);
    $event = ['id' => 'evt_verify', 'account' => 'acct_sandboxfixture', 'type' => 'checkout.session.completed', 'livemode' => false,
        'data' => ['object' => ['id' => 'cs_test_verify', 'payment_intent' => 'pi_verify', 'livemode' => false, 'metadata' => $metadata]]];
    $send = function (array $event, string $secret = 'whsec_sandboxfixture', string $host = 'app.theeverbranch.test') {
        $body = json_encode($event);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret);

        return $this->call('POST', 'https://'.$host.'/webhooks/marketplace/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $body);
    };
    $send($event, 'whsec_wrong')->assertUnauthorized();
    config(['marketplace.stripe_webhook_secret' => 'whsec_livefixture']);
    $send($event, 'whsec_livefixture')->assertUnprocessable();
    config(['marketplace.stripe_webhook_secret' => null]);
    $send($event, 'whsec_sandboxfixture', 'elsewhere.test')->assertNotFound();
    $send([...$event, 'livemode' => true])->assertUnprocessable();
    $send([...$event, 'account' => 'acct_elsewhere'])->assertOk();
    $providerError = true;
    $send($event)->assertStatus(503);
    $providerError = false;
    $tampered = $event;
    $tampered['data']['object']['metadata']['marketplace_nonce'] = 'incorrect';
    $send($tampered)->assertUnprocessable();
    $send($event)->assertUnprocessable();
    expect($op->fresh()->status)->toBe('awaiting_callback');
    $amount = 100;
    $send($event)->assertOk();
    $receipt = $op->fresh()->result;
    $providerError = true;
    $send($event)->assertOk();
    expect($op->fresh()->status)->toBe('verified')->and($op->fresh()->result)->toBe($receipt)
        ->and($receipt['payment_intent'])->toBe('pi_verify')->and($receipt['event_id'])->toBe('evt_verify')
        ->and($settings->fresh()->checkout_enabled)->toBeFalse()->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0)->and(Checkout::count())->toBe(0);
    $blockers = fn () => app(MarketplaceNativeCheckout::class)->blockers();
    $reason = 'Reconcile a signed test payment for this dedicated merchant store first.';
    expect($blockers())->not->toContain($reason)->and($blockers())->toContain('Checkout is not enabled for the launch yet.', 'Configure signed Markets and Makers payment callbacks.');
    $f['account']->update(['status' => 'restricted', 'charges_enabled' => false, 'payouts_enabled' => false]);
    expect($blockers())->not->toContain($reason)->and($blockers())->toContain('The tenant has not completed verified Stripe Connect onboarding and payouts.');
    $f['account']->update(['provider' => 'paypal']);
    expect($blockers())->toContain($reason);
    $f['account']->update(['provider' => 'stripe_connect']);
    $f['account']->update(['provider_account_id' => 'acct_changed']);
    expect($blockers())->toContain($reason);
    $f['account']->update(['provider_account_id' => 'acct_marketsfixture']);
    config(['marketplace.stripe_sandbox.account_id' => 'acct_replacement']);
    expect($blockers())->toContain($reason);
    config(['marketplace.stripe_sandbox.account_id' => 'acct_sandboxfixture', 'services.stripe.account_id' => 'acct_anotherplatform']);
    expect($blockers())->toContain($reason);
});

test('a platform test delivery of an operator check is ignored without verifying the store', function (string $type) {
    nativeMarketFixture();
    config(['marketplace.stripe_platform.account_id' => 'acct_testplatform',
        'marketplace.stripe_platform.live' => false, 'marketplace.stripe_platform.webhook_secret' => 'whsec_testplatform']);
    Http::fake();
    $send = function (array $metadata, bool $live = false) use ($type) {
        $body = json_encode(['id' => 'evt_operatorcopy', 'type' => $type, 'livemode' => $live,
            'data' => ['object' => ['livemode' => $live, 'metadata' => $metadata]]]);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, 'whsec_testplatform');

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $body);
    };
    $metadata = ['marketplace_sandbox_check' => (string) Str::uuid()];
    $send($metadata)->assertOk();
    $send($metadata)->assertOk();
    $send([...$metadata, 'marketplace_checkout' => (string) Str::uuid()])->assertUnprocessable();
    $send(['marketplace_sandbox_check' => 'invalid'])->assertUnprocessable();
    $send($metadata, true)->assertStatus(400);
    config(['marketplace.stripe_platform.live' => true]);
    $send($metadata, true)->assertUnprocessable();
    expect(\App\Models\Marketplace\PaymentEvent::count())->toBe(0)
        ->and(\App\Models\Marketplace\Operation::where('kind', 'stripe_sandbox_checkout')->count())->toBe(0)
        ->and(Order::count())->toBe(0);
    Http::assertNothingSent();
})->with(['checkout.session.completed', 'checkout.session.expired', 'payment_intent.succeeded', 'payment_intent.canceled']);

test('dedicated live marketplace checkout uses its own callback gate without enabling direct business checkout', function (): void {
    $f = nativeMarketFixture();
    config([
        'services.stripe.secret' => 'sk_live_fixture',
        'services.stripe.account_id' => 'acct_billingfixture',
        'commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => true,
        'tenant_payments.stripe_direct_webhooks_verified' => false,
        'marketplace.checkout_enabled' => false,
        'marketplace.stripe_platform.enabled' => true,
        'marketplace.stripe_platform.live' => true,
        'marketplace.stripe_platform.account_id' => $f['account']->provider_account_id,
        'marketplace.stripe_platform.secret' => 'rk_live_fixture',
        'marketplace.stripe_platform.webhook_secret' => 'whsec_marketplacefixture',
        'marketplace.stripe_live_verified' => false,
    ]);
    $environment = app()->environment();
    app()->instance('env', 'production');
    try {
        $checks = app(MarketplaceNativeCheckout::class);
        $tenantPayments = app(\App\Services\Billing\TenantPaymentsReadinessService::class);
        $direct = 'Business-account payment callbacks have not been verified.';
        $own = 'Verify live Stripe payment callbacks before launch.';
        expect($checks->blockers(true))->not->toContain($direct)
            ->and($checks->blockers(true))->toContain($own, 'Verify a signed test payment on the marketplace platform before opening checkout.',
                'Checkout is not enabled for the launch yet.')
            ->and($tenantPayments->readinessFor($f['tenant'])['blockers'])->toContain($direct)
            ->and($tenantPayments->readinessForWebsite($f['tenant'])['blockers'])->toContain($direct);

        config(['commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => false]);
        expect($checks->blockers(true))->toContain('Stripe Connect webhooks have not been verified.');
        config(['marketplace.stripe_platform.account_id' => 'acct_otherfixture']);
        expect($checks->blockers(true))->toContain($direct, 'Verify the dedicated marketplace account and payment callbacks.');
        config(['marketplace.stripe_platform.enabled' => false]);
        expect($checks->blockers(true))->toContain($direct, $own);
        Http::assertNothingSent();
    } finally {
        app()->instance('env', $environment);
    }
});

test('only own-account sandbox proof can unlock the dedicated Stripe platform for this store', function (): void {
    $f = nativeMarketFixture();
    config(['marketplace.checkout_enabled' => false, 'services.stripe.secret' => 'sk_live_fixture',
        'marketplace.stripe_platform.enabled' => true, 'marketplace.stripe_platform.live' => true,
        'marketplace.stripe_platform.account_id' => $f['account']->provider_account_id,
        'marketplace.stripe_sandbox' => ['own_account' => true, 'store_id' => $f['store']->id, 'account_id' => 'acct_sandboxfixture',
            'live_account_id' => $f['account']->provider_account_id, 'webhook_secret' => 'whsec_sandboxfixture', 'key' => 'sk_test_fixture']]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $uuid = (string) Str::uuid();
    $metadata = [];
    Http::fake(function ($request) use (&$metadata) {
        expect($request->hasHeader('Stripe-Account'))->toBeFalse()
            ->and($request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_fixture:')))->toBeTrue();
        if ($request->url() === 'https://api.stripe.com/v1/account') {
            return Http::response(['id' => 'acct_sandboxfixture', 'country' => 'US']);
        }
        if ($request->method() === 'POST') {
            $metadata = $request['metadata'];

            return Http::response(['id' => 'cs_test_own', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_own']);
        }

        return Http::response(['id' => 'cs_test_own', 'metadata' => $metadata, 'livemode' => false, 'currency' => 'usd', 'amount_total' => 100,
            'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_own', 'livemode' => false,
                'currency' => 'usd', 'status' => 'succeeded', 'amount_received' => 100, 'metadata' => $metadata]]);
    });
    $this->actingAs($owner)->post('https://app.theeverbranch.test/marketplace/operations/stripe-sandbox', ['uuid' => $uuid])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_own');
    $platform = app(\App\Services\Marketplace\MarketplaceStripePlatform::class);
    $send = function (array $extra = []) use ($metadata) {
        $body = json_encode([...$extra, 'id' => 'evt_own', 'type' => 'checkout.session.completed', 'livemode' => false,
            'data' => ['object' => ['id' => 'cs_test_own', 'payment_intent' => 'pi_own', 'livemode' => false, 'metadata' => $metadata]]]);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, 'whsec_sandboxfixture');

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $body);
    };
    $send(['account' => 'acct_sandboxfixture'])->assertBadRequest();
    expect($platform->paymentVerified())->toBeFalse();
    $send()->assertOk();
    $send()->assertOk();
    expect($platform->paymentVerified())->toBeTrue()->and(Order::count())->toBe(0);
    $routeWarning = 'Marketplace test passed. Direct checkout is selected and needs a separate test.';
    $blockers = fn () => app(MarketplaceNativeCheckout::class)->blockers();
    expect($blockers())->not->toContain($routeWarning);
    config(['marketplace.stripe_platform.enabled' => false, 'marketplace.stripe_live_verified' => false]);
    app(MarketplaceAccess::class)->settings()->update(['readiness' => []]);
    expect($blockers())->toContain($routeWarning, 'Complete merchant setup.', 'Verify live Stripe payment callbacks before launch.')
        ->not->toContain('Complete merchant setup setup.', 'Reconcile a signed test payment for this dedicated merchant store first.');
    $this->get('https://app.theeverbranch.test/marketplace/operations?tab=payments')->assertOk()
        ->assertSeeText('Marketplace · Stripe sandbox')->assertSeeText('Repeat $1 sandbox test')->assertSeeText($routeWarning);
    config(['marketplace.stripe_platform.enabled' => true]);
    config(['marketplace.stripe_sandbox.own_account' => false]);
    expect($platform->paymentVerified())->toBeFalse();
    config(['marketplace.stripe_sandbox.own_account' => true, 'marketplace.stripe_platform.account_id' => 'acct_another']);
    expect($platform->paymentVerified())->toBeFalse();
});

test('sandbox launch fails closed for a live key, unverified store mapping or reused signing secret', function (): void {
    $f = nativeMarketFixture();
    $sandbox = app(\App\Services\Marketplace\MarketplaceStripeSandbox::class);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($owner);
    Http::fake();
    $settings = ['store_id' => $f['store']->id, 'account_id' => 'acct_sandboxfixture', 'key' => 'sk_test_fixture', 'webhook_secret' => 'whsec_separate'];
    foreach ([['key' => 'sk_live_fixture'], ['store_id' => 0], ['account_id' => 'wrong'], ['webhook_secret' => config('marketplace.stripe_webhook_secret')]] as $bad) {
        config(['marketplace.stripe_sandbox' => [...$settings, ...$bad]]);
        expect($sandbox->configured($f['store']))->toBeFalse();
        $this->post('https://app.theeverbranch.test/marketplace/operations/stripe-sandbox', ['uuid' => (string) Str::uuid()])->assertForbidden();
    }
    Http::assertNothingSent();
});

test('an operator may start a sandbox-only check before a direct live merchant exists and that attempt keeps its original scope', function (): void {
    $f = nativeMarketFixture();
    $f['account']->delete();
    config(['marketplace.checkout_enabled' => false, 'services.stripe.secret' => 'sk_live_fixture',
        'marketplace.stripe_sandbox' => ['store_id' => $f['store']->id, 'account_id' => 'acct_sandboxfixture',
            'live_account_id' => 'acct_later', 'webhook_secret' => 'whsec_sandboxfixture', 'key' => 'rk_test_fixture']]);
    $operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $operator->tenants()->attach($f['tenant']->id, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($operator);
    $payments = 'https://app.theeverbranch.test/marketplace/operations?tab=payments';
    $this->get($payments)->assertOk()->assertSee('Open $1.00 Stripe sandbox Checkout');
    Http::fake(['https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_early', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_early'])]);
    $uuid = (string) Str::uuid();
    $url = 'https://app.theeverbranch.test/marketplace/operations/stripe-sandbox';
    $this->post($url, ['uuid' => $uuid])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_early');
    $original = \App\Models\Marketplace\Operation::where('uuid', $uuid)->sole();
    expect($original->payload['binding']['live_account_id'])->toBeNull()->and($original->payload['binding']['live_platform_id'])->toBeNull();
    TenantPaymentAccount::create(['tenant_id' => $f['tenant']->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_later',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    $this->post($url, ['uuid' => $uuid])->assertConflict();
    $sandbox = app(\App\Services\Marketplace\MarketplaceStripeSandbox::class);
    expect($sandbox->requestId($f['store'], $operator))->not->toBe($uuid)
        ->and($original->fresh()->payload['binding']['live_account_id'])->toBeNull()
        ->and(app(MarketplaceNativeCheckout::class)->blockers())->toContain('Reconcile a signed test payment for this dedicated merchant store first.');
    Http::assertSentCount(1);
});

function sellerPilotExport($test, string $name, string $url): void
{
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        (function () {
            $this->withVite();
        })->call($test);
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/'.$name.'.html', $test->get($url)->assertOk()->getContent());
        (function () {
            $this->withoutVite();
        })->call($test);
    }
}

function sellerPilotFixture(array $fixture): array
{
    config(['marketplace.fedex.enabled' => true, 'marketplace.fedex.labels' => true, 'marketplace.fedex.account' => 'ca_pilot', 'marketplace.fedex.key' => 'EZTK_testfixture']);
    $address = ['name' => 'Example Buyer', 'street1' => '200 Example St', 'city' => 'Easley', 'state' => 'SC', 'zip' => '29640', 'country' => 'US', 'phone' => '8645550143'];
    $fixture['maker']->update(['private_details' => ['delivery' => [
        'shipping' => true, 'pickup' => false, 'origin' => [...$address, 'street1' => '100 Merchant Lane'],
        'packages' => ['medium' => ['length' => 10, 'width' => 8, 'height' => 6, 'weight' => 2.5, 'capacity' => 2]],
        'items' => [$fixture['listing']->id => ['package' => 'medium', 'length' => 3, 'width' => 3, 'height' => 3, 'weight' => 12.25, 'separate' => false]],
    ]]]);
    $fixture['listing']->refresh();

    return $address;
}

function pilotFedExResponse(int $index)
{
    $rate = ['carrier' => 'FedEx', 'currency' => 'USD', 'carrier_account_id' => 'ca_pilot', 'rate' => '8.35', 'service' => 'FEDEX_GROUND', 'delivery_days' => 4, 'id' => 'rate_base'.$index];

    return Http::response(['mode' => 'test', 'id' => 'shp_box'.$index, 'rates' => [
        [...$rate, 'service' => 'FEDEX_2_DAY', 'rate' => '12.35', 'delivery_days' => 2, 'id' => 'rate_fast'.$index],
        [...$rate, 'rate' => '0.01', 'carrier_account_id' => 'ca_unrelated'],
        [...$rate, 'rate' => '0.15', 'currency' => 'CAD'],
        [...$rate, 'rate' => '0.15', 'carrier' => 'Other'],
        [...$rate, 'rate' => '0.15', 'service' => 'FEDEX_EXPRESS_SAVER', 'delivery_days' => 5],
        $rate,
    ]]);
}

test('FedEx quotes three boxes for one maker and a separate maker and credits each exactly once', function () {
    $f = nativeMarketFixture();
    $address = sellerPilotFixture($f);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'promotion_subsidy_limit_cents' => 950]]);
    $second = Maker::create(['name' => 'Second shop', 'slug' => 'second-shop', 'story' => 'Ceramics', 'city' => 'Easley', 'status' => 'approved']);
    $other = $f['listing']->replicate()->fill(['maker_id' => $second->id, 'title' => 'Tea cup', 'slug' => 'tea-cup']);
    $other->save();
    RateAcceptance::create(['maker_id' => $second->id, 'identity_id' => $f['identity']->id, 'rate_id' => $f['rate']->id]);
    app(MarketplaceCatalog::class)->allocate($other, 2, 'eb:shipping:'.$second->id, (string) Str::uuid(), null, $f['identity']);
    sellerPilotFixture(['maker' => $second, 'listing' => $other]);
    $index = 0;
    $bad = false;
    Http::fake(function ($r) use (&$index, &$bad, $address) {
        if ($r->url() === 'https://api.easypost.com/v2/shipments') {
            expect($r['shipment']['options']['label_format'])->toBe('PDF')->and($r['shipment']['to_address']['zip'])->toBe('29640');

            return pilotFedExResponse(++$index);
        }
        if (str_ends_with($r->url(), '/v1/customers')) {
            expect($r['shipping']['address']['line1'])->toBe('200 Example St');

            return Http::response(['id' => 'cus_quote']);
        }
        if ($r->method() === 'POST' && str_ends_with($r->url(), '/checkout/sessions')) {
            expect($r['customer'])->toBe('cus_quote')->and(isset($r['shipping_address_collection']))->toBeFalse()
                ->and((int) $r['shipping_options'][0]['shipping_rate_data']['fixed_amount']['amount'])->toBe(3340);

            return Http::response(['id' => 'cs_test_quote', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_quote']);
        }
        $checkout = Checkout::first();
        if (str_contains($r->url(), '/line_items')) {
            return Http::response(['has_more' => false, 'data' => collect($checkout->snapshot['lines'])->map(fn ($line) => [
                'id' => 'li_'.$line['listing_id'], 'quantity' => $line['quantity'], 'amount_total' => 4500 * $line['quantity'],
                'price' => ['unit_amount' => 4500, 'product' => ['metadata' => ['marketplace_listing_id' => $line['listing_id']]]],
            ])->all()]);
        }
        if (str_contains($r->url(), '/checkout/sessions/cs_test_quote')) {
            $shipping = app(\App\Services\Marketplace\MarketplaceFedEx::class)->stripeAddress($address);
            if ($bad) {
                $shipping['address']['postal_code'] = '90210';
            }

            return Http::response(['id' => 'cs_test_quote', 'livemode' => false, 'currency' => 'usd', 'status' => 'complete', 'payment_status' => 'paid',
                'automatic_tax' => ['status' => 'complete'], 'amount_subtotal' => 27000, 'amount_total' => 30340, 'customer' => ['id' => 'cus_quote', 'shipping' => $shipping],
                'total_details' => ['amount_tax' => 0, 'amount_shipping' => 3340], 'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce']],
                'customer_details' => ['email' => 'shopper@example.test'], 'payment_intent' => ['id' => 'pi_testquote', 'status' => 'succeeded', 'amount_received' => 30340, 'currency' => 'usd', 'latest_charge' => ['disputed' => false, 'balance_transaction' => ['fee' => 415]]]]);
        }
        if (str_contains($r->url(), '/refunds')) {
            return Http::response(['data' => [], 'has_more' => false]);
        }
        throw new RuntimeException('Unexpected request');
    });
    $base = 'https://marketsandmakers.test';
    foreach ([[$f['listing'], 5], [$other, 1]] as [$listing,$count]) {
        $this->post($base.'/cart/add', ['listing_id' => $listing->id, 'quantity' => $count, 'group' => 'shipping'])->assertRedirect('/cart');
    }
    $this->get($base.'/cart')->assertOk()->assertSee('Check FedEx rates');
    sellerPilotExport($this, 'buyer-address', $base.'/cart');
    $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $response = $this->get($base.'/cart')->assertOk()->assertSee('Faster delivery')->assertSee('$33.40')->assertSee('$49.40')->assertDontSee('100 Merchant Lane');
    $response->assertSee('2 makers')->assertSee('One payment')->assertSee('$303.40')->assertSee('$319.40');
    sellerPilotExport($this, 'delivery-quote', $base.'/cart');
    $quote = $response->viewData('quote');
    expect($index)->toBe(4)->and(array_column(array_column($quote['choices']['ground'], 'parcel'), 'weight'))->toBe([27, 27, 14.75, 14.75]);
    $data = ['group' => 'shipping', 'uuid' => $quote['uuid'], 'speed' => 'ground', 'price' => '0.01'];
    $this->post($base.'/checkout', $data)->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_quote');
    $this->post($base.'/checkout', $data)->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_quote');
    $this->get($base.'/cart')->assertOk()->assertSee('Resume secure checkout')->assertDontSee('Check FedEx rates');
    expect(Checkout::count())->toBe(1)->and(StockReservation::count())->toBe(2);
    $service = app(MarketplaceNativeCheckout::class);
    $bad = true;
    expect(fn () => $service->reconcile(Checkout::first()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Order::count())->toBe(0);
    $bad = false;
    $order = $service->reconcile(Checkout::first());
    $service->reconcile(Checkout::first());
    $this->get($base.'/cart')->assertOk()->assertSee('Your bag is empty.')->assertSessionMissing('marketplace_fedex_quote');
    expect($order->total_cents)->toBe(30340)->and(Order::count())->toBe(1)->and($order->lines()->where('maker_id', $second->id)->first()->shipping_credit_cents)->toBe(835)
        ->and((string) LedgerEntry::where('kind', 'shipping')->sum('amount_cents'))->toBe('3340')
        ->and((string) LedgerEntry::where('kind', 'shipping')->where('maker_id', $f['maker']->id)->sum('amount_cents'))->toBe('2505');
});

test('expired or stale rates, wrong shipment methods and missing dimensions cannot reserve stock', function () {
    $f = nativeMarketFixture();
    $address = sellerPilotFixture($f);
    $base = 'https://marketsandmakers.test';
    Http::fake(fn () => pilotFedExResponse(1));
    $item = ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'];
    $this->post($base.'/cart/add', $item)->assertRedirect('/cart');
    $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $uuid = $this->get($base.'/cart')->viewData('quote')['uuid'];
    $data = ['group' => 'shipping', 'uuid' => $uuid, 'speed' => 'ground'];
    $this->post($base.'/checkout', [...$data, 'speed' => 'unreviewed'])->assertSessionHasErrors('shipping');
    $this->post($base.'/cart/quantity', ['key' => $f['listing']->id.':shipping', 'previous' => 1, 'quantity' => 2])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSee('200 Example St')->assertSee('Check FedEx rates')->assertDontSee('Continue to secure checkout');
    $this->post($base.'/checkout', $data)->assertSessionHasErrors('shipping');
    $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $data['uuid'] = $this->get($base.'/cart')->viewData('quote')['uuid'];
    $this->travel(16)->minutes();
    $this->post($base.'/checkout', $data)->assertSessionHasErrors('shipping');
    $this->get($base.'/cart')->assertOk()->assertSee('200 Example St')->assertSee('Check FedEx rates')->assertDontSee('Continue to secure checkout');
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($base.'/cart')->assertOk()->assertDontSee('200 Example St');
    $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $data['uuid'] = $this->get($base.'/cart')->viewData('quote')['uuid'];
    $f['maker']->update(['private_details' => []]);
    $this->post($base.'/checkout', $data)->assertSessionHasErrors('shipping');
    $this->post($base.'/cart/shipping', $address)->assertSessionHasErrors('shipping');
    expect(StockReservation::count())->toBe(0)->and(Checkout::count())->toBe(0);
});

test('seller rehearsal is owner only, versioned and needs independent HQ evidence before sales', function () {
    $f = nativeMarketFixture();
    $address = sellerPilotFixture($f);
    config(['marketplace.seller_checks' => true]);
    Http::fake(fn () => pilotFedExResponse(1));
    $maker = $f['maker'];
    $service = app(\App\Services\Marketplace\SellerLaunch::class);
    $path = 'https://marketsandmakers.test/maker/'.$maker->id.'/launch';
    $this->get($path)->assertForbidden();
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($path)->assertOk()->assertSee('How you sell');
    sellerPilotExport($this, 'seller-setup', $path);
    $change = ['revision' => $service->revision([]), 'action' => 'path', 'path' => 'marketplace'];
    $this->post($path, $change)->assertRedirect($path);
    $this->post($path, $change)->assertStatus(409);
    $this->get($path)->assertOk()->assertSee('Test FedEx shipping')->assertDontSee('Test Pickup');
    $this->post($path, ['revision' => $service->revision($service->plan($maker)), 'action' => 'test', 'method' => 'shipping', ...$address])->assertRedirect($path);
    $this->post($path, ['revision' => $service->revision($service->plan($maker)), 'action' => 'submit', 'rights' => '1', 'maker_promise' => '1'])->assertRedirect($path);
    expect($service->allowed($f['listing']->fresh(), 'shipping'))->toBeFalse();
    $url = 'https://app.theeverbranch.test/marketplace/operations/sellers';
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($owner)->get($url)->assertForbidden();
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    \App\Models\TenantModuleEntitlement::create(['tenant_id' => $f['tenant']->id, 'module_key' => 'markets_and_makers', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included']);
    $this->get($url)->assertOk()->assertSee('Seller readiness')->assertSee('Native Maker');
    sellerPilotExport($this, 'hq-sellers', $url);
    sellerPilotExport($this, 'seller-test', $path);
    $proof = ['revision' => $service->revision($service->plan($maker)), 'method' => 'shipping', 'action' => 'approve', 'signature' => $service->signature($maker, 'shipping')];
    $this->post($url.'/'.$maker->id, $proof)->assertSessionHasErrors(['proof', 'reconciled']);
    $this->post($url.'/'.$maker->id, [...$proof, 'reconciled' => '1', 'proof' => 'Test reference #123'])->assertRedirect();
    expect($service->allowed($f['listing']->fresh(), 'shipping'))->toBeTrue()->and($service->allowed($f['listing']->fresh(), 'pickup'))->toBeFalse();
    $details = $maker->private_details;
    $details['delivery']['packages']['medium']['weight'] = 11;
    $maker->update(['private_details' => $details]);
    expect($service->allowed($f['listing']->fresh(), 'shipping'))->toBeFalse();
});

test('pilot approval grants reviewed Studio and preserves an explicit HQ revocation', function () {
    $f = nativeMarketFixture();
    $maker = $f['maker'];
    $maker->update(['status' => 'pending']);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    \App\Models\TenantModuleEntitlement::create(['tenant_id' => $f['tenant']->id, 'module_key' => 'markets_and_makers', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included']);
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $this->actingAs($owner)->post($base.'/makers/'.$maker->id, ['status' => 'approved'])->assertRedirect();
    expect(\App\Models\Marketplace\MakerVideo::invited($maker->id))->toBeTrue()->and($maker->fresh()->videoTrustVersion())->toBeNull();
    $this->post($base.'/videos/invitations', ['maker_id' => $maker->id, 'action' => 'remove'])->assertRedirect();
    $this->post($base.'/makers/'.$maker->id, ['status' => 'pending'])->assertRedirect();
    $this->post($base.'/makers/'.$maker->id, ['status' => 'approved'])->assertRedirect();
    expect(\App\Models\Marketplace\MakerVideo::invited($maker->id))->toBeFalse();
});

test('FedEx checkout releases stock for an unsent or definitively rejected first session and permits a fresh quote', function (string $failure): void {
    $f = nativeMarketFixture();
    $address = sellerPilotFixture($f);
    $index = 0;
    Http::fake(function ($r) use (&$failure, &$index) {
        if (str_ends_with($r->url(), '/shipments')) {
            return pilotFedExResponse(++$index);
        }
        if (str_ends_with($r->url(), '/customers')) {
            return $failure === 'customer' ? Http::response([], 503) : Http::response(['id' => 'cus_quote']);
        }
        if (str_ends_with($r->url(), '/checkout/sessions')) {
            if (in_array($failure, ['automatic_tax_no_merchant_location', 'all_line_items_missing_product_tax_code'], true)) {
                return Http::response(['error' => ['type' => 'invalid_request_error', 'message_code' => $failure]], 400);
            }

            return $failure === 'parameter' ? Http::response(['error' => ['type' => 'invalid_request_error', 'param' => 'customer']], 400)
                : Http::response(['id' => 'cs_test_quote', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_quote']);
        }
        throw new LogicException('Unexpected request');
    });
    $base = 'https://marketsandmakers.test';
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $quote = function () use ($base, $address) {
        $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');

        return ['group' => 'shipping', 'speed' => 'ground', 'uuid' => $this->get($base.'/cart')->viewData('quote')['uuid']];
    };
    $original = $quote();
    $this->post($base.'/checkout', $original)->assertSessionHasErrors('checkout');
    expect(Checkout::first()->failure_code)->toBe(in_array($failure, ['customer', 'parameter'], true) ? 'no_checkout_session' : 'stripe_tax_setup');
    expect(Checkout::first()->status)->toBe('cancelled')->and((string) InventoryLevel::sum('quantity'))->toBe('5')
        ->and(StockReservation::whereNotNull('released_at')->count())->toBe(1)->and(Order::count())->toBe(0);
    $failure = '';
    $retry = $quote();
    expect($retry['uuid'])->not->toBe($original['uuid']);
    $this->post($base.'/checkout', $retry)->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_quote');
    expect((string) InventoryLevel::sum('quantity'))->toBe('4');
})->with(['customer', 'parameter', 'automatic_tax_no_merchant_location', 'all_line_items_missing_product_tax_code']);

test('FedEx checkout recovers a lost response after quote expiry without repeating payment or releasing uncertain stock', function (): void {
    $f = nativeMarketFixture();
    $address = sellerPilotFixture($f);
    $state = 'wrong_nonce';
    $sends = 0;
    Http::fake(function ($r) use (&$state, &$sends) {
        if (str_ends_with($r->url(), '/shipments')) {
            return pilotFedExResponse(1);
        }
        if (str_ends_with($r->url(), '/customers')) {
            return Http::response(['id' => 'cus_quote']);
        }
        if ($r->method() === 'POST') {
            $sends++;

            return Http::response([], 503);
        }
        $checkout = Checkout::first();
        $row = ['id' => 'cs_test_quote', 'currency' => 'usd', 'livemode' => false,
            'customer' => 'cus_quote', 'client_reference_id' => $checkout->uuid, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_quote',
            'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $state === 'wrong_nonce' ? 'other' : $checkout->snapshot['nonce']],
            'status' => $state === 'wrong_nonce' ? 'open' : $state, 'payment_status' => 'unpaid'];
        if (str_contains($r->url(), '/checkout/sessions?')) {
            expect($r->header('Stripe-Account'))->toBe(['acct_marketsfixture'])->and($r['customer'])->toBe('cus_quote');

            return Http::response(['has_more' => false, 'data' => [$row]]);
        }
        if (str_contains($r->url(), '/checkout/sessions/cs_test_quote')) {
            return Http::response($row);
        }
        throw new LogicException('Unexpected request');
    });
    $base = 'https://marketsandmakers.test';
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $data = ['group' => 'shipping', 'speed' => 'ground', 'uuid' => $this->get($base.'/cart')->viewData('quote')['uuid']];
    $this->post($base.'/checkout', $data)->assertSessionHasErrors('checkout');
    $this->travel(16)->minutes();
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    expect(Checkout::first()->failure_code)->toBe('stripe_session_review')->and(Checkout::first()->provider_session_ref)->toBeNull()
        ->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    $operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $operator->tenants()->attach($f['tenant']->id, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($operator)->get('https://app.theeverbranch.test/marketplace/operations?tab=orders')
        ->assertOk()->assertSee('Payment links needing review')->assertSee($data['uuid'])->assertDontSee('cus_quote');
    $state = 'open';
    $this->travel(3)->minutes();
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    expect(Checkout::first()->status)->toBe('ready')->and(Checkout::first()->provider_session_ref)->toBe('cs_test_quote');
    $this->get($base.'/cart')->assertOk()->assertSee('Resume secure checkout');
    $state = 'expired';
    $this->travel(30)->minutes();
    $this->artisan('marketplace:reconcile')->assertSuccessful();
    expect(Checkout::first()->status)->toBe('expired')->and((string) InventoryLevel::sum('quantity'))->toBe('5')->and($sends)->toBe(1);
});

test('a crashed checkout releases only provably unsent reservations once and leaves legacy attempts for review', function (): void {
    $f = nativeMarketFixture();
    foreach (['creating', 'before', 'ambiguous'] as $phase) {
        $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', $phase), 'provider' => 'stripe',
            'group_key' => 'shipping', 'status' => $phase === 'creating' ? 'creating' : 'sending', 'expires_at' => now()->addMinutes(45),
            'snapshot' => [], 'provider_cart' => $phase === 'before' ? ['before_session' => true] : []]);
        app(\App\Services\Marketplace\MarketplaceStock::class)->reserve($checkout, $f['listing'], 1, 'shipping');
    }
    $service = app(MarketplaceNativeCheckout::class);
    $service->recoverMissingSessions(25);
    expect((string) InventoryLevel::sum('quantity'))->toBe('2');
    $this->travel(46)->minutes();
    $service->recoverMissingSessions(25);
    $this->travel(3)->minutes();
    $service->recoverMissingSessions(25);
    expect(Checkout::where('status', 'cancelled')->count())->toBe(2)->and($checkout->fresh()->failure_code)->toBe('stripe_session_review')
        ->and(StockReservation::whereNotNull('released_at')->count())->toBe(2)->and((string) InventoryLevel::sum('quantity'))->toBe('4');
    Http::assertNothingSent();
});

test('reviewed Connect payments protect the source, maker, amount and single transfer after a lost response', function (string $scenario) {
    $f = nativeMarketFixture();
    $dest = 'acct_makerfixture';
    config(['services.stripe.secret' => 'sk_live_native_fixture', 'marketplace.stripe_live_verified' => true,
        'commercial.billing_readiness.tenant_payments.connect_webhooks_verified' => true, 'tenant_payments.stripe_direct_webhooks_verified' => true,
        'marketplace.supplier_transfers' => ['enabled' => true, 'secret' => 'rk_live_merchantfixture', 'accounts' => [$f['maker']->id => $dest]]]);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'stripe_test_store_id' => $f['store']->id, 'stripe_test_account_id' => $f['account']->provider_account_id]]);
    $sent = 0;
    $transfer = null;
    $stripe = function ($request) use ($scenario, $dest, $f, &$sent, &$transfer) {
        expect($request->header('Authorization'))->toBe(['Bearer rk_live_merchantfixture']);
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => $scenario === 'wrong merchant' ? 'acct_wrong' : 'acct_marketsfixture', 'country' => 'US']);
        }
        if ($path === '/v1/accounts/'.$dest) {
            return Http::response(['id' => $dest, 'country' => 'US', 'capabilities' => ['transfers' => 'active'], 'payouts_enabled' => true,
                'metadata' => ['marketplace_maker_id' => $scenario === 'wrong maker' ? '0' : (string) $f['maker']->id]]);
        }
        expect($path)->toBe('/v1/transfers');
        if ($request->method() === 'GET') {
            expect($request['transfer_group'])->toBe($transfer['transfer_group']);

            return Http::response(['data' => [$transfer], 'has_more' => false]);
        }
        expect($request->header('Idempotency-Key'))->not->toBeEmpty()
            ->and((int) $request['amount'])->toBe(4925)->and($request['destination'])->toBe($dest);
        $sent++;
        $transfer = ['id' => 'tr_example', 'destination' => $dest, 'amount' => 4925, 'currency' => 'usd', 'livemode' => true,
            'reversed' => false, 'amount_reversed' => 0, 'transfer_group' => $request['transfer_group']];

        return $scenario === 'lost response' ? Http::response([], 503) : Http::response($transfer);
    };
    nativeMarketFake($f, transfers: $stripe);
    $order = app(MarketplaceNativeCheckout::class)->reconcile(historicDirectMerchantCheckout($this, $f));
    $order->lines()->update(['fulfilled_at' => now()]);
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    $orders->releaseEarnings($order->fresh());
    $statement = $orders->statement($f['maker']->id, 1);
    $orders->approveStatement($statement, 1);
    $service = app(\App\Services\Marketplace\MarketplaceSupplierTransfers::class);
    $send = fn () => $service->send($statement->fresh(), 1, 4925, $dest);
    $error = \Symfony\Component\HttpKernel\Exception\HttpException::class;
    expect(fn () => $service->send($statement->fresh(), 1, 4926, $dest))->toThrow($error);
    if ($scenario === 'confirmed') {
        expect(fn () => $service->send($statement->fresh(), 1, 4925, $dest, true))->toThrow($error)
            ->and($sent)->toBe(0);
    }
    if ($scenario !== 'confirmed') {
        expect($send)->toThrow($error)->and($statement->fresh()->status)->toBe('approved');
        if ($scenario !== 'lost response') {
            expect($sent)->toBe(0)->and($service::attempt($statement))->toBeNull();

            return;
        }
        expect(fn () => $orders->recordPayment($statement, 1, 'MANUAL', 4925))->toThrow($error);
    }
    $service->send($statement->fresh(), 1, 4925, $dest, $scenario === 'lost response');
    expect($statement->fresh()->status)->toBe('paid')->and($statement->fresh()->bank_reference)->toBe('tr_example')
        ->and($send)->toThrow($error)->and($sent)->toBe(1);
})->with(['confirmed', 'lost response', 'wrong merchant', 'wrong maker']);

test('pickup by confirmed name requires current grant, ready status and an owner attestation, with no name in the audit', function (): void {
    $state = [];
    [$f, $order, $line, $record, $location, $buyer] = nativeEventPickup($this, $state);
    // The sandbox provider produces a test order. Use its isolated paid data as a buyer-visible fixture.
    $order->update(['test_mode' => false]);
    $shop = $f['maker']->id;
    $host = 'https://marketsandmakers.test';
    $handoff = $host.'/maker/'.$shop.'/orders/'.$line->id;
    $thread = $host.'/account/orders/'.$order->id.'/shops/'.$shop.'/contact?inline=1';
    $buyerPage = $host.'/account/orders';
    $asBuyer = fn () => $this->withSession(['marketplace_identity' => $buyer->id]);
    $asMaker = fn () => $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $consent = fn (array $more = []) => $asBuyer()->post($thread, $more + ['action' => 'contact', 'request_id' => (string) Str::uuid(),
        'permission' => '1', 'name' => 'Ana Smith']);
    $collect = fn (array $more = []) => $asMaker()->post($handoff, $more + ['uuid' => (string) Str::uuid(), 'action' => 'collected',
        'collector_name' => '  ANA   Smith  ', 'pickup_method' => 'name', 'name_confirmed' => '1']);
    $consent()->assertOk()->assertSee('Code required');
    $collect()->assertUnprocessable();
    $asMaker()->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'ready'])->assertRedirect();
    $collect()->assertUnprocessable();
    $code = app(\App\Services\Marketplace\MarketplaceFulfillment::class)->pickupCode($line);
    $shortcut = $buyerPage.'/'.$order->id.'?pickup='.$line->id.'#pickup-item-'.$line->id;
    $asBuyer()->get($buyerPage)->assertOk()->assertSee($shortcut, false)->assertDontSee($code);
    $asBuyer()->get($shortcut)->assertOk()->assertSee($code);
    $consent(['authorize_name' => '1'])->assertOk()->assertSee('Name or code');
    $asMaker()->get($host.'/maker/'.$shop.'?tab=pickups')->assertOk()->assertSee('Use confirmed name instead')->assertDontSee($code);
    $collect(['collector_name' => 'Ana'])->assertUnprocessable();
    $collect(['pickup_code' => 'INVALID'])->assertUnprocessable();
    $asMaker()->post($handoff, ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'collector_name' => 'Ana Smith',
        'pickup_method' => 'name'])->assertUnprocessable();
    $asBuyer()->post($thread, ['action' => 'remove', 'request_id' => (string) Str::uuid()])->assertOk();
    $collect()->assertUnprocessable();
    expect($line->fresh()->fulfillment_status)->toBe('ready');
    $consent(['authorize_name' => '1'])->assertOk();
    $collect()->assertRedirect();
    $collect()->assertRedirect();
    expect($record->fresh()->status)->toBe('collected')
        ->and($record->fresh()->private_details['method'])->toBe('name')
        ->and($record->fresh()->collected_by)->toBe($f['identity']->id);
    $audit = \App\Models\Marketplace\Audit::where('action', 'pickup.name_verified')->sole();
    expect($audit->identity_id)->toBe($f['identity']->id)
        ->and($audit->getRawOriginal('details'))->not->toContain('Smith')->not->toContain($code);
    $asBuyer()->get($buyerPage)->assertDontSee('Show pickup code');
    $asBuyer()->get($shortcut)->assertOk()->assertSeeText('Pickup code no longer available.')->assertDontSee($code);
});

/** End-to-end app exercise, with explicit provider doubles for the two external APIs. */
function marketCardSetup(): array
{
    $f = nativeMarketFixture();
    config(['marketplace.stripe_platform' => [
        'enabled' => true, 'account_id' => 'acct_marketsfixture', 'secret' => 'sk_test_marketfixture',
        'webhook_secret' => 'whsec_marketfixture', 'live' => false, 'manual_cards' => true,
        'publishable_key' => 'pk_test_fictional',
    ]]);
    $address = sellerPilotFixture($f);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'promotion_bps' => 0]]);
    $second = Maker::create(['name' => 'Juniper shop', 'slug' => 'juniper-shop', 'story' => 'Ceramics', 'city' => 'Easley', 'status' => 'approved']);
    $other = $f['listing']->replicate()->fill(['maker_id' => $second->id, 'title' => 'Juniper vase', 'slug' => 'juniper-vase', 'price_cents' => 3000]);
    $other->save();
    RateAcceptance::create(['maker_id' => $second->id, 'identity_id' => $f['identity']->id, 'rate_id' => $f['rate']->id]);
    app(MarketplaceCatalog::class)->allocate($other, 2, 'eb:shipping:'.$second->id, (string) Str::uuid(), null, $f['identity']);
    sellerPilotFixture(['maker' => $second, 'listing' => $other]);
    $state = (object) ['intent' => [], 'quotes' => [], 'parcels' => 0, 'captures' => 0, 'voids' => 0, 'refunds' => [], 'reversals' => 0, 'lost' => false, 'tax_failure' => false];
    Http::fake(function ($request) use ($state) {
        if (parse_url($request->url(), PHP_URL_HOST) === 'forest-fixture.myshopify.com') {
            return \Tests\Support\MarketplaceShopifyFixture::reply($request);
        }
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v2/shipments') {
            $n = ++$state->parcels;

            return Http::response(['mode' => 'test', 'id' => 'shp_box'.$n, 'rates' => [['carrier' => 'FedEx', 'currency' => 'USD',
                'carrier_account_id' => 'ca_pilot', 'rate' => '6.00', 'service' => 'FEDEX_GROUND', 'delivery_days' => 3, 'id' => 'rate_standard'.$n]]]);
        }
        expect($request->header('Authorization'))->toBe(['Bearer sk_test_marketfixture']);
        if ($path === '/v1/account') {
            return Http::response(['id' => 'acct_marketsfixture', 'country' => 'US']);
        }
        if ($path === '/v1/tax/calculations') {
            if ($state->tax_failure) {
                return Http::response([], 503);
            }
            $id = 'taxcalc_'.count($state->quotes);
            $items = collect($request['line_items'])->map(fn ($line) => [...$line, 'id' => 'tax_li_'.$line['reference'],
                'amount' => (int) $line['amount'], 'quantity' => (int) $line['quantity'], 'amount_tax' => (int) round($line['amount'] * .07)]);
            $shipping = (int) ($request['shipping_cost']['amount'] ?? 0);
            $total = $shipping + $items->sum('amount');
            $state->quotes[$id] = ['id' => $id, 'livemode' => false, 'currency' => 'usd', 'expires_at' => now()->addDay()->timestamp,
                'amount_total' => (int) round($total * 1.07), 'shipping_cost' => ['amount' => $shipping, 'amount_tax' => (int) round($shipping * .07)],
                'line_items' => ['data' => $items->all(), 'has_more' => false]];

            return Http::response($state->quotes[$id]);
        }
        if ($path === '/v1/tax/transactions/create_from_calculation') {
            return Http::response([...$state->quotes[$request['calculation']], 'reference' => $request['reference'], 'type' => 'transaction', 'id' => 'tax_final']);
        }
        if ($path === '/v1/tax/transactions/create_reversal') {
            $state->reversals++;
            expect($request['original_transaction'])->toBe('tax_final')->and((int) $request['line_items'][0]['amount'])->toBe(-3000)
                ->and((int) $request['line_items'][0]['amount_tax'])->toBe(-210);

            return Http::response(['id' => 'tax_return', 'type' => 'reversal', 'reference' => $request['reference'], 'livemode' => false, 'reversal' => ['original_transaction' => 'tax_final'],
                'currency' => 'usd', 'line_items' => ['has_more' => false, 'data' => [['amount' => -3000, 'amount_tax' => -210, 'reversal' => ['original_line_item' => $request['line_items'][0]['original_line_item']]]]]]);
        }
        if ($path === '/v1/customers') {
            $state->customers[] = $request;
            if (! empty($state->customerUnavailable)) {
                return Http::response([], 503);
            }

            return Http::response(['id' => 'cus_member'.count($state->customers), 'livemode' => false, 'metadata' => $request['metadata']]);
        }
        if ($path === '/v1/customer_sessions') {
            $state->sessions[] = $request;
            if (! empty($state->sessionUnavailable)) {
                return Http::response([], 503);
            }

            return Http::response(['customer' => $state->sessionOwner ?? $request['customer'], 'livemode' => $state->sessionLive ?? false,
                'components' => ['payment_element' => ['enabled' => true,
                    'features' => array_replace($request['components']['payment_element']['features'], $state->sessionChanges ?? [])]],
                'expires_at' => now()->addMinutes(10)->timestamp, 'client_secret' => 'cuss_fixture_secret_'.count($state->sessions)]);
        }
        if ($path === '/v1/payment_intents') {
            expect($request['capture_method'])->toBe('manual');
            $state->intent = [...$request->data(), 'amount' => (int) $request['amount'], 'id' => 'pi_order', 'client_secret' => 'pi_order_secret_test',
                'status' => 'requires_payment_method', 'livemode' => false];

            return Http::response($state->intent);
        }
        if ($path === '/v1/payment_intents/pi_order/capture') {
            // These manual PaymentIntents have a single capture. Stripe rejects even final_capture=true.
            expect($request->data())->not->toHaveKey('final_capture')
                ->and($request->header('Idempotency-Key'))->toBe(['mm-capture-'.$state->intent['metadata']['marketplace_checkout']]);
            if (! empty($state->captureUnavailable)) {
                return Http::response([], 503);
            }
            $state->captures++;
            $amount = (int) $request['amount_to_capture'];
            $state->intent['latest_charge'] = [...$state->intent['latest_charge'], 'captured' => true, 'amount_captured' => $amount, 'balance_transaction' => ['fee' => 193]];
            $state->intent = [...$state->intent, 'status' => 'succeeded', 'amount_received' => $amount, 'amount_capturable' => 0];
            if ($state->lost) {
                throw new \Illuminate\Http\Client\ConnectionException('Lost response');
            }
        }
        if ($path === '/v1/payment_intents/pi_order/cancel') {
            $state->voids++;
            $state->intent['status'] = 'canceled';
        }
        if (str_starts_with($path, '/v1/payment_intents/pi_order')) {
            return Http::response($state->intent);
        }
        if ($path === '/v1/refunds') {
            if ($request->method() === 'POST') {
                $state->refunds[] = [...$request->data(), 'id' => 're_case', 'amount' => (int) $request['amount'], 'currency' => 'usd', 'status' => $state->refundStatus ?? 'succeeded'];

                return Http::response($state->refunds[0]);
            }

            return Http::response(['data' => $state->refunds, 'has_more' => false]);
        }
        if (isset($state->recipients)) {
            if ($path === '/v1/tax/settings') {
                return Http::response(['livemode' => false, 'status' => 'active', 'head_office' => ['address' => ['country' => 'US']], 'defaults' => ['tax_code' => 'txcd_99999999']]);
            }
            $destination = $request->header('Stripe-Account')[0] ?? null;
            if (str_starts_with($path, '/v2/core/accounts/')) {
                $id = basename($path);

                return Http::response(['id' => $id, 'object' => 'v2.core.account', 'livemode' => false, 'dashboard' => 'express',
                    'identity' => ['country' => 'us'], 'applied_configurations' => ['recipient'],
                    'defaults' => ['currency' => 'usd', 'responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application', 'requirements_collector' => 'stripe']],
                    'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => [
                        'stripe_transfers' => ['status' => 'active'], 'payouts' => ['status' => 'active'],
                    ]]]], 'metadata' => $state->recipients[$id], 'requirements' => ['entries' => []]]);
            }
            if ($path === '/v1/transfers' && $request->method() === 'POST') {
                $destination = $request['destination'];
                expect($request->hasHeader('Idempotency-Key'))->toBeTrue()->and($state->transfers)->not->toHaveKey($destination);
                $transfer = ['id' => 'tr_'.substr($destination, 5), 'destination_payment' => 'py_'.substr($destination, 5),
                    'created' => now()->timestamp, 'livemode' => false, 'amount' => (int) $request['amount'], 'destination' => $destination,
                    'amount_reversed' => 0, 'reversed' => false, 'transfer_group' => $request['transfer_group'], 'currency' => 'usd'];
                $state->transfers[$destination] = $transfer;

                return Http::response($transfer);
            }
            if ($path === '/v1/transfers/tr_mugs' && $request->method() === 'GET') {
                return Http::response($state->transfers['acct_mugs']);
            }
            if (in_array($path, ['/v1/payouts', '/v1/balance_transactions'], true)) {
                expect($request->method())->toBe('GET')
                    ->and($destination)->toBeIn(['acct_mugs', 'acct_vases'])
                    ->and($request->header('Stripe-Account'))->toBe([$destination]);
                $maker = substr($destination, 5);
                $transfer = $state->transfers[$destination];
                $unrelated = 'po_other'.$maker;
                $matching = 'po_'.$maker;
                if ($path === '/v1/payouts') {
                    $batch = ['object' => 'payout', 'created' => $transfer['created'], 'currency' => 'usd', 'livemode' => false,
                        'type' => 'bank_account', 'automatic' => true, 'reconciliation_status' => 'completed', 'status' => 'paid'];
                    // Find one match on page two and require a complete scan after the other match on page one.
                    [$first, $second] = $maker === 'mugs' ? [$unrelated, $matching] : [$matching, $unrelated];
                    $cursor = $request['starting_after'] ?? null;
                    expect($cursor)->toBeIn([null, $first]);

                    return Http::response(['has_more' => $cursor === null, 'data' => [
                        [...$batch, 'id' => $cursor === null ? $first : $second],
                    ]]);
                }
                // Each unrelated batch has the right amount but belongs to another payment.
                expect($request['payout'])->toBeIn([$unrelated, $matching]);
                $state->batches[$destination][] = $request['payout'];
                $source = $request['payout'] === $matching ? $transfer['destination_payment'] : 'py_other'.$maker;

                return Http::response(['has_more' => false, 'data' => [[
                    'amount' => $transfer['amount'], 'currency' => 'usd', 'source' => $source,
                ]]]);
            }

            return Http::response(match ($path) {
                '/v1/balance_settings' => ['object' => 'balance_settings', 'payouts' => ['schedule' => ['interval' => 'daily'], 'status' => 'enabled']],
                '/v1/disputes' => ['has_more' => false, 'data' => []],
                '/v1/balance' => $state->balance ?? ['livemode' => false, 'available' => [['amount' => 20000, 'currency' => 'usd']]],
            });
        }
        throw new RuntimeException('Unexpected API '.$path);
    });

    return compact('f', 'address', 'other', 'state');
}

function marketCardFixture($test, int $count = 1, bool $pilot = false): array
{
    extract(marketCardSetup());
    if ($pilot) {
        marketPilotBuyer($test, $f, $other);
    }
    $base = 'https://marketsandmakers.test';
    foreach ([[$f['listing'], $count], [$other, 1]] as [$listing,$quantity]) {
        $test->post($base.'/cart/add', ['listing_id' => $listing->id, 'quantity' => $quantity, 'group' => 'shipping'])->assertRedirect('/cart');
    }
    $test->post($base.'/cart/shipping', $address)->assertRedirect('/cart#shipping');
    $uuid = $test->get($base.'/cart')->viewData('quote')['uuid'];
    $url = $base.'/checkout/'.$uuid;
    $test->post($base.'/checkout', ['group' => 'shipping', 'uuid' => $uuid, 'speed' => 'ground'])->assertRedirect('/checkout/'.$uuid);
    $checkout = Checkout::firstOrFail();

    return compact('checkout', 'url', 'state', 'other', 'f');
}

function marketCardAuthorize(object $state): void
{
    $state->intent = [...$state->intent, 'status' => 'requires_capture', 'amount_capturable' => $state->intent['amount'],
        'latest_charge' => ['id' => 'ch_order', 'currency' => 'usd', 'payment_intent' => 'pi_order', 'amount' => $state->intent['amount'], 'created' => now()->timestamp, 'payment_method_details' => ['card' => ['capture_before' => now()->addDays(5)->timestamp]],
            'billing_details' => ['email' => 'buyer@example.test', 'name' => 'Example Buyer']]];
}

function marketCardRecipients(array $f, Listing $other): array
{
    $recipients = [];
    $second = Identity::create(['email' => 'juniper@example.test', 'active' => true]);
    Membership::create(['maker_id' => $other->maker_id, 'identity_id' => $second->id, 'role' => 'owner', 'active' => true]);
    foreach ([[$f['maker']->id, $f['identity']->id, 'acct_mugs'], [$other->maker_id, $second->id, 'acct_vases']] as [$maker, $owner, $account]) {
        $recipients[$account] = ['marketplace_maker_id' => (string) $maker, 'marketplace_platform_id' => 'acct_marketsfixture', 'marketplace_mode' => 'test'];
        \App\Models\Marketplace\Operation::create(['kind' => 'mm_maker_recipient', 'subject_id' => $maker, 'status' => 'ready',
            'uuid' => \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL, "mm:recipient:test:acct_marketsfixture:{$maker}")->toString(),
            'payload' => ['owner_id' => $owner, 'api_family' => 'accounts_v2', 'api_version' => \App\Services\Billing\TenantStripeConnectionService::ACCOUNTS_V2_VERSION,
                'request' => ['metadata' => $recipients[$account]]], 'result' => ['account' => $account]]);
    }

    return $recipients;
}

function marketPilotReviewFixture(): void
{
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'guest_checkout' => false, 'shipping' => false,
        'pilot_review' => ['scope' => MarketplacePilotReview::current()->scope, 'access' => true, 'delivery' => true]]]);
}

function marketPilotBuyer($test, array $f, Listing $other, ?object $state = null): Identity
{
    $recipients = marketCardRecipients($f, $other);
    if ($state) {
        $state->recipients = $recipients;
    }
    $buyer = Identity::create(['email' => 'invited@example.test', 'active' => true]);
    config([
        'marketplace.stripe_platform.pilot_buyer_ids' => (string) $buyer->id,
        'marketplace.stripe_platform.pilot_maker_listings' => $f['maker']->id.':'.$f['listing']->id.','.$other->maker_id.':'.$other->id,
        'marketplace.stripe_platform.pilot_gross_cap_cents' => 40000,
    ]);
    $test->withSession(['marketplace_identity' => $buyer->id]);
    marketPilotReviewFixture();

    return $buyer;
}

test('an invited checkout requires the operator to review invited access instead of guest purchases', function () {
    extract(marketCardSetup());
    marketPilotBuyer($this, $f, $other);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'guest_checkout' => true, 'shipping' => true, 'pilot_review' => null]]);
    $blockers = app(MarketplaceNativeCheckout::class)->blockers(beforeLaunch: true);
    expect($blockers)->toContain('Verify invited shoppers and blocked guest checkout.')
        ->and($blockers)->toContain('Approve delivery for the current pilot.');
    Http::assertNothingSent();
});

test('dedicated live checkout always requires explicit pilot lists independently of its gross cap', function () {
    $pilot = app(\App\Services\Marketplace\MarketplacePilotAccess::class);
    config(['marketplace.stripe_platform' => ['enabled' => true, 'live' => true, 'manual_cards' => true]]);
    expect($pilot->active())->toBeTrue()->and($pilot->configured())->toBeFalse();
    config(['marketplace.stripe_platform.pilot_gross_cap_cents' => 40000]);
    expect($pilot->active())->toBeTrue()->and($pilot->configured())->toBeFalse();
    config(['marketplace.stripe_platform.pilot_buyer_ids' => '15,16', 'marketplace.stripe_platform.pilot_maker_listings' => '3:12,4:45']);
    expect($pilot->configured())->toBeFalse();
    config(['marketplace.stripe_platform.pilot_payout_maker_ids' => '3,4']);
    expect($pilot->configured())->toBeTrue();
    config(['marketplace.checkout_provider' => 'shopify']);
    expect($pilot->active())->toBeFalse();
    Http::assertNothingSent();
});

test('native card pilot rejects uninvited and stale bags before quoting, creating an intent or reserving stock', function (string $case) {
    extract(marketCardSetup());
    $base = 'https://marketsandmakers.test';
    foreach ([$f['listing'], $other] as $listing) {
        $this->post($base.'/cart/add', ['listing_id' => $listing->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    }
    $buyer = marketPilotBuyer($this, $f, $other);
    $items = config('marketplace.stripe_platform.pilot_maker_listings');
    $first = $f['maker']->id.':'.$f['listing']->id;
    match ($case) {
        'guest' => $this->withSession(['marketplace_identity' => null]),
        'wrong buyer' => $this->withSession(['marketplace_identity' => $f['identity']->id]),
        'deactivated' => $buyer->update(['active' => false]),
        'wrong maker' => config(['marketplace.stripe_platform.pilot_maker_listings' => $first.','.$f['maker']->id.':'.$other->id]),
        'mixed' => config(['marketplace.stripe_platform.pilot_maker_listings' => $first]),
        'excluded payout maker' => config(['marketplace.stripe_platform.pilot_payout_maker_ids' => (string) $f['maker']->id]),
        'missing buyer list' => config(['marketplace.stripe_platform.pilot_buyer_ids' => null]),
        'malformed' => config(['marketplace.stripe_platform.pilot_maker_listings' => $items.',1:*']),
        'malformed buyer' => config(['marketplace.stripe_platform.pilot_buyer_ids' => $buyer->id.',02']),
        'disabled platform' => config(['marketplace.stripe_platform.enabled' => false]),
        'manual cards off' => config(['marketplace.stripe_platform.manual_cards' => false]),
        'wrong key mode' => config(['marketplace.stripe_platform.publishable_key' => 'pk_live_fixture']),
        'missing key' => config(['marketplace.stripe_platform.publishable_key' => '']),
        'owner inactive' => Membership::where('maker_id', $other->maker_id)->update(['active' => false]),
        'missing recipient' => \App\Models\Marketplace\Operation::where('kind', 'mm_maker_recipient')->where('subject_id', $other->maker_id)->delete(),
        'shared recipient' => \App\Models\Marketplace\Operation::where('kind', 'mm_maker_recipient')->where('subject_id', $other->maker_id)->sole()->update(['result' => ['account' => 'acct_mugs']]),
        'missing listing' => $this->withSession(['marketplace_cart' => [...session('marketplace_cart'), 'gone' => ['listing_id' => 99999, 'quantity' => 1, 'group' => 'shipping']]]),
    };
    $this->get($base.'/cart')->assertOk()->assertDontSee('action="/cart/shipping"', false);
    $this->postJson($base.'/cart/shipping', $address)->assertUnprocessable();
    $this->postJson($base.'/checkout', ['uuid' => (string) Str::uuid(), 'speed' => 'ground', 'group' => 'shipping',
        'email' => $buyer->email, 'identity_id' => $buyer->id])->assertUnprocessable();
    expect(StockReservation::count())->toBe(0)->and(Checkout::count())->toBe(0);
    Http::assertNothingSent();
})->with(['guest', 'wrong buyer', 'deactivated', 'wrong maker', 'mixed', 'excluded payout maker', 'missing buyer list', 'malformed', 'malformed buyer', 'disabled platform', 'manual cards off', 'wrong key mode', 'missing key', 'owner inactive', 'missing recipient', 'shared recipient', 'missing listing']);

test('native card pilot stops stale form, direct-link and retry after eligibility changes', function (string $case) {
    extract(marketCardFixture($this, pilot: true));
    $this->get($url)->assertOk()->assertSee('Secure checkout')->assertSee('invited@example.test');
    $recheck = $url.'/check-access';
    match ($case) {
        'disabled' => config(['marketplace.checkout_enabled' => false]),
        'removed' => config(['marketplace.stripe_platform.pilot_buyer_ids' => '']),
        'expanded invitations' => config(['marketplace.stripe_platform.pilot_buyer_ids' => config('marketplace.stripe_platform.pilot_buyer_ids').',99999']),
        'expanded delivery' => config(['marketplace.stripe_platform.event_cards' => true]),
        'reset' => config(['marketplace.stripe_platform.pilot_buyer_ids' => null, 'marketplace.stripe_platform.pilot_maker_listings' => null]),
        'revised' => $other->increment('revision'),
        'seller suspended' => $f['maker']->update(['status' => 'pending']),
        'shipping revoked' => config(['marketplace.seller_checks' => true]),
        'terms revoked' => RateAcceptance::where('maker_id', $other->maker_id)->delete(),
        'recipient paused' => \App\Models\Marketplace\Operation::where('kind', 'mm_maker_recipient')->where('subject_id', $other->maker_id)->update(['status' => 'pending']),
        'owner revoked' => Membership::where('maker_id', $other->maker_id)->update(['active' => false]),
        'payout removed' => config(['marketplace.stripe_platform.pilot_payout_maker_ids' => (string) $other->maker_id]),
        'item removed' => config(['marketplace.stripe_platform.pilot_maker_listings' => $other->maker_id.':'.$other->id]),
        'signed out' => $this->withSession(['marketplace_identity' => null]),
        'different buyer' => $this->withSession(['marketplace_identity' => $f['identity']->id]),
    };
    if (in_array($case, ['signed out', 'different buyer'], true)) {
        $this->get($url)->assertNotFound();
        $this->postJson($recheck)->assertNotFound();
    } else {
        $this->get($url)->assertOk()->assertSee('Checkout paused')->assertDontSee('pi_order_secret_test');
        $this->getJson($url)->assertJsonPath('card_state', 'paused');
        $this->postJson($recheck)->assertConflict();
    }
    $this->postJson('https://marketsandmakers.test/checkout', ['uuid' => $checkout->uuid, 'speed' => 'ground', 'group' => 'shipping'])->assertClientError();
    expect(Checkout::count())->toBe(1)->and($checkout->fresh()->provider_cart)->not->toHaveKey('pilot_approvals');
    marketCardAuthorize($state);
    app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($checkout->refresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
})->with(['disabled', 'removed', 'expanded invitations', 'expanded delivery', 'reset', 'revised', 'seller suspended', 'shipping revoked', 'terms revoked', 'recipient paused', 'owner revoked', 'payout removed', 'item removed', 'signed out', 'different buyer']);

test('the last reserved pickup unit stays locked in its group and a disabled location stops payment', function () {
    extract(marketCardSetup());
    config(['marketplace.market_reminders' => true]);
    $base = 'https://marketsandmakers.test';
    marketPilotBuyer($this, $f, $other);
    $pickup = \App\Models\Marketplace\PickupLocation::create([
        'name' => 'Market tent', 'address' => '100 Example Market Street, Easley, SC', 'instructions' => 'Ask for your order.',
        'tax_address' => ['line1' => '100 Example Market Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'],
        'shopify_location_gid' => 'eb:pickup:fixture', 'active' => true,
    ]);
    $group = 'pickup:'.$pickup->id;
    foreach ([$f['listing'], $other] as $item) {
        $item->update(['pickup_location_ids' => [$pickup->id]]);
        app(MarketplaceCatalog::class)->allocate($item->fresh(), 1, 'eb:'.$group, (string) Str::uuid(), null, $f['identity']);
        $this->post($base.'/cart/add', ['listing_id' => $item->id, 'quantity' => 1, 'group' => $item->is($other) ? 'shipping' : $group])->assertRedirect('/cart');
    }
    marketPilotReviewFixture();
    $cart = session('marketplace_cart');
    $before = $this->get($base.'/cart')->assertDontSee('data-pickup-attendance')->viewData('delivery')['items'];
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('Secure checkout')->assertDontSee('data-pickup-attendance');
    $this->postJson($url.'/check-access')->assertOk();
    $after = $this->get($base.'/cart')->assertOk()->assertDontSee('selection changed or sold out')->viewData('delivery')['items'];
    foreach (array_keys($cart) as $key) {
        expect($after[$key]['options'])->toBe([])->and($after[$key]['review'])->toBeFalse();
        $this->postJson($base.'/cart/delivery', ['choice' => $before[$key]['options'][0]['token']])->assertUnprocessable();
    }
    expect(session('marketplace_cart'))->toBe($cart);
    $pickup->update(['active' => false]);
    $this->postJson($url.'/check-access')->assertConflict();
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    expect(Checkout::sole()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
});

test('Shop Pay and PayPal show the signed event pickup window before approval only for market pickup', function () {
    config(['marketplace.market_reminders' => true, 'marketplace.basket_design_preview' => true]);
    request()->setLaravelSession(app('session.store'));
    $pickup = ['name' => 'Spring market', 'address' => '100 Example Street', 'instructions' => 'Ask at the tent.'];
    $terms = ['market_id' => 11, 'market' => $pickup['name'], 'address' => $pickup['address'],
        'starts_at' => '2027-04-10T14:00:00+00:00', 'ends_at' => '2027-04-11T20:00:00+00:00', 'timezone' => 'America/New_York'];
    $line = ['title' => 'Trimmer', 'quantity' => 1, 'net_unit_cents' => 1200, 'pickup_terms' => $terms];
    $checkout = new Checkout(['uuid' => Str::uuid(), 'group_key' => 'pickup:8', 'status' => 'paypal_ready',
        'snapshot' => ['pickup' => $pickup, 'lines' => [$line, $line]]]);
    $wallet = ['checkout' => $checkout, 'shopId' => 'fixture', 'clientId' => 'fixture', 'testMode' => true,
        'initial' => [], 'errors' => new Illuminate\Support\ViewErrorBag];
    foreach (['marketplace.wallet', 'marketplace.paypal'] as $view) {
        $checkout->group_key = 'pickup:8';
        $page = $this->view($view, $wallet)->assertSee('Spring market')->assertSee('100 Example Street')
            ->assertSeeInOrder(['Sat, Apr 10 · 10:00 am', 'Sun, Apr 11 · 4:00 pm EDT', 'email reminder'])
            ->assertDontSee('MARKETS AND MAKERS')->assertDontSee('name="share_name"', false);
        expect(substr_count((string) $page, 'data-pickup-attendance'))->toBe(1);
        $checkout->group_key = 'shipping';
        $this->view($view, $wallet)->assertDontSee('data-pickup-attendance');
    }
    Http::assertNothingSent();
});

test('an event checkout started one second before closing keeps its payment and cancellation windows', function (string $change) {
    $this->freezeSecond();
    extract(marketCardSetup());
    $buyer = marketPilotBuyer($this, $f, $other);
    $base = 'https://marketsandmakers.test';
    $pickup = \App\Models\Marketplace\PickupLocation::create([
        'name' => 'Spring market', 'address' => '100 Example Street', 'instructions' => 'Ask for your order.',
        'tax_address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'],
        'shopify_location_gid' => 'eb:pickup:fixture', 'active' => true,
    ]);
    $market = \App\Models\Marketplace\Market::create(['name' => $pickup->name, 'slug' => 'spring', 'address' => $pickup->address,
        'status' => 'published', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3),
        'timezone' => 'America/New_York', 'pickup_location_id' => $pickup->id, 'created_by' => 1, 'pickup_cutoff_at' => now()->addMinutes(45)->addSecond()]);
    $host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $claim = \App\Models\Marketplace\MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $market->id, 'status' => 'approved', 'requested_name' => $market->name]);
    \App\Models\Marketplace\PickupProgram::create(['market_id' => $market->id, 'organizer_assignment_id' => $claim->id, 'active' => true]);
    $market->makers()->attach($f['maker']->id, ['status' => 'approved']);
    $group = 'pickup:'.$pickup->id;
    $f['listing']->update(['pickup_location_ids' => [$pickup->id]]);
    marketPilotReviewFixture();
    $offer = \App\Models\Marketplace\PickupOffer::create(['market_id' => $market->id, 'listing_id' => $f['listing']->id, 'maker_id' => $f['maker']->id,
        'kind' => 'resellable', 'accepted_by' => $f['identity']->id, 'active' => true]);
    app(MarketplaceCatalog::class)->allocate($f['listing']->fresh(), 1, 'eb:'.$group, (string) Str::uuid(), null, $f['identity']);
    $product = $base.'/products/'.$f['listing']->slug;
    $this->get($product)->assertOk()->assertDontSee('data-pickup-attendance');
    config(['marketplace.market_reminders' => true, 'marketplace.basket_design_preview' => true]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $agreement = app(\App\Services\Marketplace\EventPickupOffers::class)->agreement($offer);
    $itemPage = $this->get($product)->assertOk()->assertSeeInOrder(['Spring market', 'email reminder', $agreement, 'I agree to these pickup terms.']);
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group,
        'agreement' => app(\App\Services\Marketplace\EventPickupOffers::class)->agreement($offer)])->assertRedirect('/cart');
    $bagPage = $this->get($base.'/cart')->assertOk()->assertSeeInOrder(['Spring market', 'email reminder', 'Secure checkout']);
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $row = Checkout::sole();
    $paymentPage = $this->get($url)->assertOk()->assertSee('basket-lockup')
        ->assertSeeInOrder([$pickup->address, $market->starts_at->copy()->timezone($market->timezone)->format('D, M j · g:i a'),
            'email reminder', 'Sharing your name is optional.', 'Place order'])
        ->assertDontSee('name="share_name"', false);
    $this->get($base.'/cart')->assertOk()->assertSee('email reminder');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        foreach (['product' => $itemPage, 'bag' => $bagPage, 'checkout' => $paymentPage] as $label => $page) {
            \Illuminate\Support\Facades\File::put($dir.'/pickup-'.$label.'.html', $page->getContent());
        }
    }
    config(['marketplace.market_reminders' => false, 'marketplace.basket_design_preview' => false]);
    $this->get($url)->assertOk()->assertDontSee('data-pickup-attendance');
    expect($row->expires_at->timestamp)->toBe(now()->addMinutes(15)->timestamp)
        ->and($row->snapshot['lines'][0]['pickup_terms'])->toHaveKey('booth_at_selection', 'Booth pending');
    $originalDeadline = $row->expires_at->timestamp;
    $this->travel(1)->second();
    $this->post($base.'/checkout', ['uuid' => (string) Str::uuid(), 'group' => $group])->assertUnprocessable();
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    expect(Checkout::sole()->expires_at->timestamp)->toBe($originalDeadline);
    $this->travel(898)->seconds();
    $this->get($url)->assertOk()->assertSee('Time to pay')->assertSee('00:01');
    $this->postJson($url.'/check-access')->assertOk();
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    expect($row->refresh()->status)->toBe('card_held')->and($row->provider_cart['cancel_until'])->toBe(now()->addMinutes(30)->timestamp);
    $this->travel(1799)->seconds();
    $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
    expect($state->captures)->toBe(0);
    $this->travel(1)->second();
    if (in_array($change, ['retry', 'lost response'], true)) {
        $state->captureUnavailable = $change === 'retry';
        $state->lost = $change === 'lost response';
        $this->artisan('marketplace:process-cards')->assertFailed()->run();
        $state->captureUnavailable = $state->lost = false;
        expect($row->fresh()->status)->toBe('card_capture');
    }
    match ($change) {
        'canceled', 'retry', 'lost response' => $market->update(['status' => 'cancelled']),
        'notice' => app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$market->id, $market->id,
            ['notice_type' => 'cancelled', 'notice_text' => 'Closed for weather.'], false),
        'moved' => $market->update(['address' => 'Other Street']),
        'shortened' => $market->update(['ends_at' => $market->ends_at->subHour()]),
        'extended' => $market->update(['ends_at' => $market->ends_at->addHour()]),
        'withdrawn' => $market->makers()->updateExistingPivot($f['maker']->id, ['status' => 'withdrawn']),
        'stale signature' => $row->update(['snapshot' => array_replace_recursive($row->snapshot, ['lines' => [['pickup_terms' => ['agreement' => str_repeat('a', 64)]]]])]),
        default => null,
    };
    $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
    $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
    if (! in_array($change, ['unchanged', 'extended', 'lost response'], true)) {
        expect($row->fresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)->and($state->captures)->toBe(0)
            ->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0)->and($state->refunds)->toBeEmpty();

        return;
    }
    $order = Order::sole();
    expect($state->captures)->toBe(1)->and($order->email_hash)->toBe(hash('sha256', $buyer->email))
        ->and(\App\Models\Marketplace\EventPickupLine::findOrFail($order->lines()->sole()->id)->market_id)->toBe($market->id);
})->with(['unchanged', 'extended', 'canceled', 'notice', 'moved', 'shortened', 'withdrawn', 'stale signature', 'retry', 'lost response']);

test('a card authorized at the payment deadline is voided once and the shopper keeps the bag', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    $bag = session('marketplace_cart');
    $this->travel(899)->seconds();
    $this->postJson($url.'/check-access')->assertOk();
    $this->travel(1)->second();
    marketCardAuthorize($state);
    app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
    expect($checkout->refresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and(session('marketplace_cart'))->toBe($bag)->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
});

function marketStudioPilot($test): array
{
    $test->freezeSecond();
    extract(marketCardSetup());
    $base = 'https://marketsandmakers.test';
    $tenant = Tenant::create(['name' => 'Forest Fixture', 'slug' => 'forest-fixture']);
    $f['maker']->update(['tenant_id' => $tenant->id, 'slug' => $tenant->slug, 'private_details' => ['delivery' => ['pickup' => true]]]);
    $f['listing'] = Listing::create(['maker_id' => $f['maker']->id, 'title' => 'Wick Trimmer', 'slug' => 'wick-trimmer',
        'category' => 'Home', 'description' => 'A trimmer', 'images' => ['https://fixture.example.test/photo.jpg'],
        'price_cents' => 1200, 'shipping' => false, 'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
    $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'Studio · Suite 8', 'address' => '100 Example Street', 'instructions' => 'Wait for pickup confirmation.',
        'active' => true, 'shopify_location_gid' => 'eb:studio', 'tax_address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29642', 'country' => 'US']]);
    $buyer = marketPilotBuyer($test, $f, $other, $state);
    config(['marketplace.stripe_platform.pilot_maker_listings' => $f['maker']->id.':'.$f['listing']->id,
        'marketplace.stripe_platform.pilot_payout_maker_ids' => (string) $f['maker']->id]);
    $shop = \Tests\Support\MarketplaceShopifyFixture::bind($f['maker'], $f['listing'], $pickup);
    $group = 'pickup:'.$pickup->id;

    return compact('f', 'other', 'buyer', 'pickup', 'shop', 'group', 'state', 'base');
}

test('a studio shopper can add directly from the featured item once without holding stock', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $shop->available = 5;
    $url = $base.'/shop/goods/'.$f['maker']->slug.'/trimmer';
    $this->withSession(['marketplace_identity' => $buyer->id]);
    $product = $this->get($url)->assertOk()->assertSee('Pick up at Studio')
        ->assertSee('Add to your bag')->assertSee('data-add-to-bag', false)->assertSee('Browse markets')
        ->assertDontSee('Shop this product')->assertDontSee('data-product-markets', false)
        ->assertDontSee('Ship to my door')->assertDontSee('Shop Pay');
    expect($product->headers->get('Cache-Control'))->toContain('no-store');
    expect(preg_match('/name="addition" value="([a-f0-9-]+)"/', $product->getContent(), $match))->toBe(1);
    $data = ['listing_id' => $f['listing']->id, 'quantity' => 2, 'group' => $group, 'addition' => $match[1]];
    $this->post($base.'/cart/add', $data)->assertRedirect('/cart');
    $this->post($base.'/cart/add', $data)->assertRedirect('/cart');
    $key = $f['listing']->id.':'.$group;
    expect(session('marketplace_cart')[$key]['quantity'])->toBe(2);
    $this->get($base.'/products/wick-trimmer')->assertOk()->assertSee('Add to your bag');
    $data['addition'] = (string) Str::uuid();
    $this->post($base.'/cart/add', $data)->assertRedirect('/cart');
    expect(session('marketplace_cart')[$key]['quantity'])->toBe(4)
        ->and($shop->deltas)->toBeEmpty()->and(Checkout::count())->toBe(0);
    $data['addition'] = (string) Str::uuid();
    $this->from($url)->post($base.'/cart/add', $data)->assertRedirect($url)->assertSessionHasErrors('quantity');
    expect(session('marketplace_cart')[$key]['quantity'])->toBe(4)->and($shop->deltas)->toBeEmpty();
});

test('direct pickup is hidden for an uninvited shopper, stale stock or changed price', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $url = $base.'/shop/goods/'.$f['maker']->slug.'/trimmer';
    $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()
        ->assertSee('Sign in with your invitation')->assertDontSee('data-add-to-bag', false);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($url)->assertOk()
        ->assertSee('invite-only')->assertDontSee('data-add-to-bag', false);
    $this->get($base.'/products/wick-trimmer')->assertOk()->assertDontSee('data-add-to-bag', false);
    $this->withSession(['marketplace_identity' => $buyer->id]);
    $shop->available = 0;
    $this->get($url)->assertOk()->assertSee('Sold out')->assertDontSee('data-add-to-bag', false);
    $shop->available = 1;
    $shop->override = ['product.status' => 'ARCHIVED'];
    $this->get($url)->assertOk()->assertDontSee('data-add-to-bag', false);
    $shop->override = [];
    $shop->write = false;
    $this->get($url)->assertOk()->assertDontSee('data-add-to-bag', false);
    $shop->write = true;
    $f['listing']->update(['price_cents' => 1300]);
    $this->get($url)->assertOk()->assertDontSee('data-add-to-bag', false);
    expect($shop->deltas)->toBeEmpty()->and(Checkout::count())->toBe(0);
});

test('maker delivery distinguishes studio inventory and a saved prep time from event settings', function () {
    extract(marketStudioPilot($this));
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $url = $base.'/maker/'.$f['maker']->id.'/delivery';
    $requests = Http::recorded()->count();
    $this->get($url)->assertOk()->assertSeeText('Studio pickup')->assertSeeText($pickup->name)
        ->assertSee('placeholder="Days" value=""', false)->assertSeeText('Market event settings');
    $this->get($url.'?step=review')->assertOk()->assertSeeText('Prep time not set')
        ->assertSeeText($pickup->instructions)->assertSeeText('Studio pickup · Shopify stock')
        ->assertDontSeeText(\App\Services\Marketplace\EventPickupPolicy::options(\App\Services\Marketplace\EventPickupPolicy::forMaker($f['maker'])));
    $this->get($url.'?step=items&listing='.$f['listing']->id)->assertOk()->assertSeeText('Studio pickup')
        ->assertSeeText('Manage stock in Shopify')->assertDontSeeText('Manage stock in Everbranch')
        ->assertDontSeeText('Market dates')->assertDontSee('id="stock"', false);
    $f['maker']->update(['private_details' => ['delivery' => ['pickup' => true, 'processing_days' => 0]]]);
    $this->get($url)->assertOk()->assertSee('placeholder="Days" value="0"', false);
    $this->get($url.'?step=review')->assertOk()->assertSeeText('Same day');
    $pickup->update(['active' => false]);
    $this->get($url.'?step=items&listing='.$f['listing']->id)->assertOk()
        ->assertDontSeeText($pickup->name)->assertDontSeeText('Studio pickup');
    expect(Http::recorded()->count())->toBe($requests)->and($shop->deltas)->toBeEmpty();
});

test('studio pilot review needs fresh operator checks when narrowing, expanding, and leaving the pilot', function () {
    extract(marketStudioPilot($this));
    $review = MarketplacePilotReview::current();
    $native = app(MarketplaceNativeCheckout::class);
    expect($review->pickupGroup)->toBe($group)
        ->and($native->blockers())->toContain('Verify invited shoppers and blocked guest checkout.', 'Approve studio pickup for this item.');

    $hq = 'https://app.theeverbranch.test/marketplace/operations';
    $settings = $hq.'/settings';
    $form = [
        'promotion_subsidy_limit' => '0.00', 'promotion_percent' => '0', 'shipping_per_maker' => '0.00',
        'merchant_setup' => '1', 'tax' => '1', 'policies' => '1', 'shipping_policy' => 'Studio pickup only.',
        'return_policy' => 'Bring returns to the studio.', 'privacy_policy' => 'Private.', 'support_email' => 'help@example.test',
        'pilot_scope' => $review->scope, 'pilot_access' => '1', 'pilot_delivery' => '1',
    ];
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($owner)->post($settings, $form)->assertForbidden();
    $owner->tenants()->attach($f['tenant']->id, ['role' => 'owner', 'membership_active' => true]);
    $this->get($hq.'?tab=payments')->assertOk()->assertSee('Studio pickup only')
        ->assertSee('name="pilot_access"', false)->assertSee('name="pilot_delivery"', false)
        ->assertDontSee('name="guest_checkout"', false)->assertDontSee('name="shipping"', false);
    $this->post($settings, $form + ['guest_checkout' => '1', 'shipping' => '1'])->assertConflict();
    $this->post($settings, array_diff_key($form, ['pilot_delivery' => true]))->assertRedirect()->assertSessionHasNoErrors();
    expect($native->blockers())->toContain('Approve studio pickup for this item.');
    $this->post($settings, array_diff_key($form, ['pilot_access' => true, 'policies' => true]))->assertRedirect()->assertSessionHasNoErrors();
    expect($native->blockers())->toContain('Verify invited shoppers and blocked guest checkout.', 'Complete policies setup.');
    $this->post($settings, $form)->assertRedirect()->assertSessionHasNoErrors();
    expect($native->blockers())->toBeEmpty();
    $readiness = app(MarketplaceAccess::class)->settings()->readiness;
    expect($readiness['guest_checkout'])->toBeFalse()->and($readiness['shipping'])->toBeFalse();

    $this->withSession(['marketplace_identity' => $buyer->id]);
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('Secure checkout');
    config(['marketplace.stripe_platform.event_cards' => true]);
    expect(MarketplacePilotReview::current()->pickupGroup)->toBeNull()
        ->and($native->blockers())->toContain('Approve delivery for the current pilot.');
    $this->get($url)->assertOk()->assertSee('Checkout paused')->assertDontSee('pi_order_secret_test');
    $this->postJson($url.'/check-access')->assertConflict();
    $this->postJson($base.'/checkout', compact('uuid', 'group'))->assertClientError();
    expect($shop->deltas)->toBe([-1]);
    $this->post($settings, $form)->assertConflict();

    config(['marketplace.stripe_platform.pilot_buyer_ids' => null, 'marketplace.stripe_platform.pilot_maker_listings' => null]);
    expect(MarketplacePilotReview::current())->toBeNull()
        ->and($native->blockers())->toContain('Complete guest checkout setup.', 'Complete shipping setup.');
    $this->post($settings, $form)->assertConflict();
});

test('confirming a preparation time or changing the pickup tax address requires a new studio review', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $review = MarketplacePilotReview::current();
    $readiness = app(MarketplaceAccess::class)->settings()->readiness;
    expect($review->approved($readiness, 'delivery'))->toBeTrue();

    $prior = $f['maker']->private_details;
    $f['maker']->update(['private_details' => [...$prior, 'delivery' => [...$prior['delivery'], 'processing_days' => 2]]]);
    expect(MarketplacePilotReview::current()->approved($readiness, 'delivery'))->toBeFalse();
    $f['maker']->update(['private_details' => $prior]);
    expect(MarketplacePilotReview::current()->approved($readiness, 'delivery'))->toBeTrue();
    $pickup->update(['tax_address' => [...$pickup->tax_address, 'postal_code' => '29640']]);
    expect(MarketplacePilotReview::current()->approved($readiness, 'delivery'))->toBeFalse()
        ->and($shop->deltas)->toBeEmpty();
});

test('studio pilot review applies only to an exact active approved pickup item and payout maker', function () {
    extract(marketStudioPilot($this));
    $requests = Http::recorded()->count();
    marketPilotReviewFixture();
    $readiness = app(MarketplaceAccess::class)->settings()->readiness;
    foreach ([
        'marketplace.stripe_platform.pilot_maker_listings' => $f['maker']->id.':'.$f['listing']->id.','.$other->maker_id.':'.$other->id,
        'marketplace.stripe_platform.pilot_payout_maker_ids' => $f['maker']->id.','.$other->maker_id,
        'marketplace.shopify_stock_pilot' => null,
    ] as $key => $value) {
        $original = config($key);
        config([$key => $value]);
        $changed = MarketplacePilotReview::current();
        expect($changed->pickupGroup)->toBeNull()->and($changed->approved($readiness, 'delivery'))->toBeFalse();
        config([$key => $original]);
    }
    $pickup->update(['active' => false]);
    expect(MarketplacePilotReview::current()->pickupGroup)->toBeNull();
    $pickup->update(['active' => true]);
    $f['listing']->update(['shipping' => true]);
    expect(MarketplacePilotReview::current()->pickupGroup)->toBeNull();
    $f['listing']->update(['shipping' => false, 'pickup_location_ids' => [$pickup->id, $pickup->id + 1]]);
    expect(MarketplacePilotReview::current()->pickupGroup)->toBeNull();
    $f['listing']->update(['pickup_location_ids' => [$pickup->id], 'status' => 'pending']);
    expect(MarketplacePilotReview::current()->pickupGroup)->toBeNull();
    Http::assertSentCount($requests);
    expect($shop->deltas)->toBeEmpty();
});

test('renewed studio approval cannot reactivate a card form quoted for the previous tax address', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('Secure checkout');
    expect(Checkout::sole()->snapshot['pickup']['tax_address']['postal_code'])->toBe('29642');
    $pickup->update(['tax_address' => [...$pickup->tax_address, 'postal_code' => '29640']]);
    marketPilotReviewFixture();
    expect(app(MarketplaceNativeCheckout::class)->blockers())->toBeEmpty();
    $this->get($url)->assertOk()->assertSee('Checkout paused')->assertDontSee('pi_order_secret_test');
    $this->postJson($url.'/check-access')->assertConflict();
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertSessionHasErrors('checkout');
    // The worker examines open forms after one minute without a change.
    $this->travel(1)->minute();
    foreach ([1, 2] as $_) {
        $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
        $this->artisan('marketplace:recover-shopify-stock')->assertSuccessful()->run();
    }
    expect(Checkout::sole()->status)->toBe('cancelled')->and(Order::count())->toBe(0)
        ->and($state->captures)->toBe(0)->and($state->voids)->toBe(1)->and($shop->deltas)->toBe([-1, 1]);
});

test('two invited studio shoppers can bag the last Shopify unit but only one can start payment', function () {
    extract(marketStudioPilot($this));
    $second = Identity::create(['email' => 'second@example.test', 'active' => true]);
    config(['marketplace.stripe_platform.pilot_buyer_ids' => $buyer->id.','.$second->id]);
    marketPilotReviewFixture();

    $item = ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group];
    $this->post($base.'/cart/add', $item)->assertRedirect('/cart');
    $waiting = session()->all();
    $this->flushSession();
    $this->withSession(['marketplace_identity' => $second->id])->post($base.'/cart/add', $item)->assertRedirect('/cart');
    expect($shop->deltas)->toBeEmpty();

    $uuid = (string) Str::uuid();
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->flushSession();
    $this->withSession($waiting)->get($base.'/checkout/'.$uuid)->assertNotFound();
    $this->post($base.'/checkout', ['uuid' => (string) Str::uuid(), 'group' => $group])
        ->assertRedirect('/cart')->assertSessionHasErrors('checkout')->assertSessionHas('marketplace_cart', $waiting['marketplace_cart']);
    $this->artisan('marketplace:recover-shopify-stock')->assertSuccessful()->run();
    expect(Checkout::where('identity_id', $second->id)->sole()->status)->toBe('card_ready')
        ->and(Checkout::where('identity_id', $buyer->id)->sole()->status)->toBe('cancelled')
        ->and(Http::recorded(fn ($request) => str_ends_with($request->url(), '/payment_intents')))->toHaveCount(1)
        ->and($shop->deltas)->toBe([-1])->and($shop->available)->toBe(0);
});

test('bag and payment recovery requests do not exhaust the checkout start limit', function () {
    extract(marketStudioPilot($this));
    config(['marketplace.stripe_platform.saved_cards' => true]);
    marketPilotReviewFixture();
    $addition = (string) Str::uuid();
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group, 'addition' => $addition])
            ->assertRedirect('/cart');
    }
    $uuid = (string) Str::uuid();
    $checkout = $base.'/checkout/'.$uuid;
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    }
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertTooManyRequests();
    $this->postJson($checkout.'/check-access')->assertOk()->assertJsonPath('approved', true);
    $this->post($checkout.'/refresh')->assertRedirect($checkout);
    $row = Checkout::sole();
    expect($row->status)->toBe('card_ready')->and($state->captures)->toBe(0)->and($shop->deltas)->toBe([-1]);
});

test('marketplace saved cards use one platform customer and private per-view sessions for the signed-in buyer', function () {
    extract(marketStudioPilot($this));
    config(['marketplace.stripe_platform.saved_cards' => true]);
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $row = Checkout::sole();
    expect($row->provider_cart['stripe_customer'] ?? null)->toBe('cus_member1')
        ->and($state->intent['customer'])->toBe('cus_member1')
        ->and($state->intent)->not->toHaveKeys(['setup_future_usage', 'off_session', 'confirm', 'payment_method'])
        ->and($state->intent['amount'])->toBe(1284)->and($state->intent['capture_method'])->toBe('manual')
        ->and($state->customers)->toHaveCount(1)
        ->and($state->customers[0]->hasHeader('Stripe-Account'))->toBeFalse()
        ->and(array_keys($state->customers[0]->data()))->toBe(['metadata']);
    $this->getJson($url)->assertOk()->assertExactJson(['finished' => false, 'card_state' => 'card_ready']);
    $this->get($url.'?returned=1')->assertOk()->assertDontSee('customerSessionClientSecret');
    $this->get($url)->assertOk()->assertSee('customerSessionClientSecret')->assertSee('cuss_fixture_secret_1')
        ->assertDontSee('cus_member1')->assertSeeText('Place order')->assertSeeText('$12.84');
    $this->get($url)->assertOk()->assertSee('cuss_fixture_secret_2')->assertDontSee('cuss_fixture_secret_1');
    $session = $state->sessions[0];
    expect($session->hasHeader('Stripe-Account'))->toBeFalse()
        ->and($session['customer'])->toBe('cus_member1')
        ->and($session['components']['payment_element']['features'])->toBe([
            'payment_method_save' => 'enabled', 'payment_method_save_usage' => 'on_session',
            'payment_method_redisplay' => 'enabled', 'payment_method_allow_redisplay_filters' => ['always'],
            'payment_method_remove' => 'enabled',
        ])
        ->and(json_encode($row->fresh()->provider_cart))->not->toContain('cuss_fixture')
        ->and($state->captures)->toBe(0);
    config(['marketplace.basket_design_preview' => true]);
    sellerPilotExport($this, 'card-saved', $url);
    $priorSessions = count($state->sessions);
    $oneTime = $url.'?payment=one-time';
    $this->get($oneTime)->assertOk()->assertDontSee('customerSessionClientSecret')
        ->assertSee('pi_order_secret_test')->assertSeeText('Saving is off.')->assertSeeText('$12.84');
    $this->get($oneTime.'&payment_intent_client_secret=pi_sample_secret_fixture')
        ->assertRedirect($oneTime.'&returned=1')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($oneTime.'&returned=1')->assertOk()->assertDontSee('customerSessionClientSecret')
        ->assertSeeText('Try saved cards again')->assertSee($url.'/refresh?payment=one-time');
    sellerPilotExport($this, 'card-saved-once', $oneTime);
    expect(count($state->sessions))->toBe($priorSessions)
        ->and($shop->deltas)->toBe([-1])
        ->and($row->fresh()->expires_at->equalTo($row->expires_at))->toBeTrue()
        ->and($state->captures)->toBe(0);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($url)->assertNotFound();
    $this->get($oneTime)->assertNotFound();
    $this->getJson($url)->assertNotFound();
    $this->withSession(['marketplace_identity' => null])->get($url)->assertNotFound();
    $this->get($oneTime)->assertNotFound();
    $this->getJson($url)->assertNotFound();
    $this->withSession(['marketplace_identity' => $buyer->id]);
    $status = $this->getJson($url)->assertOk()->assertExactJson(['finished' => false, 'card_state' => 'card_ready']);
    expect($status->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect(count($state->sessions))->toBe($priorSessions)->and($state->captures)->toBe(0);
    $state->sessionOwner = 'cus_unrelated';
    $this->get($url)->assertOk()->assertDontSee('customerSessionClientSecret')->assertSeeText('Saved cards unavailable.');
    unset($state->sessionOwner);
    $state->sessionLive = true;
    $this->get($url)->assertOk()->assertDontSee('customerSessionClientSecret');
    $state->sessionLive = false;
    foreach ([
        ['payment_method_save_usage' => 'off_session'],
        ['payment_method_allow_redisplay_filters' => ['always', 'unspecified']],
        ['payment_method_save' => 'disabled'],
        ['payment_method_remove' => 'disabled'],
    ] as $changes) {
        $state->sessionChanges = $changes;
        $this->get($url)->assertOk()->assertDontSee('customerSessionClientSecret')
            ->assertSeeText('Saved cards unavailable.')->assertSee('pi_order_secret_test');
    }
    unset($state->sessionChanges);
    $state->sessionUnavailable = true;
    $this->get($url)->assertOk()->assertDontSee('customerSessionClientSecret')->assertSee('pi_order_secret_test');
    $state->sessionUnavailable = false;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $new = $row->replicate()->forceFill(['status' => 'card_setup', 'provider_cart' => null]);
    $saved = app(\App\Services\Marketplace\MarketplaceSavedCards::class);
    expect($saved->prepare($new))->toBe('cus_member1')->and($state->customers)->toHaveCount(1);
    $new->identity_id = null;
    expect($saved->prepare($new))->toBeNull()->and($state->customers)->toHaveCount(1);
    $new->identity_id = $f['identity']->id;
    expect($saved->prepare($new))->toBe('cus_member2');
    $state->intent['customer'] = 'cus_member2';
    $this->postJson($url.'/check-access')->assertOk();
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    expect($row->fresh()->status)->not->toBe('card_held')->and($state->captures)->toBe(0);
    $this->get($url)->assertDontSee('customerSessionClientSecret');
});

test('one-time entry survives a payment status check without changing the original reservation', function (): void {
    extract(marketStudioPilot($this));
    config(['marketplace.stripe_platform.saved_cards' => true]);
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $attempt = Checkout::sole();
    $this->post($url.'/refresh?payment=one-time')->assertRedirect($url.'?payment=one-time');
    $this->get($url.'?payment=one-time')->assertOk()->assertDontSee('customerSessionClientSecret');
    expect($attempt->fresh()->provider_payment_ref)->toBe($attempt->provider_payment_ref)
        ->and($attempt->fresh()->expires_at->equalTo($attempt->expires_at))->toBeTrue()
        ->and($state->sessions ?? [])->toHaveCount(0)->and($shop->deltas)->toBe([-1])
        ->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
});

test('a failed optional Stripe customer setup keeps a one-time payment and its original reservation on retry', function () {
    extract(marketStudioPilot($this));
    config(['marketplace.stripe_platform.saved_cards' => true]);
    marketPilotReviewFixture();
    $state->customerUnavailable = true;
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $state->customerUnavailable = false;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertDontSee('customerSessionClientSecret')->assertSee('pi_order_secret_test');
    expect($state->intent)->not->toHaveKeys(['customer', 'setup_future_usage'])
        ->and($state->customers)->toHaveCount(1)->and($shop->deltas)->toBe([-1]);
});

test('a saved-card shopper returns to the same checkout after signing in again', function (bool $oneTime): void {
    extract(marketStudioPilot($this));
    config(['marketplace.stripe_platform.saved_cards' => true, 'marketplace.basket_design_preview' => true]);
    marketPilotReviewFixture();
    $password = 'checkout-fixture-only';
    foreach ([$buyer, $f['identity']] as $member) {
        IdentityFactor::create(['identity_id' => $member->id, 'version' => 1, 'password_hash' => Hash::make($password)]);
    }
    $this->withSession(['marketplace_factor_version' => 1]);
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $bag = $base.'/cart';
    $signIn = $base.'/account?role=customer&return_to=bag';
    $credentials = ['password' => $password, 'role' => 'customer', 'return_to' => 'bag'];
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('cuss_fixture_secret_1');
    $deadline = Checkout::sole()->expires_at;
    $once = $url.'?payment=one-time';
    if ($oneTime) {
        $this->get($once)->assertOk()->assertDontSee('customerSessionClientSecret');
        $this->getJson($url)->assertOk();
    }

    $this->post($base.'/account/logout')->assertRedirect('/');
    $this->getJson($url)->assertNotFound();
    sellerPilotExport($this, 'card-return-guest', $bag);
    $this->get($bag)->assertOk()->assertSee('Sign in to continue')->assertSee($signIn)->assertDontSee($uuid)->assertDontSee('$12.84');
    $this->get($signIn)->assertOk()->assertSee('You’ll return to your bag')->assertSee('name="return_to" value="bag"', false);
    sellerPilotExport($this, 'card-return-sign-in', $signIn);
    $this->post($base.'/account/password', $credentials + ['email' => $f['identity']->email])->assertRedirect($bag);
    $this->get($bag)->assertOk()->assertSee('Switch account')->assertDontSee($uuid)->assertDontSee('$12.84');
    sellerPilotExport($this, 'card-return-switch', $bag);
    $this->get($url)->assertNotFound();

    $this->post($base.'/account/logout', ['return_to' => 'bag'])->assertStatus(303)->assertRedirect($signIn);
    $this->post($base.'/account/password', $credentials + ['email' => $buyer->email])->assertRedirect($bag);
    $this->get($bag)->assertOk()->assertSee('Resume checkout')->assertSee($oneTime ? $once : $url)->assertSee('$12.84');
    if ($oneTime) {
        $this->get($once)->assertOk()->assertSee('Try saved cards again')->assertDontSee('customerSessionClientSecret');
        expect(Checkout::sole()->expires_at->equalTo($deadline))->toBeTrue();
        sellerPilotExport($this, 'card-resume-once', $bag);
        sellerPilotExport($this, 'card-resume-entry', $once);
    }
    sellerPilotExport($this, 'card-return-owner', $bag);
    expect($state->sessions)->toHaveCount(1)->and($state->customers)->toHaveCount(1)->and($state->captures)->toBe(0);
    $this->get($url)->assertOk()->assertSee('Place order')->assertSee('cuss_fixture_secret_2')->assertDontSee('cuss_fixture_secret_1');
    $this->get($bag)->assertOk()->assertDontSee($once);
    sellerPilotExport($this, 'card-return-payment', $url);
    expect(Checkout::sole()->status)->toBe('card_ready')->and(Order::count())->toBe(0)
        ->and($state->customers)->toHaveCount(1)->and($state->captures)->toBe(0);
})->with(['one-time form' => true, 'saved cards' => false]);

test('the studio pilot holds the last Shopify trimmer once through a native card checkout', function (string $outcome, ?string $wallet = null) {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 14:00 UTC'));
    extract(marketStudioPilot($this));
    // Only isolated Connect rehearsals release test earnings on fulfillment.
    config(['marketplace.stripe_platform.automatic_payouts' => true, 'marketplace.stripe_platform.business_day_payouts' => true,
        'marketplace.stripe_platform.refund_reserve_cents' => 50000, 'marketplace.stripe_platform.initial_hold_days' => 14]);
    $state->balance = ['livemode' => false, 'available' => [['currency' => 'usd', 'amount' => 1019]],
        'refund_and_dispute_prefunding' => ['available' => [['currency' => 'usd', 'amount' => 50000]]]];
    $state->transfers = $state->batches = [];
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $bag = session('marketplace_cart');
    expect($shop->available)->toBe(1)->and($shop->deltas)->toBeEmpty();
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('15:00')
        ->assertSeeTextInOrder(['Wick Trimmer', $f['maker']->name, '$12.84', 'Receipt email', $pickup->name, $pickup->address, 'Payment', 'Place order'])
        ->assertSee('https://fixture.example.test/photo.jpg')
        ->assertSee('id="mm-stripe"', false)->assertDontSeeText('Shop Pay');
    if ($outcome === 'collect' && $wallet === null) {
        sellerPilotExport($this, 'card-studio', $url);
    }
    $deadline = now()->addMinutes(15);
    $this->travel(6)->minutes();
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($url)->assertOk()->assertSee('09:00');
    $row = Checkout::sole();
    expect($shop->available)->toBe(0)->and($shop->deltas)->toBe([-1])
        ->and($row->expires_at->timestamp)->toBe($deadline->timestamp)->and($row->snapshot['shopify_stock'])->toBeTrue()
        ->and($state->intent['amount'])->toBe(1284)->and($row->snapshot['lines'][0])->not->toHaveKey('external_store');
    if ($outcome === 'expiry') {
        $this->travelTo($deadline);
    } else {
        $this->postJson($url.'/check-access')->assertOk();
        marketCardAuthorize($state);
        if ($wallet) {
            $state->intent['latest_charge']['payment_method_details']['card']['wallet'] = ['type' => $wallet];
            $state->intent['latest_charge']['billing_details']['email'] = 'wallet-alias@example.test';
        }
        replayNativePlatformEvent($this, 'payment_intent.amount_capturable_updated', $state->intent);
        expect($row->refresh()->status)->toBe('card_held')->and($row->provider_cart['cancel_until'])->toBe(now()->addMinutes(30)->timestamp);
        $this->travel(1799)->seconds();
        if ($outcome === 'cancel') {
            $this->post($url.'/cancel', ['action' => 'all', 'revision' => 0])->assertRedirect();
            $this->post($url.'/cancel', ['action' => 'all', 'revision' => 0])->assertRedirect();
        } else {
            $this->travel(1)->second();
        }
    }
    foreach ([1, 2] as $_) {
        $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
        $this->artisan('marketplace:recover-shopify-stock')->assertSuccessful()->run();
    }
    expect($shop->source->fresh()->inventory_quantity)->toBe(6);
    if ($outcome !== 'collect') {
        expect($state->voids)->toBe(1)->and($state->captures)->toBe(0)->and(Order::count())->toBe(0)
            ->and(LedgerEntry::count())->toBe(0)->and($shop->deltas)->toBe([-1, 1])->and($shop->available)->toBe(1)
            ->and(session('marketplace_cart'))->toBe($bag);

        return;
    }
    replayNativePlatformEvent($this, 'payment_intent.succeeded', $state->intent);
    $order = Order::sole();
    $line = $order->lines()->sole();
    expect($order->identity_id)->toBe($buyer->id)->and($row->fresh()->provider_cart['email'])->toBe($buyer->email)
        ->and($order->tax_cents)->toBe(84)->and($order->total_cents)->toBe(1284)
        ->and($line->listing_id)->toBe($f['listing']->id)->and($state->captures)->toBe(1)->and($state->voids)->toBe(0);
    $finances = app(\App\Services\Marketplace\MakerFinances::class);
    $activity = $finances->summary($f['maker'], $f['identity'])['activity']->getCollection()->sole();
    expect($activity['number'])->toBe($order->number)->and($activity['state'])->toBe('Needs fulfillment')
        ->and($activity['amount'])->toBe(1019)
        ->and($activity['rows']->sole()['sale'])->toBe(['Merchandise' => 1200, 'Marketplace fee' => -120, 'Payment processing' => -61]);
    $action = $base.'/maker/'.$f['maker']->id.'/orders/'.$line->id;
    $this->withSession(['marketplace_identity' => $f['identity']->id])->postJson($action, ['uuid' => (string) Str::uuid(), 'action' => 'ready'])
        ->assertOk()->assertJsonPath('status', 'ready')->assertSee('pickup_code');
    $this->postJson($action, ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'pickup_code' => 'WRONG'])->assertUnprocessable();
    expect($line->fresh()->fulfilled_at)->toBeNull();
    $handoff = ['uuid' => (string) Str::uuid(), 'action' => 'collected', 'pickup_code' => app(\App\Services\Marketplace\MarketplaceFulfillment::class)->pickupCode($line)];
    $this->post($action, $handoff)->assertRedirect();
    $this->postJson($action, $handoff)->assertOk()->assertJsonPath('status', 'fulfilled')->assertJsonPath('handoff', '');
    expect($line->fresh()->fulfillment_status)->toBe('fulfilled')->and($shop->deltas)->toBe([-1])->and($shop->available)->toBe(0)
        ->and(\App\Models\Marketplace\Audit::where('action', 'native.fulfillment.collected')->where('subject_id', $line->id)->count())->toBe(1);
    $summary = $finances->summary($f['maker'], $f['identity']);
    expect($summary['activity']->getCollection()->sole()['state'])->toStartWith('Held until ')
        ->and($summary['balance']['pending'])->toBe(1019)->and($summary['balance']['eligible'])->toBe(0)
        ->and($summary['history'])->toBeEmpty();
    $settlements = app(\App\Services\Marketplace\MarketplaceMakerSettlements::class);
    $release = $row->fresh()->paid_at->copy()->addDays(14);
    expect($summary['balance']['hold_until']->equalTo($release))->toBeTrue();
    $this->travelTo($release->copy()->subSecond());
    expect($settlements->settle($f['maker']->id))->toBeNull()->and($state->transfers)->toBeEmpty();
    $run = \App\Services\Marketplace\MarketplacePayoutCalendar::nextRun($release, now());
    $this->travelTo($run->utc());
    $statement = $settlements->settle($f['maker']->id);
    expect($statement)->not->toBeNull()->and($settlements->settle($f['maker']->id))->toBeNull()
        ->and($state->transfers)->toHaveCount(1)->and($state->transfers['acct_mugs']['amount'])->toBe(1019);
    $detail = $finances->statement($f['maker'], $statement->uuid);
    expect($detail['payout']['status'])->toBe('On the way')->and($detail['orders']->sole()['number'])->toBe($order->number);
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($finances->statement($f['maker'], $statement->uuid)['payout'])->toMatchArray(['status' => 'Deposited', 'amount' => 1019]);
})->with([
    'expiry' => ['expiry'], 'cancel' => ['cancel'], 'collect' => ['collect'],
    'Apple Pay capture' => ['collect', 'apple_pay'], 'Apple Pay cancel' => ['cancel', 'apple_pay'],
    'Google Pay capture' => ['collect', 'google_pay'], 'Google Pay cancel' => ['cancel', 'google_pay'],
]);

test('native card pilot voids stale or missing preflight holds before capture', function (string $case) {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    if ($case !== 'missing') {
        $this->postJson($url.'/check-access')->assertOk()->assertJsonPath('approved', true);
    }
    if ($case === 'expired') {
        $this->travel(121)->seconds();
    }
    if ($case === 'approval gap') {
        $this->travel(121)->seconds();
        marketCardAuthorize($state);
        $this->travel(10)->seconds();
        $this->postJson($url.'/check-access')->assertOk();
    }
    if ($case === 'revoked') {
        config(['marketplace.stripe_platform.pilot_maker_listings' => '']);
    }
    if ($case === 'logged out') {
        $this->post('https://marketsandmakers.test/account/logout')->assertRedirect('/');
        $this->postJson($url.'/check-access')->assertNotFound();
    }
    if ($case !== 'approval gap') {
        marketCardAuthorize($state);
    }
    app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($checkout->refresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
})->with(['missing', 'expired', 'revoked', 'logged out', 'approval gap']);

test('an old guest card form cannot enter the pilot after the buyer signs in', function () {
    extract(marketCardFixture($this));
    marketPilotBuyer($this, $f, $other);
    $this->get($url)->assertOk()->assertSee('Checkout paused')->assertDontSee('pi_order_secret_test');
    $this->postJson($url.'/check-access')->assertConflict();
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    expect($checkout->refresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
});

test('native card pilot honors admitted holds, item changes and capture after the pilot closes', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    $this->postJson($url.'/check-access')->assertOk()->assertJsonPath('approved', true);
    marketCardAuthorize($state);
    $this->travel(10)->seconds();
    $this->postJson($url.'/check-access')->assertOk();
    $this->travel(180)->seconds();
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    expect($checkout->refresh()->status)->toBe('card_held')->and($checkout->provider_cart['email'])->toBe('invited@example.test');
    config(['marketplace.stripe_platform.pilot_buyer_ids' => '', 'marketplace.checkout_enabled' => false]);
    $this->postJson($url.'/check-access')->assertConflict();
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$other->id => 1]])->assertSessionHasNoErrors();
    $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => 0, 'change' => $checkout->refresh()->provider_cart['preview']['id']])->assertSessionHasNoErrors();
    $this->travel(1801)->seconds();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $this->get($url)->assertOk()->assertSee('Order confirmed')->assertSee('$59.92')->assertDontSee('Continue with 1 more checkout');
    expect(session('marketplace_cart'))->toBe([]);
    expect($state->captures)->toBe(1)->and(Order::sole()->total_cents)->toBe(5992);
});

test('card cancellation clears just the original checkout once and preserves newer bag additions', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this, 2));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    foreach ([$f['listing']->id, $other->id] as $revision => $item) {
        $this->post($url.'/cancel', ['action' => 'preview', 'revision' => $revision, 'remove' => [$item => 1]])->assertSessionHasNoErrors();
        $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => $revision, 'change' => $checkout->refresh()->provider_cart['preview']['id']])->assertSessionHasNoErrors();
    }
    $this->travel(1801)->seconds();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $this->get($url)->assertOk()->assertSee('Order confirmed')->assertSee('$59.92');
    expect(session('marketplace_cart'))->toBe([]);
    $this->post('https://marketsandmakers.test/cart/add', ['listing_id' => $other->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->get($url)->assertOk();
    expect(session('marketplace_cart'))->toHaveCount(1)->and(session('marketplace_cart')[$other->id.':shipping']['quantity'])->toBe(1);
});

test('card window reprices a two maker bag, locks competing checkouts and captures only retained items once', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    $this->get($url)->assertOk()->assertSee('$98.44')->assertSee('Secure checkout');
    sellerPilotExport($this, 'card-entry', $url);
    marketCardAuthorize($state);
    $raw = json_encode(['id' => 'evt_mug', 'type' => 'payment_intent.amount_capturable_updated', 'livemode' => false, 'data' => ['object' => $state->intent]]);
    $time = time();
    $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, 'whsec_marketfixture');
    for ($i = 0; $i < 2; $i++) {
        $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $raw)->assertOk();
    }
    expect($checkout->refresh()->status)->toBe('card_held')->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0);
    $this->get($url)->assertOk()->assertSee('Cancel entire order')->assertDontSee('pi_order_secret_test');
    sellerPilotExport($this, 'card-hold', $url);
    $this->get('https://marketsandmakers.test/cart')->assertSee('Review or cancel items');
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$other->id => 1]])->assertSessionHasNoErrors();
    $this->get($url)->assertSee('$59.92')->assertSee('Confirm cancellation');
    sellerPilotExport($this, 'card-preview', $url);
    $change = $checkout->refresh()->provider_cart['preview']['id'];
    $this->travel(1799)->seconds();
    foreach ([1, 2] as $_) {
        $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => 0, 'change' => $change])->assertRedirect();
    }
    expect($other->fresh()->stock_quantity)->toBe(2)->and($checkout->refresh()->snapshot['carrier']['parcels'])->toHaveCount(1);
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    expect($state->captures)->toBe(0);
    $this->travel(1)->seconds();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh());
    expect($state->captures)->toBe(1)->and(Order::count())->toBe(1)->and(Order::first()->total_cents)->toBe(5992)
        ->and(Order::first()->tax_cents)->toBe(392)->and(Order::first()->shipping_cents)->toBe(600)
        ->and(Order::first()->lines()->sole()->listing_id)->toBe($f['listing']->id)
        ->and(StockReservation::whereNotNull('committed_at')->count())->toBe(1);
});

test('bag recovery retries the same trimmer reservation after a lost Shopify response', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertSeeTextInOrder(['Wick Trimmer', 'Before tax', '$12.00', 'Secure checkout'])
        ->assertDontSeeText('Items subtotal')->assertSee('Remove Wick Trimmer');
    $uuid = (string) Str::uuid();
    $deadline = now()->addMinutes(15);
    $shop->loseResponse = true;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertSessionHasErrors();
    $this->travel(2)->minutes();
    $this->get($base.'/cart')->assertOk()->assertSee('Retry stock check')
        ->assertSee('name="uuid" value="'.$uuid.'"', false)->assertSee('name="group" value="'.$group.'"', false)
        ->assertSee($deadline->toImmutable()->timezone('America/New_York')->format('g:i:s a T'))->assertDontSee('Resume checkout');
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->get($base.'/cart')->assertOk()->assertSee('Resume checkout')->assertSee($base.'/checkout/'.$uuid)
        ->assertSee($pickup->name)->assertSee($pickup->address)->assertSeeTextInOrder(['Sales tax', '$0.84', 'Order total', '$12.84'])
        ->assertDontSee('Retry stock check')->assertDontSee('pi_order_secret_test');
    expect(Checkout::sole()->expires_at->timestamp)->toBe($deadline->timestamp)->and($shop->deltas)->toBe([-1]);
    $this->travelTo($deadline);
    $this->get($base.'/cart')->assertOk()->assertSee('Reservation ended')->assertSee('Check payment status')->assertDontSee('Resume checkout');
    $this->post($base.'/checkout/'.$uuid.'/refresh')->assertRedirect();
    expect(Checkout::sole()->status)->toBe('cancelled');
});

test('pickup receipt shows the purchased item and asks shoppers to wait only while it is being prepared', function () {
    extract(marketStudioPilot($this));
    marketPilotReviewFixture();
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => $group])->assertRedirect('/cart');
    $uuid = (string) Str::uuid();
    $url = $base.'/checkout/'.$uuid;
    $this->post($base.'/checkout', compact('uuid', 'group'))->assertRedirect('/checkout/'.$uuid);
    $this->postJson($url.'/check-access')->assertOk();
    marketCardAuthorize($state);
    replayNativePlatformEvent($this, 'payment_intent.amount_capturable_updated', $state->intent);
    $this->travel(30)->minutes();
    $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
    replayNativePlatformEvent($this, 'payment_intent.succeeded', $state->intent);
    $order = Order::sole();
    $line = $order->lines()->sole();
    $this->get($url)->assertOk()->assertSee('https://fixture.example.test/photo.jpg')
        ->assertSeeTextInOrder(['Order confirmed', 'Wait for your pickup notice', 'Wick Trimmer', 'Qty 1', '$12.00', 'Tax', '$0.84', 'Total paid', '$12.84', 'View order details'])
        ->assertSee('/account/orders/'.$order->id);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->postJson($base.'/maker/'.$f['maker']->id.'/orders/'.$line->id,
        ['uuid' => (string) Str::uuid(), 'action' => 'ready'])->assertOk();
    $this->withSession(['marketplace_identity' => $buyer->id])->get($url)->assertOk()->assertDontSee('Wait for your pickup notice');
});

test('bag recovery shows confirmed changes and does not invite another payment while checking', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    $cart = 'https://marketsandmakers.test/cart';
    $this->get($cart)->assertOk()->assertSee('$98.44')->assertSee('Resume checkout');
    app(\App\Services\Marketplace\MarketplaceCardWindow::class)->startConfirmationCheck($checkout);
    $this->get($cart)->assertOk()->assertSee('Confirming payment')->assertSee('Check payment status')->assertSee($url.'/refresh')
        ->assertDontSee('Resume checkout')->assertDontSee('Pay by');
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertSessionHasNoErrors();
    $this->get($cart)->assertOk()->assertSee('Review or cancel items')->assertSee('Cancel by')->assertDontSee('Resume checkout');
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$other->id => 1]])->assertSessionHasNoErrors();
    $this->get($cart)->assertOk()->assertSee('Review changes')->assertSee('$98.44')->assertSee($other->title);
    $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => 0, 'change' => $checkout->refresh()->provider_cart['preview']['id']])->assertSessionHasNoErrors();
    $this->get($cart)->assertOk()->assertSee('$59.92')->assertSee($f['listing']->title)->assertDontSee($other->title)->assertDontSee('$98.44');
    $this->travel(30)->minutes();
    $this->get($cart)->assertOk()->assertSee('Finalizing payment')->assertDontSee('Review or cancel items')->assertSee('Check payment status');
});

test('bag recovery protects checkout details from other identities', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/cart')->assertOk()->assertSee('Sign in with the account')
        ->assertDontSee('$98.44')->assertDontSee($url)->assertDontSee($checkout->uuid);
});

test('card window retries an uncaptured intent with the same single capture request and key', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->travel(30)->minutes();
    $state->captureUnavailable = true;
    $this->artisan('marketplace:process-cards')->assertFailed();
    expect($checkout->refresh()->status)->toBe('card_capture')->and($state->captures)->toBe(0)->and(Order::count())->toBe(0);
    $state->captureUnavailable = false;
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $requests = Http::recorded(fn ($request) => str_ends_with($request->url(), '/payment_intents/pi_order/capture'))->values();
    expect($requests)->toHaveCount(2)->and($requests[0][0]->data())->toBe($requests[1][0]->data())
        ->and($state->captures)->toBe(1)->and(Order::sole()->total_cents)->toBe(9844);
});

test('card window captures the original two credits once and records a partial refund tax reversal', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->travel(30)->minutes();
    $state->lost = true;
    $this->artisan('marketplace:process-cards')->assertFailed();
    expect($checkout->refresh()->status)->toBe('card_capture')->and(Order::count())->toBe(0);
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $order = Order::sole();
    expect($order->total_cents)->toBe(9844)->and($state->captures)->toBe(1)
        ->and((string) LedgerEntry::where('maker_id', $f['maker']->id)->sum('amount_cents'))->toBe('4935')
        ->and((string) LedgerEntry::where('maker_id', $other->maker_id)->sum('amount_cents'))->toBe('3200');
    $service = app(MarketplaceNativeCheckout::class);
    $line = $order->lines()->where('listing_id', $other->id)->firstOrFail();
    $uuid = (string) Str::uuid();
    $service->refund($line, 1, 0, 3210, $uuid, null);
    // Retry with the same loaded relation, as a delayed reconciliation worker can do.
    $service->refund($line, 1, 0, 3210, $uuid, null);
    $service->reconcile($checkout->fresh());
    expect($state->refunds)->toHaveCount(1);
    expect($state->reversals)->toBe(1)->and($line->fresh()->refunded_quantity)->toBe(1)
        ->and($checkout->refresh()->provider_cart['tax_reversals'][$uuid])->toBe('tax_return');
});

test('signed platform cancellation restores stock for both makers without a capture', function () {
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    expect($checkout->fresh()->status)->toBe('card_held');
    $state->intent['status'] = 'canceled';
    $state->intent['amount_capturable'] = 0;
    replayNativePlatformEvent($this, 'payment_intent.canceled', $state->intent);
    expect($checkout->fresh()->status)->toBe('cancelled')->and($state->captures)->toBe(0)
        ->and(Order::count())->toBe(0)->and(LedgerEntry::count())->toBe(0)
        ->and($f['listing']->fresh()->stock_quantity)->toBe(5)->and($other->fresh()->stock_quantity)->toBe(2);
});

test('signed platform success recovers a lost capture and refund updates debit only the affected maker once', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->travel(30)->minutes();
    $state->lost = true;
    $this->artisan('marketplace:process-cards')->assertFailed();
    expect(Order::count())->toBe(0);
    replayNativePlatformEvent($this, 'payment_intent.succeeded', $state->intent);
    $order = Order::sole();
    expect($state->captures)->toBe(1)->and($order->total_cents)->toBe(9844);

    $line = $order->lines()->where('listing_id', $other->id)->sole();
    $state->refundStatus = 'pending';
    app(MarketplaceNativeCheckout::class)->refund($line, 1, 0, 3210, (string) Str::uuid(), null);
    expect($line->fresh()->refunded_quantity)->toBe(0)->and($state->reversals)->toBe(0);
    $state->refunds[0]['status'] = 'succeeded';
    replayNativePlatformEvent($this, 'refund.updated', $state->refunds[0]);
    expect($line->fresh()->refunded_quantity)->toBe(1)->and($state->reversals)->toBe(1);
    replayNativePlatformEvent($this, 'charge.refunded', $state->intent['latest_charge']);
    expect($state->refunds)->toHaveCount(1)->and($state->reversals)->toBe(1)
        ->and(LedgerEntry::where('kind', 'refund')->sole()->maker_id)->toBe($other->maker_id)
        ->and((string) LedgerEntry::where('maker_id', $f['maker']->id)->sum('amount_cents'))->toBe('4935')
        ->and($line->fresh()->refunded_quantity)->toBe(1);
});

test('card window reprices only the affected maker after a partial quantity change', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this, 2));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$f['listing']->id => 1]])->assertSessionHasNoErrors();
    $change = $checkout->refresh()->provider_cart['preview']['id'];
    $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => 0, 'change' => $change])->assertRedirect();
    expect($state->parcels)->toBe(3)->and($checkout->refresh()->provider_cart['quote']['total'])->toBe(9844)
        ->and($checkout->snapshot['carrier']['parcels'][0]['shipment_id'])->toBe('shp_box2')
        ->and($f['listing']->fresh()->stock_quantity)->toBe(4);
    $this->post($url.'/cancel', ['action' => 'all', 'revision' => 1])->assertRedirect();
    $this->post($url.'/cancel', ['action' => 'all', 'revision' => 1])->assertRedirect();
    $this->get($url)->assertSee('Checkout closed');
    expect($checkout->fresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
        ->and(Order::count())->toBe(0)->and($f['listing']->fresh()->stock_quantity)->toBe(5)->and($other->fresh()->stock_quantity)->toBe(2);
});

test('card window voids an unsafe recalculation and does not capture the original larger amount', function () {
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $state->tax_failure = true;
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$other->id => 1]])->assertSessionHasErrors('checkout');
    $this->travel(31)->minutes();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    expect($state->voids)->toBe(1)->and($state->captures)->toBe(0)->and($checkout->fresh()->status)->toBe('cancelled')
        ->and($f['listing']->fresh()->stock_quantity)->toBe(5);
});

test('card window rejects a different shopper and never restarts the clock after a delayed return', function () {
    $this->freezeSecond();
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->travel(1800)->seconds();
    $this->post($url.'/cancel', ['action' => 'all', 'revision' => 0])->assertSessionHasErrors('checkout');
    expect($state->captures)->toBe(1)->and($state->voids)->toBe(0)->and($checkout->fresh()->status)->toBe('paid');
    $this->withSession(['marketplace_cart_owner' => 'someone-else'])->post($url.'/cancel', ['action' => 'all', 'revision' => 0])->assertNotFound();
    $this->get($url)->assertNotFound();
});

test('card window refuses wrong merchant evidence and expires an abandoned attempt without committing stock', function () {
    extract(marketCardFixture($this));
    $state->intent['livemode'] = true;
    $this->post($url.'/refresh')->assertSessionHasErrors('checkout');
    expect(StockReservation::whereNull('released_at')->count())->toBe(2);
    $state->intent['livemode'] = false;
    $this->travel(46)->minutes();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    expect($state->voids)->toBe(1)->and(StockReservation::whereNotNull('released_at')->count())->toBe(2)
        ->and($f['listing']->fresh()->stock_quantity)->toBe(5);
});

test('card window keeps receipts with the buyer when a different billing email is used and invalidates discarded previews', function () {
    $buyer = Identity::create(['email' => 'member@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $buyer->id]);
    extract(marketCardFixture($this));
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->getJson($url)->assertJson(['card_state' => 'card_held']);
    $this->post($url.'/cancel', ['action' => 'preview', 'revision' => 0, 'remove' => [$other->id => 1]])->assertSessionHasNoErrors();
    $change = $checkout->refresh()->provider_cart['preview']['id'];
    $this->post($url.'/cancel', ['action' => 'discard', 'revision' => 0, 'change' => $change])->assertRedirect();
    $this->post($url.'/cancel', ['action' => 'confirm', 'revision' => 0, 'change' => $change])->assertConflict();
    $this->travel(31)->minutes();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    expect(Order::forBuyer($buyer)->sole()->total_cents)->toBe(9844)->and(Order::sole()->customer['email'])->toBe('member@example.test');
});

test('card window settles two fulfilled makers independently and matches each simulated deposit to its transfer', function () {
    extract(marketCardFixture($this));
    config(['marketplace.stripe_platform.automatic_payouts' => true, 'marketplace.stripe_platform.refund_reserve_cents' => 5000]);
    $state->transfers = [];
    $state->batches = [];
    $state->recipients = marketCardRecipients($f, $other);
    marketCardAuthorize($state);
    $this->post($url.'/refresh')->assertRedirect();
    $this->travel(31)->minutes();
    $this->artisan('marketplace:process-cards')->assertSuccessful();
    $order = Order::sole();
    $this->artisan('marketplace:check-sandbox', ['makers' => [(string) $f['maker']->id, (string) $other->maker_id]])->assertSuccessful();
    expect($state->transfers)->toBe([]);
    $service = app(MarketplaceNativeCheckout::class);
    $settlement = app(\App\Services\Marketplace\MarketplaceMakerSettlements::class);
    $service->fulfill($order->lines()->where('listing_id', $f['listing']->id)->sole(), 'shipped', ['tracking_number' => 'TESTMUG'], (string) Str::uuid());
    expect($settlement->settle($f['maker']->id))->toBeNull();
    $this->travel(15)->days();
    expect($settlement->settle($other->maker_id))->toBeNull();
    $mug = $settlement->settle($f['maker']->id);
    expect($mug)->not->toBeNull()->and($state->transfers)->toHaveCount(1);
    $service->fulfill($order->lines()->where('listing_id', $other->id)->sole(), 'shipped', ['tracking_number' => 'TESTVASE'], (string) Str::uuid());
    $vase = $settlement->settle($other->maker_id);
    expect($state->transfers['acct_mugs']['amount'])->toBe(4935)->and($state->transfers['acct_vases']['amount'])->toBe(3200)
        ->and($settlement->settle($other->maker_id))->toBeNull();
    $this->artisan('marketplace:reconcile-maker-payouts')->assertSuccessful();
    expect($state->batches['acct_mugs'])->toBe(['po_othermugs', 'po_mugs'])
        ->and($state->batches['acct_vases'])->toBe(['po_vases', 'po_othervases']);
    foreach (['mugs' => $mug, 'vases' => $vase] as $maker => $statement) {
        $operation = \App\Models\Marketplace\Operation::where('kind', \App\Services\Marketplace\MarketplaceMakerSettlements::KIND)
            ->where('subject_id', $statement->id)->sole();
        expect(\App\Services\Marketplace\MarketplaceSupplierTransfers::depositStatus($statement->fresh()))->toBe('deposited')
            ->and($operation->payload['request']['destination'])->toBe('acct_'.$maker)
            ->and($operation->result)->toMatchArray([
                'transfer_id' => 'tr_'.$maker, 'destination_payment' => 'py_'.$maker, 'payout_id' => 'po_'.$maker,
            ]);
    }

    // A reversal with the wrong recipient must hold only the original maker, even after a deposit.
    $event = ['id' => 'evt_reversed', 'type' => 'transfer.reversed', 'livemode' => false,
        'data' => ['object' => ['id' => 'tr_mugs', 'amount_reversed' => 4935]]];
    $state->transfers['acct_mugs']['destination'] = 'acct_vases';
    $orders = app(\App\Services\Marketplace\MarketplaceOrders::class);
    foreach ([1, 2] as $attempt) {
        sendNativePlatformEvent($this, $event)->assertConflict();
        expect(fn () => $orders->assertSupplierReady($f['maker']->id, true))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $orders->assertSupplierReady($other->maker_id, true);
    }
    expect(\App\Models\Marketplace\Operation::where('kind', 'mm_reversal_check')->sole()->status)->toBe('review')
        ->and(LedgerEntry::where('kind', 'transfer_reversal')->count())->toBe(0)
        ->and($state->transfers)->toHaveCount(2);
});

test('card window sandbox checker refuses live accounts before making any requests', function () {
    config(['marketplace.stripe_platform.live' => true]);
    $this->artisan('marketplace:check-sandbox')->assertFailed();
    Http::assertNothingSent();
});

test('card confirmation waits for verified retry evidence across reloads without extending stock or payment', function (string $result) {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    $deadline = $checkout->expires_at->timestamp;
    $this->postJson($url.'/check-access')->assertOk();
    if ($result === 'interrupted') {
        app(\App\Services\Marketplace\MarketplaceCardWindow::class)->startConfirmationCheck($checkout);
    } elseif ($result === 'background failure') {
        $checkout->update(['failure_code' => 'card_reconciliation_required']);
    } else {
        if ($result === 'unverified') {
            $state->intent['livemode'] = true;
        } else {
            $state->intent['status'] = $result;
        }
        $this->post($url.'/refresh')->assertRedirect($url);
    }
    $this->travel(30)->seconds();
    foreach ([1, 2] as $_) {
        $this->get($url)->assertOk()->assertSee('Checking payment')->assertSee('Check again')
            ->assertDontSee('Place order')->assertDontSee('mm-wallets', false)->assertDontSee('pi_order_secret_test');
        $this->getJson($url)->assertJsonPath('card_state', 'checking');
        $this->postJson($url.'/check-access')->assertConflict();
    }
    expect(StockReservation::whereNull('released_at')->count())->toBe(2);
    $state->intent['livemode'] = false;
    $state->intent['status'] = 'requires_payment_method';
    $this->post($url.'/refresh')->assertRedirect($url)->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSee('Place order')->assertSee('pi_order_secret_test');
    $this->postJson($url.'/check-access')->assertOk();
    expect($checkout->refresh()->expires_at->timestamp)->toBe($deadline)
        ->and($checkout->provider_cart)->not->toHaveKey('confirmation_check')
        ->and(Checkout::count())->toBe(1)->and($state->captures)->toBe(0)->and($state->voids)->toBe(0);
})->with(['processing', 'unverified', 'interrupted', 'background failure']);

test('card confirmation cannot reopen the form from an earlier concurrent check', function () {
    extract(marketCardFixture($this, pilot: true));
    $window = app(\App\Services\Marketplace\MarketplaceCardWindow::class);
    $window->startConfirmationCheck($checkout);
    $original = $checkout->refresh()->provider_cart['confirmation_check'];
    \Illuminate\Support\Facades\Event::listen(\Illuminate\Http\Client\Events\RequestSending::class, function ($event) use ($window, $checkout) {
        if (str_contains($event->request->url(), '/payment_intents/pi_order')) {
            $window->startConfirmationCheck($checkout);
        }
    });
    app(MarketplaceNativeCheckout::class)->reconcile($checkout);
    expect($checkout->refresh()->provider_cart['confirmation_check'])->not->toBe($original);
    $this->get($url)->assertOk()->assertSee('Check again')->assertDontSee('Place order');
    $this->postJson($url.'/check-access')->assertConflict();
});

test('card confirmation recovers an approved hold or expires the original reservation after a lost response', function (bool $authorized) {
    $this->freezeSecond();
    extract(marketCardFixture($this, pilot: true));
    $this->postJson($url.'/check-access')->assertOk();
    $state->intent['status'] = 'processing';
    $this->post($url.'/refresh')->assertRedirect($url);
    if ($authorized) {
        marketCardAuthorize($state);
        replayNativePlatformEvent($this, 'payment_intent.amount_capturable_updated', $state->intent);
        $this->get($url)->assertOk()->assertSee('Order placed')->assertDontSee('Place order');
        expect($checkout->refresh()->status)->toBe('card_held')->and($state->voids)->toBe(0);
    } else {
        $this->travelTo($checkout->expires_at);
        $state->intent['status'] = 'requires_payment_method';
        $this->artisan('marketplace:process-cards')->assertSuccessful()->run();
        $this->get($url)->assertOk()->assertSee('Checkout closed')->assertDontSee('Place order');
        expect($checkout->refresh()->status)->toBe('cancelled')->and($state->voids)->toBe(1)
            ->and(StockReservation::whereNotNull('released_at')->count())->toBe(2);
    }
    expect($checkout->provider_cart)->not->toHaveKey('confirmation_check')
        ->and($state->captures)->toBe(0)->and(Checkout::count())->toBe(1);
})->with([true, false]);

test('a signed maker sale keeps the same sale price from the bag to the frozen payment and refund', function (): void {
    $f = nativeMarketFixture();
    config(['marketplace.maker_sale_terms' => true]);
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['readiness' => [...$settings->readiness, 'promotion_bps' => 0, 'maker_sale_bps' => 1000, 'promotion_subsidy_limit_cents' => 0]]);
    $base = 'https://marketsandmakers.test';
    $this->post($base.'/cart/add', ['listing_id' => $f['listing']->id, 'quantity' => 1, 'group' => 'shipping'])->assertRedirect('/cart');
    $this->get($base.'/cart')->assertOk()->assertDontSee('Save $5.00')->assertSee('$56.00');
    RateAcceptance::where('maker_id', $f['maker']->id)->delete();
    $agreements = app(\App\Services\Marketplace\MakerAgreement::class);
    $offer = $agreements->review($f['maker'], $f['identity'])['agreements']->first();
    $agreements->accept($f['maker'], $f['identity'], $f['rate']->id, $offer['digest']);
    $this->get($base.'/cart')->assertOk()->assertSee('Save $5.00 from Native Maker')
        ->assertSeeInOrder(['Before savings', '$50.00', 'After savings', '$45.00', 'Items before savings', '$50.00', 'Market savings', '$5.00', 'Before tax', '$51.00']);
    $refunds = [];
    $state = 'complete';
    nativeMarketFake($f, $refunds, $state);
    $this->post($base.'/checkout', ['group' => 'shipping', 'uuid' => (string) Str::uuid()])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_nativefixture');
    $checkout = Checkout::sole();
    $line = $checkout->snapshot['lines'][0];
    expect($line['maker_sale']['regular_unit_cents'])->toBe(5000)->and($line['maker_sale']['discount_unit_cents'])->toBe(500)
        ->and($line['price_cents'])->toBe(4500)->and($line['net_unit_cents'])->toBe(4500)->and($line['fees']['marketplace_cents'])->toBe(450)
        ->and($line['maker_total_cents'])->toBe(3890)->and($line['discount_unit_cents'])->toBe(0);
    $settings->update(['readiness' => [...$settings->readiness, 'maker_sale_bps' => 0]]);
    $native = app(MarketplaceNativeCheckout::class);
    $order = $native->reconcile($checkout);
    $native->reconcile($checkout->fresh());
    expect(Order::count())->toBe(1)->and($order->merchandise_cents)->toBe(4500)->and($order->discount_cents)->toBe(0)
        ->and($order->lines()->sole()->maker_unit_cents)->toBe(3890);
    $uuid = (string) Str::uuid();
    foreach ([1, 2] as $try) {
        $native->refund($order->lines()->sole(), 1, 600, 5457, $uuid, null);
    }
    expect(count($refunds))->toBe(1);
});
