<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\VideoCatalogSource;
use Illuminate\Routing\RouteCollection;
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

it('starts every short muted with optional captions and sends grid viewers into the same feed', function () {
    $captions = "WEBVTT\n\n00:00.000 --> 00:01.500\nThe clay.";
    $first = watchFixtureFilm($this->maker, 'Close up', compact('captions'));
    watchFixtureFilm($this->other, 'At the wheel', compact('captions'));
    $this->get($this->host)->assertOk()->assertSee('cinema-frame')->assertDontSeeText('Watch in Shorts')->assertDontSee('data-video-template');
    foreach ([$this->host.'?format=short', $this->host.'/'.$first->id] as $url) {
        $html = $this->get($url)->assertOk()->assertSee('data-shorts-track')->assertSee('data-short-sound')
            ->assertSee('aria-pressed="false"', false)->assertDontSee('data-film-stage')->getContent();
        expect(preg_match_all('/<video\b[^>]*\smuted\b[^>]*\scontrols\b[^>]*\splaysinline\b/', $html))->toBe(2);
        expect(preg_match_all('/<track\b[^>]*kind="captions"[^>]*>/', $html))->toBe(2);
        expect($html)->not->toMatch('/<track\b[^>]*\sdefault\b/');
    }
    expect((int) MakerVideo::sum('views'))->toBe(0);
});

it('keeps a shared short first and advances without repeating it or leaking another format', function () {
    $first = watchFixtureFilm($this->maker, 'Picked short');
    for ($i = 1; $i <= 9; $i++) {
        watchFixtureFilm($this->other, 'Other short '.$i);
    }
    watchFixtureFilm($this->other, 'A private draft', ['status' => 'draft']);
    watchFixtureFilm($this->other, 'Premiere tomorrow', ['publish_at' => now()->addDay()]);
    watchFixtureFilm($this->maker, 'Separate feature', ['format' => 'long']);
    $this->get($this->host)->assertOk()->assertSee('cinema-frame')->assertDontSeeText('Watch in Shorts');
    $one = $this->get($this->host.'/'.$first->id)->assertOk()
        ->assertViewIs('marketplace.videos.shorts')->assertSee('data-shorts-feed', false)
        ->assertSee('Picked short')->assertDontSee('A private draft')->assertDontSee('Premiere tomorrow')
        ->assertDontSee('Separate feature')->assertDontSee('private/raw.mp4');
    $films = $one->viewData('videos');
    expect($films->first()->id)->toBe($first->id);
    $two = $this->get($films->nextPageUrl())->assertOk()->assertDontSee('Picked short');
    $ids = $films->pluck('id')->concat($two->viewData('videos')->pluck('id'));
    expect($ids)->toHaveCount(10)->and($ids->unique())->toHaveCount(10)->and((int) MakerVideo::sum('views'))->toBe(0);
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

it('retains maker and theme filters across the next batch of shorts', function () {
    foreach (range(1, 9) as $number) {
        watchFixtureFilm($this->maker, 'Porcelain '.$number);
    }
    watchFixtureFilm($this->other, 'Unrelated maker');
    watchFixtureFilm($this->maker, 'Unrelated topic', ['theme' => 'starting-a-business']);
    $one = $this->get($this->host.'?format=short&maker=white-stone&theme=behind-the-scenes')
        ->assertOk()->assertDontSee('Unrelated maker')->assertDontSee('Unrelated topic');
    $films = $one->viewData('videos');
    expect($films)->toHaveCount(6);
    $next = $this->get($films->nextPageUrl())->assertOk()->assertDontSee('Unrelated maker')->assertDontSee('Unrelated topic');
    expect($next->viewData('videos'))->toHaveCount(3);
    $this->get($this->host.'?format=short&maker=paper-goods&theme=starting-a-business')->assertOk()->assertDontSee('Porcelain');

    $first = $films->last();
    $grid = $this->get($this->host.'?maker=white-stone&theme=behind-the-scenes')->assertOk();
    $link = route('marketplace.public.watch.show', [$first->id, ...$grid->viewData('filters')]);
    $grid->assertSee('href="'.e($link).'"', false);
    $feed = $this->get($link)->assertOk()->assertDontSee('Unrelated maker')->assertDontSee('Unrelated topic')
        ->assertSee('value="'.$this->host.'/'.$first->id.'"', false);
    expect($feed->viewData('videos')->first()->id)->toBe($first->id);
    $this->get($feed->viewData('videos')->nextPageUrl())->assertOk()->assertDontSee('Unrelated maker')->assertDontSee('Unrelated topic');
    $mismatch = $this->get($this->host.'/'.$first->id.'?maker=paper-goods&theme=starting-a-business')->assertOk();
    expect($mismatch->viewData('filters'))->toBe(['format' => 'short']);
});

it('checks uncached Shopify stock only when a shopper asks and keeps tags tied to the maker', function () {
    $source = VideoCatalogSource::create(['maker_id' => $this->maker->id, 'provider' => 'shopify', 'reference' => 'white-stone.myshopify.com',
        'selections' => [871 => ['label' => 'Studio cup', 'variant' => '8 oz']]]);
    $key = 'shopify:'.$source->id.':871';
    $one = watchFixtureFilm($this->maker, 'First firing');
    $other = watchFixtureFilm($this->other, 'Papermaking');
    $tag = $one->tags()->create(['product_key' => $key, 'label' => 'Cup']);
    $wrong = $other->tags()->create(['product_key' => $key, 'label' => 'Not their cup']);
    $this->get($this->host.'?format=short')->assertOk()->assertSee('Check availability')->assertSee('Currently unavailable')
        ->assertSee(route('marketplace.public.watch.shop', [$one->id, $tag->id]))
        ->assertDontSee(route('marketplace.public.watch.shop', [$other->id, $wrong->id]))
        ->assertDontSee($source->reference);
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
    $feed = $this->get($this->host.'?format=short')->assertOk()->assertSee('River Fair');
    $groups = $feed->viewData('marketsByVideo');
    expect($groups->get($short->id))->toHaveCount(1)->and($groups->get($plain->id))->toBeEmpty();
});
