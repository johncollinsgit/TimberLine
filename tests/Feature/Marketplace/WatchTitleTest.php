<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\WatchTitle;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('keeps archive metadata intact and limits editorial names to original maker titles', function () {
    $name = 'Charlotte Evans  Modern Forestry and Charlotte Evans Discuss the CRAFT';
    $video = new MakerVideo(['title' => $name, 'format' => 'long']);
    $video->setRelation('maker', new Maker(['slug' => 'another-shop']));
    expect(WatchTitle::display($video))->toBe($name);
    $video->maker->slug = 'modern-forestry-nmeiji';
    expect(WatchTitle::display($video))->toBe('Talking craft with Charlotte Evans')
        ->and($video->title)->toBe($name);
    $video->format = 'short';
    expect(WatchTitle::display($video))->toBe($name);
    $video->format = 'long';
    $video->title = 'Our conversation with Charlotte Evans';
    expect(WatchTitle::display($video))->toBe($video->title);
});

it('finds the same published interview by its editorial or original title and respects filters', function () {
    Storage::fake('marketplace_video');
    $this->withoutVite();
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.checkout_provider' => 'shopify', 'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $maker = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'status' => 'approved',
        'city' => 'Easley', 'story' => 'Candle makers.', 'approved_at' => now()->subMonth()]);
    $name = 'Charlotte Evans  Modern Forestry and Charlotte Evans Discuss the CRAFT';
    $alias = 'Talking craft with Charlotte Evans';
    $path = 'renders/interview.mp4';
    Storage::disk('marketplace_video')->put($path, 'fixture');
    $video = MakerVideo::create(['maker_id' => $maker->id, 'title' => $name, 'format' => 'long', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => $path, 'duration' => 100,
        'status' => 'approved', 'publish_at' => now()->subMinute(), 'revision' => 1]);
    $watch = 'https://marketsandmakers.test/watch';
    foreach (['Discuss the CRAFT', 'talking craft', $alias] as $query) {
        $this->get($watch.'?q='.urlencode($query))->assertOk()->assertSee('data-title="'.$alias.'"', false);
    }
    $this->get($watch.'/'.$video->id)->assertOk()->assertSee('<h1 id="watch-title">'.$alias.'</h1>', false);
    $this->get($watch.'?q=talking+craft&format=short')->assertOk()->assertDontSee($alias);
    expect($video->refresh()->title)->toBe($name);
    $video->update(['status' => 'draft']);
    $this->get($watch.'?q=talking+craft')->assertOk()->assertDontSee($alias);
});
