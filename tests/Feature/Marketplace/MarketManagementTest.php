<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\StoreLink;
use App\Models\Marketplace\VendorAccount;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceMarkets;
use App\Services\Marketplace\MarketplaceRates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.checkout_enabled' => false, 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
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
    }Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
});
function marketAdminFixture(): array
{
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $identity = Identity::create(['email' => 'maker@market.example.test', 'active' => true]);
    $maker = Maker::create(['name' => 'Fieldwork test maker', 'slug' => 'fieldwork-test-maker', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Local handmade goods', 'private_details' => ['phone' => '555-0100', 'legal_business_name' => 'Private Supplier LLC']]);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'role' => 'owner', 'active' => true]);
    $rate = app(MarketplaceRates::class)->global();
    RateAcceptance::create(['maker_id' => $maker->id, 'identity_id' => $identity->id, 'rate_id' => $rate->id]);
    $listing = Listing::create(['maker_id' => $maker->id, 'slug' => 'test-market-mug', 'title' => 'Test market mug', 'category' => 'Ceramics', 'description' => 'A useful mug', 'images' => ['https://example.test/photo.jpg'], 'price_cents' => 5000, 'shipping' => true, 'status' => 'approved']);

    return compact('tenant', 'owner', 'identity', 'maker', 'listing', 'rate');
}
function marketTestSale(array $f, bool $testMode = false): Order
{
    $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe', 'group_key' => 'shipping', 'status' => 'paid', 'snapshot' => ['lines' => [['listing_id' => $f['listing']->id, 'maker_id' => $f['maker']->id]]], 'expires_at' => now()->addHour()]);
    $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(20), 'number' => 'MM-REPORT', 'customer' => ['email' => 'buyer@market.example.test', 'shipping_address' => ['name' => 'Example buyer']], 'email_hash' => hash('sha256', 'buyer@market.example.test'), 'group_key' => 'shipping', 'merchandise_cents' => 10000, 'discount_cents' => 1000, 'shipping_cents' => 600, 'tax_cents' => 0, 'total_cents' => 9600, 'test_mode' => $testMode]);
    OrderLine::create(['order_id' => $order->id, 'maker_id' => $f['maker']->id, 'listing_id' => $f['listing']->id, 'provider_line_gid' => 'li_'.Str::random(12), 'title' => $f['listing']->title, 'quantity' => 2, 'unit_price_cents' => 5000, 'maker_unit_cents' => 4250, 'rate_id' => $f['rate']->id, 'discount_cents' => 1000]);

    return $order;
}

test('maker applications stay reachable through the full oldest-first review queue', function (): void {
    $f = marketAdminFixture();
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $review = $base.'?tab=makers&review=1';
    $applicants = Maker::insert(array_map(fn ($n) => ['name' => "Applicant $n", 'slug' => "applicant-$n", 'status' => 'pending', 'city' => 'Easley', 'story' => 'Handmade goods'], range(1, 22)));
    expect($applicants)->toBeTrue();
    Maker::insert(array_map(fn ($n) => ['name' => "Listed maker $n", 'slug' => "listed-$n", 'status' => 'approved', 'city' => 'Easley', 'story' => 'Handmade goods'], range(1, 105)));
    $this->actingAs($f['owner'])->get($base)->assertOk()->assertViewHas('pendingMakerCount', 22)->assertSee('?tab=makers&review=1');
    $this->get($review)->assertOk()->assertViewHas('makers', fn ($makers) => $makers->total() === 22
        && $makers->first()->slug === 'applicant-1' && $makers->last()->slug === 'applicant-20')
        ->assertSeeText('Maker applications')->assertDontSeeText('Maker Plus invitation requests');
    $second = $this->get($review.'&maker_page=2')->assertOk()->assertSeeText('Applicant 21')->assertSeeText('Applicant 22');
    $last = Maker::where('slug', 'applicant-22')->sole();
    $href = $base.'/makers/'.$last->id.'?review=1&maker_page=2';
    $second->assertSee($href);
    $this->get($href)->assertOk()->assertSee('/marketplace/operations?tab=makers&review=1&maker_page=2');
    $this->postJson($base.'/makers/'.$last->id, ['status' => 'approved'])->assertUnprocessable();
    $this->get($review.'&maker_page=9')->assertRedirect($review.'&maker_page=2');
});

test('page approval notifies only active shop owners and leaves commerce subject to its own checks', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $maker->update(['status' => 'pending']);
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $review = $base.'?tab=makers&review=1';
    $decision = $base.'/makers/'.$maker->id;
    $site = 'https://marketsandmakers.test';
    $inbox = $site.'/account/notifications';
    $applicant = $f['identity'];
    $other = Identity::create(['email' => 'unrelated@example.test', 'active' => true]);
    $former = Identity::create(['email' => 'former@example.test', 'active' => true]);
    $maker->memberships()->create(['identity_id' => $former->id, 'role' => 'owner', 'active' => false]);

    $fixture = function ($page, string $name) {
        if (getenv('BASKET_APPLICATION_REVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-console');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/maker-review-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('BASKET_APPLICATION_REVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->get($site.'/makers/'.$maker->slug)->assertNotFound();
    $this->actingAs(User::factory()->create())->post($decision, ['status' => 'approved'])->assertForbidden();
    $this->actingAs($f['owner']);
    $fixture($this->get($review)->assertOk()->assertSeeText('Approve maker page'), 'pending');
    $settings = app(\App\Services\Marketplace\MarketplaceAccess::class)->settings();
    $before = $settings->getAttributes();
    foreach ([1, 2] as $_) {
        $this->from($review)->post($decision, ['status' => 'approved'])->assertRedirect($review)->assertSessionHas('status', 'Maker page published.');
    }
    expect($settings->fresh()->getAttributes())->toBe($before);
    $fixture($this->get($review)->assertOk()->assertSeeText('No applications awaiting review.'), 'empty');
    $this->get($site.'/makers/'.$maker->slug)->assertOk();

    $notice = DB::table('marketplace_customer_notifications')->where('kind', 'maker_page_approved')->sole();
    expect((int) $notice->identity_id)->toBe($applicant->id)->and((int) $notice->maker_id)->toBe($maker->id);
    $this->withSession(['marketplace_identity' => $other->id])->get($inbox)->assertOk()->assertDontSeeText('Fieldwork test maker is live.');
    $fixture($this->withSession(['marketplace_identity' => $applicant->id])->get($inbox)->assertOk()
        ->assertSeeText('Fieldwork test maker is live.')->assertSee($site.'/maker/'.$maker->id.'/launch'), 'notice');
    $fixture($this->get($site.'/maker/'.$maker->id.'/launch')->assertOk()->assertSeeText('Shop setup'), 'setup');
    $this->post($decision, ['status' => 'suspended'])->assertRedirect();
    $this->get($inbox)->assertOk()->assertDontSeeText('Fieldwork test maker is live.');
    $this->post($decision, ['status' => 'approved'])->assertRedirect();
    $maker->memberships()->where('identity_id', $applicant->id)->update(['active' => false]);
    $this->get($inbox)->assertOk()->assertDontSeeText('Fieldwork test maker is live.');
});

test('a blocked product approval returns the operator to that product with the required action', function (): void {
    $f = marketAdminFixture();
    $listing = $f['listing'];
    $listing->update(['status' => 'pending']);
    $acceptance = RateAcceptance::sole();
    $acceptance->delete();
    $base = 'https://app.theeverbranch.test/marketplace/operations';
    $queue = $base.'?tab=listings&detail=product-'.$listing->id;
    $decision = $base.'/listings/'.$listing->id;
    $reason = 'The maker must accept the current rate agreement first.';

    $this->actingAs($f['owner'])->from($queue)->post($decision, ['action' => 'approve'])
        ->assertRedirect($queue)->assertSessionHasErrors(['approval' => $reason], null, 'listingReview');
    $page = $this->get($queue)->assertOk()->assertSeeText($reason);
    expect($page->getContent())->toMatch('/id="product-'.$listing->id.'"\s+open/');
    expect($listing->fresh()->status)->toBe('pending')->and($listing->fresh()->published_revision)->toBeNull();
    $this->postJson($decision, ['action' => 'approve'])->assertUnprocessable()->assertJsonPath('message', $reason);

    RateAcceptance::create(['maker_id' => $f['maker']->id, 'identity_id' => $f['identity']->id, 'rate_id' => $f['rate']->id]);
    $this->from($queue)->post($decision, ['action' => 'approve'])->assertRedirect($queue)->assertSessionHas('status', 'Listing updated.');
    expect($listing->fresh()->status)->toBe('approved')->and($listing->fresh()->published_revision)->toBe($listing->fresh()->revision);
});

test('a private Market Passport counts real collections once and shares only opted-in milestones', function (): void {
    $f = marketAdminFixture();
    // The maker's own pickup must never earn a stamp.
    $member = Identity::create(['email' => 'buyer@market.example.test', 'active' => true]);
    $account = 'https://marketsandmakers.test/account';
    $social = 'https://marketsandmakers.test/community/network';
    $profile = $social.'/profiles/person/'.$member->id;
    $prefs = ['public_name' => 'Local collector', 'discoverable' => 1];
    $this->withSession(['marketplace_identity' => $member->id])->post($social.'/preferences', $prefs)->assertRedirect();
    $sale = marketTestSale($f)->refresh();
    $sale->update(['identity_id' => $member->id, 'group_key' => 'pickup:1', 'shipping_allocated_at' => now()]);
    $this->get($account)->assertOk()->assertSeeText('Market Passport')->assertSeeText('0 verified pickups');
    $sale->lines()->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $copy = $sale->lines()->first()->replicate();
    $copy->provider_line_gid = 'second-line';
    $copy->save();
    $favorites = app(\App\Services\Marketplace\CustomerFavorites::class);
    $favorites->changeMaker($member, $f['maker'], 'add', null);
    $favorites->setPreference($member, $f['listing'], 'saved', true);
    $this->get($account)->assertSeeText('1 verified pickup')->assertSeeText('Maker fan')->assertSeeText('1 saved find');
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk()->assertDontSee('passport-stamps');
    $this->withSession(['marketplace_identity' => $member->id])->post($social.'/preferences', [...$prefs, 'share_passport' => 1])->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk()->assertSee('passport-stamps')
        ->assertSeeText('Market regular')->assertDontSeeText('Favorite makers')->assertDontSeeText('Next stamp')
        ->assertDontSee($member->email)->assertDontSee($sale->number);
    $favorites->share($member, true);
    $this->get($profile)->assertSeeText('Favorite makers')->assertSeeText($f['maker']->name);
    $favorites->share($member, false);
    $this->get($profile)->assertDontSeeText('Favorite makers');
    foreach (['test_mode' => true, 'review_required' => true, 'status' => 'cancelled', 'group_key' => 'shipping', 'identity_id' => null] as $field => $value) {
        $original = $sale->{$field};
        $sale->update([$field => $value]);
        $this->get($profile)->assertOk()->assertDontSeeText('Market regular');
        $sale->update([$field => $original]);
    }
    $sale->lines()->update(['refunded_quantity' => 2]);
    $this->get($profile)->assertOk()->assertDontSeeText('Market regular');
    $this->withSession(['marketplace_identity' => $member->id])->post($social.'/preferences', $prefs)->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertDontSee('passport-stamps');
});

test('maker stats use only owned reconciled merchandise and compare local reporting dates', function (): void {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-04 15:00:00', 'UTC'));
    $f = marketAdminFixture();
    $other = Maker::create(['name' => 'Another maker', 'slug' => 'another-maker', 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Another workshop']);
    $makeTag = function (Maker $maker, int $plays, int $clicks) {
        $video = \App\Models\Marketplace\MakerVideo::create(['maker_id' => $maker->id, 'title' => 'Studio film', 'format' => 'short', 'source_path' => 'test/film', 'source_type' => 'video/mp4', 'views' => $plays]);

        return $video->tags()->create(['label' => 'Test mug', 'product_key' => 'test-mug', 'clicks' => $clicks]);
    };
    $tag = $makeTag($f['maker'], 21, 6);
    $makeTag($other, 200, 100);

    $order = marketTestSale($f);
    $order->update(['created_at' => '2026-10-29 04:00:00']);
    $line = $order->lines()->firstOrFail();
    $line->update(['unit_price_cents' => 1235, 'quantity' => 3, 'refunded_quantity' => 1, 'discount_cents' => 200, 'video_tag_id' => $tag->id]);
    $secondLine = $line->replicate();
    $secondLine->fill(['provider_line_gid' => 'another-owned-item', 'quantity' => 1, 'refunded_quantity' => 0, 'unit_price_cents' => 299, 'discount_cents' => 0])->save();
    $otherLine = $line->replicate();
    $otherLine->fill(['provider_line_gid' => 'other-maker-item', 'maker_id' => $other->id, 'unit_price_cents' => 90000])->save();

    $returned = marketTestSale($f);
    $returned->lines()->update(['refunded_quantity' => 2, 'video_tag_id' => $tag->id]);
    marketTestSale($f)->update(['created_at' => '2026-10-29 03:59:59']);
    marketTestSale($f)->update(['review_required' => true]);
    marketTestSale($f, true);
    marketTestSale($f)->update(['created_at' => '2026-11-05 14:00:00']);

    $url = 'https://marketsandmakers.test/maker/'.$f['maker']->id.'/stats';
    $this->get($url)->assertForbidden();
    $response = $this->withSession(['marketplace_identity' => $f['identity']->id])->get($url.'?days=7')
        ->assertOk()->assertSeeText('Maker stats')->assertSeeText('Product-tag clicks · lifetime')
        ->assertSeeText('Unavailable')->assertSeeText('$26.36')->assertDontSee('buyer@market.example.test');
    $report = $response->viewData('report');
    expect($report['current'])->toBe([
        'orders' => 2, 'units' => 6, 'refunded_units' => 3, 'gross_cents' => 14004, 'discount_cents' => 1200,
        'refund_cents' => 10168, 'net_cents' => 2636, 'video_orders' => 1, 'video_sales_cents' => 2636,
    ])->and($report['previous']['net_cents'])->toBe(9000)
        ->and($report['trend'])->toHaveCount(7)->and($report['trend']['2026-10-29']['net_cents'])->toBe(2636)
        ->and($report['video_plays'])->toBe(21)->and($report['video_clicks'])->toBe(6);
    $this->get($url)->assertOk()->assertViewHas('days', 30);
    $ninety = $this->get($url.'?days=90')->assertOk();
    expect($ninety->viewData('report')['trend'])->toHaveCount(13);
    $this->getJson($url.'?days=400')->assertUnprocessable();
    $this->get('https://marketsandmakers.test/maker/'.$other->id.'/stats')->assertForbidden();
    Membership::where('maker_id', $f['maker']->id)->update(['active' => false]);
    $this->get($url)->assertForbidden();
    Http::assertNothingSent();
});

test('merchant management offers sales customers discounts maker drill downs markets pickups and connections', function (): void {
    $f = marketAdminFixture();
    marketTestSale($f);
    marketTestSale($f, true);
    $this->actingAs($f['owner']);
    foreach (['overview', 'customers', 'discounts', 'markets', 'pickups', 'connections'] as $tab) {
        $this->get('https://app.theeverbranch.test/marketplace/operations?tab='.$tab)->assertOk();
    }
    $this->get('https://app.theeverbranch.test/marketplace/operations?tab=customers')->assertSee('buyer@market.example.test')->assertSee('$96.00');
    $this->get('https://app.theeverbranch.test/marketplace/operations/makers/'.$f['maker']->id)->assertOk()->assertSee('Private Supplier LLC')->assertSee('555-0100')->assertSee('$100.00')->assertSee('buyer@market.example.test');
    $this->get('https://marketsandmakers.test/makers/'.$f['maker']->slug)->assertOk()->assertDontSee('Private Supplier LLC')->assertDontSee('555-0100');
    $outsider = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($outsider)->get('https://app.theeverbranch.test/marketplace/operations/makers/'.$f['maker']->id)->assertForbidden();
});
test('active studio and event pickup use the same US address rules before publication', function (): void {
    config(['marketplace.checkout_provider' => 'everbranch']);
    $f = marketAdminFixture();
    $this->actingAs($f['owner']);
    $hq = 'https://app.theeverbranch.test/marketplace/operations';
    $place = ['name' => 'Local pickup', 'address' => '100 Example Street', 'instructions' => 'Ask at the desk.'];
    $tax = ['line1' => $place['address'], 'line2' => 'Suite 8', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29642', 'country' => 'US'];
    $this->postJson($hq.'/pickup', $place + ['active' => 'on'])->assertUnprocessable()->assertJsonValidationErrors('tax_address');
    $invalid = $place + ['tax_address' => [...$tax, 'state' => 'ZZ']];
    $this->postJson($hq.'/pickup', $invalid + ['active' => true])->assertUnprocessable()->assertJsonValidationErrors('tax_address.state');
    $this->postJson($hq.'/markets', $invalid + [
        'kind' => 'market', 'status' => 'published', 'offer_pickup' => '1', 'timezone' => 'America/New_York',
        'starts_at' => now()->addWeek()->format('Y-m-d').'T09:00', 'ends_at' => now()->addWeek()->format('Y-m-d').'T13:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('tax_address.state');
    expect(PickupLocation::count())->toBe(0)->and(Market::count())->toBe(0);
    $this->post($hq.'/pickup', $place)->assertRedirect()->assertSessionHasNoErrors();
    expect(PickupLocation::sole()->active)->toBeFalse();
    $this->post($hq.'/pickup', $place + ['active' => 'on', 'tax_address' => $tax])->assertRedirect()->assertSessionHasNoErrors();
    $saved = PickupLocation::where('active', true)->sole();
    expect($saved->hasValidTaxAddress())->toBeTrue()->and($saved->tax_address['line2'])->toBe('Suite 8');
});

test('market participation controls maker pickup eligibility and publication exposes only approved makers', function (): void {
    $f = marketAdminFixture();
    $this->actingAs($f['owner'])->post('https://app.theeverbranch.test/marketplace/operations/markets', ['name' => 'Saturday Gathering', 'kind' => 'market', 'status' => 'published', 'description' => 'Local goods and makers', 'address' => 'Example market address', 'timezone' => 'America/New_York', 'starts_at' => now()->addWeek()->format('Y-m-d').'T09:00', 'ends_at' => now()->addWeek()->format('Y-m-d').'T13:00', 'offer_pickup' => '1', 'tax_address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US'], 'pickup_instructions' => 'Find the collection tent'])->assertRedirect();
    $market = Market::firstOrFail();
    $pickup = PickupLocation::findOrFail($market->pickup_location_id);
    expect(app(MarketplaceMarkets::class)->pickupAvailable($f['maker'], $pickup->id))->toBeFalse();
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/markets', ['market_id' => $market->id, 'action' => 'apply'])->assertRedirect();
    expect(fn () => app(MarketplaceCatalog::class)->save($f['maker'], ['title' => 'Pickup mug', 'shipping' => false, 'pickup_location_ids' => [$pickup->id]], $f['listing']))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->post('https://app.theeverbranch.test/marketplace/operations/markets/'.$market->id.'/makers', ['maker_id' => $f['maker']->id, 'status' => 'approved', 'booth' => 'A4'])->assertRedirect();
    expect(app(MarketplaceMarkets::class)->pickupAvailable($f['maker'], $pickup->id))->toBeTrue();
    $this->get('https://marketsandmakers.test/markets')->assertOk()->assertSee('Saturday Gathering')->assertSee($f['maker']->name);
    $market->update(['pickup_cutoff_at' => now()->subMinute()]);
    expect(app(MarketplaceMarkets::class)->pickupAvailable($f['maker'], $pickup->id))->toBeFalse();
});
test('market feed contains organizer posts while the calendar keeps manually published dates visible', function (): void {
    $f = marketAdminFixture();
    $feed = 'https://marketsandmakers.test/market-feed';
    $calendar = 'https://marketsandmakers.test/markets';
    $this->get($feed)->assertOk()->assertSeeText('No market posts here yet')->assertSee(route('marketplace.public.markets'));

    $market = fn (string $name, string $status, int $weeks) => Market::create([
        'name' => $name, 'slug' => Str::slug($name), 'status' => $status, 'address' => '17 Field Road',
        'starts_at' => now()->addWeeks($weeks), 'ends_at' => now()->addWeeks($weeks)->addHours(4),
        'created_by' => $f['owner']->id,
    ]);
    $firstDate = $market('Autumn Craft Fair', 'published', 1);
    $latestListing = $market('Winter Clay Market', 'published', 2);
    $draft = $market('Private draft market', 'draft', 1);
    $market('Cancelled craft fair', 'cancelled', 1);

    $this->get($calendar)->assertOk()->assertViewIs('marketplace.markets')
        ->assertSeeTextInOrder(['Autumn Craft Fair', 'Winter Clay Market'])->assertDontSeeText('Private draft market');
    $this->get($calendar.'?market='.$latestListing->id)->assertOk()->assertSeeText('Winter Clay Market')->assertDontSeeText('Autumn Craft Fair');
    $this->get($calendar.'?market='.$draft->id)->assertOk()->assertDontSeeText('Private draft market');
    $this->get($feed)->assertOk()->assertDontSeeText('Autumn Craft Fair')->assertDontSeeText('Winter Clay Market');

    CommunityEntry::create(['identity_id' => $f['identity']->id, 'request_key' => (string) Str::uuid(),
        'actor_kind' => 'market', 'market_id' => $firstDate->id, 'public_name' => $firstDate->name,
        'body' => 'Meet the autumn growers', 'status' => 'published', 'published_at' => now()]);
    $this->get($feed)->assertOk()->assertSeeText('Meet the autumn growers')
        ->assertSee(route('marketplace.public.markets.show', $firstDate->slug))->assertDontSeeText('Winter Clay Market');
    $firstDate->update(['status' => 'draft']);
    $this->get($feed)->assertOk()->assertDontSeeText('Meet the autumn growers');
});
test('makers can share storefronts and private business information without granting ecommerce or other maker access', function (): void {
    $f = marketAdminFixture();
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/store-links', ['platform' => 'wix', 'url' => 'https://example.test/my-store', 'label' => 'My existing store'])->assertRedirect();
    expect(StoreLink::first()->status)->toBe('shared');
    $this->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=storefronts')->assertSee('value="squarespace"', false);
    $this->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/store-links', ['platform' => 'squarespace', 'url' => 'https://prints.example.test'])->assertRedirect();
    $this->assertDatabaseHas('marketplace_store_links', ['maker_id' => $f['maker']->id, 'platform' => 'squarespace', 'url' => 'https://prints.example.test']);

    $other = Maker::create(['name' => 'Other maker', 'slug' => 'other-maker', 'city' => 'Greer', 'status' => 'approved', 'story' => 'Other maker test goods']);
    $this->post('https://marketsandmakers.test/maker/'.$other->id.'/details', ['phone' => 'stolen'])->assertForbidden();
    $this->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/details', ['contact_name' => 'Private Contact', 'phone' => '555-0102'])->assertRedirect();
    expect($f['maker']->fresh()->private_details['contact_name'])->toBe('Private Contact')->and(DB::table('marketplace_makers')->where('id', $f['maker']->id)->value('private_details'))->not->toContain('Private Contact');
    $this->actingAs($f['owner'])->get('https://app.theeverbranch.test/marketplace/operations?tab=connections')->assertOk()->assertSee('My existing store')->assertSee('No catalog sync');
});

test('merchant daily reports use South Carolina dates across UTC midnight', function (): void {
    $f = marketAdminFixture();
    $yesterday = marketTestSale($f);
    $today = marketTestSale($f);
    $yesterday->forceFill(['created_at' => '2026-10-20 02:00:00'])->save();
    $today->forceFill(['created_at' => '2026-10-21 02:00:00'])->save();
    $report = app(\App\Services\Marketplace\MarketplaceReporting::class)->overview(\Illuminate\Http\Request::create('/?from=2026-10-20&to=2026-10-20'));
    expect($report['salesOrders']->modelKeys())->toBe([$today->id])->and($report['metrics']['orders'])->toBe(1)->and($report['from']->toDateString())->toBe('2026-10-20')->and($report['to']->toDateString())->toBe('2026-10-20');
});

test('maker withdrawal immediately holds uncollected pickup orders for owner review', function (): void {
    $f = marketAdminFixture();
    $pickup = PickupLocation::create(['name' => 'Departure market', 'address' => 'Example market address', 'instructions' => 'Collection tent', 'shopify_location_gid' => 'eb:departure', 'active' => true]);
    $market = Market::create(['name' => 'Departure market', 'slug' => 'departure-market', 'kind' => 'market', 'status' => 'published', 'address' => 'Example market address', 'timezone' => 'America/New_York', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'pickup_location_id' => $pickup->id, 'created_by' => $f['owner']->id]);
    DB::table('marketplace_market_makers')->insert(['market_id' => $market->id, 'maker_id' => $f['maker']->id, 'status' => 'approved']);
    $order = marketTestSale($f);
    $order->update(['group_key' => 'pickup:'.$pickup->id]);
    $order->checkout->update(['group_key' => $order->group_key]);
    $this->withSession(['marketplace_identity' => $f['identity']->id])->post('https://marketsandmakers.test/maker/'.$f['maker']->id.'/markets', ['market_id' => $market->id, 'action' => 'withdraw'])->assertRedirect();
    expect($order->fresh()->review_required)->toBeTrue()->and(app(MarketplaceMarkets::class)->pickupAvailable($f['maker'], $pickup->id))->toBeFalse();
    $this->actingAs($f['owner'])->get('https://app.theeverbranch.test/marketplace/operations?tab=pickups')->assertOk()->assertSee('A maker withdrew');
});

test('all operator destinations preserve filters and the maker console remains separate from staff membership', function (): void {
    $f = marketAdminFixture();
    marketTestSale($f);
    foreach (array_keys(array_merge(...array_values(\App\Services\Marketplace\MarketplaceManagementPresentation::groups()))) as $tab) {
        $this->actingAs($f['owner'])->get('https://app.theeverbranch.test/marketplace/operations?tab='.$tab.'&from=2026-10-01&to=2026-10-31')->assertOk()->assertSee('mm-sidebar', false)->assertSee('from=2026-10-01', false);
    }
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id)->assertOk()->assertSeeText('Your products')->assertDontSeeText('Account & security');
    $this->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=more')->assertOk()->assertSeeText('No Everbranch subscription required');
    $this->assertDatabaseCount('tenant_user', 1);
    Http::assertNothingSent();
});

test('the maker finance screen separates sandbox statements from live deposits and unassigned earnings', function () {
    $f = marketAdminFixture();
    $makerId = $f['maker']->id;
    $screen = 'https://marketsandmakers.test/maker/'.$makerId.'?tab=earnings';
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    foreach ([false, true] as $sandbox) {
        $sale = marketTestSale($f, $sandbox);
        $statement = Statement::create([
            'uuid' => (string) Str::uuid(), 'maker_id' => $makerId, 'status' => $sandbox ? 'transferred' : 'paid',
            'amount_cents' => $sandbox ? 8500 : 5100, 'bank_reference' => $sandbox ? 'tr_test' : 'Bank-deposit-example',
        ]);
        $line = ['order_line_id' => $sale->lines()->firstOrFail()->id, 'maker_id' => $makerId, 'eligible_at' => now()];
        LedgerEntry::create($line + ['statement_id' => $statement->id, 'source_key' => 'sale-'.$sale->id,
            'kind' => 'merchandise', 'amount_cents' => $statement->amount_cents]);
        LedgerEntry::create($line + ['source_key' => 'shipping-'.$sale->id,
            'kind' => 'shipping', 'amount_cents' => $sandbox ? 1200 : 600]);
    }
    Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $makerId, 'status' => 'released', 'amount_cents' => 1299]);
    $this->get($screen)->assertOk()->assertSeeText('Bank-deposit-example')->assertSeeText('$6.00')->assertDontSeeText('$12.99')
        ->assertDontSeeText('On the way')->assertDontSeeText('$12.00');

    TenantPaymentAccount::create([
        'tenant_id' => $f['tenant']->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_mmsandbox',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'metadata' => ['routing_mode' => 'direct'],
    ]);
    config(['marketplace.stripe_platform.enabled' => true, 'marketplace.stripe_platform.live' => false,
        'marketplace.stripe_platform.account_id' => 'acct_mmsandbox', 'marketplace.stripe_platform.secret' => 'sk_test_mmsandbox',
        'marketplace.stripe_platform.webhook_secret' => 'whsec_mmtest',
        'marketplace.stripe_platform.automatic_payouts' => true, 'services.stripe.secret' => 'sk_test_platform']);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->get($screen)->assertOk()->assertSeeText('Sandbox')->assertSeeText('On the way')
        ->assertSeeText('Product earnings')->assertSeeText('$12.00')->assertDontSeeText('$6.00')
        ->assertDontSeeText('Bank-deposit-example')->assertDontSee('tr_test');
    $detail = $this->get("https://marketsandmakers.test/maker/$makerId/payouts/statements/$statement->uuid")
        ->assertOk()->assertSeeText('Bank deposit pending')->assertSeeText('Test market mug')
        ->assertSeeText('Download CSV')->assertSeeText('$85.00')->assertDontSeeText('$12.00')->assertDontSee('tr_test');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-console');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory.'/maker-finance-setup.html', $page->getContent());
        file_put_contents($directory.'/maker-finance-statement.html', $detail->getContent());
    }
});

test('export maker dashboard and private application browser fixtures', function (): void {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Synthetic rendered fixtures are opt-in for isolated browser checks.');
    }
    $this->withVite();
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets',
        'marketplace.applications' => true, 'marketplace_watch.measure' => true]);
    $directory = storage_path('framework/testing/marketplace-console');
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }
    $f = marketAdminFixture();
    $id = $f['maker']->id;
    $this->withSession(['marketplace_identity' => $f['identity']->id, 'marketplace_authenticated_at' => now()->timestamp]);
    \Tests\Support\MarketplaceDirectory::seed($id);
    DB::table('maker_plus_trials')->insert(['maker_id' => $id, 'started_at' => now(), 'ends_at' => now()->addDays(5)]);
    $today = now(config('marketplace.timezone'));
    DB::table('marketplace_shop_views')->insert(['maker_id' => $id, 'source' => 'direct', 'day' => $today->toDateString(), 'views' => 12]);
    $home = 'https://marketsandmakers.test/maker/'.$id;
    $drafts = $home.'/my-applications';
    $this->post($drafts, ['name' => 'Autumn market', 'url' => 'https://organizer.example.test/apply'])->assertRedirect();
    $draft = \App\Models\Marketplace\MarketDraft::where('maker_id', $id)->sole();
    $report = route('marketplace.public.maker.activity', ['id' => $id, 'from' => $today->copy()->subDays(29)->toDateString(), 'to' => $today->toDateString()]);
    file_put_contents($directory.'/maker-activity.json', $this->getJson($report)->assertOk()->assertJsonCount(60, 'days')->getContent());
    file_put_contents($directory.'/maker-home-dashboard.html', $this->get($home)->assertOk()->assertSee('data-shop-activity', false)->getContent());
    file_put_contents($directory.'/maker-private-draft.html', $this->get($drafts.'/'.$draft->id)->assertOk()->assertSee('data-answers', false)->getContent());
    $this->travelTo(now()->setDate(2027, 1, 1)->setTime(16, 0));
    DB::table('maker_plus_trials')->where('maker_id', $id)->update(['started_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
    file_put_contents($directory.'/maker-event-directory.html', $this->get($home.'/event-directory')->assertOk()->getContent());
    DB::table('maker_plus_trials')->where('maker_id', $id)->update(['ends_at' => now()->subMinute()]);
    file_put_contents($directory.'/maker-locked.html', $this->get($home)->assertOk()->getContent());
});

test('export the Markets and Makers guest film with early access for browser checks', function (): void {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Synthetic rendered fixtures are opt-in for isolated browser checks.');
    }
    $this->withVite();
    marketAdminFixture();
    $this->travelTo(now()->parse('2026-12-23 15:00:00 UTC'));
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    $home = $this->get('https://marketsandmakers.test/')->assertOk()
        ->assertSee('mm-film-home')->assertSee('data-opening-trigger')->assertSee('mb-film-dot');
    file_put_contents($directory.'/film-home.html', $home->getContent());
});

test('community stream keeps discussion and follow controls attached to a playable edition', function (): void {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true, 'marketplace.customer_posts' => true, 'marketplace.story_autoplay' => true]);
    $export = getenv('MARKETPLACE_CONSOLE_FIXTURES') === '1';
    if ($export) {
        $this->withVite();
    }
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $f['listing']->forceFill(['title' => 'Speckled stoneware mug', 'images' => ['/images/marketplace/categories/ceramics.jpg'],
        'stock_quantity' => 4, 'created_at' => now()->subHour()])->save();
    $maker->update(['name' => 'River Clay Studio', 'image_url' => '/images/marketplace/categories/ceramics.jpg', 'approved_at' => now()->subYear()]);
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $maker->id]);
    $reader = Identity::create(['email' => 'shopper@market.example.test', 'active' => true]);
    $entry = fn (array $data) => \App\Models\Marketplace\CommunityEntry::create($data + [
        'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer', 'identity_id' => $reader->id,
        'public_name' => 'Rowan', 'status' => 'published', 'published_at' => now()->subMinutes(2),
    ]);
    $story = $entry(['actor_kind' => 'maker', 'identity_id' => $f['identity']->id, 'maker_id' => $maker->id,
        'public_name' => $maker->name, 'body' => 'The first blue mugs came out of the kiln today. See you on Saturday!']);
    $neighbor = Identity::create(['email' => 'neighbor@market.example.test', 'active' => true]);
    Market::create(['name' => 'Travelers Rest Farmers Market', 'slug' => 'upcoming-tr', 'status' => 'published',
        'address' => 'Trailblazer Park', 'timezone' => 'America/New_York', 'starts_at' => now('America/New_York')->next('Saturday')->setTime(9, 0)->utc(),
        'ends_at' => now('America/New_York')->next('Saturday')->setTime(12, 0)->utc(), 'created_by' => $f['owner']->id,
        'image_url' => '/images/marketplace/welcome/market.webp']);
    $question = $entry(['parent_id' => $story->id, 'identity_id' => $neighbor->id, 'body' => 'Can I pick one up at the market?']);
    \Illuminate\Support\Facades\Storage::set('marketplace_video', \Illuminate\Support\Facades\Storage::fake('community_stream'));
    \Illuminate\Support\Facades\Storage::disk('marketplace_video')->put('demo.mp4', 'fixture');
    $film = MakerVideo::create(['maker_id' => $maker->id, 'format' => 'short', 'title' => 'Throwing a breakfast bowl on the wheel',
        'source_type' => 'video/mp4', 'source_path' => 'raw.mp4', 'render_path' => 'demo.mp4', 'status' => 'approved',
        'captions' => 'WEBVTT', 'duration' => 38, 'publish_at' => now()->subMinute(), 'revision' => 2, 'views' => 125]);
    $note = $entry(['video_id' => $film->id, 'video_revision' => 2, 'identity_id' => $neighbor->id, 'body' => 'Will you make one in green?']);
    foreach ([$question, $note] as $comment) {
        DB::table('marketplace_community_likes')->insert(['entry_id' => $comment->id, 'identity_id' => $reader->id]);
    }
    $base = 'https://marketsandmakers.test';
    $guest = $this->get($base.'/stories')->assertOk()->assertSee('data-story-playback')->assertSee('data-story-video')
        ->assertSee('story_revision=2')->assertDontSee('story-compose')->assertDontSee('Suggested friends');
    $member = $this->withSession(['marketplace_identity' => $reader->id])->get($base.'/stories')->assertOk()
        ->assertSee('data-story-follow')->assertSee('data-friend-widget')->assertSee('data-story-discussion')->assertSee('Share a post or photo')->assertSee('Travelers Rest Farmers Market')->assertSee('Share something…')
        ->assertSee('Can I pick one up at the market?')->assertDontSee('Post for a shop or market');
    $panel = $this->get($base.'/community/posts/'.$story->id.'?respond='.$question->id, ['X-Story-Discussion' => '1'])->assertOk();
    $video = $this->get($base.'/watch/'.$film->id.'?comments='.$film->id.'&story_revision=2&answer='.$note->id, ['X-Story-Discussion' => '1'])->assertOk();
    $author = $this->withSession(['marketplace_identity' => $f['identity']->id])->get($base.'/stories?compose=personal')
        ->assertOk()->assertSee('Post for a shop or market')->assertSee('Add video');
    if ($export) {
        $dir = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        foreach (compact('guest', 'member', 'author', 'panel') + ['video-panel' => $video] as $role => $page) {
            file_put_contents($dir.'/community-'.$role.'.html', $page->getContent());
        }
    }
    $this->getJson($base.'/stories')->assertOk()->assertSee('data-story-video')->assertSee('data-story-preview');
    $watch = $base.'/watch/'.$film->id;
    $this->get($watch.'/film?story_revision=1')->assertNotFound();
    $this->get($watch.'/captions.vtt?story_revision=1')->assertNotFound();
    $this->get($watch.'/captions.vtt?story_revision=2')->assertOk();
    $this->post($watch.'/play?story_revision=1')->assertNotFound();
    expect((int) $film->fresh()->views)->toBe(125);
    config(['marketplace.story_autoplay' => false]);
    $this->get($base.'/stories')->assertOk()->assertDontSee('data-story-playback')->assertDontSee('data-story-video')->assertSee($watch);
    Http::assertNothingSent();
});

test('export marketplace management browser fixtures', function (): void {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Synthetic rendered fixtures are opt-in for isolated browser checks.');
    }
    $this->withVite();
    config(['services.google.client_id' => 'fixture', 'services.google.client_secret' => 'fixture', 'services.google.redirect' => 'https://app.theeverbranch.test/auth/google/callback',
        'marketplace.studio_meta.id' => 'fixture', 'marketplace.studio_meta.secret' => 'fixture']);
    $directory = storage_path('framework/testing/marketplace-console');
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }
    // Exercise the optional provider handoff here. The onboarding fixtures cover email-first signup.
    config(['marketplace.maker_provider_signup' => true]);
    $f = marketAdminFixture();
    $f['listing']->update(['images' => ['/images/marketplace/studio.jpg'], 'stock_quantity' => 2]);
    foreach ([1, 2, 3] as $week) {
        $event = Market::create(['name' => 'Fixture market '.$week, 'slug' => 'fixture-market-'.$week, 'status' => 'published',
            'address' => '123 Fictional Street', 'starts_at' => now()->addWeeks($week), 'ends_at' => now()->addWeeks($week)->addHour(), 'created_by' => $f['owner']->id]);
        $event->source()->create(['source_key' => 'fixture:week-'.$week, 'source_url' => 'https://organizer.example.test/calendar', 'verified_on' => now()->toDateString(),
            'latitude' => $week === 3 ? 34.96 : 34.95, 'longitude' => -82.44, 'content_hash' => hash('sha256', 'fixture-'.$week)]);
        if ($week === 3) {
            $event->update(['cover_photo' => ['instagram' => ['handle' => 'fixturemarket', 'post' => 'fixtureMedia', 'type' => 'p', 'title' => 'Organizer gallery']]]);
        }
    }
    foreach (['/', '/stories', '/market-feed', '/markets', '/markets/fixture-market-3', '/makers', '/community/network', '/watch', '/watch/live', '/sell', '/seller-fees', '/shop', '/join', '/join/maker', '/join/shopper', '/join/organizer', '/account', '/cart', '/demo/market', '/demo/soap'] as $path) {
        $response = $this->get('https://marketsandmakers.test'.$path)->assertOk();
        $fixture = $path === '/' ? 'shopper' : 'public-'.str_replace('/', '-', ltrim($path, '/'));
        file_put_contents($directory.'/'.$fixture.'.html', $response->getContent());
    }
    file_put_contents($directory.'/maker-invite.html', $this->get('https://marketsandmakers.test/join?role=maker&via=invite')->assertOk()->getContent());
    file_put_contents($directory.'/get-app.html', $this->get('https://marketsandmakers.test/get-app')->assertOk()->getContent());
    file_put_contents($directory.'/organizer-signup.html', $this->get('https://marketsandmakers.test/join?role=market')->assertOk()->getContent());
    file_put_contents($directory.'/community-preview.html', $this->get('https://marketsandmakers.test/?preview=community')->assertOk()->getContent());
    file_put_contents($directory.'/member-feed.html', $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/stories')->assertOk()->getContent());
    $applicant = Identity::create(['email' => 'applicant@fixture.test', 'active' => true]);
    file_put_contents($directory.'/applicant.html', $this->withSession(['marketplace_identity' => $applicant->id])->get('https://marketsandmakers.test/sell')->assertOk()->getContent());
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    file_put_contents($directory.'/member-passport.html', $this->get('https://marketsandmakers.test/account')->assertOk()->getContent());
    $this->app['session']->forget('marketplace_identity');
    $order = marketTestSale($f);
    $ownerKey = Str::random(64);
    $checkout = Checkout::findOrFail($order->checkout_id);
    $snapshot = $checkout->snapshot;
    $snapshot['lines'][0]['cart_key'] = $f['listing']->id.':shipping';
    $snapshot['lines'][0]['quantity'] = 2;
    $checkout->update(['session_hash' => hash('sha256', $ownerKey), 'snapshot' => $snapshot]);
    $receipt = $this->withSession(['marketplace_cart_owner' => $ownerKey])
        ->get('https://marketsandmakers.test/checkout/'.$checkout->uuid)->assertOk()->assertDontSee('market-welcome-template');
    file_put_contents($directory.'/checkout-confirmed.html', $receipt->getContent());
    $order->update(['review_required' => true, 'review_reason' => 'Fictional operator review hold']);
    \App\Models\Marketplace\Statement::create(['uuid' => (string) Str::uuid(), 'maker_id' => $f['maker']->id, 'status' => 'review', 'amount_cents' => 8500]);
    $this->actingAs($f['owner']);
    foreach (array_keys(array_merge(...array_values(\App\Services\Marketplace\MarketplaceManagementPresentation::groups()))) as $tab) {
        $response = $this->get('https://app.theeverbranch.test/marketplace/operations?tab='.$tab)->assertOk();
        file_put_contents($directory.'/operator-'.$tab.'.html', $response->getContent());
    }
    $response = $this->get('https://app.theeverbranch.test/marketplace/operations/makers/'.$f['maker']->id)->assertOk();
    file_put_contents($directory.'/operator-maker.html', $response->getContent());
    $editor = $this->withSession(['status' => 'Earlier import'])->get('https://app.theeverbranch.test/marketplace/operations/venues/travelers-rest-farmers-market/design');
    file_put_contents($directory.'/market-design.html', $editor->assertOk()->assertDontSeeText('Earlier import')->getContent());
    $response = $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id)->assertOk();
    file_put_contents($directory.'/maker.html', $response->getContent());
    foreach (['more', 'products', 'customers', 'markets', 'orders', 'agreements', 'connection', 'business-details', 'storefronts', 'earnings'] as $tab) {
        $page = $this->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab='.$tab)->assertOk();
        file_put_contents($directory.'/maker-'.$tab.'.html', $page->getContent());
    }
    Market::where('slug', 'fixture-market-2')->firstOrFail()->makers()->attach($f['maker']->id, ['status' => 'applied']);
    // Distinct >20-line fixtures exercise the existing authorized paginator.
    for ($i = 0; $i < 20; $i++) {
        $sale = marketTestSale($f);
        OrderLine::where('order_id', $sale->id)->update(['title' => 'Fictional additional item '.$i]);
    }
    foreach ([1, 2] as $page) {
        $response = $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?page='.$page)->assertOk();
        file_put_contents($directory.'/maker-orders-page-'.$page.'.html', $response->getContent());
    }
    foreach ([7, 30] as $days) {
        $response = $this->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'/stats?days='.$days)->assertOk();
        file_put_contents($directory.'/maker-stats-'.$days.'.html', $response->getContent());
    }
    $advertising = $this->get('https://marketsandmakers.test/advertising?maker='.$f['maker']->id)->assertOk();
    file_put_contents($directory.'/maker-advertising.html', $advertising->getContent());
    // The fulfillment and participation forms use real customer-facing markup.
    foreach (['shipped', 'ready', 'collected'] as $action) {
        $sale = marketTestSale($f);
        $sale->update(['group_key' => $action === 'shipped' ? 'shipping' : 'pickup:1']);
        $sale->lines()->update(['fulfillment_status' => $action === 'collected' ? 'ready' : 'unfulfilled']);
    }
    // Listing-only dates cannot accept one-click applications. Check each independent path.
    $organizer = \App\Models\Marketplace\Identity::create(['email' => 'show-host@fixture.test', 'active' => true]);
    $hosted = Market::where('slug', 'fixture-market-1')->firstOrFail();
    \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $hosted->id, 'identity_id' => $organizer->id,
        'status' => 'approved', 'requested_name' => $hosted->name, 'reviewed_by' => $f['owner']->id]);
    \App\Models\Marketplace\MarketCall::create(['market_id' => $hosted->id, 'owner_id' => $organizer->id,
        'mode' => 'hosted', 'revision' => 1, 'details' => ['fee' => '$45 per booth',
            'requirements' => ['price_range' => 'required', 'power' => 'optional'],
            'question' => 'What will you demonstrate?']]);
    Market::where('slug', 'fixture-market-3')->firstOrFail()->makers()->attach($f['maker']->id, ['status' => 'invited']);
    foreach ([9, 19] as $day) {
        $start = now()->setDate(now()->year + 1, 1, $day)->setTime(16, 0);
        Market::create(['name' => 'Riverbank Growers Market', 'slug' => 'fixture-riverbank-'.$day, 'status' => 'published',
            'address' => '109 Sample Street, Easley, SC 29642', 'timezone' => 'America/New_York',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'created_by' => $f['owner']->id]);
    }
    $popup = $this->get(route('marketplace.public.applications.apply', ['marketId' => $hosted->id, 'maker' => $f['maker']->id, 'popup' => 1]));
    file_put_contents($directory.'/maker-popup.html', $popup->assertOk()->assertSee('data-application-popup', false)->assertSee('data-answer-scope', false)->getContent());
    $delivery = $this->get(route('marketplace.public.maker.delivery', $f['maker']->id));
    file_put_contents($directory.'/maker-delivery.html', $delivery->assertOk()->assertSee('name="order_time"', false)->getContent());
    file_put_contents($directory.'/maker-pickup-clock.html', view('marketplace.pickup.deadline', ['until' => now()->addMinutes(3)])->render());
    foreach (['markets', 'orders'] as $tab) {
        $commands = $this->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab='.$tab)->assertOk();
        file_put_contents($directory.'/maker-commands-'.$tab.'.html', $commands->getContent());
    }

    // Exercise a real mix of local listings and catalog items with different title lengths.
    Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville', 'status' => 'approved', 'story' => 'Sample candle shop']);
    file_put_contents($directory.'/member-portfolio.html', $this->get('https://marketsandmakers.test/makers/modern-forestry-nmeiji')->assertOk()->getContent());
    file_put_contents($directory.'/member-products.html', $this->get('https://marketsandmakers.test/makers/modern-forestry-nmeiji?section=products')->assertOk()->getContent());
    $this->app['session']->forget('marketplace_identity');
    file_put_contents($directory.'/guest-catalog.html', $this->get('https://marketsandmakers.test/shop')->assertOk()->getContent());

    // Exercise a long mixed feed without changing any of the other fixtures.
    foreach (range(1, 16) as $number) {
        $listing = $f['listing']->replicate();
        $listing->forceFill(['slug' => 'feed-cup-'.$number, 'title' => 'Studio cup '.$number, 'created_at' => now()->subDays($number)])->save();
    }
    foreach (range(1, 3) as $number) {
        $url = 'https://marketsandmakers.test/?posts='.$number;
        file_put_contents($directory.'/feed-page-'.$number.'.html', $this->get($url)->assertOk()->getContent());
        file_put_contents($directory.'/feed-batch-'.$number.'.json', $this->getJson($url)->assertOk()->getContent());
    }

    // Test compact media controls alongside listings and maker cards without writing any media.
    foreach (['short', 'long'] as $format) {
        MakerVideo::create([
            'maker_id' => $f['maker']->id, 'title' => 'Finishing a tumbler on the wheel before firing it in the kiln',
            'format' => $format, 'source_type' => 'video/mp4', 'source_path' => 'demo.mp4',
            'render_path' => 'demo.mp4', 'status' => 'approved', 'publish_at' => now(), 'duration' => 38, 'views' => 1011,
        ]);
    }
    file_put_contents($directory.'/media-grid.html', $this->get('https://marketsandmakers.test/stories')->assertOk()->getContent());

    // A signed-in customer's reactions on a market post; never send a real message.
    \App\Models\Marketplace\CommunityEntry::create(['identity_id' => $organizer->id, 'request_key' => (string) \Illuminate\Support\Str::uuid(),
        'actor_kind' => 'market', 'market_id' => $hosted->id, 'public_name' => $hosted->name,
        'body' => 'See you at the market this Saturday.', 'status' => 'published', 'published_at' => now()]);
    file_put_contents($directory.'/member-stories-reactions.html', $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/stories')->assertOk()->getContent());

    config(['marketplace.account_preview_user_ids' => [$f['owner']->id], 'marketplace.enabled' => false, 'marketplace.checkout_enabled' => false, 'marketplace.host' => '']);
    foreach (array_keys(array_merge(...array_values(\App\Services\Marketplace\MarketplaceManagementPresentation::groups()))) as $tab) {
        $response = $this->get('https://app.theeverbranch.test/marketplace/preview?tab='.$tab)->assertOk();
        file_put_contents($directory.'/preview-'.$tab.'.html', $response->getContent());
    }
    Http::assertNothingSent();
});

test('export marketplace management browser fixtures for maker market plans', function (): void {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES') !== '1') {
        $this->markTestSkipped('Synthetic market dates are only for the isolated browser checks.');
    }
    $this->withVite();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-10 12:00:00 UTC'));
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    $f = marketAdminFixture();
    $f['maker']->update(['name' => 'Fieldstone Pottery']);
    $events = [];
    foreach ([
        ['Travelers Rest Farmers Market', 'Trailblazer Park, Travelers Rest, SC', '2027-05-01 12:30', '/images/marketplace/events/trfm-vendor.jpg'],
        ['Greenville Saturday Market', 'Main Street, Greenville, SC', '2027-05-22 12:00', null],
        ['Greer Farmers Market', 'Greer City Park, Greer, SC', '2027-06-08 20:30', null],
    ] as [$name, $address, $date, $photo]) {
        $start = \Illuminate\Support\Carbon::parse($date, 'UTC');
        $events[] = Market::create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'created_by' => $f['owner']->id,
            'address' => $address, 'timezone' => 'America/New_York', 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'image_url' => $photo]);
    }
    $events[1]->source()->create(['source_key' => 'greenville:td-holiday-market-2026', 'source_url' => 'https://example.test/calendar',
        'verified_on' => now()->toDateString(), 'content_hash' => hash('sha256', 'fixture-greenville')]);
    $events[1]->makers()->attach($f['maker']->id, ['status' => 'approved', 'booth' => 'C8']);
    $path = 'https://marketsandmakers.test/maker/'.$f['maker']->id.'/markets/plan';
    $select = $this->withSession(['marketplace_identity' => $f['identity']->id])->get($path)->assertOk()->assertSee('C8');
    $data = ['revision' => $select->viewData('revision'), 'choices' => [$select->viewData('choices')[$events[0]->id]]];
    $review = $this->post($path, ['action' => 'review', ...$data])->assertOk()->assertDontSee('Greer Farmers Market');
    $this->post($path, ['action' => 'save', 'receipt' => $review->viewData('receipt'), ...$data])->assertRedirect($path);
    $saved = $this->get($path)->assertOk()->assertSee('Market details');
    $return = $this->get($path)->assertOk()->assertViewHas('selected', [$events[0]->id]);
    foreach (compact('select', 'review', 'saved', 'return') as $stage => $response) {
        file_put_contents($directory.'/plan-'.$stage.'.html', $response->getContent());
    }
    Http::assertNothingSent();
});

test('management reads confirmed business context and existing branding without initializing profiles', function (): void {
    $f = marketAdminFixture();
    \App\Models\TenantAccessProfile::create(['tenant_id' => $f['tenant']->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'metadata' => ['tenant_blueprint' => ['company_context' => ['category' => 'retail', 'specialty' => 'Fictional maker marketplace', 'model' => 'products', 'confirmed_at' => now()->toIso8601String()]]]]);
    $this->actingAs($f['owner'])->get('https://app.theeverbranch.test/marketplace/operations')->assertOk()->assertSeeText('Fictional maker marketplace');
    $this->assertDatabaseCount('tenant_brand_profiles', 0);
    $brand = app(\App\Services\Tenancy\TenantBrandProfileService::class)->ensureForTenant($f['tenant'], $f['owner']);
    $brand->update(['display_name' => 'Fictional Collective']);
    $this->get('https://app.theeverbranch.test/marketplace/operations')->assertOk()->assertSeeText('Fictional Collective');
    $this->assertDatabaseCount('tenant_brand_profiles', 1);
    $response = $this->get('https://app.theeverbranch.test/marketplace/operations/makers/'.$f['maker']->id.'?q=Fieldwork&status=approved&detail=maker-'.$f['maker']->id.'&from=2026-10-01&to=2026-10-31')->assertOk();
    $response->assertSee('q=Fieldwork', false)->assertSee('status=approved', false)->assertSee('detail=maker-'.$f['maker']->id, false);
    Http::assertNothingSent();
});

test('maker fulfillment pagination retains the orders section across more than twenty owned lines', function (): void {
    $f = marketAdminFixture();
    for ($i = 1; $i <= 21; $i++) {
        $sale = marketTestSale($f);
        OrderLine::where('order_id', $sale->id)->update(['title' => 'Fictional owned item '.$i]);
    }
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $url = 'https://marketsandmakers.test/maker/'.$f['maker']->id;
    $first = $this->get($url.'?tab=orders')->assertOk()->assertSee('page=2#orders', false)->assertSee('rel="next">Next</a>', false)->assertSeeText('Fictional owned item 21');
    expect($first->viewData('lines')->count())->toBe(20)->and($first->viewData('lines')->pluck('title')->all())->not->toContain('Fictional owned item 1');
    $response = $this->get($url.'?page=2')->assertOk()->assertSee('page=1#orders', false)->assertSee('rel="prev">Previous</a>', false)->assertSeeText('Fictional owned item 1')->assertDontSeeText('Fictional owned item 21');
    expect($response->viewData('lines')->total())->toBe(21)->and($response->viewData('lines')->count())->toBe(1);
    $lineId = $response->viewData('lines')->first()->id;
    $emailLink = $url.'?tab=orders&detail=line-'.$lineId;
    $this->get($emailLink)->assertOk()->assertSee('data-mm-detail="line-'.$lineId.'"', false)
        ->assertSeeText('Fictional owned item 1')->assertDontSeeText('Fictional owned item 21');
    $this->get($emailLink.'&page=1')->assertOk()->assertSeeText('Fictional owned item 21');
    $this->get($url.'?tab=orders&detail=line-999999')->assertOk()->assertSeeText('Fictional owned item 21');
    Http::assertNothingSent();
});

test('maker customers show paid shop merchandise once per order without holds or other sellers', function (): void {
    $f = marketAdminFixture();
    $other = $f['maker']->replicate();
    $other->slug = 'other-business';
    $other->save();
    $sale = marketTestSale($f);
    $sale->lines()->update(['refunded_quantity' => 1]);
    $foreign = $sale->lines()->first()->replicate();
    $foreign->forceFill(['maker_id' => $other->id, 'title' => 'Private unrelated product', 'provider_line_gid' => 'li_other'])->save();
    marketTestSale($f)->update(['number' => 'SECOND']);
    marketTestSale($f, true)->update(['number' => 'TEST-EXCLUDED']);
    marketTestSale($f)->update(['review_required' => true, 'number' => 'HELD-EXCLUDED']);
    marketTestSale($f)->update(['status' => 'cancelled', 'number' => 'CANCELLED-EXCLUDED']);
    $path = 'https://marketsandmakers.test/maker/';
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($path.$other->id.'?tab=customers')->assertForbidden();
    $this->get($path.$f['maker']->id.'?tab=customers')->assertOk()->assertSee('buyer@market.example.test')
        ->assertSee('Returning customer')->assertSee('SECOND')->assertSee('$135.00')->assertSee('$45.00')
        ->assertDontSee('Private unrelated product')->assertDontSee('TEST-EXCLUDED')->assertDontSee('HELD-EXCLUDED')
        ->assertDontSee('CANCELLED-EXCLUDED')->assertDontSee('Example buyer')->assertDontSee($sale->email_hash);
    Membership::where('maker_id', $f['maker']->id)->update(['active' => false]);
    $this->get($path.$f['maker']->id.'?tab=customers')->assertForbidden();
});

test('maker product index groups current Shopify options and does not publish private inventory', function (): void {
    $f = marketAdminFixture();
    $f['maker']->update(['tenant_id' => $f['tenant']->id]);
    $store = \App\Models\ShopifyStore::create(['tenant_id' => $f['tenant']->id, 'shop_domain' => 'sample.myshopify.com',
        'store_key' => 'retail', 'store_role' => 'retail', 'installed_at' => now(), 'access_token' => 'test-only']);
    foreach (['Small', 'Medium', 'Private', 'Stale'] as $id => $label) {
        \App\Models\Marketplace\ChannelVariant::create([
            'maker_id' => $f['maker']->id, 'shopify_store_id' => $store->id, 'shop_domain' => $store->shop_domain,
            'product_id' => '42', 'variant_id' => (string) (100 + $id), 'inventory_item_id' => (string) (500 + $id),
            'title' => 'Acorn coaster', 'visible' => $id !== 2, 'checked_at' => $id === 3 ? now()->subHours(2) : now(),
            'snapshot' => ['option' => $label.' option', 'available' => true, 'price_cents' => 800 + $id * 200, 'seller_reference' => \App\Models\Marketplace\ChannelVariant::sealedReference([
                'sellableOnlineQuantity' => 11 + $id, 'inventoryItem' => ['tracked' => true], 'sku' => 'NEVER-SHOW-SKU',
            ])],
        ]);
    }
    $page = $this->withSession(['marketplace_identity' => $f['identity']->id])->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=products');
    $page->assertOk()->assertSee('Acorn coaster')->assertSee('2 variants')->assertSee('Small option')->assertSee('Medium option')
        ->assertSee('From $8.00')->assertSee('$10.00')->assertDontSee('Private option')->assertDontSee('Stale option')->assertDontSee('NEVER-SHOW-SKU')
        ->assertSee('23 units')->assertSee('11 units')->assertSee('12 units')->assertSee('Shopify inventory');
    $this->get('https://marketsandmakers.test/makers/'.$f['maker']->slug.'?section=products')->assertOk()
        ->assertDontSee('23 units')->assertDontSee('11 units')->assertDontSee('NEVER-SHOW-SKU')->assertDontSee('seller_reference');
    expect(substr_count($page->getContent(), 'data-mm-status="shared"'))->toBe(1);
    Http::assertNothingSent();
});

test('export maker directory examples for isolated browser tests', function (): void {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Synthetic rendered fixtures are opt-in for isolated browser checks.');
    }
    $this->withVite();
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $maker->update(['name' => 'Fieldwork Studio', 'tenant_id' => $f['tenant']->id]);
    $f['listing']->update(['title' => 'Speckled stoneware mug', 'price_cents' => 3200, 'stock_quantity' => 18, 'images' => ['/images/marketplace/categories/ceramics.jpg']]);
    $store = \App\Models\ShopifyStore::create(['tenant_id' => $maker->tenant_id, 'shop_domain' => 'sample.myshopify.com',
        'store_key' => 'retail', 'store_role' => 'retail', 'installed_at' => now(), 'access_token' => 'test-only']);
    $titles = ['Amber woods candle', 'Botanical print', 'Hammered brass hoops', 'Mountain laurel candle'];
    foreach (['candles', 'art-prints', 'jewelry', 'candles'] as $index => $photo) {
        foreach (['Small', 'Large'] as $size => $option) {
            $id = $index * 2 + $size;
            \App\Models\Marketplace\ChannelVariant::create([
                'maker_id' => $maker->id, 'shopify_store_id' => $store->id, 'shop_domain' => $store->shop_domain,
                'product_id' => (string) ($index + 20), 'variant_id' => (string) (100 + $id), 'inventory_item_id' => (string) (500 + $id),
                'title' => $titles[$index], 'visible' => true, 'checked_at' => now(),
                'snapshot' => ['seller_reference' => \App\Models\Marketplace\ChannelVariant::sealedReference([
                    'inventoryItem' => ['tracked' => $id !== 7], 'sellableOnlineQuantity' => [7, 9, 4, 8, 3, 0, 12, 4][$id],
                ]), 'option' => $option, 'available' => $id !== 5, 'photo' => '/images/marketplace/categories/'.$photo.'.jpg',
                    'price_cents' => 1800 + 400 * $index + $size * 800],
            ]);
        }
    }
    foreach (['alex', 'elena', 'kai', 'riley', 'alex', 'jamie', 'kai'] as $i => $name) {
        $sale = marketTestSale($f);
        $snapshot = $sale->checkout->snapshot;
        $snapshot['lines'][0]['images'] = ['/images/marketplace/categories/'.['candles', 'art-prints', 'jewelry', 'candles'][$i % 4].'.jpg'];
        $sale->checkout->update(['snapshot' => $snapshot]);
        $email = $name.'@example.test';
        $sale->update(['customer' => ['email' => $email], 'email_hash' => hash('sha256', $email), 'number' => 'MM-'.(1052 - $i),
            'created_at' => now()->subDays($i), 'review_required' => $i === 3]);
        $sale->update(['total_cents' => (1800 + 400 * ($i % 4)) * ($i % 2 + 1)]);
        $sale->lines()->update(['title' => $titles[$i % 4], 'quantity' => $i % 2 + 1, 'discount_cents' => 0,
            'unit_price_cents' => 1800 + 400 * ($i % 4), 'maker_unit_cents' => 1530 + 340 * ($i % 4),
            'fulfillment_status' => $i < 2 ? 'unfulfilled' : 'fulfilled']);
    }
    $organizer = Identity::create(['email' => 'market@example.test', 'active' => true]);
    foreach (['Riverwalk Market', 'Winter Artisan Fair', 'Saturday on Main', 'Makers at the Mill'] as $i => $name) {
        $market = Market::create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'address' => '12 Sample Street',
            'image_url' => '/images/marketplace/events/'.['greenville-saturday-market.webp', 'trfm-vendor.jpg', 'mcalister-square.jpg', 'brevard-main-street.jpg'][$i],
            'starts_at' => now()->addWeeks(1 + $i), 'ends_at' => now()->addWeeks(1 + $i)->addHours(6),
            'created_by' => $f['owner']->id, 'timezone' => 'America/New_York']);
        \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $organizer->id,
            'requested_name' => $organizer->email, 'status' => 'approved', 'reviewed_by' => $f['owner']->id]);
        \App\Models\Marketplace\VendorAccount::create(['market_id' => $market->id, 'maker_id' => $maker->id, 'name' => $maker->name,
            'status' => $i === 2 ? 'invited' : 'confirmed', 'fee_cents' => [5000, 7500, 4000, 0][$i], 'paid_cents' => [5000, 2500, 0, 0][$i],
            'due_on' => now()->addDays(4 + $i * 7), 'booth' => 'B'.($i + 1)]);
    }
    $buyer = Identity::create(['email' => 'alex@example.test', 'active' => true]);
    $messages = app(\App\Services\Marketplace\OrderCorrespondence::class);
    $first = Order::where('number', 'MM-1052')->firstOrFail();
    foreach (['MM-1052', 'MM-1051', 'MM-1049', 'MM-1046'] as $number) {
        $pickup = Order::where('number', $number)->firstOrFail();
        $pickup->update(['group_key' => 'pickup:1', 'fulfillment_details' => ['pickup' => ['name' => 'Riverwalk Market', 'address' => '12 Sample Street', 'instructions' => 'Find us at booth B1.']]]);
        if ($number === 'MM-1051') {
            $pickup->lines()->update(['fulfillment_status' => 'ready']);
        }
    }
    foreach ([
        [false, ['action' => 'allow']],
        [false, ['action' => 'contact', 'name' => 'Sam Lee', 'phone' => '(864) 555-0108', 'email' => 'sam@example.test']],
        [false, ['action' => 'message', 'body' => 'Sam will pick up the candle on Saturday. Where should we meet?']],
        [true, ['action' => 'message', 'body' => 'We’ll be at booth B1, beside the main entrance. See you Saturday!']],
        [true, ['action' => 'email', 'body' => 'Confirmed the pickup time by email.']],
    ] as [$shop, $data]) {
        $messages->append($first->id, $maker->id, $shop ? $f['identity'] : $buyer, $shop, $data + ['request_id' => (string) Str::uuid()]);
    }
    $elena = Identity::create(['email' => 'elena@example.test', 'active' => true]);
    $ready = Order::where('number', 'MM-1051')->firstOrFail();
    $messages->append($ready->id, $maker->id, $elena, false, ['action' => 'allow', 'request_id' => (string) Str::uuid()]);
    $messages->append($ready->id, $maker->id, $elena, false, ['action' => 'message', 'body' => 'Can I stop by around 11?', 'request_id' => (string) Str::uuid()]);
    $messages->append($ready->id, $maker->id, $elena, false, ['action' => 'contact', 'name' => 'Elena Moss', 'authorize_name' => '1', 'request_id' => (string) Str::uuid()]);
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $messagesPage = $this->get('https://marketsandmakers.test/maker/orders/'.$first->id.'/shops/'.$maker->id.'/contact')->assertOk();
    file_put_contents($directory.'/maker-demo-contact.html', $messagesPage->getContent());
    foreach (Order::where('review_required', false)->get() as $invoice) {
        $url = 'https://marketsandmakers.test/maker/orders/'.$invoice->id.'/shops/'.$maker->id.'/contact?inline=1';
        $this->withSession(['marketplace_identity' => $f['identity']->id]);
        $thread = $this->get($url)->assertOk()->assertSee('data-order-thread', false);
        file_put_contents($directory.'/maker-demo-thread-'.$invoice->id.'.html', $thread->getContent());
    }
    foreach (['orders', 'products', 'customers', 'pickups', 'booth-fees'] as $tab) {
        $response = $this->get('https://marketsandmakers.test/maker/'.$maker->id.'?tab='.$tab)->assertOk();
        file_put_contents($directory.'/maker-demo-'.$tab.'.html', $response->getContent());
    }

    $market = Market::where('slug', 'winter-artisan-fair')->firstOrFail();
    $maker->update(['image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $market->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'B2']);
    $defaults = app(\App\Services\Marketplace\VendorDesk::class)->settings($market->id);
    $vendor = \App\Models\Marketplace\VendorAccount::where('market_id', $market->id)->firstOrFail();
    $vendor->update(['accepted_at' => now(), 'details' => array_replace($defaults, ['forms' => ['agreement' => 'needed']])]);
    foreach (['Juniper Brass', 'Paper & Ink', 'Ridgeline Wax'] as $i => $name) {
        $shop = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'city' => 'Easley', 'story' => 'Handmade goods', 'status' => 'approved',
            'image_url' => '/images/marketplace/categories/'.['jewelry', 'art-prints', 'candles'][$i].'.jpg']);
        $market->makers()->attach($shop->id, ['status' => $i === 2 ? 'invited' : 'approved', 'booth' => $i === 2 ? null : 'A'.($i + 1)]);
        $account = \App\Models\Marketplace\VendorAccount::create(['market_id' => $market->id, 'maker_id' => $shop->id, 'name' => $name,
            'status' => $i === 2 ? 'invited' : 'confirmed', 'accepted_at' => $i === 2 ? null : now(), 'details' => $defaults,
            'fee_cents' => [5000, 0, 6500][$i], 'paid_cents' => $i === 0 ? 5000 : 0, 'due_on' => now()->addDays(4 + $i),
            'booth' => $i === 2 ? null : 'A'.($i + 1)]);
        if ($i === 0) {
            foreach ([$vendor, $account] as $record) {
                \App\Models\Marketplace\BoothInvoice::create(['intent' => (string) Str::uuid(), 'vendor_id' => $record->id, 'market_id' => $market->id,
                    'tenant_id' => $f['tenant']->id, 'state' => $record->balanceCents() ? 'open' : 'paid', 'amount_cents' => $record->fee_cents,
                    'received_cents' => $record->paid_cents, 'details' => ['vendor' => $record->name, 'identity_id' => $organizer->id]]);
            }
        }
    }
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $desk = $this->get('https://marketsandmakers.test/maker/'.$maker->id.'?tab=booth-fees')->assertOk()
        ->assertSee('Maker desk')->assertSee('Message organizer')->assertSee('Vendor agreement')->assertDontSee('Juniper Brass');
    file_put_contents($directory.'/maker-demo-booth-fees.html', $desk->getContent());
    $this->withSession(['marketplace_identity' => $organizer->id]);
    $manifest = $this->get(route('marketplace.public.organizer.manifest'))->assertOk();
    file_put_contents($directory.'/organizer.webmanifest', $manifest->getContent());
    foreach (['vendors' => 'organizer.vendors', 'payments' => 'organizer.payments', 'map' => 'organizer.layout', 'applications' => 'applications.manage',
        'messages' => 'organizer.messages', 'closeout' => 'organizer.closeout', 'dashboard' => 'organizer.dashboard', 'reminders' => 'organizer.vendors'] as $name => $action) {
        $params = match ($name) {
            'dashboard' => ['date' => $market->id],
            'messages' => ['marketId' => $market->id, 'channel' => 'vendors'],
            'reminders' => ['marketId' => $market->id, 'reminders' => 1],
            default => [$market->id],
        };
        $response = $this->get(route('marketplace.public.'.$action, $params))->assertOk()->assertSee('Reminders');
        if ($name === 'vendors') {
            $response->assertSee('data-desk-records', false)->assertSee('Send reminder')->assertSee('Message vendor')
                ->assertSee('Booth, fee &amp; forms', false)->assertSee('Record payment')->assertSee('Square setup pending');
        }
        file_put_contents($directory.'/maker-demo-'.$name.'.html', $response->getContent());
    }
    $this->withSession(['marketplace_identity' => $f['identity']->id])
        ->get(route('marketplace.public.organizer.vendors', $market->id))->assertNotFound();
    // One receipt can contain a different shop without sharing either shop's thread.
    $shop = Maker::where('slug', 'paper-ink')->firstOrFail();
    $print = Listing::create(['maker_id' => $shop->id, 'slug' => 'fern-illustration', 'title' => 'Fern illustration', 'category' => 'Art',
        'description' => 'Local print', 'images' => ['/images/marketplace/categories/art-prints.jpg'], 'price_cents' => 1200, 'status' => 'approved']);
    $first->lines()->create(['maker_id' => $shop->id, 'listing_id' => $print->id, 'provider_line_gid' => 'demo-print',
        'title' => $print->title, 'quantity' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 1020, 'rate_id' => $f['rate']->id,
        'fulfillment_status' => 'ready']);
    $first->update(['total_cents' => 3000, 'merchandise_cents' => 3000]);
    $this->withSession(['marketplace_identity' => $buyer->id]);
    $ordersPage = $this->get('https://marketsandmakers.test/account/orders')->assertOk()->assertSee('Show pickup code')
        ->assertSee('Contact Paper &amp; Ink', false)->assertDontSee('Private note')->assertDontSee('Confirmed the pickup time by email.');
    file_put_contents($directory.'/maker-demo-shopper.html', $ordersPage->getContent());
    foreach (Order::forBuyer($buyer)->get() as $purchase) {
        foreach ($purchase->lines->unique('maker_id') as $item) {
            $url = 'https://marketsandmakers.test/account/orders/'.$purchase->id.'/shops/'.$item->maker_id.'/contact?inline=1';
            $thread = $this->get($url)->assertOk()->assertSee('data-order-thread', false)->assertDontSee('Private note')
                ->assertDontSee('Confirmed the pickup time by email.')->assertDontSee('data-chat-tab="notes"', false);
            if ($item->maker_id !== $maker->id) {
                $thread->assertDontSee('Sam Lee')->assertDontSee('booth B1');
            }
            file_put_contents($directory.'/maker-demo-buyer-'.$purchase->id.'-'.$item->maker_id.'.html', $thread->getContent());
        }
    }

});

test('order conversations show exact maker lines, safe photos and paid prices in the page and inline panel', function (): void {
    $directory = storage_path('framework/testing/marketplace-messages');
    if (getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
        $this->withVite();
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    }
    $f = marketAdminFixture();
    $order = marketTestSale($f);
    $buyer = Identity::create(['email' => 'buyer@market.example.test', 'active' => true]);
    $order->update(['identity_id' => $buyer->id]);
    $photo = '/images/marketplace/categories/ceramics.jpg';
    $f['listing']->update(['price_cents' => 8888, 'images' => [$photo]]);
    if (getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
        $store = Store::where('host', 'marketsandmakers.test')->sole();
        $order->checkout->update(['snapshot' => [
            'merchant' => ['store_id' => $store->id, 'tenant_id' => $store->tenant_id],
            'lines' => [['listing_id' => $f['listing']->id, 'maker_id' => $f['maker']->id, 'images' => [$photo]]],
        ]]);
        $chat = app(\App\Services\Marketplace\OrderCorrespondence::class);
        $chat->append($order->id, $f['maker']->id, $buyer, false, ['action' => 'allow', 'request_id' => (string) Str::uuid()]);
        $chat->append($order->id, $f['maker']->id, $f['identity'], true, ['action' => 'message', 'request_id' => (string) Str::uuid(), 'body' => 'Your mugs are packed.']);
        $notice = $this->withSession(['marketplace_identity' => $buyer->id])->get('https://marketsandmakers.test/account/notifications?messages=1')
            ->assertOk()->assertSeeText('Qty 2')->assertSeeText('$90.00')->assertDontSeeText('Your mugs are packed.');
        file_put_contents($directory.'/order-notifications.html', $notice->getContent());
    }
    $other = $order->lines()->sole()->replicate();
    $other->maker_id = Maker::create(['name' => 'Other maker', 'slug' => 'other-maker', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Studio'])->id;
    $other->title = 'Other private purchase';
    $other->provider_line_gid = 'other-line';
    $other->save();
    foreach (['account' => $buyer, 'maker' => $f['identity']] as $role => $person) {
        $this->withSession(['marketplace_identity' => $person->id]);
        $url = 'https://marketsandmakers.test/'.$role.'/orders/'.$order->id.'/shops/'.$f['maker']->id.'/contact';
        foreach (['', '?inline=1'] as $suffix) {
            $response = $this->get($url.$suffix)->assertOk()->assertSeeText('Test market mug')->assertSeeText('Qty 2')
                ->assertSee('45.00 each')->assertSee('90.00 total')->assertSee($photo)->assertSee('/products/test-market-mug')
                ->assertDontSee('88.88')->assertDontSeeText('Other private purchase');
            if ($role === 'account' && getenv('MARKETPLACE_MESSAGE_FIXTURES') === '1') {
                file_put_contents($directory.($suffix ? '/order-inline.html' : '/order.html'), $response->getContent());
            }
        }
    }
    $order->lines()->where('maker_id', $f['maker']->id)->update(['refunded_quantity' => 1]);
    $f['listing']->update(['status' => 'pending']);
    $this->get($url)->assertOk()->assertSeeText('Qty 1')->assertSee('45.00')->assertSeeText('1 refunded')
        ->assertDontSee($photo)->assertDontSee('/products/test-market-mug');
});

test('a private order keeps notes separate from buyer and verified pickup conversations', function (): void {
    $f = marketAdminFixture();
    $sale = marketTestSale($f);
    $seller = $f['identity'];
    $buyer = Identity::create(['email' => 'buyer@market.example.test', 'active' => true]);
    $collector = Identity::create(['email' => 'pickup@market.example.test', 'active' => true]);
    $sale->update(['identity_id' => $buyer->id, 'group_key' => 'pickup:1']);
    $host = 'https://marketsandmakers.test';
    $path = '/orders/'.$sale->id.'/shops/'.$f['maker']->id.'/contact';
    $shop = $host.'/maker'.$path;
    $personal = $host.'/account'.$path;
    $login = fn ($who) => $this->withSession(['marketplace_identity' => $who->id]);
    $post = fn ($who, $path, $action, array $extra = []) => $login($who)->post($path, $extra + ['action' => $action, 'request_id' => (string) Str::uuid()]);
    $login($collector)->get($shop)->assertForbidden();
    $login($collector)->get($personal)->assertNotFound();
    $login($buyer)->get($host.'/account/orders/'.$sale->id)->assertOk()->assertSee($personal, false);
    $login($seller)->get($host.'/maker/'.$f['maker']->id.'?tab=pickups')->assertOk()->assertSee($shop, false);
    $post($seller, $shop, 'message', ['body' => 'Before permission'])->assertForbidden();
    $post($buyer, $personal, 'allow')->assertRedirect();
    $post($buyer, $personal, 'note', ['body' => 'Private note'])->assertForbidden();
    $post($seller, $shop, 'email', ['body' => 'Private call reference'])->assertRedirect();
    $post($buyer, $personal, 'message', ['body' => 'Saturday at noon'])->assertRedirect();
    $data = ['request_id' => (string) Str::uuid(), 'body' => 'Bring your bag'];
    $post($seller, $shop, 'message', $data)->assertRedirect();
    $post($seller, $shop, 'message', $data)->assertRedirect();
    $page = $login($buyer)->get($personal)->assertOk()->assertSee('Bring your bag')->assertDontSee('Private call reference');
    expect(substr_count($page->getContent(), 'Bring your bag'))->toBe(1);
    $code = app(\App\Services\Marketplace\MarketplaceFulfillment::class)->pickupCode($sale->lines->first());
    $post($buyer, $personal, 'message', ['body' => 'Code '.strtolower($code)])->assertStatus(422);
    $contact = ['name' => 'Taylor', 'phone' => '555-0102', 'email' => $collector->email, 'invite' => '1'];
    $post($buyer, $personal, 'contact', $contact)->assertStatus(422);
    $post($buyer, $personal, 'contact', $contact + ['permission' => '1'])->assertRedirect();
    $journal = \App\Models\Marketplace\Operation::where('kind', \App\Services\Marketplace\OrderCorrespondence::KIND)->sole();
    expect($journal->getRawOriginal('payload'))->not->toContain('Taylor')->not->toContain('Saturday')->not->toContain('Private call');
    $key = ['recipient' => $journal->payload['contact']['key']];
    $invitation = $host.'/account/pickup-chat/'.$journal->id;
    $login($buyer)->get($invitation)->assertNotFound();
    $login($collector)->get($invitation)->assertOk()->assertSee('Accept pickup chat')->assertDontSee($sale->number)->assertDontSee($buyer->email);
    $post($seller, $shop, 'collector', $key + ['body' => 'Unauthorized'])->assertForbidden();
    $post($collector, $invitation, 'accept', $key)->assertRedirect();
    $post($seller, $shop, 'collector', $key + ['body' => 'Meet at the oak'])->assertRedirect();
    $post($collector, $invitation, 'message', $key + ['body' => 'Parking nearby'])->assertRedirect();
    $login($collector)->get($invitation)->assertOk()->assertSee('Meet at the oak')->assertDontSee('Bring your bag')
        ->assertDontSee('Saturday at noon')->assertDontSee('Private call reference')->assertDontSee($code);
    $login($seller)->get($shop)->assertOk()->assertSee('Parking nearby')->assertSee('Taylor')->assertSee('555-0102')->assertSee('Private call reference');
    $login($buyer)->get($personal)->assertDontSee('Parking nearby')->assertDontSee('Meet at the oak');
    $post($buyer, $personal, 'remove')->assertRedirect();
    $login($collector)->get($invitation)->assertNotFound();
    $post($seller, $shop, 'collector', $key + ['body' => 'Old recipient'])->assertForbidden();
    $post($buyer, $personal, 'stop')->assertRedirect();
    $post($seller, $shop, 'message', ['body' => 'After opt out'])->assertForbidden();
    $sale->update(['review_required' => true]);
    $login($seller)->get($shop)->assertNotFound();
    expect(DB::table('marketplace_customer_notifications')->pluck('message')->join(' '))->not->toContain('Parking nearby')->not->toContain('Bring your bag');
    Http::assertNothingSent();
});

test('the pickup and booth lists only include authorized bookings and separate invitations from debt', function (): void {
    $f = marketAdminFixture();
    marketTestSale($f)->update(['number' => 'SHIP-ONLY']);
    marketTestSale($f)->update(['number' => 'MY-PICKUP', 'group_key' => 'pickup:2']);
    $organizer = Identity::create(['email' => 'market@example.test', 'active' => true]);
    foreach (['Confirmed space', 'Pending space', 'External offer', 'Ended event', 'No organizer'] as $i => $name) {
        $event = Market::create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'published',
            'starts_at' => now()->subHours(2), 'ends_at' => $i === 3 ? now()->subHour() : now()->addDay(),
            'address' => 'Sample Avenue', 'created_by' => $f['owner']->id, 'timezone' => 'America/New_York']);
        if ($i !== 4) {
            \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $event->id, 'identity_id' => $organizer->id, 'requested_name' => 'Town', 'status' => 'approved', 'reviewed_by' => $f['owner']->id]);
        }
        \App\Models\Marketplace\VendorAccount::create(['market_id' => $event->id, 'name' => 'Market booth',
            'maker_id' => $i === 2 ? null : $f['maker']->id, 'status' => $i === 1 ? 'invited' : 'confirmed',
            'fee_cents' => 7500, 'paid_cents' => $i === 0 ? 1500 : 0]);
    }
    $path = 'https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=';
    $this->withSession(['marketplace_identity' => $f['identity']->id])->get($path.'pickups')->assertOk()->assertSee('MY-PICKUP')->assertDontSee('SHIP-ONLY');
    $this->get($path.'booth-fees')->assertOk()->assertSee('Confirmed space')->assertSee('Pending space')
        ->assertSee('$60.00</strong> outstanding', false)->assertSee('Part paid')->assertDontSee('External offer')
        ->assertDontSee('Ended event')->assertDontSee('No organizer')->assertDontSee('Pay now');
    $organizer->update(['active' => false]);
    $this->get($path.'booth-fees')->assertOk()->assertDontSee('Confirmed space');
    Http::assertNothingSent();
});

test('pickup operations links open the event queue independently of creating a pickup location', function (): void {
    $routes = Route::getRoutes();
    expect(route('marketplace.operator.pickup', [], false))->toBe('/marketplace/operations/event-pickup')
        ->and($routes->getByName('marketplace.operator.pickup')->methods())->toContain('GET')
        ->and(route('marketplace.operator.pickup.store', [], false))->toBe('/marketplace/operations/pickup')
        ->and($routes->getByName('marketplace.operator.pickup.store')->methods())->toBe(['POST']);
});

test('export marketplace studio and connection browser fixtures', function () {
    if (! getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->markTestSkipped('Synthetic browser fixtures are opt-in.');
    }
    $this->withVite();
    $directory = storage_path('framework/testing/marketplace-console');
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }
    $record = function (string $name, string $path) use ($directory) {
        file_put_contents($directory.'/story-'.$name.'.html', $this->get('https://marketsandmakers.test'.$path)->assertOk()->getContent());
    };
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $f['listing']->update(['stock_quantity' => 5]);
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $maker->id]);
    $event = Market::create(['slug' => 'spring-market', 'name' => 'Spring Market', 'kind' => 'market', 'status' => 'published', 'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $f['owner']->id]);
    $event->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'B4']);
    $organizer = Identity::create(['email' => 'organizer@stories.example.test', 'active' => true]);
    \App\Models\Marketplace\MarketOrganizer::create(['identity_id' => $organizer->id, 'market_id' => $event->id, 'status' => 'approved', 'requested_name' => $event->name]);
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $record('maker', '/maker/'.$maker->id.'/update');
    foreach ([$f['identity'], $organizer] as $identity) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $identity->id, 'public_name' => 'Member '.$identity->id, 'discoverable' => true]);
    }
    $friendPath = '/community/network/profiles/person/';
    $this->post('https://marketsandmakers.test'.$friendPath.$organizer->id.'/friend', ['action' => 'request', 'actor' => 'person:'.$f['identity']->id])->assertRedirect();
    $this->withSession(['marketplace_identity' => $organizer->id]);
    $record('request', '/community/network');
    $this->post('https://marketsandmakers.test'.$friendPath.$f['identity']->id.'/friend', ['action' => 'accept', 'actor' => 'person:'.$organizer->id])->assertRedirect();
    $record('friend', '/community/network?as=person:'.$organizer->id);
    $record('organizer', '/organizer/markets/'.$event->id.'/story');
    $this->travel(9)->days();
    $record('recap', '/organizer/markets/'.$event->id.'/story');
});

test('export current maker product workspace browser fixture', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES') !== '1') {
        $this->markTestSkipped('Synthetic browser fixtures are opt-in.');
    }
    $this->withVite();
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets', 'marketplace.checkout_provider' => 'everbranch']);
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    $f = marketAdminFixture();
    $f['maker']->update(['name' => 'Sage Studio']);
    $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'Saturday Market', 'address' => '100 Example Street, Easley, SC',
        'instructions' => 'Meet at the tent.', 'shopify_location_gid' => 'eb:pickup:saturday', 'active' => true]);
    $f['listing']->update(['title' => 'Speckled stoneware cup', 'category' => 'Ceramics', 'description' => 'Hand thrown in the Upstate. A smooth oatmeal glaze with a speckled rim.',
        'images' => ['/images/marketplace/categories/ceramics.jpg', '/images/marketplace/studio.jpg'], 'variant_label' => 'Oatmeal · 12 oz',
        'lead_time' => '2 business days', 'published_revision' => 1, 'pickup_location_ids' => [$pickup->id]]);
    $page = $this->withSession(['marketplace_identity' => $f['identity']->id])
        ->get('https://marketsandmakers.test/maker/'.$f['maker']->id.'?tab=products')->assertOk()->assertSee('data-tent-logo')->assertDontSee('markets-makers-wordmark.png');
    file_put_contents($directory.'/maker-product-editor.html', $page->getContent());

    $this->withSession(['marketplace_authenticated_at' => now()->timestamp]);
    $network = 'https://marketsandmakers.test/community/network';
    file_put_contents($directory.'/maker-first-profile.html', $this->get($network)->assertOk()->getContent());
    DB::table('marketplace_social_people')->insert(['identity_id' => $f['identity']->id, 'public_name' => 'Alex Taylor',
        'discoverable' => true, 'public_intro' => 'I throw small batches of stoneware in the Upstate.', 'cover_subject' => 'ridge',
        'showcase' => json_encode(['affiliations' => ['maker:'.$f['maker']->id], 'town' => 'Easley, SC', 'share_following' => true])]);
    config(['marketplace.customer_posts' => true]);
    $f['identity']->update(['name' => 'Alex Taylor']);
    $account = 'https://marketsandmakers.test/account';
    file_put_contents($directory.'/maker-empty-alerts.html', $this->get($account.'/notifications')->assertOk()->getContent());
    app(\App\Services\Marketplace\MarketplaceNotifications::class)->makerPageApproved($f['maker']);
    file_put_contents($directory.'/maker-account.html', $this->get($account)->assertOk()->getContent());
    file_put_contents($directory.'/maker-alerts.html', $this->get($account.'/notifications')->assertOk()->assertSee('Sage Studio is live.')->getContent());
    file_put_contents($directory.'/maker-profile-studio.html', $this->get($network)->assertOk()->getContent());
    $desk = 'https://marketsandmakers.test/maker/'.$f['maker']->id;
    $this->get($desk)->assertOk()->assertSeeText('Request video access')->assertDontSee('/studio/new');
    $today = now(config('marketplace.timezone'))->toImmutable();
    $range = '?from='.$today->subDays(29)->toDateString().'&to='.$today->toDateString();
    file_put_contents($directory.'/maker-create-activity.json', $this->getJson($desk.'/activity'.$range)->assertOk()->getContent());
    file_put_contents($directory.'/maker-current-tools.html', $this->get($desk.'?tab=more')->assertOk()->assertSee('mh-tool-grid')->getContent());
    file_put_contents($directory.'/maker-current-stats.html', $this->get($desk.'/stats')->assertOk()->getContent());
    DB::table('marketplace_video_invitations')->insert(['maker_id' => $f['maker']->id]);
    file_put_contents($directory.'/maker-create-media.html', $this->get($desk)->assertOk()
        ->assertSee('/studio/new?format=short')->assertSee('/studio/new?format=long')->getContent());
    foreach (['short', 'long'] as $format) {
        file_put_contents($directory.'/maker-editor-'.$format.'.html', $this->get($desk.'/studio/new?format='.$format)->assertOk()->getContent());
    }
    file_put_contents($directory.'/maker-watch-upload.html', $this->get('https://marketsandmakers.test/watch')
        ->assertOk()->assertSee('mm-watch-studio')->getContent());
});

test('quick maker signup only suggests a matching public town and preserves corrections without replaying the promise', function () {
    marketAdminFixture();
    $initialMakers = Maker::count();
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $seller = Identity::create(['email' => 'river@example.test', 'active' => true]);
    $other = Identity::create(['email' => 'neighbour@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $seller->id]);
    $url = 'https://marketsandmakers.test/sell?start=quick';
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $seller->id, 'town' => 'Private home town']);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $seller->id, 'public_name' => 'River', 'discoverable' => false, 'showcase' => json_encode(['town' => 'Greer'])],
        ['identity_id' => $other->id, 'public_name' => 'Sky', 'discoverable' => true, 'showcase' => json_encode(['town' => 'Easley'])],
    ]);
    $profile = DB::table('marketplace_social_people')->where('identity_id', $seller->id);
    $this->get($url)->assertOk()->assertSee('name="city" value=""', false)->assertDontSee('Private home town');
    $profile->update(['discoverable' => true, 'showcase' => json_encode(['town' => 'Saluda'])]);
    $this->get($url)->assertSee('name="city" value=""', false)
        ->assertSee('value="Saluda, NC"', false)->assertSee('value="Saluda, SC"', false);
    $profile->update(['showcase' => json_encode(['town' => 'greer, South Carolina'])]);
    $this->get($url)->assertSee('name="city" value="Greer, SC"', false)
        ->assertSee('name="name" value=""', false)->assertDontSee('Private home town');
    $this->from($url)->post('https://marketsandmakers.test/sell', [
        'quick_maker' => '1', 'name' => 'Clay House', 'city' => 'Another town', 'story' => '', 'maker_promise' => '1',
    ])->assertSessionHasErrors('story');
    $retry = $this->get($url)->assertOk()->assertSee('name="name" value="Clay House"', false)
        ->assertSee('name="city" value="Another town"', false);
    expect($retry->getContent())->not->toMatch('/name="maker_promise"[^>]*checked/');
    expect(Maker::count())->toBe($initialMakers);
});

test('maker email handoff uses fixed inbox shortcuts and never forwards the address or the sign-in token', function () {
    marketAdminFixture();
    \Illuminate\Support\Facades\Mail::fake();
    $host = 'https://marketsandmakers.test';
    $payload = ['maker_guide' => '1', 'quick_maker' => '1'];
    $this->post($host.'/join/maker', $payload + ['email' => 'ceramics+fixture@gmail.com'])->assertRedirect($host.'/sell');
    $this->get($host.'/sell')->assertOk()->assertSee('href="https://mail.google.com/mail/" target="_blank" rel="noopener noreferrer"', false)
        ->assertSee('Open Gmail')->assertSeeText('Confirm sign-in')->assertSeeText('15 minutes')
        ->assertDontSee('/account/verify/')->assertSeeText('Use a different email');
    $this->post($host.'/join/maker', $payload + ['email' => 'other@gmail.com.example.test'])->assertRedirect($host.'/sell');
    $this->get($host.'/sell')->assertOk()->assertDontSee('mail.google.com')->assertDontSee('gmail.com.example.test/')
        ->assertSeeText('Send another link')->assertSeeText('Use a different email');
    \Illuminate\Support\Facades\Mail::assertSentCount(2);
});

test('export maker Shopify onboarding browser fixtures', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES') !== '1') {
        $this->markTestSkipped('Synthetic browser fixtures are opt-in.');
    }
    $this->withVite();
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets',
        'evergrove_channel.client_id' => 'fixture', 'evergrove_channel.client_secret' => 'fixture-only']);
    $directory = storage_path('framework/testing/marketplace-console');
    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    $host = 'https://marketsandmakers.test';
    $record = function (string $name, string $path) use ($directory, $host) {
        file_put_contents($directory.'/onboarding-'.$name.'.html', $this->get($host.$path)->assertOk()->getContent());
    };
    marketAdminFixture();
    config(['services.google.client_id' => 'fixture', 'services.google.client_secret' => 'fixture',
        'services.google.redirect' => 'https://app.theeverbranch.test/auth/google/callback',
        'marketplace.studio_meta.id' => 'fixture', 'marketplace.studio_meta.secret' => 'fixture']);
    $record('login', '/account?role=maker');
    config(['marketplace.applications' => true, 'marketplace_applications.ai_model' => 'fixture',
        'marketplace_applications.ai_key' => 'fixture', 'marketplace.maker_provider_signup' => false]);
    $founder = Maker::create(['slug' => 'john-collins-moloul', 'name' => 'John Collins', 'city' => 'Greenville', 'story' => 'Local maker', 'status' => 'approved']);
    \Illuminate\Support\Facades\Storage::fake('marketplace_video')->put('welcome.mp4', 'movie');
    MakerVideo::create(['id' => \App\Services\Marketplace\MakerWelcome::VIDEO, 'status' => 'approved', 'maker_id' => $founder->id,
        'format' => 'short', 'title' => 'Welcome to Markets & Makers', 'duration' => 46.6, 'publish_at' => now(),
        'revision' => \App\Services\Marketplace\MakerWelcome::REVISION, 'source_type' => 'video/mp4', 'source_path' => 'original.mp4', 'render_path' => 'welcome.mp4']);
    $record('join', '/join/maker');
    $record('welcome', '/sell');
    \Illuminate\Support\Facades\Mail::fake();
    $this->post($host.'/join/maker', ['email' => 'ceramics+fixture@gmail.com', 'quick_maker' => '1', 'maker_guide' => '1'])
        ->assertRedirect($host.'/sell');
    $record('sent', '/sell');
    $owner = Identity::create(['email' => 'new@market.example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $record('sell', '/sell');
    $record('express', '/sell?start=quick');
    $this->withSession(['marketplace_authenticated_at' => now()->timestamp]);
    $record('expressplus', '/sell?start=quick');
    $this->withSession(['marketplace_authenticated_at' => null]);
    $items = [];
    $files = app(\App\Services\Marketplace\ShopImportFile::class);
    foreach (['Clay cup' => 'ceramics', 'Fir candle' => 'candles', 'Woven napkin' => 'handwoven', 'Garden print' => 'art-prints',
        'Pressed flowers' => 'flowers', 'Silver ring' => 'jewelry', 'Fir garland' => 'holiday', 'Market box' => 'vegetables'] as $title => $image) {
        foreach (['Small' => '12.00', 'Large' => '20.00'] as $option => $price) {
            $item = $files->item($title, $option, $price, 'Handmade', '', '', '');
            $item['photo'] = '/images/marketplace/categories/'.$image.'.jpg';
            $items[] = $item;
        }
    }
    $url = 'https://river.example.test';
    $token = app(\App\Services\Marketplace\ShopIntake::class)->preview($owner, [
        'type' => 'website', 'url' => $url, 'label' => 'river.example.test', 'platform' => 'Shopify',
        'profile' => ['name' => 'River Clay', 'logo' => null, 'city' => 'Easley', 'story' => 'Handmade home goods.'], 'items' => $items,
    ]);
    $record('website', '/sell?preview='.$token);
    $large = [];
    foreach (range(1, 90) as $number) {
        foreach (range(1, $number <= 81 ? 4 : 3) as $size) {
            $large[] = $files->item('Candle '.$number, $size.' oz', '12.00', 'Candles', 'Soy wax', '', '');
        }
    }
    $token = app(\App\Services\Marketplace\ShopIntake::class)->preview($owner, [
        'type' => 'website', 'url' => $url, 'label' => 'river.example.test', 'platform' => 'Shopify',
        'profile' => ['name' => 'River Candle', 'logo' => null], 'items' => $large,
    ]);
    $record('catalog', '/sell?preview='.$token);
    $signing = Str::random(56);
    cache()->put('mm-shopify-handoff:'.hash('sha256', $signing), ['domain' => 'river-clay.myshopify.com', 'staff' => 'fixture'], 60);
    $this->get($host.'/shopify/connect/'.$signing)->assertRedirect($host.'/sell');
    $record('quick', '/sell');
    $this->session(['mm_shopify_link' => null]);
    $signup = $this->post($host.'/sell', ['name' => 'River Clay', 'city' => 'Easley', 'story' => 'Handmade cups',
        'maker_promise' => '1', 'connect_shopify' => '1'])->assertSessionHasNoErrors();
    $maker = Maker::where('name', 'River Clay')->where('status', 'pending')->sole();
    $base = '/maker/'.$maker->id;
    $signup->assertRedirect($host.$base.'/shopify/setup');
    $record('another', '/sell?start=another');
    $record('setup', $base.'/shopify/setup');
    $record('bring', $base.'/bring');

    // Synthetic Shopify handoff and source snapshot. No store access or network requests.
    $domain = 'river-clay.myshopify.com';
    $handle = Str::random(56);
    cache()->put('mm-shopify-handoff:'.hash('sha256', $handle), ['domain' => $domain, 'staff' => 'fixture'], 60);
    $record('agreement', '/shopify/connect/'.$handle);
    $receipt = ChannelAgreement::accept($maker, $owner->id, $domain, ['agreement_store' => $domain,
        'agreement_digest' => ChannelAgreement::digest(), 'data_agreement' => '1'], [], true);
    $store = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $maker->id,
        'status' => 'preview', 'uuid' => Str::uuid(), 'payload' => [...$receipt, 'domain' => $domain,
            'private_preview' => true, 'maker_id' => $maker->id, 'owner_id' => $owner->id, 'installed_at' => now()->timestamp]]);
    foreach (['101' => ['Sage', 4], '102' => ['Ocean', 0]] as $variant => [$color, $quantity]) {
        ChannelVariant::create(['maker_id' => $maker->id, 'channel_installation_id' => $store->id,
            'shop_domain' => $domain, 'variant_id' => (string) $variant, 'product_id' => '100',
            'title' => 'Speckled stoneware cup', 'visible' => false, 'checked_at' => now(),
            'snapshot' => ['option' => $color, 'price_cents' => 1800, 'available' => $quantity > 0,
                'photo' => '/images/marketplace/categories/ceramics.jpg',
                'seller_reference' => ChannelVariant::sealedReference(['sellableOnlineQuantity' => $quantity], ['shopify-1' => 'Pottery'])]]);
    }
    $record('connected', $base.'/shopify/setup');
    $record('sources', $base.'/bring?store='.$store->id);
    $url = $host.$base.'/bring';
    $this->post($url.'/preview', ['source' => 'shopify', 'store' => $store->id])->assertRedirect($url);
    $record('picker', $base.'/bring');
    $draft = Operation::where('kind', 'mm_bring_draft')->sole();
    $this->post($url.'/save', ['revision' => $draft->result['revision'], 'selected' => ['101'], 'next' => 'review'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($draft->fresh()->result['selected'])->toBe(['101']);
    $record('saved', $base.'/bring');
    $record('review', $base.'/bring?review=1');
    $maker->update(['status' => 'approved']);
    $record('approved', $base.'/bring?review=1');
    foreach (['Vase', 'Pitcher', 'Planter', 'Dinner plate', 'Pasta bowl'] as $i => $title) {
        ChannelVariant::create(['maker_id' => $maker->id, 'channel_installation_id' => $store->id,
            'shop_domain' => $domain, 'variant_id' => (string) (201 + $i), 'product_id' => (string) (200 + $i),
            'title' => $title, 'visible' => false, 'checked_at' => now(),
            'snapshot' => ['option' => 'Natural', 'price_cents' => 2400, 'available' => true,
                'seller_reference' => ChannelVariant::sealedReference(['sellableOnlineQuantity' => 2], ['shopify-1' => 'Pottery', 'shopify-2' => 'Gifts'])]]);
    }
    $record('collection', $base.'/bring');

    // The welcome opens over the maker's real dashboard. The imported shop stays private.
    $new = Identity::create(['email' => 'first-shop@example.test', 'preferred_workspace' => 'maker', 'active' => true]);
    $this->withSession(['marketplace_identity' => $new->id, 'mm_shopify_link' => null]);
    $source = ['type' => 'website', 'url' => $url, 'label' => 'river.example.test', 'platform' => 'Shopify',
        'profile' => ['name' => 'River & Pine', 'logo' => null], 'items' => $items];
    $token = app(\App\Services\Marketplace\ShopIntake::class)->preview($new, $source);
    $arrival = $this->post($host.'/sell', ['name' => 'River & Pine', 'city' => 'Greenville',
        'story' => 'Small-batch ceramics, textiles and candles for the everyday table.',
        'shop_preview' => $token, 'website' => $url, 'selected' => array_column(array_slice($items, 0, 7, true), 'key'),
        'maker_promise' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $newShop = Maker::where('name', 'River & Pine')->sole();
    $path = '/maker/'.$newShop->id;
    $arrival->assertRedirect($host.$path);
    $record('arrival', $path);
    $record('workspace', $path);
    $record('storefront', $path.'/shop-preview');
    $record('business', $path.'/profile');
    expect(ChannelVariant::where('maker_id', $maker->id)->where('visible', true)->exists())->toBeFalse();
});

test('one account can return to a chosen shop or an urgent organizer date from Watch', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $export = getenv('MARKETPLACE_CONSOLE_FIXTURES') === '1';
    if ($export) {
        $this->withVite();
    }
    $f = marketAdminFixture();
    $owner = $f['identity'];
    $owner->update(['preferred_workspace' => 'maker']);
    $other = Maker::create(['name' => 'Second shop', 'slug' => 'second-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Ceramics']);
    $owner->memberships()->create(['maker_id' => $other->id, 'role' => 'owner', 'active' => true]);
    marketTestSale($f)->update(['status' => 'paid']);
    foreach (range(1, 12) as $i) {
        $date = Market::create(['name' => 'Sunday Market', 'slug' => 'sunday-'.$i, 'status' => 'published',
            'address' => 'Town Square', 'timezone' => 'America/New_York', 'starts_at' => now()->addWeeks($i),
            'ends_at' => now()->addWeeks($i)->addHours(5), 'created_by' => $f['owner']->id]);
        MarketOrganizer::create(['market_id' => $date->id, 'identity_id' => $owner->id, 'status' => 'approved', 'requested_name' => $date->name]);
    }
    VendorAccount::create(['market_id' => $date->id, 'status' => 'confirmed', 'name' => 'Willow Studio',
        'fee_cents' => 3000, 'due_on' => now()->subDays(2)->toDateString(), 'booth' => 'B3', 'accepted_at' => now()]);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $host = 'https://marketsandmakers.test';
    $shop = '/maker/'.$f['maker']->id;
    if ($export) {
        $dir = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        $screens = ['start' => '/shop', 'first' => '/account/home?first=1', 'setting' => '/account',
            'setting-picker' => '/account/home', 'root' => '/'];
        foreach ($screens as $name => $path) {
            file_put_contents($dir.'/home-'.$name.'.html', $this->get($host.$path)->assertOk()->getContent());
        }
    }
    foreach (['maker' => $shop, 'market' => '/organizer', 'customer' => '/stories'] as $role => $path) {
        $choice = ['role' => $role] + ($role === 'maker' ? ['maker_id' => $f['maker']->id] : []);
        $switch = $this->post($host.'/account/home', $choice)->assertRedirect($host.$path);
        $cookie = collect($switch->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $watch = $this->get($host.'/watch')->assertOk()->assertSee('href="'.$host.$path.'"', false);
        $home = $this->get($host.$path)->assertOk();
        $task = null;
        if ($role === 'market') {
            $home->assertSee('data-market-id="'.$date->id.'" data-task="payments"', false);
            $task = $this->get($host.'/organizer/markets/'.$date->id.'/vendors?filter=unpaid')->assertOk()->assertSeeText('Willow Studio');
        } elseif ($role === 'maker') {
            $home->assertSee('data-maker-next="orders"', false);
            $task = $this->get($host.$shop.'?tab=orders&open=1')->assertOk()->assertSeeText('MM-REPORT');
        }
        if ($export) {
            $dir = storage_path('framework/testing/marketplace-console');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/home-'.$role.'-watch.html', $watch->getContent());
            file_put_contents($dir.'/home-'.$role.'.html', $home->getContent());
            if ($task) {
                file_put_contents($dir.'/home-'.$role.'-task.html', $task->getContent());
            }
        }
    }
});

test('a private shop gets working preview links until booth tools and sharing become available', function (): void {
    $shop = marketAdminFixture();
    config(['marketplace.basket_design_preview' => true]);
    $shop['maker']->update(['status' => 'pending']);
    $base = 'https://marketsandmakers.test/maker/'.$shop['maker']->id;
    $public = 'https://marketsandmakers.test/makers/'.$shop['maker']->slug;
    $qr = 'https://marketsandmakers.test/invite/booth/'.$shop['maker']->id;
    $this->withSession(['marketplace_identity' => $shop['identity']->id])->get($base.'/audience')
        ->assertOk()->assertSee($base.'/shop-preview')->assertDontSee($public)->assertDontSeeText('Share your shop');
    $this->get($base.'/shop-preview')->assertOk()->assertSeeText('Private preview');
    $this->get($base.'?tab=booth-fees')->assertOk()->assertDontSee($qr)->assertDontSee($base.'/closeout');
    $this->get($qr)->assertNotFound();
    $this->get($base.'/closeout')->assertNotFound();
    $shop['maker']->update(['status' => 'approved']);
    $this->get($base.'/audience')->assertOk()->assertSee($public);
    $this->get($base.'?tab=booth-fees')->assertOk()->assertSee($qr)->assertSee($base.'/closeout');
});

test('the product editor estimates one order without changing custom terms', function () {
    $f = marketAdminFixture();
    $rates = app(MarketplaceRates::class);
    $option = $f['listing'];
    expect($rates->productEstimate($f['maker'], $option)['fees'])
        ->toMatchArray(['marketplace_cents' => 500, 'processing_cents' => 175, 'maker_cents' => 4325]);
    $option->price_cents = 1200;
    expect($rates->productEstimate($f['maker'], $option)['fees'])
        ->toMatchArray(['marketplace_cents' => 120, 'processing_cents' => 61, 'maker_cents' => 1019]);
    \App\Models\Marketplace\RateAgreement::create(['scope_key' => 'listing:'.$option->id, 'kind' => 'fixed',
        'value' => 125, 'version' => 1, 'terms' => 'Fixture terms']);
    expect($rates->productEstimate($f['maker'], $option)['fees'])
        ->toMatchArray(['marketplace_cents' => 125, 'processing_cents' => 0, 'maker_cents' => 1075]);
});

test('makers add separately priced variants atomically without exposing new items or copying inventory', function () {
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $original = $f['listing'];
    $original->update(['variant_label' => 'Oat', 'stock_quantity' => 12]);
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $site = 'https://marketsandmakers.test';
    $post = $site.'/maker/'.$maker->id.'/listings';
    $data = $original->only(['title', 'description', 'variant_label', 'category']) + [
        'listing_id' => $original->id, 'price' => '50.00', 'shipping' => 1,
        'additional_variants' => [['label' => 'Sand', 'price' => '45.50'], ['label' => 'Moss', 'price' => '52.00']],
    ];
    $this->post($post, $data)->assertRedirect()->assertSessionHasNoErrors();
    $options = $maker->listings()->orderBy('id')->get();
    expect($options)->toHaveCount(3)
        ->and($options->pluck('variant_family_id')->unique()->all())->toBe([$original->id])
        ->and($options->pluck('price_cents')->all())->toBe([5000, 4550, 5200])
        ->and($options->pluck('stock_quantity')->map(fn ($n) => (int) $n)->all())->toBe([12, 0, 0])
        ->and($options->pluck('status')->all())->toBe(['approved', 'pending', 'pending']);
    $this->get($site.'/products/'.$original->slug)->assertOk()->assertDontSee($options[1]->slug);
    $this->post($post, $data)->assertSessionHasErrorsIn('listing', 'variant_label');
    expect($maker->listings()->count())->toBe(3);
    $options[1]->update(['status' => 'approved']);
    $this->get($site.'/products/'.$original->slug)->assertOk()->assertSee('Sand · $45.50')->assertDontSee($options[2]->slug);
    expect(Listing::publiclyVisible()->onePerProduct()->count())->toBe(1);
    $this->get($site.'/maker/'.$maker->id.'?tab=products')->assertOk()->assertSee('data-add-variant')->assertSee('Moss');
    $this->post($post, ['additional_variants' => [['label' => ' OAT ', 'price' => '12.00']]] + $data)
        ->assertSessionHasErrorsIn('listing', 'variant_label');
    $this->post($post, ['additional_variants' => [['label' => 'New', 'price' => '-1']]] + $data)
        ->assertSessionHasErrorsIn('listing', 'additional_variants.0.price');
    $original->update(['shopify_variant_gid' => 'gid://shopify/ProductVariant/42']);
    $this->post($post, ['additional_variants' => [['label' => 'New', 'price' => '12']]] + $data)
        ->assertSessionHasErrorsIn('listing', 'additional_variants');
    expect($maker->listings()->count())->toBe(3);
});

test('new listing retries keep a single family and private draft variant photos have independent lifetimes', function () {
    $f = marketAdminFixture();
    $maker = $f['maker'];
    $this->withSession(['marketplace_identity' => $f['identity']->id]);
    $url = 'https://marketsandmakers.test/maker/'.$maker->id.'/listings';
    $data = ['title' => 'Studio tumbler', 'category' => 'Pottery', 'description' => 'Thrown by hand', 'price' => '18.00',
        'variant_label' => 'Small', 'shipping' => 1, 'additional_variants' => [['label' => 'Large', 'price' => '22']]];
    $create = $data + ['submission_id' => (string) Str::uuid(), 'image_urls' => 'https://example.test/photo.jpg'];
    $this->post($url, $create)->assertStatus(303);
    $this->post($url, $create)->assertStatus(303);
    expect($maker->listings()->where('title', 'Studio tumbler')->count())->toBe(2);
    $create['additional_variants'][0]['price'] = '23';
    $this->post($url, $create)->assertSessionHasErrorsIn('listing', 'submission_id');
    \Illuminate\Support\Facades\Storage::fake('local');
    $draft = ['draft_request' => (string) Str::uuid(), 'listing_action' => 'draft',
        'photos' => [\Illuminate\Http\UploadedFile::fake()->image('tumbler.png')]] + $data;
    $this->post($url, $draft)->assertRedirect()->assertSessionHasNoErrors();
    $drafts = $maker->listings()->where('status', 'draft')->get();
    expect($drafts)->toHaveCount(2)->and($drafts[0]->images)->not->toBe($drafts[1]->images);
    foreach ($drafts as $item) {
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($item->images[0]);
    }
});

test('opens the exact story variant and retrieves the saved market and product on the shopper account', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES') === '1') {
        $this->withVite();
        $path = storage_path('framework/testing/marketplace-console/story-finds');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
    }
    config(['marketplace.story_autoplay' => false, 'marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $site = 'https://marketsandmakers.test';
    ['maker' => $maker, 'identity' => $owner, 'listing' => $large] = marketAdminFixture();
    $viewer = Identity::create(['email' => 'reader@stories.test', 'active' => true]);
    $event = Market::create(['name' => 'Saturday gathering', 'slug' => 'gathering', 'status' => 'published',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'timezone' => 'America/New_York', 'address' => 'Easley, SC', 'created_by' => 1]);
    $event->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'B4']);
    $large->update(['title' => 'Cobalt cup', 'slug' => 'blue-cup', 'variant_label' => 'Large', 'variant_family_id' => $large->id, 'stock_quantity' => 2,
        'price_cents' => 3100, 'images' => ['/images/marketplace/categories/ceramics.jpg']]);
    $large->replicate()->fill(['slug' => 'small-cup', 'variant_label' => 'Small', 'price_cents' => 1900])->save();
    \Illuminate\Support\Facades\Storage::fake('marketplace_video')->put('test.mp4', 'local example');
    $video = MakerVideo::create(['maker_id' => $maker->id, 'title' => 'A morning in the studio', 'format' => 'short', 'status' => 'approved',
        'publish_at' => now()->subMinutes(3), 'revision' => 1, 'source_type' => 'video/mp4', 'source_path' => 'raw.mp4', 'render_path' => 'test.mp4']);
    $video->tags()->create(['product_key' => 'marketplace:'.$large->id, 'label' => 'Cup']);
    foreach (['Meet me at the market this weekend.' => ['event' => $event->id],
        'Discover how the glaze changes in the kiln.' => ['video_ref' => $video->id.':1']] as $body => $link) {
        CommunityEntry::create(['identity_id' => $owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'maker', 'maker_id' => $maker->id,
            'public_name' => $maker->name, 'body' => $body, 'status' => 'published', 'published_at' => now(), 'story_context' => ['format' => 'update'] + $link]);
    }
    $feed = $this->withSession(['marketplace_identity' => $viewer->id])->get($site.'/stories')->assertOk()->assertSee('Cobalt cup · Large')->assertSee('Booth B4');
    $actions = $feed->viewData('posts');
    $product = $actions->where('kind', 'video')->sole()['action'];
    $date = $actions->where('kind', 'community')->firstWhere('action.kind', 'date')['action'];
    $cup = $this->get($product['url'])->assertOk()->assertSee('Small · $19.00')->assertSee('/products/small-cup');
    $variant = $this->get($site.'/products/small-cup')->assertOk()->assertSee('Large · $31.00')->assertSessionMissing('marketplace_cart');
    $this->postJson($product['save'], ['selected' => 1])->assertOk()->assertExactJson(['selected' => true]);
    $this->postJson($date['save'])->assertOk()->assertExactJson(['selected' => true]);
    $markets = $this->get($site.'/account/my-markets')->assertOk()->assertSee($event->name);
    $favorites = $this->get($site.'/account/favorites?view=saved')->assertOk()->assertSee('Cobalt cup');
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $this->assertDatabaseCount('marketplace_product_preferences', 1);
    $this->assertDatabaseHas('marketplace_product_preferences', ['listing_id' => $large->id, 'kind' => 'saved']);
    if (isset($path)) {
        foreach (compact('feed', 'cup', 'variant', 'markets', 'favorites') as $name => $response) {
            \Illuminate\Support\Facades\File::put($path.'/'.$name.'.html', $response->getContent());
        }
    }
});
