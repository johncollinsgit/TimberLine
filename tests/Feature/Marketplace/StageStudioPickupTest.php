<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\StockReservation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MakerShippingSetup;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceMarkets;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\StudioPickupDraft;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\MarketplaceShopifyFixture;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['https://'.MarketplaceShopifyFixture::DOMAIN.'/*' => fn ($request) => MarketplaceShopifyFixture::reply($request)]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'market.example.test', 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.checkout_enabled' => false]);
    $host = Tenant::create(['slug' => 'market-host', 'name' => 'Test market']);
    $tenant = Tenant::create(['slug' => 'forest-fixture', 'name' => 'Test studio']);
    Store::create(['host' => 'market.example.test', 'tenant_id' => $host->id, 'name' => 'Test market', 'verified_at' => now()]);
    $this->actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actor->tenants()->attach([$host->id, $tenant->id], ['role' => 'admin', 'membership_active' => true]);
    $this->maker = Maker::create(['name' => 'Studio', 'slug' => $tenant->slug, 'tenant_id' => $tenant->id, 'status' => 'approved',
        'city' => 'Easley', 'story' => 'Test', 'private_details' => ['delivery' => ['pickup' => true]]]);
    $this->draft = $this->maker->listings()->create(['title' => 'Wick Trimmer', 'slug' => 'wick-trimmer', 'category' => 'Home',
        'description' => 'Fixture only', 'images' => ['https://fixture.example.test/photo.jpg'], 'price_cents' => 1200,
        'status' => 'pending', 'revision' => 4]);
    $this->studio = PickupLocation::create(['name' => 'Studio', 'address' => '100 Example Street', 'instructions' => 'Wait for confirmation.',
        'active' => false, 'shopify_location_gid' => 'eb:studio', 'tax_address' => ['line1' => '100 Example Street', 'city' => 'Easley',
            'state' => 'SC', 'postal_code' => '29642', 'country' => 'US']]);
    $this->source = MarketplaceShopifyFixture::bind($this->maker, $this->draft, $this->studio, 15);
    $this->source->write = false;
    $this->draft->update(['shipping' => true, 'pickup_location_ids' => null]);
    config(['marketplace.shopify_stock_pilot' => null, 'marketplace.stripe_platform.pilot_maker_listings' => $this->maker->id.':'.$this->draft->id]);
    $this->callStage = fn (?string $token = null) => Artisan::call('marketplace:stage-studio-pickup', array_filter([
        'maker' => $this->maker->slug, 'listing' => $this->draft->slug, 'pickup' => $this->studio->id,
        '--owner' => $this->actor->id, '--apply' => $token,
    ]));
    $this->preview = function () {
        expect(($this->callStage)())->toBe(0);
        expect(preg_match('/--apply=([a-f0-9]{64})/', Artisan::output(), $match))->toBe(1);

        return $match[1];
    };
    $this->audit = fn () => Audit::where('action', StudioPickupDraft::ACTION)->count();
});

it('previews without writes, stages once and keeps stock, timing, checkout and publication unchanged', function () {
    $token = ($this->preview)();
    expect($this->studio->fresh()->active)->toBeFalse()->and($this->draft->fresh()->shipping)->toBeTrue()
        ->and(($this->audit)())->toBe(0);
    expect(($this->callStage)($token))->toBe(0)->and(Artisan::output())->toContain('Staged');
    expect(($this->callStage)($token))->toBe(0)->and(Artisan::output())->toContain('Already staged');
    $draft = $this->draft->fresh();
    expect($this->studio->fresh()->active)->toBeTrue()->and($draft->status)->toBe('pending')
        ->and($draft->revision)->toBe(5)->and($draft->pickup_location_ids)->toBe([$this->studio->id])
        ->and($draft->shipping)->toBeFalse()->and($draft->approved_by)->toBeNull()
        ->and($draft->stock_quantity)->toBe(0)->and($this->source->source->fresh()->inventory_quantity)->toBe(6)
        ->and(MakerShippingSetup::prepDays($draft))->toBeNull()->and($draft->lead_time)->toBeNull()
        ->and(($this->audit)())->toBe(1)->and($this->source->attempts)->toBeEmpty()
        ->and(InventoryAllocation::count())->toBe(0)->and(Order::count())->toBe(0)
        ->and(Setting::first()->checkout_enabled)->toBeFalse()->and(config('marketplace.shopify_stock_pilot'))->toBeNull()
        ->and(app(ShopifyLocationStock::class)->studioLevels($draft))->toBe([]);
    Http::assertNotSent(fn ($request) => str_contains($request['query'] ?? '', 'mutation'));
});

it('does not let another item or a missing studio profile inherit pickup', function () {
    expect(($this->callStage)(($this->preview)()))->toBe(0);
    $markets = app(MarketplaceMarkets::class);
    DB::enableQueryLog();
    foreach (range(1, 3) as $attempt) {
        expect($markets->pickupAvailable($this->maker, $this->studio->id, $this->draft->id))->toBeTrue();
    }
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(collect($queries)->filter(fn ($item) => str_contains($item['query'], 'marketplace_audits')))->toHaveCount(1);
    $other = $this->draft->replicate()->fill(['slug' => 'unrelated', 'source_variant_id' => null]);
    $other->save();
    $request = ['shipping' => false, 'pickup_location_ids' => [$this->studio->id]];
    foreach ([$other, null] as $listing) {
        expect(fn () => app(MarketplaceCatalog::class)->save($this->maker, $request, $listing))->toThrow(HttpException::class);
    }
    Setting::first()->update(['readiness' => []]);
    expect(app(MarketplaceMarkets::class)->pickupAvailable($this->maker, $this->studio->id))->toBeFalse();
});

it('refuses a changed or unsafe studio review without activating the pickup', function (string $case) {
    $token = ($this->preview)();
    match ($case) {
        'wrong confirmation' => $token = str_repeat('0', 64),
        'app open' => config(['marketplace.checkout_enabled' => true]),
        'shop open' => Setting::first()->update(['checkout_enabled' => true]),
        'wrong listing' => config(['marketplace.stripe_platform.pilot_maker_listings' => '1:999']),
        'wrong pilot' => config(['marketplace.shopify_stock_pilot' => '999:999:999']),
        'unverified' => $this->actor->forceFill(['email_verified_at' => null])->save(),
        'other tenant' => $this->actor->tenants()->detach($this->maker->tenant_id),
        'not operator' => $this->actor->tenants()->detach(Store::first()->tenant_id),
        'stale revision' => $this->draft->update(['revision' => 5]),
        'changed instructions' => $this->studio->update(['instructions' => 'New instructions']),
        'wrong studio' => $this->studio->update(['address' => 'Other suite']),
        'missing tax address' => $this->studio->update(['tax_address' => null]),
        'changed studio profile' => Setting::first()->update(['readiness' => []]),
        'changed price' => $this->draft->update(['price_cents' => 1500]),
        'changed source' => $this->source->override = ['inventoryItem.id' => 'gid://shopify/InventoryItem/999'],
        'another shop' => $this->draft->update(['shopify_product_gid' => 'gid://shopify/Product/123']),
        'published' => $this->draft->update(['status' => 'approved']),
        'already allocated' => $this->draft->update(['stock_quantity' => 1]),
        'held' => StockReservation::create(['listing_id' => $this->draft->id, 'location_key' => 'shopify:9988', 'checkout_id' => 1, 'quantity' => 1]),
        'shared' => $this->draft->replicate()->fill(['slug' => 'shared', 'source_variant_id' => null, 'pickup_location_ids' => [(string) $this->studio->id]])->save(),
        'market' => Market::create(['name' => 'Fixture', 'slug' => 'fixture', 'address' => 'Test', 'timezone' => 'America/New_York',
            'pickup_location_id' => $this->studio->id, 'starts_at' => now(), 'ends_at' => now()->addDay(), 'created_by' => $this->actor->id]),
    };
    expect(($this->callStage)($token))->toBe(1)->and($this->studio->fresh()->active)->toBeFalse()
        ->and($this->draft->fresh()->shipping)->toBeTrue()->and(($this->audit)())->toBe(0)
        ->and($this->source->attempts)->toBeEmpty();
})->with(['wrong confirmation', 'app open', 'shop open', 'wrong listing', 'wrong pilot', 'unverified', 'other tenant', 'not operator',
    'wrong studio', 'missing tax address', 'changed studio profile', 'changed price',
    'stale revision', 'changed instructions', 'changed source', 'another shop', 'published', 'already allocated', 'held', 'shared', 'market']);
