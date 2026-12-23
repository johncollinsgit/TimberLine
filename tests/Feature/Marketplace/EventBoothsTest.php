<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\PickupOffer;
use App\Models\Marketplace\PickupProgram;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\VendorAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\EventBoothChanges;
use App\Services\Marketplace\EventBooths;
use App\Services\Marketplace\EventPacking;
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\OrderCorrespondence;
use App\Services\Marketplace\OrderUpdateEmails;
use App\Services\Marketplace\VendorRoster;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-10 13:00:00 UTC'));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'market.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.market.test',
        'marketplace-mail.order_updates_enabled' => false, 'mail.default' => 'array']);
    Http::preventStrayRequests();
    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->shopper = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Pine Studio', 'slug' => 'pine-studio', 'status' => 'approved', 'story' => 'Woodblock prints', 'city' => 'Easley']);
    $this->location = PickupLocation::create(['name' => 'Winter market', 'address' => 'Market street', 'instructions' => 'South entrance',
        'shopify_location_gid' => 'eb:market:winter', 'active' => true]);
    $staff = User::factory()->create();
    $this->market = Market::create(['slug' => 'winter', 'name' => 'Winter market', 'address' => 'Market street', 'kind' => 'market',
        'timezone' => 'America/New_York', 'starts_at' => '2026-12-12 15:00:00', 'ends_at' => '2026-12-12 21:00:00',
        'pickup_location_id' => $this->location->id, 'status' => 'published', 'created_by' => $staff->id]);
    $this->market->makers()->attach($this->maker, ['status' => 'approved']);
    $this->organizer = MarketOrganizer::create(['identity_id' => $this->host->id, 'market_id' => $this->market->id,
        'requested_name' => 'Winter market', 'status' => 'approved', 'reviewed_by' => $staff->id]);
    PickupProgram::create(['market_id' => $this->market->id, 'organizer_assignment_id' => $this->organizer->id, 'active' => true]);
    $this->listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'pine-print', 'title' => 'Pine print', 'category' => 'Art',
        'description' => 'Original print', 'images' => [], 'price_cents' => 1200, 'shipping' => true, 'status' => 'approved',
        'pickup_location_ids' => [$this->location->id]]);
    $this->stock = InventoryLevel::create(['listing_id' => $this->listing->id, 'shopify_location_gid' => $this->location->shopify_location_gid, 'quantity' => 3]);
    $this->offer = PickupOffer::create(['market_id' => $this->market->id, 'listing_id' => $this->listing->id, 'maker_id' => $this->maker->id,
        'accepted_by' => $this->host->id, 'kind' => 'resellable', 'active' => true]);
    $this->base = 'https://market.test';
    $this->roster = $this->base.'/organizer/markets/'.$this->market->id.'/makers';
    $this->notices = fn () => DB::table('marketplace_customer_notifications')->where('kind', 'pickup_booth');
});

function boothPurchase($test, ?string $selection = null, ?Identity $customer = null, ?Maker $maker = null, ?Order $order = null): OrderLine
{
    $customer ??= $test->shopper;
    $maker ??= $test->maker;
    $group = 'pickup:'.$test->location->id;
    $snapshot = ['listing_id' => $test->listing->id, 'maker_id' => $maker->id, 'quantity' => 1, 'booth_at_selection' => $selection,
        'pickup_terms' => app(EventPickupOffers::class)->snapshot($test->offer), 'fees' => ['marketplace_cents' => 120]];
    if (! $order) {
        $checkout = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()), 'provider' => 'stripe',
            'group_key' => $group, 'status' => 'paid', 'paid_at' => now(), 'snapshot' => ['lines' => [$snapshot],
                'pickup' => $test->location->only(['id', 'name', 'address', 'instructions']), 'merchant' => $test->merchant ?? []], 'expires_at' => now()->addHour()]);
        $order = Order::create(['checkout_id' => $checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'cs_'.Str::random(16),
            'number' => 'MM-'.Str::random(8), 'identity_id' => $customer->id, 'customer' => ['email' => $customer->email],
            'email_hash' => hash('sha256', $customer->email), 'group_key' => $group, 'merchandise_cents' => 1200,
            'discount_cents' => 0, 'shipping_cents' => 0, 'tax_cents' => 0, 'total_cents' => 1200, 'status' => 'paid', 'test_mode' => false]);
    }
    $line = $order->lines()->create(['maker_id' => $maker->id, 'listing_id' => $test->listing->id,
        'provider_line_gid' => 'li_'.Str::random(10), 'title' => $test->listing->title, 'quantity' => 1, 'unit_price_cents' => 1200,
        'maker_unit_cents' => 1050, 'rate_id' => 1]);
    app(EventPickupSettlement::class)->register($line, $snapshot);

    return $line;
}

function placeAtBooth($test, ?string $label): void
{
    $test->withSession(['marketplace_identity' => $test->host->id])->post($test->roster,
        ['maker_id' => $test->maker->id, 'action' => 'booth', 'booth' => $label])->assertRedirect()->assertSessionHasNoErrors();
}

test('maker orders distinguish purchase time from event pickup, replacements and collection', function (): void {
    Membership::create(['identity_id' => $this->host->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $line = boothPurchase($this);
    $url = $this->base.'/maker/'.$this->maker->id.'?tab=orders';
    $this->withSession(['marketplace_identity' => $this->host->id])->get($url)->assertOk()
        ->assertSeeText('Ordered Dec 10, 8:00 am EST')->assertDontSeeText('Pickup · Dec 10, 8:00 am EST')
        ->assertSeeText('Pickup · Dec 12, 10:00 am EST')->assertSeeText('Winter market')->assertSeeText('Market street');

    $line->eventPickup->update(['status' => 'alternative_offered', 'private_details' => [
        'alternative_at' => '2026-12-13T17:00:00+00:00', 'alternative_terms' => 'Studio door',
    ]]);
    $this->get($url)->assertOk()->assertSeeText('Review pickup arrangements')
        ->assertDontSeeText('Market street')->assertDontSeeText('Studio door')->assertDontSeeText('Pickup · Dec 12');
    $line->eventPickup->update(['status' => 'alternative_confirmed']);
    $this->get($url)->assertOk()->assertSeeText('New pickup · Dec 13, 12:00 pm EST')
        ->assertSeeText('Studio door')->assertDontSeeText('Market street')->assertDontSeeText('Pickup · Dec 12');

    $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => '2026-12-13 17:03:00']);
    $line->eventPickup->update(['status' => 'collected', 'collected_at' => $line->fulfilled_at]);
    $this->get($url)->assertOk()->assertSeeText('Collected Dec 13, 12:03 pm EST')
        ->assertDontSeeText('Market street')->assertDontSeeText('Studio door');

    $line->eventPickup->update(['status' => 'shipped', 'collected_at' => null]);
    $this->get($url)->assertOk()->assertSeeText('View shipping arrangement')
        ->assertDontSeeText('Collected')->assertDontSeeText('Market street');
});

test('shoppers reach the current booth roster from an active market and lose stale booth directions', function (): void {
    $fixture = getenv('FIND_BOOTH_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    config(['marketplace.basket_design_preview' => true]);
    $this->travelTo(Carbon::parse('2026-12-12 13:00:00 UTC'));
    $this->market->update(['image_url' => '/images/marketplace/welcome/market.webp']);
    $this->maker->update(['image_url' => '/images/marketplace/categories/art-prints.jpg']);
    $capture = function (string $name, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/find-booth-'.$name.'.html', $response->getContent());
        }
    };
    $neighbors = [
        ['Acorn Ceramics', 'acorn-ceramics', 'B20', 'approved', '/images/marketplace/categories/ceramics.jpg'],
        ['Fern Textile', 'fern-textile', null, 'approved', '/images/marketplace/categories/handwoven.jpg'],
        ['Hidden Clay', 'hidden-clay', 'Z9', 'invited', '/images/marketplace/categories/ceramics.jpg'],
    ];
    foreach ($neighbors as [$name, $slug, $booth, $status, $image]) {
        $maker = Maker::create(['name' => $name, 'slug' => $slug, 'status' => 'approved', 'city' => 'Easley', 'story' => 'Locally made', 'image_url' => $image]);
        $this->market->makers()->attach($maker, ['status' => $status, 'booth' => $booth, 'notes' => 'Private roster note']);
    }
    placeAtBooth($this, 'B2');
    $this->flushSession();
    $url = $this->base.'/markets/winter';
    $page = $this->get($url)->assertOk();
    $capture('guide', $page->assertSeeText('Find a booth')->assertSee('href="#directory"', false)
        ->assertSee('data-booth-roster', false)->assertSee('data-market-day', false)->assertSeeText('Booth B2')
        ->assertSeeText('Booth B20')->assertDontSeeText('Hidden Clay')->assertDontSeeText('Private roster note'));
    $this->get($url.'?maker=pine-studio#directory')->assertSee('data-focused-maker', false);
    placeAtBooth($this, 'C7');
    $this->flushSession();
    $moved = $this->get($url)->assertOk()->assertSeeText('Booth C7');
    expect($moved->viewData('makers')->firstWhere('id', $this->maker->id)['sub'])->toBe('Booth C7');
    $capture('moved', $moved);
    $open = $this->market->replicate();
    $open->fill(['name' => 'Neighborhood fair', 'slug' => 'neighborhood-fair', 'pickup_location_id' => null])->save();
    $open->makers()->attach($this->maker, ['status' => 'approved', 'booth' => 'A4']);
    $open->makers()->attach(Maker::where('slug', 'acorn-ceramics')->sole(), ['status' => 'approved', 'booth' => 'A40']);
    $capture('plain', $this->get($this->base.'/markets/neighborhood-fair')->assertOk()->assertViewIs('marketplace.market-event')
        ->assertSeeText('Find a booth')->assertSeeText('Booth A4')->assertSee('data-booth-search', false));
    app(MarketNotices::class)->save('market:'.$this->market->id, $this->market->id, [
        'notice_type' => 'cancelled', 'notice_text' => 'This date is cancelled.',
    ], false);
    $capture('cancelled', $this->get($url)->assertOk()->assertDontSeeText('Find a booth')->assertDontSeeText('Booth C7')
        ->assertDontSee('data-market-day', false));
    $this->travelTo(Carbon::parse('2026-12-13 13:00:00 UTC'));
    $this->get($this->base.'/markets/neighborhood-fair')->assertOk()->assertDontSeeText('Find a booth')->assertDontSeeText('Booth A4');
    Http::assertNothingSent();
});

test('the branded date and shop agree on stock, confirmation, pending booths and private directions', function () {
    $line = boothPurchase($this);
    $code = app(MarketplaceFulfillment::class)->pickupCode($line);
    $check = function (bool $available, ?string $label = null) use ($code) {
        foreach (['/markets/winter', '/markets/winter/shop'] as $url) {
            $page = $this->get($this->base.$url)->assertOk()->assertDontSee($code)->assertDontSee($this->shopper->email);
            if ($label) {
                $page->assertSeeText($label);
            }
            if ($available) {
                $page->assertSee('data-pickup-clock')->assertSee('Pine print');
            } else {
                $page->assertDontSee('data-pickup-clock')->assertDontSee('Pine print');
            }
        }
    };
    $check(true, 'Booth pending');
    $this->stock->update(['quantity' => 0]);
    $check(false, 'Booth pending');
    $this->stock->update(['quantity' => 1]);
    placeAtBooth($this, 'B12');
    $check(true, 'Booth B12');
    $this->market->makers()->updateExistingPivot($this->maker, ['status' => 'invited']);
    $check(false);
    expect(app(EventBooths::class)->current($this->market->id, $this->maker->id))->toBeNull();
    $this->market->makers()->updateExistingPivot($this->maker, ['status' => 'approved']);
    $this->location->update(['active' => false]);
    $check(false);
    $this->organizer->update(['status' => 'requested']);
    $this->get($this->base.'/markets/winter')->assertOk()->assertSee('Booth B12')->assertDontSee('Pine print');
});

test('assignment, move and clearing send one notice per affected buyer without changing paid terms', function () {
    $first = boothPurchase($this, 'Booth pending');
    boothPurchase($this, order: $first->order);
    $another = Maker::create(['name' => 'Stoneware Studio', 'slug' => 'stoneware', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Ceramics']);
    $this->market->makers()->attach($another, ['status' => 'approved', 'booth' => 'A2']);
    boothPurchase($this, maker: $another, order: $first->order);
    $other = Identity::create(['email' => 'another-shopper@example.test', 'active' => true]);
    boothPurchase($this, customer: $other, maker: $another);
    $agreed = $first->eventPickup->getRawOriginal();
    $signature = app(EventPickupOffers::class)->agreement($this->offer);
    $account = $this->base.'/account';
    $path = $account.'/orders/'.$first->order_id;
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($path)->assertOk()->assertSee('Booth pending')->assertSee('Booth A2');
    placeAtBooth($this, 'B12');
    placeAtBooth($this, 'B12');
    expect(($this->notices)()->count())->toBe(1);
    placeAtBooth($this, 'C4');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($path)
        ->assertOk()->assertSee('Booth C4')->assertSee('Booth A2')->assertDontSee('Booth B12');
    $this->get($account.'/orders')->assertOk()->assertSee('Booth C4')->assertSee('Booth A2');
    $this->get($account.'/notifications')->assertOk()->assertSee('Booth B12')->assertSee('Booth C4')->assertSee('View pickup directions')
        ->assertSee('/account/orders/'.$first->order_id.'#market-pickup-'.$first->id);
    $this->withSession(['marketplace_identity' => $other->id])->get($account.'/notifications')->assertDontSee('Booth B12')->assertDontSee('Booth C4');
    placeAtBooth($this, null);
    expect(($this->notices)()->count())->toBe(3)
        ->and(($this->notices)()->distinct()->pluck('identity_id')->all())->toBe([$this->shopper->id])
        ->and($first->eventPickup->fresh()->getRawOriginal())->toBe($agreed)
        ->and(app(EventPickupOffers::class)->agreement($this->offer))->toBe($signature)
        ->and($first->order->fresh()->review_required)->toBeFalse();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($path)->assertSee('Booth pending');
});

test('the booth map, vendor desk and payment callback share the current assignment and replay protection', function () {
    MarketCall::create(['market_id' => $this->market->id, 'owner_id' => $this->host->id, 'mode' => 'listing', 'details' => ['layout_labels' => ['A1', 'B2', 'C4']], 'revision' => 1]);
    app(MarketApplications::class)->assign($this->market->id, $this->host, ['maker_id' => $this->maker->id, 'revision' => 1, 'booth' => 'A1']);
    $vendor = new VendorAccount(['market_id' => $this->market->id, 'maker_id' => $this->maker->id, 'booth' => 'A1']);
    DB::transaction(fn () => app(VendorRoster::class)->place($this->market, $vendor, 'B2'));
    expect(($this->notices)()->count())->toBe(0);
    $line = DB::transaction(fn () => boothPurchase($this, 'Booth pending'));
    expect(($this->notices)()->count())->toBe(1);
    app(EventBoothChanges::class)->afterRegistration($line->id, $this->market->id, 'Booth pending');
    expect(($this->notices)()->count())->toBe(1)->and(($this->notices)()->value('message'))->toContain('Booth B2');
    app(MarketApplications::class)->assign($this->market->id, $this->host,
        ['maker_id' => $this->maker->id, 'revision' => 1, 'booth' => 'C4', 'previous' => 'B2']);
    app(EventBoothChanges::class)->afterRegistration($line->id, $this->market->id, 'Booth pending');
    expect(($this->notices)()->count())->toBe(2);
    $this->travelTo(Carbon::parse('2026-12-11 15:01:00 UTC'));
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'pickup_reminder')->value('message'))->toContain('Booth C4');
});

test('booth updates skip held, fulfilled, refunded, replaced and unrelated pickups', function () {
    boothPurchase($this)->order->update(['review_required' => true]);
    boothPurchase($this)->order->update(['test_mode' => true]);
    boothPurchase($this)->update(['fulfilled_at' => now()]);
    boothPurchase($this)->update(['refunded_quantity' => 1]);
    boothPurchase($this)->eventPickup->update(['status' => 'alternative_confirmed']);
    boothPurchase($this)->eventPickup->update(['status' => 'shipping_paid']);
    boothPurchase($this)->order->update(['identity_id' => $this->host->id]);
    boothPurchase($this)->eventPickup->update(['market_id' => $this->market->id + 1]);
    placeAtBooth($this, 'F3');
    expect(($this->notices)()->count())->toBe(0);
});

test('an order finishing after a venue move never sends booth directions for the old address', function () {
    placeAtBooth($this, 'C4');
    $this->offer->load('market');
    $this->market->update(['address' => 'New location']);
    $line = boothPurchase($this, 'Booth pending');
    app(EventBoothChanges::class)->afterRegistration($line->id, $this->market->id, 'Booth pending');
    expect(($this->notices)()->count())->toBe(0);
});

test('packing totals span pages once per event and product, separating refunds, ready units and paid holds', function () {
    Membership::create(['identity_id' => $this->host->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $path = $this->base.'/maker/'.$this->maker->id;
    $packing = $path.'/event-pickup';
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($packing)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $first = boothPurchase($this);
    $first->update(['quantity' => 4, 'refunded_quantity' => 1, 'title' => 'Previous print name']);
    foreach (range(1, 25) as $n) {
        boothPurchase($this, order: $first->order);
    }
    $ready = boothPurchase($this);
    $ready->update(['fulfillment_status' => 'ready', 'quantity' => 2]);
    $blocked = boothPurchase($this);
    $blocked->order->update(['review_required' => true, 'review_reason' => 'Operator only']);
    $blocked->update(['quantity' => 5, 'refunded_quantity' => 1]);
    boothPurchase($this)->update(['listing_id' => 777, 'title' => 'Maple print', 'quantity' => 8]);
    $next = $this->market->replicate();
    $next->fill(['name' => 'Another winter market', 'slug' => 'next-winter', 'pickup_location_id' => null])->save();
    boothPurchase($this)->eventPickup->update(['market_id' => $next->id]);
    boothPurchase($this)->update(['fulfilled_at' => now()]);
    boothPurchase($this)->update(['refunded_quantity' => 1]);
    boothPurchase($this)->eventPickup->update(['status' => 'shipping_paid', 'private_details' => ['customer_request' => 'QA road']]);
    boothPurchase($this)->eventPickup->update(['status' => 'alternative_confirmed', 'private_details' => ['alternative_at' => now()->toIso8601String(), 'alternative_terms' => 'Replacement']]);
    $testOrder = boothPurchase($this)->order;
    $testOrder->update(['test_mode' => true]);
    $unpaid = boothPurchase($this)->order;
    $unpaid->update(['status' => 'pending']);
    $another = Maker::create(['name' => 'Another shop', 'slug' => 'other-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Other prints']);
    $foreign = boothPurchase($this, maker: $another);
    $foreign->update(['title' => 'Private print', 'quantity' => 400]);

    DB::enableQueryLog();
    $counts = app(EventPacking::class)->totals($this->maker);
    expect(DB::getQueryLog())->toHaveCount(1);
    DB::disableQueryLog();
    $event = $counts->get($this->market->id);
    $print = $event['products']->firstWhere('listing_id', $this->listing->id);
    expect($counts)->toHaveCount(2)->and($event['products'])->toHaveCount(2)
        ->and($event['paid'])->toBe(42)->and($event['review'])->toBe(4)
        ->and((int) $print->paid)->toBe(34)->and((int) $print->ready)->toBe(2)->and((int) $print->review)->toBe(4);
    $this->get($packing)->assertOk()->assertSee('42 paid')->assertSee('36 to pack')->assertSee('34 paid')->assertSee('4 under review')
        ->assertSee('28 to pack')->assertSee('2 ready')->assertSee('8 paid')->assertSee('Another winter market')
        ->assertDontSee('Operator only')->assertDontSee('Private print')->assertDontSee($this->shopper->email)
        ->assertDontSee($blocked->order->number)->assertDontSee($testOrder->number)->assertDontSee($unpaid->number)
        ->assertDontSee(app(MarketplaceFulfillment::class)->pickupCode($ready));
    $this->get($packing.'?pack=2')->assertOk()->assertSee('See event totals')->assertDontSee('42 paid')
        ->assertDontSee($testOrder->number)->assertDontSee($unpaid->number);
    foreach (['orders', 'pickups'] as $tab) {
        $selection = $path.'?tab='.$tab.'&pack='.$this->market->id;
        $this->get($selection)->assertOk()->assertSee('42 paid')->assertSee('28 to pack')
            ->assertDontSee('Another winter market')->assertDontSee('Private print');
        $this->get($selection.'&page=2')->assertOk()->assertDontSee('42 paid')->assertSee('See event totals');
    }
    Http::assertNothingSent();
});

test('ready handoffs fetch name permissions once per page and keep grants isolated to the right order', function () {
    Membership::create(['identity_id' => $this->host->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    $first = boothPurchase($this);
    $sibling = boothPurchase($this, order: $first->order);
    $other = boothPurchase($this);
    foreach ([$first, $sibling, $other] as $line) {
        $line->update(['fulfillment_status' => 'ready']);
    }
    $this->withSession(['marketplace_identity' => $this->shopper->id])
        ->post($this->base.'/account/orders/'.$first->order_id.'/shops/'.$this->maker->id.'/contact?inline=1', [
            'action' => 'contact', 'request_id' => (string) Str::uuid(), 'permission' => '1', 'authorize_name' => '1', 'name' => 'Private Collector',
        ])->assertOk();
    $this->withSession(['marketplace_identity' => $this->host->id]);
    $path = $this->base.'/maker/'.$this->maker->id;
    foreach ([$path.'/event-pickup', $path.'?tab=pickups'] as $screen) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = $this->get($screen)->assertOk()->assertDontSee('Private Collector');
        DB::disableQueryLog();
        // Pickup setup also batches cancellation notices. Neither lookup should repeat per handoff.
        $lookups = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'marketplace_operations')
            && str_contains($q['query'], 'uuid'))->pluck('bindings.0')->all();
        $expected = $screen === $path.'/event-pickup'
            ? [OrderCorrespondence::KIND, 'market_announcement']
            : [OrderCorrespondence::KIND];
        expect($lookups)->toEqualCanonicalizing($expected);
        expect($page->viewData('namePickups'))->toEqual([$first->id => true, $sibling->id => true])
            ->and(substr_count($page->getContent(), 'Use confirmed name instead'))->toBe(2);
    }
});

test('the protected operator queue shows only expired unresolved event card attempts past the earliest final deadline', function () {
    $staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.operator_user_ids' => [$staff->id]]);
    $url = 'https://app.market.test/marketplace/operations?tab=orders';
    $attempt = function (array $data = [], bool $event = true) {
        $lines = $event ? [['pickup_terms' => ['cutoff_at' => now()->addDay()->toIso8601String()]],
            ['pickup_terms' => ['cutoff_at' => now()->addMinute()->toIso8601String()]]] : [];

        return Checkout::create($data + ['uuid' => (string) Str::uuid(), 'session_hash' => hash('sha256', Str::random()),
            'provider' => 'stripe', 'group_key' => 'pickup:'.$this->location->id, 'status' => 'card_capture',
            'provider_session_ref' => 'pi_'.Str::random(), 'snapshot' => ['lines' => $lines, 'merchant' => ['livemode' => true],
                'nonce' => 'private-payment-detail'], 'expires_at' => now()->subMinute()]);
    };
    $open = $attempt();
    $legacy = $attempt(['status' => 'unknown', 'provider_session_ref' => null, 'failure_code' => 'stripe_session_review']);
    $exclude = [$attempt(['status' => 'expired']), $attempt(['status' => 'paid']), $attempt(['status' => 'cancelled']),
        $attempt(['provider' => 'paypal']), $attempt(['group_key' => 'shipping']), $attempt(['expires_at' => now()->addDay()]), $attempt([], false)];
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->get($url)->assertForbidden();
    $this->actingAs($staff)->get($url)->assertOk()->assertSee($legacy->uuid)
        ->assertDontSee('Event pickup deadline passed')->assertDontSee($open->uuid);
    $this->travel(1)->minute();
    $page = $this->get($url)->assertOk()->assertSee('Event pickup deadline passed')->assertSee($open->uuid)
        ->assertDontSee($open->provider_session_ref)->assertDontSee('private-payment-detail');
    expect(substr_count($page->getContent(), $legacy->uuid))->toBe(1);
    foreach ($exclude as $row) {
        $page->assertDontSee($row->uuid);
    }
    expect($open->fresh()->status)->toBe('card_capture');
    $open->update(['status' => 'cancelled']);
    $this->get($url)->assertOk()->assertDontSee($open->uuid);
    foreach (range(1, 25) as $index) {
        $last = $attempt(['status' => 'ready']);
    }
    $this->travel(1)->minute();
    $this->get($url)->assertOk()->assertSee('review_page=2')->assertDontSee($last->uuid);
    $this->get($url.'&review_page=2')->assertOk()->assertSee($last->uuid)->assertDontSee($legacy->uuid);
    Http::assertNothingSent();
});

test('an enabled buyer email links to current directions once and never contains a private code or stale booth', function () {
    config(['marketplace.checkout_provider' => 'everbranch', 'marketplace-mail.order_updates_enabled' => true,
        'marketplace-mail.order_from_address' => 'orders@market.test', 'marketplace-mail.order_reply_to' => 'help@market.test']);
    $tenant = Tenant::create(['name' => 'Winter shop', 'slug' => 'winter-shop']);
    $store = Store::create(['tenant_id' => $tenant->id, 'name' => 'Winter shop', 'host' => 'market.test', 'verified_at' => now()]);
    $this->merchant = ['store_id' => $store->id, 'tenant_id' => $tenant->id, 'livemode' => true];
    $line = boothPurchase($this);
    boothPurchase($this, order: $line->order);
    placeAtBooth($this, 'A6');
    placeAtBooth($this, 'A6');
    expect(Operation::where('kind', OrderUpdateEmails::KIND)->count())->toBe(1);
    $outbox = app(OrderUpdateEmails::class);
    expect($outbox->run())->toBe(1)->and($outbox->run())->toBe(0);
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($this->shopper->email)
        ->and($message->getTextBody())->toContain('Pickup booth update', 'Pine Studio', 'View pickup directions', '/account/orders/'.$line->order_id.'#market-pickup-'.$line->id)
        ->not->toContain(app(MarketplaceFulfillment::class)->pickupCode($line), 'Booth A6');
    placeAtBooth($this, 'A7');
    $line->update(['refunded_quantity' => 1]);
    expect($outbox->run())->toBe(0);
    Http::assertNothingSent();
});
