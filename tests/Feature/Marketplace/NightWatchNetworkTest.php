<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\NightWatchMetrics;
use App\Services\Marketplace\NightWatchNetwork;
use App\Services\Marketplace\NightWatchSignup;
use App\Services\Marketplace\NightWatchWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-30 16:00 UTC'));
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations/hq/night-watch';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'email' => 'owner@example.test']);
    $this->other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->member = Identity::create(['email' => $this->owner->email, 'active' => true]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.operator_user_ids' => [$this->owner->id, $this->other->id], 'marketplace.checkout_provider' => 'shopify',
        'marketplace_watch.owner_id' => $this->owner->id, 'marketplace_watch.member_id' => $this->member->id,
        'marketplace_watch.test_maker_ids' => [], 'marketplace_watch.measure' => true, 'marketplace_watch.ai' => false,
        'marketplace_watch.urgent' => false, 'marketplace_watch.daily' => false, 'marketplace.timezone' => 'America/New_York',
        'marketplace.stripe_platform.live' => true, 'marketplace.stripe_platform.account_id' => 'acct_network']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    $this->withoutVite();
    $this->shop = fn ($name, $days, $status = 'approved') => Maker::create(['name' => $name, 'slug' => Str::slug($name),
        'story' => 'Handmade', 'city' => 'Easley', 'status' => $status, 'created_at' => now()->subDays($days),
        'approved_at' => $status === 'approved' ? now()->subDays($days)->addHour() : null]);
    $this->market = fn ($name, $days, $extras = []) => Market::create($extras + [
        'name' => $name, 'slug' => Str::slug($name).'-'.$days, 'kind' => 'market', 'address' => '1 Main St, Easley, SC 29640',
        'timezone' => 'America/New_York', 'status' => 'published', 'created_by' => $this->owner->id, 'created_at' => now()->subDays(18),
        'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHours(5)]);
    $this->roster = fn ($shop, $market, $status = 'approved') => DB::table('marketplace_market_makers')->insert([
        'market_id' => $market->id, 'maker_id' => $shop->id, 'status' => $status, 'notes' => 'Private roster note',
        'created_at' => now()->subDays(2), 'updated_at' => now()->subDay()]);
});

it('reserves the network and new maker milestones for the verified owner and omits private order details', function () {
    $this->partialMock(MarketplaceStripePlatform::class, fn ($mock) => $mock->shouldReceive('enabled')->andReturn(true));
    $market = ($this->market)('Saturday on Main', 3);
    $second = ($this->market)('Riverwalk Makers Market', 4);
    $shops = [];
    foreach (['Copper Fern', 'River Clay Studio', 'Morning Light', 'Blue Ridge Bakes', 'Wildwood Prints', 'Sage Textiles', 'Mountain Honey'] as $i => $name) {
        $age = 14 - 2 * $i;
        $shop = $shops[] = ($this->shop)($name, $age, $i === 6 ? 'pending' : 'approved');
        if ($i < 4) {
            ($this->roster)($shop, $market);
        }
        if ($i >= 2 && $i < 6) {
            ($this->roster)($shop, $second);
        }
        if ($i < 5) {
            Listing::create(['maker_id' => $shop->id, 'slug' => 'item-'.$i, 'title' => 'Handmade', 'category' => 'Art',
                'description' => 'Studio find', 'price_cents' => 2400, 'images' => [], 'created_at' => now()->subDays($age)->addMinutes(4 + $i)]);
        }
        $start = now()->subDays($age)->subMinutes(8);
        Audit::create(['action' => NightWatchSignup::ACTION, 'created_at' => $start,
            'details' => ['verified' => $start->copy()->addMinute()->timestamp, 'submitted' => $start->copy()->addMinutes(8)->timestamp]]);
        Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_watch_day', 'subject_id' => (int) now()->subDays(6 - $i)->format('Ymd'),
            'status' => 'recorded', 'payload' => ['visits' => 29 + 4 * $i, 'bags' => 5 + $i, 'minutes' => [], 'pages' => [
                'Home' => ['views' => 35 + 5 * $i, 'link' => 8 + $i],
                'Maker signup' => ['views' => 5 + $i, 'join' => 2 + $i],
                'Maker Plus' => ['views' => 9 + $i, 'plus' => 2],
                'Maker / copper-fern' => ['views' => 6 + $i, 'bag' => 2],
                'Market / saturday-on-main-3' => ['views' => 10 + $i, 'link' => $i],
            ]]]);
    }
    Audit::create(['action' => NightWatchSignup::ACTION, 'created_at' => now()->subDays(4), 'details' => []]);
    Audit::create(['action' => NightWatchSignup::ACTION, 'created_at' => now()->subHour(), 'details' => []]);
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $store = Store::create(['tenant_id' => $tenant->id, 'host' => config('marketplace.host'), 'name' => 'Market', 'verified_at' => now()]);
    $merchant = ['stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $tenant->id,
        'account_id' => 'acct_network', 'livemode' => true, 'platform_fingerprint' => app(MarketplaceStripePlatform::class)->fingerprint()];
    $checkout = Checkout::create(['provider' => 'stripe', 'uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', 'network'),
        'group_key' => 'shipping', 'status' => 'paid', 'expires_at' => now(), 'paid_at' => now()->subHour(),
        'provider_payment_ref' => 'pi_network', 'provider_order_gid' => 'cs_network', 'provider_session_ref' => 'cs_network',
        'provider_cart' => ['payment_intent_id' => 'pi_network'], 'snapshot' => ['merchant' => $merchant]]);
    $order = Order::create(['provider' => 'stripe', 'checkout_id' => $checkout->id, 'provider_order_gid' => 'cs_network',
        'number' => 'MM-NETWORK', 'customer' => ['email' => 'buyer@example.test'], 'email_hash' => hash('sha256', 'buyer@example.test'),
        'group_key' => 'shipping', 'merchandise_cents' => 2400, 'total_cents' => 2400,
        'currency' => 'USD', 'status' => 'paid', 'test_mode' => false, 'shipping_allocated_at' => now()]);
    $line = $order->lines()->create(['maker_id' => $shops[0]->id, 'listing_id' => Listing::first()->id, 'provider_line_gid' => 'li_network',
        'title' => 'Cup', 'quantity' => 1, 'rate_id' => 1, 'unit_price_cents' => 2400, 'maker_unit_cents' => 2019]);
    LedgerEntry::create(['maker_id' => $shops[0]->id, 'order_line_id' => $line->id, 'source_key' => 'sale:'.$line->id,
        'kind' => 'merchandise', 'amount_cents' => 2019]);

    expect(app(NightWatchMetrics::class)->snapshot(30))->not->toHaveKey('growth');
    $this->getJson($this->hq.'/activity')->assertUnauthorized()->assertJsonMissingPath('growth');
    $page = $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('data-tab="growth"', false)
        ->assertSee('network.js')->assertSee('growth.js')
        ->assertDontSee('buyer@example.test')->assertDontSee('Private roster note')->assertDontSee('pi_network');
    $report = $this->getJson($this->hq.'/activity')->assertOk()->assertJsonCount(9, 'growth.network.nodes')
        ->assertJsonCount(8, 'growth.network.links')->assertJsonPath('growth.milestones.current.shops', 7)
        ->assertJsonPath('growth.milestones.current.first_product', 5)->assertJsonPath('growth.milestones.current.first_sale', 1)
        ->assertJsonPath('growth.signups.current.abandoned', 1)->assertJsonPath('growth.signups.current.pending', 1)
        ->assertJsonPath('growth.network.nodes.0.events.2026-12-30.Orders', 1);
    expect($page->viewData('data')['growth'])->toEqual($report->json('growth'));
    if (getenv('NIGHT_WATCH_GROWTH_EXPORT')) {
        file_put_contents(storage_path('framework/night-watch-growth.html'), $page->getContent());
    }
    $this->actingAs($this->other)->getJson($this->hq.'/activity')->assertForbidden()->assertJsonMissingPath('growth');
    $this->get($this->hq)->assertForbidden()->assertDontSee('Copper Fern');
    config(['marketplace.checkout_provider' => 'everbranch']);
    $this->actingAs($this->owner)->getJson($this->hq.'/activity')->assertForbidden()->assertJsonMissingPath('growth');
    Http::assertNothingSent();
});

it('merges recurring dates at the same location without linking rejected, private, superseded or test records', function () {
    $maker = ($this->shop)('Copper Fern', 6);
    foreach ([4, 1] as $days) {
        Audit::create(['action' => 'maker.approved', 'subject_id' => $maker->id, 'created_at' => now()->subDays($days)]);
    }
    $maker->update(['approved_at' => now()->subDay()]);
    $pending = ($this->shop)('Sunrise', 4, 'pending');
    $fixture = ($this->shop)('Test Fixture', 3);
    config(['marketplace_watch.test_maker_ids' => [$fixture->id]]);
    $first = ($this->market)('Main Market', 3, ['created_at' => now()->subDays(4)]);
    $again = ($this->market)('MAIN  MARKET', 10, ['created_at' => now()->subDays(5), 'address' => '1 MAIN ST, Easley, SC 29640']);
    $elsewhere = ($this->market)('Main Market', 12, ['address' => '2 Oak St, Easley, SC 29640']);
    $hidden = ($this->market)('Hidden', 13, ['status' => 'draft']);
    $superseded = ($this->market)('Past listing', 1, ['superseded_by_market_id' => $first->id]);
    foreach ([$first, $again, $hidden, $superseded] as $date) {
        ($this->roster)($maker, $date);
    }
    ($this->roster)($maker, $elsewhere, 'applied');
    ($this->roster)($fixture, $first);
    ($this->roster)(($this->shop)('Declined', 3, 'rejected'), $first);
    ($this->shop)('Not created yet', -1);

    $network = new NightWatchNetwork(new NightWatchWindow(7, CarbonImmutable::now()));
    $graph = $network->graph();
    expect($network->graph())->toEqual($graph);
    $nodes = collect($graph['nodes'])->keyBy('key');
    expect($nodes)->toHaveCount(4)->and($graph['links'])->toHaveCount(1);
    $link = $graph['links'][0];
    $market = $nodes[$link['market']];
    expect($link['shop'])->toBe('s'.$maker->id)->and($link['dates'])->toHaveCount(2)
        ->and($market['since'])->toBe('2026-12-25')
        ->and(array_column($market['dates'], 'date'))->toBe(['2027-01-02', '2027-01-09'])
        ->and($market['dates'][0]['url'])->toBe(route('marketplace.public.markets.show', $first->slug))
        ->and($market['events']['2026-12-29']['Roster updates'])->toBe(2)
        ->and($nodes['s'.$maker->id]['events']['2026-12-29']['Roster updates'])->toBe(2)
        ->and($nodes['s'.$maker->id]['events']['2026-12-26']['Approved'])->toBe(1)
        ->and($nodes['s'.$maker->id]['events']['2026-12-29'])->not->toHaveKey('Approved')
        ->and($nodes['s'.$maker->id]['page'])->toBe('Maker / copper-fern')
        ->and($nodes['s'.$pending->id]['page'])->toBeNull()
        ->and($nodes['s'.$pending->id]['url'])->toBe(route('marketplace.operator.maker.detail', $pending->id))
        ->and(json_encode($graph))->not->toContain('Private roster note', 'Test Fixture', 'Declined', 'Hidden', 'Past listing', 'Not created yet');
});

it('attributes local-day activity without attaching applications, private conversations or shopper identifiers', function () {
    $window = new NightWatchWindow(7, CarbonImmutable::now());
    $shop = ($this->shop)('River Clay', 12);
    $market = ($this->market)('Riverwalk', 1);
    foreach (['submitted', 'withdrawn', 'draft'] as $status) {
        DB::table('marketplace_maker_applications')->insert(['id' => (string) Str::uuid(), 'market_id' => $market->id,
            'maker_id' => $shop->id, 'revision' => 1, 'status' => $status, 'submission' => 'Confidential application',
            'submitted_at' => $window->from->utc()]);
    }
    DB::table('marketplace_saved_events')->insert(['identity_id' => $this->member->id, 'market_id' => $market->id,
        'saved_at' => '2026-12-30 04:59:00', 'maker_ids' => '[]']);
    $window->recordPaidPlus($shop->id, $window->priorTo, null);
    $window->recordPaidPlus($shop->id, $window->from, null);
    $post = fn ($extra = []) => CommunityEntry::create($extra + ['identity_id' => $this->member->id,
        'request_key' => (string) Str::uuid(), 'public_name' => 'Writer', 'body' => 'Member text',
        'maker_id' => $shop->id, 'actor_kind' => 'maker', 'status' => 'published', 'published_at' => now()]);
    $visible = $post();
    $post(['parent_id' => $visible->id]);
    $post(['market_id' => $market->id, 'maker_id' => null, 'actor_kind' => 'market']);
    $post(['status' => 'pending']);
    $post(['reported_at' => now()]);
    $post(['published_at' => $window->from->subSecond()->utc()]);
    $post(['published_at' => $window->to->addSecond()->utc()]);
    $circle = DB::table('marketplace_circles')->insertGetId(['name' => 'Private group', 'visibility' => 'private',
        'founder_identity_id' => $this->member->id, 'introduction' => 'Notes', 'created_at' => now()]);
    DB::table('marketplace_circle_posts')->insert(['entry_id' => $post()->id, 'circle_id' => $circle]);
    $graph = (new NightWatchNetwork($window))->graph();
    $nodes = collect($graph['nodes'])->keyBy('type');
    expect($graph['links'])->toBe([])
        ->and($nodes['maker']['events'])->toEqual(['2026-12-24' => ['Plus payments' => 1, 'Applications' => 1],
            '2026-12-30' => ['Public posts' => 1]])
        ->and($nodes['market']['events'])->toEqual(['2026-12-24' => ['Applications' => 1], '2026-12-29' => ['Saves' => 1],
            '2026-12-30' => ['Public posts' => 1]])
        ->and($nodes['maker']['latest'])->toBe(now()->timestamp)
        ->and(json_encode($graph))->not->toContain('Confidential', 'Member text', 'Private group', 'identity_id', $this->member->email);
});
