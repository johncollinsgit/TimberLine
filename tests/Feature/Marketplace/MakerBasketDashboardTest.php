<?php

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MakerFollows;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

it('previews the active maker’s actual next pickup and keeps shop tools, replies and packing filters', function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-12 17:00:00', 'UTC'));
    config([
        'marketplace.enabled' => true,
        'marketplace.host' => 'makers.test',
        'marketplace.timezone' => 'America/New_York',
        'marketplace.checkout_provider' => 'shopify',
        'marketplace.basket_design_preview' => false,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);

    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Powdersville',
        'status' => 'approved', 'story' => 'Handmade candles']);
    $owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $maker->id, 'active' => true, 'role' => 'owner']);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $url = 'https://makers.test/maker/'.$maker->id;
    $this->get($url)->assertOk()->assertSee('Post an update')->assertDontSee('mb-maker-start');

    config(['marketplace.basket_design_preview' => true]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
    }
    $quiet = $this->get($url)->assertOk()->assertSee('Find your next market')->assertDontSee('to pack')
        ->assertSee('data-maker-next="discover"', false)->assertDontSee('In the neighborhood');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::put($directory.'/maker-quiet.html', $quiet->getContent());
        $pending = Maker::create(['name' => 'River Clay', 'slug' => 'river-clay', 'city' => 'Easley', 'status' => 'pending', 'story' => 'Pottery']);
        Membership::create(['identity_id' => $owner->id, 'maker_id' => $pending->id, 'active' => true, 'role' => 'owner']);
        File::put($directory.'/maker-new.html', $this->get('https://makers.test/maker/'.$pending->id)->assertOk()->getContent());
    }
    $buyer = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    app(MakerFollows::class)->follow($buyer, $maker);
    app(MakerConversations::class)->send($buyer->id, $maker->id, false, [
        'request_id' => (string) Str::uuid(), 'body' => 'Can you bring a pine candle?',
    ]);
    $this->get($url)->assertOk()->assertSee('1 conversation awaiting a reply')->assertSee('data-maker-next="reply"', false);
    $market = Market::create(['name' => 'TR Farmers Market', 'slug' => 'tr-market', 'status' => 'published',
        'address' => 'Trailblazer Park', 'starts_at' => now(), 'ends_at' => now()->addHours(4),
        'created_by' => $owner->id, 'timezone' => 'America/New_York']);
    $market->makers()->attach($maker->id, ['status' => 'approved', 'booth' => '32']);
    $neighbor = Maker::create(['name' => 'Cedar & Clay', 'slug' => 'cedar-clay', 'status' => 'approved',
        'city' => 'Travelers Rest', 'story' => 'Pottery', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $market->makers()->attach($neighbor->id, ['status' => 'approved']);
    $days = 0;
    foreach (['Winter Makers Fair' => 'approved', 'Village Night Market' => 'submitted', 'Foothills Market' => 'applied', 'Another shop only' => 'other'] as $name => $status) {
        $days += 7;
        $event = $market->replicate();
        $event->fill(['name' => $name, 'slug' => Str::slug($name), 'starts_at' => now()->addDays($days),
            'ends_at' => now()->addDays($days)->addHours(4)])->save();
        if ($status === 'submitted') {
            $submitted = $event;
            MakerApplication::create(['id' => MakerApplication::keyFor($event->id, $maker->id), 'maker_id' => $maker->id,
                'market_id' => $event->id, 'status' => $status, 'revision' => 1, 'submission' => ['answer' => 'Internal answer']]);
        } elseif ($status === 'other') {
            $event->makers()->attach($neighbor->id, ['status' => 'approved']);
        } else {
            $event->makers()->attach($maker->id, ['status' => $status]);
        }
    }
    foreach (range(1, 4) as $index) {
        $order = Order::create(['checkout_id' => $index, 'provider' => 'stripe', 'provider_order_gid' => Str::uuid(),
            'number' => 'MM-'.$index, 'customer' => ['email' => $buyer->email], 'email_hash' => hash('sha256', $buyer->email),
            'group_key' => 'pickup:'.$market->id, 'merchandise_cents' => 600, 'total_cents' => 600,
            'status' => 'paid', 'test_mode' => $index === 4]);
        $line = $order->lines()->create(['maker_id' => $maker->id, 'listing_id' => 1, 'provider_line_gid' => Str::uuid(),
            'title' => 'Pine candle '.$index, 'quantity' => 1, 'unit_price_cents' => 600, 'maker_unit_cents' => 550, 'rate_id' => 1]);
        EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id, 'organizer_assignment_id' => 1,
            'organizer_identity_id' => $owner->id, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now(), 'resolve_at' => now()->addDay()]);
    }

    $page = $this->get($url)->assertOk()->assertSee('data-basket-preview')->assertSee('mb-maker-start')
        ->assertSeeInOrder(['3 pickups to pack', 'Review orders', '1 conversation awaiting a reply', 'Last 7 days'])
        ->assertSee('Net sales')->assertSee('$18.00')->assertSee('Paid orders')->assertSee('Messages received')
        ->assertSee('1 follower')->assertSee('/stats?days=7')->assertSee('My markets')
        ->assertSeeInOrder(['Attending', 'TR Farmers Market', 'Winter Makers Fair', 'Applied', 'Village Night Market', 'Foothills Market'])
        ->assertSee('?tab=markets#market-'.$submitted->id)->assertDontSee('Another shop only')->assertDontSee('Internal answer')
        ->assertSee('3 pickups to pack')->assertSee('Booth 32')->assertSee('Review orders')
        ->assertSee('?tab=orders&pack='.$market->id)->assertSee('New post')->assertSee('View shop')
        ->assertSee('visitor=1')->assertSee('Can you bring a pine candle?')->assertDontSee($buyer->email)
        ->assertSee('Shopify')->assertSee('Finances')->assertSee('Customers')->assertSee('Shop setup');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::put($directory.'/maker.html', $page->getContent());
        config(['marketplace.profile' => 'markets']);
        $tent = $this->get($url)->assertOk()->assertSee('3 pickups to pack')
            ->assertSee('tent/ink.svg')->assertSee('Markets & Makers')->assertDontSee('Maker & Basket');
        File::put(storage_path('framework/testing/basket-review/tent-maker.html'), $tent->getContent());
        config(['marketplace.profile' => null]);
        config(['marketplace.basket_design_preview' => false]);
        File::put($directory.'/before-maker.html', $this->get($url)->assertOk()->getContent());
        config(['marketplace.basket_design_preview' => true]);
    }
    $this->get($url.'?tab=orders&pack='.$market->id)->assertOk()->assertSee('Pine candle 3')->assertDontSee('Pine candle 4');
    $this->get($url.'?tab=markets')->assertOk()->assertSee('id="market-'.$submitted->id.'"', false)->assertSee('Village Night Market');
    $this->get($url.'/stats?days=7')->assertOk()->assertSee('$18.00');
    $thread = $page->viewData('home')['conversation']['url'];
    $this->get($url.'/audience')->assertOk()->assertSee('1 follower')->assertSee($thread);
    $this->get($thread)->assertOk()->assertSee('Can you bring a pine candle?');
    $makerOrders = OrderLine::where('maker_id', $maker->id);
    $makerOrders->update(['fulfillment_status' => 'ready']);
    $this->get($url)->assertOk()->assertSee('3 open orders')->assertSee('?tab=orders&open=1')->assertDontSee('to pack');
    $makerOrders->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->get($url)->assertOk()->assertSee('data-maker-next="reply"', false)->assertSee($thread)->assertDontSee('3 open orders');
    app(MakerConversations::class)->send($buyer->id, $maker->id, true, ['request_id' => (string) Str::uuid(), 'body' => 'Yes, see you soon!']);
    $this->get($url)->assertOk()->assertSee('data-maker-next="market"', false)->assertSee('Market day')
        ->assertDontSee('awaiting a reply')->assertDontSee('Can you bring a pine candle?');
    $extra = $submitted->replicate();
    $extra->fill(['slug' => 'later-date', 'name' => 'Next month', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addHours(4)])->save();
    $extra->makers()->attach($maker->id, ['status' => 'applied']);
    $this->get($url)->assertOk()->assertSeeInOrder(['Show all 3', 'Next month']);
    $this->get($url.'?tab=more')->assertOk()->assertSee('Find a tool')->assertSee('Finances & payouts');
    $this->withSession(['marketplace_identity' => $buyer->id])->get($url)->assertForbidden()->assertDontSee('mb-maker-start');
});
