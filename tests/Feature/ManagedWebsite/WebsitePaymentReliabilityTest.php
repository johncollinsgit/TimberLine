<?php

use App\Jobs\ProcessWebsiteShippingEvent;
use App\Models\CandleCashRedemption;
use App\Models\CandleCashReward;
use App\Models\CandleCashTransaction;
use App\Models\IntegrationConnection;
use App\Models\MarketingProfile;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantCommercialOverride;
use App\Models\TenantMarketingSetting;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteInventoryMovement;
use App\Models\WebsiteInventoryReservation;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Models\WebsitePayment;
use App\Models\WebsiteProductReview;
use App\Models\WebsiteShipment;
use App\Models\WebsiteShipmentEvent;
use App\Models\WebsiteStripeWebhookEvent;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\ManagedWebsite\WebsiteCheckoutService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteInbox;
use App\Services\ManagedWebsite\WebsitePaymentService;
use App\Services\ManagedWebsite\WebsitePurchaseRewards;
use App\Services\ManagedWebsite\WebsiteRewardRedemption;
use App\Services\ManagedWebsite\WebsiteShipmentLifecycleService;
use App\Services\ManagedWebsite\WebsiteShippingSetupService;
use App\Services\ManagedWebsite\WebsiteShopperIdentity;
use App\Services\Marketing\CandleCashService;
use App\Services\Marketing\CustomerCommerceLinkService;
use App\Services\Marketing\CustomerCommerceSnapshotService;
use App\Services\Marketing\TenantRewardsPolicyService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WebsiteEasyPostFixture;
use Tests\Support\WebsiteStripeFixture;

beforeEach(function (): void {
    $this->withoutVite();
    $this->tenant = Tenant::query()->create(['name' => 'Native payment pilot', 'slug' => 'payment-pilot']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    TenantPaymentAccount::query()->create(['tenant_id' => $this->tenant->id, 'provider_account_id' => 'acct_payment_pilot', 'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'platform_fee_bps' => 200]);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id],
        'managed_website.commerce_enabled' => true, 'managed_website.public_render_enabled' => true, 'services.stripe.secret' => 'sk_test_payment_pilot',
        'managed_website.stripe_webhook_secret' => 'whsec_payment_fixture',
        'commercial.billing_readiness.tenant_payments' => ['enabled' => true, 'tenant_slugs' => ['payment-pilot'], 'connect_webhooks_verified' => true, 'automatic_tax_enabled' => true, 'tax_decision_confirmed' => true]]);
    $this->site = app(ManagedWebsiteService::class)->createSite($this->tenant, $this->actor);
    WebsiteStripeFixture::origin($this->site);
    $this->commerce = app(WebsiteCommerceService::class);
    $this->payments = app(WebsitePaymentService::class);
    $this->checkout = app(WebsiteCheckoutService::class);
    $this->product = $this->commerce->saveProduct($this->site, ['title' => 'Retail kit', 'product_type' => 'physical', 'status' => 'active', 'price' => '20.00', 'track_inventory' => true, 'inventory_quantity' => 1, 'is_available' => true]);
    $this->variant = $this->product->variants->first();
    $this->cart = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1);
    $this->buyer = ['name' => 'Retail Buyer', 'email' => 'retail@example.test', 'fulfillment_method' => 'pickup'];
    $this->state = 'open';
    $this->tax = 0;
    $this->overrides = [];
    $this->sessions = [];
    $this->sessionRequests = [];
    $this->refunds = [];
    $this->refundStatus = 'succeeded';
    $this->sessionTimeout = false;
    $this->refundTimeout = false;
    $this->refundBeforeCreationTimeout = false;
    $this->refundReadTimeout = false;
    $this->providerDown = false;
    $this->earlyWebhook = false;
    Http::preventStrayRequests();
    Http::fake(function ($request) {
        if (isset($this->carrier) && str_starts_with($request->url(), 'https://api.easypost.com/')) {
            return ($this->carrier)($request);
        }
        if ($this->providerDown) {
            throw new ConnectionException('Fixture provider unavailable');
        }
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/customers') {
            return Http::response(['id' => 'cus_fixture_'.preg_replace('/\D/', '', $request->header('Idempotency-Key')[0])]);
        }
        if ($path === '/v1/checkout/sessions' && $request->method() === 'POST') {
            $this->sessionRequests[] = $request->header('Idempotency-Key')[0];
            $payment = WebsitePayment::query()->findOrFail($request['metadata[website_payment_id]']);
            $id = 'cs_fixture_'.$payment->id;
            $this->sessions[$id] = ['id' => $id, 'metadata' => app(App\Services\ManagedWebsite\WebsiteStripeService::class)->metadata($payment)];
            // Read the real frozen unit prices the provider receives, independently of the local order total.
            $subtotal = 0;
            for ($i = 0; isset($request['line_items['.$i.'][quantity]']); $i++) {
                $subtotal += $request['line_items['.$i.'][quantity]'] * $request['line_items['.$i.'][price_data][unit_amount]'];
            }
            $this->sessions[$id]['net'] = $subtotal;
            if ($this->earlyWebhook) {
                $this->earlyWebhook = false;
                $this->commerce->processStripeEvent(['id' => 'evt_early', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => $this->sessions[$id]]]);
            }
            if ($this->sessionTimeout) {
                $this->sessionTimeout = false;
                throw new ConnectionException('Fixture response lost after provider created session');
            }

            return Http::response(['id' => $id, 'url' => 'https://checkout.stripe.com/c/pay/'.$id]);
        }
        if ($path === '/v1/checkout/sessions' && $request->method() === 'GET') {
            return Http::response(['data' => array_values($this->sessions), 'has_more' => false]);
        }
        if (str_ends_with($path, '/expire')) {
            if ($this->state !== 'paid') {
                $this->state = 'expired';
            }

            return Http::response(['status' => $this->state]);
        }
        if (str_starts_with($path, '/v1/checkout/sessions/')) {
            $id = basename($path);
            $payment = WebsitePayment::query()->findOrFail((int) Str::afterLast($id, '_'));
            $session = WebsiteStripeFixture::session(WebsiteOrder::query()->findOrFail($payment->website_order_id), $this->tax);
            if (data_get($payment->metadata, 'native_redemption')) {
                $session['amount_subtotal'] = $this->sessions[$id]['net'];
                $session['amount_total'] = $session['amount_subtotal'] + $session['total_details']['amount_shipping'] + $this->tax;
                $session['payment_intent']['amount'] = $session['payment_intent']['amount_received'] = $session['amount_total'];
                $session['payment_intent']['latest_charge']['amount'] = $session['payment_intent']['latest_charge']['amount_captured'] = $session['amount_total'];
            }
            $session['id'] = $id;
            $session['url'] = 'https://checkout.stripe.com/c/pay/'.$id;
            if ($this->state !== 'paid') {
                $session['status'] = $this->state;
                $session['payment_status'] = 'unpaid';
                $session['payment_intent'] = null;
            }

            $overrides = $this->overrides;
            if ($this->state !== 'paid' && ($overrides['payment_intent'] ?? null) === ['livemode' => true]) {
                unset($overrides['payment_intent']);
            }

            $session = array_replace_recursive($session, $overrides);
            if (isset($this->chargeResponse)) {
                ($this->chargeResponse)($session['payment_intent']);
            }

            return Http::response($session);
        }
        if ($path === '/v1/refunds' && $request->method() === 'POST') {
            if ($this->refundBeforeCreationTimeout) {
                $this->refundBeforeCreationTimeout = false;
                throw new ConnectionException('Fixture refund request did not reach Stripe');
            }
            $id = 're_fixture_'.str_replace('-', '', $request['metadata[website_refund_request]']);
            $refund = ['id' => $id, 'payment_intent' => $request['payment_intent'], 'amount' => (int) $request['amount'], 'currency' => 'usd', 'status' => $this->refundStatus,
                'transfer_reversal' => 'trr_fixture', 'metadata' => ['website_refund_request' => $request['metadata[website_refund_request]']]];
            $this->refunds[$id] = $refund;
            if ($this->refundTimeout) {
                $this->refundTimeout = false;
                throw new ConnectionException('Fixture response lost after provider created refund');
            }

            return Http::response($refund);
        }
        if ($path === '/v1/refunds' && $request->method() === 'GET') {
            if (! empty($this->refundPages)) {
                return Http::response(array_shift($this->refundPages));
            }
            if ($this->refundReadTimeout) {
                $this->refundReadTimeout = false;
                throw new ConnectionException('Fixture lost refund list after a confirmed refund');
            }

            return Http::response(['data' => array_values($this->refunds), 'has_more' => false]);
        }
        throw new RuntimeException('Unexpected Stripe fixture request: '.$request->method().' '.$path);
    });
    $this->begin = fn () => $this->commerce->beginCheckout($this->cart, $this->buyer, 'https://pilot.test/success', 'https://pilot.test/cart');
    $this->pay = function () {
        $order = ($this->begin)()['order'];
        $this->state = 'paid';
        $this->payments->reconcile($order->payments()->sole());

        return $order->fresh();
    };
    $this->receiptWorker = function () {
        config()->set(['managed_website.publishing_enabled' => true,
            'managed_website.order_notifications_enabled' => true, 'managed_website.order_notifications_tenant_ids' => [$this->tenant->id],
            'managed_website.order_notifications_sender_approved' => true, 'managed_website.order_notifications_mailer' => 'receipt_queue_test',
            'managed_website.order_notifications_from_address' => 'orders@everbranch.example', 'managed_website.order_notifications_from_name' => 'Fictional order updates',
            'mail.mailers.receipt_queue_test' => ['transport' => 'array']]);
        $websites = app(ManagedWebsiteService::class);
        $websites->applyTheme($this->site, 'outdoor-elements', $this->actor);
        $websites->publish($this->site->fresh(), $this->actor);

        return function (): void {
            expect(DB::table('jobs')->where('queue', 'website-order-notifications')->exists())->toBeTrue();
            $this->artisan('queue:work', ['connection' => 'website_order_notifications', '--queue' => 'website-order-notifications', '--once' => true, '--tries' => 1, '--timeout' => 90])
                ->assertSuccessful();
        };
    };
});

function offlinePickupStore($test): TenantAccessProfile
{
    // The local HTTP fixture above rejects every unrecognized provider request.
    config()->set([
        'services.stripe.secret' => 'sk_live_fictional_offline_fixture', 'managed_website.publishing_enabled' => true,
        'managed_website.store_sales_enabled' => true, 'managed_website.commerce_operations_enabled' => true,
        'managed_website.commerce_operations_tenant_ids' => [$test->tenant->id],
        'managed_website.order_notifications_enabled' => true, 'managed_website.order_notifications_tenant_ids' => [$test->tenant->id],
        'managed_website.order_notifications_sender_approved' => true, 'managed_website.order_notifications_mailer' => 'native_test',
        'managed_website.order_notifications_from_address' => 'orders@everbranch.example', 'managed_website.order_notifications_from_name' => 'Test shop',
        'mail.mailers.native_test' => ['transport' => 'array'], 'tenancy.domains.canonical.base_domain' => 'theeverbranch.com',
    ]);
    $websites = app(ManagedWebsiteService::class);
    $websites->applyTheme($test->site, 'outdoor-elements', $test->actor);
    $websites->publish($test->site->fresh(), $test->actor);
    $test->site->refresh();
    $purchases = Mockery::mock(SelfServicePurchaseEligibility::class);
    $purchases->shouldReceive('paidForTenant')->andReturn(true);
    $purchases->shouldReceive('hasVerifiedPurchase')->andReturn(true);
    app()->instance(SelfServicePurchaseEligibility::class, $purchases);
    $metadata = ['self_service_registration' => true, 'self_service_offer' => 'store',
        'store_launch' => ['site_id' => $test->site->id, 'method' => 'pickup', 'opened_at' => now()->toIso8601String(),
            'test' => ['method' => 'pickup', 'stage' => 'fulfilled']]];
    $profile = TenantAccessProfile::updateOrCreate(['tenant_id' => $test->tenant->id], [
        'plan_key' => 'base', 'operating_mode' => 'direct', 'metadata' => $metadata,
    ]);
    TenantCommercialOverride::updateOrCreate(['tenant_id' => $test->tenant->id], [
        'billing_mapping' => ['self_service_purchase' => ['livemode' => true]],
    ]);

    return $profile;
}

test('only the original Store checkout resumes its last unit with current launch approval', function (): void {
    $profile = offlinePickupStore($this);
    $metadata = $profile->metadata;
    $launch = app(StoreReadiness::class);
    expect($launch->forTenant($this->tenant))->toMatchArray(['inventory' => true, 'ready' => true, 'accepting' => true]);
    $other = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1);
    $first = ($this->begin)();
    $payment = $first['order']->payments()->sole();
    $session = 'website_cart_'.$this->site->id;
    $resume = 'https://'.$this->site->subdomain.'.theeverbranch.com/checkout/website/resume';
    expect($launch->forTenant($this->tenant))->toMatchArray(['inventory' => false, 'accepting' => false])
        ->and($this->commerce->checkoutReadiness($this->tenant, $payment)['ready'])->toBeTrue()
        ->and(($this->begin)()['url'])->toBe($first['url']);
    $this->withSession([$session => $this->cart->token])->post($resume)->assertRedirect($first['url']);
    $this->withSession([$session => $other->token])->post($resume)->assertUnprocessable();
    expect(fn () => $this->commerce->beginCheckout($other, $this->buyer, 'https://pilot.test/success', 'https://pilot.test/cart'))
        ->toThrow(HttpException::class);
    $this->withSession([$session => $this->cart->token]);
    config(['managed_website.store_sales_enabled' => false]);
    $this->post($resume)->assertStatus(423);
    config(['managed_website.store_sales_enabled' => true]);
    $paused = $metadata;
    unset($paused['store_launch']['opened_at']);
    $profile->update(['metadata' => $paused]);
    $this->post($resume)->assertStatus(423);
    $profile->update(['metadata' => $metadata]);
    $first['order']->update(['fulfillment_method' => 'ship']);
    $this->post($resume)->assertStatus(423);
    $first['order']->update(['fulfillment_method' => 'pickup']);
    $this->post($resume)->assertRedirect($first['url']);
    WebsiteInventoryReservation::query()->where('website_order_id', $first['order']->id)->update(['status' => 'released']);
    $this->post($resume)->assertStatus(423);
    expect(WebsiteOrder::count())->toBe(1)->and(WebsitePayment::count())->toBe(1)
        ->and(WebsiteInventoryReservation::count())->toBe(1)->and($this->sessionRequests)->toHaveCount(1);
});

test('a missing tracked quantity blocks cart changes and checkout before a provider request', function (): void {
    $this->variant->update(['inventory_quantity' => null]);
    $other = $this->commerce->cartFor($this->site, null);
    expect(fn () => $this->commerce->addToCart($other, $this->variant, 1))->toThrow(ValidationException::class)
        ->and(fn () => $this->commerce->setCartQuantity($this->cart, $this->cart->items->sole()->id, 1))->toThrow(ValidationException::class)
        ->and(fn () => ($this->begin)())->toThrow(ValidationException::class, 'no longer has enough stock')
        ->and(WebsiteOrder::query()->count())->toBe(0)
        ->and(WebsiteInventoryReservation::query()->count())->toBe(0)
        ->and(WebsitePayment::query()->count())->toBe(0);
    Http::assertNothingSent();
    $this->product->update(['track_inventory' => false]);
    $order = ($this->begin)()['order'];
    expect($order->lines()->sole()->snapshot['track_inventory'])->toBeFalse()
        ->and(WebsiteInventoryReservation::query()->count())->toBe(0);
});

test('cart changes respect another checkout hold until cancellation releases the unit', function (): void {
    $other = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1);
    $empty = $this->commerce->cartFor($this->site, null);
    $order = ($this->begin)()['order'];
    expect(fn () => $this->commerce->addToCart($empty, $this->variant, 1))->toThrow(ValidationException::class, 'Only 0 available')
        ->and(fn () => $this->commerce->setCartQuantity($other, $other->items->sole()->id, 1))->toThrow(ValidationException::class, 'Only 0 available')
        ->and($empty->items()->count())->toBe(0);
    $this->commerce->cancel($order, $this->actor);
    expect($this->commerce->addToCart($empty, $this->variant, 1)->items->sole()->quantity)->toBe(1);
});

test('duplicate checkout requests reuse one frozen order payment and stock hold', function (): void {
    $this->freezeTime();
    $first = ($this->begin)();
    $second = ($this->begin)();
    expect($first['url'])->toBe($second['url'])->and($second['order']->id)->toBe($first['order']->id)
        ->and(WebsitePayment::query()->count())->toBe(1)->and(WebsiteInventoryReservation::query()->count())->toBe(1)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)->and(Order::query()->count())->toBe(0);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/checkout/sessions')
        && $request['payment_method_types[0]'] === 'card' && $request['automatic_tax[liability][account]'] === 'acct_payment_pilot'
        && $request['payment_intent_data[application_fee_amount]'] === 40
        && $request['expires_at'] === now()->addMinutes(35)->timestamp && ! isset($request['shipping_address_collection']));
    expect(json_encode(WebsitePayment::query()->sole()->metadata))->not->toContain('retail@example.test')->not->toContain('checkout.stripe.com');
});

test('a lost Stripe creation response retries with the same durable idempotency key', function (): void {
    $this->sessionTimeout = true;
    expect($this->begin)->toThrow(ValidationException::class, 'same checkout');
    expect(WebsitePayment::query()->sole()->provider_session_id)->toBeNull()->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('active');
    $order = ($this->begin)()['order'];
    $payment = $order->payments()->sole();
    expect(WebsiteOrder::query()->count())->toBe(1)->and($payment->provider_session_id)->toBe('cs_fixture_'.$payment->id);
    expect($this->sessionRequests)->toHaveCount(2)->and(array_unique($this->sessionRequests))->toHaveCount(1);
});

test('an early paid webhook can bind a saved attempt before the session response returns', function (): void {
    $this->state = 'paid';
    $this->earlyWebhook = true;
    $order = ($this->begin)()['order'];
    expect($order->payment_status)->toBe('paid')->and($order->payments()->sole()->status)->toBe('paid')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
});

test('open checkout prevents changed buyer details and cart mutations', function (): void {
    ($this->begin)();
    expect(fn () => $this->commerce->setCartQuantity($this->cart, $this->cart->items->first()->id, 0))->toThrow(ValidationException::class, 'Cancel');
    expect(fn () => $this->commerce->addToCart($this->cart, $this->variant, 1))->toThrow(ValidationException::class, 'Cancel');
    $this->buyer['email'] = 'changed@example.test';
    expect($this->begin)->toThrow(ValidationException::class, 'already open');
    expect(WebsiteOrder::query()->count())->toBe(1);
});

test('expired local timestamps never release stock while Stripe still has an open checkout', function (): void {
    $other = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1);
    ($this->begin)();
    $this->travel(45)->minutes();
    expect(fn () => $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1))
        ->toThrow(ValidationException::class, 'Only 0 available');
    $this->payments->reconcile(WebsitePayment::query()->sole());
    expect(fn () => $this->commerce->beginCheckout($other, $this->buyer, 'https://pilot.test/success', 'https://pilot.test/cart'))->toThrow(ValidationException::class, 'enough stock');
    expect(WebsiteInventoryReservation::query()->sole()->status)->toBe('active');
});

test('confirmed expiry releases stock and the next cart can buy the last unit', function (): void {
    ($this->begin)();
    $this->state = 'expired';
    $this->payments->reconcile(WebsitePayment::query()->sole());
    expect(WebsiteInventoryReservation::query()->sole()->status)->toBe('released');
    $other = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1);
    $result = $this->commerce->beginCheckout($other, $this->buyer, 'https://pilot.test/success', 'https://pilot.test/cart');
    expect($result['order']->id)->not->toBe(1)->and(WebsitePayment::query()->where('status', 'expired')->count())->toBe(1);
});

test('provider outage preserves holds and command reports incomplete reconciliation', function (): void {
    ($this->begin)();
    $this->providerDown = true;
    $this->travel(45)->minutes();
    $this->artisan('website:reconcile-payments')->assertFailed();
    expect(WebsiteInventoryReservation::query()->sole()->status)->toBe('active')->and(WebsitePayment::query()->sole()->status)->toBe('pending');
});

test('unknown creation is recovered from the saved customer after its expiry', function (): void {
    $this->sessionTimeout = true;
    expect($this->begin)->toThrow(ValidationException::class);
    $this->travel(45)->minutes();
    $this->state = 'expired';
    $this->artisan('website:reconcile-payments')->assertSuccessful();
    $payment = WebsitePayment::query()->sole();
    expect($payment->provider_session_id)->toBe('cs_fixture_'.$payment->id)->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('released');
});

test('canonical payment components must match before fulfillment is allowed', function (string $field, mixed $value): void {
    $order = ($this->begin)()['order'];
    $this->state = 'paid';
    data_set($this->overrides, $field, $value);
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('payment_review')->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('active');
    expect(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
})->with([
    ['amount_total', 1], ['currency', 'cad'], ['amount_subtotal', 1900], ['total_details.amount_shipping', 100], ['total_details.amount_discount', 1],
    ['automatic_tax.status', 'failed'], ['automatic_tax.liability.account', 'acct_other'], ['payment_intent.amount_received', 1],
    ['payment_intent.transfer_data.destination', 'acct_other'], ['payment_intent.on_behalf_of', 'acct_other'], ['payment_intent.application_fee_amount', 1],
    ['payment_intent.metadata.website_tenant_id', '999'], ['customer.shipping.address.postal_code', '90210'], ['customer.id', 'cus_other'], ['livemode', true],
]);

test('wrong session tenant nonce Connect account and mode events cannot mark an order paid', function (string $change): void {
    $order = ($this->begin)()['order'];
    $this->state = 'paid';
    $event = WebsiteStripeFixture::event($order);
    match ($change) {
        'session' => data_set($event, 'data.object.id', 'cs_foreign'),
        'tenant' => data_set($event, 'data.object.metadata.website_tenant_id', '999'),
        'nonce' => data_set($event, 'data.object.metadata.checkout_nonce', 'wrong'),
        'account' => $event['account'] = 'acct_other',
        'mode' => $event['livemode'] = true,
    };
    $this->commerce->processStripeEvent($event);
    expect($order->fresh()->payment_status)->toBe('pending')->and(WebsiteStripeWebhookEvent::query()->count())->toBe(0);
})->with(['session', 'tenant', 'nonce', 'account', 'mode']);

test('verified tax and duplicate out of order events commit inventory exactly once', function (): void {
    $order = ($this->begin)()['order'];
    $this->tax = 150;
    $this->state = 'paid';
    $event = WebsiteStripeFixture::event($order);
    $this->commerce->processStripeEvent($event);
    $this->commerce->processStripeEvent($event);
    $this->commerce->processStripeEvent(WebsiteStripeFixture::event($order, 'evt_late_expiry', 'checkout.session.expired'));
    $this->commerce->processStripeEvent(['id' => 'evt_card_failed', 'type' => 'payment_intent.payment_failed', 'livemode' => false, 'data' => ['object' => ['id' => 'pi_fixture_'.$order->payments()->sole()->id]]]);
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->tax_cents)->toBe(150)->and($order->fresh()->total_cents)->toBe(2150)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(1)
        ->and(json_encode(WebsiteStripeWebhookEvent::query()->first()->payload))->not->toContain('retail@example.test');
});

test('a stock reduction or cancelled order sends a valid payment to staff review', function (): void {
    $order = ($this->begin)()['order'];
    $this->variant->update(['inventory_quantity' => 0]);
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('paid_review')->and($order->fresh()->paid_at)->not->toBeNull()
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(0);
});

test('cancellation expires the provider checkout before releasing holds', function (): void {
    $order = ($this->begin)()['order'];
    $this->commerce->cancel($order, $this->actor);
    expect($order->fresh()->cancelled_at)->not->toBeNull()->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('released');
    $this->commerce->setCartQuantity($this->cart, $this->cart->items->first()->id, 0);
    expect($this->cart->fresh('items')->items)->toBeEmpty();
});

test('payment winning cancellation remains paid and stock is not released', function (): void {
    $order = ($this->begin)()['order'];
    $this->state = 'paid';
    expect(fn () => $this->commerce->cancel($order, $this->actor))->toThrow(ValidationException::class);
    expect($order->fresh()->payment_status)->toBe('paid')->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('confirmed');
});

test('refunds reverse merchant transfers return application fees and replay without double refund or restock', function (): void {
    $order = ($this->pay)();
    $id = (string) Str::uuid();
    $this->commerce->refund($order, $this->actor, 2000, '', $id);
    $this->commerce->refund($order->fresh(), $this->actor, 2000, '', $id);
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('refunded')->and($order->fresh()->refunded_cents)->toBe(2000)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)->and($this->refunds)->toHaveCount(1);
    $receipt = WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->sole();
    expect($receipt->snapshot['refund_cents'])->toBe(2000)->and($receipt->snapshot['refunded_cents'])->toBe(2000);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/refunds') && $request['reverse_transfer'] === 'true' && $request['refund_application_fee'] === 'true');
    expect(collect(Http::recorded())->filter(fn ($entry) => $entry[0]->method() === 'POST' && str_ends_with($entry[0]->url(), '/refunds')))->toHaveCount(1);
});

test('pending and timed out refunds reserve balance until canonical confirmation', function (): void {
    $order = ($this->pay)();
    $id = (string) Str::uuid();
    $this->refundStatus = 'pending';
    $this->refundTimeout = true;
    expect(fn () => $this->commerce->refund($order, $this->actor, 1500, '', $id))->toThrow(ValidationException::class);
    expect(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(0);
    expect(fn () => $this->commerce->refund($order, $this->actor, 1000, '', (string) Str::uuid()))->toThrow(HttpException::class, 'pending refunds');
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect($order->fresh()->refunded_cents)->toBe(0);
    expect(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(0);
    $key = array_key_first($this->refunds);
    $this->refunds[$key]['status'] = 'succeeded';
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect($order->fresh()->refunded_cents)->toBe(1500)->and($order->fresh()->payment_status)->toBe('partially_refunded');
    $this->commerce->refund($order->fresh(), $this->actor, 500, '', (string) Str::uuid());
    expect($order->fresh()->refunded_cents)->toBe(1500); // second refund is still pending
    $receipt = WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->sole();
    expect($receipt->snapshot['refund_cents'])->toBe(1500)->and($receipt->snapshot['refunded_cents'])->toBe(1500);
});

test('separate confirmed refunds retain each amount and deduplicate webhook readback', function (): void {
    $order = ($this->pay)();
    $this->commerce->refund($order, $this->actor, 300, '', (string) Str::uuid());
    $this->commerce->refund($order->fresh(), $this->actor, 1700, '', (string) Str::uuid());
    $payment = $order->payments()->sole();
    $event = ['id' => 'evt_refund_receipt', 'type' => 'refund.updated', 'livemode' => false,
        'data' => ['object' => ['id' => array_key_last($this->refunds), 'payment_intent' => $payment->provider_payment_intent_id]]];
    $this->payments->processEvent($event);
    $this->payments->processEvent($event);
    $this->payments->reconcileRefunds($payment);
    $receipts = WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->orderBy('id')->get();
    expect($receipts)->toHaveCount(2)->and($receipts->pluck('snapshot')->pluck('refund_cents')->all())->toBe([300, 1700])
        ->and($receipts->pluck('snapshot')->pluck('refunded_cents')->all())->toBe([300, 2000])
        ->and($order->fresh()->payment_status)->toBe('refunded')->and($this->variant->fresh()->inventory_quantity)->toBe(0)
        ->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(1);
});

test('unconfirmed or unsuccessful refund states cannot enqueue a refund receipt', function (string $status): void {
    $order = ($this->pay)();
    $this->refundStatus = $status;
    $this->commerce->refund($order, $this->actor, 500, '', (string) Str::uuid());
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect($order->fresh()->refunded_cents)->toBe(0)->and($order->fresh()->payment_status)->toBe('paid')
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(0);
})->with(['pending', 'requires_action', 'failed', 'canceled']);

test('foreign account mode or tenant refund events cannot create a receipt', function (string $change): void {
    $order = ($this->pay)();
    $payment = $order->payments()->sole();
    $event = ['id' => 'evt_foreign_refund', 'type' => 'refund.updated', 'livemode' => false,
        'data' => ['object' => ['id' => 're_foreign', 'payment_intent' => $payment->provider_payment_intent_id]]];
    match ($change) {
        'account' => $event['account'] = 'acct_other',
        'mode' => $event['livemode'] = true,
        'tenant' => $payment->update(['tenant_id' => Tenant::query()->create(['name' => 'Other receipt tenant', 'slug' => 'other-receipt-tenant'])->id]),
    };
    $before = count(Http::recorded());
    $this->payments->processEvent($event);
    expect(count(Http::recorded()))->toBe($before)->and(WebsiteStripeWebhookEvent::query()->count())->toBe(0)
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(0)
        ->and($order->fresh()->refunded_cents)->toBe(0);
})->with(['account', 'mode', 'tenant']);

function paymentRetestDirectSession($test): array
{
    $account = 'acct_verifiedTest';
    $secret = Str::random(40);
    config(['services.stripe.account_id' => 'acct_testPlatform', 'tenant_payments.stripe_direct_webhooks_verified' => true,
        'managed_website.stripe_connect_webhook_secret' => $secret]);
    TenantPaymentAccount::sole()->update(['provider_account_id' => $account, 'metadata' => ['routing_mode' => 'direct']]);
    $order = ($test->begin)()['order'];
    $payment = $order->payments()->sole();
    $test->tax = 137;
    $total = $order->subtotal_cents + $order->shipping_cents + $test->tax;
    $test->state = 'paid';
    $test->overrides = [
        'automatic_tax' => ['liability' => ['type' => 'self', 'account' => null]],
        'payment_intent' => ['on_behalf_of' => null, 'transfer_data' => null,
            'latest_charge' => ['id' => 'ch_retest', 'object' => 'charge', 'paid' => true, 'captured' => true, 'status' => 'succeeded',
                'livemode' => false, 'currency' => 'usd', 'payment_intent' => 'pi_fixture_'.$payment->id,
                'amount' => $total, 'amount_captured' => $total, 'amount_refunded' => 0, 'refunded' => false, 'disputed' => false]],
    ];
    // A webhook identifies an attempt. The expanded GET determines the receipt and final tax.
    $event = WebsiteStripeFixture::event($order, 'evt_direct_test');
    $event['account'] = $account;
    $event['object'] = 'event';
    $event['data']['object']['payment_intent'] = 'pi_fixture_'.$payment->id;
    $send = function (array $event, ?string $signWith = null) use ($test, $secret) {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $signWith ?? $secret);

        return $test->call('POST', '/webhooks/website-stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature, 'CONTENT_TYPE' => 'application/json',
        ], $body);
    };

    return [$order, $payment, $event, $send];
}

test('connected card webhook retries a failed read and signed out-of-order events cannot duplicate money or stock', function (): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $send($event, config('managed_website.stripe_webhook_secret'))->assertStatus(400);
    $send(['account' => 'acct_unrelated'] + $event)->assertOk();
    $send(['livemode' => true] + $event)->assertOk();
    expect(WebsiteStripeWebhookEvent::count())->toBe(0);
    $this->providerDown = true;
    $send($event)->assertServerError();
    expect(WebsiteStripeWebhookEvent::sole()->processed_at)->toBeNull()
        ->and($order->fresh()->payment_status)->toBe('pending')
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active');
    $this->providerDown = false;
    $send($event)->assertOk();
    $send($event)->assertOk();
    $send(['id' => 'evt_late_expired', 'type' => 'checkout.session.expired'] + $event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->tax_cents)->toBe(137)->and($order->fresh()->total_cents)->toBe(2137)
        ->and($payment->fresh()->amount_cents)->toBe(2137)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
    $this->commerce->refund($order->fresh(), $this->actor, 500, '', (string) Str::uuid());
    expect($order->fresh()->refunded_cents)->toBe(500);
    $key = (string) Str::uuid();
    $this->refundTimeout = true;
    expect(fn () => $this->commerce->refund($order->fresh(), $this->actor, 1637, '', $key))->toThrow(ValidationException::class);
    $refund = ['id' => 'evt_confirmed_refund', 'type' => 'refund.updated', 'data' => ['object' => array_values($this->refunds)[1]]] + $event;
    $send($refund)->assertOk();
    $send($refund)->assertOk();
    $this->commerce->refund($order->fresh(), $this->actor, 1637, '', $key);
    $send(['id' => 'evt_delayed_checkout'] + $event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('refunded')->and($order->fresh()->refunded_cents)->toBe(2137)
        ->and($this->refunds)->toHaveCount(2)->and(WebsiteInventoryReservation::sole()->status)->toBe('confirmed')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
    Http::assertNotSent(fn ($request) => ! $request->hasHeader('Stripe-Account', $event['account']));
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/v1/refunds')
        && ! isset($request['reverse_transfer']) && $request['refund_application_fee'] === 'true');
});

test('a single shipped checkout survives signed provider retries through delivery, inbox and both refunds', function (): void {
    $work = ($this->receiptWorker)();
    config(['managed_website.commerce_shipping_enabled' => true, 'managed_website.commerce_shipping_tenant_ids' => [$this->tenant->id]]);
    IntegrationConnection::query()->create(['tenant_id' => $this->tenant->id, 'provider' => 'easypost', 'external_account_id' => 'native:'.Str::uuid(),
        'status' => IntegrationConnection::STATUS_CONNECTED, 'access_token' => 'EZTK_fixture', 'external_account_secret' => 'carrier-secret']);
    $setup = app(WebsiteShippingSetupService::class);
    $setup->savePolicy($this->site, ['mode' => 'test', 'services' => ['USPS:GroundAdvantage']], $this->actor);
    $setup->savePackage($this->site, ['name' => 'Parcel', 'length_inches' => 12, 'width_inches' => 10, 'height_inches' => 6, 'weight_ounces' => 3,
        'inner_length_inches' => 10, 'inner_width_inches' => 8, 'inner_height_inches' => 4, 'max_items' => 4, 'max_weight_ounces' => 64, 'is_default' => true], $this->actor);
    $this->variant->update(['shipping_weight_ounces' => 12, 'shipping_length_inches' => 3, 'shipping_width_inches' => 2, 'shipping_height_inches' => 1]);
    $this->carrier = function ($request) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v2/shipments') {
            return Http::response(['id' => 'shp_parcel', 'mode' => 'test', 'to_address' => $request['shipment']['to_address'],
                'rates' => [['id' => 'rate_parcel', 'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '5.25', 'currency' => 'USD']]]);
        }
        if ($path === '/v2/shipments/shp_parcel/buy') {
            $this->tracker = ['id' => 'trk_parcel', 'object' => 'Tracker', 'mode' => 'test', 'shipment_id' => 'shp_parcel', 'tracking_code' => 'TEST9400', 'carrier' => 'USPS',
                'status' => 'pre_transit', 'updated_at' => now()->toIso8601String(), 'public_url' => 'https://track.easypost.com/fixture'];
        }
        if (in_array($path, ['/v2/shipments/shp_parcel', '/v2/shipments/shp_parcel/buy'], true)) {
            return Http::response(['tracker' => $this->tracker ?? null] + WebsiteEasyPostFixture::shipment(WebsiteShipment::sole(), isset($this->tracker)));
        }
        if ($path === '/v2/trackers/trk_parcel') {
            return Http::response($this->tracker);
        }
        if ($path === '/v2/events/evt_parcel') {
            return Http::response(['id' => 'evt_parcel', 'object' => 'Event', 'description' => 'tracker.updated',
                'mode' => 'test', 'user_id' => 'user_parcel', 'result' => $this->tracker]);
        }
        throw new RuntimeException('Unexpected carrier fixture request: '.$path);
    };
    $shipping = app(WebsiteCommerceShippingService::class);
    $lifecycle = app(WebsiteShipmentLifecycleService::class);
    $destination = ['name' => 'Retail Buyer', 'street1' => '10 Market Center St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78702', 'country' => 'US'];
    $quote = $shipping->quote($this->cart, $destination)[0];
    $this->buyer = ['fulfillment_method' => 'ship', 'shipping_address' => $destination, 'shipping_rate_quote_id' => $quote->id] + $this->buyer;
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $send($event)->assertOk();
    $send($event)->assertOk();
    $work();
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->shipping_cents)->toBe(525)->and($order->fresh()->tax_cents)->toBe(137)
        ->and($order->fresh()->total_cents)->toBe(2662)->and($payment->fresh()->amount_cents)->toBe(2662)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
    $shipment = $shipping->purchaseLabel($order->fresh(), $quote, $this->actor);
    expect($shipping->purchaseLabel($order->fresh(), $quote, $this->actor)->id)->toBe($shipment->id);
    $lifecycle->pack($shipment, $this->actor);
    $work();
    $lifecycle->handoff($shipment, $this->actor);
    $work();

    Queue::fake([ProcessWebsiteShippingEvent::class]);
    $this->travel(1)->minute();
    $this->tracker['status'] = 'delivered';
    $this->tracker['updated_at'] = now()->toIso8601String();
    $path = '/webhooks/website-easypost';
    $time = now()->format('D, d M Y H:i:s O');
    $payload = json_encode(['id' => 'evt_parcel', 'object' => 'Event', 'user_id' => 'user_parcel', 'mode' => 'test',
        'description' => 'tracker.updated', 'result' => $this->tracker], JSON_THROW_ON_ERROR);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $time, 'HTTP_X_PATH' => $path,
        'HTTP_X_HMAC_SIGNATURE_V2' => 'hmac-sha256-hex='.hash_hmac('sha256', $time.'POST'.$path.$payload, 'carrier-secret')];
    foreach ([1, 2] as $retry) {
        $this->call('POST', $path, [], [], [], $headers, $payload)->assertOk();
        $row = WebsiteShipmentEvent::where('event_type', 'provider_event')->sole();
        (new ProcessWebsiteShippingEvent($row->id))->handle($lifecycle);
    }
    expect($shipment->fresh()->status)->toBe('delivered')->and($order->fresh()->fulfillment_status)->toBe('fulfilled');
    $work();
    foreach ([500, 2162] as $amount) {
        $key = (string) Str::uuid();
        $this->commerce->refund($order->fresh(), $this->actor, $amount, '', $key);
        $refund = ['id' => 'evt_refund_'.$amount, 'type' => 'refund.updated', 'data' => ['object' => end($this->refunds)]] + $event;
        $send($refund)->assertOk();
        $send($refund)->assertOk();
        $this->commerce->refund($order->fresh(), $this->actor, $amount, '', $key);
        $work();
    }
    $send(['id' => 'evt_late_payment'] + $event)->assertOk();
    $notices = WebsiteOrderNotification::where('website_order_id', $order->id)->orderBy('id')->get();
    $messages = Mail::mailer('receipt_queue_test')->getSymfonyTransport()->messages();
    $inbox = app(WebsiteInbox::class)->items($this->site, $this->actor, ['kind' => 'order', 'q' => $order->number]);
    expect($order->fresh()->payment_status)->toBe('refunded')->and($order->fresh()->refunded_cents)->toBe(2662)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)
        ->and(Http::recorded(fn ($request) => str_ends_with($request->url(), '/buy')))->toHaveCount(1)
        ->and(Http::recorded(fn ($request) => str_ends_with($request->url(), '/refunds') && $request->method() === 'POST'))->toHaveCount(2)
        ->and($notices->pluck('kind')->all())->toBe(['confirmed', 'preparing', 'shipped', 'delivered', 'refund_confirmed', 'refund_confirmed'])
        ->and($notices->pluck('status')->unique()->all())->toBe(['accepted'])
        ->and($inbox->pluck('item_id')->sort()->values()->all())->toBe($notices->modelKeys())
        ->and(DB::table('jobs')->where('queue', 'website-order-notifications')->count())->toBe(0)
        ->and($messages)->toHaveCount(6)
        ->and($messages->last()->getOriginalMessage()->getTextBody())->toContain('Refund confirmed: $21.62 USD');
});

test('a connected refund preceding the first paid event cannot confirm stock or allow pickup while refund readback is down', function (): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $refund = ['id' => 're_early', 'amount' => 2137, 'currency' => 'usd', 'status' => 'succeeded',
        'payment_intent' => 'pi_fixture_'.$payment->id];
    $this->refunds[$refund['id']] = $refund;
    $this->overrides['payment_intent']['latest_charge']['amount_refunded'] = 2137;
    $this->overrides['payment_intent']['latest_charge']['refunded'] = true;
    $send(['id' => 'evt_early', 'type' => 'refund.updated', 'data' => ['object' => $refund]] + $event)->assertOk();
    $this->refundReadTimeout = true;
    $send($event)->assertServerError();
    expect($order->fresh()->payment_status)->toBe('paid_review')
        ->and($order->fresh()->refunded_cents)->toBe(0)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active')
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
    $send($event)->assertOk();
    $send($event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('refunded')->and($order->fresh()->refunded_cents)->toBe(2137)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('released')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(0);
});

test('a direct charge contradicting its paid checkout cannot authorize the last item', function (string $field, mixed $value): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $this->overrides['payment_intent']['latest_charge'][$field] = $value;
    $send($event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('payment_review')
        ->and($payment->fresh()->metadata['paid_confirmed'] ?? false)->toBeFalse()
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active');
})->with([
    ['currency', 'cad'], ['amount_captured', 2136], ['payment_intent', 'pi_other'],
    ['paid', false], ['captured', false], ['livemode', true], ['amount_refunded', 2138],
    ['id', 42], ['id', 'pi_not_a_charge'], ['status', 'pending'], ['amount', '2137'], ['amount_refunded', '0'],
    ['refunded', 0], ['refunded', true], ['disputed', 'false'], ['object', 'invoice'],
]);

test('incomplete charge expansion leaves a signed payment retryable without selling stock or confirming pickup', function (string $case): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $this->chargeResponse = function (array &$intent) use ($case): void {
        if ($case === 'missing') {
            unset($intent['latest_charge']);
        } elseif ($case === 'partial') {
            unset($intent['latest_charge']['amount_refunded']);
        } else {
            $intent['latest_charge'] = match ($case) {
                'empty' => [],
                'id only' => 'ch_retest',
                'null' => null,
            };
        }
    };
    $this->refundReadTimeout = true;
    $send($event)->assertStatus(502);
    expect($order->fresh()->payment_status)->toBe('pending')
        ->and($payment->fresh()->status)->toBe('pending')
        ->and(WebsiteStripeWebhookEvent::sole()->processed_at)->toBeNull()
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active')
        ->and(WebsiteOrderNotification::count())->toBe(0)
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
    $this->chargeResponse = null;
    $this->refundReadTimeout = false;
    $send($event)->assertOk();
    $send($event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(data_get($payment->fresh()->metadata, 'receipt.charge_id'))->toBe('ch_retest')
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1)
        ->and(WebsiteOrderNotification::where('kind', 'confirmed')->count())->toBe(1);
})->with(['missing', 'empty', 'id only', 'partial', 'null']);

test('a temporarily missing charge on a later read preserves the verified payment and its one stock movement', function (): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $send($event)->assertOk();
    $receipt = $payment->fresh()->metadata['receipt'];
    $this->chargeResponse = function (array &$intent): void {
        $intent['latest_charge'] = null;
    };
    $later = ['id' => 'evt_duplicate_status'] + $event;
    $send($later)->assertStatus(502);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($payment->fresh()->metadata['receipt'])->toBe($receipt)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('confirmed');
    $this->chargeResponse = null;
    $send($later)->assertOk();
    expect(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1)
        ->and(WebsiteOrderNotification::where('kind', 'confirmed')->count())->toBe(1);
});

test('an observed direct refund or dispute stops an existing paid order before pickup', function (string $case): void {
    [$order, $payment, $event, $send] = paymentRetestDirectSession($this);
    $send($event)->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid');
    if ($case === 'refund') {
        $this->overrides['payment_intent']['latest_charge']['amount_refunded'] = 500;
        $type = 'charge.refunded';
        $object = $this->overrides['payment_intent']['latest_charge'];
    } else {
        $this->overrides['payment_intent']['latest_charge']['disputed'] = true;
        $type = 'charge.dispute.created';
        $object = ['id' => 'dp_test', 'charge' => 'ch_retest', 'payment_intent' => 'pi_fixture_'.$payment->id];
    }
    $later = ['id' => 'evt_later_status', 'type' => $type, 'data' => ['object' => $object]] + $event;
    $send($later)->assertOk();
    $send($later)->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid_review')
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class)
        ->and(fn () => $this->commerce->refund($order->fresh(), $this->actor, 2137, '', (string) Str::uuid()))->toThrow(HttpException::class)
        ->and($this->refunds)->toBe([])
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1);
    if ($case === 'refund') {
        $this->refunds['re_late'] = ['id' => 're_late', 'amount' => 500, 'currency' => 'usd', 'status' => 'succeeded',
            'payment_intent' => 'pi_fixture_'.$payment->id];
        $this->payments->reconcileRefunds($payment);
        $this->commerce->refund($order->fresh(), $this->actor, 1637, '', (string) Str::uuid());
        expect($order->fresh()->refunded_cents)->toBe(2137)->and($order->fresh()->payment_status)->toBe('refunded');
    }
})->with(['refund', 'dispute']);

test('the Store card minimum is checked before customer creation or stock reservation', function (): void {
    $this->variant->update(['price_cents' => 49]);
    expect($this->begin)->toThrow(ValidationException::class, '$0.50')
        ->and(WebsiteOrder::count())->toBe(0)
        ->and(WebsitePayment::count())->toBe(0)
        ->and(WebsiteCustomer::count())->toBe(0)
        ->and(WebsiteInventoryReservation::count())->toBe(0);
    Http::assertNothingSent();
    $this->variant->update(['price_cents' => 50]);
    expect(($this->begin)()['order']->total_cents)->toBe(50)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active');
});

test('a signed pickup sale survives retry, fulfillment and a lost refund response with two accurate receipts', function (): void {
    $work = ($this->receiptWorker)();
    $order = ($this->begin)()['order'];
    expect(($this->begin)()['order']->id)->toBe($order->id)
        ->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('active')
        ->and($this->sessionRequests)->toHaveCount(1);
    expect(fn () => $this->commerce->fulfill($order, $this->actor))->toThrow(HttpException::class);
    $this->state = 'paid';
    $this->tax = 150;
    // The event omits tax. Only the canonical session readback supplies the final amount.
    $send = function (string $event) use ($order): void {
        $payload = json_encode(WebsiteStripeFixture::event($order, $event), JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_payment_fixture');
        $this->call('POST', '/webhooks/website-stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature, 'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
    };
    $send('evt_store_pickup');
    $send('evt_store_pickup');
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->tax_cents)->toBe(150)
        ->and($order->fresh()->total_cents)->toBe(2150)->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('confirmed')
        ->and(WebsiteOrderNotification::query()->sole()->kind)->toBe('confirmed');
    $work();
    $transport = Mail::mailer('receipt_queue_test')->getSymfonyTransport();
    $paid = $transport->messages()->sole()->getOriginalMessage();
    expect($paid->getTo()[0]->getAddress())->toBe('retail@example.test')
        ->and($paid->getTextBody())->toContain('Tax: $1.50')->toContain('Total paid: $21.50 USD');
    $this->commerce->fulfill($order, $this->actor);
    expect(fn () => $this->commerce->fulfill($order, $this->actor))->toThrow(HttpException::class);
    $work();
    expect(WebsiteOrderNotification::query()->where('status', 'accepted')->count())->toBe(2)
        ->and(WebsiteOrderNotification::query()->where('kind', 'picked_up')->count())->toBe(1);
    $key = (string) Str::uuid();
    $this->refundTimeout = true;
    expect(fn () => $this->commerce->refund($order->fresh(), $this->actor, 2150, '', $key))->toThrow(ValidationException::class);
    expect(WebsiteOrderNotification::query()->count())->toBe(2)->and($order->fresh()->refunded_cents)->toBe(0);
    $this->payments->reconcileRefunds($order->payments()->sole());
    $this->commerce->refund($order->fresh(), $this->actor, 2150, '', $key);
    $send('evt_store_late_payment');
    $work();
    expect($order->fresh()->payment_status)->toBe('refunded')->and($order->fresh()->refunded_cents)->toBe(2150)
        ->and($order->fulfillments()->sole()->method)->toBe('pickup')
        ->and(WebsiteOrder::query()->count())->toBe(1)->and(Order::query()->count())->toBe(0)
        ->and(WebsitePayment::query()->count())->toBe(1)->and($this->refunds)->toHaveCount(1)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)
        ->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(1)
        ->and(WebsiteOrderNotification::query()->where('status', 'accepted')->count())->toBe(3)
        ->and(DB::table('jobs')->where('queue', 'website-order-notifications')->count())->toBe(0)
        ->and($transport->messages())->toHaveCount(3)
        ->and($transport->messages()->last()->getOriginalMessage()->getTextBody())->toContain('Refund confirmed: $21.50 USD');
});

test('reviewed Store purchases and refunds update a linked timeline without authorizing native rewards', function (): void {
    offlinePickupStore($this);
    $tenant = $this->tenant->id;
    $this->actor->tenants()->updateExistingPivot($tenant, ['role' => 'owner']);
    $customer = WebsiteCustomer::query()->create(['tenant_id' => $tenant, 'status' => 'active', 'email' => $this->buyer['email']]);
    $profile = MarketingProfile::query()->create(['tenant_id' => $tenant, 'first_name' => 'Retail', 'email' => $customer->email]);
    $snapshots = app(CustomerCommerceSnapshotService::class);
    expect($snapshots->forWebsiteCustomer($customer, $tenant))->toBeNull();
    $link = app(CustomerCommerceLinkService::class)->link($this->actor, $tenant, $profile, 'website_customer', (string) $customer->id, 'Fictional customer identity checked by owner.');
    app(CandleCashService::class)->addRewardAmountIdempotent($profile, 5, 'campaign_reward', 'prior-gift');
    $session = session()->driver();
    $session->put('website_shopper_'.$this->site->id, $customer->id);
    app(WebsiteShopperIdentity::class)->verified($session, $this->site, $customer, $customer->email);
    $this->overrides = ['livemode' => true, 'payment_intent' => ['livemode' => true]];
    $this->tax = 150;
    $buyer = $this->buyer + ['reviewed_identity' => ['profile_id' => 999], 'reward_cents' => 500, 'discount_cents' => 500];
    $order = $this->checkout->begin($this->cart, $buyer, 'https://pilot.test/success', 'https://pilot.test/cart', 'stripe', $session)['order'];
    expect(data_get($order->service_request, 'reviewed_identity'))->toMatchArray(['profile_id' => $profile->id, 'link_id' => $link->id])
        ->and($order->discount_cents)->toBe(0)
        ->and($snapshots->forWebsiteCustomer($customer, $tenant)['confirmed_purchase_count'])->toBe(0);
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    $this->payments->reconcile($order->payments()->sole());
    $check = function (string $status, int $refunded) use ($customer, $profile, $tenant, $order, $snapshots): void {
        $snapshot = $snapshots->forWebsiteCustomer($customer, $tenant);
        expect($snapshot['customer_id'])->toBe($profile->id)
            ->and($snapshot['confirmed_purchase_count'])->toBe(1)
            ->and(collect($snapshot['purchases'])->sole())->toMatchArray([
                'id' => 'website_order:'.$order->id, 'status' => $status, 'amount_minor' => 2150, 'refunded_minor' => $refunded,
            ])->and($snapshot['rewards']['balance'])->toBe('5.00')
            ->and(CandleCashTransaction::query()->sole()->source)->toBe('campaign_reward');
    };
    $check('paid', 0);
    foreach ([[500, 'partially_refunded', 500], [1650, 'refunded', 2150]] as [$amount, $status, $total]) {
        $id = (string) Str::uuid();
        $this->commerce->refund($order->fresh(), $this->actor, $amount, '', $id);
        $this->commerce->refund($order->fresh(), $this->actor, $amount, '', $id);
        $this->payments->reconcileRefunds($order->payments()->sole());
        $check($status, $total);
    }
    expect($this->refunds)->toHaveCount(2)
        ->and($snapshots->forWebsiteCustomer($customer, $tenant + 1))->toBeNull();
});

function configureOfflineRewardsStore($test, bool $optIn = true): void
{
    offlinePickupStore($test);
    $tenant = $test->tenant->id;
    $test->actor->tenants()->updateExistingPivot($tenant, ['role' => 'owner']);
    foreach (['customers', 'rewards'] as $key) {
        TenantModuleEntitlement::query()->create(['tenant_id' => $tenant, 'module_key' => $key,
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included',
            'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
    }
    foreach ([
        TenantRewardsPolicyService::POLICY_KEY => ['earning_rules' => ['enable_order_based_earning' => true, 'purchase_earn_bps' => 300]],
        TenantRewardsPolicyService::PROGRAM_KEY => ['max_wallet_balance_dollars' => 10],
        TenantRewardsPolicyService::ACCESS_STATE_KEY => ['launch_state' => 'published', 'test_mode' => false],
        TenantRewardsPolicyService::VERSION_META_KEY => ['current_version' => 1],
    ] as $key => $value) {
        TenantMarketingSetting::query()->updateOrCreate(['tenant_id' => $tenant, 'key' => $key], ['value' => $value]);
    }
    $test->rewards = app(WebsitePurchaseRewards::class);
    $test->optUrl = route('managed-website.store-launch', ['tenant' => $test->tenant->slug]);
    $test->opt = fn (string $choice) => ['action' => 'rewards', 'reward_choice' => $choice,
        'confirm_rewards' => 1, 'reward_revision' => $test->rewards->settings($test->site)['revision']];
    if ($optIn) {
        $test->actingAs($test->actor)->post($test->optUrl, ($test->opt)('on'))->assertRedirect()->assertSessionDoesntHaveErrors();
    }
    $customer = $test->shopper = WebsiteCustomer::query()->create(['tenant_id' => $tenant, 'status' => 'active', 'email' => $test->buyer['email']]);
    $profile = $test->walletOwner = MarketingProfile::query()->create(['tenant_id' => $tenant, 'first_name' => 'Retail', 'email' => $customer->email]);
    $test->wallet = app(CandleCashService::class);
    $test->link = app(CustomerCommerceLinkService::class)->link($test->actor, $tenant, $profile, 'website_customer', (string) $customer->id, 'Fictional customer identity checked by owner.');
    $session = session()->driver();
    $session->put('website_shopper_'.$test->site->id, $customer->id);
    app(WebsiteShopperIdentity::class)->verified($session, $test->site, $customer, $customer->email);
    $test->overrides = ['livemode' => true, 'payment_intent' => ['livemode' => true]];
    $test->rewardCheckout = fn () => $test->checkout->begin($test->cart,
        $test->buyer + ['purchase_earn_bps' => 10000, 'native_rewards' => ['profile_id' => 999]],
        'https://pilot.test/success', 'https://pilot.test/cart', 'stripe', $session)['order'];
    $test->rewardPay = function (WebsiteOrder $order) use ($test): void {
        $test->state = 'paid';
        $test->payments->reconcile($order->payments()->sole());
        $test->payments->reconcile($order->payments()->sole());
    };
    $test->rewardRefund = function (WebsiteOrder $order, int $amount) use ($test): void {
        $id = (string) Str::uuid();
        $test->commerce->refund($order->fresh(), $test->actor, $amount, '', $id);
        $test->commerce->refund($order->fresh(), $test->actor, $amount, '', $id);
        $test->payments->reconcileRefunds($order->payments()->sole());
    };
}

function configureOfflineRedemptionStore($test, bool $accept = true): void
{
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($test);
    CandleCashReward::create(['name' => 'Fictional Store credit', 'candle_cash_cost' => 10,
        'reward_type' => 'coupon', 'reward_value' => '10USD', 'is_active' => true]);
    $test->wallet->addRewardAmountIdempotent($test->walletOwner, 10, 'offline_fixture', 'opening');
    $test->redemption = app(WebsiteRewardRedemption::class);
    $test->acceptCredit = fn ($choice) => ['action' => 'redemption', 'reward_choice' => $choice,
        'confirm_rewards' => 1, 'reward_revision' => $test->redemption->settings($test->site)['revision']];
    $test->quoteCredit = fn () => $test->redemption->quote($test->site, $test->cart->fresh(), session()->driver());
    $test->balance = fn () => $test->wallet->currentBalance($test->walletOwner);
    if ($accept) {
        $test->post($test->optUrl, ($test->acceptCredit)('on'))->assertRedirect()->assertSessionDoesntHaveErrors();
        $quote = ($test->quoteCredit)();
        expect($quote)->toMatchArray(['amount_cents' => 1000]);
        $test->buyer['reward_quote'] = $quote['token'];
    }
}

test('native redemption reserves once and earns on net goods before returning credit only after full refund', function (): void {
    configureOfflineRedemptionStore($this);
    $this->tax = 150;
    $order = ($this->rewardCheckout)();
    $status = fn () => data_get($order->payments()->sole()->metadata, 'native_redemption.status');
    expect(($this->rewardCheckout)()->id)->toBe($order->id)
        ->and($order->subtotal_cents)->toBe(2000)->and($order->discount_cents)->toBe(1000)->and($order->total_cents)->toBe(1000)
        ->and($this->sessions['cs_fixture_'.$order->payments()->sole()->id]['net'])->toBe(1000)
        ->and($order->payments()->sole()->metadata['application_fee_cents'])->toBe(20)
        ->and($status())->toBe('reserved')->and(($this->balance)())->toBe(0.0)
        ->and(CandleCashRedemption::sole()->status)->toBe('reserved');
    ($this->rewardPay)($order);
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->total_cents)->toBe(1150)
        ->and($status())->toBe('redeemed')->and(CandleCashRedemption::sole()->status)->toBe('redeemed')
        ->and(($this->balance)())->toBe(0.3)->and($this->variant->fresh()->inventory_quantity)->toBe(0);
    ($this->rewardRefund)($order, 500);
    expect($status())->toBe('partial_review')->and(($this->balance)())->toBe(0.3);
    $this->post($this->optUrl, ($this->acceptCredit)('off'))->assertRedirect()->assertSessionDoesntHaveErrors();
    ($this->rewardRefund)($order, 650);
    expect($status())->toBe('restored')->and(($this->balance)())->toBe(10.0)
        ->and(CandleCashRedemption::sole()->status)->toBe('refunded')
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(2)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe(2)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1);
});

test('native redemption reverses prior earnings once on a confirmed full refund even if marketing is paused or readback fails', function (string $case): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    expect(($this->balance)())->toBe(0.3);
    config(['managed_website.store_rewards_enabled' => $case === 'readback']);
    $this->refundReadTimeout = $case === 'readback';
    $key = (string) Str::uuid();
    $refund = fn () => $this->commerce->refund($order->fresh(), $this->actor, 1000, '', $key);
    if ($this->refundReadTimeout) {
        expect($refund)->toThrow(ValidationException::class, 'confirmation is delayed');
    } else {
        $refund();
    }
    expect(($this->balance)())->toBe(10.0)
        ->and($order->fresh()->payment_status)->toBe('refunded')
        ->and(data_get($order->payments()->sole()->metadata, 'native_rewards.status'))->toBe('refunded')
        ->and(data_get($order->payments()->sole()->metadata, 'native_redemption.status'))->toBe('restored');
    $refund();
    config(['managed_website.store_rewards_enabled' => true]);
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect(($this->balance)())->toBe(10.0)
        ->and($this->refunds)->toHaveCount(1)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe(2)
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(2);
})->with(['paused', 'readback']);

test('native rewards do not post a first award during a pause but reverse confirmed partial refunds of posted awards', function (bool $previouslyPaid): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    if ($previouslyPaid) {
        ($this->rewardPay)($order);
    }
    config(['managed_website.store_rewards_enabled' => false]);
    ($this->rewardPay)($order);
    ($this->rewardRefund)($order, 500);
    expect(($this->balance)())->toBe($previouslyPaid ? 0.15 : 0.0)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe($previouslyPaid ? 2 : 0);
    ($this->rewardRefund)($order, 500);
    expect(($this->balance)())->toBe(10.0)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe($previouslyPaid ? 3 : 0);
})->with([true, false]);

test('native redemption avoids restoring credit on its own if the refund award adjustment fails and recovers on readback', function (): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    $interrupt = true;
    CandleCashTransaction::creating(function (CandleCashTransaction $entry) use (&$interrupt): void {
        if ($interrupt && $entry->source === 'website_purchase' && $entry->type === 'adjustment') {
            $interrupt = false;
            throw new RuntimeException('Simulated reward reversal interruption');
        }
    });
    $key = (string) Str::uuid();
    expect(fn () => $this->commerce->refund($order->fresh(), $this->actor, 1000, '', $key))
        ->toThrow(RuntimeException::class, 'Simulated reward reversal interruption')
        ->and(($this->balance)())->toBe(0.3)
        ->and(CandleCashRedemption::sole()->status)->toBe('redeemed')
        ->and($order->fresh()->refunded_cents)->toBe(0)
        ->and($this->refunds)->toHaveCount(1);
    $this->payments->reconcileRefunds($order->payments()->sole());
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect(($this->balance)())->toBe(10.0)
        ->and(CandleCashRedemption::sole()->status)->toBe('refunded')
        ->and($order->fresh()->refunded_cents)->toBe(1000)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe(2)
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(2)
        ->and($this->refunds)->toHaveCount(1);
});

test('native redemption requires separate owner consent and a verified shopper for reservation and recovery', function (): void {
    configureOfflineRedemptionStore($this, false);
    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $url = $host.'/checkout/website';
    $home = route('managed-website.index', ['tenant' => $this->tenant->slug]);
    $this->withSession(['website_cart_'.$this->site->id => $this->cart->token]);
    $this->get($host.'/cart')->assertOk()->assertDontSee('name="reward_quote"', false);
    $this->get($home)->assertOk()->assertSeeText('Accept reward credit at checkout');
    $choice = ($this->acceptCredit)('on');
    $this->post($this->optUrl, array_diff_key($choice, ['confirm_rewards' => 1]))->assertSessionHasErrors('confirm_rewards');
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'admin']);
    $this->post($this->optUrl, $choice)->assertForbidden();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'owner']);
    $this->post($this->optUrl, $choice)->assertSessionDoesntHaveErrors();
    $this->post($this->optUrl, $choice)->assertSessionHasErrors('reward_choice');
    $offer = ($this->quoteCredit)();
    $this->get($host.'/cart')->assertOk()->assertSeeText('Use $10.00 reward credit')->assertSeeText('Items after credit $10.00')
        ->assertSee($offer['token'])->assertDontSee($this->walletOwner->email);
    // Preserve RFC validation without contacting a DNS server for fictional addresses.
    Validator::resolver(fn (...$arguments) => new class(...$arguments) extends Illuminate\Validation\Validator
    {
        public function validateEmail($attribute, $value, $parameters)
        {
            return parent::validateEmail($attribute, $value, array_diff($parameters, ['dns']));
        }
    });
    $this->post($url, $this->buyer + ['reward_quote' => $offer['token'], 'payment_provider' => 'shop_pay'])
        ->assertSessionHasErrors('reward_quote');
    Http::assertNothingSent();
    $this->post($url, $this->buyer + ['reward_quote' => $offer['token'], 'discount_cents' => 1900])->assertRedirect()->assertSessionDoesntHaveErrors();
    $order = WebsiteOrder::sole();
    expect($order->discount_cents)->toBe(1000);
    $this->get($host.'/cart')->assertSeeText('Reward credit is reserved');
    $this->post($url.'/resume')->assertRedirect('https://checkout.stripe.com/c/pay/cs_fixture_'.$order->payments()->sole()->id);
    $this->post($host.'/account/logout')->assertRedirect();
    $this->get($host.'/cart')->assertOk()->assertSeeText('Sign in with your original account')->assertDontSeeText('Resume secure checkout');
    $this->post($url.'/resume')->assertForbidden();
    $this->post($url.'/cancel')->assertForbidden();
    expect(($this->balance)())->toBe(0.0)->and(WebsiteInventoryReservation::sole()->status)->toBe('active');
});

test('native redemption denies forged expired or incompatible cart choices before creating any hold', function (string $case): void {
    configureOfflineRedemptionStore($this);
    match ($case) {
        'token' => $this->buyer['reward_quote'] = str_repeat('0', 64),
        'price' => $this->variant->update(['price_cents' => 1900]),
        'sale' => $this->variant->update(['compare_at_price_cents' => 2500]),
        'account' => $this->buyer['email'] = 'other@example.test',
        'logged out' => app(WebsiteShopperIdentity::class)->forget(session()->driver(), $this->site),
        'link' => $this->link->delete(),
        'wallet' => $this->wallet->addRewardAmountIdempotent($this->walletOwner, -1, 'offline_fixture', 'spent'),
        'paused' => $this->post($this->optUrl, ($this->acceptCredit)('off'))->assertSessionDoesntHaveErrors(),
        'excluded' => TenantMarketingSetting::query()->forTenantId($this->tenant->id)->where('key', TenantRewardsPolicyService::PROGRAM_KEY)
            ->firstOrFail()->update(['value' => ['exclusions' => ['products' => ['foreign-product']]]]),
        'cart' => $this->cart = $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1),
    };
    expect(fn () => ($this->rewardCheckout)())->toThrow(ValidationException::class, 'offer changed')
        ->and(WebsiteOrder::count())->toBe(0)->and(WebsitePayment::count())->toBe(0)
        ->and(WebsiteInventoryReservation::count())->toBe(0)->and(CandleCashRedemption::count())->toBe(0)
        ->and(($this->balance)())->toBe($case === 'wallet' ? 9.0 : 10.0);
    Http::assertNothingSent();
})->with(['token', 'price', 'sale', 'account', 'logged out', 'link', 'wallet', 'paused', 'excluded', 'cart']);

test('native redemption keeps holds on a lost response and releases once after authoritative cancellation even if rollout paused', function (): void {
    configureOfflineRedemptionStore($this);
    $this->sessionTimeout = true;
    expect(fn () => ($this->rewardCheckout)())->toThrow(ValidationException::class, 'same checkout')
        ->and(CandleCashRedemption::sole()->status)->toBe('reserved')->and(($this->balance)())->toBe(0.0);
    $order = ($this->rewardCheckout)();
    $payment = $order->payments()->sole();
    expect(array_unique($this->sessionRequests))->toHaveCount(1)->and(WebsiteOrder::count())->toBe(1);
    config(['managed_website.store_rewards_enabled' => false, 'managed_website.store_sales_enabled' => false]);
    $this->providerDown = true;
    expect(fn () => $this->checkout->cancelPayment($payment))->toThrow(ConnectionException::class)
        ->and(CandleCashRedemption::sole()->status)->toBe('reserved')->and(($this->balance)())->toBe(0.0);
    $this->providerDown = false;
    $this->checkout->cancelPayment($payment);
    $this->payments->reconcile($payment);
    expect($order->fresh()->payment_status)->toBe('expired')
        ->and(CandleCashRedemption::sole()->status)->toBe('released')->and(($this->balance)())->toBe(10.0)
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(2)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('released')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1);
    config(['managed_website.store_rewards_enabled' => true, 'managed_website.store_sales_enabled' => true]);
    expect(($this->quoteCredit)()['token'])->not->toBe($this->buyer['reward_quote'])
        ->and(fn () => ($this->rewardCheckout)())->toThrow(ValidationException::class, 'offer changed')
        ->and(CandleCashRedemption::count())->toBe(1)->and(WebsiteOrder::count())->toBe(1);
});

test('native redemption keeps the original reservation if an expired session contradicts a captured intent', function (): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    $this->overrides['payment_intent'] = ['status' => 'succeeded', 'amount_received' => 1000];
    expect(fn () => $this->checkout->cancelPayment($order->payments()->sole()))->toThrow(ValidationException::class)
        ->and($order->fresh()->payment_status)->toBe('payment_review')
        ->and(CandleCashRedemption::sole()->status)->toBe('reserved')->and(($this->balance)())->toBe(0.0)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active');
});

test('native redemption prevents payment substitution and applies each remaining cent before automatic tax', function (): void {
    configureOfflineRedemptionStore($this);
    expect(fn () => $this->checkout->begin($this->cart, $this->buyer, '', '', 'shop_pay', session()->driver()))->toThrow(HttpException::class);
    config(['managed_website.store_rewards_enabled' => false]);
    expect(fn () => ($this->rewardCheckout)())->toThrow(HttpException::class);
    config(['managed_website.store_rewards_enabled' => true]);
    $this->variant->update(['price_cents' => 700, 'inventory_quantity' => 3]);
    $this->commerce->setCartQuantity($this->cart, $this->cart->items->sole()->id, 3);
    $this->buyer['reward_quote'] = ($this->quoteCredit)()['token'];
    $order = ($this->rewardCheckout)();
    $payload = $order->service_request['checkout']['request'];
    expect($payload['line_items[0][price_data][unit_amount]'])->toBe(366)->and($payload['line_items[0][quantity]'])->toBe(1)
        ->and($payload['line_items[1][price_data][unit_amount]'])->toBe(367)->and($payload['line_items[1][quantity]'])->toBe(2)
        ->and($payload['line_items[1][price_data][tax_behavior]'])->toBe('exclusive');
    $this->tax = 85;
    ($this->rewardPay)($order);
    $order->refresh();
    expect($order->total_cents)->toBe(1185)->and($order->tax_cents)->toBe(85)->and(($this->balance)())->toBe(0.33)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)
        ->and(WebsiteOrderNotification::sole()->snapshot)->toMatchArray(['subtotal_cents' => 2100, 'discount_cents' => 1000, 'tax_cents' => 85, 'total_cents' => 1185]);
    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $this->get($host.'/checkout/website/success?order='.$order->number.'&token='.$order->lookup_token)
        ->assertOk()->assertSeeText('Reward credit')->assertSeeText('−$10.00')->assertSeeText('$11.85');
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id])
        ->get($host.'/website/orders/'.$order->id)->assertOk()->assertSeeText('Applied to merchandise before tax.');
});

test('native redemption rejects a mismatched provider readback and retains holds for review', function (array $changes): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    $this->overrides += $changes;
    ($this->rewardPay)($order);
    expect($order->fresh()->payment_status)->toBe('payment_review')
        ->and(CandleCashRedemption::sole()->status)->toBe('reserved')->and(($this->balance)())->toBe(0.0)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1);
})->with([
    'original gross' => [['amount_subtotal' => 2000]],
    'stacked discount' => [['total_details' => ['amount_discount' => 100]]],
    'incorrect tax' => [['total_details' => ['amount_tax' => 500]]],
]);

test('native redemption respects shared storefront limits and the original wallet after a customer link change', function (): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, 10, 'offline_fixture', 'later');
    $attempt = $this->wallet->requestStorefrontRedemption($this->walletOwner, $this->wallet->storefrontReward($this->tenant->id));
    expect($attempt['state'])->toBe('redemption_blocked')->and(CandleCashRedemption::count())->toBe(1);
    $replacement = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Unrelated']);
    $this->link->update(['marketing_profile_id' => $replacement->id]);
    ($this->rewardPay)($order);
    expect($order->fresh()->payment_status)->toBe('paid_review')->and(($this->balance)())->toBe(10.0)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
    ($this->rewardRefund)($order, 1000);
    expect(($this->balance)())->toBe(20.0)->and(CandleCashRedemption::sole()->status)->toBe('refunded')
        ->and(CandleCashTransaction::where('marketing_profile_id', $replacement->id)->count())->toBe(0)
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('released');
});

test('native redemption spends and restores only whole eligible dollars when partial redemption is enabled', function (): void {
    configureOfflineRedemptionStore($this, false);
    TenantMarketingSetting::query()->forTenantId($this->tenant->id)->where('key', TenantRewardsPolicyService::PROGRAM_KEY)
        ->firstOrFail()->update(['value' => ['max_wallet_balance_dollars' => 10, 'partial_redemption_enabled' => true,
            'minimum_purchase_dollars' => 5, 'redeem_increment_dollars' => 10, 'max_open_codes' => 1, 'max_redeemable_per_order_dollars' => 10]]);
    $this->post($this->optUrl, ($this->acceptCredit)('on'))->assertSessionDoesntHaveErrors();
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, -4.25, 'offline_fixture', 'spent');
    $offer = ($this->quoteCredit)();
    expect($offer)->toMatchArray(['amount_cents' => 500, 'net_cents' => 1500]);
    $this->buyer['reward_quote'] = $offer['token'];
    $order = ($this->rewardCheckout)();
    expect(($this->balance)())->toBe(0.75)->and(CandleCashRedemption::sole()->candle_cash_spent)->toBe(5);
    ($this->rewardPay)($order);
    expect(($this->balance)())->toBe(1.2);
    ($this->rewardRefund)($order, 1500);
    expect(($this->balance)())->toBe(5.75);
});

test('native redemption enforces online minimum and once daily rules even after a canceled reservation', function (): void {
    config(['marketing.candle_cash.tenant_channel_rules.payment-pilot' => ['online_amount' => 10,
        'online_minimum_subtotal_cents' => 2000, 'max_redemptions_per_customer_per_day' => 1, 'redemption_timezone' => 'America/New_York']]);
    configureOfflineRedemptionStore($this);
    $this->variant->update(['price_cents' => 1999]);
    expect(($this->quoteCredit)())->toBeNull();
    $this->variant->update(['price_cents' => 2000]);
    $order = ($this->rewardCheckout)();
    $this->checkout->cancelPayment($order->payments()->sole());
    expect(($this->balance)())->toBe(10.0)->and(($this->quoteCredit)())->toBeNull();
    $this->travel(26)->hours();
    expect(($this->quoteCredit)())->toMatchArray(['amount_cents' => 1000]);
});

test('native redemption hides offers below the card minimum or unable to keep every line payable', function (): void {
    configureOfflineRedemptionStore($this);
    $this->variant->update(['price_cents' => 1049]);
    expect(($this->quoteCredit)())->toBeNull();
    $this->variant->update(['price_cents' => 1]);
    $second = $this->commerce->saveProduct($this->site, ['title' => 'A second item', 'product_type' => 'physical',
        'status' => 'active', 'price' => '18.00', 'track_inventory' => true, 'inventory_quantity' => 1, 'is_available' => true]);
    $this->commerce->addToCart($this->cart, $second->variants->first(), 1);
    expect(($this->quoteCredit)())->toBeNull()
        ->and(fn () => ($this->rewardCheckout)())->toThrow(ValidationException::class, 'offer changed')
        ->and(($this->balance)())->toBe(10.0)->and(CandleCashRedemption::count())->toBe(0)
        ->and(WebsiteInventoryReservation::count())->toBe(0)->and(WebsiteOrder::count())->toBe(0)
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(0);
    Http::assertNothingSent();
});

test('native redemption rolls back a failed checkout after wallet debit and permits one clean retry', function (): void {
    configureOfflineRedemptionStore($this);
    $broken = Mockery::mock($this->wallet);
    $broken->shouldReceive('addRewardAmountIdempotent')->once()->andReturnUsing(function (...$args) {
        $this->wallet->addRewardAmountIdempotent(...$args);
        throw new RuntimeException('Fictional failure after reservation');
    });
    app()->instance(CandleCashService::class, $broken);
    expect(fn () => ($this->rewardCheckout)())->toThrow(RuntimeException::class, 'Fictional failure after reservation')
        ->and(($this->balance)())->toBe(10.0)->and(CandleCashRedemption::count())->toBe(0)
        ->and(WebsiteInventoryReservation::count())->toBe(0)->and(WebsiteOrder::count())->toBe(0)
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(0);
    Http::assertNothingSent();
    app()->instance(CandleCashService::class, $this->wallet);
    ($this->rewardCheckout)();
    expect(CandleCashRedemption::sole()->status)->toBe('reserved')->and(($this->balance)())->toBe(0.0);
});

test('native redemption does not restore on an unconfirmed refund and recovers one lost provider response', function (): void {
    configureOfflineRedemptionStore($this);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    $this->refundTimeout = true;
    $key = (string) Str::uuid();
    $refund = fn () => $this->commerce->refund($order->fresh(), $this->actor, 1000, '', $key);
    expect($refund)->toThrow(ValidationException::class, 'unconfirmed')
        ->and(($this->balance)())->toBe(0.3)->and(CandleCashRedemption::sole()->status)->toBe('redeemed');
    $this->payments->reconcileRefunds($order->payments()->sole());
    $refund();
    expect(($this->balance)())->toBe(10.0)->and(CandleCashRedemption::sole()->status)->toBe('refunded')
        ->and(CandleCashTransaction::where('source', 'website_redemption')->count())->toBe(2)
        ->and($this->refunds)->toHaveCount(1)->and($order->fresh()->payment_status)->toBe('refunded');
});

test('native checkout sends changes to stock tracking during payment to review', function (bool $tracked): void {
    $this->product->update(['track_inventory' => $tracked]);
    $order = ($this->begin)()['order'];
    $this->product->update(['track_inventory' => ! $tracked]);
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('paid_review')->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(0)
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
})->with([true, false]);

test('native rewards use the frozen merchant rate once and put an ambiguous refund into review until full confirmation', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $this->tax = 150;
    $order = ($this->rewardCheckout)();
    $entry = fn () => data_get($order->payments()->sole()->metadata, 'native_rewards');
    expect($entry())->toMatchArray(['status' => 'pending', 'rate_bps' => 300, 'posted_cents' => 0]);
    TenantMarketingSetting::query()->forTenantId($this->tenant->id)->where('key', TenantRewardsPolicyService::POLICY_KEY)
        ->firstOrFail()->update(['value' => ['earning_rules' => ['enable_order_based_earning' => true, 'purchase_earn_bps' => 800]]]);
    expect(($this->rewardCheckout)()->id)->toBe($order->id);
    ($this->rewardPay)($order);
    expect($entry())->toMatchArray(['status' => 'applied', 'award_cents' => 60, 'posted_cents' => 60])
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.6)
        ->and(CandleCashTransaction::query()->sole()->source)->toBe('website_purchase');
    ($this->rewardRefund)($order, 500);
    expect($entry())->toMatchArray(['status' => 'allocation_review', 'posted_cents' => 60])
        ->and(CandleCashTransaction::query()->count())->toBe(1);
    $this->post($this->optUrl, ($this->opt)('off'))->assertRedirect()->assertSessionDoesntHaveErrors();
    ($this->rewardRefund)($order, 1650);
    expect($entry())->toMatchArray(['status' => 'refunded', 'posted_cents' => 0])
        ->and(CandleCashTransaction::query()->count())->toBe(2)
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.0)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
});

test('a verified shopper can save a product, earn once, review after pickup and see the review removed after refund', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    foreach (['wishlist', 'reviews'] as $key) {
        TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => $key,
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included',
            'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
    }
    configureOfflineRewardsStore($this);
    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $account = $host.'/account';
    $wishlist = $account.'/wishlist/'.$this->product->id;
    $product = $host.'/products/'.$this->product->handle;
    $review = ['rating' => 5, 'body' => 'A sturdy fictional kit.', 'status' => 'published'];
    $this->post($account.'/logout')->assertRedirect();
    $this->post($wishlist)->assertForbidden();
    $token = Str::random(64);
    Cache::put('website-shopper-link:'.hash('sha256', $token), [
        'tenant_id' => $this->tenant->id, 'site_id' => $this->site->id, 'email' => $this->shopper->email,
    ], now()->addMinutes(15));
    $this->post($account.'/verify/'.$token)->assertRedirect();
    $this->post($wishlist)->assertRedirect();
    $this->post($wishlist)->assertRedirect();
    expect(DB::table('website_wishlist_items')->sole()->website_customer_id)->toBe($this->shopper->id);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    $this->post($product.'/reviews', $review)->assertForbidden();
    $this->travel(2)->minutes();
    $this->commerce->fulfill($order->fresh(), $this->actor);
    $this->post($product.'/reviews', $review)->assertRedirect()->assertSessionDoesntHaveErrors();
    $record = WebsiteProductReview::query()->sole();
    expect($record->status)->toBe('pending')->and($record->website_order_id)->toBe($order->id);
    $this->get($product)->assertOk()->assertDontSeeText($review['body']);
    $this->actingAs($this->actor)->post('https://app.theeverbranch.com/website/store-reviews/'.$record->id.'?tenant='.$this->tenant->slug,
        ['decision' => 'published', 'expected' => 'pending'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get($product)->assertOk()->assertSeeText($review['body'])->assertDontSeeText($this->shopper->email);
    expect(CandleCashTransaction::query()->count())->toBe(1)->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.6);
    ($this->rewardRefund)($order, 2000);
    $this->get($product)->assertOk()->assertDontSeeText($review['body'])->assertSeeText('Remove from wishlist');
    $this->delete($wishlist)->assertRedirect();
    expect(DB::table('website_wishlist_items')->count())->toBe(0)->and(CandleCashTransaction::query()->count())->toBe(2)
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.0);
});

test('native rewards require a verified owner and explicit confirmation for current published terms', function (): void {
    config(['managed_website.store_rewards_enabled' => false]);
    configureOfflineRewardsStore($this, false);
    $on = ($this->opt)('on');
    $actor = $this->actor;
    $actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'admin']);
    $this->actingAs($actor)->post($this->optUrl, $on)->assertForbidden();
    $actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'owner']);
    $this->post($this->optUrl, array_diff_key($on, ['confirm_rewards' => 1]))->assertSessionHasErrors('confirm_rewards');
    $this->post($this->optUrl, ['reward_revision' => str_repeat('a', 64)] + $on)->assertSessionHasErrors('reward_choice');
    $home = route('managed-website.index', ['tenant' => $this->tenant->slug]);
    $this->get($home)->assertOk()->assertSeeText('Opt in to Store rewards')->assertSeeText('3.00%')
        ->assertSeeText('Saving a preference does not issue credit');
    $this->post($this->optUrl, $on + ['reward_rate' => '90'])->assertSessionHasErrors('reward_rate');
    $this->post($this->optUrl, $on)->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->post($this->optUrl, $on)->assertSessionHasErrors('reward_choice');
    $this->get($home)->assertOk()->assertSeeText('Stop earning on new orders');
    $this->post($this->optUrl, ($this->opt)('off'))->assertRedirect()->assertSessionDoesntHaveErrors();
    TenantMarketingSetting::query()->forTenantId($this->tenant->id)->where('key', TenantRewardsPolicyService::ACCESS_STATE_KEY)
        ->firstOrFail()->update(['value' => ['launch_state' => 'published', 'test_mode' => true]]);
    $this->post($this->optUrl, ($this->opt)('on'))->assertSessionHasErrors('reward_choice');
    expect($this->rewards->settings($this->site)['enabled'])->toBeFalse()->and(CandleCashTransaction::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('a Store owner can set a native rewards percentage without publishing a shared policy or changing an open checkout', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this, false);
    $settings = TenantMarketingSetting::query()->forTenantId($this->tenant->id)->whereIn('key', [
        TenantRewardsPolicyService::POLICY_KEY, TenantRewardsPolicyService::PROGRAM_KEY,
        TenantRewardsPolicyService::ACCESS_STATE_KEY, TenantRewardsPolicyService::VERSION_META_KEY,
    ]);
    (clone $settings)->delete();
    $home = route('managed-website.index', ['tenant' => $this->tenant->slug]);
    $this->actingAs($this->actor)->get($home)->assertOk()->assertSeeText('Store reward percentage')
        ->assertSeeText('Other sales channels keep their own settings.');
    foreach (['', '0', '-1', '5.123', '4e1', '100.01'] as $invalid) {
        $this->post($this->optUrl, ($this->opt)('on') + ['reward_rate' => $invalid])->assertSessionHasErrors('reward_rate');
    }
    $this->post($this->optUrl, ($this->opt)('on') + ['reward_rate' => '4.25'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get($home)->assertOk()->assertSeeText('Your Store rate is 4.25%')->assertSeeText('Update Store rate');
    $order = ($this->rewardCheckout)();
    $this->post($this->optUrl, ($this->opt)('on') + ['reward_rate' => '1.50'])->assertRedirect()->assertSessionDoesntHaveErrors();
    ($this->rewardPay)($order);
    expect(data_get($order->payments()->sole()->metadata, 'native_rewards'))->toMatchArray([
        'status' => 'applied', 'rate_bps' => 425, 'rate_source' => 'store', 'posted_cents' => 85,
    ])->and($this->rewards->settings($this->site)['terms']['rate_bps'])->toBe(150)
        ->and($settings->count())->toBe(0);
});

test('native rewards never authorize a later backfill for an ineligible checkout', function (string $blocked): void {
    config(['managed_website.store_rewards_enabled' => $blocked !== 'rollout']);
    configureOfflineRewardsStore($this, $blocked !== 'opt in');
    match ($blocked) {
        'verification' => app(WebsiteShopperIdentity::class)->forget(session()->driver(), $this->site),
        'owner link' => $this->link->delete(),
        'rate' => TenantMarketingSetting::query()->forTenantId($this->tenant->id)->where('key', TenantRewardsPolicyService::POLICY_KEY)->delete(),
        default => null,
    };
    $order = ($this->rewardCheckout)();
    expect(data_get($order->payments()->sole()->metadata, 'native_rewards'))->toBeNull();
    config(['managed_website.store_rewards_enabled' => true]);
    if ($blocked === 'opt in') {
        $this->actingAs($this->actor)->post($this->optUrl, ($this->opt)('on'))->assertRedirect()->assertSessionDoesntHaveErrors();
    }
    ($this->rewardPay)($order);
    expect($order->fresh()->payment_status)->toBe('paid')->and(CandleCashTransaction::query()->count())->toBe(0);
})->with(['rollout', 'opt in', 'verification', 'owner link', 'rate']);

test('native rewards reverse only confirmed merchandise and repeated partial refund readbacks never post twice', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    $this->refundStatus = 'pending';
    ($this->rewardRefund)($order, 500);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(0.6)
        ->and(CandleCashTransaction::query()->count())->toBe(1);
    $this->refunds[array_key_first($this->refunds)]['status'] = 'succeeded';
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(0.45)
        ->and(CandleCashTransaction::query()->count())->toBe(2);
    $this->refundStatus = 'succeeded';
    ($this->rewardRefund)($order, 1500);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(0.0)
        ->and(CandleCashTransaction::query()->count())->toBe(3);
});

test('unresolved charge evidence blocks an initial reward when the refund list lags behind', function (string $case): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $order = ($this->rewardCheckout)();
    $this->state = 'paid';
    $this->refundReadTimeout = true;
    $payment = $order->payments()->sole();
    expect(fn () => $this->payments->reconcile($payment))->toThrow(ConnectionException::class)
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.0);

    // The charge already shows a dispute or $15 refunded, while only $5 is itemized.
    $this->overrides['payment_intent']['latest_charge'] = $case === 'dispute'
        ? ['disputed' => true] : ['amount_refunded' => 1500];
    $this->refunds['re_first'] = ['id' => 're_first', 'amount' => 500, 'currency' => 'usd', 'status' => 'succeeded',
        'payment_intent' => $payment->fresh()->provider_payment_intent_id];
    ($this->rewardPay)($order);
    expect($order->fresh()->refunded_cents)->toBe(500)
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.0)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe(0);
    $this->refunds['re_second'] = ['id' => 're_second', 'amount' => 1000] + $this->refunds['re_first'];
    ($this->rewardPay)($order);
    expect($order->fresh()->refunded_cents)->toBe(1500)
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe($case === 'dispute' ? 0.0 : 0.15)
        ->and(CandleCashTransaction::where('source', 'website_purchase')->count())->toBe($case === 'dispute' ? 0 : 1);
})->with(['dispute', 'refund']);

test('native rewards do not debit spent credit or recover it from an unrelated later deposit', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, -0.6, 'offline_fixture', 'spent', 'redeem');
    ($this->rewardRefund)($order, 2000);
    expect(data_get($order->payments()->sole()->metadata, 'native_rewards.status'))->toBe('balance_review')
        ->and($this->wallet->currentBalance($this->walletOwner))->toBe(0.0);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, 5, 'offline_fixture', 'later');
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(5.0)
        ->and(CandleCashTransaction::query()->where('source', 'website_purchase')->count())->toBe(1);
    $this->get('https://app.theeverbranch.com/website/orders/'.$order->id.'?tenant='.$this->tenant->slug)
        ->assertOk()->assertSeeText('Credit may have been spent. No automatic debit was made.');
});

test('native rewards hold an identity change for review and do not credit a replacement profile', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $order = ($this->rewardCheckout)();
    $replacement = MarketingProfile::query()->create(['tenant_id' => $this->tenant->id, 'first_name' => 'Unrelated']);
    $this->link->update(['marketing_profile_id' => $replacement->id]);
    ($this->rewardPay)($order);
    expect(data_get($order->payments()->sole()->metadata, 'native_rewards.status'))->toBe('identity_review')
        ->and(CandleCashTransaction::query()->count())->toBe(0);
});

test('native rewards never exceed the original wallet ceiling or earn again after spending', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, 9.9, 'offline_fixture', 'prior');
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(10.0);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, -5, 'offline_fixture', 'spent', 'redeem');
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(5.0)
        ->and(data_get($order->payments()->sole()->metadata, 'native_rewards.posted_cents'))->toBe(10);
});

test('native rewards protect fractional legacy balances from rounding past a wallet cap or below zero', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, 9.901, 'offline_fixture', 'prior');
    $order = ($this->rewardCheckout)();
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(9.991);
    $this->wallet->addRewardAmountIdempotent($this->walletOwner, -9.905, 'offline_fixture', 'legacy-adjustment', 'adjustment');
    ($this->rewardRefund)($order, 2000);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(0.086)
        ->and(data_get($order->payments()->sole()->metadata, 'native_rewards.status'))->toBe('balance_review');
});

test('native rewards rollback a failed ledger operation independently of the verified sale and recover on replay', function (): void {
    config(['managed_website.store_rewards_enabled' => true]);
    configureOfflineRewardsStore($this);
    $order = ($this->rewardCheckout)();
    $broken = Mockery::mock(CandleCashService::class);
    $broken->shouldReceive('addRewardAmountIdempotent')->once()->andReturnUsing(function (...$args) {
        $this->wallet->addRewardAmountIdempotent(...$args);
        throw new RuntimeException('Fictional failure after wallet write');
    });
    app()->instance(CandleCashService::class, $broken);
    expect(fn () => ($this->rewardPay)($order))->toThrow(RuntimeException::class, 'Fictional failure');
    app()->instance(CandleCashService::class, $this->wallet);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(CandleCashTransaction::query()->count())->toBe(0)
        ->and(data_get($order->payments()->sole()->metadata, 'native_rewards.status'))->toBe('pending');
    ($this->rewardPay)($order);
    expect($this->wallet->currentBalance($this->walletOwner))->toBe(0.6)
        ->and(CandleCashTransaction::query()->count())->toBe(1)
        ->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(1);
});

test('the dedicated database worker sends one refund MIME after native payment and refund confirmation', function (): void {
    $work = ($this->receiptWorker)();
    $order = ($this->pay)();
    $this->payments->refund($order, $this->actor, 2000, '', (string) Str::uuid());
    $notices = WebsiteOrderNotification::query()->where('website_order_id', $order->id)->get();
    expect($notices)->toHaveCount(2)->and($notices->pluck('status')->unique()->all())->toBe(['queued']);
    expect(DB::table('jobs')->where('queue', 'website-order-notifications')->count())->toBe(2);
    $work();
    $work();
    expect(WebsiteOrderNotification::query()->where('kind', 'confirmed')->sole()->status)->toBe('superseded')
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->sole()->status)->toBe('accepted')
        ->and(DB::table('jobs')->where('queue', 'website-order-notifications')->count())->toBe(0);
    $messages = Mail::mailer('receipt_queue_test')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $message = $messages->first()->getOriginalMessage();
    expect($message->getSubject())->toStartWith('Refund confirmed')
        ->and($message->getTextBody())->toContain('Refund confirmed: $20.00 USD')->not->toContain('Total paid:')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0)
        ->and(WebsiteInventoryMovement::query()->where('reason', 'website_sale')->count())->toBe(1);
});

test('Stripe signature rotation accepts a later v1 but rejects invalid or stale signatures', function (): void {
    $payload = json_encode(['id' => 'evt_unrelated', 'type' => 'unrelated'], JSON_THROW_ON_ERROR);
    $timestamp = (string) now()->timestamp;
    $valid = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_payment_fixture');
    $this->call('POST', '/webhooks/website-stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.str_repeat('a', 64).',v1='.$valid, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    $this->call('POST', '/webhooks/website-stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.str_repeat('b', 64), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
    $this->travel(6)->minutes();
    $this->call('POST', '/webhooks/website-stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$valid, 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
});

test('account key changes and disabled checkout cannot create another payment', function (): void {
    ($this->begin)();
    config()->set('services.stripe.secret', 'sk_test_different_platform');
    expect($this->begin)->toThrow(HttpException::class, 'account changed');
    config()->set('managed_website.commerce_enabled', false);
    expect($this->begin)->toThrow(HttpException::class, 'not enabled');
    expect(WebsitePayment::query()->count())->toBe(1);
});

test('public recovery uses only the current host and session cart and hides a second checkout form', function (): void {
    config()->set('managed_website.publishing_enabled', true);
    $websites = app(ManagedWebsiteService::class);
    $websites->applyTheme($this->site, 'outdoor-elements', $this->actor);
    $websites->publish($this->site->fresh(), $this->actor);
    ($this->begin)();
    $host = 'https://payment-pilot.theeverbranch.com';
    $this->withSession(['website_cart_'.$this->site->id => $this->cart->token]);
    $this->get($host.'/cart')->assertOk()->assertSeeText('Resume secure checkout')->assertSeeText('Cancel open checkout')->assertDontSee('id="website-checkout"', false);
    $this->post($host.'/checkout/website/resume')->assertRedirect('https://checkout.stripe.com/c/pay/cs_fixture_'.WebsitePayment::query()->sole()->id);
    $this->tenant->paymentAccount()->update(['provider_account_id' => 'acct_changed']);
    $this->post($host.'/checkout/website/resume')->assertStatus(423);
    $this->withSession(['website_cart_'.$this->site->id => 'a-foreign-cart-token']);
    $this->post($host.'/checkout/website/cancel', ['website_payment_id' => 1])->assertNotFound();
    expect(WebsiteInventoryReservation::query()->sole()->status)->toBe('active');
    $this->withSession(['website_cart_'.$this->site->id => $this->cart->token]);
    $this->post($host.'/checkout/website/cancel')->assertRedirect()->assertSessionHasNoErrors();
    $this->get($host.'/cart')->assertOk()->assertSee('id="website-checkout"', false)->assertDontSeeText('Resume secure checkout');
});

test('local delivery freezes a validated destination for tax without carrier rates', function (): void {
    $this->buyer['fulfillment_method'] = 'local_delivery';
    expect($this->begin)->toThrow(ValidationException::class);
    expect(WebsiteOrder::query()->count())->toBe(0);
    $this->buyer['shipping_address'] = ['name' => 'Retail Buyer', 'street1' => '2 Market St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78702', 'country' => 'US'];
    $order = ($this->begin)()['order'];
    expect(data_get($order->service_request, 'checkout.tax_address.zip'))->toBe('78702')->and($order->shipping_cents)->toBe(0);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/customers') && $request['shipping[address][postal_code]'] === '78702');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'easypost'));
});

test('payment and refund servicing continues while new checkout is paused', function (): void {
    $order = ($this->begin)()['order'];
    config()->set('managed_website.commerce_enabled', false);
    $this->state = 'paid';
    $this->artisan('website:reconcile-payments')->assertSuccessful();
    expect($order->fresh()->payment_status)->toBe('paid');
    $this->commerce->refund($order->fresh(), $this->actor, 2000, '', (string) Str::uuid());
    expect($order->fresh()->payment_status)->toBe('refunded');
});

test('a signed malformed webhook fails as a bad request', function (): void {
    $payload = '{bad-json';
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_payment_fixture');
    $this->call('POST', '/webhooks/website-stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
});

test('checkout fails closed without its dedicated webhook secret', function (): void {
    config()->set('managed_website.stripe_webhook_secret', '');
    expect($this->begin)->toThrow(HttpException::class, 'signed Stripe webhook');
    Http::assertNothingSent();
});

test('a stale paid order cannot bypass pending refund or duplicate fulfillment checks', function (): void {
    $order = ($this->pay)();
    $this->refundStatus = 'pending';
    $this->commerce->refund($order, $this->actor, 1000, '', (string) Str::uuid());
    expect(fn () => $this->commerce->fulfill($order, $this->actor))->toThrow(HttpException::class, 'pending refund');
    $key = array_key_first($this->refunds);
    $this->refunds[$key]['status'] = 'failed';
    $this->payments->reconcileRefunds($order->payments()->sole());
    $this->commerce->fulfill($order, $this->actor);
    expect(fn () => $this->commerce->fulfill($order, $this->actor))->toThrow(HttpException::class);
    expect($order->fulfillments()->count())->toBe(1);
});

test('fully refunding an inventory conflict releases the uncommitted hold without adding stock', function (): void {
    $order = ($this->begin)()['order'];
    $this->variant->update(['inventory_quantity' => 0]);
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    $this->artisan('website:reconcile-payments')->assertFailed();
    $this->commerce->refund($order->fresh(), $this->actor, 2000, '', (string) Str::uuid());
    expect($order->fresh()->payment_status)->toBe('refunded')->and(WebsiteInventoryReservation::query()->sole()->status)->toBe('released')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
});

test('refund replay preserves an old uppercase provider key when the retry arrives in lowercase', function (): void {
    $order = ($this->pay)();
    $payment = $order->payments()->sole();
    $legacyId = strtoupper((string) Str::uuid());
    $metadata = $payment->metadata;
    $metadata['refunds'][$legacyId] = ['status' => 'requesting', 'requested_at' => now()->timestamp, 'amount_cents' => 500];
    $payment->update(['metadata' => $metadata]);
    $this->commerce->refund($order, $this->actor, 500, '', strtolower($legacyId));
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/refunds')
        && $request->header('Idempotency-Key') === ['website-refund-'.$payment->id.'-'.$legacyId]);
    expect(array_keys($payment->fresh()->metadata['refunds']))->toBe([$legacyId])
        ->and($order->fresh()->refunded_cents)->toBe(500);
});

test('refund replay stops at a repeated page and a clean retry counts each refund once', function (): void {
    $order = ($this->pay)();
    $payment = $order->payments()->sole();
    $first = ['id' => 're_page1', 'payment_intent' => $payment->provider_payment_intent_id,
        'amount' => 500, 'currency' => 'usd', 'status' => 'succeeded'];
    $page = ['data' => [$first], 'has_more' => true];
    $this->refundPages = [$page, $page];
    expect(fn () => $this->payments->reconcileRefunds($payment))->toThrow(HttpException::class, 'Refund pagination')
        ->and($order->fresh()->refunded_cents)->toBe(500);
    $second = ['id' => 're_page2', 'amount' => 1500] + $first;
    $this->refundPages = [$page, ['data' => [$second], 'has_more' => false]];
    $this->payments->reconcileRefunds($payment);
    expect($order->fresh()->refunded_cents)->toBe(2000)
        ->and(WebsiteOrderNotification::where('kind', 'refund_confirmed')->count())->toBe(2);
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'starting_after=re_page1'));
});

test('staff fulfillment eligibility follows pending refunds and keeps practice orders hidden', function (): void {
    $order = ($this->pay)();
    expect($this->payments->canFulfill($order))->toBeTrue();

    $this->refundStatus = 'pending';
    $this->commerce->refund($order, $this->actor, 500, '', (string) Str::uuid());
    expect($this->payments->canFulfill($order))->toBeFalse()
        ->and(fn () => $this->commerce->fulfill($order, $this->actor))->toThrow(HttpException::class, 'pending refund');
    $key = array_key_first($this->refunds);
    $this->refunds[$key]['status'] = 'failed';
    $this->payments->reconcileRefunds($order->payments()->sole());
    expect($this->payments->canFulfill($order->fresh()))->toBeTrue();

    $this->refundStatus = 'succeeded';
    $this->commerce->refund($order, $this->actor, 2000, '', (string) Str::uuid());
    expect($this->payments->canFulfill($order))->toBeFalse();
    $order->fresh()->update(['source' => 'pos_simulation']);
    expect(fn () => $this->payments->canFulfill($order))->toThrow(function (HttpException $e) {
        expect($e->getStatusCode())->toBe(404);
    });
});

test('a cancellation marker without its timestamp blocks paid stock changes and pickup', function (string $field): void {
    $order = ($this->begin)()['order'];
    $order->update([$field => 'cancelled']);
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('paid_review')
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(0)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1)
        ->and(fn () => $this->commerce->fulfill($order->fresh(), $this->actor))->toThrow(HttpException::class);
    $this->commerce->refund($order->fresh(), $this->actor, 2000, '', (string) Str::uuid());
    expect(WebsiteInventoryReservation::sole()->status)->toBe('released')
        ->and($this->variant->fresh()->inventory_quantity)->toBe(1);
})->with(['order_status', 'fulfillment_status']);

test('refund replay uses one merchant request across UUID letter case and page reload', function (): void {
    $order = ($this->pay)();
    $id = 'dc7b79b4-0de7-4dfc-98c4-4bef96b3c9de';
    $url = 'https://payment-pilot.theeverbranch.com/website/orders/'.$order->id;
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->from($url)->post($url.'/refund', ['request_id' => $id, 'amount' => '5.00'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($url)->assertOk();
    $this->post($url.'/refund', ['request_id' => strtoupper($id), 'amount' => '5.00'])->assertRedirect()->assertSessionHasNoErrors();
    expect($order->fresh()->refunded_cents)->toBe(500)
        ->and($this->refunds)->toHaveCount(1)
        ->and($order->payments()->sole()->metadata['refunds'])->toHaveCount(1)
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(1)
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1);
    $this->post($url.'/refund', ['request_id' => strtoupper($id), 'amount' => '3.00'])->assertStatus(409);
    expect($this->refunds)->toHaveCount(1);
});

test('refund replay follows the saved provider ID when metadata is removed after a pending refund', function (): void {
    $order = ($this->pay)();
    $id = (string) Str::uuid();
    $this->refundStatus = 'pending';
    $this->commerce->refund($order, $this->actor, 500, '', $id);
    $key = array_key_first($this->refunds);
    unset($this->refunds[$key]['metadata']);
    $this->refunds[$key]['status'] = 'succeeded';
    $this->payments->reconcileRefunds($order->payments()->sole());
    $this->payments->reconcileRefunds($order->payments()->sole());
    $operations = $order->payments()->sole()->metadata['refunds'];
    expect($operations)->toHaveCount(1)->and($operations[$id]['status'])->toBe('succeeded')
        ->and($order->fresh()->refunded_cents)->toBe(500);
    $this->refundStatus = 'succeeded';
    $this->commerce->refund($order->fresh(), $this->actor, 1500, '', (string) Str::uuid());
    expect($order->fresh()->payment_status)->toBe('refunded')
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(2)
        ->and($this->variant->fresh()->inventory_quantity)->toBe(0);
});

test('refund replay rejects evidence for a different charge before recording a refund', function (): void {
    $order = ($this->pay)();
    $payment = $order->payments()->sole();
    $this->refunds['re_other'] = ['id' => 're_other', 'payment_intent' => $payment->provider_payment_intent_id,
        'charge' => 'ch_another_purchase', 'amount' => 2000, 'currency' => 'usd', 'status' => 'succeeded'];
    expect(fn () => $this->payments->reconcileRefunds($payment))->toThrow(HttpException::class, 'Refund details')
        ->and($order->fresh()->refunded_cents)->toBe(0)
        ->and(WebsiteOrderNotification::query()->where('kind', 'refund_confirmed')->count())->toBe(0);
});

test('plain card cancellation checks for a captured intent before releasing the last unit', function (): void {
    $order = ($this->begin)()['order'];
    $this->overrides['payment_intent'] = ['status' => 'succeeded', 'amount_received' => 2000];
    expect(fn () => $this->checkout->cancelPayment($order->payments()->sole()))->toThrow(ValidationException::class)
        ->and($order->fresh()->payment_status)->toBe('payment_review')
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('active')
        ->and(fn () => $this->commerce->addToCart($this->commerce->cartFor($this->site, null), $this->variant, 1))
        ->toThrow(ValidationException::class, 'Only 0 available');
    $this->overrides = [];
    $this->state = 'paid';
    $this->payments->reconcile($order->payments()->sole());
    $this->payments->reconcile($order->payments()->sole());
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(WebsiteInventoryReservation::sole()->status)->toBe('confirmed')
        ->and(WebsiteInventoryMovement::where('reason', 'website_sale')->count())->toBe(1);
});

test('staff can retry a timed out partial refund with its original UUID and amount', function (): void {
    $order = ($this->pay)();
    $this->refundTimeout = true;
    $id = (string) Str::uuid();
    $url = 'https://payment-pilot.theeverbranch.com/website/orders/'.$order->id;
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->from($url)->post($url.'/refund', ['request_id' => $id, 'amount' => '15.00'])->assertRedirect($url)->assertSessionHasErrors(['amount']);
    $this->get($url)->assertOk()->assertSee('value="'.$id.'"', false)->assertSee('value="15.00"', false);
    $this->post($url.'/refund', ['request_id' => $id, 'amount' => '15.00'])->assertRedirect()->assertSessionHasNoErrors();
    expect($order->fresh()->refunded_cents)->toBe(1500)->and($this->refunds)->toHaveCount(1);
});

test('reconciliation recovers the hosted URL after a lost creation response', function (): void {
    $this->sessionTimeout = true;
    expect($this->begin)->toThrow(ValidationException::class);
    $this->artisan('website:reconcile-payments')->assertSuccessful();
    $result = ($this->begin)();
    expect($result['url'])->toBe('https://checkout.stripe.com/c/pay/cs_fixture_'.$result['order']->payments()->sole()->id)
        ->and(WebsitePayment::query()->count())->toBe(1);
    expect($this->sessionRequests)->toHaveCount(1);
});

test('pickup tax origin can be configured without shipping rollout or a carrier connection', function (): void {
    config()->set('managed_website.commerce_shipping_enabled', false);
    App\Models\WebsiteFulfillmentLocation::query()->forTenantId($this->tenant->id)->delete();
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $host = 'https://payment-pilot.theeverbranch.com';
    $this->get($host.'/website/products')->assertOk()->assertSeeText('Pickup & shipping');
    $this->get($host.'/website/commerce/shipping')->assertOk()->assertSeeText('Pickup / ship-from locations')->assertSeeText('Carrier services')->assertSeeText('Reviewed package presets');
    $this->post($host.'/website/commerce/shipping/locations', ['name' => 'Pickup desk', 'street1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'is_default' => true])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($host.'/website/commerce/shipping/policy', ['mode' => 'production', 'services' => ['USPS:Priority']])->assertRedirect()->assertSessionHasNoErrors();
    expect(config('managed_website.commerce_shipping_enabled'))->toBeFalse();
    expect($this->variant->fresh()->shipping_weight_ounces)->toBeNull();
    expect(($this->begin)()['order']->fulfillment_method)->toBe('pickup');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'easypost'));
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->post($host.'/website/commerce/shipping/locations', ['name' => 'Blocked'])->assertForbidden();
});

test('paused checkout keeps durable refund retry available after leaving the order page', function (): void {
    $order = ($this->pay)();
    config()->set('managed_website.commerce_enabled', false);
    $this->refundBeforeCreationTimeout = true;
    $id = (string) Str::uuid();
    $url = 'https://payment-pilot.theeverbranch.com/website/orders/'.$order->id;
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->from($url)->post($url.'/refund', ['request_id' => $id, 'amount' => '20.00'])->assertRedirect()->assertSessionHasErrors(['amount']);
    expect($this->refunds)->toBeEmpty();
    $this->get($url)->assertOk();
    $this->get('https://payment-pilot.theeverbranch.com/website/products')->assertOk();
    $this->get($url)->assertOk()->assertSeeText('New checkout is paused')->assertSeeText('Retry unconfirmed refund')
        ->assertSee('value="'.$id.'"', false)->assertSee('value="20.00"', false)->assertDontSeeText('Mark fulfilled');
    $this->post($url.'/refund', ['request_id' => $id, 'amount' => '20.00'])->assertRedirect()->assertSessionHasNoErrors();
    expect($order->fresh()->refunded_cents)->toBe(2000)->and($this->refunds)->toHaveCount(1);
});

test('pending refunds discovered from Stripe can be checked without a native request UUID', function (): void {
    $order = ($this->pay)();
    $this->refunds['re_external_fixture'] = ['id' => 're_external_fixture', 'payment_intent' => $order->payments()->sole()->provider_payment_intent_id,
        'amount' => 500, 'currency' => 'usd', 'status' => 'pending', 'metadata' => []];
    $this->payments->reconcileRefunds($order->payments()->sole());
    config()->set('managed_website.commerce_enabled', false);
    $url = 'https://payment-pilot.theeverbranch.com/website/orders/'.$order->id;
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->get($url)->assertOk()->assertSeeText('Check refund');
    $this->refunds['re_external_fixture']['status'] = 'succeeded';
    $this->post($url.'/refunds/check')->assertRedirect()->assertSessionHasNoErrors();
    expect($order->fresh()->refunded_cents)->toBe(500);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/refunds'));
});

test('staff order screens show the accepted local delivery destination', function (): void {
    $this->buyer['fulfillment_method'] = 'local_delivery';
    $this->buyer['shipping_address'] = ['name' => 'Retail Buyer', 'street1' => '22 Delivery Way', 'street2' => 'Suite 7', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78702', 'country' => 'US'];
    $order = ($this->begin)()['order'];
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $this->get('https://payment-pilot.theeverbranch.com/website/orders/'.$order->id)->assertOk()->assertSeeText('22 Delivery Way')->assertSeeText('Suite 7')->assertSeeText('78702');
});
