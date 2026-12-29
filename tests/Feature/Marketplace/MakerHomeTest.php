<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupAsk;
use App\Models\Marketplace\PickupOffer;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MakerHome;
use App\Services\Marketplace\MakerStats;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\SellerLaunch;
use Illuminate\Database\QueryException;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-12 01:00:00', 'UTC'));
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'makers.test', 'marketplace.timezone' => 'America/New_York']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->home = app(MakerHome::class);
    $this->shop = Maker::create(['name' => 'Creek Soap', 'slug' => 'creek-soap', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Soap bars']);
    $this->market = Market::create(['name' => 'Night Market', 'slug' => 'night', 'status' => 'published', 'address' => 'Market Street',
        'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(3), 'created_by' => 1, 'timezone' => 'America/New_York']);
    $this->order = fn (array $data = []) => Order::create($data + ['checkout_id' => Order::count() + 1, 'provider' => 'stripe', 'provider_order_gid' => Str::uuid(),
        'number' => 'MM-'.Str::random(8), 'customer' => ['email' => 'private@example.test'], 'email_hash' => hash('sha256', 'private@example.test'),
        'group_key' => 'pickup:1', 'merchandise_cents' => 600, 'total_cents' => 600, 'status' => 'paid', 'test_mode' => false]);
    $this->line = fn (Order $order, array $data = []) => $order->lines()->create($data + ['maker_id' => $this->shop->id,
        'listing_id' => 1, 'provider_line_gid' => Str::random(), 'title' => 'Rose soap', 'quantity' => 1, 'unit_price_cents' => 600, 'maker_unit_cents' => 550, 'rate_id' => 1]);
});

it('shows a quiet day without inventing market dates, sales, messages, or neighbors', function () {
    $this->market->makers()->attach($this->shop->id, ['status' => 'applied']);
    Maker::create(['name' => 'Private Shop', 'slug' => 'private', 'status' => 'pending', 'city' => 'Greenville', 'story' => 'New']);
    expect($this->home->forMaker($this->shop))->toMatchArray([
        'market' => null, 'neighbor' => null, 'conversation' => null, 'replies' => 0, 'tasks' => [], 'orders' => 0, 'pickups' => 0,
        'stats' => ['sales' => 0, 'orders' => 0, 'followers' => 0, 'engagement' => 0],
    ]);
});

it('separates future applications from actual appearances and honors active market cancellation notices', function () {
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
    foreach (['submitted', 'offered', 'revision', 'waitlisted', 'withdrawn', 'draft', 'declined', 'confirmed'] as $index => $status) {
        $date = $this->market->replicate();
        $date->fill(['slug' => $status, 'starts_at' => now()->addDays($index + 1), 'ends_at' => now()->addDays($index + 2)])->save();
        MakerApplication::create(['id' => MakerApplication::keyFor($date->id, $this->shop->id),
            'market_id' => $date->id, 'maker_id' => $this->shop->id, 'status' => $status, 'revision' => 1, 'submission' => []]);
        if ($status === 'submitted') {
            $date->makers()->attach($this->shop->id, ['status' => 'approved']);
        }
    }
    DB::transaction(fn () => app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id,
        ['notice_text' => 'Weather closure', 'notice_type' => 'cancelled'], false));
    $home = $this->home->forMaker($this->shop);
    expect($home['market']->slug)->toBe('submitted')
        ->and($home['attending']->pluck('slug')->all())->toBe(['submitted'])
        ->and($home['applied']->pluck('slug')->all())->toBe(['offered', 'revision', 'waitlisted']);
});

it('uses the local market day and a confirmed booth, preferring a fellow vendor to a same-town shop', function () {
    $owned = Maker::create(['name' => 'Sister Shop', 'slug' => 'sister', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Spices']);
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    foreach ([$this->shop, $owned] as $shop) {
        Membership::create(['maker_id' => $shop->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    }
    $this->market->makers()->attach($owned->id, ['status' => 'approved']);
    $town = Maker::create(['name' => 'Town Bread', 'slug' => 'town', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Bread']);
    $fellow = Maker::create(['name' => 'Pine Pots', 'slug' => 'pine', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clay',
        'private_details' => ['do_not_share' => true, 'public_profile' => ['photos' => [(string) Str::uuid() => []]]]]);
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved', 'booth' => 'C7', 'notes' => 'Private roster notes']);
    $this->market->makers()->attach($fellow->id, ['status' => 'approved']);
    $home = $this->home->forMaker($this->shop);
    expect($home['market']->booth)->toBe('C7')->and($home['market']->today)->toBeTrue()
        ->and($home['market']->notes)->toBeNull()->and($home['neighborAtMarket'])->toBeTrue()
        ->and($home['neighbor']->id)->toBe($fellow->id)->and($home['neighbor']->private_details)->toBeNull()
        ->and($home['neighbor']->image_url)->toContain('/makers/pine/');

    $this->market->update(['starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(8)]);
    expect($this->home->forMaker($this->shop)['market']->today)->toBeFalse();
    $this->market->update(['superseded_by_market_id' => 999]);
    $home = $this->home->forMaker($this->shop);
    expect($home['market'])->toBeNull()->and($home['neighborAtMarket'])->toBeFalse()->and($home['neighbor']->id)->toBe($town->id);
});

it('groups paid orders by purchase, omits held or test orders and separates ready pickups from packing', function () {
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
    $attach = fn ($line, $id = null) => EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $id ?? $this->market->id,
        'organizer_assignment_id' => 1, 'organizer_identity_id' => 1, 'status' => 'reserved', 'terms' => [],
        'reminder_at' => now()->subDay(), 'resolve_at' => now()->addDay()]);
    $order = ($this->order)();
    $attach(($this->line)($order, ['quantity' => 2, 'refunded_quantity' => 1, 'discount_cents' => 100]));
    $attach(($this->line)($order));
    $attach(($this->line)(($this->order)(), ['fulfillment_status' => 'ready']));
    $attach(($this->line)(($this->order)()), 999);
    $attach(($this->line)(($this->order)(), ['refunded_quantity' => 1]));
    $attach(($this->line)(($this->order)(), ['fulfilled_at' => now()]));
    $attach(($this->line)(($this->order)(), ['maker_id' => 999]));
    foreach ([['test_mode' => true], ['status' => 'pending'], ['review_required' => true]] as $excluded) {
        $attach(($this->line)(($this->order)($excluded)));
    }
    $attach(($this->line)(($this->order)(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED])));
    ($this->line)(($this->order)(['group_key' => 'shipping', 'created_at' => now()->subDays(7)]));
    $home = $this->home->forMaker($this->shop);
    $packing = $this->home->packingLines($this->shop, $this->market->id)->get();
    expect($packing)->toHaveCount(2)->and($packing->pluck('order_id')->unique()->all())->toBe([$order->id])
        ->and($this->home->packingLines($this->shop, 999)->exists())->toBeFalse();
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    expect($this->home->packingLines($this->shop, $this->market->id)->exists())->toBeFalse();
    expect($home['orders'])->toBe(4)->and($home['pickups'])->toBe(1)
        ->and($home['tasks'])->toHaveCount(1)->and($home['tasks'][0]['urgent'])->toBeTrue()
        ->and($home['tasks'][0]['url'])->toEndWith('#arrangements')
        ->and($home['stats']['sales'])->toBe(2950)->and($home['stats']['orders'])->toBe(5)
        ->and(json_encode($home))->not->toContain('private@example.test');
});

it('includes real hosted Shopify receipts alongside direct sales but does not count them as packing work', function () {
    foreach ([true, false] as $test) {
        Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $this->shop->id,
            'status' => 'receivable', 'payload' => [], 'result' => ['test' => $test, 'original_units' => 2, 'units' => 1,
                'gross_merchandise_cents' => 1200, 'original_merchandise_cents' => 1100, 'merchandise_cents' => 550]]);
    }
    $home = $this->home->forMaker($this->shop);
    expect($home['stats']['sales'])->toBe(550)->and($home['stats']['orders'])->toBe(1)->and($home['orders'])->toBe(0);
});

it('respects shopper name sharing, counts one follow across owners, and previews only replyable threads', function () {
    $buyer = Identity::create(['email' => 'private@example.test', 'active' => true, 'name' => 'Private Name']);
    DB::table('marketplace_social_people')->insert(['identity_id' => $buyer->id, 'public_name' => 'Fox', 'discoverable' => true]);
    foreach (['a', 'b'] as $name) {
        $owner = Identity::create(['email' => $name.'@example.test', 'active' => true]);
        Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    }
    app(MakerFollows::class)->follow($buyer, $this->shop);
    $chat = app(MakerConversations::class);
    $send = fn ($text, $fromMaker = false) => $chat->send($buyer->id, $this->shop->id, $fromMaker, ['request_id' => (string) Str::uuid(), 'body' => $text]);
    $send('Will you have rose soap?');
    $home = $this->home->forMaker($this->shop);
    expect($home['replies'])->toBe(1)->and($home['stats']['followers'])->toBe(1)
        ->and($home['conversation']['name'])->toBeNull()->and($home['conversation']['excerpt'])->toBe('Will you have rose soap?')
        ->and(json_encode($home))->not->toContain('Private Name', 'private@example.test', 'Fox');
    $chat->follow($buyer->id, $this->shop->id)->update(['share_name' => true]);
    $send('Yes', true);
    expect($this->home->forMaker($this->shop)['replies'])->toBe(0);
    $send('Thanks! Email me at private@example.test');
    $home = $this->home->forMaker($this->shop);
    expect($home['conversation']['name'])->toBe('Fox')->and($home['stats']['engagement'])->toBe(2)
        ->and($home['conversation']['excerpt'])->not->toContain('private@example.test');
    $chat->stop($buyer->id, $this->shop->id);
    expect($this->home->forMaker($this->shop)['conversation'])->toBeNull();
});

it('routes a requested revision to this shop and prioritizes an urgent vendor hold over the duplicate application', function () {
    $host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $market = $this->market;
    MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $market->id, 'requested_name' => 'Market', 'status' => 'approved']);
    MarketCall::create(['market_id' => $market->id, 'owner_id' => $host->id, 'revision' => 1, 'mode' => 'hosted', 'details' => []]);
    $app = MakerApplication::create(['id' => MakerApplication::keyFor($market->id, $this->shop->id),
        'market_id' => $market->id, 'maker_id' => $this->shop->id, 'revision' => 1, 'status' => 'revision', 'submission' => []]);
    $home = $this->home->forMaker($this->shop);
    expect($home['tasks'][0]['url'])->toEndWith('/markets/'.$market->id.'/apply?maker='.$this->shop->id);
    $app->update(['status' => 'draft']);
    expect($this->home->forMaker($this->shop)['tasks'][0]['label'])->toContain('Finish your application');
    MarketCall::where('market_id', $market->id)->update(['closes_at' => now()->subMinute()]);
    expect($this->home->forMaker($this->shop)['tasks'])->toBe([]);
    $app->update(['status' => 'offered']);
    $account = VendorAccount::create(['market_id' => $market->id, 'maker_id' => $this->shop->id, 'name' => $this->shop->name,
        'fee_cents' => 5000, 'accepted_at' => now(), 'hold_until' => now()->addHour(), 'details' => ['forms' => ['permit' => 'needed']]]);
    $home = $this->home->forMaker($this->shop);
    expect($home['tasks'])->toHaveCount(1)->and($home['tasks'][0]['urgent'])->toBeTrue()->and($home['tasks'][0]['url'])->toBe($account->privateUrl());
    $account->update(['status' => 'confirmed', 'paid_cents' => 5000]);
    expect($this->home->forMaker($this->shop)['tasks'][0]['label'])->toContain('forms');
    $host->update(['active' => false]);
    expect($this->home->forMaker($this->shop)['tasks'])->toBe([]);
});

it('keeps customer conversations on the selected active owner page only', function () {
    $owner = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $shopOwner = Identity::create(['email' => 'creek-owner@example.test', 'active' => true]);
    Membership::create(['identity_id' => $shopOwner->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $other = Maker::create(['name' => 'Other shop', 'slug' => 'other', 'city' => 'Anderson', 'story' => 'Pots', 'status' => 'approved']);
    $buyer = Identity::create(['email' => 'guest@example.test', 'active' => true]);
    app(MakerFollows::class)->follow($buyer, $this->shop);
    $body = 'Do you make unscented soap?';
    app(MakerConversations::class)->send($buyer->id, $this->shop->id, false, ['request_id' => (string) Str::uuid(), 'body' => $body]);
    $url = 'https://makers.test/maker/';
    $this->get($url.$this->shop->id)->assertForbidden()->assertDontSee($body);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $other->id, 'active' => true, 'role' => 'owner']);
    $this->withSession(['marketplace_identity' => $owner->id])->get($url.$other->id)->assertOk()->assertDontSee($body);
    $this->get($url.$this->shop->id)->assertForbidden()->assertDontSee($body);
    $membership = Membership::create(['identity_id' => $owner->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $page = $this->get($url.$this->shop->id)->assertOk()->assertSeeText($body)->assertDontSee($buyer->email);
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $membership->update(['active' => false]);
    $this->get($url.$this->shop->id)->assertForbidden()->assertDontSee($body);
});

it('keeps requests distinct from paid pickups and drops finished or expired work', function () {
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
    $offer = PickupOffer::create(['maker_id' => $this->shop->id, 'market_id' => $this->market->id, 'listing_id' => 1,
        'kind' => 'resellable', 'accepted_by' => 1, 'active' => true]);
    $ask = PickupAsk::create(['request_key' => (string) Str::uuid(), 'offer_id' => $offer->id, 'identity_id' => 1,
        'quantity' => 1, 'terms_hash' => hash('sha256', 'terms'), 'status' => 'pending', 'expires_at' => now()->addHour()]);
    $line = ($this->line)(($this->order)(), ['fulfilled_at' => now(), 'fulfillment_status' => 'fulfilled']);
    $return = $line->returns()->create(['request_key' => (string) Str::uuid(), 'quantity' => 1, 'status' => 'requested', 'buyer_message' => 'Private return note']);
    $home = $this->home->forMaker($this->shop);
    expect($home['orders'])->toBe(0)->and($home['pickups'])->toBe(0)
        ->and(array_column($home['tasks'], 'label'))->toBe(['Review a return request', 'Answer a pickup request'])
        ->and(json_encode($home))->not->toContain('Private return note');
    $ask->update(['expires_at' => now()->subMinute()]);
    $return->update(['status' => 'declined']);
    expect($this->home->forMaker($this->shop)['tasks'])->toBe([]);
});

it('opens an event packing list, a private composer and a guest storefront from the daily page', function () {
    $this->travelTo(Carbon::parse('2026-12-12 17:00:00', 'UTC'));
    $this->shop->update(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville']);
    $owner = Identity::create(['email' => 'shop@example.test', 'active' => true]);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $url = 'https://makers.test/maker/'.$this->shop->id;
    $this->withSession(['marketplace_identity' => $owner->id]);
    $fixtures = getenv('MARKETPLACE_CONSOLE_FIXTURES');
    if ($fixtures) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/maker-quiet.html', $this->get($url)->assertOk()->getContent());
    }

    $this->market->update(['name' => 'TR Farmers Market', 'address' => 'Trailblazer Park', 'starts_at' => now(),
        'ends_at' => now()->addHours(4)]);
    $this->market->makers()->attach($this->shop->id, ['status' => 'approved', 'booth' => '32']);
    $neighbor = Maker::create(['name' => 'Cedar & Clay', 'slug' => 'cedar-clay', 'status' => 'approved',
        'city' => 'Travelers Rest', 'story' => 'Pottery', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $this->market->makers()->attach($neighbor->id, ['status' => 'approved']);
    $buyer = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    app(MakerFollows::class)->follow($buyer, $this->shop);
    app(MakerConversations::class)->send($buyer->id, $this->shop->id, false, [
        'request_id' => (string) Str::uuid(), 'body' => 'Can you bring a pine candle?',
    ]);
    foreach (range(1, 3) as $index) {
        $line = ($this->line)(($this->order)(), ['title' => 'Pine candle '.$index, 'quantity' => 4, 'refunded_quantity' => 2]);
        EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $this->market->id, 'organizer_assignment_id' => 1,
            'organizer_identity_id' => 1, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now(), 'resolve_at' => now()->addDay()]);
    }
    ($this->line)(($this->order)(['test_mode' => true]), ['title' => 'Test item']);
    $page = $this->get($url)->assertOk()->assertSee('Booth 32')->assertSee('Pack 3 pickups')
        ->assertSee('Post an update')->assertSee('View as visitor')->assertSee('Share their page')
        ->assertSee('Can you bring a pine candle?')->assertDontSee('Your rate agreements')
        ->assertDontSee('id="products"', false)->assertDontSee('id="orders"', false);
    if ($fixtures) {
        file_put_contents($directory.'/maker-today.html', $page->getContent());
    }
    $this->get($url.'?tab=more')->assertOk()->assertSee('Find a tool')->assertSee('Shopify')->assertSee('Profile &amp; markets', false)
        ->assertSeeText('Learn about rewards')->assertSeeText('Preview only · Rewards are off')
        ->assertSeeText('$9.59')->assertSeeText('$10.19')->assertSeeText('Try the rewards calculator')
        ->assertDontSeeText('Budget left this month');
    $this->get($url.'?tab=orders&pack='.$this->market->id)->assertOk()->assertSee('Pine candle 3')
        ->assertSee('Pine candle 1')->assertSee('2 units')->assertDontSee('4 units')->assertDontSee('Test item')->assertDontSee('Can you bring a pine candle?');
    $this->get($url.'?tab=orders&open=1')->assertOk()->assertSee('Pine candle 2')->assertDontSee('Test item');
    $this->get($url.'?tab=orders&pack=999')->assertOk()->assertDontSee('Pine candle');
    $this->get($url.'?tab=agreements')->assertOk()->assertSee('Your rate agreements');
    $this->get('https://makers.test/makers/'.$this->shop->slug.'?visitor=1')->assertOk()
        ->assertSee('visitor=1')->assertDontSee('Remove from Top 8')->assertDontSee('Add to Top 8')
        ->assertDontSee('Can you bring a pine candle?')->assertSessionHas('marketplace_identity', $owner->id);
    $this->get($url)->assertOk()->assertSee('Post an update');
});

describe('maker dashboard priorities', function () {
    beforeEach(function () {
        Http::preventStrayRequests();
        config(['marketplace.basket_design_preview' => true]);
        $this->owner = Identity::create(['email' => 'soap-owner@example.test', 'active' => true]);
        $this->shop->memberships()->create(['identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
        $this->withSession(['marketplace_identity' => $this->owner->id]);
        $this->url = 'https://makers.test/maker/'.$this->shop->id;
    });

    it('packs a later confirmed date, skipping canceled dates and unrelated sellers with the same venue', function () {
        $this->market->makers()->attach($this->shop->id, ['status' => 'approved']);
        $dates = [];
        foreach (['closed', 'replaced', 'unrelated', 'later'] as $day => $slug) {
            $date = $this->market->replicate();
            $date->fill(['slug' => $slug, 'name' => ucfirst($slug).' fair', 'starts_at' => now()->addDays($day + 1),
                'ends_at' => now()->addDays($day + 1)->addHours(4)])->save();
            $dates[$slug] = $date;
            $date->makers()->attach($slug === 'unrelated' ? 999 : $this->shop->id, ['status' => 'approved', 'booth' => 'C7']);
            $order = ($this->order)();
            foreach (['Bar', 'Dish'] as $item) {
                $line = ($this->line)($order, ['title' => ucfirst($slug).' '.$item, 'maker_id' => $slug === 'unrelated' ? 999 : $this->shop->id]);
                EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $date->id, 'organizer_assignment_id' => 1,
                    'organizer_identity_id' => 1, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now(), 'resolve_at' => now()->addWeek()]);
            }
        }
        $dates['replaced']->update(['superseded_by_market_id' => $dates['later']->id]);
        $closed = $dates['closed']->id;
        app(MarketNotices::class)->save('market:'.$closed, $closed, ['notice_text' => 'Storm', 'notice_type' => 'cancelled'], false);

        $home = $this->get($this->url)->assertOk()->assertSee('1 pickup to pack')->assertSee('Later fair · Booth C7')
            ->assertDontSee('Closed fair')->assertDontSee('Replaced fair')->assertDontSee('Unrelated fair')->viewData('home');
        expect($home['next']['url'])->toBe($this->url.'?tab=orders&pack='.$dates['later']->id);
        expect($home['orders'])->toBe(1);
        $this->get($home['next']['url'])->assertOk()->assertSee('Later Bar')->assertSee('Later Dish')
            ->assertDontSee('Unrelated Bar')->assertDontSee('Closed Bar');
        $this->get($this->url.'?tab=orders&pack='.$closed)->assertOk()->assertDontSee('Closed Bar');
        $this->get($this->url.'?tab=orders&open=1')->assertOk()->assertSee('Later Dish')
            ->assertDontSee('Closed Bar')->assertDontSee('Replaced Bar');
    });

    it('sorts real deadlines across dates, omits canceled work, and drops a closed application', function () {
        $host = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
        $entries = [];
        foreach (['canceled', 'first', 'soonest'] as $day => $slug) {
            $date = $this->market->replicate();
            $date->fill(['slug' => $slug, 'name' => ucfirst($slug).' fair', 'starts_at' => now()->addDays($day + 5),
                'ends_at' => now()->addDays($day + 5)->addHours(4)])->save();
            MarketOrganizer::create(['identity_id' => $host->id, 'market_id' => $date->id, 'requested_name' => 'Market', 'status' => 'approved']);
            $entries[$slug] = MarketCall::create(['market_id' => $date->id, 'owner_id' => $host->id, 'revision' => 1,
                'mode' => 'hosted', 'closes_at' => now()->addHours([1, 36, 2][$day]), 'details' => []]);
            MakerApplication::create(['id' => MakerApplication::keyFor($date->id, $this->shop->id),
                'market_id' => $date->id, 'maker_id' => $this->shop->id, 'revision' => 1, 'status' => 'draft', 'submission' => []]);
        }
        $canceled = $entries['canceled']->market_id;
        app(MarketNotices::class)->save('market:'.$canceled, $canceled, ['notice_text' => 'Storm', 'notice_type' => 'cancelled'], false);
        $home = $this->get($this->url)->assertOk()->assertSee('Apply by Dec 11, 10:00 pm EST')
            ->assertSeeInOrder(['Soonest fair', 'First fair'])->assertDontSee('Canceled fair')->viewData('home');
        expect($home['next']['url'])->toEndWith('/markets/'.$entries['soonest']->market_id.'/apply?maker='.$this->shop->id);
        $this->get($home['next']['url'])->assertOk()->assertSee('Soonest fair');
        $entries['soonest']->update(['closes_at' => now()->subMinute()]);
        $this->get($this->url)->assertOk()->assertSee('First fair')->assertDontSee('Soonest fair');
    });

    it('takes a new shop to the first product, then the saved draft photo without showing live metrics', function () {
        config(['evergrove_channel.client_secret' => 'setup-fixture']);
        $this->shop->update(['status' => 'pending']);
        $home = $this->get($this->url)->assertOk()->assertSee('Add your first product')->assertSee('Import from Shopify')
            ->assertSee('Private')->assertDontSee('Net sales')->assertDontSee('Last 7 days')->viewData('home');
        expect($home['next']['url'])->toBe($this->url.'?tab=products&new=1#new-product');
        $this->get($home['next']['url'])->assertOk()->assertSee('listing-photos-new-upload');
        $listing = $this->shop->listings()->create(['status' => 'draft', 'title' => 'Hand soap', 'slug' => 'hand-soap',
            'category' => 'Soap', 'description' => 'Olive oil', 'images' => [], 'price_cents' => 600, 'shipping' => false]);
        $home = $this->get($this->url)->assertOk()->assertSee('Add a product photo')->assertSee('Hand soap')->viewData('home');
        expect($home['next']['url'])->toBe($this->url.'?tab=products&detail=product-'.$listing->id.'#edit-product-'.$listing->id);
        $editor = $this->get(Str::before($home['next']['url'], '#'))->assertOk();
        expect($editor->getContent())->toMatch('/id="edit-product-'.$listing->id.'"\s+open/');
        $listing->update(['images' => ['https://example.test/photo.jpg']]);
        $this->get($this->url)->assertOk()->assertDontSee('Add a product photo')->assertSee('Finish shop setup');
    });

    it('resumes private Shopify selection only for its current owner, and clears it when disconnected', function () {
        config(['evergrove_channel.client_secret' => 'setup-fixture']);
        $this->shop->update(['status' => 'pending']);
        $launch = app(SellerLaunch::class);
        $launch->save($this->shop, $launch->revision([]), $this->owner->id, 'path', fn () => ['path' => 'shopify']);
        $this->get($this->url)->assertOk()->assertSee('Connect Shopify')->assertSee($this->url.'/shopify/setup');
        $domain = 'creek-soap.myshopify.com';
        $receipt = ChannelAgreement::accept($this->shop, $this->owner->id, $domain, ['agreement_store' => $domain,
            'agreement_digest' => ChannelAgreement::digest(), 'data_agreement' => '1'], [], true);
        $store = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->shop->id, 'status' => 'preview',
            'uuid' => Str::uuid(), 'payload' => [...$receipt, 'domain' => $domain, 'private_preview' => true,
                'maker_id' => $this->shop->id, 'owner_id' => $this->owner->id, 'installed_at' => now()->timestamp]]);
        ChannelVariant::create(['maker_id' => $this->shop->id, 'channel_installation_id' => $store->id, 'shop_domain' => $domain,
            'product_id' => '100', 'variant_id' => '101', 'title' => 'Organic soap', 'visible' => false, 'checked_at' => now(),
            'snapshot' => ['price_cents' => 600, 'option' => 'Rose', 'available' => true,
                'seller_reference' => ChannelVariant::sealedReference(['sellableOnlineQuantity' => 4])]]);
        $picker = $this->url.'/bring?store='.$store->id;
        $store->update(['payload' => [...$store->payload, 'catalog_pending' => true]]);
        $this->get($this->url)->assertOk()->assertSee('Check connection')->assertDontSee($picker);
        $store->update(['payload' => [...$store->payload, 'catalog_pending' => false]]);
        $this->get($this->url)->assertOk()->assertSee('Choose your Shopify products')->assertSee($picker)->assertDontSee($domain);
        $pickerPage = $this->get($picker)->assertOk()->assertSee('Organic soap');
        $this->postJson($this->url.'/bring/save', ['initial_store' => $store->id, 'selected' => ['101'],
            'revision' => $pickerPage->viewData('revision')])->assertOk();
        $home = $this->get($this->url)->assertOk()->assertSee('Review your Shopify products')->viewData('home');
        expect($home['next']['url'])->toBe($picker.'&review=1');
        $this->get($home['next']['url'])->assertOk()->assertSee('Organic soap');
        $other = Identity::create(['email' => 'co-owner@example.test', 'active' => true]);
        $this->shop->memberships()->create(['identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
        $this->withSession(['marketplace_identity' => $other->id])->get($this->url)->assertOk()->assertDontSee($picker)->assertDontSee($domain);
        $store->update(['status' => 'revoked']);
        $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->url)->assertOk()
            ->assertDontSee($picker)->assertSee('Connect Shopify');
    });

    it('excludes blocked conversations from the reply count and preview', function () {
        $buyer = Identity::create(['email' => 'guest@example.test', 'active' => true]);
        app(MakerFollows::class)->follow($buyer, $this->shop);
        app(MakerConversations::class)->send($buyer->id, $this->shop->id, false, ['request_id' => (string) Str::uuid(), 'body' => 'Can I get lavender?']);
        $this->get($this->url)->assertOk()->assertSee('Can I get lavender?');
        DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
            'high_id' => $buyer->id, 'high_blocked' => true]);
        $this->get($this->url)->assertOk()->assertDontSee('Can I get lavender?')->assertDontSee('awaiting a reply');
    });

    it('offers a retry instead of a false zero when activity cannot load', function () {
        Exceptions::fake();
        $this->mock(MakerStats::class)->shouldReceive('weeklySummary')->once()
            ->andThrow(new QueryException('sqlite', 'select 1', [], new RuntimeException('Activity unavailable')));
        $this->get($this->url)->assertOk()->assertSee('Try again')->assertSee($this->url)
            ->assertDontSee('$0.00')->assertDontSee('Find your next market');
        Exceptions::assertReported(QueryException::class);
    });

    it('keeps a constant query count across one, twelve and fifty market dates', function () {
        $counts = [];
        foreach (range(1, 50) as $index) {
            $date = $this->market->replicate();
            $date->fill(['slug' => 'market-'.$index, 'starts_at' => now()->addDays($index),
                'ends_at' => now()->addDays($index)->addHours(4)])->save();
            $date->makers()->attach($this->shop->id, ['status' => 'approved']);
            if (! in_array($index, [1, 12, 50], true)) {
                continue;
            }
            $this->get($this->url)->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            try {
                $home = $this->get($this->url)->assertOk()->viewData('home');
                $elapsed = (hrtime(true) - $start) / 1000000;
                expect($home['attending'])->toHaveCount($index);
                $counts[$index] = count(DB::getQueryLog());
                if (getenv('MAKER_HOME_PROFILE')) {
                    fwrite(STDERR, sprintf("%d dates, %d queries, %.1f ms\n", $index, $counts[$index], $elapsed));
                }
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
        expect(array_unique($counts))->toHaveCount(1);
    });
});
