<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->browse = 'https://marketsandmakers.test/api/v1/browse';
    $this->maker = Maker::create(['name' => 'Oak Studio', 'slug' => 'oak-studio', 'status' => 'approved', 'city' => 'Easley',
        'image_url' => 'https://private.example.test/owner.png', 'story' => 'Pottery', 'private_details' => ['contact' => 'confidential']]);
});

it('serves only public guest fields and same-site paths with stable pagination and scoped search', function () {
    $this->getJson($this->browse)->assertOk()->assertExactJson(['version' => 1, 'section' => 'makers', 'page' => 1,
        'next' => null, 'items' => [['id' => 'maker-'.$this->maker->id, 'title' => 'Oak Studio', 'subtitle' => 'Easley',
            'path' => '/makers/oak-studio', 'detail' => 'Pottery', 'image' => null]]]);
    foreach (range(1, 24) as $i) {
        Maker::create(['name' => 'River Shop', 'slug' => 'river-'.$i, 'status' => 'approved', 'city' => 'Test', 'story' => 'Test']);
    }
    $this->getJson($this->browse)->assertJsonCount(24, 'items')->assertJsonPath('next', 2);
    $this->getJson($this->browse.'?page=2')->assertJsonCount(1, 'items')->assertJsonPath('next', null);
    $this->getJson($this->browse.'?q=easley')->assertJsonCount(1, 'items');
    $this->getJson($this->browse.'?section=payments')->assertUnprocessable();
    $this->getJson($this->browse.'?page=0')->assertUnprocessable();
    $this->maker->update(['status' => 'pending']);
    $this->getJson($this->browse.'?q=easley')->assertJsonCount(0, 'items');
});

it('groups fresh approved shop variants without exposing inventory, source identifiers or checkout links', function () {
    $tenant = Tenant::create(['name' => 'Oak Studio', 'slug' => 'oak-studio']);
    $this->maker->update(['tenant_id' => $tenant->id]);
    $store = ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => 'oak-studio.myshopify.com', 'store_key' => 'retail',
        'store_role' => 'retail', 'access_token' => 'fictional', 'installed_at' => now()]);
    foreach ([1200, 2000, 2900] as $id => $price) {
        ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $store->id, 'shop_domain' => $store->shop_domain,
            'product_id' => '1234', 'variant_id' => (string) ($id + 10), 'inventory_item_id' => (string) ($id + 50),
            'title' => 'Cotton shirt', 'checked_at' => now(), 'visible' => true,
            'snapshot' => ['available' => $id > 0, 'price_cents' => $price, 'stock' => 6400, 'seller_reference' => 'private']]);
    }
    $url = $this->browse.'?section=products&q=shirt';
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.priceCents', 2000)
        ->assertDontSee('seller_reference')->assertDontSee('6400')->assertDontSee('myshopify')->assertDontSee('variant_id')->assertDontSee('checkout');
    ChannelVariant::query()->update(['checked_at' => now()->subHours(2)]);
    $this->getJson($url)->assertJsonCount(0, 'items');
});

it('excludes unpublished stock, organizer information, obsolete markets and nonpublic videos', function () {
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'cup', 'title' => 'Clay cup', 'category' => 'Ceramics',
        'description' => 'Small cup', 'images' => ['https://cdn.shopify.com/cup.png'], 'price_cents' => 2500, 'status' => 'approved']);
    $market = Market::create(['name' => 'Clay fair', 'slug' => 'clay-fair', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'created_by' => User::factory()->create()->id, 'timezone' => 'America/New_York']);
    $this->getJson($this->browse.'?section=products&q=Clay')->assertOk()->assertJsonPath('items.0.priceCents', 2500)
        ->assertJsonPath('items.0.path', '/products/cup')->assertDontSee('stock_quantity')->assertDontSee('checkout_url');
    $this->getJson($this->browse.'?section=markets')->assertOk()->assertJsonPath('items.0.path', '/markets/clay-fair')->assertDontSee('created_by');
    $market->update(['status' => 'cancelled']);
    $listing->update(['status' => 'draft']);
    $this->getJson($this->browse.'?section=markets')->assertJsonCount(0, 'items');
    $this->getJson($this->browse.'?section=products')->assertJsonCount(0, 'items');

    Storage::fake('marketplace_video')->put('renders/clip.mp4', 'fictional clip');
    $video = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'On the wheel', 'format' => 'short',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'renders/clip.mp4',
        'duration' => 16, 'status' => 'approved', 'publish_at' => now()]);
    $url = $this->browse.'?section=videos';
    $this->getJson($url)->assertOk()->assertJsonPath('items.0.stream', '/watch/'.$video->id.'/film')->assertDontSee('private')->assertDontSee('renders');
    $this->getJson($url.'&format=long')->assertJsonCount(0, 'items');
    foreach ([['status' => 'unlisted'], ['status' => 'approved', 'publish_at' => now()->addDay()],
        ['publish_at' => now(), 'render_path' => 'missing.mp4']] as $changes) {
        $video->update($changes);
        $this->getJson($url)->assertJsonCount(0, 'items');
        $this->get('https://marketsandmakers.test/?find=wheel')->assertOk()->assertDontSee('On the wheel');
    }
});
