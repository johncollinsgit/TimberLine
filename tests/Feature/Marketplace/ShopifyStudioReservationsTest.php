<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LocalAd;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\BagDelivery;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceLocalAds;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceStock;
use App\Services\Marketplace\MonthlyAdPilot;
use App\Services\Marketplace\SellerLaunch;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\ShopifyStudioReservations;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store as RequestSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\MarketplaceShopifyFixture;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['https://'.MarketplaceShopifyFixture::DOMAIN.'/*' => fn ($r) => MarketplaceShopifyFixture::reply($r)]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.stripe_platform.manual_cards' => true, 'marketplace.stripe_platform.live' => false]);
    $tenant = Tenant::create(['name' => 'Forest fixture', 'slug' => 'forest-fixture']);
    Store::create(['tenant_id' => $tenant->id, 'name' => 'Marketplace', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Forest Fixture', 'slug' => $tenant->slug, 'tenant_id' => $tenant->id, 'status' => 'approved',
        'story' => 'Studio goods', 'city' => 'Easley', 'private_details' => ['delivery' => ['pickup' => true]]]);
    $this->listing = Listing::create(['maker_id' => $this->maker->id, 'title' => 'Wick Trimmer', 'slug' => 'wick-trimmer',
        'category' => 'Home', 'description' => 'A trimmer', 'images' => ['https://fixture.example.test/photo.jpg'],
        'price_cents' => 1200, 'shipping' => false, 'status' => 'approved', 'revision' => 1]);
    $this->pickup = PickupLocation::create(['name' => 'Studio', 'address' => '100 Example Street', 'instructions' => 'Wait for pickup confirmation.',
        'active' => true, 'shopify_location_gid' => 'eb:studio', 'tax_address' => ['line1' => '100 Example Street', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29642', 'country' => 'US']]);
    config(['marketplace.stripe_platform.pilot_maker_listings' => $this->maker->id.':'.$this->listing->id]);
    $this->group = 'pickup:'.$this->pickup->id;
    $this->shop = MarketplaceShopifyFixture::bind($this->maker, $this->listing, $this->pickup, 1);
    $this->stock = app(MarketplaceStock::class);
    $this->hold = function (int $quantity = 1) {
        return DB::transaction(function () use ($quantity) {
            $lines = [['listing_id' => $this->listing->id, 'maker_id' => $this->maker->id, 'quantity' => $quantity, 'revision' => $this->listing->revision]];
            $merchant = ['stripe_platform' => true, 'livemode' => false];
            expect($this->stock->sharedCheckout($lines, $this->group, 'stripe', $merchant))->toBeTrue();
            $checkout = Checkout::create(['uuid' => Str::uuid()->toString(), 'provider' => 'stripe', 'session_hash' => str_repeat('a', 64),
                'status' => 'card_setup', 'group_key' => $this->group, 'expires_at' => now()->addMinutes(15),
                'snapshot' => compact('lines', 'merchant') + ['shopify_stock' => true, 'manual_card' => true]]);
            $this->stock->reserve($checkout, $this->listing, $quantity, $this->group);

            return $checkout;
        });
    };
    $this->recover = fn () => $this->artisan('marketplace:recover-shopify-stock')->assertSuccessful()->run();
});

function studioOwnerFixture(Maker $maker): Identity
{
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    Route::setRoutes($routes);
    $identity = Identity::create(['email' => 'creator@example.test', 'active' => true]);
    Membership::create(['identity_id' => $identity->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);

    return $identity;
}

it('uses the reviewed Shopify pickup stock for monthly ad setup and sponsored placement', function () {
    config(['marketplace_monthly_ads.sandbox' => true, 'marketplace_monthly_ads.monthly_cents' => 2500]);
    $owner = studioOwnerFixture($this->maker);
    $yesterday = now(config('marketplace.timezone'))->subDay()->toDateString();
    $today = MonthlyAdPilot::today();
    $reviewer = User::factory()->create();
    $id = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'maker_feed',
        'title' => 'Wick Trimmer', 'brief' => 'A candle-care tool', 'budget_cents' => 0,
        'desired_start' => $yesterday, 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $ad = LocalAd::create(['request_id' => $id, 'maker_id' => $this->maker->id, 'listing_id' => $this->listing->id,
        'revision' => Str::uuid()->toString(), 'status' => 'approved', 'headline' => 'Wick Trimmer', 'copy' => 'A candle-care tool',
        'photo_url' => $this->listing->images[0], 'starts_on' => $yesterday, 'ends_on' => $yesterday,
        'approved_by' => $owner->id, 'reviewer_id' => $reviewer->id, 'approved_at' => now()]);
    expect(Listing::whereKey($this->listing->id)->inStock()->exists())->toBeFalse();
    $pilot = app(MonthlyAdPilot::class);
    expect($pilot->sources($this->maker, $owner)->pluck('request_id')->all())->toBe([$id]);
    $this->shop->available = 0;
    expect($pilot->sources($this->maker, $owner))->toBeEmpty();

    $ad->update(['starts_on' => $today, 'ends_on' => $today]);
    Operation::create(['uuid' => Str::uuid()->toString(), 'kind' => MonthlyAdPilot::DELIVERY,
        'subject_id' => $id, 'connection_id' => 0, 'status' => 'paid', 'payload' => []]);
    $request = Request::create('https://marketsandmakers.test/stories', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/131 Safari/537.36']);
    $request->setLaravelSession(new RequestSession('local-ad-proof', new ArraySessionHandler(5)));
    $ads = app(MarketplaceLocalAds::class);
    expect($ads->placement($request))->toBeNull();
    $this->shop->available = 1;
    $this->travel(21)->seconds();
    expect($ads->placement($request)['ad']->request_id)->toBe($id);
    config(['marketplace_monthly_ads.sandbox' => false]);
    expect($ads->placement($request))->toBeNull();
});

it('keeps studio setup focused on the pending item without offering an impossible pickup test', function () {
    $this->withoutVite();
    $owner = studioOwnerFixture($this->maker);
    $this->maker->update(['private_details' => ['delivery' => ['pickup' => true, 'shipping' => true]]]);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $url = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/launch';
    $launch = app(SellerLaunch::class);
    $launch->save($this->maker, $launch->revision([]), $owner->id, 'choose', fn () => ['path' => 'marketplace']);
    $revision = fn () => $launch->revision($launch->plan($this->maker));
    $test = fn () => $this->post($url, ['revision' => $revision(), 'action' => 'test', 'method' => 'pickup']);
    $submit = fn (array $data) => $this->post($url, $data + ['revision' => $revision(), 'action' => 'submit']);
    $initial = config('marketplace.shopify_stock_pilot');
    config(['marketplace.shopify_stock_pilot' => null]);
    $this->listing->update(['status' => 'pending']);
    $before = Http::recorded()->count();
    $this->get($url)->assertOk()->assertSeeText('Wick Trimmer')->assertSeeText('Pending')
        ->assertSeeText('Review your maker agreement')->assertSeeText('Set prep time')
        ->assertDontSeeText('Set offers')->assertDontSeeText('Your market dates')
        ->assertDontSeeText('Bring your products')->assertDontSeeText('Test pickup')->assertDontSeeText('Test FedEx shipping');
    $test()->assertSessionHasErrors(['test' => 'Review your maker agreement to continue.']);
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $owner, $rates->resolve($this->listing));
    $this->get($url)->assertOk()->assertSeeText('Pickup testing opens after product approval.')->assertDontSeeText('Test pickup');
    $test()->assertSessionHasErrors('test');
    config(['marketplace.shopify_stock_pilot' => $initial]);
    app(MarketplaceCatalog::class)->approve($this->listing, User::factory()->create());
    $address = $this->pickup->tax_address;
    $this->pickup->update(['tax_address' => [...$address, 'country' => 'CA']]);
    $this->get($url)->assertOk()->assertSeeText('confirm the studio pickup details')->assertDontSeeText('Test pickup');
    $test()->assertSessionHasErrors('test');
    $this->pickup->update(['tax_address' => $address]);
    $this->get($url)->assertOk()->assertSeeText('Test pickup');
    expect(Http::recorded()->count())->toBe($before);
    $this->shop->available = 0;
    $test()->assertSessionHasErrors(['test' => 'Check that Wick Trimmer is available in Shopify at your studio, then try again.']);
    $this->shop->available = 1;
    $test()->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSeeText('Check passed')->assertSee('name="maker_promise"', false);
    $other = Identity::create(['email' => 'coowner@example.test', 'active' => true]);
    Membership::create(['identity_id' => $other->id, 'maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
    app(MakerPromise::class)->sign($other, $this->maker);
    $submit(['rights' => 1])->assertSessionHasErrors('maker_promise');
    app(MakerPromise::class)->sign($owner, $this->maker);
    $this->get($url)->assertOk()->assertDontSee('name="maker_promise"', false)->assertSee('name="rights"', false);
    $submit([])->assertSessionHasErrors('rights');
    $submit(['rights' => 1])->assertSessionHasNoErrors();
    expect($launch->plan($this->maker)['rights']['identity'])->toBe($owner->id)
        ->and($this->shop->deltas)->toBeEmpty()->and(Checkout::count())->toBe(0);
    config(['marketplace.stripe_platform.pilot_maker_listings' => null, 'marketplace.shopify_stock_pilot' => null]);
    $this->get($url)->assertOk()->assertSeeText('Your market dates')->assertSeeText('Set offers')->assertSeeText('Test FedEx shipping');
});

it('uses only available Shopify units for the reviewed native product, bag and studio rehearsal', function () {
    $this->withoutVite();
    $identity = studioOwnerFixture($this->maker);
    $this->mock(MarketplaceNativeCheckout::class)->shouldReceive('blockers')->andReturn([]);
    $rates = app(MarketplaceRates::class);
    $rates->accept($this->maker, $identity, $rates->resolve($this->listing));
    $this->listing->update(['status' => 'pending']);
    app(MarketplaceCatalog::class)->approve($this->listing, User::factory()->create());
    $launch = app(SellerLaunch::class);
    $launch->save($this->maker, $launch->revision([]), $identity->id, 'choose', fn () => ['path' => 'marketplace']);
    $rehearsal = $launch->rehearsal($this->maker, 'pickup', null);
    expect($rehearsal['summary'])->toBe('Wick Trimmer · Studio · Wait for pickup confirmation.');
    $this->pickup->update(['instructions' => 'Use the side door.']);
    expect($launch->signature($this->maker, 'pickup'))->not->toBe($rehearsal['signature']);
    $this->pickup->update(['instructions' => 'Wait for pickup confirmation.']);
    expect($launch->signature($this->maker, 'pickup'))->toBe($rehearsal['signature']);
    $product = 'https://marketsandmakers.test'.route('marketplace.public.product', $this->listing->slug, false);
    $this->get('https://marketsandmakers.test/shop/goods/forest-fixture/trimmer')->assertOk()
        ->assertSee('Sign in with your invitation')->assertSee(route('marketplace.public.account'), false)
        ->assertDontSee('Shop this product')->assertDontSee('data-add-to-bag', false);
    $this->get($product)->assertOk()->assertViewHas('canPurchase', true);
    request()->setLaravelSession(app('session')->driver());
    $checkout = app(MarketplaceCheckout::class);
    $checkout->add(request(), $this->listing, 1, $this->group);
    $plan = app(BagDelivery::class)->choices(request(), $checkout->groups(request()));
    expect($plan['items'][$this->listing->id.':'.$this->group]['maximum'])->toBe(1)
        ->and($plan['blocked'])->toBeEmpty()->and($this->shop->deltas)->toBeEmpty()
        ->and(fn () => $checkout->add(request(), $this->listing, 1, $this->group))->toThrow(HttpException::class);
    $this->shop->available = 0;
    $this->get($product)->assertOk()->assertViewHas('canPurchase', false);
    expect(fn () => $launch->rehearsal($this->maker, 'pickup', null))->toThrow(ValidationException::class);
});

it('takes the last unit once, rejects a competing buyer and never decrements again on payment', function () {
    $first = ($this->hold)();
    $second = ($this->hold)();
    expect($this->shop->deltas)->toBeEmpty();
    $this->stock->confirmReservations($first);
    $this->stock->confirmReservations($first);
    expect(fn () => $this->stock->confirmReservations($second))->toThrow(ValidationException::class);
    $this->stock->settle($first, true);
    $this->stock->settle($first, true);
    $this->stock->settle($first, false);
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-1])->and($this->shop->available)->toBe(0)
        ->and($second->fresh()->status)->toBe('cancelled')->and($this->shop->source->fresh()->inventory_quantity)->toBe(6)
        ->and(InventoryLevel::count())->toBe(0)->and(StockReservation::whereNotNull('committed_at')->count())->toBe(1);
});

it('returns only removed units on a partial change and keeps the purchased unit', function () {
    $this->shop->available = 3;
    $checkout = ($this->hold)(3);
    $this->stock->confirmReservations($checkout);
    DB::transaction(fn () => $this->stock->reduce($checkout, [['listing_id' => $this->listing->id, 'quantity' => 1]]));
    expect($this->shop->available)->toBe(0);
    $this->stock->settle($checkout, true);
    ($this->recover)();
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-3, 2])->and($this->shop->available)->toBe(2);
});

it('retains a lost hold response and uses the same request on recovery even after checkout closes', function () {
    $checkout = ($this->hold)();
    $this->shop->loseResponse = true;
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class)
        ->and(Operation::where('kind', ShopifyStudioReservations::HOLD)->sole()->status)->toBe('sending')
        ->and($this->shop->available)->toBe(0);
    config(['marketplace.shopify_stock_pilot' => null, 'marketplace.checkout_enabled' => false]);
    $this->stock->settle($checkout, false);
    $checkout->update(['status' => 'cancelled']);
    ($this->recover)();
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-1, 1])->and($this->shop->available)->toBe(1)
        ->and($this->shop->attempts[0])->toBe($this->shop->attempts[1]);
});

it('restores the original stock after an offer changes without letting the shopper buy on stale terms', function (bool $lost) {
    $checkout = ($this->hold)();
    $this->shop->loseResponse = $lost;
    if ($lost) {
        expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class);
    } else {
        $this->stock->confirmReservations($checkout);
    }
    $this->shop->override = ['price' => '13.00', 'product.status' => 'DRAFT', 'product.onlineStoreUrl' => null];
    if ($lost) {
        expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class);
    }
    expect($this->shop->attempts)->toHaveCount(1)->and(app(ShopifyLocationStock::class)->studioLevels($this->listing))->toBe([]);
    $this->stock->settle($checkout, false);
    $checkout->update(['status' => 'cancelled']);
    config(['marketplace.shopify_stock_pilot' => null, 'marketplace_editorial_shop.products' => [], 'marketplace.hosted_shop_pay_shops' => []]);
    ($this->recover)();
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-1, 1])->and($this->shop->available)->toBe(1)
        ->and(Operation::where('kind', ShopifyStudioReservations::RELEASE)->sole()->status)->toBe('applied');
})->with(['confirmed hold' => false, 'lost hold response' => true]);

it('never returns inventory to a replacement item, location or installation', function (string $scenario) {
    $checkout = ($this->hold)();
    $this->stock->confirmReservations($checkout);
    $this->stock->settle($checkout, false);
    match ($scenario) {
        'item' => $this->shop->override = ['inventoryItem.id' => 'gid://shopify/InventoryItem/333'],
        'location' => $this->shop->override = ['inventoryItem.inventoryLevel.location.id' => 'gid://shopify/Location/999'],
        'installation' => $this->shop->installation = 'gid://shopify/AppInstallation/456',
        'grant' => $this->shop->write = false,
        'tracking' => $this->shop->override = ['inventoryItem.tracked' => false],
    };
    $this->artisan('marketplace:recover-shopify-stock')->assertFailed();
    expect($this->shop->attempts)->toHaveCount(1)->and($this->shop->available)->toBe(0)
        ->and(Operation::where('kind', ShopifyStudioReservations::RELEASE)->sole()->status)->toBe('prepared');
})->with(['item', 'location', 'installation', 'grant', 'tracking']);

it('accepts a complete adjustment with a null after-count on both the hold and return', function () {
    $this->shop->adjustmentOverride = ['changes.0.quantityAfterChange' => null];
    $checkout = ($this->hold)();
    $this->stock->confirmReservations($checkout);
    $this->stock->confirmReservations($checkout);
    expect($this->shop->available)->toBe(0)
        ->and(Operation::where('kind', ShopifyStudioReservations::HOLD)->sole()->status)->toBe('applied');
    $this->stock->settle($checkout, false);
    ($this->recover)();
    ($this->recover)();
    expect($this->shop->available)->toBe(1)->and($this->shop->deltas)->toBe([-1, 1])
        ->and(Operation::where('kind', ShopifyStudioReservations::RELEASE)->sole()->status)->toBe('applied');
});

it('stops on an incomplete or conflicting Shopify receipt even when the count changes', function (string $field) {
    $checkout = ($this->hold)();
    $this->shop->adjustmentOverride = ['changes.0.quantityAfterChange' => null];
    if ($field === 'missing') {
        $this->shop->omitAfterQuantity = true;
    } else {
        $this->shop->adjustmentOverride[$field] = match ($field) {
            'changes.0.quantityAfterChange' => 2,
            'changes.0.delta' => -2,
            default => 'different',
        };
    }
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class);
    expect($this->shop->available)->toBe(0)
        ->and(Operation::where('kind', ShopifyStudioReservations::HOLD)->sole()->status)->toBe('sending')
        ->and(fn () => $this->stock->settle($checkout, true))->toThrow(HttpException::class);
})->with(['missing', 'referenceDocumentUri', 'changes.0.name', 'changes.0.delta', 'changes.0.item.id', 'changes.0.location.id', 'changes.0.quantityAfterChange']);

it('avoids releasing stock on an unconfirmed return and replays the same key', function () {
    $checkout = ($this->hold)();
    $this->stock->confirmReservations($checkout);
    $this->stock->settle($checkout, false);
    $this->shop->loseResponse = true;
    $this->artisan('marketplace:recover-shopify-stock')->assertFailed();
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-1, 1])->and($this->shop->attempts[1])->toBe($this->shop->attempts[2]);
});

it('halts uncertain adjustments after an installation change and escalates old requests without a second write', function () {
    $checkout = ($this->hold)();
    $this->shop->loseResponse = true;
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class);
    $installation = $this->shop->installation;
    $this->shop->installation = 'gid://shopify/AppInstallation/456';
    $this->artisan('marketplace:recover-shopify-stock')->assertFailed();
    $this->shop->installation = $installation;
    $this->travel(61)->minutes();
    $this->artisan('marketplace:recover-shopify-stock')->assertFailed();
    expect(Operation::where('kind', ShopifyStudioReservations::HOLD)->sole()->status)->toBe('review')
        ->and($this->shop->attempts)->toHaveCount(1)
        ->and(fn () => $this->stock->settle($checkout, true))->toThrow(HttpException::class);
});

it('closes a stale take and never adds stock back for a refused adjustment', function () {
    $this->shop->stale = true;
    $checkout = ($this->hold)();
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class)
        ->and($checkout->fresh()->status)->toBe('cancelled')->and($this->shop->deltas)->toBeEmpty();
    $this->stock->settle($checkout, false);
    ($this->recover)();
    expect($this->shop->attempts)->toHaveCount(1);
});

it('re-reads the real level for a definitive stale return without overwriting an intervening sale', function () {
    $this->shop->available = 5;
    $checkout = ($this->hold)();
    $this->stock->confirmReservations($checkout);
    $this->stock->settle($checkout, false);
    $this->shop->stale = true;
    ($this->recover)();
    $this->shop->available = 2;
    $this->shop->stale = false;
    ($this->recover)();
    expect($this->shop->deltas)->toBe([-1, 1])->and($this->shop->available)->toBe(3)
        ->and($this->shop->attempts[1]['key'])->not->toBe($this->shop->attempts[2]['key'])
        ->and($this->shop->attempts[2]['input']['changes'][0]['changeFromQuantity'])->toBe(2);
});

it('does not write before commit, after a rollback or for an expired checkout', function () {
    expect(fn () => DB::transaction(function () {
        ($this->hold)();
        throw new RuntimeException('rolled back');
    }))->toThrow(RuntimeException::class, 'rolled back');
    expect(StockReservation::count())->toBe(0)->and(Operation::where('kind', ShopifyStudioReservations::HOLD)->count())->toBe(0);
    $checkout = ($this->hold)();
    expect(fn () => DB::transaction(fn () => $this->stock->confirmReservations($checkout)))->toThrow(ValidationException::class);
    $this->travelTo($checkout->expires_at);
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class);
    ($this->recover)();
    expect($this->shop->attempts)->toBeEmpty();
});

it('blocks a changed source or missing grant before any inventory mutation', function (string $scenario) {
    $checkout = ($this->hold)();
    match ($scenario) {
        'wrong store mode' => $this->shop->development = false,
        'scope missing' => $this->shop->write = false,
        'changed tenant' => $this->maker->update(['tenant_id' => Tenant::create(['name' => 'Other', 'slug' => 'other'])->id]),
        'location mismatch' => $this->shop->override = ['inventoryItem.inventoryLevel.location.id' => 'gid://shopify/Location/999'],
        'price mismatch' => $this->shop->override = ['price' => '13.00'],
    };
    expect(fn () => $this->stock->confirmReservations($checkout))->toThrow(ValidationException::class)
        ->and($this->shop->attempts)->toBeEmpty();
})->with(['wrong store mode', 'scope missing', 'changed tenant', 'location mismatch', 'price mismatch']);

it('disables new holds without allowing shipping, other listings, hosted checkout or native stock', function () {
    $line = ['listing_id' => $this->listing->id];
    $merchant = ['stripe_platform' => true, 'livemode' => false];
    $row = new ChannelVariant(['maker_id' => $this->maker->id, 'shopify_store_id' => $this->shop->store->id, 'shop_domain' => MarketplaceShopifyFixture::DOMAIN,
        'product_id' => '111', 'inventory_item_id' => '222', 'variant_id' => '12345', 'snapshot' => ['price_cents' => 1200]]);
    $source = app(ShopifyLocationStock::class);
    $launch = app(SellerLaunch::class);
    $signature = $launch->signature($this->maker, 'pickup');
    expect($source->allows($row, 1))->toBeFalse();
    expect(fn () => $this->stock->sharedCheckout([$line], 'shipping', 'stripe', $merchant))->toThrow(HttpException::class)
        ->and(fn () => $this->stock->sharedCheckout([$line], $this->group, 'paypal', $merchant))->toThrow(HttpException::class)
        ->and(fn () => $this->stock->sharedCheckout([$line, $line], $this->group, 'stripe', $merchant))->toThrow(HttpException::class)
        ->and(fn () => $this->stock->adjust($this->listing, 'eb:'.$this->group, 1))->toThrow(HttpException::class);
    config(['marketplace.shopify_stock_pilot' => null]);
    expect(fn () => ($this->hold)())->toThrow(HttpException::class)
        ->and($source->allows($row, 1))->toBeFalse()
        ->and($launch->signature($this->maker, 'pickup'))->not->toBe($signature);
    $other = $this->listing->replicate()->fill(['slug' => 'other', 'source_variant_id' => 9999]);
    $other->save();
    $this->stock->adjust($other, 'eb:'.$this->group, 2);
    expect($this->stock->sharedCheckout([['listing_id' => $other->id]], $this->group, 'stripe', $merchant))->toBeFalse()
        ->and(app(ShopifyLocationStock::class)->studioLevels($other))->toBeNull()
        ->and($other->stock_quantity)->toBe(2)->and($this->shop->deltas)->toBeEmpty();
});
