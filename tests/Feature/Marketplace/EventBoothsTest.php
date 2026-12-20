<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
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
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\OrderUpdateEmails;
use App\Services\Marketplace\VendorRoster;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
