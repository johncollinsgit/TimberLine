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
use App\Services\Marketplace\MarketplaceStripePlatform;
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
        'marketplace.applications' => true, 'marketplace_applications.ai_key' => 'fake-mapper-fixture',
        'maker_plus_billing' => ['enabled' => true, 'price' => 'price_legacy', 'price_v2' => 'price_plus', 'product' => 'prod_plus', 'portal' => 'bpc_plus'],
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
    $this->consent = ['billing_consent' => 'yes', 'billing_offer' => 'monthly-v2'];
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

it('lets a first shop choose the offer on submit with no billing consent and a free route back', function () {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $new = Identity::create(['email' => 'new-shop@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $new->id, 'marketplace_authenticated_at' => now()->timestamp]);
    $sell = 'https://marketsandmakers.test/sell';
    $this->get($sell.'?start=quick')->assertOk()->assertSeeInOrder(['Submit application', 'value="preview_plus"'], false)
        ->assertDontSee('billing_consent');
    $details = ['name' => 'River Glass', 'story' => 'Blown glass', 'city' => 'Easley', 'quick_maker' => '1', 'after_signup' => 'preview_plus'];
    $this->post($sell, $details)->assertSessionHasErrors('maker_promise');
    $details['maker_promise'] = '1';
    $response = $this->post($sell, $details)->assertSessionHasNoErrors();
    $shop = Maker::where('name', 'River Glass')->sole();
    $workspace = route('marketplace.public.plus.workspace', $shop->id);
    $response->assertRedirect($workspace);
    $this->get($workspace)->assertOk()->assertSeeText('In review')
        ->assertDontSeeText('Application received. Plus is optional.')->assertDontSeeText('Selling still requires shop approval')
        ->assertDontSeeText('Renews monthly')->assertDontSeeText('You review and submit.')
        ->assertDontSeeText('Browse free events')->assertSeeTextInOrder(['Benefits', '$8 per shop', 'Continue to Stripe', 'Continue free setup'])
        ->assertSee('Continue free setup')->assertSee('value="monthly-v2"', false)
        ->assertSeeTextInOrder(['Your next application', '3 answers ready to reuse', 'Maker Plus for River Glass', '$8 per shop per month', 'Continue to Stripe'])
        ->assertSee('data-plus-area-empty', false)->assertSeeText('Browse all markets')
        ->assertSee('data-plus-sample', false)->assertSeeText('Blown glass')->assertDontSee('Oak Paper');
    $launch = route('marketplace.public.maker.setup', $shop->id);
    $this->get($launch.'?setup=free')->assertOk()->assertSee('data-arrival-enter', false)->assertDontSee('data-arrival-plus', false)
        ->assertDontSee('aria-label="Market planning"', false)->assertSeeText('Add a product');
    $this->get($launch)->assertOk()->assertSee('data-arrival-plus', false)->assertSee('aria-label="Market planning"', false);
    $this->post($sell, $details)->assertSessionHasErrors('name');
    expect($shop->status)->toBe('pending')->and(Maker::where('name', 'River Glass')->count())->toBe(1);
    $this->assertDatabaseCount('maker_plus_subscriptions', 0);
    Http::assertNothingSent();
});

it('previews only this owner’s reusable shop answers without saving or sending them', function () {
    DB::table('maker_plus_trials')->delete();
    $this->shop->update(['status' => 'pending', 'private_details' => ['application_details' => [
        $this->owner->id => ['statement' => 'Printed <by hand>', 'answers' => ['process' => 'Private technique']],
        992 => ['statement' => 'Other owner answers'],
    ]]]);
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $response = $this->get($workspace)->assertOk()
        ->assertViewHas('applicationPreview', ['name' => 'Oak Paper', 'city' => 'Easley', 'statement' => 'Printed <by hand>'])
        ->assertSee('data-plus-sample', false)->assertSee('Printed &lt;by hand&gt;', false)
        ->assertDontSee('Printed <by hand>', false)->assertDontSee('Private technique')->assertDontSee('Other owner answers');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->shop->update(['city' => '']);
    $this->get($workspace)->assertOk()->assertSeeText('2 answers ready to reuse')
        ->assertSee('data-plus-sample', false)->assertDontSeeText('3 answers ready to reuse');
    config(['marketplace.applications' => false]);
    $this->get($workspace)->assertOk()->assertViewHas('applicationPreview', [])
        ->assertDontSee('data-plus-sample', false)->assertDontSee('Printed &lt;by hand&gt;', false);
    $this->assertDatabaseCount('maker_plus_subscriptions', 0);
    Http::assertNothingSent();
});

it('shows My applications for current and previous access only when the assistant is enabled', function () {
    if (! Route::has('marketplace.public.assistant.index')) {
        Route::domain(config('marketplace.host'))->get('/test-assistant/{id}', fn () => abort(404))
            ->name('marketplace.public.assistant.index');
        Route::getRoutes()->refreshNameLookups();
    }
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $link = route('marketplace.public.assistant.index', $this->shop->id);
    $this->get($workspace)->assertOk()->assertSee('href="'.$link.'"', false)->assertSeeText('My applications');
    DB::table('maker_plus_trials')->delete();
    $this->get($workspace)->assertOk()->assertDontSee('href="'.$link.'"', false);
    ($this->start)();
    $this->get($workspace)->assertOk()->assertDontSee('href="'.$link.'"', false);
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    $this->get($workspace)->assertOk()->assertSee('href="'.$link.'"', false);
    config(['marketplace.applications' => false]);
    $this->get($workspace)->assertOk()->assertDontSee('href="'.$link.'"', false)->assertSee('Manage billing');
    expect(($this->active)())->toBeTrue();
});

it('never upgrades consent from a stale tab or starts a second subscription at a different price', function () {
    $this->post($this->checkout, ['billing_consent' => 'yes'])->assertSessionHasErrors('billing_offer');
    $this->postJson($this->checkout, ['billing_offer' => 'monthly-v1'] + $this->consent)->assertConflict();
    Http::assertNothingSent();
    $this->stripe->price['unit_amount'] = 500;
    $this->stripe->price['unit_amount_decimal'] = '500';
    $this->postJson($this->checkout, $this->consent)->assertStatus(423);
    $this->assertDatabaseCount(MakerPlusBilling::TABLE, 0);
});

it('resumes an unversioned five dollar checkout unchanged and keeps receipts and renewals on the accepted offer', function () {
    $uuid = (string) Str::uuid();
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $metadata = ['maker_plus' => $uuid, 'maker_id' => (string) $this->shop->id];
    $request = [
        'mode' => 'subscription', 'line_items' => [['price' => 'price_legacy', 'quantity' => 1]],
        'automatic_tax' => ['enabled' => 'true'], 'billing_address_collection' => 'required',
        'adaptive_pricing' => ['enabled' => 'false'], 'success_url' => $workspace, 'cancel_url' => $workspace,
        'client_reference_id' => $uuid, 'metadata' => $metadata, 'subscription_data' => ['metadata' => $metadata],
        'integration_identifier' => 'maker_plus_previously',
    ];
    DB::table(MakerPlusBilling::TABLE)->insert([
        'uuid' => $uuid, 'identity_id' => $this->owner->id, 'maker_id' => $this->shop->id,
        'account_id' => 'acct_plusfixture', 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint(),
        'livemode' => false, 'api_version' => '2026-12-16.endive', 'product_id' => 'prod_plus', 'price_id' => 'price_legacy',
        'checkout_request' => json_encode($request), 'created_at' => now()->subHours(3), 'updated_at' => now(),
    ]);
    $legacy = ['billing_offer' => 'monthly-v1'] + $this->consent;
    $this->get($workspace)->assertOk()->assertSee('Resume checkout')->assertSee('value="monthly-v1"', false)
        ->assertSee('Finish setting up Maker Plus')->assertDontSee('Keep your market tools.')
        ->assertSeeText('$5 per shop per month')->assertDontSeeText('$8 per shop per month');
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    Http::assertNothingSent();
    $stripe = $this->stripe;
    $stripe->price = ['id' => 'price_legacy', 'unit_amount' => 500, 'unit_amount_decimal' => '500'] + $stripe->price;
    $this->post($this->checkout, $legacy)->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    $this->post($this->checkout, $legacy)->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    expect($stripe->starts)->toHaveCount(1)
        ->and($stripe->starts[0]['key'])->toEqual(['maker-plus-'.$uuid])
        ->and($stripe->starts[0]['request']['metadata'])->toEqual($metadata)
        ->and(json_decode(DB::table(MakerPlusBilling::TABLE)->sole()->checkout_request, true))->toEqual($request);
    $stripe->session['status'] = 'complete';
    $stripe->session['payment_status'] = 'paid';
    $this->post($this->checkout, $legacy)->assertRedirect($workspace);
    $this->get($workspace)->assertOk()->assertSee('$5/month')->assertDontSee('Continue to Stripe');
    expect(($this->active)())->toBeFalse();
    config(['maker_plus_billing.price' => null, 'maker_plus_billing.product' => 'prod_new']);
    ($this->send)('checkout.session.completed', $stripe->session)->assertOk();
    $this->get($workspace)->assertOk()->assertSee('$5/month plus applicable tax')->assertSee('$5.00 total');
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    $this->post($this->portal)->assertRedirect('https://billing.stripe.com/p/fixture');
    Carbon::setTestNow(now()->addMonth());
    $stripe->period('renewal', [29]);
    ($this->send)('invoice.paid', $stripe->invoice)->assertOk();
    ($this->send)('invoice.paid', $stripe->invoice)->assertOk();
    expect(($this->active)())->toBeTrue()
        ->and(($this->summary)()['receipts'])->toHaveCount(2)
        ->and(Audit::where('action', 'maker_plus.reconciled')->latest('id')->first()->details)
        ->toMatchArray(['offer' => 'monthly-v1', 'subtotal_cents' => 500, 'tax_cents' => 29, 'total_cents' => 529]);
    $stripe->subscription['status'] = 'canceled';
    ($this->send)('customer.subscription.deleted', $stripe->subscription)->assertOk();
    $this->get($workspace)->assertOk()->assertSeeText('$8 per shop per month')->assertSee('value="monthly-v2"', false)
        ->assertSee('$5.29 total')->assertSee('$5.00 total')->assertDontSee('in_renewal');
    $this->postJson($this->checkout, $legacy)->assertConflict();
    $this->assertDatabaseCount(MakerPlusBilling::TABLE, 1);
});

it('blocks resuming an unknown offer version before reaching Stripe', function () {
    $this->post($this->checkout, $this->consent)->assertRedirect();
    $request = json_decode(DB::table(MakerPlusBilling::TABLE)->sole()->checkout_request, true);
    $request['metadata']['maker_plus_offer'] = $request['subscription_data']['metadata']['maker_plus_offer'] = 'monthly-v99';
    DB::table(MakerPlusBilling::TABLE)->update(['checkout_request' => json_encode($request)]);
    $sent = Http::recorded()->count();
    expect(($this->summary)()['can_checkout'])->toBeFalse();
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    Http::assertSentCount($sent);
});

it('never lets a later closed attempt hide an active subscription or permit another checkout', function () {
    ($this->start)();
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    $active = DB::table(MakerPlusBilling::TABLE)->sole();
    DB::table(MakerPlusBilling::TABLE)->insert([
        'uuid' => (string) Str::uuid(), 'identity_id' => $active->identity_id, 'maker_id' => $active->maker_id,
        'account_id' => $active->account_id, 'platform_fingerprint' => $active->platform_fingerprint,
        'livemode' => false, 'api_version' => $active->api_version, 'product_id' => $active->product_id, 'price_id' => 'price_legacy',
        'checkout_request' => '{}', 'status' => 'expired', 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(($this->summary)())->toMatchArray(['status' => 'active', 'can_checkout' => false, 'can_manage' => true]);
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    $this->post($this->portal)->assertRedirect('https://billing.stripe.com/p/fixture');
    expect($this->stripe->starts)->toHaveCount(1);
});

it('unlocks only private planning after verified payment while the owner awaits review', function () {
    DB::table('maker_plus_trials')->delete();
    $this->shop->update(['status' => 'pending']);
    $workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->get(route('marketplace.public.plus.entry'))->assertRedirect($workspace);
    $this->get($workspace)->assertOk()->assertSeeTextInOrder(['In review', 'Continue to Stripe', 'Continue free setup']);
    $return = $workspace.'?checkout=return';
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '0')->assertSee('Continue to Stripe')
        ->assertDontSee('data-plus-confirming', false)->assertDontSee('data-plus-ready', false);
    $this->membership->update(['role' => 'staff']);
    $this->get($workspace)->assertNotFound();
    $this->get($return)->assertNotFound();
    $this->post($this->checkout, $this->consent)->assertForbidden();
    $this->membership->update(['role' => 'owner']);
    ($this->start)();
    $access = app(MakerPlusAccess::class);
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '0')->assertSee('data-plus-confirming', false)
        ->assertSee('href="'.$return.'">Check status', false)
        ->assertDontSee('Maker Plus tools')->assertDontSee('billing_consent', false)->assertDontSee('data-plus-ready', false);
    $this->call('HEAD', $return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '0');
    $this->get($workspace)->assertOk()->assertSee('Resume checkout')->assertDontSee('data-plus-confirming', false)
        ->assertSee('Finish setting up Maker Plus')->assertDontSee('Keep your market tools.');
    expect($access->planningActive($this->shop))->toBeFalse();
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    expect($access->planningActive($this->shop))->toBeTrue()
        ->and($access->active($this->shop->id))->toBeFalse()
        ->and($this->shop->fresh()->status)->toBe('pending');
    $this->call('HEAD', $return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '1');
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '1')->assertSee('data-plus-ready', false)->assertSee('Maker Plus tools')
        ->assertDontSee('data-plus-confirming', false)->assertDontSee('billing_consent', false);
    $page = $this->get($workspace)->assertOk()->assertSee('Maker Plus tools')->assertSee('Manage billing');
    $this->post(route('marketplace.public.plus.planner.preferences', $this->shop->id), [
        'revision' => $page->viewData('planner')['revision'], 'zip' => '29601', 'radius' => 25,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $assistant = route('marketplace.public.assistant.index', $this->shop->id);
    $this->get($assistant)->assertOk()->assertSee('Add application');
    $this->post($assistant, ['name' => 'Spring fair', 'url' => 'https://example.org/apply'])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($assistant)->assertOk()->assertSee('Spring fair');
    $this->get(route('marketplace.public.plus.notes', $this->shop->id))->assertOk();
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    $this->shop->update(['status' => 'suspended']);
    $this->get(route('marketplace.public.plus.entry'))->assertRedirect($workspace);
    $this->get($workspace)->assertOk()->assertSee('Manage billing')->assertDontSee('Maker Plus tools')->assertDontSee('Continue to Stripe');
    $this->get($assistant)->assertNotFound();
    $this->post($this->portal)->assertRedirect('https://billing.stripe.com/p/fixture');
    $this->post($this->checkout, $this->consent)->assertNotFound();
    $this->shop->update(['status' => 'approved']);
    expect($access->active($this->shop->id))->toBeTrue();
    $this->assertDatabaseCount('maker_plus_subscriptions', 1);
});

it('requires an active owner with proof for pending shops, no unexpired legacy access, explicit consent and the isolated platform before Checkout', function () {
    $this->post($this->checkout)->assertSessionHasErrors('billing_consent');
    $this->post($this->checkout, ['billing_consent' => 'no'])->assertSessionHasErrors('billing_consent');
    $this->post($this->portal)->assertForbidden();
    $this->membership->update(['active' => false]);
    $this->post($this->checkout, $this->consent)->assertForbidden();
    $this->membership->update(['active' => true]);
    $this->shop->update(['status' => 'pending']);
    $this->withSession(['marketplace_authenticated_at' => null])->post($this->checkout, $this->consent)->assertNotFound();
    $this->withSession(['marketplace_authenticated_at' => now()->timestamp]);
    $this->shop->update(['status' => 'suspended']);
    $this->post($this->checkout, $this->consent)->assertNotFound();
    $this->shop->update(['status' => 'approved']);
    DB::table('maker_plus_trials')->update(['ends_at' => now()->addSecond()]);
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    expect(($this->active)())->toBeTrue();
    DB::table('maker_plus_trials')->update(['started_at' => now()->addDay(), 'ends_at' => now()->addDays(31)]);
    $this->postJson($this->checkout, $this->consent)->assertConflict();
    DB::table('maker_plus_trials')->delete();
    foreach ([
        'marketplace.applications' => false, 'maker_plus_billing.price_v2' => 'price_legacy',
        'marketplace_applications.ai_key' => null, 'marketplace_applications.ai_model' => '',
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

it('identifies the pending shop with plain text beside the Stripe button', function () {
    DB::table('maker_plus_trials')->delete();
    $this->shop->update(['status' => 'pending', 'name' => "Café & Clay\n[Studio]"]);
    $this->post($this->checkout, $this->consent + ['custom_text' => ['submit' => ['message' => 'Another shop']]])
        ->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    expect($this->stripe->starts[0]['request']['custom_text']['submit']['message'])
        ->toBe('Maker Plus for Café & Clay Studio · $8/month plus applicable tax. Your total includes any tax due.');
    $this->get(route('marketplace.public.plus.workspace', $this->shop->id))
        ->assertOk()->assertSee('Finish setting up Maker Plus')->assertSee('Resume checkout')
        ->assertSeeText('3 answers ready to reuse')->assertSee('data-plus-billed-shop', false)
        ->assertSeeText('Maker Plus for Café & Clay')->assertSeeText('$8 per shop per month')
        ->assertSee('Continue free setup')->assertDontSee('Keep your market tools.');
    expect(($this->active)())->toBeFalse();
});

it('starts the first month directly for a new shop, freezes the request and never grants from the browser', function () {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    DB::table('maker_plus_trials')->delete();
    $this->get(route('marketplace.public.plus.workspace', $this->shop->id))->assertOk()
        ->assertSee('Continue to Stripe')->assertSeeTextInOrder(['per shop per month', 'plus applicable tax', 'Cancel anytime.'])->assertSee('value="monthly-v2"', false)
        ->assertSeeText('No trial.')->assertSeeText('AI application assistant')->assertSeeText('public market calendar and saved answers stay free')
        ->assertSeeText('No trial. Cancel anytime.')->assertDontSeeText('tax for your billing address')
        ->assertDontSee('Finish setting up Maker Plus')
        ->assertDontSee('days free')->assertDontSee('No card')->assertDontSee('plus/start');
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->stripe->fail = '/v1/checkout/sessions';
    $this->postJson($this->checkout, $this->consent)->assertStatus(503);
    $this->stripe->fail = null;
    $this->shop->update(['name' => 'Renamed after the first attempt']);
    config(['marketplace.profile' => 'basket']);
    $this->post($this->checkout, $this->consent + ['price' => 'price_free', 'customer' => 'cus_other', 'maker_id' => 88])
        ->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    $this->post($this->checkout, $this->consent)->assertRedirect('https://checkout.stripe.com/c/pay/fixture');
    $row = DB::table('maker_plus_subscriptions')->sole();
    expect($this->stripe->starts)->toHaveCount(2)
        ->and($this->stripe->starts[0])->toEqual($this->stripe->starts[1])
        ->and($this->stripe->starts[0]['key'])->toEqual(['maker-plus-'.$row->uuid])
        ->and(Audit::where('action', 'maker_plus.checkout_consent')->sole()->details)
        ->toMatchArray(['offer' => 'monthly-v2', 'monthly_usd_cents' => 800, 'tax_behavior' => 'exclusive', 'tax_code' => 'txcd_10103001']);
    $body = $this->stripe->starts[0]['request'];
    expect($body['mode'])->toBe('subscription')->and($body['line_items'][0]['price'])->toBe('price_plus')
        ->and($body['custom_text']['submit']['message'])->toBe('Maker Plus for Oak Paper · $8/month plus applicable tax. Your total includes any tax due.')
        ->and((int) $body['line_items'][0]['quantity'])->toBe(1)
        ->and($body['subscription_data'])->toBe(['metadata' => ['maker_plus' => $row->uuid, 'maker_id' => (string) $this->shop->id, 'maker_plus_offer' => 'monthly-v2']])
        ->and($body['branding_settings'])->toEqual([
            'display_name' => 'Markets & Makers', 'background_color' => '#fffef9',
            'button_color' => '#214a37', 'border_style' => 'pill',
        ])
        ->and($body['success_url'])->toBe('https://marketsandmakers.test/maker/'.$this->shop->id.'/upcoming-markets?checkout=return')
        ->and($body['cancel_url'])->toBe('https://marketsandmakers.test/maker/'.$this->shop->id.'/upcoming-markets')
        ->and($body['automatic_tax']['enabled'])->toBe('true')
        ->and($body['billing_address_collection'])->toBe('required')
        ->and($body)->not->toHaveKeys(['customer', 'customer_email', 'payment_method_types', 'allowed_payment_method_types',
            'excluded_payment_method_types', 'payment_method_configuration', 'wallet_options']);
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
    $this->stripe->price['unit_amount'] = 800;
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
        ->assertSee('name="billing_consent"', false)->assertSeeTextInOrder(['per shop per month', 'Cancel anytime.', 'Continue to Stripe'])
        ->assertDontSeeText('Renews monthly after you confirm on Stripe.')
        ->assertSeeText('$8 per shop per month, plus applicable tax')->assertDontSee('Manage billing</button>', false);
    Http::assertNothingSent();
    ($this->start)();
    expect(($this->active)())->toBeFalse();
    $this->get($notes.'?success=1')->assertRedirect($workspace);
    ($this->send)('checkout.session.completed', $this->stripe->session)->assertOk();
    $this->get($notes)->assertOk()->assertSee('Selected highlight');
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->get($workspace)->assertOk()->assertSee('Paid through')->assertSee('Manage billing')->assertSee('$8/month plus applicable tax')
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
    expect(app(MakerPlusBilling::class)->summary($this->shop->id, $coowner->id)['receipts'])->toBeEmpty();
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

it('reconciles the eight dollar subscription plus applicable tax independently for every month', function () {
    ($this->start)();
    $stripe = $this->stripe;
    $stripe->period('initial', [23, 11]);
    ($this->send)('checkout.session.completed', $stripe->session)->assertOk();
    expect(($this->active)())->toBeTrue()
        ->and(Audit::where('action', 'maker_plus.reconciled')->sole()->details)
        ->toMatchArray(['offer' => 'monthly-v2', 'subtotal_cents' => 800, 'tax_cents' => 34, 'total_cents' => 834]);
    Carbon::setTestNow(now()->addMonth());
    $stripe->period('renewal', [28]);
    ($this->send)('invoice.paid', $stripe->invoice)->assertOk();
    expect(($this->active)())->toBeTrue()
        ->and(Audit::where('action', 'maker_plus.reconciled')->latest('id')->first()->details)
        ->toMatchArray(['offer' => 'monthly-v2', 'subtotal_cents' => 800, 'tax_cents' => 28, 'total_cents' => 828]);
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
    'trial on a paid subscription' => ['subscription.trial_end', 1799999999],
    'wrong legacy amount' => ['subscription.items.data.0.price.unit_amount', 500],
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
    ($this->send)('checkout.session.completed', $valid)->assertStatus(in_array($field, ['subscription.customer', 'subscription.metadata.maker_id', 'subscription.metadata.maker_plus_offer', 'session.metadata.maker_plus_offer'], true) ? 503 : 200);
    expect(($this->active)())->toBeFalse()->and(($this->summary)()['paid_through'])->toBeNull();
})->with([
    'unrelated customer' => ['subscription.customer', 'cus_elsewhere'],
    'another maker' => ['subscription.metadata.maker_id', '9999'],
    'missing offer on a new subscription' => ['subscription.metadata.maker_plus_offer', null],
    'wrong offer on a new session' => ['session.metadata.maker_plus_offer', 'monthly-v1'],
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
        'type' => 'recurring', 'unit_amount_decimal' => '800',
        'unit_amount' => 800, 'tax_behavior' => 'exclusive', 'billing_scheme' => 'per_unit',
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
        'currency' => 'usd', 'amount_subtotal' => 800, 'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/c/pay/fixture',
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
        $base = $this->price['unit_amount'];
        $gross = $base + $tax;
        if ($suffix === 'initial') {
            $this->session['automatic_tax']['status'] = 'complete';
            $this->session['amount_subtotal'] = $base;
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
            'subtotal' => $base, 'subtotal_excluding_tax' => $base, 'total_excluding_tax' => $base, 'total_taxes' => $taxes,
            'status' => 'paid', 'billing_reason' => $suffix === 'initial' ? 'subscription_create' : 'subscription_cycle',
            'automatic_tax' => ['enabled' => true, 'status' => 'complete'], 'amount_due' => $gross, 'amount_remaining' => 0,
            'lines' => ['has_more' => false, 'data' => [[
                'taxes' => $taxes,
                'livemode' => false, 'currency' => 'usd',
                'quantity' => 1, 'amount' => $base, 'pricing' => ['price_details' => ['price' => $this->price['id'], 'product' => 'prod_plus']],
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
            '/v1/prices/price_plus', '/v1/prices/price_legacy' => $this->price,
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
