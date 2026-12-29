<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MakerWelcome;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceFeed;
use App\Services\Marketplace\StoryFinds;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeSecond();
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'stories.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.profile' => 'markets', 'marketplace.customer_posts' => true, 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->site = 'https://stories.test';
    $this->owner = Identity::create(['email' => 'maker@stories.test', 'active' => true]);
    $this->viewer = Identity::create(['email' => 'shopper@stories.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Studio', 'slug' => 'studio', 'status' => 'approved', 'approved_at' => now()->subWeek(),
        'city' => 'Easley', 'story' => 'Hand-thrown pottery.']);
    $this->member = ['marketplace_identity' => $this->viewer->id];
    $this->role = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    Storage::fake('marketplace_video')->put('test.mp4', 'local example');
    $this->video = fn (array $attrs = []) => MakerVideo::create($attrs + [
        'maker_id' => $this->maker->id, 'title' => 'A morning in the studio', 'format' => 'short', 'status' => 'approved',
        'publish_at' => now(), 'revision' => 1, 'source_type' => 'video/mp4', 'source_path' => 'raw.mp4', 'render_path' => 'test.mp4',
    ]);
    $this->listing = fn () => $this->maker->listings()->create([
        'slug' => 'blue-cup', 'title' => 'Cobalt cup', 'variant_label' => 'Large', 'category' => 'Ceramics', 'status' => 'approved',
        'description' => 'Speckled blue mug', 'price_cents' => 3100, 'stock_quantity' => 2, 'images' => ['/images/marketplace/categories/ceramics.jpg'],
    ]);
    $this->event = fn () => Market::create(['name' => 'Saturday gathering', 'slug' => 'gathering', 'status' => 'published',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'timezone' => 'America/New_York', 'address' => 'Easley, SC', 'created_by' => 1]);
    $this->story = fn (array $attrs) => CommunityEntry::create($attrs + [
        'identity_id' => $this->owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'maker',
        'public_name' => 'Local maker', 'body' => 'A day in the studio', 'status' => 'published', 'published_at' => now(),
    ]);
});

it('shows one current offer for a clip and saves the exact item privately, without shopping or attendance mutations', function () {
    config(['marketplace.product_reviews' => true]);
    $video = ($this->video)();
    $listing = ($this->listing)();
    $video->tags()->create(['product_key' => 'marketplace:'.$listing->id, 'label' => 'Old name', 'active' => true]);
    $review = ProductReview::create(['order_line_id' => 41, 'identity_id' => $this->viewer->id, 'maker_id' => $listing->maker_id,
        'listing_id' => $listing->id, 'rating' => 4, 'body' => 'Private review context', 'status' => 'published', 'published_at' => now()]);
    $guest = $this->get($this->site.'/stories')->assertOk()->assertSee('return_item='.$listing->id)
        ->assertSee('Cobalt cup · Large')->assertSee('$31.00')->assertSee('4.0/5 · 1 verified review')
        ->assertDontSee('Old name')->assertDontSee('Private review context')->assertDontSee('data-story-save>');
    $action = $guest->viewData('posts')->where('kind', 'video')->sole()['action'];
    expect($action['url'])->toBe($this->site.'/products/blue-cup')->and($action['photo'])->toBe('/images/marketplace/categories/ceramics.jpg');
    $this->postJson($action['save'], ['selected' => 1])->assertForbidden();
    $review->update(['status' => 'hidden']);
    $listing->update(['price_cents' => 3500]);
    $this->withSession($this->member)->get($this->site.'/stories')->assertOk()->assertSee('$35.00')
        ->assertSee('data-story-save')->assertDontSee('$31.00')->assertDontSee('1 verified review');
    foreach ([1, 2] as $attempt) {
        $this->postJson($action['save'], ['selected' => 1, 'identity_id' => $this->owner->id])->assertOk()->assertJsonPath('selected', true);
    }
    $this->assertDatabaseCount('marketplace_product_preferences', 1);
    $this->assertDatabaseHas('marketplace_product_preferences', ['identity_id' => $this->viewer->id, 'kind' => 'saved', 'listing_id' => $listing->id]);
    $this->get($this->site.'/account/favorites?view=saved')->assertOk()->assertSee('Cobalt cup');
    $this->get($this->site.'/stories')->assertOk()->assertSee('Saved privately · View saved products')->assertSessionMissing('marketplace_cart');
    $listing->update(['stock_quantity' => 0]);
    $this->get($this->site.'/stories')->assertOk()->assertDontSee('Cobalt cup · Large')->assertDontSee('data-story-find');
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    Http::assertNothingSent();
});

it('falls back to an explicitly linked, confirmed date and leaves reminders and attendance alone', function () {
    $event = ($this->event)();
    $event->makers()->attach($this->maker->id, ['status' => 'approved', 'booth' => 'B4', 'notes' => 'Confidential access code']);
    $video = ($this->video)(['studio_options' => ['market_id' => $event->id]]);
    $unrelated = ($this->video)(['title' => 'Unrelated clip']);
    $video->tags()->create(['product_key' => 'marketplace:999', 'label' => 'Missing tag']);
    ($this->story)(['maker_id' => $this->maker->id, 'story_context' => ['format' => 'update', 'event' => $event->id]]);
    $guest = $this->get($this->site.'/stories')->assertOk()->assertSee('Booth B4')->assertSee($event->dateLabel())
        ->assertDontSee('Confidential access code')->assertDontSee('Missing tag');
    $posts = $guest->viewData('posts')->where('kind', 'video')->keyBy('record.id');
    expect($posts[$unrelated->id]['action'])->toBeNull()->and($posts[$video->id]['action']['url'])->toContain('maker=studio#directory');
    $save = $posts[$video->id]['action']['save'];
    $this->postJson($save)->assertForbidden();
    $this->withSession($this->member)->postJson($save)->assertOk()->assertJsonPath('selected', true);
    $this->assertDatabaseHas('marketplace_saved_events', ['identity_id' => $this->viewer->id, 'market_id' => $event->id, 'text_reminder' => false]);
    DB::table('marketplace_saved_events')->update(['text_reminder' => true]);
    $this->postJson($save)->assertOk();
    $this->assertDatabaseCount('marketplace_saved_events', 1);
    $this->assertDatabaseHas('marketplace_saved_events', ['text_reminder' => true]);
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $this->get($this->site.'/account/my-markets')->assertOk()->assertSee($event->name);
    $this->get($this->site.'/stories')->assertOk()->assertSee('Saved privately · View My Markets');
    $event->makers()->updateExistingPivot($this->maker->id, ['status' => 'applied']);
    $this->get($this->site.'/stories')->assertOk()->assertDontSee('Booth B4')->assertDontSee('data-story-find')->assertSee('Lineup changed');
    $event->makers()->updateExistingPivot($this->maker->id, ['status' => 'approved']);
    app(MarketNotices::class)->save('market:'.$event->id, $event->id, ['notice_type' => 'cancelled', 'notice_text' => 'Closed for weather'], false);
    $this->get($this->site.'/stories')->assertOk()->assertDontSee('data-story-find')->assertSee('Market canceled');
    $this->withSession(['marketplace_identity' => $this->owner->id])->postJson($save)->assertGone();
    $this->assertDatabaseCount('marketplace_saved_events', 1);
});

it('keeps a shared welcome and its discussion, removing only the same eligible standalone edition across discovery pages', function () {
    $this->maker->update(['slug' => 'john-collins-moloul']);
    $clip = ($this->video)(['id' => MakerWelcome::VIDEO, 'captions' => 'WEBVTT', 'publish_at' => now()->subHour()]);
    $welcome = ($this->story)(['actor_kind' => 'customer', 'body' => 'Come find us on Saturdays.',
        'story_context' => ['format' => 'welcome', 'video_ref' => $clip->id.':'.$clip->revision]]);
    ($this->story)(['actor_kind' => 'customer', 'parent_id' => $welcome->id, 'body' => 'Where can we meet you?']);
    foreach (range(1, 9) as $i) {
        ($this->story)(['maker_id' => $this->maker->id, 'published_at' => now()->subMinutes($i)]);
    }
    $first = $this->get($this->site.'/stories')->assertOk()->assertSee($welcome->body)->assertSee(MakerWelcome::link($clip))
        ->assertSee('data-story-captions')->assertDontSee('post-video-'.$clip->id)->assertDontSee('/tent/welcome.js');
    expect($first->viewData('posts')->total())->toBe(11);
    $this->getJson($first->viewData('nextPage'))->assertOk()->assertDontSee('post-video-'.$clip->id);
    $this->get($this->site.'/community/posts/'.$welcome->id)->assertOk()->assertSee('Where can we meet you?');
    DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->viewer->id, 'maker_id' => $this->maker->id]);
    $this->withSession($this->member)->get($this->site.'/stories?feed=following&posts=2')->assertOk()->assertSee('post-video-'.$clip->id);
    $clip->update(['revision' => 2]);
    $this->get($this->site.'/stories?posts=2')->assertOk()->assertSee('post-video-'.$clip->id);
    $clip->update(['revision' => 1]);
    $welcome->update(['status' => 'withdrawn']);
    $this->get($this->site.'/stories?posts=2')->assertOk()->assertSee('post-video-'.$clip->id);
});

it('breaks recent runs across pages, keeping every post and the original Following order', function () {
    $other = Maker::create(['name' => 'Another studio', 'slug' => 'another', 'status' => 'approved',
        'approved_at' => now()->subDays(8), 'city' => 'Greenville', 'story' => 'Handmade glass.']);
    foreach ([$this->maker, $other] as $maker) {
        DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->viewer->id, 'maker_id' => $maker->id]);
    }
    $all = collect(range(1, 22))->map(fn ($i) => ($this->video)(['maker_id' => $i <= 13 ? $this->maker->id : $other->id, 'publish_at' => now()->subMinutes($i)]));
    $feed = app(MarketplaceFeed::class);
    $cards = collect();
    foreach ([1, 2, 3] as $page) {
        request()->query->set('posts', $page);
        $cards = $cards->concat($feed->page($this->viewer, false)['posts']->getCollection());
        $following = $feed->page($this->viewer, true)['posts']->getCollection()->where('kind', 'video')->pluck('record.id');
        expect($following->all())->toBe($all->forPage($page, 8)->pluck('id')->all());
    }
    expect($cards->map(fn ($card) => $card['kind'].':'.$card['record']->id)->unique())->toHaveCount(24);
    foreach ($cards->pluck('maker.id')->sliding(3) as $three) {
        expect($three->unique())->toHaveCount(2);
    }
});

it('batches tag and preference lookups and rejects inactive and foreign tags', function () {
    $listing = ($this->listing)();
    $other = Maker::create(['name' => 'Neighbor', 'slug' => 'neighbor', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Handmade glass.']);
    $cards = collect(range(1, 8))->map(function ($i) use ($listing, $other) {
        $maker = $i === 8 ? $other : $this->maker;
        $record = ($this->video)(['maker_id' => $maker->id]);
        $record->tags()->create(['product_key' => 'marketplace:'.$listing->id, 'label' => 'Pinned', 'active' => $i !== 7]);

        return ['kind' => 'video', 'record' => $record, 'maker' => $maker];
    });
    $finds = app(StoryFinds::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $finds->attach($cards->take(1), $this->viewer);
    $one = count(DB::getQueryLog());
    DB::flushQueryLog();
    $result = $finds->attach($cards, $this->viewer);
    $eight = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($eight)->toBe($one)->and($result->pluck('action')->filter())->toHaveCount(6)
        ->and($result[6]['action'])->toBeNull()->and($result[7]['action'])->toBeNull();
});

it('mixes public friend, local maker and market updates without surfacing a blocked member or private town', function () {
    $friend = Identity::create(['email' => 'friend@stories.test', 'active' => true]);
    $local = Maker::create(['name' => 'Nearby', 'slug' => 'nearby', 'status' => 'approved', 'approved_at' => now()->subDays(7),
        'city' => 'Greenville', 'story' => 'Glass studio']);
    $event = ($this->event)();
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->viewer->id, 'town' => 'gReEnViLlE']);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->viewer->id,
        'high_id' => $friend->id, 'accepted' => true]);
    $newest = ($this->video)();
    foreach (range(1, 9) as $i) {
        ($this->video)(['publish_at' => now()->subMinutes($i)]);
    }
    $organizer = ($this->story)(['actor_kind' => 'market', 'market_id' => $event->id, 'published_at' => now()->subHour()]);
    $shop = ($this->story)(['maker_id' => $local->id, 'published_at' => now()->subHours(2)]);
    $personal = ($this->story)(['identity_id' => $friend->id, 'actor_kind' => 'customer',
        'body' => 'My Sunday favorites', 'published_at' => now()->subHours(3)]);
    $page = $this->withSession($this->member)->get($this->site.'/stories')->assertOk()->assertDontSee('gReEnViLlE');
    expect($page->viewData('posts')->take(4)->pluck('record')->map(fn ($model) => $model->id)->all())
        ->toBe([$newest->id, $personal->id, $shop->id, $organizer->id]);
    DB::table('marketplace_friendships')->update(['high_blocked' => true]);
    $this->get($this->site.'/stories')->assertOk()->assertDontSee('My Sunday favorites');
});
