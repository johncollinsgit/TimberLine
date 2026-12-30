<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2026-12-29 16:00:00 UTC'));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.stripe_platform' => ['enabled' => true, 'live' => false, 'account_id' => 'acct_preview'], 'maker_plus_billing.enabled' => false]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortByDesc(fn ($route) => $route->getDomain() === 'marketsandmakers.test') as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->owner = Identity::create(['email' => 'vendor@example.test', 'active' => true]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $this->staff = User::factory()->create();
    $this->shop = Maker::create(['name' => 'Oak Paper', 'slug' => 'oak-paper', 'city' => 'Easley', 'story' => 'Cards', 'status' => 'pending']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id, 'marketplace_authenticated_at' => now()->timestamp]);
    $this->workspace = route('marketplace.public.plus.workspace', $this->shop->id);
    $this->preview = fn () => $this->get($this->workspace)->assertOk()->viewData('marketPreview');
    $this->hosted = function (string $slug, string $address = 'Village Green, Greenville, SC 29601') {
        $market = Market::create(['name' => ucfirst($slug), 'slug' => $slug, 'created_by' => $this->staff->id, 'status' => 'published',
            'address' => $address, 'timezone' => 'America/New_York', 'starts_at' => '2027-01-17 01:00:00', 'ends_at' => '2027-01-17 03:00:00']);
        MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->host->id,
            'requested_name' => $market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
        MarketCall::create(['market_id' => $market->id, 'owner_id' => $this->host->id, 'mode' => 'hosted', 'revision' => 1,
            'details' => ['categories' => 'Paper', 'fee' => 'Terms for vendors'], 'closes_at' => '2027-01-08 22:00:00']);

        return $market;
    };
});

it('offers up to two distinct nearby options with one public closing time and no private planner data', function () {
    $first = ($this->hosted)('north');
    ($this->hosted)('repeat')->update(['name' => $first->name]);
    ($this->hosted)('south');
    ($this->hosted)('east');
    $this->shop->update(['city' => 'eAsLey, South Carolina']);
    $rows = ($this->preview)();
    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe(['id' => $first->id, 'name' => 'North', 'city' => 'Greenville, SC', 'slug' => 'north',
            'date' => 'Sat, Jan 16', 'deadline' => 'Jan 8, 5:00 pm EST', 'category' => null])
        ->and($rows[1]['name'])->toBe('South')
        ->and($rows[1]['deadline'])->toBeNull();
    $this->get($this->workspace)->assertOk()->assertSee('data-plus-markets', false)
        ->assertSeeText('3 markets near Easley, SC')->assertSeeText('Within 25 miles · Next 4 months')
        ->assertSee('href="'.route('marketplace.public.markets.show', 'north').'"', false)
        ->assertSee('href="'.route('marketplace.public.markets.show', 'south').'"', false)
        ->assertDontSee('Terms for vendors')->assertDontSee('data-plus-area-empty', false);
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->workspace)->assertNotFound();
    Http::assertNothingSent();
});

it('prioritizes an exact hosted category for this owner without guessing from shop prose or another owner', function () {
    $near = ($this->hosted)('neighborhood', 'Depot, Easley, SC');
    MarketCall::findOrFail($near->id)->update(['details' => ['categories' => 'Glass, Ceramics']]);
    ($this->hosted)('paper');
    $this->shop->update(['story' => 'Paper', 'private_details' => ['application_details' => [
        8300 => ['category' => 'Paper'],
    ]]]);
    $this->get($this->workspace)->assertOk()->assertViewHas('marketPreview.0.name', 'Neighborhood')
        ->assertViewHas('marketPreview.1.category', null)->assertDontSeeText('· Paper');
    $this->shop->update(['private_details' => ['application_details' => [$this->owner->id => ['category' => 'paper']]]]);
    $this->get($this->workspace)->assertOk()->assertViewHas('marketPreview.0.name', 'Paper')
        ->assertViewHas('marketPreview.0.category', 'Paper')->assertSeeText('· Greenville, SC · Paper')
        ->assertDontSee('Terms for vendors')->assertDontSee('Ceramics');
    Http::assertNothingSent();
});

it('keeps unopened vendor calls and dates beyond the four-month window out of the preview', function () {
    $this->shop->update(['city' => 'Greer, SC']);
    ($this->hosted)('distant')->update(['starts_at' => '2027-09-10 13:00:00', 'ends_at' => '2027-09-10 18:00:00']);
    $source = json_decode(file_get_contents(resource_path('data/marketplace/southeast-2027-spring.json')), true, flags: JSON_THROW_ON_ERROR);
    $date = collect($source['events'])->firstWhere('source_key', 'greer-core:2027-04-18');
    $market = Market::create(['name' => $date['name'], 'slug' => 'greer', 'created_by' => $this->staff->id,
        'address' => $date['address'], 'timezone' => $date['timezone'], 'status' => 'published',
        'starts_at' => Carbon::parse($date['starts_at'], $date['timezone'])->utc(), 'ends_at' => Carbon::parse($date['ends_at'], $date['timezone'])->utc()]);
    MarketSource::create(['market_id' => $market->id, 'source_key' => $date['source_key'], 'source_url' => $date['source_url'],
        'content_hash' => hash('sha256', 'greer'), 'verified_on' => $date['verified_on'], 'latitude' => $date['latitude'], 'longitude' => $date['longitude']]);
    $this->get($this->workspace)->assertOk()->assertViewHas('marketPreview', [])->assertViewHas('previewArea.total', 0)
        ->assertSee('data-plus-area-empty', false)->assertSeeText('No new matches within 25 miles of Greer, SC')
        ->assertSeeText('Browse all markets')->assertDontSee('Distant')->assertDontSee($date['name']);
    $this->travelTo(Carbon::parse('2027-01-29 12:00:00 UTC'));
    $this->get($this->workspace)->assertOk()->assertViewHas('previewArea.total', 1)
        ->assertSeeText('1 market near Greer, SC')->assertSee($date['name'])->assertDontSee('Distant');
    Http::assertNothingSent();
});

it('omits uncertain locations, distant venues, canceled dates, expired calls and nonpublic listings', function () {
    ($this->hosted)('remote', 'Main Street, Asheville, NC');
    ($this->hosted)('unknown', 'Main Street');
    ($this->hosted)('draft')->update(['status' => 'draft']);
    $closed = ($this->hosted)('closed');
    MarketCall::find($closed->id)->update(['closes_at' => now()]);
    ($this->hosted)('replaced')->update(['superseded_by_market_id' => $closed->id]);
    $cancelled = ($this->hosted)('cancelled');
    app(MarketNotices::class)->save('market:'.$cancelled->id, $cancelled->id, [
        'notice_text' => 'Rain cancellation', 'notice_type' => 'cancelled', 'notice_keep_closed' => true,
    ], false);
    expect(($this->preview)())->toBe([]);
    ($this->hosted)('local');
    foreach (['', 'Salem', 'Greenville, TX'] as $town) {
        $this->shop->update(['city' => $town]);
        expect(($this->preview)())->toBe([]);
        $this->get($this->workspace)->assertOk()->assertViewHas('previewArea.town', null)
            ->assertSeeText('We couldn’t match your town')->assertSeeText('Browse all markets')
            ->assertDontSee('data-plus-markets', false);
    }
});

it('keeps reviewed guide deadlines gated and only points to matches on the active planner page', function () {
    $source = json_decode(file_get_contents(resource_path('data/marketplace/southeast-2027-spring.json')), true, flags: JSON_THROW_ON_ERROR);
    $date = collect($source['events'])->firstWhere('source_key', 'spring-jubilee:2027-04-03');
    $market = Market::create(['name' => $date['name'], 'slug' => 'jubilee', 'created_by' => $this->staff->id,
        'address' => $date['address'], 'timezone' => $date['timezone'], 'status' => 'published',
        'starts_at' => Carbon::parse($date['starts_at'], $date['timezone'])->utc(), 'ends_at' => Carbon::parse($date['ends_at'], $date['timezone'])->utc()]);
    MarketSource::create(['market_id' => $market->id, 'source_key' => $date['source_key'], 'source_url' => $date['source_url'],
        'content_hash' => hash('sha256', 'jubilee'), 'verified_on' => $date['verified_on'], 'latitude' => $date['latitude'], 'longitude' => $date['longitude']]);
    expect(($this->preview)())->toBe([['id' => $market->id, 'name' => $date['name'], 'city' => 'Pendleton, SC', 'slug' => 'jubilee',
        'date' => 'Sat, Apr 3', 'deadline' => null, 'category' => null]]);

    $return = $this->workspace.'?checkout=return';
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '0')->assertDontSee('Dec 31');
    $uuid = (string) Str::uuid();
    $metadata = ['maker_plus' => $uuid, 'maker_id' => (string) $this->shop->id, 'maker_plus_offer' => 'monthly-v2'];
    DB::table(MakerPlusBilling::TABLE)->insert([
        'uuid' => $uuid, 'maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'account_id' => 'acct_preview',
        'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint(), 'livemode' => false, 'api_version' => 'test',
        'price_id' => 'price_preview', 'product_id' => 'prod_preview', 'session_id' => 'cs_preview', 'status' => 'pending',
        'checkout_request' => json_encode(['mode' => 'subscription', 'client_reference_id' => $uuid, 'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata], 'line_items' => [['price' => 'price_preview', 'quantity' => 1]],
            'automatic_tax' => ['enabled' => true]], JSON_THROW_ON_ERROR),
    ]);
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '0')->assertViewHas('marketPreview', [])
        ->assertViewHas('applicationPreview', [])->assertDontSee($date['name']);
    DB::table(MakerPlusBilling::TABLE)->where('uuid', $uuid)->update(['status' => 'active', 'paid_through' => now()->addMonth(),
        'customer_id' => 'cus_preview', 'subscription_id' => 'sub_preview', 'invoice_id' => 'in_preview', 'charge_id' => 'ch_preview']);
    $this->get($return)->assertOk()->assertHeader('X-Maker-Plus-Ready', '1')->assertViewHas('marketPreview.0.deadline', 'Dec 31')
        ->assertSee('href="#opportunity-'.$market->id.'"', false)->assertSee('id="opportunity-'.$market->id.'"', false);
    expect(($this->preview)())->toBe([]);
    $this->get($return.'&tool=tracker')->assertOk()->assertHeader('X-Maker-Plus-Ready', '0')->assertViewHas('marketPreview', []);
    $this->shop->update(['private_details' => ['plus_planner' => [$this->owner->id => ['filters' => ['category' => 'Unrelated']]]]]);
    $this->get($return)->assertOk()->assertViewHas('marketPreview', []);
    Http::assertNothingSent();
});
