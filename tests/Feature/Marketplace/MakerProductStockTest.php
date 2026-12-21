<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\ShopifyLocationStock;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Ash Studio', 'slug' => 'ash-studio', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Small batches']);
    $owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $owner->id]);
    $this->url = 'https://marketsandmakers.test/maker/'.$this->maker->id.'?tab=products';
    $this->product = fn (string $name, ?int $source) => $this->maker->listings()->create([
        'title' => $name, 'slug' => Str::slug($name), 'category' => 'Tools', 'description' => 'Steel',
        'price_cents' => 1200, 'images' => [], 'status' => 'pending', 'source_variant_id' => $source,
    ]);
    $this->trimmer = ($this->product)('Wick trimmer', 42);
    $this->binding = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'shopify_location_stock', 'status' => 'bound',
        'subject_id' => $this->trimmer->id, 'payload' => ['domain' => 'private-shop.example.test']]);
});

it('shows the Shopify source instead of a zero or local allocation controls on a bound product', function () {
    $this->get($this->url)->assertOk()
        ->assertSeeText('Wick trimmer')->assertSeeText('Marketplace checkout')->assertSeeText('Shopify stock')->assertSeeText('Manage stock in Shopify')
        ->assertSee(route('marketplace.public.maker.delivery', ['id' => $this->maker->id, 'step' => 'items', 'listing' => $this->trimmer->id]))
        ->assertSee('data-ms-flag="shared"', false)->assertDontSee('data-ms-count="0"', false)->assertDontSeeText('0 units')
        ->assertDontSeeText('Manage allocated stock')->assertDontSeeText('Allocate native stock')
        ->assertDontSeeText('Update stock')->assertDontSee('private-shop.example.test');

    $this->binding->update(['status' => 'retired']);
    $this->get($this->url)->assertOk()->assertDontSeeText('Shopify stock')
        ->assertSeeText('Allocate native stock')->assertSee('data-ms-count="0"', false)->assertDontSee('data-ms-flag="shared"', false);
    Http::assertNothingSent();
});

it('resolves only the requested direct and mirror IDs in one query without looking up Shopify quantities', function () {
    $mirror = ($this->product)('Mirror', 42);
    $unrelated = ($this->product)('Other source', 43);
    $local = ($this->product)('Local', null);
    $direct = ($this->product)('Direct', null);
    Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'shopify_location_stock', 'status' => 'bound',
        'subject_id' => $direct->id, 'payload' => []]);
    $selection = collect([$mirror, $unrelated, $local, $direct]);
    $expected = $selection->filter(fn ($listing) => ShopifyLocationStock::binding($listing))
        ->mapWithKeys(fn ($listing) => [$listing->id => true])->all();

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        expect(ShopifyLocationStock::boundIds([]))->toBe([])
            ->and(ShopifyLocationStock::boundIds($selection))->toEqual($expected)
            ->and($expected)->toBe([$mirror->id => true, $direct->id => true])
            ->and(DB::getQueryLog())->toHaveCount(1);
    } finally {
        DB::disableQueryLog();
    }
    Http::assertNothingSent();
});
