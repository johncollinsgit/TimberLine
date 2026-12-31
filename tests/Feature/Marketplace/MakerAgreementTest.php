<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\Marketplace\MakerAgreement;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCancellationTerms;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\SellerLaunch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.stripe_platform.enabled' => false,
        'marketplace.stripe_platform.initial_hold_days' => 14, 'marketplace.stripe_platform.business_day_payouts' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'marketsandmakers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->owner = Identity::create(['email' => 'owner@fixture.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Fern Pottery', 'slug' => 'fern-pottery', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Handmade pottery']);
    $this->membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->base = 'https://marketsandmakers.test/maker/'.$this->maker->id;
    $this->screen = $this->base.'?tab=agreements';
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->rates = app(MarketplaceRates::class);
    $this->review = function () {
        $offer = $this->get($this->screen)->assertOk()->viewData('agreements')->first();

        return ['rate_id' => $offer['rate']->id, 'digest' => $offer['digest'], 'accepted' => '1'];
    };
});

it('records one consented native agreement and shows the frozen copy and next step without initiating Stripe', function () {
    $launch = $this->base.'/launch';
    $this->post($launch, ['revision' => app(SellerLaunch::class)->revision([]), 'action' => 'path', 'path' => 'marketplace'])->assertRedirect($launch);
    $this->get($launch)->assertOk()->assertSee('Maker agreement')->assertSee('?tab=agreements')->assertSee('?tab=earnings')
        ->assertDontSeeText('Shopify catalog');
    $this->get($this->screen)->assertOk()->assertSeeText('10% commission')->assertSeeText('3% + 25¢ processing per paid order')
        ->assertSeeText('Evergrove Software LLC')->assertSeeText('at least 14 days')->assertSeeText('third US banking day')
        ->assertSeeText('ordinary buyer cancellations')->assertSeeText('Accept agreement')->assertDontSeeText('Accept cancellation terms');
    $data = ($this->review)();
    $this->post($this->base.'/rates', ['accepted' => '0'] + $data)->assertSessionHasErrors('accepted');
    $this->post($this->base.'/rates', ['digest' => null] + $data)->assertSessionHasErrors('digest');
    expect(RateAcceptance::count())->toBe(0);
    foreach ([1, 2] as $_) {
        $this->post($this->base.'/rates', $data)->assertRedirect($this->screen);
    }
    $acceptance = RateAcceptance::sole();
    $receipt = Audit::where('action', MakerAgreement::ACTION)->sole();
    expect($receipt->identity_id)->toBe($this->owner->id)->and($receipt->subject_id)->toBe($this->maker->id)
        ->and($receipt->details['acceptance_id'])->toBe($acceptance->id)
        ->and($receipt->details['agreement']['version'])->toBe(MakerAgreement::VERSION)
        ->and($receipt->details['agreement']['terms'])->toBe($this->rates->global()->terms)
        ->and($receipt->details['digest'])->toBe($data['digest'])
        ->and(Operation::where('kind', MarketplaceCancellationTerms::KIND)->count())->toBe(0);
    $this->maker->update(['name' => 'Renamed shop']);
    config(['marketplace.stripe_platform.business_day_payouts' => false]);
    $this->get($this->screen)->assertOk()->assertSee('View accepted terms')->assertSee('Continue to Finances')
        ->assertSeeText('for Fern Pottery.')->assertSee('third US banking day')->assertDontSeeText('Accept agreement');
    PilotPolicy::publish(['standard_bps' => 1125], 1, User::factory()->create());
    $this->get($this->screen)->assertOk()->assertSee('11.25% commission')->assertSee('Accept agreement')
        ->assertSee('for Fern Pottery.')->assertSee('third US banking day')->assertSee('eligible transfers run on Mondays');
    expect(RateAcceptance::sole()->id)->toBe($acceptance->id);
    $this->get($this->base.'?tab=earnings')->assertOk()->assertSee('Maker agreement')->assertSee('Shop setup')->assertDontSee('Set up payouts');
    Http::assertNothingSent();
});

it('never substitutes a weekly schedule while the live calendar is unavailable', function () {
    config(['marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.business_day_payouts' => null]);
    $this->get($this->screen)->assertOk()->assertSeeText('once your payout schedule is confirmed')
        ->assertDontSeeText('Mondays')->assertDontSeeText('Accept agreement');
    $this->post($this->base.'/rates', ($this->review)())->assertSessionHasErrors('rate');
    expect(RateAcceptance::count())->toBe(0);
    config(['marketplace.stripe_platform.business_day_payouts' => true]);
    $this->get($this->screen)->assertSeeText('third US banking day')->assertSeeText('Accept agreement');
    Http::assertNothingSent();
});

it('offers direct Stripe setup after consent without starting a provider request on its own', function () {
    config([
        'marketplace.stripe_platform.enabled' => true,
        'marketplace.stripe_platform.live' => false,
        'marketplace.stripe_platform.secret' => 'sk_test_market',
        'marketplace.stripe_platform.account_id' => 'acct_market',
    ]);
    TenantPaymentAccount::create([
        'tenant_id' => Store::sole()->tenant_id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct'],
    ]);

    $this->get($this->screen)->assertDontSeeText('Set up payouts');
    $this->post($this->base.'/rates', ($this->review)())->assertRedirect($this->screen);
    $this->get($this->screen)->assertOk()->assertSeeText('Set up payouts')
        ->assertSee('action="'.$this->base.'/payouts"', false)
        ->assertDontSeeText('Continue to Finances');
    Http::assertNothingSent();
    expect(Operation::where('kind', 'mm_maker_recipient')->exists())->toBeFalse();
});

it('shows the next actionable shop setup step from saved maker records', function () {
    config(['marketplace.basket_design_preview' => true]);
    $launch = $this->base.'/launch';
    $service = app(SellerLaunch::class);
    $choose = fn ($path) => $this->post($launch, ['revision' => $service->revision($service->plan($this->maker)), 'action' => 'path', 'path' => $path])->assertRedirect($launch);
    $step = fn (?string $label) => $this->get($launch)->assertOk()->assertViewHas('nextStep', fn ($next) => ($next[1] ?? null) === $label);
    $fixture = function ($page, string $name) {
        if (getenv('MAKER_NEXT_STEP_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-console');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/maker-next-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('MAKER_NEXT_STEP_FIXTURES')) {
        $this->withVite();
    }
    $step(null);
    $choose('community');
    $fixture($step('View your page')->assertSee('/makers/fern-pottery?visitor=1'), 'live-profile');
    $choose('shopify');
    $step('Open Shopify catalog')->assertSee($this->base.'/store-catalog');
    $choose('marketplace');
    $step('Open products')->assertSee($this->base.'?tab=products');

    $this->maker->listings()->create(['title' => 'Fern mug', 'slug' => 'fern-mug', 'category' => 'Ceramics',
        'description' => 'Handmade mug', 'price_cents' => 2500, 'images' => [], 'status' => 'approved']);
    $fixture($step('Review maker agreement')->assertSee($this->screen), 'agreement');
    $fixture($this->get($this->screen)->assertOk(), 'agreement-destination');
    $this->post($this->base.'/rates', ($this->review)())->assertRedirect($this->screen);
    $fixture($step('Choose pickup or shipping')->assertSee($this->base.'/delivery'), 'delivery');
    $fixture($this->get($this->base.'/delivery')->assertOk(), 'delivery-destination');

    $this->maker->update(['private_details' => ['delivery' => ['pickup' => true, 'processing_days' => 1]]]);
    $step('Find a pickup market')->assertSee($this->base.'?tab=markets')->assertDontSeeText('Test pickup');
    $location = PickupLocation::create(['name' => 'Town square', 'address' => 'Main Street', 'instructions' => 'Walk up',
        'shopify_location_gid' => 'gid://shopify/Location/556', 'active' => true]);
    $step('Change delivery')->assertSeeText('Pickup address review')->assertDontSeeText('Test pickup');
    $location->update(['tax_address' => ['line1' => '1 Main St', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US']]);
    $fixture($step('Open test')->assertSee('href="#setup-test-pickup"', false)->assertSee('id="setup-test-pickup"', false), 'test');
    config(['marketplace.stripe_platform.enabled' => true, 'marketplace.stripe_platform.live' => false,
        'marketplace.stripe_platform.secret' => 'sk_test_market', 'marketplace.stripe_platform.account_id' => 'acct_market']);
    TenantPaymentAccount::create(['tenant_id' => Store::sole()->tenant_id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_market',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    $fixture($step('Open finances')->assertSee($this->base.'?tab=earnings#payout-setup'), 'finances');
    $fixture($this->get($this->base.'?tab=earnings')->assertOk(), 'finances-destination');

    config(['marketplace.supplier_transfers.accounts.'.$this->maker->id => 'acct_fixture_recipient']);
    $plan = $service->plan($this->maker);
    $service->save($this->maker, $service->revision($plan), $this->owner->id, 'test', fn (array $saved, Maker $shop) => [...$saved, 'tests' => [
        'pickup' => ['signature' => $service->signature($shop, 'pickup'), 'summary' => 'Pickup check passed.'],
    ]]);
    $step('Review and submit')->assertSee('id="submit-shop-setup"', false);
    $this->post($launch, ['revision' => $service->revision($service->plan($this->maker)), 'action' => 'submit', 'rights' => '1', 'maker_promise' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect($launch);
    $step(null)->assertSeeText('With our team for review.');
    expect(Operation::where('kind', 'mm_maker_recipient')->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('rejects a stale offer, a different signing owner, changed approval and revoked access', function () {
    $data = ($this->review)();
    $url = $this->base.'/rates';
    $other = Identity::create(['email' => 'other@fixture.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($url, $data)->assertForbidden();
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->post($url, $data)->assertSessionHasErrors('rate');
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->maker->update(['status' => 'pending']);
    $this->get($this->screen)->assertOk()->assertDontSee('Accept agreement');
    $this->post($url, $data)->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    config(['marketplace.stripe_platform.initial_hold_days' => 21]);
    $this->post($url, $data)->assertSessionHasErrors('rate');
    $new = ($this->review)();
    PilotPolicy::publish(['standard_bps' => 1125, 'processing_cents' => 19], 1, User::factory()->create());
    $this->post($url, $new)->assertSessionHasErrors('rate');
    $this->get($this->screen)->assertSeeText('11.25% commission')->assertSeeText('3% + 19¢ processing')->assertSeeText('at least 21 days');
    $this->membership->update(['active' => false]);
    $this->post($url, $data)->assertForbidden();
    expect(RateAcceptance::count())->toBe(0)->and(Audit::where('action', MakerAgreement::ACTION)->count())->toBe(0);
    Http::assertNothingSent();
});

it('shows the current Retail benefit and binds only effective negotiated and product offers', function () {
    $this->maker->update(['private_details' => ['retail_fee_benefit' => ['verified_by' => 42, 'expires_at' => now()->addDay()->toIso8601String()]]]);
    $this->get($this->screen)->assertSeeText('7.5% commission');
    $standard = ($this->review)();
    $shop = $this->rates->revise('maker:'.$this->maker->id, 'percentage', 875, 'Agreed studio rate', 1);
    $listing = Listing::create(['maker_id' => $this->maker->id, 'title' => 'Lake mug', 'slug' => 'lake-mug',
        'category' => 'Pottery', 'description' => 'Test', 'price_cents' => 2200, 'images' => [], 'status' => 'approved']);
    $item = $this->rates->revise('listing:'.$listing->id, 'fixed', 235, 'Flat fee', 1);
    $this->post($this->base.'/rates', $standard)->assertSessionHasErrors('rate');
    $page = $this->get($this->screen)->assertOk()->assertSee('Agreed studio rate')->assertSeeText('8.75% marketplace fee')
        ->assertSeeText('Lake mug')->assertSeeText('$2.35 per item')->assertDontSeeText('25¢ processing');
    foreach ([$item, $shop] as $rate) {
        $this->post($this->base.'/rates', ['rate_id' => $rate->id, 'accepted' => '1',
            'digest' => $page->viewData('agreements')[$rate->id]['digest']])->assertRedirect($this->screen);
    }
    expect($this->rates->accepted($listing))->toBeTrue()->and(RateAcceptance::count())->toBe(2);
});

it('respects existing acceptances without claiming a signature on new text and separates Shopify setup', function () {
    $data = ($this->review)();
    RateAcceptance::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'rate_id' => $data['rate_id']]);
    $this->get($this->screen)->assertOk()->assertSeeText('View accepted terms')->assertSeeText($this->rates->global()->terms)
        ->assertDontSee('I am authorized')->assertDontSeeText('Accept agreement');
    $this->post($this->base.'/rates', $data)->assertRedirect($this->screen);
    $launch = $this->base.'/launch';
    $this->post($launch, ['revision' => app(SellerLaunch::class)->revision([]), 'action' => 'path', 'path' => 'shopify'])->assertRedirect($launch);
    $this->get($launch)->assertOk()->assertSeeText('Shopify catalog')
        ->assertSee('href="/maker/'.$this->maker->id.'/store-catalog"', false)
        ->assertDontSeeText('Shopify checkout')->assertDontSeeText('Set up payouts');
    $this->get($this->screen)->assertOk()->assertSeeText('Review Shopify terms')->assertDontSee('Accept agreement');
    $this->post($this->base.'/rates', $data)->assertForbidden();
    expect(RateAcceptance::count())->toBe(1)->and(Audit::where('action', MakerAgreement::ACTION)->count())->toBe(0);
    Http::assertNothingSent();
});

it('keeps the original central Shopify cart rate separate from native payouts and prevents cross-provider consent', function () {
    $native = ($this->review)();
    config(['marketplace.checkout_provider' => 'shopify']);
    $this->get($this->screen)->assertOk()->assertSeeText('Rate terms')->assertSeeText($this->rates->global()->terms)
        ->assertDontSee('third US banking day')->assertDontSee('Accept cancellation terms');
    $this->post($this->base.'/rates', $native)->assertSessionHasErrors('rate');
    $this->post($this->base.'/rates', ($this->review)())->assertRedirect($this->screen);
    expect(RateAcceptance::sole()->identity_id)->toBe($this->owner->id)
        ->and(Audit::where('action', MakerAgreement::ACTION)->sole()->details['agreement']['clauses'])->toBe([]);
    Http::assertNothingSent();
});

it('keeps the signed copy but updates the displayed rate when Retail eligibility ends', function () {
    $this->maker->update(['private_details' => ['retail_fee_benefit' => ['verified_by' => 42, 'expires_at' => now()->addDay()->toIso8601String()]]]);
    $this->post($this->base.'/rates', ($this->review)())->assertRedirect($this->screen);
    $this->travel(2)->days();
    $this->get($this->screen)->assertOk()->assertSeeTextInOrder(['10% commission', 'View accepted terms', '7.5% commission'])
        ->assertDontSeeText('Accept agreement');
    expect(RateAcceptance::count())->toBe(1);
});

it('requires a separate native signature before checkout on a previously signed Shopify rate', function () {
    config(['marketplace.checkout_provider' => 'shopify']);
    $shopify = ($this->review)();
    $this->post($this->base.'/rates', $shopify)->assertRedirect($this->screen);
    $previous = Audit::where('action', MakerAgreement::ACTION)->sole();
    $agreements = app(MakerAgreement::class);
    expect($previous->details['agreement']['provider'])->toBe('shopify')
        ->and($agreements->pending($this->maker))->toBe(0);

    config(['marketplace.checkout_provider' => 'everbranch', 'marketplace.checkout_enabled' => true,
        'marketplace.stripe_webhook_secret' => 'whsec_fixture', 'services.stripe.secret' => 'sk_test_fixture',
        'services.stripe.account_id' => 'acct_fixture', 'commercial.billing_readiness.tenant_payments' => [
            'enabled' => true, 'tenant_slugs' => ['markets-and-makers'],
        ]]);
    TenantPaymentAccount::create(['tenant_id' => Tenant::sole()->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_shopfixture',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'metadata' => ['routing_mode' => 'direct']]);
    app(MarketplaceAccess::class)->settings()->update(['checkout_enabled' => true, 'support_email' => 'help@fixture.test',
        'shipping_policy' => 'Domestic', 'return_policy' => 'Contact support', 'privacy_policy' => 'Private orders',
        'readiness' => ['merchant_setup' => true, 'shipping' => true, 'tax' => true, 'guest_checkout' => true, 'policies' => true, 'shipping_per_maker_cents' => 600]]);
    $listing = Listing::create(['maker_id' => $this->maker->id, 'title' => 'Lake mug', 'slug' => 'lake-mug', 'category' => 'Pottery',
        'description' => 'Test', 'price_cents' => 2200, 'images' => [], 'shipping' => true, 'status' => 'approved', 'revision' => 1, 'published_revision' => 1]);
    app(MarketplaceCatalog::class)->allocate($listing, 1, 'eb:shipping:'.$this->maker->id, (string) Str::uuid(), null, $this->owner);
    $request = Request::create('/checkout', 'POST');
    $request->setLaravelSession(app('session.store'));
    app(MarketplaceCheckout::class)->add($request, $listing, 1, 'shipping');
    $prepare = fn () => app(MarketplaceNativeCheckout::class)->prepare($request, 'shipping', (string) Str::uuid());

    $this->get($this->screen)->assertSeeText('Accept agreement')->assertSeeText('third US banking day');
    expect($agreements->pending($this->maker))->toBe(1)
        ->and($this->rates->accepted($listing))->toBeFalse()
        ->and($prepare)->toThrow(HttpException::class, 'An item is awaiting approval or the maker’s current rate agreement.')
        ->and(Checkout::count())->toBe(0);
    $native = ($this->review)();
    expect($native['rate_id'])->toBe($shopify['rate_id']);
    $this->post($this->base.'/rates', $shopify)->assertSessionHasErrors('rate');
    foreach ([1, 2] as $_) {
        $this->post($this->base.'/rates', $native)->assertRedirect($this->screen);
    }
    expect(RateAcceptance::count())->toBe(1)->and(Audit::where('action', MakerAgreement::ACTION)->count())->toBe(2)
        ->and($previous->fresh()->details)->toBe($previous->details)
        ->and($agreements->pending($this->maker))->toBe(0)->and($this->rates->accepted($listing))->toBeTrue()
        ->and($prepare()->snapshot['lines'][0]['rate_id'])->toBe($native['rate_id']);
    config(['marketplace.checkout_provider' => 'shopify']);
    expect($agreements->pending($this->maker))->toBe(0)->and($this->rates->accepted($listing))->toBeTrue()
        ->and($agreements->review($this->maker, $this->owner)['agreements']->first()['terms']['clauses'])->toBe([]);
    Http::assertNothingSent();
});

it('requires a fresh signature after publication of a new agreement version on an unchanged rate', function () {
    $data = ($this->review)();
    $row = RateAcceptance::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'rate_id' => $data['rate_id']]);
    $prior = Audit::create(['action' => MakerAgreement::ACTION, 'subject_id' => $this->maker->id, 'identity_id' => $this->owner->id,
        'details' => ['acceptance_id' => $row->id, 'agreement' => [
            'maker_id' => $this->maker->id, 'rate_id' => $data['rate_id'], 'rate_version' => 1, 'scope' => 'Shop rate',
            'version' => MakerAgreement::VERSION - 1, 'provider' => 'everbranch', 'operator' => 'Original operator', 'fee' => '10%',
            'processing' => null, 'terms' => 'Prior terms', 'consent' => 'Original consent', 'clauses' => ['Payouts' => 'Prior schedule'],
        ]]]);
    expect(MakerAgreement::accepted($this->maker->id, $row->rate_id))->toBeFalse()
        ->and(app(MakerAgreement::class)->pending($this->maker))->toBe(1);
    $this->get($this->screen)->assertSeeText('Accept agreement')->assertSeeText('Prior terms');
    $this->post($this->base.'/rates', ($this->review)())->assertRedirect($this->screen);
    $this->get($this->screen)->assertSeeText('View accepted terms')->assertSeeText('Prior terms')->assertDontSeeText('Accept agreement');
    expect(MakerAgreement::accepted($this->maker->id, $row->rate_id))->toBeTrue()
        ->and($prior->fresh()->details)->toBe($prior->details)->and(Audit::where('action', MakerAgreement::ACTION)->count())->toBe(2);
});

it('distinguishes a pre-tag Shopify receipt from a grandfathered acceptance with no receipt', function () {
    $rate = $this->rates->global();
    $row = RateAcceptance::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'rate_id' => $rate->id]);
    expect(MakerAgreement::accepted($this->maker->id, $rate->id))->toBeTrue();
    Audit::create(['action' => MakerAgreement::ACTION, 'subject_id' => $this->maker->id, 'identity_id' => $this->owner->id,
        'details' => ['acceptance_id' => $row->id, 'agreement' => [
            'maker_id' => $this->maker->id, 'rate_id' => $rate->id, 'version' => MakerAgreement::VERSION, 'clauses' => [],
        ]]]);
    expect(MakerAgreement::accepted($this->maker->id, $rate->id))->toBeFalse();
    config(['marketplace.checkout_provider' => 'shopify']);
    expect(MakerAgreement::accepted($this->maker->id, $rate->id))->toBeTrue();
});

it('keeps pre-sale agreements and previously opened signatures outside maker sales', function () {
    config(['marketplace.maker_sale_terms' => false]);
    $offer = ($this->review)();
    $this->post($this->base.'/rates', $offer)->assertRedirect($this->screen);
    config(['marketplace.maker_sale_terms' => true]);
    expect(MakerAgreement::accepted($this->maker->id, $offer['rate_id']))->toBeTrue()
        ->and(MakerAgreement::saleReceipt($this->maker->id, $offer['rate_id']))->toBeNull();
    $this->get($this->screen)->assertOk()->assertDontSee('Sale terms v1')->assertDontSee('You cover the discount');
});

it('requires fresh, scoped consent for a maker sale and charges standard fees only on discounted merchandise', function () {
    config(['marketplace.maker_sale_terms' => false]);
    $old = ($this->review)();
    config(['marketplace.maker_sale_terms' => true]);
    $this->post($this->base.'/rates', $old)->assertSessionHasErrors('rate');
    $this->get($this->screen)->assertOk()->assertSeeText('You cover the discount')->assertSeeText('paid ads each need separate approval');
    $offer = ($this->review)();
    $this->post($this->base.'/rates', $offer)->assertRedirect($this->screen);
    $rate = $this->rates->global();
    $receipt = Audit::where('action', MakerAgreement::ACTION)->sole();
    expect($receipt->details['agreement']['sale_max_bps'])->toBe(1000)
        ->and(MakerAgreement::saleReceipt($this->maker->id, $rate->id))->toBe($receipt->id)
        ->and(MakerAgreement::saleReceipt($this->maker->id + 1, $rate->id))->toBeNull()
        ->and(MakerAgreement::saleReceipt($this->maker->id, $rate->id + 1))->toBeNull();

    $item = new \App\Models\Marketplace\Listing(['maker_id' => $this->maker->id, 'status' => 'approved', 'price_cents' => 2000]);
    $item->setRelation('maker', $this->maker);
    $quote = fn ($bps, $promo = 0) => \App\Services\Marketplace\MakerSale::quote($item, $rate, ['maker_sale_bps' => $bps, 'promotion_bps' => $promo]);
    foreach ([0, -1, 1001, '1000', 10000] as $invalid) {
        expect($quote($invalid))->toBeNull();
    }
    expect($quote(1000, 200))->toBeNull();
    $discounted = $quote(1000);
    $line = $discounted + $this->rates->checkoutAmounts($item, $rate) + ['quantity' => 1, 'maker_id' => $this->maker->id, 'listing_id' => 1];
    $result = $this->rates->allocateOrderFees([$line])[0];
    expect($result['price_cents'])->toBe(1800)->and($result['fees']['marketplace_cents'])->toBe(180)
        ->and($result['fees']['processing_cents'])->toBe(79)->and($result['maker_total_cents'])->toBe(1541);
    $second = ['maker_id' => $this->maker->id + 1, 'listing_id' => 2, 'price_cents' => 1500, 'quantity' => 1, 'retail_benefit' => false, 'rate_id' => $rate->id];
    $bag = $this->rates->allocateOrderFees([$line, $second]);
    expect(array_sum(array_column(array_column($bag, 'fees'), 'order_share_cents')))->toBe(25)
        ->and(array_sum(array_column($bag, 'maker_total_cents')))->toBe(2846);
    $item->price_cents = 1999;
    expect($quote(1000)['maker_sale']['discount_unit_cents'])->toBe(199);
    $item->price_cents = 50;
    expect($quote(1000))->toBeNull();
    $item->price_cents = 2000;
    $rate->kind = 'fixed';
    expect($quote(1000))->toBeNull();
    $rate->kind = MarketplaceRates::STANDARD;
    config(['marketplace.checkout_provider' => 'shopify']);
    expect($quote(1000))->toBeNull();
});
