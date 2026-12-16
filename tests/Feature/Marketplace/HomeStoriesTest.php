<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.checkout_enabled' => false, 'marketplace.customer_posts' => false, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->base = 'https://marketsandmakers.test';
    $this->owner = Identity::create(['email' => 'studio@example.test', 'active' => true]);
    $this->customer = Identity::create(['email' => 'neighbor@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Example Clay Studio', 'slug' => 'example-clay', 'city' => 'Greenville', 'story' => 'Handmade pottery.', 'status' => 'approved', 'approved_at' => now()->subWeek(), 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->market = Market::create(['name' => 'Example Saturday Market', 'slug' => 'example-market', 'status' => 'published', 'address' => 'Greenville, SC', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'created_by' => User::factory()->create()->id, 'image_url' => '/images/marketplace/welcome/market.webp']);
    MarketOrganizer::create(['identity_id' => $this->owner->id, 'market_id' => $this->market->id, 'status' => 'approved', 'requested_name' => $this->market->name]);
    $this->note = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'maker', 'maker_id' => $this->maker->id, 'public_name' => $this->maker->name, 'body' => 'Fresh from the kiln. See you at the market this weekend!', 'status' => 'published', 'published_at' => now()->subMinute()]);
    $this->update = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'market', 'market_id' => $this->market->id, 'public_name' => $this->market->name, 'body' => 'Meet the neighbors behind your favorite local shops.', 'status' => 'published', 'published_at' => now()->subMinutes(2)]);
});

it('offers six destinations without a welcome gate and reserves personal shortcuts for signed-in customers', function () {
    $home = $this->get($this->base)->assertOk()->assertSee('data-home-choices')->assertDontSee('id="feed"', false)->assertDontSee('data-market-intro');
    $home->assertSee('property="og:image" content="'.$this->base.'/images/marketplace/between-saturdays.jpg"', false);
    expect(array_slice(getimagesize(public_path('images/marketplace/between-saturdays.jpg')), 0, 2))->toBe([1200, 630]);
    foreach (['/shop', '/markets', '/stories', '/watch', '/sell', '/organizer/setup'] as $path) {
        $home->assertSee('href="'.$this->base.$path.'"', false);
    }
    $home->assertSee('Real Local Stories')->assertSee('Only good news')->assertDontSee('class="home-personal"', false);
    $this->withSession(['marketplace_identity' => $this->customer->id])->get($this->base)->assertOk()
        ->assertSee('class="home-personal"', false)->assertSee('My Orders')->assertSee('Saved Finds');
    expect(config('marketplace.checkout_enabled'))->toBeFalse();
});

it('searches across public shelves and keeps a shopper on the matched product when saving', function () {
    $this->get($this->base.'/?find=Greenville')->assertOk()->assertSee('Example Clay Studio')->assertSee('Example Saturday Market');
    $this->market->update(['status' => 'cancelled']);
    $this->maker->update(['status' => 'pending']);
    $this->get($this->base.'/?find=Greenville')->assertOk()->assertSee('No matches')->assertDontSee('Example Clay Studio')->assertDontSee('Example Saturday Market');
    $this->maker->update(['status' => 'approved']);
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'cup', 'title' => 'Clay cup', 'category' => 'Ceramics',
        'description' => 'Clay', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1800, 'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $this->get($this->base.'/?find=cup')->assertOk()->assertSee('Clay cup')->assertSee('$18.00');
    $this->post($this->base.'/products/cup/preferences/saved', ['selected' => 1, 'from' => 'home', 'find' => 'cup'])
        ->assertRedirect(route('marketplace.public.home', ['find' => 'cup']).'#home-listing-'.$listing->id);
    $this->get($this->base.'/?find=cup')->assertSee('aria-pressed="true" aria-label="Save Clay cup"', false);
    $listing->update(['status' => 'draft']);
    $this->get($this->base.'/?find=cup')->assertSee('No matches')->assertDontSee('Clay cup');
});

it('shows reviewed products in homepage order and preserves the exact saved referral on search', function () {
    $item = config('marketplace_editorial_shop.products.0');
    $this->maker->update(['slug' => $item['maker_slug']]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $home = $this->get($this->base)->assertOk()->assertSeeInOrder(['Christmas Garland', 'Gingersnap', 'Room Spray'])
        ->assertDontSeeText('Holiday Tree Candle')->assertDontSeeText('White Christmas')
        ->assertSee('Sign in to save '.$item['title'])->assertDontSee($item['product_url']);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/marketplace-console'));
        File::put(storage_path('framework/testing/marketplace-console/home-catalog.html'), $home->getContent());
    }
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $this->post($this->base.'/shop/goods/'.$item['maker_slug'].'/'.$item['slug'].'/save', [
        'from' => 'home', 'find' => $item['title'], 'selected' => 1,
    ])->assertRedirect(route('marketplace.public.home', ['find' => $item['title']]).'#shop-good-'.$item['preference_id']);
    $this->get($this->base.'/?find='.urlencode($item['title']))->assertOk()->assertSee('Saved · Remove');
});

it('keeps maker and organizer posts together while withholding customer posts and nonpublic updates', function () {
    $customerPost = CommunityEntry::create(['identity_id' => $this->customer->id, 'request_key' => Str::uuid(), 'actor_kind' => 'customer', 'public_name' => 'Neighbor', 'body' => 'Customer standalone post', 'status' => 'published', 'published_at' => now()]);
    $pending = $this->note->replicate();
    $pending->fill(['request_key' => Str::uuid(), 'body' => 'Private pending submission', 'status' => 'pending'])->save();
    $future = $this->note->replicate();
    $future->fill(['request_key' => Str::uuid(), 'body' => 'Scheduled later', 'published_at' => now()->addDay()])->save();
    $page = $this->get($this->base.'/stories')->assertOk()->assertSeeText($this->note->body)->assertSeeText($this->update->body)
        ->assertDontSeeText($customerPost->body)->assertDontSeeText($pending->body)->assertDontSeeText($future->body);
    expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->withSession(['marketplace_identity' => $this->customer->id])->get($this->base.'/stories')->assertDontSee('Share something good');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->base.'/stories')->assertSee('Share something good')->assertDontSee('value="customer"', false);
    $this->market->update(['status' => 'cancelled']);
    $this->get($this->base.'/stories')->assertDontSeeText($this->update->body);
});

it('rejects standalone customer posts server-side while preserving moderated comments and likes', function () {
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $payload = ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'Will you be at the market?'];
    $this->postJson($this->base.'/community/posts', $payload)->assertUnprocessable()->assertJsonValidationErrors('actor');
    $this->postJson($this->base.'/community/posts/'.$this->note->id.'/comments', $payload)->assertStatus(202);
    $this->assertDatabaseHas('marketplace_community_entries', ['identity_id' => $this->customer->id, 'parent_id' => $this->note->id, 'status' => 'pending']);
    $this->postJson($this->base.'/community/entries/'.$this->note->id.'/like', ['liked' => true])->assertOk()->assertJson(['likes' => 1, 'liked' => true]);
    $this->postJson($this->base.'/community/entries/'.$this->note->id.'/like', ['liked' => true])->assertOk()->assertJsonPath('likes', 1);
    $this->postJson($this->base.'/community/posts', [...$payload, 'actor' => 'maker:'.$this->maker->id])->assertForbidden();
});

it('preserves legacy feed links and pages without sending them back to the new homepage', function () {
    foreach (['/?posts=1', '/?feed=following', '/?preview=community', '/stories?feed=following'] as $path) {
        $this->get($this->base.$path)->assertOk()->assertSee('id="feed"', false)->assertDontSee('data-home-choices');
    }
    foreach (range(1, 12) as $i) {
        $entry = $this->note->replicate();
        $entry->fill(['request_key' => Str::uuid(), 'body' => 'Maker update '.$i])->save();
    }
    $first = $this->getJson($this->base.'/stories')->assertOk();
    expect($first->json('next'))->toContain('/stories?posts=2#feed');
    $this->getJson($first->json('next'))->assertOk()->assertJsonPath('scope', $first->json('scope'));
});

it('renders the six customer and business journeys for the browser without sending messages or charging', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'example-mug', 'title' => 'Hand-thrown mug', 'category' => 'Ceramics', 'description' => 'Made by Example Clay Studio.', 'images' => ['/images/marketplace/categories/ceramics.jpg'], 'price_cents' => 2800, 'stock_quantity' => 8, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    $paths = ['home' => '/', 'stories' => '/stories', 'shop' => '/shop', 'local' => '/markets', 'watch' => '/watch', 'sell' => '/sell', 'organize' => '/join?role=market', 'product' => '/products/'.$listing->slug, 'event' => '/markets/'.$this->market->slug, 'thread' => '/community/posts/'.$this->note->id, 'demo' => '/demo/soap'];
    $dir = storage_path('framework/testing/marketplace-console');
    File::ensureDirectoryExists($dir);
    foreach ($paths as $name => $path) {
        $response = $this->get($this->base.$path)->assertOk();
        if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
            File::put($dir.'/journey-'.$name.'.html', $response->getContent());
        }
    }
    $this->get($this->base.'/organizer/setup')->assertRedirect($this->base.'/join?role=market');
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    foreach (['customer-home' => '/', 'customer-stories' => '/stories'] as $name => $path) {
        $response = $this->get($this->base.$path)->assertOk();
        if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
            File::put($dir.'/journey-'.$name.'.html', $response->getContent());
        }
    }
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    foreach (['maker-stories' => '/stories', 'organizer-setup' => '/organizer/setup'] as $name => $path) {
        $response = $this->get($this->base.$path)->assertOk();
        if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
            File::put($dir.'/journey-'.$name.'.html', $response->getContent());
        }
    }
    Http::assertNothingSent();
});
