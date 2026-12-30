<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('marketplace_video');
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test', 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->watch = 'https://marketsandmakers.test/watch';
    $this->shopper = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->film = function (string $shop, string $title, string $format = 'long') {
        $maker = Maker::firstOrCreate(['slug' => $shop], ['name' => $shop, 'city' => 'Easley', 'story' => 'Crafts', 'status' => 'approved']);
        $path = 'testing/'.hash('sha256', $title).'.mp4';
        Storage::disk('marketplace_video')->put($path, 'fixture');

        return MakerVideo::create(['maker_id' => $maker->id, 'title' => $title, 'format' => $format, 'theme' => 'behind-the-scenes',
            'source_path' => 'raw.mp4', 'source_type' => 'video/mp4', 'render_path' => $path, 'duration' => 60,
            'status' => 'approved', 'publish_at' => now()->subMinutes(MakerVideo::count() + 1), 'revision' => 1]);
    };
});

it('makes room for different makers and prioritizes follows and current likes without changing search or page boundaries', function () {
    ($this->film)('clay', 'Studio morning');
    ($this->film)('clay', 'Studio afternoon');
    ($this->film)('glass', 'Studio glass');
    $loom = ($this->film)('loom', 'Studio loom');
    ($this->film)('clay', 'Clay clip', 'short');
    ($this->film)('loom', 'Loom clip', 'short');
    $clip = ($this->film)('glass', 'Glass clip', 'short');
    foreach (range(5, 13) as $n) {
        ($this->film)('clay', 'Studio film '.$n);
    }
    $this->get($this->watch)->assertOk()->assertDontSee('More for you')
        ->assertSeeInOrder(['Studio morning', 'Clay clip', 'Loom clip', 'Glass clip', 'Studio glass', 'Studio loom', 'Studio afternoon'])
        ->assertDontSee('Studio film 13');

    DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->shopper->id, 'maker_id' => $loom->maker_id]);
    DB::table('marketplace_video_likes')->insert(['identity_id' => $this->shopper->id, 'video_id' => $clip->id,
        'video_revision' => 1, 'created_at' => now()]);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->watch)->assertOk()
        ->assertSeeInOrder(['Studio loom', 'Loom clip', 'Glass clip', 'Clay clip', 'More for you', 'Studio glass', 'Studio morning'])
        ->assertDontSee('Studio film 13');
    $clip->update(['revision' => 2]);
    $this->get($this->watch)->assertSeeInOrder(['Studio loom', 'More for you', 'Studio morning', 'Studio glass']);
    foreach (['?q=Studio', '?format=long', '?theme=behind-the-scenes'] as $filter) {
        $this->get($this->watch.$filter)->assertOk()->assertDontSee('More for you')
            ->assertSeeInOrder(['Studio morning', 'Studio afternoon', 'Studio glass', 'Studio loom']);
    }
    $this->get($this->watch.'?page=2')->assertOk()->assertSee('Studio film 13')->assertDontSee('Studio loom')->assertDontSee('Clay clip');
});

it('never recommends a blocked shop or unavailable film even if followed', function () {
    $blocked = ($this->film)('hidden', 'Blocked studio');
    $missing = ($this->film)('hidden-render', 'Missing render');
    Storage::disk('marketplace_video')->delete($missing->render_path);
    ($this->film)('available', 'Public studio');
    $owner = Identity::create(['email' => 'blocked@example.test', 'active' => true]);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $blocked->maker_id, 'role' => 'owner', 'active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $owner->id, 'low_blocked' => true]);
    foreach ([$blocked, $missing] as $film) {
        DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->shopper->id, 'maker_id' => $film->maker_id]);
    }
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($this->watch)->assertOk()
        ->assertSee('Public studio')->assertDontSee('Blocked studio')->assertDontSee('Missing render')->assertDontSee('More for you');
});
