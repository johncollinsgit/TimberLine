<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\VideoCatalogSource;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('marketplace_video');
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test']);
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
    $this->host = 'https://marketsandmakers.test/watch';
    $this->maker = Maker::create(['name' => 'White Stone', 'slug' => 'white-stone', 'status' => 'approved', 'city' => 'Clay', 'story' => 'Stoneware']);
    $this->other = Maker::create(['name' => 'Paper Goods', 'slug' => 'paper-goods', 'status' => 'approved', 'city' => 'Clay', 'story' => 'Paper']);
});

function watchFixtureFilm(Maker $maker, string $title, array $changes = []): MakerVideo
{
    $path = 'renders/'.hash('sha256', $title).'.mp4';
    Storage::disk('marketplace_video')->put($path, 'local fixture');

    return MakerVideo::create(['maker_id' => $maker->id, 'title' => $title, 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => $path, 'duration' => 90,
        'status' => 'approved', 'publish_at' => now()->subDay(), 'revision' => 4, ...$changes]);
}

it('offers only playable clips from the same maker when a film has no recommendations', function () {
    $film = watchFixtureFilm($this->maker, 'A day with clay', ['format' => 'long']);
    $clip = watchFixtureFilm($this->maker, 'Hand shaped handle');
    watchFixtureFilm($this->maker, 'Not published yet', ['publish_at' => now()->addDay()]);
    watchFixtureFilm($this->maker, 'Missing source', ['render_path' => 'gone.mp4']);
    watchFixtureFilm($this->maker, 'Private work', ['status' => 'draft']);
    watchFixtureFilm($this->other, 'Different shop');

    $page = $this->get($this->host.'/'.$film->id)->assertOk()
        ->assertSee('Clips by White Stone')->assertSeeText($clip->title)->assertDontSeeText('Different shop')
        ->assertDontSeeText('Not published yet')->assertDontSeeText('Missing source')->assertDontSeeText('Private work');
    expect($page->viewData('makerClips')->pluck('id')->all())->toBe([$clip->id])
        ->and($page->viewData('next'))->toBeEmpty();

    $second = watchFixtureFilm($this->maker, 'Glazing the cup', ['format' => 'long']);
    $this->get($this->host.'/'.$film->id)->assertOk()->assertSeeText($second->title)->assertDontSee('Clips by White Stone');
});

it('checks every queued ID against publication, maker and file availability without counting plays or exposing private paths', function () {
    $first = watchFixtureFilm($this->maker, 'Clay in motion');
    $second = watchFixtureFilm($this->maker, 'Handles');
    $secret = watchFixtureFilm($this->maker, 'Private studio', ['status' => 'draft']);
    $future = watchFixtureFilm($this->maker, 'Next week', ['publish_at' => now()->addDay()]);
    $broken = watchFixtureFilm($this->maker, 'Missing', ['render_path' => 'missing.mp4']);
    $this->get($this->host)->assertOk()->assertDontSeeText('Missing')->assertSeeText('Handles');
    $this->get($this->host.'/'.$broken->id)->assertOk()->assertSeeText('This video is temporarily unavailable.')
        ->assertDontSee('/watch/'.$broken->id.'/film')->assertSeeText('Handles');
    $this->post($this->host.'/'.$broken->id.'/play')->assertNotFound();
    $hidden = watchFixtureFilm($this->other, 'Suspended');
    $this->other->update(['status' => 'suspended']);
    $ids = [$second->id, $hidden->id, $first->id, $secret->id, $future->id, $broken->id, 1000];
    $this->postJson($this->host.'/library', compact('ids'))->assertOk()->assertJsonCount(2, 'videos')
        ->assertJsonCount(5, 'unavailable')
        ->assertJsonPath('videos.0.title', 'Handles')->assertJsonPath('videos.1.revision', 4)
        ->assertDontSee('source_path')->assertDontSee('private/raw.mp4')->assertDontSee('render_path')->assertDontSee('Private studio');
    $this->postJson($this->host.'/library', ['ids' => range(1, 49)])->assertUnprocessable();
    $this->postJson($this->host.'/library', ['ids' => [1, 1]])->assertUnprocessable();
    $this->postJson($this->host.'/library', ['ids' => ['bad']])->assertUnprocessable();
    $first->update(['status' => 'withdrawn']);
    $this->postJson($this->host.'/library', compact('ids'))->assertJsonCount(1, 'videos');
    expect((int) MakerVideo::sum('views'))->toBe(0);
    Http::assertNothingSent();
});

it('offers relevant full-length recommendations and separate browser storage scopes without autoplay', function () {
    $primary = watchFixtureFilm($this->maker, 'Clay in motion', ['format' => 'long']);
    watchFixtureFilm($this->maker, 'From this studio', ['format' => 'long', 'theme' => 'maker-showcases']);
    watchFixtureFilm($this->other, 'Same subject', ['format' => 'long']);
    watchFixtureFilm($this->other, 'Another subject', ['format' => 'long', 'theme' => 'starting-a-business']);
    watchFixtureFilm($this->maker, 'Not published', ['format' => 'long', 'status' => 'withdrawn']);
    watchFixtureFilm($this->maker, 'No media', ['format' => 'long', 'render_path' => 'absent.mp4']);
    watchFixtureFilm($this->maker, 'Separate short feed');
    $this->get($this->host)->assertOk()->assertSee('Watch later')->assertSee('Remember my place')->assertSee('data-scope="guest"', false);
    $this->get($this->host.'/'.$primary->id)->assertOk()->assertSeeInOrder(['What to watch next', 'From this studio', 'Same subject', 'Another subject'])
        ->assertDontSee('Separate short feed')->assertDontSee('Not published')->assertDontSee('No media')->assertDontSee('autoplay')->assertDontSee('private/raw');
    $viewer = Identity::create(['email' => 'private-watch@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($this->host)->assertOk()->assertDontSee('data-scope="guest"', false)->assertDontSee('private-watch@example.test');
    expect($primary->refresh()->views)->toBe(0);
});

it('applies a personal block to video discovery and the watch queue before paginating', function (string $side) {
    config(['marketplace.basket_design_preview' => true]);
    $viewer = Identity::create(['email' => 'watcher@example.test', 'active' => true]);
    $host = Identity::create(['email' => 'paper-studio@example.test', 'active' => true]);
    $otherMember = Identity::create(['email' => 'watch-neighbor@example.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $viewer->id, 'public_name' => 'Watch Neighbor', 'discoverable' => $side === 'maker'],
        ['identity_id' => $host->id, 'public_name' => 'Paper Studio', 'discoverable' => true],
    ]);
    \App\Models\Marketplace\Membership::create(['maker_id' => $this->other->id, 'identity_id' => $host->id, 'role' => 'owner', 'active' => true]);
    $market = Market::create(['name' => 'Workshop Saturday', 'slug' => 'workshop-saturday', 'status' => 'published',
        'address' => 'Easley, SC', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addDays(8), 'created_by' => \App\Models\User::factory()->create()->id]);
    $studio = ['format' => 'long', 'studio_options' => ['market_id' => $market->id]];
    $visible = watchFixtureFilm($this->maker, 'Clay at the wheel', $studio);
    $blocked = watchFixtureFilm($this->other, 'Paper flower workshop', $studio);
    $ids = [$blocked->id, $visible->id];
    foreach (range(1, 7) as $index) {
        watchFixtureFilm($this->maker, 'Clay Short '.$index);
        watchFixtureFilm($this->other, 'Paper Short '.$index);
    }

    $export = $side === 'viewer' && getenv('WATCH_BLOCK_FIXTURES');
    $directory = storage_path('framework/testing/basket-review');
    if ($export) {
        $this->withVite();
        File::ensureDirectoryExists($directory);
    }
    $this->withSession(['marketplace_identity' => $viewer->id]);
    $before = $this->get($this->host)->assertOk()->assertSeeText($blocked->title)->assertSeeText($visible->title);
    $beforeLibrary = $this->postJson($this->host.'/library', compact('ids'))->assertJsonCount(2, 'videos');
    [$blocker, $target] = $side === 'viewer' ? [$viewer, $host] : [$host, $viewer];
    $friend = route('marketplace.public.social.friend', ['person', $target->id]);
    $this->withSession(['marketplace_identity' => $blocker->id])
        ->post($friend, ['actor' => 'person:'.$blocker->id, 'action' => 'block'])->assertRedirect();

    session()->forget('status');
    $this->withSession(['marketplace_identity' => $viewer->id]);
    $after = $this->get($this->host)->assertOk()->assertSeeText($visible->title)->assertDontSeeText($blocked->title)
        ->assertDontSeeText('Paper Short 7')->assertSee('Manage blocks')
        ->assertSee(route('marketplace.public.social.hub').'#connections', false);
    $afterLibrary = $this->postJson($this->host.'/library', compact('ids'))->assertJsonCount(1, 'videos')
        ->assertJsonPath('videos.0.id', $visible->id)->assertJsonPath('unavailable', [])->assertDontSee($blocked->title);
    $shorts = $this->get($this->host.'/clips')->assertOk()->assertSeeText('Clay Short 7')
        ->assertDontSeeText('Paper Short')->assertDontSeeText('Clay Short 1');
    expect($shorts->viewData('videos'))->toHaveCount(6);
    $this->get($shorts->viewData('videos')->nextPageUrl())->assertOk()->assertSeeText('Clay Short 1')->assertDontSeeText('Paper Short');
    $this->get($this->host.'/'.$visible->id)->assertOk()->assertDontSeeText($blocked->title);
    $this->get($this->host.'/'.$blocked->id)->assertOk()->assertSeeText($blocked->title);
    $this->get(route('marketplace.public.home'))->assertOk()->assertDontSeeText($blocked->title)->assertDontSeeText('Paper Short');
    $this->get(route('marketplace.public.maker', $this->other->slug))->assertOk()->assertDontSeeText($blocked->title);
    $this->get(route('marketplace.public.markets.media', $market->slug))->assertOk()
        ->assertSeeText($visible->title)->assertDontSeeText($blocked->title);
    // Keep a shared film available without using it to recommend a blocked shop.
    $visible->update(['status' => 'draft']);
    $blocked->update(['studio_options' => []]);
    $this->get($this->host.'/'.$blocked->id)->assertOk()->assertSeeText($blocked->title)
        ->assertDontSee('watch-maker-clips')->assertDontSee('Paper Short');
    $visible->update(['status' => 'approved']);
    $blocked->update(['studio_options' => $studio['studio_options']]);
    $manage = $this->get(route('marketplace.public.social.hub'))->assertOk();
    if ($export) {
        foreach (compact('before', 'after', 'beforeLibrary', 'afterLibrary', 'manage') as $name => $fixture) {
            File::put($directory.'/watch-block-'.$name, $fixture->getContent());
        }
    }
    $this->withSession(['marketplace_identity' => $otherMember->id])->get($this->host)->assertOk()->assertSeeText($blocked->title);
    $this->flushSession();
    $this->get($this->host)->assertOk()->assertSeeText($blocked->title)->assertDontSee('Manage blocks');
    $this->withSession(['marketplace_identity' => $blocker->id])
        ->post($friend, ['actor' => 'person:'.$blocker->id, 'action' => 'unblock'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $viewer->id])->get($this->host)->assertOk()->assertSeeText($blocked->title);
    Http::assertNothingSent();
})->with(['viewer', 'maker']);

it('opens the same muted viewer with optional captions from the Clips page, Watch and a shared film', function () {
    $captions = "WEBVTT\n\n00:00.000 --> 00:01.500\nThe clay.";
    $first = watchFixtureFilm($this->maker, 'Close up', compact('captions'));
    watchFixtureFilm($this->other, 'At the wheel', compact('captions'));
    $this->get($this->host)->assertOk()->assertSee('cinema-frame')->assertDontSeeText('Watch in Clips')->assertDontSee('data-video-template');
    $shared = $this->host.'/'.$first->id;
    foreach ([$this->host.'/clips', $this->host.'?format=short', $shared] as $url) {
        $html = $this->get($url)->assertOk()->assertViewIs('marketplace.videos.clips')
            ->assertSee('data-clips')->assertDontSee('data-shorts-feed')->assertSee('data-clip-library')
            ->assertSee('data-watch-save')->assertSee('data-share-url="'.$shared.'"', false)
            ->assertSee('data-play-url="'.$shared.'/play"', false)->assertSee('data-video-like="'.$first->id.'"', false)
            ->assertSee('data-sheet="comment"', false)->assertSee('data-video-comment="'.$first->id.'"', false)
            ->assertSee('data-sheet="more"', false)->assertSee('data-captions-url="'.$shared.'/captions.vtt"', false)
            ->getContent();
        expect(preg_match_all('/<video\b[^>]*>/', $html, $players))->toBe(2);
        foreach ($players[0] as $player) {
            expect($player)->toMatch('/\smuted\b/')->toMatch('/\scontrols\b/')->toMatch('/\splaysinline\b/');
        }
        expect(preg_match_all('/<track\b[^>]*kind="captions"[^>]*>/', $html))->toBe(2);
        expect($html)->not->toMatch('/<track\b[^>]*\sdefault\b/');
    }
    expect((int) MakerVideo::sum('views'))->toBe(0);
});

it('keeps short searches in the results grid and long films in their own player', function () {
    $short = watchFixtureFilm($this->maker, 'Clay glaze');
    $long = watchFixtureFilm($this->maker, 'Clay workshop', ['format' => 'long']);
    watchFixtureFilm($this->maker, 'Other subject');
    $this->get($this->host.'?format=short&q=glaze')->assertOk()->assertViewIs('marketplace.videos.watch')
        ->assertSee('href="'.$this->host.'/'.$short->id.'"', false)->assertDontSee('data-clips')
        ->assertDontSee('Other subject')->assertDontSee($long->title);
    $this->get($this->host.'/'.$long->id)->assertOk()->assertViewIs('marketplace.videos.player')
        ->assertDontSee('data-clips')->assertSee('data-film-stage');
});

it('keeps shared shorts and legacy clip links first without repeating a selection on the next cursor', function () {
    $first = watchFixtureFilm($this->maker, 'Picked short');
    $others = [];
    for ($i = 1; $i <= 9; $i++) {
        $others[] = watchFixtureFilm($this->other, 'Other short '.$i)->id;
    }
    watchFixtureFilm($this->other, 'A private draft', ['status' => 'draft']);
    watchFixtureFilm($this->other, 'An unlisted short', ['status' => 'unlisted']);
    watchFixtureFilm($this->other, 'Premiere tomorrow', ['publish_at' => now()->addDay()]);
    watchFixtureFilm($this->maker, 'Separate feature', ['format' => 'long']);
    $this->get($this->host)->assertOk()->assertSee('cinema-frame')->assertDontSeeText('Watch in Clips');
    foreach (['/', '/clips?first=', '/clips?comments='] as $path) {
        $one = $this->get($this->host.$path.$first->id)->assertOk()->assertViewIs('marketplace.videos.clips')
            ->assertSee('Picked short')->assertDontSee('A private draft')->assertDontSee('An unlisted short')
            ->assertDontSee('Premiere tomorrow')->assertDontSee('Separate feature')->assertDontSee('private/raw.mp4');
        $next = $one->viewData('videos')->nextPageUrl();
        expect($next)->toContain('cursor=');
        $one->assertSee($next);
        $two = $this->get($next)->assertOk()->assertViewIs('marketplace.videos.clips')->assertDontSee('Picked short');
        preg_match_all('/data-clip-id="(\d+)"/', $one->getContent().$two->getContent(), $matches);
        expect(array_map('intval', $matches[1]))->toBe([$first->id, ...array_reverse($others)]);
        expect($two->viewData('videos')->nextPageUrl())->toBeNull();
    }
    expect((int) MakerVideo::sum('views'))->toBe(0);
});

it('skips an entire batch of missing renders while keeping the selected short and its discussion', function () {
    $first = watchFixtureFilm($this->maker, 'Picked short');
    $second = watchFixtureFilm($this->maker, 'Available short');
    foreach (range(1, 6) as $number) {
        watchFixtureFilm($this->maker, 'Missing render '.$number, ['render_path' => 'missing.mp4']);
    }
    $this->get($this->host.'?format=short')->assertOk()->assertDontSee('Missing render')
        ->assertSeeText('Available short')->assertSeeText('Picked short');
    $feed = $this->get($this->host.'/'.$first->id)->assertOk()->assertDontSee('Missing render')
        ->assertSee('id="video-comments-'.$first->id.'"', false)->assertSee('id="video-comments-'.$second->id.'"', false);
    expect($feed->viewData('videos')->pluck('id')->all())->toBe([$first->id, $second->id]);
});

it('retains maker, theme and playlist across the next batch of shorts', function () {
    $playlist = ['studio_options' => ['playlist' => 'Kiln notes']];
    foreach (range(1, 9) as $number) {
        watchFixtureFilm($this->maker, 'Porcelain '.$number, $playlist);
    }
    watchFixtureFilm($this->other, 'Unrelated maker', $playlist);
    watchFixtureFilm($this->maker, 'Unrelated topic', [...$playlist, 'theme' => 'starting-a-business']);
    watchFixtureFilm($this->maker, 'Unrelated playlist', ['studio_options' => ['playlist' => 'Glazing']]);
    $filters = 'maker=white-stone&theme=behind-the-scenes&playlist=Kiln%20notes';
    foreach (['?format=short&', '/clips?'] as $path) {
        $one = $this->get($this->host.$path.$filters)->assertOk()->assertDontSee('Unrelated maker')
            ->assertDontSee('Unrelated topic')->assertDontSee('Unrelated playlist');
        $films = $one->viewData('videos');
        expect($films)->toHaveCount(6);
        $next = $this->get($films->nextPageUrl())->assertOk()->assertDontSee('Unrelated maker')
            ->assertDontSee('Unrelated topic')->assertDontSee('Unrelated playlist');
        expect($next->viewData('videos'))->toHaveCount(3);
    }
    $this->get($this->host.'?format=short&maker=paper-goods&theme=starting-a-business')->assertOk()->assertDontSee('Porcelain');

    $first = $films->last();
    $grid = $this->get($this->host.'?'.$filters)->assertOk();
    $link = route('marketplace.public.watch.show', [$first->id, ...$grid->viewData('filters')]);
    $grid->assertSee('href="'.e($link).'"', false);
    $feed = $this->get($link)->assertOk()->assertDontSee('Unrelated maker')->assertDontSee('Unrelated topic')
        ->assertDontSee('Unrelated playlist')->assertSee('data-share-url="'.$this->host.'/'.$first->id.'"', false);
    expect($feed->viewData('videos')->first()->id)->toBe($first->id);
    $this->get($feed->viewData('videos')->nextPageUrl())->assertOk()->assertDontSee('Unrelated maker')
        ->assertDontSee('Unrelated topic')->assertDontSee('Unrelated playlist');
    $mismatch = $this->get($this->host.'/'.$first->id.'?maker=paper-goods&theme=starting-a-business')->assertOk();
    expect($mismatch->viewData('filters'))->toBe(['format' => 'short']);
});

it('checks uncached Shopify stock only when a shopper asks and keeps tags tied to the maker', function () {
    $source = VideoCatalogSource::create(['maker_id' => $this->maker->id, 'provider' => 'shopify', 'reference' => 'white-stone.myshopify.com',
        'selections' => [871 => ['label' => 'Studio cup', 'variant' => '8 oz']]]);
    $key = 'shopify:'.$source->id.':871';
    $one = watchFixtureFilm($this->maker, 'First firing', ['description' => "A look inside the kiln.\n0:06 Glaze details"]);
    $other = watchFixtureFilm($this->other, 'Papermaking');
    $tag = $one->tags()->create(['product_key' => $key, 'label' => 'Cup', 'start_seconds' => 6, 'end_seconds' => 10]);
    $wrong = $other->tags()->create(['product_key' => $key, 'label' => 'Not their cup']);
    foreach (['?format=short', '/clips', '/'.$one->id] as $path) {
        $this->get($this->host.$path)->assertOk()->assertSee('Check availability')->assertSee('Currently unavailable')
            ->assertSeeText('A look inside the kiln.')->assertSee('data-mm-chapter')->assertSee('data-mm-moment')
            ->assertSee('href="#watch-product-'.$tag->id.'"', false)->assertSee('id="watch-product-'.$tag->id.'"', false)
            ->assertSee(route('marketplace.public.watch.shop', [$one->id, $tag->id]))
            ->assertDontSee(route('marketplace.public.watch.shop', [$other->id, $wrong->id]))
            ->assertDontSee($source->reference);
    }
    Http::assertNothingSent();
    $source->delete();
    $this->post(route('marketplace.public.watch.shop', [$one->id, $tag->id]))
        ->assertRedirect($this->host.'/'.$one->id)->assertSessionHas('status', 'This product is currently unavailable.');
    expect((int) $tag->fresh()->clicks)->toBe(0);
});

it('shows only explicitly linked, published local markets alongside the correct video', function () {
    $fields = ['address' => 'Market Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2), 'created_by' => \App\Models\User::factory()->create()->id];
    Market::create([...$fields, 'slug' => 'river-fair', 'name' => 'River Fair', 'status' => 'published']);
    Market::create([...$fields, 'slug' => 'closed', 'name' => 'Hidden market', 'status' => 'draft']);
    Market::create([...$fields, 'slug' => 'not-featured', 'name' => 'Unrelated market', 'status' => 'published']);
    $description = "Come join us\nhttps://marketsandmakers.test/markets/river-fair?ref=watch\n/markets/river-fair\n/markets/closed\nhttps://example.org/markets/not-featured";
    $long = watchFixtureFilm($this->maker, 'Meet the potter', ['format' => 'long', 'description' => $description]);
    $short = watchFixtureFilm($this->maker, 'Throwing a mug', compact('description'));
    $plain = watchFixtureFilm($this->maker, 'A new kiln');
    $feature = $this->get($this->host.'/'.$long->id)->assertOk()->assertSee('River Fair')
        ->assertSee('href="https://marketsandmakers.test/markets/river-fair"', false)
        ->assertDontSee('Hidden market')->assertDontSee('Unrelated market');
    expect($feature->viewData('featuredMarkets'))->toHaveCount(1);
    foreach (['?format=short', '/clips', '/'.$short->id] as $path) {
        $feed = $this->get($this->host.$path)->assertOk()->assertSee('River Fair')
            ->assertSee('href="https://marketsandmakers.test/markets/river-fair"', false)
            ->assertDontSee('Hidden market')->assertDontSee('Unrelated market');
        $groups = $feed->viewData('marketsByVideo');
        expect($groups->get($short->id))->toHaveCount(1)->and($groups->get($plain->id))->toBeEmpty();
    }
});
