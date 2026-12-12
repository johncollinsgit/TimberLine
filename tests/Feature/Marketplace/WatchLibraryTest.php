<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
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

it('offers relevant playable recommendations and separate browser storage scopes without autoplay', function () {
    $primary = watchFixtureFilm($this->maker, 'Clay in motion');
    watchFixtureFilm($this->maker, 'From this studio', ['theme' => 'maker-showcases']);
    watchFixtureFilm($this->other, 'Same subject');
    watchFixtureFilm($this->other, 'Another subject', ['theme' => 'starting-a-business']);
    watchFixtureFilm($this->maker, 'Not published', ['status' => 'withdrawn']);
    watchFixtureFilm($this->maker, 'No media', ['render_path' => 'absent.mp4']);
    $this->get($this->host)->assertOk()->assertSee('Watch later')->assertSee('Remember my place')->assertSee('data-scope="guest"', false);
    $this->get($this->host.'/'.$primary->id)->assertOk()->assertSeeInOrder(['What to watch next', 'From this studio', 'Same subject', 'Another subject'])
        ->assertDontSee('Not published')->assertDontSee('No media')->assertDontSee('autoplay')->assertDontSee('private/raw');
    $viewer = Identity::create(['email' => 'private-watch@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($this->host)->assertOk()->assertDontSee('data-scope="guest"', false)->assertDontSee('private-watch@example.test');
    expect($primary->refresh()->views)->toBe(0);
});
