<?php

use App\Http\Controllers\Marketplace\StripeWebhookController;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\PaymentEvent;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusBilling;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow('2026-12-16 12:17:40 UTC');
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.stripe_webhook_secret' => 'whsec_connectfixture',
        'marketplace.stripe_platform' => [
            'enabled' => true, 'account_id' => 'acct_plusfixture', 'live' => false,
            'secret' => 'rk_test_plusfixture', 'webhook_secret' => 'whsec_plusfixture',
        ],
        'maker_plus_billing' => ['enabled' => true, 'price' => 'price_plus', 'product' => 'prod_plus', 'portal' => 'bpc_plus'],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();

    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    TenantPaymentAccount::create([
        'tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_plusfixture',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct'],
    ]);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Oak Paper', 'slug' => 'oak-paper', 'city' => 'Easley', 'story' => 'Paper goods', 'status' => 'approved']);
    $this->membership = Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id, 'marketplace_authenticated_at' => now()->timestamp]);
    $this->trial = ['maker_id' => $this->shop->id, 'started_at' => now()->subDays(30), 'ends_at' => now()];
    DB::table('maker_plus_trials')->insert($this->trial);
    $this->checkout = route('marketplace.public.plus.checkout', $this->shop->id);
    $this->portal = route('marketplace.public.plus.portal', $this->shop->id);
    $this->consent = ['billing_consent' => 'yes'];
    $this->active = fn () => app(MakerPlusAccess::class)->active($this->shop->id);
    $this->summary = fn () => app(MakerPlusBilling::class)->summary($this->shop->id, $this->owner->id);
    $this->stripe = $stripe = new MakerPlusBillingFixture;
    Http::fake(fn ($request) => $stripe->respond($request));
    $this->send = function (string $type, array $object, ?string $id = null, string $secret = 'whsec_plusfixture', array $extra = []) {
        $event = ['id' => $id ?? 'evt_'.Str::random(20), 'type' => $type, 'livemode' => false, 'data' => ['object' => $object], ...$extra];
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $time = time();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, $secret);

        return $this->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $raw);
    };
    $this->start = function () use ($stripe) {
        $this->post($this->checkout, $this->consent)->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
        $stripe->session['status'] = 'complete';
        $stripe->session['payment_status'] = 'paid';
    };
});

afterEach(fn () => Carbon::setTestNow());

it('requires an active approved owner, no unexpired legacy access, explicit consent and the isolated platform before Checkout', function () {
    $this->post($this->checkout)->assertSessionHasErrors('billing_consent');
    $this->post($this->checkout, ['billing_consent' => 'no'])->assertSessionHasErrors('billing_consent');
    $this->post($this->portal)->assertForbidden();
    $this->membership->update(['active' => false]);
    $this->post($this->checkout, $this->consent)->assertForbidden();
    $this->membership->update(['active' => true]);
    $this->shop->update(['status' => 'pending']);
    $this->post($this->checkout, $this->consent)->assertNotFound();
    $this->shop->update(['status' => 'approved']);
    DB::table('maker_plus_trials')->update(['ends_at' => now()->addSecond()]);
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    expect(($this->active)())->toBeTrue();
    DB::table('maker_plus_trials')->update(['started_at' => now()->addDay(), 'ends_at' => now()->addDays(31)]);
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    DB::table('maker_plus_trials')->delete();
    foreach ([
        'maker_plus_billing.enabled' => false, 'maker_plus_billing.product' => null,
        'marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.account_id' => 'acct_elsewhere',
        'marketplace.stripe_platform.webhook_secret' => 'whsec_connectfixture',
    ] as $key => $bad) {
        $was = config($key);
        config([$key => $bad]);
        $this->postJson($this->checkout, $this->consent)->assertConflict();
        config([$key => $was]);
    }
    expect(DB::table('maker_plus_subscriptions')->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('starts the first month directly for a new shop, freezes the request and never grants from the browser', function () {
    DB::table('maker_plus_trials')->delete();
    $this->get(route('marketplace.public.plus.workspace', $this->shop->id))->assertOk()
        ->assertSee('Continue to Stripe')->assertSee('Renews monthly')->assertSee('plus applicable tax')
        ->assertDontSee('days free')->assertDontSee('No card')->assertDontSee('plus/start');
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->stripe->fail = '/v1/checkout/sessions';
    $this->postJson($this->checkout, $this->consent)->assertStatus(503);
    $this->stripe->fail = null;
    $this->post($this->checkout, $this->consent + ['price' => 'price_free', 'customer' => 'cus_other', 'maker_id' => 88])
        ->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    $this->post($this->checkout, $this->consent)->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    $row = DB::table('maker_plus_subscriptions')->sole();
    expect($this->stripe->starts)->toHaveCount(2)
        ->and($this->stripe->starts[0])->toEqual($this->stripe->starts[1])
        ->and($this->stripe->starts[0]['key'])->toEqual(['maker-plus-'.$row->uuid])
        ->and(Audit::where('action', 'maker_plus.checkout_consent')->sole()->details)
        ->toMatchArray(['monthly_usd_cents' => 500, 'tax_behavior' => 'exclusive', 'tax_code' => 'txcd_10103001']);
    $body = $this->stripe->starts[0]['request'];
    expect($body['mode'])->toBe('subscription')->and($body['line_items'][0]['price'])->toBe('price_plus')
        ->and((int) $body['line_items'][0]['quantity'])->toBe(1)
        ->and($body['subscription_data'])->toBe(['metadata' => ['maker_plus' => $row->uuid, 'maker_id' => (string) $this->shop->id]])
        ->and($body['success_url'])->toBe('https://marketsandmakers.test/maker/'.$this->shop->id.'/upcoming-markets')
        ->and($body['automatic_tax']['enabled'])->toBe('true')
        ->and($body)->not->toHaveKeys(['customer', 'customer_email', 'payment_method_types']);
    $this->stripe->session['status'] = 'complete';
    $this->post($this->checkout, $this->consent)->assertRedirect(route('marketplace.public.plus.workspace', $this->shop->id));
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['status'])->toBe('pending');
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    expect(DB::table('marketplace_checkouts')->count())->toBe(0);
});

it('refuses the wrong product, another amount, hidden trial, foreign account or a portal that allows upgrades', function () {
    $s = $this->stripe;
    $s->account['id'] = 'acct_wrong';
    $this->postJson($this->checkout, $this->consent)->assertStatus(423);
    $s->account['id'] = 'acct_plusfixture';
    foreach (['product.id' => 'prod_wrong', 'product.tax_code' => 'txcd_10103000', 'tax_behavior' => 'inclusive',
        'unit_amount' => 1500, 'livemode' => true, 'recurring.interval' => 'year', 'recurring.trial_period_days' => 30] as $key => $value) {
        $original = $s->price;
        data_set($s->price, $key, $value);
        $this->postJson($this->checkout, $this->consent)->assertStatus(423);
        $s->price = $original;
    }
    $s->portal['features']['subscription_update']['enabled'] = true;
    $this->postJson($this->checkout, $this->consent)->assertStatus(423);
    expect($s->starts)->toBeEmpty()->and(($this->active)())->toBeFalse()
        ->and(DB::table('maker_plus_subscriptions')->count())->toBe(0);
});

it('returns owners to the workspace with safe billing and cancellation help when provider checks fail', function () {
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->stripe->price['unit_amount'] = 1500;
    $this->post($this->checkout, $this->consent)->assertRedirect($workspace)
        ->assertSessionHas('status', fn ($message) => str_contains($message, 'Contact support'));
    $this->get($workspace)->assertOk()->assertSee('Contact support')->assertDontSee('acct_plusfixture');
    $this->stripe->price['unit_amount'] = 500;
    ($this->start)();
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    $this->post($this->checkout, $this->consent)->assertRedirect($workspace)
        ->assertSessionHas('status', fn ($message) => str_contains($message, 'Check your subscription'));
    $this->stripe->fail = '/v1/billing_portal/sessions';
    $this->post($this->portal)->assertRedirect($workspace)
        ->assertSessionHas('status', fn ($message) => str_contains($message, 'contact support for help canceling'));
});

it('shows no payment references in the workspace and a fabricated return cannot unlock the shop', function () {
    DB::table('maker_plus_trials')->delete();
    $notes = route('marketplace.public.plus.notes', $this->shop->id);
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->get($notes)->assertRedirect($workspace);
    $this->get($workspace.'?session_id=cs_test_fake&success=1')->assertOk()
        ->assertSee('name="billing_consent"', false)->assertSee('Continue to Stripe')->assertSeeText('Renews monthly after you confirm on Stripe.')
        ->assertSeeText('$5 per shop per month, plus applicable tax')->assertDontSee('Manage billing</button>', false);
    Http::assertNothingSent();
    ($this->start)();
    expect(($this->active)())->toBeFalse();
    $this->get($notes.'?success=1')->assertRedirect($workspace);
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    $this->get($notes)->assertOk()->assertSee('Selected highlight');
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->get($workspace)->assertOk()->assertSee('Paid through')->assertSee('Manage billing')->assertSee('$5/month plus applicable tax')
        ->assertDontSee('cs_test_plus')->assertDontSee('cus_plus')->assertDontSee('sub_plus');
});

it('blocks another checkout on an ambiguous response until the original session expires', function () {
    $this->stripe->fail = '/v1/checkout/sessions';
    $this->postJson($this->checkout, $this->consent)->assertStatus(503);
    Carbon::setTestNow(now()->addHours(23));
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    expect($this->stripe->starts)->toHaveCount(1)->and(($this->summary)()['can_checkout'])->toBeFalse();
    $this->stripe->session['status'] = 'expired';
    ($this->send)('checkout.session.expired', $this->stripe->session)->assertOk();
    expect(($this->summary)()['can_checkout'])->toBeTrue()->and(($this->active)())->toBeFalse();
});

it('verifies the actual first invoice before a session event, deduplicates and keeps cancellation available when enrollment pauses', function () {
    ($this->start)();
    $s = $this->stripe;
    $invoice = $s->invoice;
    ($this->send)('invoice.paid', $invoice, 'evt_first')->assertOk();
    ($this->send)('invoice.paid', $invoice, 'evt_first')->assertOk();
    ($this->send)('invoice.paid', [...$invoice, 'description' => 'altered'], 'evt_first')->assertConflict();
    expect(($this->active)())->toBeTrue()->and(PaymentEvent::count())->toBe(1)
        ->and(Audit::where('action', 'maker_plus.reconciled')->count())->toBe(1);
    ($this->send)('checkout.session.completed', $s->session)->assertOk();
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    $this->post($this->portal, ['customer' => 'cus_other'])->assertRedirect('https://billing.stripe.com/p/fixture');
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/billing_portal/sessions')
        && $request['customer'] === 'cus_plus' && $request['configuration'] === 'bpc_plus');
    $s->subscription['cancel_at_period_end'] = true;
    config(['maker_plus_billing.enabled' => false]);
    ($this->send)('customer.subscription.updated', $s->subscription)->assertOk();
    expect(($this->summary)())->toMatchArray([
        'available' => false, 'can_checkout' => false, 'can_manage' => true, 'status' => 'active',
        'paid_through' => now()->addMonth()->toDateTimeString(), 'cancel_at_period_end' => true,
    ]);
    $this->post($this->portal)->assertRedirect('https://billing.stripe.com/p/fixture');
    $coowner = Identity::create(['email' => 'coowner@example.test', 'active' => true]);
    Membership::create(['identity_id' => $coowner->id, 'maker_id' => $this->shop->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $coowner->id])->post($this->portal)->assertForbidden();
    $this->membership->update(['active' => false]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->portal)->assertForbidden();
    config(['marketplace.stripe_platform.secret' => null]);
    expect(($this->active)())->toBeTrue();
    config(['marketplace.stripe_platform.account_id' => null]);
    expect(($this->active)())->toBeFalse();
    config(['marketplace.stripe_platform.account_id' => 'acct_plusfixture', 'marketplace.stripe_platform.enabled' => false]);
    expect(($this->active)())->toBeFalse();
    config(['marketplace.stripe_platform.enabled' => true]);
    config(['marketplace.stripe_platform.live' => true]);
    expect(($this->active)())->toBeFalse();
    config(['marketplace.stripe_platform.live' => false]);
    Carbon::setTestNow(now()->addMonth());
    expect(($this->active)())->toBeFalse();
});

it('rejects bad signatures, mismatched shops and modes and ignores unexpected or connected account events', function () {
    ($this->start)();
    $s = $this->stripe->session;
    $send = $this->send;
    $send('checkout.session.completed', $s, secret: 'whsec_wrong')->assertUnauthorized();
    $send('checkout.session.completed', $s, extra: ['account' => 'acct_plusfixture'])->assertBadRequest();
    $send('checkout.session.completed', $s, extra: ['livemode' => true])->assertBadRequest();
    $send('checkout.session.completed', $s, secret: 'whsec_connectfixture', extra: ['account' => 'acct_plusfixture'])->assertOk();
    $send('checkout.session.completed', [...$s, 'livemode' => true])->assertUnprocessable();
    $send('checkout.session.completed', [...$s, 'metadata' => ['maker_id' => '9999']])->assertUnprocessable();
    $send('checkout.session.completed', [...$s, 'id' => 'cs_test_other'])->assertOk();
    $send('invoice.paid', ['id' => 'in_elsewhere', 'parent' => ['subscription_details' => ['subscription' => 'sub_elsewhere']]])->assertOk();
    expect(($this->active)())->toBeFalse()->and(PaymentEvent::count())->toBe(0);
});

it('handles delayed payment, failures, a verified renewal, out-of-order callbacks and terminal cancellation', function () {
    ($this->start)();
    $s = $this->stripe;
    $s->session['payment_status'] = 'unpaid';
    ($this->send)('checkout.session.completed', $s->session)->assertOk();
    expect(($this->active)())->toBeFalse();
    $s->session['payment_status'] = 'paid';
    ($this->send)('checkout.session.async_payment_succeeded', $s->session)->assertOk();
    expect(($this->active)())->toBeTrue();
    $stale = $s->invoice;
    Carbon::setTestNow(now()->addMonth());
    $s->period('renewal');
    $s->subscription['status'] = 'past_due';
    ($this->send)('invoice.payment_failed', $s->invoice)->assertOk();
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['can_checkout'])->toBeFalse();
    $s->subscription['status'] = 'active';
    ($this->send)('invoice.paid', $s->invoice)->assertOk();
    ($this->send)('invoice.payment_failed', $stale)->assertOk();
    expect(($this->active)())->toBeTrue()->and(($this->summary)()['paid_through'])->toBe(now()->addMonth()->toDateTimeString());
    $s->subscription['status'] = 'canceled';
    ($this->send)('customer.subscription.deleted', $s->subscription)->assertOk();
    ($this->send)('invoice.paid', $stale)->assertOk();
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['can_checkout'])->toBeTrue();
});

it('uses the original account and retries failed verified events without creating another payment', function () {
    ($this->start)();
    $s = $this->stripe;
    $s->fail = '/v1/subscriptions/sub_plus';
    ($this->send)('checkout.session.completed', $s->session)->assertStatus(503);
    $event = PaymentEvent::sole();
    expect(($this->active)())->toBeFalse()->and($event->status)->toBe('failed');
    $s->fail = null;
    config(['marketplace.stripe_platform.account_id' => 'acct_elsewhere']);
    app(StripeWebhookController::class)->process($event);
    expect(($this->active)())->toBeFalse()->and($event->fresh()->status)->toBe('failed');
    config(['marketplace.stripe_platform.account_id' => 'acct_plusfixture']);
    app(StripeWebhookController::class)->process($event);
    expect(($this->active)())->toBeTrue()->and($event->fresh()->status)->toBe('processed')->and($s->starts)->toHaveCount(1);
});

it('reconciles the five dollar subscription plus applicable tax independently for every month', function () {
    ($this->start)();
    $stripe = $this->stripe;
    $stripe->period('initial', [23, 11]);
    ($this->send)('checkout.session.completed', $stripe->session)->assertOk();
    expect(($this->active)())->toBeTrue()
        ->and(Audit::where('action', 'maker_plus.reconciled')->sole()->details)
        ->toMatchArray(['subtotal_cents' => 500, 'tax_cents' => 34, 'total_cents' => 534]);
    Carbon::setTestNow(now()->addMonth());
    $stripe->period('renewal', [28]);
    ($this->send)('invoice.paid', $stripe->invoice)->assertOk();
    expect(($this->active)())->toBeTrue()
        ->and(Audit::where('action', 'maker_plus.reconciled')->latest('id')->first()->details)
        ->toMatchArray(['subtotal_cents' => 500, 'tax_cents' => 28, 'total_cents' => 528]);
    $stripe->intent['latest_charge']['amount_captured'] = 500;
    ($this->send)('invoice.paid', $stripe->invoice)->assertOk();
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['status'])->toBe('review');
});

it('rejects inconsistent Stripe tax, product or payment evidence', function (string $field, mixed $value) {
    ($this->start)();
    $this->stripe->period('initial', [25]);
    $original = $this->stripe->session;
    data_set($this->stripe, $field, $value);
    ($this->send)('checkout.session.completed', $original)->assertOk();
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['status'])->toBe('review');
})->with([
    'tax-inclusive offer' => ['subscription.items.data.0.price.tax_behavior', 'inclusive'],
    'wrong product category' => ['subscription.items.data.0.price.product.tax_code', 'txcd_10103000'],
    'automatic tax disabled on subscription' => ['subscription.automatic_tax.enabled', false],
    'incomplete tax' => ['invoice.automatic_tax.status', 'requires_location_inputs'],
    'unexpected subtotal' => ['invoice.subtotal', 501],
    'discounted amount' => ['invoice.total_excluding_tax', 490],
    'missing tax evidence' => ['invoice.total_taxes', null],
    'negative component offset by another tax' => ['invoice.total_taxes', [
        ['tax_behavior' => 'exclusive', 'amount' => -1], ['tax_behavior' => 'exclusive', 'amount' => 26],
    ]],
    'tax amount string' => ['invoice.total_taxes.0.amount', '25'],
    'inclusive line' => ['invoice.lines.data.0.taxes.0.tax_behavior', 'inclusive'],
    'line tax mismatch' => ['invoice.lines.data.0.taxes.0.amount', 24],
    'checkout tax mismatch' => ['session.total_details.amount_tax', 24],
    'checkout total mismatch' => ['session.amount_total', 520],
    'wrong invoice total' => ['invoice.total', 500],
    'incomplete payment' => ['invoice.payments.data.0.amount_paid', 500],
    'incorrect payment intent' => ['intent.amount_received', 500],
]);

it('never accepts insufficient invoice evidence', function (string $field, mixed $value) {
    ($this->start)();
    $valid = $this->stripe->session;
    data_set($this->stripe, $field, $value);
    ($this->send)('checkout.session.completed', $valid)->assertStatus(in_array($field, ['subscription.customer', 'subscription.metadata.maker_id'], true) ? 503 : 200);
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['paid_through'])->toBeNull();
})->with([
    'unrelated customer' => ['subscription.customer', 'cus_elsewhere'],
    'another maker' => ['subscription.metadata.maker_id', '9999'],
    'live invoice' => ['invoice.livemode', true],
    'live payment' => ['invoice.payments.data.0.livemode', true],
    'unpaid invoice' => ['invoice.status', 'open'],
    'partially paid invoice' => ['invoice.amount_paid', 499],
    'wrong product' => ['invoice.lines.data.0.pricing.price_details.product', 'prod_other'],
    'wrong price' => ['subscription.items.data.0.price.id', 'price_other'],
    'more items' => ['subscription.items.has_more', true],
    'fabricated service period' => ['invoice.lines.data.0.period.end', 2099999999],
    'no Stripe payment' => ['invoice.payments.data', []],
    'uncaptured funds' => ['intent.latest_charge.captured', false],
]);

it('withdraws access for a refunded, disputed or flagged current charge', function (string $type, string $field, mixed $value) {
    ($this->start)();
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    expect(($this->active)())->toBeTrue();
    data_set($this->stripe, $field, $value);
    ($this->send)($type, ['id' => $type === 'charge.refunded' ? 'ch_initial' : 'du_fixture', 'charge' => 'ch_initial', 'livemode' => false])->assertOk();
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['status'])->toBe('review');
})->with([
    ['charge.refunded', 'intent.latest_charge.amount_refunded', 500],
    ['charge.dispute.created', 'intent.latest_charge.disputed', true],
    ['radar.early_fraud_warning.created', 'warnings.data', [['charge' => 'ch_initial']]],
]);

/** Independent Stripe reads, deliberately separate from the webhook snapshot. */
final class MakerPlusBillingFixture
{
    public array $account = ['id' => 'acct_plusfixture', 'country' => 'US'];

    public array $price = [
        'id' => 'price_plus', 'livemode' => false, 'active' => true, 'currency' => 'usd',
        'product' => ['id' => 'prod_plus', 'active' => true, 'livemode' => false, 'tax_code' => 'txcd_10103001'],
        'type' => 'recurring', 'unit_amount_decimal' => '500',
        'unit_amount' => 500, 'tax_behavior' => 'exclusive', 'billing_scheme' => 'per_unit',
        'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
    ];

    public array $portal = [
        'id' => 'bpc_plus', 'active' => true, 'livemode' => false, 'features' => [
            'payment_method_update' => ['enabled' => true],
            'subscription_update' => ['enabled' => false], 'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
        ],
    ];

    public array $session = [
        'id' => 'cs_test_plus', 'livemode' => false, 'mode' => 'subscription', 'status' => 'open', 'automatic_tax' => ['enabled' => true],
        'currency' => 'usd', 'amount_subtotal' => 500, 'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/c/pay/fixture',
        'subscription' => 'sub_plus', 'customer' => 'cus_plus',
    ];

    public array $subscription = [
        'automatic_tax' => ['enabled' => true],
        'id' => 'sub_plus', 'livemode' => false, 'customer' => 'cus_plus', 'status' => 'active', 'collection_method' => 'charge_automatically',
    ];

    public array $invoice;

    public array $intent;

    public array $warnings = ['data' => [], 'has_more' => false];

    public array $starts = [];

    public ?string $fail = null;

    public function period(string $suffix, array $amounts = []): void
    {
        $taxes = array_map(fn ($amount) => ['tax_behavior' => 'exclusive', 'amount' => $amount], $amounts);
        $tax = array_sum($amounts);
        $gross = 500 + $tax;
        if ($suffix === 'initial') {
            $this->session['automatic_tax']['status'] = 'complete';
            $this->session['amount_total'] = $gross;
            $this->session['total_details'] = ['amount_discount' => 0, 'amount_shipping' => 0, 'amount_tax' => $tax];
        }
        $period = ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp];
        $this->subscription['items'] = ['has_more' => false, 'data' => [[
            'id' => 'si_plus', 'price' => $this->price, 'quantity' => 1,
            'current_period_start' => $period['start'], 'current_period_end' => $period['end'],
        ]]];
        $this->invoice = [
            'id' => 'in_'.$suffix, 'parent' => ['subscription_details' => ['subscription' => 'sub_plus', 'metadata' => $this->session['metadata']]],
            'customer' => 'cus_plus', 'livemode' => false, 'currency' => 'usd', 'amount_paid' => $gross, 'total' => $gross,
            'subtotal' => 500, 'subtotal_excluding_tax' => 500, 'total_excluding_tax' => 500, 'total_taxes' => $taxes,
            'status' => 'paid', 'billing_reason' => $suffix === 'initial' ? 'subscription_create' : 'subscription_cycle',
            'automatic_tax' => ['enabled' => true, 'status' => 'complete'], 'amount_due' => $gross, 'amount_remaining' => 0,
            'lines' => ['has_more' => false, 'data' => [[
                'taxes' => $taxes,
                'livemode' => false, 'currency' => 'usd',
                'quantity' => 1, 'amount' => 500, 'pricing' => ['price_details' => ['price' => 'price_plus', 'product' => 'prod_plus']],
                'parent' => ['subscription_item_details' => ['subscription_item' => 'si_plus', 'proration' => false]], 'period' => $period,
            ]]],
            'payments' => ['has_more' => false, 'data' => [[
                'livemode' => false, 'currency' => 'usd',
                'invoice' => 'in_'.$suffix, 'status' => 'paid', 'amount_paid' => $gross,
                'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_'.$suffix],
            ]]],
        ];
        $this->intent = [
            'id' => 'pi_'.$suffix, 'livemode' => false, 'status' => 'succeeded', 'amount' => $gross, 'amount_received' => $gross,
            'currency' => 'usd', 'customer' => 'cus_plus', 'latest_charge' => [
                'id' => 'ch_'.$suffix, 'payment_intent' => 'pi_'.$suffix, 'customer' => 'cus_plus', 'livemode' => false,
                'currency' => 'usd', 'amount' => $gross, 'amount_captured' => $gross, 'paid' => true, 'captured' => true, 'amount_refunded' => 0, 'disputed' => false,
            ],
        ];
    }

    public function respond($request)
    {
        expect($request->hasHeader('Authorization', 'Bearer rk_test_plusfixture'))->toBeTrue()
            ->and($request->hasHeader('Stripe-Account'))->toBeFalse()
            ->and($request->hasHeader('Stripe-Version', '2026-12-16.endive'))->toBeTrue();
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/checkout/sessions') {
            $this->starts[] = ['key' => $request->header('Idempotency-Key'), 'request' => $request->data()];
            $this->session['metadata'] = $request['metadata'];
            $this->session['client_reference_id'] = $request['client_reference_id'];
            $this->subscription['metadata'] = $request['subscription_data']['metadata'];
            $this->period('initial');
        }
        if ($path === $this->fail) {
            return Http::response([], 503);
        }

        return Http::response(match ($path) {
            '/v1/account' => $this->account,
            '/v1/prices/price_plus' => $this->price,
            '/v1/billing_portal/configurations/bpc_plus' => $this->portal,
            '/v1/billing_portal/sessions' => [
                'customer' => 'cus_plus', 'configuration' => 'bpc_plus', 'livemode' => false, 'url' => 'https://billing.stripe.com/p/fixture',
            ],
            '/v1/checkout/sessions', '/v1/checkout/sessions/cs_test_plus' => $this->session,
            '/v1/subscriptions/sub_plus' => [...$this->subscription, 'latest_invoice' => $this->invoice],
            '/v1/payment_intents/pi_initial', '/v1/payment_intents/pi_renewal' => $this->intent,
            '/v1/radar/early_fraud_warnings' => $this->warnings,
        });
    }
}
