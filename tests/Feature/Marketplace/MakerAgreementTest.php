<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerAgreement;
use App\Services\Marketplace\MarketplaceCancellationTerms;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\SellerLaunch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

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
        ->assertDontSee('Set up Shop Pay');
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
    $this->get($launch)->assertOk()->assertSee('Set up Shop Pay')->assertDontSee('Set up payouts');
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
