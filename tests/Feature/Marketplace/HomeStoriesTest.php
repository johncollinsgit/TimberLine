<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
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
    $saturday = now('America/New_York')->next('Saturday')->setTime(10, 0)->utc();
    $this->market = Market::create(['name' => 'Example Saturday Market', 'slug' => 'example-market', 'status' => 'published', 'address' => 'Greenville, SC', 'starts_at' => $saturday, 'ends_at' => $saturday->copy()->addHours(3), 'created_by' => User::factory()->create()->id, 'image_url' => '/images/marketplace/welcome/market.webp']);
    MarketOrganizer::create(['identity_id' => $this->owner->id, 'market_id' => $this->market->id, 'status' => 'approved', 'requested_name' => $this->market->name]);
    $this->note = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'maker', 'maker_id' => $this->maker->id, 'public_name' => $this->maker->name, 'body' => 'Fresh from the kiln. See you at the market this weekend!', 'status' => 'published', 'published_at' => now()->subMinute()]);
    $this->update = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => Str::uuid(), 'actor_kind' => 'market', 'market_id' => $this->market->id, 'public_name' => $this->market->name, 'body' => 'Meet the neighbors behind your favorite local shops.', 'status' => 'published', 'published_at' => now()->subMinutes(2)]);
});

it('sets and clears a private town from Following without changing profile or follows', function () {
    config(['marketplace.basket_design_preview' => true]);
    $easley = Maker::create(['name' => 'Ember and Wick', 'slug' => 'ember-studio', 'city' => 'Easley', 'story' => 'Candles', 'status' => 'approved', 'approved_at' => now()]);
    $url = $this->base.'/stories?feed=following&find=1';
    $endpoint = $this->base.'/stories/town';
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    if (getenv('LOCAL_CAPTURE')) {
        $this->withVite();
    }
    $capture = function ($page, string $step) {
        if ($label = getenv('LOCAL_CAPTURE')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/local-'.$label.'-'.$step.'.html', $page->getContent());
        }
    };
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->customer->id, 'bio' => 'Private bio', 'photo' => 'portrait-data']);
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->owner->id, 'town' => 'Easley']);
    $start = $this->get($url)->assertOk();
    $capture($start, 'start');
    $start->assertSee('Choose town');
    $this->post($endpoint, ['action' => 'save', 'town' => '  gReEnViLLe  ', 'identity_id' => $this->owner->id])->assertRedirect($url.'#local-town');
    $this->get($url)->assertOk()->assertSee('Change town')->assertSeeInOrder([$this->maker->name, $easley->name])
        ->assertDontSee('gReEnViLLe')->assertDontSee('Private bio');
    expect(DB::table('marketplace_customer_profiles')->where('identity_id', $this->customer->id)->first())->toMatchObject([
        'town' => 'gReEnViLLe', 'bio' => 'Private bio', 'photo' => 'portrait-data',
    ]);
    expect(DB::table('marketplace_customer_profiles')->where('identity_id', $this->owner->id)->value('town'))->toBe('Easley');
    $this->get($url.'&near=Easley')->assertOk()->assertSee($easley->name)->assertDontSee($this->maker->name);
    $this->post($endpoint, ['action' => 'save', 'town' => 'Nowhere Unique'])->assertRedirect($url.'#local-town');
    $this->get($url)->assertOk()->assertSee('No local makers to suggest yet')->assertDontSee('Nowhere Unique');
    $this->post($endpoint, ['action' => 'save', 'town' => str_repeat('a', 101)])->assertRedirect($url.'#local-town')->assertSessionHasErrorsIn('followingTown', 'town');
    $this->get($url)->assertSee('data-local-town id="local-town" open', false);
    $this->post($endpoint, ['action' => 'clear'])->assertRedirect($url.'#local-town');
    $this->get($url)->assertOk()->assertSee('Choose town');
    expect(DB::table('marketplace_customer_profiles')->where('identity_id', $this->customer->id)->value('town'))->toBeNull()
        ->and(DB::table('marketplace_maker_follows')->count())->toBe(0);
    $this->flushSession();
    $this->post($endpoint, ['action' => 'save', 'town' => 'Easley'])->assertForbidden();
});

it('offers a rotating new local shop alongside a populated chronological Following feed', function () {
    config(['marketplace.basket_design_preview' => true]);
    $this->freezeSecond();
    $url = $this->base.'/stories?feed=following';
    $finder = $url.'&find=1';
    $endpoint = $this->base.'/stories/town';
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $this->post($this->base.'/makers/example-clay/follow', ['feed' => 'following', 'following' => 1])->assertRedirect($url.'#feed');
    $this->note->replicate()->fill(['request_key' => Str::uuid(), 'body' => 'New mugs', 'published_at' => now()])->save();
    $makers = [];
    foreach (['linen' => 'Greenville', 'candles' => 'Greenville', 'outside' => 'Easley', 'closed' => 'Greenville', 'legacy' => 'Greenville', 'team' => 'Greenville', 'blocked' => 'Greenville'] as $slug => $city) {
        [$name, $photo] = match ($slug) {
            'linen' => ['Bright Loom', 'handwoven'],
            'candles' => ['Grove Light', 'candles'],
            default => [ucfirst($slug).' Studio', 'ceramics'],
        };
        $makers[$slug] = Maker::create(['slug' => 'nearby-'.$slug, 'name' => $name, 'city' => $city,
            'story' => 'Locally made', 'status' => $slug === 'closed' ? 'pending' : 'approved',
            'approved_at' => now()->subDay(), 'created_at' => $slug === 'legacy' ? now()->subDays(60) : now()->subDay(),
            'image_url' => '/images/marketplace/categories/'.$photo.'.jpg']);
    }
    Membership::create(['maker_id' => $makers['team']->id, 'identity_id' => $this->customer->id, 'role' => 'owner', 'active' => true]);
    $blocked = Identity::create(['email' => 'blocked-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $makers['blocked']->id, 'identity_id' => $blocked->id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->customer->id, 'high_id' => $blocked->id, 'low_blocked' => true]);
    $capture = function ($page, string $step) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/start-local-'.$step.'.html', $page->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $before = $this->get($url)->assertOk()->assertDontSee('data-new-nearby', false);
    $capture($before, 'before');
    $capture($this->get($finder)->assertOk()->assertSeeText('Choose town'), 'setup');
    $this->post($endpoint, ['action' => 'save', 'town' => 'gReEnViLLe'])->assertRedirect($finder.'#local-town');
    $picker = $this->get($finder)->assertOk()->assertSeeText('Change town')->assertDontSee('gReEnViLLe');
    $capture($picker, 'finder');
    $first = $this->get($url)->assertOk()->assertSee('data-new-nearby', false)
        ->assertSeeInOrder(['New mugs', $this->note->body])->assertDontSee('gReEnViLLe');
    $nextMaker = $first->viewData('newNearby');
    expect($nextMaker->id)->toBeIn([$makers['linen']->id, $makers['candles']->id])
        ->and($picker->viewData('makers')->first()->id)->toBe($nextMaker->id)
        ->and($this->get($url)->viewData('newNearby')->id)->toBe($nextMaker->id)
        ->and($first->viewData('posts')->map(fn ($post) => [$post['kind'], $post['record']->id])->all())
        ->toBe($before->viewData('posts')->map(fn ($post) => [$post['kind'], $post['record']->id])->all());
    expect($this->getJson($url)->assertOk()->json('html'))->not->toContain('data-new-nearby', '/makers/'.$nextMaker->slug);
    $this->get($url.'&posts=2')->assertOk()->assertDontSee('data-new-nearby', false);
    $capture($first, 'after');
    $profile = $this->base.'/makers/'.$nextMaker->slug;
    $capture($this->get($profile)->assertOk()->assertSeeText($nextMaker->name), 'profile');
    expect(DB::table('marketplace_maker_follows')->where('identity_id', $this->customer->id)->count())->toBe(1);

    $this->travel(1)->days();
    $second = $this->get($url)->assertOk()->viewData('newNearby');
    expect($second->id)->not->toBe($nextMaker->id);
    $this->postJson($profile.'/follow', ['feed' => 'following', 'following' => 1])->assertOk()->assertExactJson(['selected' => true]);
    $this->postJson($this->base.'/makers/'.$second->slug.'/follow', ['feed' => 'following', 'following' => 1])
        ->assertOk()->assertExactJson(['selected' => true]);
    $this->get($url)->assertOk()->assertDontSee('data-new-nearby', false);
    $this->post($endpoint, ['action' => 'clear'])->assertRedirect($finder.'#local-town');
    $this->get($url)->assertOk()->assertDontSee('data-new-nearby', false);
    expect(DB::table('marketplace_maker_follows')->where('identity_id', $this->customer->id)->count())->toBe(3);
    Http::assertNothingSent();
});

it('opens Following with makers from the shopper’s town and then shows only their choices, newest first', function () {
    config(['marketplace.basket_design_preview' => true]);
    $this->maker->update(['approved_at' => now()->subDays(40)]);
    $url = $this->base.'/stories?feed=following';
    $this->get($url)->assertOk()->assertSee('Follow your favorite makers')->assertSee('role=customer&amp;return_to=following', false)->assertDontSee('data-first-follow');
    DB::table('marketplace_customer_profiles')->insert([
        'identity_id' => $this->customer->id, 'town' => 'greenville', 'bio' => 'Do not share this',
    ]);
    foreach (['candles' => ['Ember & Wick', 'Easley'], 'handwoven' => ['River Loom', 'Greenville'], 'flowers' => ['Meadow Stems', 'Pickens']] as $slug => [$name, $city]) {
        Maker::create(['name' => $name, 'slug' => $slug, 'city' => $city, 'story' => $name, 'status' => 'approved',
            'approved_at' => now()->subDay(), 'image_url' => '/images/marketplace/categories/'.$slug.'.jpg']);
    }
    $export = function ($page, $name) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/start-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $export($this->get($url)->assertOk(), 'guest');
    $export($this->get($this->base.'/account?role=customer&return_to=following')->assertOk()
        ->assertSee('You’ll return to Following.')->assertSee('name="return_to" value="following"', false), 'login');
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $empty = $this->get($url)->assertOk()->assertSee('data-first-follow')->assertDontSee('Do not share this')
        ->assertSeeInOrder(['River Loom', $this->maker->name, 'Meadow Stems'])
        ->assertDontSee('value="greenville"', false);
    $empty->assertSee('New nearby');
    $export($empty, 'following');
    $export($this->get($url.'&near=Easley')->assertOk()->assertSee('Ember & Wick')
        ->assertDontSee($this->maker->name)->assertSee('data-clear'), 'easley');
    $this->get($url.'&near=Nowhere')->assertSee('No matches');
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->customer->id, 'low_blocked' => true]);
    $this->get($url)->assertDontSee($this->maker->name);
    DB::table('marketplace_friendships')->where('low_id', $this->owner->id)->update(['low_blocked' => false]);
    Maker::where('slug', 'candles')->update(['status' => 'pending']);
    $this->get($url.'&near=Easley')->assertDontSee('Ember & Wick');
    $follow = $this->base.'/makers/example-clay/follow';
    $this->post($follow, ['feed' => 'following', 'following' => 1])->assertRedirect($url.'#feed');
    $stream = $this->get($url)->assertOk()->assertSeeText($this->note->body)->assertDontSee('data-first-follow');
    $export($stream, 'stream');
    $picker = $url.'&find=1';
    $stream->assertSee('class="following-tools"', false)->assertSee('Find makers');
    $this->get($picker)->assertOk()->assertSee('River Loom')->assertDontSee('data-feed-next')
        ->assertDontSee($this->maker->name)->assertDontSeeText($this->note->body);
    $this->get($picker.'&near=Example')->assertSee('start-added')->assertSee('Example Clay Studio')
        ->assertDontSee('aria-label="Follow Example Clay Studio"', false);
    expect($stream->viewData('posts')->pluck('kind')->all())->toBe(['community', 'maker']);
    $this->note->replicate()->forceFill(['request_key' => Str::uuid(), 'body' => 'New mugs', 'published_at' => now()])->save();
    $this->get($url)->assertSeeInOrder(['New mugs', $this->note->body])->assertDontSee('data-first-follow');

    $river = $this->base.'/makers/handwoven/follow';
    foreach ([1, 1, 0, 1] as $selected) {
        $this->postJson($river, ['feed' => 'following', 'following' => $selected])->assertOk()->assertExactJson(['selected' => (bool) $selected]);
        expect(DB::table('marketplace_maker_follows')->where('identity_id', $this->customer->id)->count())->toBe(1 + $selected);
    }
    $this->flushSession();
    $this->get($picker)->assertDontSee('data-first-follow')->assertDontSee('New mugs');
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $export($this->get($url)->assertOk()->assertSeeInOrder(['New mugs', $this->note->body, 'River Loom'])->assertDontSee('Meadow Stems'), 'two');
    $export($this->get($picker)->assertOk()->assertSee('Meadow Stems')->assertDontSee('River Loom')->assertDontSee($this->maker->name), 'more');
    $export($this->get($picker.'&near=River')->assertOk()->assertSee('start-added')->assertSee('River Loom'), 'existing');
    $this->postJson($this->base.'/makers/candles/follow', ['following' => 1])->assertNotFound();
    $this->flushSession();
    $this->postJson($river, ['following' => 1])->assertForbidden();
    Http::assertNothingSent();
});

it('finds a nearby public market from Following and keeps its updates separate from attendance', function () {
    config(['marketplace.basket_design_preview' => true]);
    $fixture = getenv('BASKET_PREVIEW_FIXTURES');
    if ($fixture) {
        $this->withVite();
    }
    $export = function ($page, string $name) use ($fixture): void {
        if ($fixture) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/start-market-'.$name.'.html', $page->getContent());
        }
    };
    $feed = $this->base.'/stories?feed=following';
    $follow = $this->base.'/markets/venues/market-'.$this->market->id.'/follow';
    $fields = ['following' => 1, 'feed' => 'following', 'date' => $this->market->id];
    $this->postJson($follow, $fields)->assertForbidden();
    $this->post($follow, $fields)->assertStatus(303)->assertRedirect($this->base.'/account?role=customer&return_to=following')
        ->assertSessionMissing('mm_follow_venue');
    $export($this->withSession(['marketplace_identity' => $this->customer->id])->get($feed)->assertOk()
        ->assertSee('Choose town')->assertDontSee('Upcoming markets'), 'before');
    $this->get($feed.'&find=1&near=Example+Saturday')->assertSeeText('Upcoming markets')->assertSeeText($this->market->name);
    $this->post($this->base.'/account/profile/town', ['town' => 'Greenville, SC'])->assertRedirect($feed.'&find=1#feed');
    DB::table('marketplace_customer_profiles')->where('identity_id', $this->customer->id)->update(['bio' => 'Private biography']);
    foreach (['Other Greenville' => 'Greenville, NC', 'Greater Greenville Fair' => 'North Greenville, SC', 'No organizer yet' => 'Greenville, SC'] as $name => $address) {
        $date = $this->market->replicate();
        $date->fill(['name' => $name, 'slug' => Str::slug($name), 'address' => $address])->save();
        if ($name !== 'No organizer yet') {
            $date->organizers()->create(['identity_id' => $this->owner->id, 'status' => 'approved', 'requested_name' => $date->name]);
        }
    }
    $cancelled = $this->market->replicate();
    $cancelled->fill(['name' => 'Cancelled local date', 'slug' => 'cancelled-local-date'])->save();
    $cancelled->organizers()->create(['identity_id' => $this->owner->id, 'status' => 'approved', 'requested_name' => $cancelled->name]);
    app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$cancelled->id, $cancelled->id, [
        'notice_type' => 'cancelled', 'notice_text' => 'This date was cancelled.',
    ], false);
    // Earlier matches in a different state must not consume every candidate slot.
    foreach (range(1, 31) as $index) {
        $date = $this->market->replicate()->fill(['name' => 'Across the border '.$index, 'slug' => 'border-'.$index,
            'address' => 'Greenville, NC', 'starts_at' => $this->market->starts_at->copy()->subHour()]);
        $date->save();
        $date->organizers()->create(['identity_id' => $this->owner->id, 'status' => 'approved', 'requested_name' => $date->name]);
    }
    $export($this->get($feed.'&find=1')->assertOk()->assertSeeTextInOrder(['Upcoming markets', $this->market->name])
        ->assertDontSee('value="Greenville, SC"', false)->assertDontSeeText('Private biography')
        ->assertDontSeeText('Across the border')
        ->assertDontSeeText('Other Greenville')->assertDontSeeText('Greater Greenville Fair')
        ->assertDontSeeText('No organizer yet')->assertDontSeeText('Cancelled local date'), 'after-town');
    $this->postJson($follow, ['date' => $cancelled->id] + $fields)->assertGone();
    $this->postJson(route('marketplace.public.markets.follow', 'market-'.$cancelled->id), ['date' => $cancelled->id] + $fields)->assertGone();
    foreach ([1, 1] as $choice) {
        $this->postJson($follow, ['following' => $choice] + $fields)->assertOk()->assertExactJson(['selected' => true]);
    }
    $export($this->get($feed)->assertOk()->assertSeeText($this->update->body)->assertDontSeeText($this->note->body), 'only');
    $export($this->get($feed.'&find=1')->assertOk()->assertSee('aria-label="Unfollow '.$this->market->name.'"', false), 'selected');
    expect(\App\Models\Marketplace\Operation::where('kind', 'market_follow')->count())->toBe(1)
        ->and(DB::table('marketplace_market_rsvps')->count())->toBe(0)
        ->and(DB::table('marketplace_saved_events')->count())->toBe(0);
    $this->postJson($follow, ['following' => 0] + $fields)->assertOk()->assertExactJson(['selected' => false]);
    $this->get($feed)->assertDontSeeText($this->update->body);
    $this->post($follow, $fields)->assertStatus(303)->assertRedirect($feed.'#feed');
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->customer->id, 'low_blocked' => true]);
    $this->get($feed)->assertOk()->assertDontSeeText($this->update->body)->assertDontSeeText($this->market->name);
    Http::assertNothingSent();
});

it('suggests one date per public venue and rejects an old date removed from that venue', function () {
    $venue = 'fixture-river-market';
    config(['marketplace_venues' => [$venue => [
        'name' => 'River Market', 'place' => 'River Park', 'address' => '18 River Lane, Greenville, SC 29601',
    ]]]);
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->customer->id, 'town' => 'Greenville']);
    $fixtures = [];
    foreach (['River Opening', 'Second Saturday'] as $index => $title) {
        $date = $this->market->replicate();
        $date->fill(['name' => $title, 'slug' => Str::slug($title), 'starts_at' => now()->addDays(1 + $index),
            'ends_at' => now()->addDays(1 + $index)->addHours(3)])->save();
        MarketSource::create(['market_id' => $date->id, 'source_key' => 'local:pin:'.$date->id,
            'source_url' => 'https://events.example.test', 'venue_slug' => $venue, 'verified_on' => now()->toDateString(),
            'content_hash' => hash('sha256', $title)]);
        $fixtures[] = $date;
    }
    $feed = $this->base.'/stories?feed=following';
    $this->withSession(['marketplace_identity' => $this->customer->id])->get($feed)->assertOk()
        ->assertSeeText('River Opening')->assertDontSeeText('Second Saturday')->assertSee('aria-label="Follow River Market"', false);
    $fixtures[0]->update(['superseded_by_market_id' => $fixtures[1]->id]);
    $this->postJson(route('marketplace.public.markets.follow', $venue),
        ['following' => 1, 'feed' => 'following', 'date' => $fixtures[0]->id])->assertGone();
    $this->get($feed)->assertOk()->assertSeeText('Second Saturday')->assertDontSeeText('River Opening');
});

it('joins a followed event and a maker in publication order and opens the original discussion', function () {
    config(['marketplace.basket_design_preview' => true]);
    $export = function ($page, string $name) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/follow-market-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $guide = $this->base.route('marketplace.public.markets.show', $this->market->slug, absolute: false);
    $feed = $this->base.route('marketplace.public.stories', ['feed' => 'following'], absolute: false);
    $follow = $this->base.route('marketplace.public.markets.follow', 'market-'.$this->market->id, absolute: false);
    $discussion = $this->base.route('marketplace.public.community.show', ['entry' => $this->update->id, 'feed' => 'following'], absolute: false);
    $export($this->get($guide)->assertOk(), 'guide');
    $this->post($follow, ['following' => 1])->assertRedirect($guide);
    $marketOnly = $this->get($feed)->assertOk();
    $this->post($this->base.'/makers/example-clay/follow', ['following' => 1, 'feed' => 'following'])->assertRedirect($feed.'#feed');
    $export($selected = $this->get($guide)->assertOk(), 'selected');
    $export($stream = $this->get($feed)->assertOk(), 'stream');
    $export($this->get($discussion)->assertOk()->assertSeeText($this->update->body), 'discussion');
    $selected->assertSee('See updates')->assertSee('href="'.$feed.'"', false);
    $marketOnly->assertSeeText($this->update->body)->assertDontSee('data-first-follow')->assertDontSeeText($this->note->body);
    $stream->assertSeeInOrder([$this->note->body, $this->update->body])->assertSee($discussion.'#comments');
    $this->getJson($feed)->assertJsonPath('page', 1)->assertSee($this->update->body);
    $this->post($follow, ['following' => 0])->assertRedirect($guide);
    $export($this->get($feed)->assertSeeText($this->note->body)->assertDontSeeText($this->update->body), 'unfollowed');
    $this->post($follow, ['following' => 1])->assertRedirect($guide);
    $this->flushSession();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($feed)->assertDontSeeText($this->update->body);
    $this->withSession(['marketplace_identity' => $this->customer->id])->get($feed)->assertSeeText($this->update->body);
    Http::assertNothingSent();
});

it('includes other public dates of a followed venue and leaves hidden or superseded dates out', function () {
    $venue = array_key_first(config('marketplace_venues'));
    $feed = route('marketplace.public.stories', ['feed' => 'following']);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $this->post(route('marketplace.public.markets.follow', $venue), ['following' => 1])->assertRedirect();

    foreach (['recap', 'next-date', 'superseded', 'unrelated', 'cancelled', 'scheduled', 'unapproved-post', 'other-author'] as $index => $slug) {
        $date = $this->market->replicate()->fill([
            'slug' => $slug, 'status' => $slug === 'cancelled' ? 'cancelled' : 'published',
            'superseded_by_market_id' => $slug === 'superseded' ? $this->market->id : null,
            'ends_at' => $slug === 'recap' ? now()->subDay() : now()->addWeek(),
        ]);
        $date->save();
        MarketSource::create(['market_id' => $date->id, 'source_key' => 'test:'.$slug, 'source_url' => 'https://example.test/market',
            'verified_on' => now(), 'content_hash' => str_repeat('a', 64), 'venue_slug' => $slug === 'unrelated' ? 'other-venue' : $venue]);
        $this->update->replicate()->fill([
            'request_key' => Str::uuid(), 'market_id' => $date->id, 'body' => 'Story for '.$slug,
            'identity_id' => $slug === 'other-author' ? $this->customer->id : $this->owner->id,
            'published_at' => $slug === 'scheduled' ? now()->addDay() : now()->subMinutes(10 - $index),
            'status' => $slug === 'unapproved-post' ? 'pending' : 'published',
        ])->save();
    }
    $page = $this->get($feed)->assertOk()->assertSeeInOrder(['Story for other-author', 'Story for next-date', 'Story for recap'])
        ->assertDontSeeText($this->update->body);
    foreach (['superseded', 'unrelated', 'cancelled', 'scheduled', 'unapproved-post'] as $hidden) {
        $page->assertDontSeeText('Story for '.$hidden);
    }
    expect($page->viewData('posts')->count())->toBe(3)->and($page->viewData('nextPage'))->toBeNull();
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->customer->id, 'high_blocked' => true]);
    $this->get($feed)->assertOk()->assertSeeText('Story for other-author')->assertDontSeeText('Story for recap');
    Http::assertNothingSent();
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

it('keeps untracked referrals off Fresh and preserves the exact saved referral on search', function () {
    $item = config('marketplace_editorial_shop.products.0');
    $this->maker->update(['slug' => $item['maker_slug']]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $this->get($this->base)->assertOk()->assertDontSee('Christmas Garland')->assertDontSee('Gingersnap');
    $home = $this->get($this->base.'/?find=Example%20Clay')->assertOk()
        ->assertSeeInOrder(['Christmas Garland', 'Gingersnap', 'Room Spray'])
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

    config(['marketplace.basket_design_preview' => true]);
    app(\App\Services\Marketplace\MakerFollows::class)->follow($this->customer, $this->maker);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $following = $this->get($this->base.'/stories?feed=following')->assertOk()->assertSee('data-feed-next');
    $next = $following->viewData('nextPage');
    expect($next)->toContain('feed=following');
    $more = $this->getJson($next)->assertOk()->assertJsonPath('scope', $following->viewData('feedScope'))
        ->assertJsonPath('page', 2);
    expect($more->json('html'))->toContain('data-community-like')->not->toContain($this->update->body);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/community-following.html', $following->getContent());
        file_put_contents($dir.'/community-next.json', $more->getContent());
    }
});

it('continues Following from the last ordered post when newer stories arrive or are removed', function () {
    config(['marketplace.basket_design_preview' => true]);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    app(\App\Services\Marketplace\MakerFollows::class)->follow($this->customer, $this->maker);
    $ranked = collect(range(1, 18))->mapWithKeys(function ($rank) {
        $story = $this->note->replicate()->fill([
            'published_at' => now()->subSeconds(30)->startOfSecond(),
            'request_key' => Str::uuid(), 'body' => 'Timeline story '.$rank.'.',
        ]);
        $story->save();

        return [$rank => $story];
    });
    $capture = function ($response, string $name, string $format = 'html') {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/start-timeline-'.$name.'.'.$format, $response->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $url = $this->base.'/stories?feed=following';
    $first = $this->get($url)->assertOk()->assertSeeInOrder(['Timeline story 18.', 'Timeline story 11.'])->assertDontSeeText('Timeline story 10.');
    $capture($first, 'first');
    $next = $first->viewData('nextPage');
    expect($next)->toContain('posts=2&after=');

    $this->note->replicate()->fill(['published_at' => now(), 'request_key' => Str::uuid(), 'body' => 'A new post arrived.'])->save();
    CommunityEntry::whereKey([$ranked[17]->id, $ranked[16]->id])->update(['status' => 'withdrawn']);

    $capture($this->get($url.'&posts=2')->assertOk()->assertSeeText('Timeline story 9.')->assertDontSeeText('Timeline story 10.'), 'offset');
    $more = $this->getJson($next)->assertOk()->assertJsonPath('page', 2)->assertJsonPath('scope', $first->viewData('feedScope'));
    expect($more->json('html'))->toContain('Timeline story 10.', 'Timeline story 3.')->not->toContain('Timeline story 11.', 'A new post arrived.');
    $capture($more, 'next', 'json');
    $stable = $this->get($next)->assertOk()->assertSeeInOrder(['Timeline story 10.', 'Timeline story 3.']);
    expect($stable->viewData('posts')->pluck('record.id')->all())->toBe($ranked->only(range(3, 10))->reverse()->pluck('id')->all());
    $capture($stable, 'stable');
    $threadUrl = $this->base.'/community/posts/'.$ranked[10]->id;
    foreach (range(1, 21) as $number) {
        $this->note->replicate()->fill(['parent_id' => $ranked[10]->id, 'request_key' => Str::uuid(),
            'body' => 'Collected the glaze sample '.$number.'.', 'published_at' => now()])->save();
    }
    $before = $this->get($threadUrl)->assertOk();
    $capture($before, 'discussion-before');
    $position = explode('?', explode('#', $next)[0], 2)[1];
    $return = explode('#', $next)[0].'#community-'.$ranked[10]->id;
    expect($more->json('html'))->toContain(e($threadUrl.'?'.$position.'#comments'));
    $discussion = $this->get($threadUrl.'?'.$position)->assertOk()
        ->assertSee('href="'.e($return).'"', false)->assertSeeText('Back to Following')->assertSee('page=2', false);
    $this->get($threadUrl.'?'.$position.'&page=2')->assertOk()
        ->assertSeeText('Collected the glaze sample 21.')->assertSee('href="'.e($return).'"', false);
    $capture($discussion, 'discussion');
    $this->get($threadUrl.'?feed=following&posts=2&after=e30&next=https://example.test')->assertOk()
        ->assertSee('href="'.e($url.'#community-'.$ranked[10]->id).'"', false)->assertDontSee('https://example.test', false);
    $this->get($stable->viewData('previousPage'))->assertOk()->assertDontSeeText('Timeline story 10.');
    $this->get($url)->assertOk()->assertSeeText('A new post arrived.');
    $this->get($url.'&after=e30')->assertNotFound();
    $other = Identity::create(['email' => 'unfollowed@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($next)->assertOk()->assertSeeText('Back to latest posts')
        ->assertDontSeeText('Timeline story 10.');
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $ranked[10]->update(['status' => 'withdrawn']);
    $unavailable = $this->get($threadUrl.'?'.$position)->assertNotFound()
        ->assertSeeText('This discussion is unavailable')
        ->assertSee('href="'.e(explode('#', $next)[0].'#feed').'"', false)->assertDontSeeText('Timeline story 10.');
    $capture($unavailable, 'unavailable');
    $this->get($this->base.'/community/entries/'.$ranked[10]->id)->assertNotFound()
        ->assertSeeText('Back to Community')->assertDontSeeText('Timeline story 10.');
    $this->getJson($this->base.'/community/entries/'.$ranked[10]->id)->assertNotFound()->assertDontSeeText('Back to Community');
    $this->get($next)->assertOk()->assertSeeText('Timeline story 9.')->assertDontSeeText('Timeline story 10.');
    $capture($this->get($next)->assertOk(), 'without-post');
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

it('gives newly approved shops a turn and rotates fresh products ahead of older stock', function () {
    $this->freezeTime();
    $shop = $this->maker;
    $shop->update(['approved_at' => now()->subDays(50)]);
    $new = Maker::create(['slug' => 'new-shop', 'name' => 'New shop', 'city' => 'Easley', 'story' => 'Made here',
        'status' => 'approved', 'approved_at' => now()->subDay()]);
    $base = ['maker_id' => $shop->id, 'category' => 'Ceramics', 'description' => 'Clay', 'price_cents' => 1800,
        'stock_quantity' => 2, 'images' => ['/images/marketplace/studio.jpg'], 'shipping' => true, 'status' => 'approved', 'revision' => 1];
    Listing::create(['slug' => 'recent', 'title' => 'Recent', 'created_at' => now()->subDays(30)] + $base);
    Listing::create(['slug' => 'older', 'title' => 'Older', 'created_at' => now()->subDays(31)] + $base);
    Listing::create(['slug' => 'new-shop-stock', 'title' => 'New shop stock', 'maker_id' => $new->id, 'created_at' => now()->subDays(40)] + $base);
    Listing::create(['slug' => 'sold', 'title' => 'Sold', 'stock_quantity' => 0] + $base);
    Listing::create(['slug' => 'no-photo', 'title' => 'No photo', 'images' => []] + $base);
    Listing::create(['slug' => 'not-public', 'title' => 'Not public', 'status' => 'draft'] + $base);
    $shelf = fn () => $this->get($this->base)->assertOk()->viewData('products')->pluck('item.slug')->all();
    expect($shelf())->toBe(['new-shop-stock', 'recent', 'older']);
    $new->update(['approved_at' => now()->subDays(31)]);
    expect($shelf())->toBe(['recent', 'new-shop-stock', 'older']);
});

it('retires the launch position at twelve shops and keeps every first turn distinct', function () {
    $featured = config('marketplace_editorial_shop.featured_maker');
    foreach (range(1, 12) as $i) {
        $shop = Maker::create(['slug' => $i === 1 ? $featured : 'potter-'.$i, 'name' => 'Potter '.$i, 'city' => 'Easley',
            'status' => 'approved', 'story' => 'Local', 'approved_at' => now()->subDays(60)]);
        Listing::create(['maker_id' => $shop->id, 'slug' => 'mug-'.$i, 'title' => 'Mug '.$i, 'category' => 'Ceramics',
            'description' => 'Clay', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1800,
            'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    $this->withSession(['marketplace_home_turn' => 0]);
    $positions = [];
    foreach (range(1, 12) as $turn) {
        $makers = $this->get($this->base)->assertOk()->viewData('products')->pluck('maker');
        expect($makers->unique())->toHaveCount(12);
        $positions[] = $makers->search($featured);
    }
    expect(array_unique($positions))->toHaveCount(12);
});

it('rotates one featured maker across the row, remembers saves, and ranks followed makers first', function () {
    $featured = config('marketplace_editorial_shop.featured_maker');
    $forest = Maker::create(['slug' => $featured, 'name' => 'Modern Forestry', 'city' => 'Easley', 'story' => 'Candles', 'status' => 'approved']);
    $newListing = function (Maker $maker, string $slug) {
        return Listing::create(['maker_id' => $maker->id, 'slug' => $slug, 'title' => 'Local '.$slug, 'category' => 'Ceramics',
            'description' => 'Clay', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1800, 'stock_quantity' => 2,
            'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    };
    $newListing($forest, 'featured-native');
    $newListing($this->maker, 'shopper-favorite');
    foreach (range(1, 4) as $number) {
        $another = Maker::create(['slug' => 'shop-'.$number, 'name' => 'Maker '.$number, 'city' => 'Easley', 'story' => 'Local', 'status' => 'approved']);
        $newListing($another, 'item-'.$number);
    }
    foreach (range(1, 14) as $number) {
        $newListing($another, 'bulk-'.$number);
    }
    $positions = [];
    foreach (range(0, 5) as $turn) {
        $home = $this->withSession(['marketplace_home_turn' => $turn])->get($this->base)->assertOk();
        $makers = $home->viewData('products')->pluck('maker');
        expect($makers->filter(fn ($slug) => $slug === $featured))->toHaveCount(1)
            ->and($makers->take(6)->unique())->toHaveCount(6);
        $positions[] = $makers->search($featured);
    }
    expect(array_unique($positions))->toHaveCount(6);
    app(\App\Services\Marketplace\MakerFollows::class)->follow($this->customer, $this->maker);
    $home = $this->withSession(['marketplace_identity' => $this->customer->id, 'marketplace_home_turn' => 1])
        ->get($this->base)->assertOk();
    $home->assertSee('name="home_turn" value="2"', false);
    $cards = $home->viewData('products');
    expect($cards->first()['maker'])->toBe($this->maker->slug);
    expect($cards)->toHaveCount(12)
        ->and($cards->pluck('item.id')->unique())->toHaveCount(12);
    $this->post($this->base.'/products/shopper-favorite/preferences/saved', ['from' => 'home', 'selected' => 1, 'home_turn' => '2'])->assertRedirect();
    expect($this->get($this->base)->assertOk()->viewData('products')->pluck('maker')->all())->toBe($cards->pluck('maker')->all());
    $forest->update(['status' => 'pending']);
    $this->get($this->base)->assertOk()->assertDontSee('featured-native')->assertDontSee('Christmas Garland');
});

it('keeps the featured maker moving when it is the sole follow or the first six spots have other follows', function () {
    $featured = config('marketplace_editorial_shop.featured_maker');
    $this->maker->update(['slug' => $featured]);
    Listing::create(['maker_id' => $this->maker->id, 'slug' => 'beeswax', 'title' => 'Beeswax', 'category' => 'Candles',
        'description' => 'Local', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1500,
        'stock_quantity' => 1, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    $follows = app(\App\Services\Marketplace\MakerFollows::class);
    $follows->follow($this->customer, $this->maker);
    foreach (range(1, 7) as $n) {
        $maker = Maker::create(['slug' => 'local-'.$n, 'name' => 'Local '.$n, 'city' => 'Greenville', 'story' => 'Local', 'status' => 'approved']);
        $follows->follow($this->owner, $maker);
        Listing::create(['maker_id' => $maker->id, 'slug' => 'clay-'.$n, 'title' => 'Cup '.$n, 'category' => 'Ceramics',
            'description' => 'Clay', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1800, 'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    foreach ([[$this->customer, [1, 0]], [$this->owner, [5, 4]]] as [$identity, $expected]) {
        $this->withSession(['marketplace_identity' => $identity->id, 'marketplace_home_turn' => 0]);
        foreach ($expected as $position) {
            $makers = $this->get($this->base)->assertOk()->viewData('products')->pluck('maker');
            expect($makers->search($featured))->toBe($position)
                ->and($makers->unique())->toHaveCount(8);
        }
    }
});

it('restores the listing from the original tab when saving a rotating product', function () {
    foreach (range(1, 13) as $n) {
        Listing::create(['maker_id' => $this->maker->id, 'slug' => 'clay-'.$n, 'title' => 'Cup '.$n, 'category' => 'Ceramics',
            'description' => 'Clay', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 1800, 'stock_quantity' => 2, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    }
    $this->maker->update(['slug' => config('marketplace_editorial_shop.featured_maker')]);
    $page = $this->withSession(['marketplace_identity' => $this->customer->id, 'marketplace_home_turn' => 0])
        ->get($this->base)->assertOk()->assertSee('name="home_turn" value="1"', false);
    $listing = $page->viewData('products')->first()['item'];
    $this->get($this->base)->assertOk()->assertDontSee('id="home-listing-'.$listing->id.'"', false);
    $this->post($this->base.'/products/'.$listing->slug.'/preferences/saved', ['selected' => 1, 'from' => 'home', 'home_turn' => '1'])
        ->assertRedirect(route('marketplace.public.home').'#home-listing-'.$listing->id);
    $this->get($this->base)->assertOk()->assertSee('id="home-listing-'.$listing->id.'"', false)
        ->assertSee('aria-pressed="true" aria-label="Save '.$listing->title.'"', false);
    $this->post($this->base.'/products/'.$listing->slug.'/preferences/saved', ['selected' => 0, 'from' => 'home', 'home_turn' => '-1'])
        ->assertSessionHasErrors('home_turn');
});

it('gives an approved home ad the first slot before follows without repeating its maker', function () {
    $featured = Maker::create(['slug' => config('marketplace_editorial_shop.featured_maker'), 'name' => 'Modern Forestry', 'city' => 'Easley', 'story' => 'Candles', 'status' => 'approved']);
    $seller = Identity::create(['email' => 'sponsor@example.test', 'active' => true]);
    $featured->memberships()->create(['identity_id' => $seller->id, 'role' => 'owner', 'active' => true]);
    $product = Listing::create(['maker_id' => $featured->id, 'slug' => 'candle', 'title' => 'Hearth candle', 'category' => 'Candles',
        'description' => 'Warm', 'images' => ['/images/marketplace/studio.jpg'], 'price_cents' => 2000, 'stock_quantity' => 3, 'shipping' => true, 'status' => 'approved', 'revision' => 1]);
    foreach ([$this->maker, Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Local', 'status' => 'approved'])] as $maker) {
        $product->replicate()->fill(['slug' => 'candle-'.$maker->id, 'maker_id' => $maker->id])->save();
    }
    app(\App\Services\Marketplace\MakerFollows::class)->follow($this->customer, $this->maker);
    $id = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $featured->id, 'placement' => 'home', 'title' => 'Sample', 'brief' => 'Sample',
        'budget_cents' => 0, 'desired_start' => today(), 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $ad = \App\Models\Marketplace\LocalAd::create(['request_id' => $id, 'maker_id' => $featured->id, 'listing_id' => $product->id, 'photo_url' => $product->images[0],
        'headline' => 'Winter candle feature', 'copy' => 'At the market.', 'reviewer_id' => $this->market->created_by, 'approved_by' => $seller->id, 'approved_at' => now(), 'revision' => Str::uuid(),
        'status' => 'approved', 'starts_on' => today()->subDay()->toDateString(), 'ends_on' => today()->addDay()->toDateString()]);
    $home = $this->withHeader('User-Agent', 'Mozilla/5.0 LocalTest')->withSession(['marketplace_identity' => $this->customer->id])
        ->get($this->base)->assertOk()->assertSeeText('Local Ad')->assertSeeText('Winter candle feature');
    expect($home->viewData('products')->pluck('maker')->all())->toBe([$featured->slug, $this->maker->slug, 'other']);
    $this->get($this->base.'/?find=candle')->assertOk()->assertDontSee('data-local-ad-link')->assertSeeText('Hearth candle');
    $ad->update(['status' => 'withdrawn']);
    $this->get($this->base)->assertOk()->assertDontSeeText('Winter candle feature');
});

it('keeps discovery and chronological follows in the Community tab in the private design', function (): void {
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    app(\App\Services\Marketplace\MakerFollows::class)->follow($this->customer, $this->maker);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    foreach (['before' => false, 'after' => true] as $state => $preview) {
        config(['marketplace.basket_design_preview' => $preview]);
        $feed = $this->get($this->base.'/stories')->assertOk()->assertSeeText($this->note->body)
            ->assertSeeText($this->update->body)->assertSee('data-community-like');
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/community-'.$state.'.html', $feed->getContent());
        }
    }
    $feed->assertSeeText('Community')->assertSeeText('Friends & circles')->assertDontSeeText('Only good news.');
    $this->get($this->base.'/stories?feed=following')->assertOk()->assertSeeText($this->note->body)
        ->assertDontSeeText($this->update->body);
});

it('rotates one new nearby maker daily without displacing search or revealing private profile data', function () {
    config(['marketplace.basket_design_preview' => true]);
    $feed = app(\App\Services\Marketplace\MarketplaceFeed::class);
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $url = $this->base.'/stories?feed=following';
    $this->get($url)->assertDontSee('New nearby');
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->customer->id, 'town' => 'GREENVILLE', 'bio' => 'Private note']);
    foreach (range(1, 5) as $n) {
        Maker::create(['name' => "Studio $n", 'slug' => "studio-$n", 'city' => 'Greenville', 'story' => 'Woodwork',
            'status' => 'approved', 'approved_at' => now()->subDay()]);
    }
    $days = [];
    foreach (range(1, 6) as $day) {
        $items = $feed->firstFollows($this->customer, '');
        expect($items->pluck('id')->unique())->toHaveCount(4)
            ->and($items->where('new_nearby', true))->toHaveCount(1)
            ->and($items->first()->new_nearby)->toBeTrue()
            ->and($feed->firstFollows($this->customer, '')->first()->id)->toBe($items->first()->id);
        $days[] = $items->first()->id;
        $this->travel(1)->day();
    }
    expect(array_unique($days))->toHaveCount(6);
    $this->get($url)->assertSee('New nearby')->assertDontSee('Private note')->assertDontSee('GREENVILLE');
    $this->get($url.'&near=Studio')->assertDontSee('New nearby');
    Maker::where('id', '<>', $this->maker->id)->update(['status' => 'pending']);
    $this->maker->update(['created_at' => now()->subDays(60)]);
    $this->get($url)->assertDontSee('New nearby');
});

it('saves a private town from Following and refreshes suggestions without changing other profile fields', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $url = $this->base.'/stories?feed=following&find=1';
    $save = $this->base.'/account/profile/town';
    $local = Maker::create(['name' => 'New Easley Studio', 'slug' => 'new-easley', 'city' => 'Easley', 'story' => 'Handmade textiles.',
        'image_url' => '/images/marketplace/categories/handwoven.jpg', 'status' => 'approved', 'approved_at' => now()->subDay()]);

    $this->get($url)->assertOk()->assertDontSee('Choose town');
    $this->post($save, ['town' => 'EASLEY'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $this->get($url)->assertOk()->assertSee('Choose town')->assertDontSee('New nearby');

    $this->post($save, ['town' => 'EASLEY'])->assertRedirect($url.'#feed')->assertSessionHas('status', 'Town saved.');
    $first = $this->get($url)->assertOk()->assertSeeInOrder([$local->name, 'New nearby'])->assertDontSee('EASLEY');
    expect($first->viewData('makers')->first()->id)->toBe($local->id);

    DB::table('marketplace_customer_profiles')->where('identity_id', $this->customer->id)->update([
        'bio' => 'Private profile note', 'interests' => json_encode(['handwoven']),
    ]);
    $this->from($url)->post($save, ['town' => str_repeat('a', 101)])->assertRedirect($url)->assertSessionHasErrorsIn('nearby', ['town']);
    $this->get($url)->assertSee('aria-invalid="true" aria-describedby="following-town-error"', false);
    $this->post($save, ['town' => 'Greenville'])->assertRedirect($url.'#feed');
    $this->assertDatabaseHas('marketplace_customer_profiles', ['identity_id' => $this->customer->id, 'town' => 'Greenville', 'bio' => 'Private profile note', 'interests' => json_encode(['handwoven'])]);
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->get($url)->assertOk()->assertSeeInOrder([$this->maker->name, 'New nearby'])->assertDontSee('Private profile note');
});

it('applies a block after following across posts, pagination, suggestions and the maker rail', function (string $side) {
    $this->withSession(['marketplace_identity' => $this->customer->id]);
    $url = $this->base.'/stories?feed=following';
    $follow = $this->base.'/makers/example-clay/follow';
    $this->postJson($follow, ['following' => 1])->assertOk();
    $this->get($url)->assertSeeText($this->note->body);
    $other = Maker::create(['name' => 'Thread House', 'slug' => 'thread', 'story' => 'Linen', 'city' => 'Easley', 'status' => 'approved']);
    $this->postJson($this->base.'/makers/thread/follow', ['following' => 1])->assertOk();
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->customer->id, $side.'_blocked' => true]);
    foreach ([$url, $this->base.'/stories'] as $page) {
        $stream = $this->get($page)->assertOk()->assertSee($other->name)->assertDontSee($this->maker->name)
            ->assertDontSeeText($this->note->body)->assertDontSeeText($this->update->body);
        expect($stream->viewData('posts')->count())->toBe(1)->and($stream->viewData('nextPage'))->toBeNull();
        $this->getJson($page)->assertOk()->assertDontSee($this->maker->name)->assertDontSee($this->note->body);
    }
    $this->get($url.'&find=1&near=Example')->assertDontSee($this->maker->name);
    $this->postJson($follow, ['following' => 0])->assertOk();
    $this->postJson($follow, ['following' => 1])->assertNotFound();
    $this->assertDatabaseCount('marketplace_maker_follows', 1);
    $this->flushSession();
    $this->get($this->base.'/stories')->assertSeeText($this->note->body);
})->with(['low', 'high']);
