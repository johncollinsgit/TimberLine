<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('marketplace_video');
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->origin = 'https://marketsandmakers.test';
    $maker = Maker::create(['name' => 'Field Notes', 'slug' => 'field-notes', 'status' => 'approved',
        'city' => 'Easley', 'story' => 'A day among the market stalls.', 'approved_at' => now()->subMonth(),
        'image_url' => '/images/marketplace/welcome/market.webp']);
    $this->film = function (string $title, array $changes = []) use ($maker) {
        $path = 'renders/'.hash('sha256', $title).'.mp4';
        Storage::disk('marketplace_video')->put($path, 'local render fixture');

        return MakerVideo::create(['maker_id' => $maker->id, 'title' => $title, 'format' => 'short', 'theme' => 'behind-the-scenes',
            'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => $path, 'duration' => 30,
            'status' => 'approved', 'publish_at' => now()->subMinutes(MakerVideo::count() + 1), 'revision' => 1, ...$changes]);
    };
});

it('opens a player before the Shorts shelf and links the same films from Community', function () {
    $long = ($this->film)('A morning at the market', ['format' => 'long', 'duration' => 78]);
    $short = ($this->film)('Along the stalls');
    ($this->film)('Main Street makers');
    ($this->film)('A print by hand');
    ($this->film)('Private draft', ['status' => 'draft']);
    ($this->film)('Scheduled tomorrow', ['publish_at' => now()->addDay()]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $watch = $this->get($this->origin.'/watch')->assertOk()->assertSee('data-watch-index')
        ->assertSeeInOrder(['data-watch-lead', 'data-film-stage', 'Full video', 'cinema-shorts', 'Along the stalls'])
        ->assertSee('id="watch-card-'.$short->id.'"', false)->assertDontSee('private/raw.mp4');
    $full = $this->get($this->origin.'/watch/'.$long->id)->assertOk()->assertSee('data-watch-back')
        ->assertSee('data-film-stage')->assertDontSee('data-clips');
    $clips = $this->get($this->origin.'/watch/'.$short->id)->assertOk()->assertSee('data-watch-back')
        ->assertSee('data-clips')->assertSee('data-clip-id="'.$short->id.'"', false)->assertDontSee($long->title);
    $community = $this->get($this->origin.'/stories')->assertOk()
        ->assertSee('id="post-video-'.$long->id.'"', false)->assertSee('id="post-video-'.$short->id.'"', false)
        ->assertSee('href="'.$this->origin.'/watch/'.$long->id.'"', false)
        ->assertSee('href="'.$this->origin.'/watch/'.$short->id.'"', false);
    foreach (['watch' => $watch, 'watch-long' => $full, 'watch-short' => $clips, 'watch-community' => $community] as $name => $page) {
        $page->assertDontSee('Private draft')->assertDontSee('Scheduled tomorrow');
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/'.$name.'.html', $page->getContent());
        }
    }
    $this->get($this->origin.'/watch?q=market')->assertOk()->assertDontSee('data-watch-lead');
    $this->get($this->origin.'/watch?format=long')->assertOk()->assertDontSee('cinema-shorts')->assertDontSee($short->title);
    $this->get($this->origin.'/watch?format=short')->assertOk()->assertSee('data-clips')->assertDontSee($long->title);
    expect((int) MakerVideo::sum('views'))->toBe(0);
    Http::assertNothingSent();
});

it('keeps the Shorts action row and shop drawer in sync for the current shopper only', function () {
    ($this->film)('First film', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    ($this->film)('Main Street makers', ['studio_options' => ['comments' => false]]);
    $path = $this->origin.'/watch/'.$clip->id;
    $follow = $this->origin.'/makers/field-notes/follow';
    $this->get($path)->assertOk()->assertSee('Sign in to follow Field Notes')
        ->assertSee('maker=field-notes&amp;follow=1', false)->assertDontSee('data-clip-choice');
    $this->postJson($follow, ['following' => true])->assertForbidden();
    $shopper = Identity::create(['email' => 'watcher@example.test', 'active' => true]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $member = $this->withSession(['marketplace_identity' => $shopper->id])->get($path)->assertOk()
        ->assertSeeInOrder(['clip-maker-', 'clip-tools', 'clip-quick', 'data-clip-choice', 'data-open-shop', 'data-ask-clip'], false);
    expect(substr_count($member->getContent(), 'data-open-shop'))->toBe(2)
        ->and(substr_count($member->getContent(), 'data-ask-clip'))->toBe(2);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/watch-member.html', $member->getContent());
    }
    foreach ([true, true, false] as $following) {
        $this->postJson($follow, ['following' => $following])->assertOk()->assertExactJson(['selected' => $following]);
        $this->assertDatabaseCount('marketplace_maker_follows', (int) $following);
        $html = $this->get($path)->assertOk()->getContent();
        expect(substr_count($html, 'name="following" value="'.(int) ! $following.'"'))->toBe(4);
        if ($following) {
            $other = Identity::firstOrCreate(['email' => 'other@example.test'], ['active' => true]);
            $this->withSession(['marketplace_identity' => $other->id])->get($path)
                ->assertDontSee('name="following" value="0"', false);
            $this->withSession(['marketplace_identity' => $shopper->id]);
        }
    }
    Http::assertNothingSent();
});

it('can lead with a Short without duplicating clips or exposing removed renders', function () {
    ($this->film)('Missing film', ['format' => 'long', 'render_path' => 'missing.mp4']);
    $first = ($this->film)('First short');
    foreach (range(1, 8) as $n) {
        ($this->film)('Another short '.$n);
    }
    $watch = $this->get($this->origin.'/watch')->assertOk()->assertSee('data-watch-lead')->assertSee('Open Shorts')
        ->assertSee('cinema-shorts')->assertSee('cinema-more')->assertDontSee('Missing film')->getContent();
    expect(substr_count($watch, 'id="watch-card-'.$first->id.'"'))->toBe(1)
        ->and(substr_count($watch, 'id="watch-card-'))->toBe(9);
    $this->get($this->origin.'/stories')->assertOk()->assertDontSee('Missing film')->assertSee('First short');
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->origin.'/watch')->assertOk()->assertDontSee('data-watch-index')->assertDontSee('data-watch-lead');
});
