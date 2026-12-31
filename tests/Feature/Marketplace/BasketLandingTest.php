<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MakerCircles;
use App\Services\Marketplace\MarketFollows;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config([
        'app.url' => 'https://app.theeverbranch.test',
        'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test',
        'marketplace.basket_design_preview' => true,
        'marketplace.checkout_enabled' => false,
        'marketplace.checkout_provider' => 'shopify',
        'marketplace_editorial_shop.products' => [],
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->base = 'https://marketsandmakers.test';
});

it('adds a new craft to discovery only while its maker and first product are public', function () {
    $maker = Maker::create(['name' => 'Fern Workshop', 'slug' => 'fern-workshop', 'city' => 'Greer', 'status' => 'approved', 'story' => 'We carve spoons.']);
    $item = Listing::create(['maker_id' => $maker->id, 'title' => 'Serving spoon', 'slug' => 'fern-spoon', 'status' => 'pending',
        'category' => 'Carved Wood', 'price_cents' => 2300, 'stock_quantity' => 2, 'description' => 'Maple', 'images' => ['/spoon.jpg']]);
    $link = '/shop/category/carved-wood';
    foreach (['/', '/shop'] as $page) {
        $this->get($this->base.$page)->assertOk()->assertDontSee($link)->assertDontSee('Serving spoon');
    }
    $item->update(['status' => 'approved']);
    foreach (['/', '/shop', $link] as $page) {
        $this->get($this->base.$page)->assertOk()->assertSee($link)->assertSee('Serving spoon');
    }
    $item->update(['status' => 'pending']);
    $this->get($this->base.'/shop')->assertOk()->assertDontSee($link);
    $maker->update(['status' => 'suspended']);
    $item->update(['status' => 'approved']);
    $this->get($this->base.'/')->assertOk()->assertDontSee($link)->assertDontSee('Serving spoon');
});

it('keeps the existing home intact outside the design preview', function () {
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->base.'/')->assertOk()->assertSee('What brings you by?')
        ->assertDontSee('data-basket-feature')->assertDontSee('basket/landing.');
});

it('uses public products, markets and the existing destinations in the gated discovery design', function () {
    foreach ([
        ['Willow Clay', 'Speckled stoneware', 'ceramics', 2800],
        ['Reed Studio', 'Woven market basket', 'handwoven', 4800],
        ['Summer Garden', 'Garden bouquet', 'flowers', 2400],
        ['Mountain Metals', 'Dewdrop necklace', 'jewelry', 4200],
    ] as [$name, $title, $category, $price]) {
        $photo = '/images/marketplace/categories/'.$category.'.jpg';
        $shop = Maker::create(['name' => $name, 'slug' => 'fixture-'.$category, 'city' => 'Greenville',
            'story' => 'Preview maker', 'status' => 'approved', 'approved_at' => now(), 'image_url' => $photo]);
        Listing::create(['maker_id' => $shop->id, 'title' => $title, 'slug' => 'example-'.$category,
            'category' => $category, 'description' => 'Preview listing', 'images' => [$photo], 'price_cents' => $price,
            'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    $host = User::factory()->create();
    $start = now('America/New_York')->next('Saturday')->setTime(9, 0)->utc();
    foreach (['market' => 'Spring Market', 'makers-meadow' => 'Saturday on Main', 'maker' => 'Artisan Market'] as $image => $name) {
        Market::create(['name' => $name, 'slug' => 'example-'.$image, 'status' => 'published', 'address' => 'Greenville, SC',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'created_by' => $host->id,
            'image_url' => '/images/marketplace/welcome/'.$image.'.webp']);
        $start = $start->addWeek();
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $home = $this->get($this->base.'/')->assertOk()->assertSee('data-basket-feature')
        ->assertSee('basket/landing.css')->assertSee('basket/landing.js')
        ->assertSee('Find us between')->assertSee('Saturdays.')->assertSee('name="find"', false)
        ->assertSee('Shop handmade')->assertSee('Find a market')->assertSee('Search markets, makers & goods')
        ->assertSee('Shop by craft')->assertSee('Start a shop')->assertSee('List a market')
        ->assertSee('Speckled stoneware')->assertSee('$28.00')->assertSee('Spring Market')->assertSee('Western NC')
        ->assertDontSee('class="home-personal"', false)->assertSee('autoplay muted playsinline loop preload="none"', false)
        ->assertDontSee('Your community')->assertDontSee('What brings you by?');
    $home->assertSeeTextInOrder(['Travelers Rest, SC', 'Greenville, SC', 'Anderson, SC', 'Saluda, NC', 'Banner Elk, NC',
        'Find us between', 'Saturdays.', 'Shop handmade', 'Find a market'])
        ->assertSee('/watch/clips')->assertDontSee('/films/wheel')->assertDontSee('mb-next-slide')
        ->assertSee('class="mb-film-progress"', false)->assertSee('class="mb-film-dot"', false);
    expect(substr_count($home->getContent(), 'class="mb-film-dot"'))->toBe(5);
    expect(substr_count($home->getContent(), 'class="mb-film-place"'))->toBe(5);
    expect(substr_count($home->getContent(), '<video class="mb-film"'))->toBe(1);
    $home->assertSee('class="mb-film-still is-current" src="/images/marketplace/films/travelers-rest.webp"', false)
        ->assertDontSee('>Play video</span>', false);
    foreach (['travelers-rest', 'greenville', 'anderson', 'saluda', 'banner-elk'] as $film) {
        $home->assertSee('data-poster="/images/marketplace/films/'.$film.'.webp"', false)
            ->assertSee('data-film="/images/marketplace/films/'.$film.'"', false);
        foreach (['.webp', '.mp4', '-portrait.mp4'] as $suffix) {
            expect(filesize(public_path('images/marketplace/films/'.$film.$suffix)))->toBeGreaterThan(0);
        }
    }
    $home->assertDontSee('/shop/category/art-prints', false)->assertDontSee('/shop/category/candles', false);
    foreach (['/shop', '/markets', '/join/maker', '/shop/category/flowers', '/shop/category/ceramics', '/shop/category/jewelry', '/shop/category/handwoven', '/organizer/setup', '/products/example-ceramics', '/markets/example-market'] as $path) {
        $home->assertSee('href="'.$this->base.$path.'"', false);
    }
    foreach (['/stories', '/watch', '/sell', '/makers'] as $path) {
        $home->assertSee('href="'.$path.'"', false);
    }
    $home->assertSee('/markets#map');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/home.html', $home->getContent());
        config(['marketplace.profile' => 'markets']);
        $tent = $this->get($this->base.'/')->assertOk()->assertSee('Find us between')->assertSee('/tent/cream.svg')
            ->assertSee('data-tent-logo')->assertSee('Markets & Makers')->assertDontSee('Maker & Basket');
        File::put(storage_path('framework/testing/basket-review/tent-home.html'), $tent->getContent());
        config(['marketplace.profile' => null]);
        config(['marketplace.basket_design_preview' => false]);
        File::put($directory.'/before-home.html', $this->get($this->base.'/')->assertOk()->getContent());
        config(['marketplace.basket_design_preview' => true]);
    }

    $customer = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $member = $this->withSession(['marketplace_identity' => $customer->id])->get($this->base.'/')->assertOk()
        ->assertSeeInOrder(['Your community', 'New post', 'Spring Market', 'Friends &amp; Circles', 'Fresh from the makers'], false)
        ->assertDontSee('data-basket-feature')->assertDontSee('basket/landing.js')->assertDontSee('marketplace/films/')
        ->assertSee('class="home-personal"', false)->assertSeeTextInOrder(['My orders', 'Saved finds'])->assertSee('/account/orders')->assertSee('/account/favorites');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::put($directory.'/member-home.html', $member->getContent());
    }
    $this->get($this->base.'/?find=Speckled')->assertOk()->assertSee('Speckled stoneware')
        ->assertDontSee('Garden bouquet')->assertSee('Clear search')->assertDontSee('data-basket-feature')
        ->assertDontSee('basket/landing.js')->assertSee('aria-label="Save Speckled stoneware"', false);
});

it('preserves the two private destinations through guest sign in', function () {
    foreach (['orders' => 'orders', 'favorites?view=saved' => 'favorites-saved'] as $path => $intent) {
        $this->get($this->base.'/account/'.$path)
            ->assertRedirect(route('marketplace.public.account', ['role' => 'customer', 'return_to' => $intent]));
    }
});

it('keeps home polls within their current audience and out of guest and search results', function () {
    config(['marketplace.profile' => 'markets', 'marketplace.customer_posts' => false]);
    $viewer = Identity::create(['email' => 'viewer@example.test', 'active' => true]);
    $founder = Identity::create(['email' => 'founder@example.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $founder->id, 'public_name' => 'Penny', 'discoverable' => true],
        ['identity_id' => $viewer->id, 'public_name' => 'June', 'discoverable' => true],
    ]);
    $add = function ($visibility, $name, $body) use ($founder) {
        $group = app(MakerCircles::class)->createPersonal($founder, $name, 'Local Saturday meetups', $visibility);
        $post = CommunityEntry::create(['identity_id' => $founder->id, 'request_key' => (string) Str::uuid(),
            'actor_kind' => 'customer', 'public_name' => 'Penny', 'status' => 'published', 'body' => $body, 'published_at' => now()->subMinutes(12)]);
        DB::table('marketplace_circle_posts')->insert(['entry_id' => $post->id, 'circle_id' => $group,
            'poll_options' => json_encode(['Travelers Rest', 'Greenville'])]);

        return [$group, $post];
    };
    [$public, $poll] = $add('public', 'Upstate Market Finds', 'Where should we meet Saturday?');
    [$private, $hidden] = $add('private', 'Sunrise meetup', 'Which studio will host us?');
    $this->get($this->base.'/')->assertOk()->assertDontSee('data-circle-poll')->assertDontSee($hidden->body);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($this->base.'/')->assertOk()
        ->assertDontSee('Join Upstate Market Finds')->assertDontSee($hidden->body);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $home = $this->withSession(['marketplace_identity' => $viewer->id, 'marketplace_authenticated_at' => now()->timestamp])
        ->get($this->base.'/')->assertOk()->assertSee('Your community')->assertSee($poll->body)
        ->assertSee('data-circle-poll')->assertSee('Join Upstate Market Finds')->assertSee('Travelers Rest')
        ->assertDontSee('Sunrise meetup')->assertDontSee($hidden->body);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/circle-home.html'), $home->getContent());
    }
    $this->postJson($this->base.'/community/entries/'.$poll->id.'/vote', ['choice' => 2])->assertOk()->assertJsonPath('total', 1);
    $this->postJson($this->base.'/community/entries/'.$poll->id.'/like', ['liked' => true])->assertOk()->assertJsonPath('likes', 1);
    $this->get($this->base.'/')->assertOk()->assertSee('data-option="2" value="0"', false)
        ->assertSee('Unlike post')->assertSee('/community/posts/'.$poll->id.'#comments');
    $key = ['actor_kind' => 'person', 'actor_id' => $viewer->id, 'circle_id' => $private];
    foreach (['invited', 'requested', 'member', 'removed'] as $state) {
        DB::table('marketplace_circle_members')->updateOrInsert($key, ['status' => $state]);
        $page = $this->get($this->base.'/')->assertOk();
        if ($state === 'member') {
            $page->assertSee('Private Circle')->assertSee($hidden->body)->assertDontSee('data-share-post')
                ->assertSee('/circles/'.$private.'?compose=1#discussion')->assertDontSee($poll->body);
            expect($page->headers->get('Cache-Control'))->toContain('private', 'no-store');
            DB::table('marketplace_social_people')->where('identity_id', $viewer->id)->update(['discoverable' => false]);
            $this->get($this->base.'/')->assertOk()->assertSee($hidden->body);
            DB::table('marketplace_social_people')->where('identity_id', $viewer->id)->update(['discoverable' => true]);
            $this->get($this->base.'/?find=studio')->assertOk()->assertDontSee('data-circle-poll')->assertDontSee($hidden->body);
        } else {
            $page->assertDontSee($hidden->body)->assertDontSee('Sunrise meetup')->assertSee($poll->body);
        }
    }
    $this->from($this->base.'/')->post($this->base.'/community/network/circles/'.$public.'/members', [
        'actor' => 'person:'.$viewer->id, 'action' => 'join',
    ])->assertRedirect($this->base.'/');
    $this->get($this->base.'/')->assertOk()->assertDontSee('Join Upstate Market Finds')
        ->assertSee('/circles/'.$public.'?compose=1#discussion');
    $poll->update(['reported_at' => now()]);
    $this->get($this->base.'/')->assertOk()->assertDontSee($poll->body);
    $poll->update(['reported_at' => null]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $viewer->id,
        'high_id' => $founder->id, 'high_blocked' => true]);
    $this->get($this->base.'/')->assertOk()->assertDontSee($poll->body)->assertDontSee('Upstate Market Finds');
});

it('prefers friends and followed shops and markets over unconnected public updates', function () {
    config(['marketplace.customer_posts' => true]);
    $viewer = Identity::create(['email' => 'me@example.test', 'active' => true]);
    $friend = Identity::create(['email' => 'friend@example.test', 'active' => true]);
    $owner = Identity::create(['email' => 'studio@example.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $friend->id, 'public_name' => 'Dee', 'discoverable' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $viewer->id, 'high_id' => $friend->id, 'accepted' => true]);
    $maker = Maker::create(['name' => 'Clay shop', 'slug' => 'clay', 'city' => 'Greenville', 'story' => 'Ceramics', 'status' => 'approved']);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    Listing::create(['maker_id' => $maker->id, 'title' => 'Blue glazes', 'slug' => 'blue-glazes',
        'category' => 'ceramics', 'description' => 'Preview listing', 'price_cents' => 2500, 'images' => ['/images/marketplace/categories/ceramics.jpg'],
        'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    DB::table('marketplace_maker_follows')->insert(['identity_id' => $viewer->id, 'maker_id' => $maker->id]);
    $event = Market::create(['name' => 'Meetup', 'slug' => 'meetup', 'address' => 'North Main', 'status' => 'published',
        'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(4), 'created_by' => User::factory()->create()->id]);
    MarketOrganizer::create(['market_id' => $event->id, 'identity_id' => $owner->id, 'status' => 'approved', 'requested_name' => $event->name]);
    app(MarketFollows::class)->set($viewer, 'market-'.$event->id, true);

    $post = fn ($who, $name, $body, $attrs = []) => CommunityEntry::create($attrs + [
        'identity_id' => $who->id, 'actor_kind' => 'customer', 'public_name' => $name, 'body' => $body,
        'status' => 'published', 'published_at' => now(), 'request_key' => (string) Str::uuid(),
    ]);
    $post($friend, 'Dee', 'Fresh corn at the square');
    $post($friend, 'Market member', 'Alias should stay separate');
    $post($owner, $maker->name, 'Pottery demonstration', ['actor_kind' => 'maker', 'maker_id' => $maker->id]);
    $post($owner, $event->name, 'Our weekend lineup', ['actor_kind' => 'market', 'market_id' => $event->id]);
    $post($friend, 'Dee', 'Pending submission', ['status' => 'pending']);
    $post($friend, 'Dee', 'Future submission', ['published_at' => now()->addDay()]);
    $other = Maker::create(['name' => 'Weaving shop', 'slug' => 'weaving', 'city' => 'Greenville', 'story' => 'Loom', 'status' => 'approved']);
    $post($owner, $other->name, 'Unfollowed weaving lesson', ['actor_kind' => 'maker', 'maker_id' => $other->id]);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($this->base.'/')->assertOk()
        ->assertSee('/community/network/me?compose=1')
        ->assertSeeInOrder(['Our weekend lineup', 'Pottery demonstration', 'Fresh corn at the square'])
        ->assertDontSee('Pending submission')->assertDontSee('Future submission')->assertDontSee('Alias should stay separate')
        ->assertDontSee('Unfollowed weaving lesson');
    DB::table('marketplace_social_people')->where('identity_id', $friend->id)->update(['discoverable' => false]);
    $this->get($this->base.'/')->assertOk()->assertDontSee('Fresh corn at the square')->assertSee('Blue glazes');
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $viewer->id, 'high_id' => $owner->id, 'low_blocked' => true]);
    $this->get($this->base.'/')->assertOk()->assertDontSee('Pottery demonstration')->assertDontSee('Our weekend lineup')
        ->assertDontSee('Clay shop')->assertDontSee('Blue glazes');
    $this->get($this->base.'/?find=Blue')->assertOk()->assertDontSee('Blue glazes');
});

it('links to an available Clip with separate return anchors on the feature and the Watch shelf', function () {
    config(['marketplace.profile' => 'markets']);
    $member = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $maker = Maker::create(['name' => 'Field Notes', 'slug' => 'field-notes', 'status' => 'approved',
        'city' => 'Easley', 'story' => 'A day among the market stalls.', 'approved_at' => now()->subMonth()]);
    Storage::set('marketplace_video', Storage::fake('home_community_video'));
    foreach ([['long', 'A morning at the market'], ['short', 'Along the stalls'], ['short', 'Unlisted story']] as [$format, $title]) {
        $path = 'renders/'.Str::slug($title).'.mp4';
        Storage::disk('marketplace_video')->put($path, 'local render fixture');
        MakerVideo::create(['maker_id' => $maker->id, 'title' => $title, 'format' => $format, 'theme' => 'behind-the-scenes',
            'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => $path, 'duration' => $format === 'long' ? 78 : 30,
            'status' => 'approved', 'publish_at' => now()->subMinutes(MakerVideo::count() + 1), 'revision' => 1,
            'studio_options' => ['visibility' => $title === 'Unlisted story' ? 'unlisted' : 'public']]);
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $short = MakerVideo::where('title', 'Along the stalls')->sole();
    $home = $this->withSession(['marketplace_identity' => $member->id])->get($this->base.'/')->assertOk()
        ->assertSeeInOrder(['data-watch-home', 'mb-spotlight', '/watch/'.$short->id, 'home-feature-'.$short->id, 'home-clip-'.$short->id])
        ->assertDontSee('Unlisted story')->assertDontSee('private/raw.mp4');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/clip-home.html'), $home->getContent());
    }
});
