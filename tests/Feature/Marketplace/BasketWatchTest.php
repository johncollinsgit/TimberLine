<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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

it('keeps a question started from a Short private through follow, review and a single send', function () {
    Mail::fake();
    ($this->film)('Opening scene', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    $maker = $clip->maker;
    $owner = Identity::create(['email' => 'studio@example.test', 'active' => true]);
    $viewer = Identity::create(['email' => 'guest@example.test', 'active' => true]);
    \App\Models\Marketplace\Membership::create(['maker_id' => $maker->id, 'identity_id' => $owner->id, 'role' => 'owner', 'active' => true]);
    \App\Models\Marketplace\Store::create(['tenant_id' => \App\Models\Tenant::create(['name' => 'Test market', 'slug' => 'private-clip'])->id,
        'name' => 'Test market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $cup = $maker->listings()->create(['slug' => 'speckled-cup', 'title' => 'Speckled cup', 'variant_label' => 'Oat',
        'category' => 'Ceramics', 'description' => 'Hand thrown.', 'price_cents' => 2400,
        'images' => ['/images/marketplace/categories/ceramics.jpg'], 'status' => 'approved', 'stock_quantity' => 2]);
    $clip->tags()->create(['product_key' => 'marketplace:'.$cup->id, 'label' => 'Cup', 'start_seconds' => 0, 'end_seconds' => 15]);
    $base = $this->origin.'/watch/'.$clip->id;
    $product = $this->origin.'/products/'.$cup->slug;
    $thread = $this->origin.'/account/makers/'.$maker->id.'/messages';
    $key = 'listing:'.$cup->id;
    $review = $thread.'?'.http_build_query(['product' => $key]);
    $this->withSession(['marketplace_identity' => $viewer->id]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $pages = [];
    $pages['clip'] = $this->get($base)->assertOk()->getContent();
    $pages['drawer'] = $this->getJson($base.'/shop')->assertOk()->json('html');
    expect($pages['drawer'])->toContain($cup->slug);
    $pages['product'] = $this->get($product)->assertOk()->assertSee('follow_to_chat')->getContent();
    $this->post($thread, ['action' => 'follow_to_chat', 'product' => $key])->assertRedirect($review);
    $pages['following'] = $this->get($product)->assertOk()->assertSee($review)->getContent();
    $draft = $this->get($review)->assertOk()->assertSeeText('Speckled cup (Oat)')->assertSee($product);
    $pages['draft'] = $draft->getContent();
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $body = 'Can you make a matching saucer?';
    $message = ['action' => 'product_send', 'product' => $key, 'stamp' => $draft->viewData('question')['stamp'],
        'request_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => $body];
    $this->post($thread, $message)->assertRedirect($thread);
    $this->post($thread, $message)->assertRedirect($thread);
    $pages['sent'] = $this->get($thread)->assertOk()->assertSeeText($body)->assertSee($product)->getContent();
    $this->assertDatabaseCount('marketplace_maker_messages', 1);
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        foreach ($pages as $name => $html) {
            File::put($dir.'/short-question-'.$name.'.html', $html);
        }
    }
    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
});

it('keeps each tagged option attached to its private save and its own product page', function () {
    ($this->film)('First film', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    $viewer = Identity::create(['email' => 'pottery@example.test', 'active' => true]);
    $base = $this->origin.'/watch/'.$clip->id;
    foreach (['Moss', 'Oat'] as $n => $finish) {
        $cup = $clip->maker->listings()->create(['slug' => 'cup-'.strtolower($finish), 'title' => 'Stoneware cup', 'variant_label' => $finish,
            'category' => 'Ceramics', 'description' => 'Made on the wheel.', 'price_cents' => 2000 + $n * 400, 'images' => ['/images/marketplace/categories/ceramics.jpg'],
            'status' => 'approved', 'stock_quantity' => 2]);
        $clip->tags()->create(['product_key' => 'marketplace:'.$cup->id, 'label' => 'Cup', 'start_seconds' => $n ? 0 : 10, 'end_seconds' => $n ? 10 : 20]);
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $guest = $this->get($this->origin.'/products/cup-oat')->assertOk()->assertSee('data-item-login')->assertSee('return_item='.$cup->id);
    $login = $this->get($this->origin.'/account?role=customer&return_item='.$cup->id)->assertOk()
        ->assertSee('name="return_item" value="'.$cup->id.'"', false)->assertSeeText('Stoneware cup · Oat');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/tagged-guest.html', $guest->getContent());
        File::put($directory.'/tagged-login.html', $login->getContent());
        File::put($directory.'/tagged-preview.html', $this->get($base)->assertOk()->getContent());
        File::put($directory.'/tagged-browse.html', $this->getJson($base.'/shop')->assertOk()->json('html'));
    }
    $this->withSession(['marketplace_identity' => $viewer->id]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::put($directory.'/tagged-member.html', $this->get($this->origin.'/products/cup-oat')->assertOk()->getContent());
    }
    $film = $this->get($base)->assertOk()->assertSee('data-clip-cues', false)->assertSee('Stoneware cup');
    $shop = $this->getJson($base.'/shop')->assertOk()->json('html');
    expect($shop)->toContain('cup-moss', 'cup-oat', '$24.00', '$20.00', 'Save privately');
    $save = $this->origin.'/products/cup-oat/preferences/saved';
    $this->postJson($save, ['selected' => true])->assertExactJson(['selected' => true]);
    $this->postJson($save, ['selected' => true])->assertExactJson(['selected' => true]);
    $this->assertDatabaseCount('marketplace_product_preferences', 1);
    $this->assertDatabaseHas('marketplace_product_preferences', ['listing_id' => $cup->id, 'identity_id' => $viewer->id, 'kind' => 'saved']);
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->assertDatabaseCount('marketplace_customer_notifications', 0);
    $product = $this->get($this->origin.'/products/cup-oat')->assertOk()
        ->assertSeeText('Stoneware cup')->assertSeeText('Oat')->assertSeeText('$24.00')
        ->assertSeeText('Unsave product')->assertSeeText('Like product')->assertDontSeeText('Moss');
    $saved = $this->getJson($base.'/shop')->assertOk()->json('html');
    expect(substr_count($saved, '>Saved privately</button>'))->toBe(1);
    $cup->update(['stock_quantity' => 0]);
    $unavailable = $this->getJson($base.'/shop')->assertOk()->json('html');
    expect($unavailable)->not->toContain('cup-oat');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        foreach (['film' => $film->getContent(), 'product' => $product->getContent(), 'shop' => $shop, 'saved' => $saved, 'sold' => $unavailable] as $name => $body) {
            File::put($directory.'/tagged-'.$name.'.html', $body);
        }
    }
    Http::assertNothingSent();
});

it('returns to a public Short without applying the requested action on sign-in except an explicit follow', function (string $panel) {
    Mail::fake();
    ($this->film)('First film', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    $url = $this->origin.'/watch/'.$clip->id;
    $account = $this->origin.'/account';
    $intent = ['role' => 'customer'];
    if ($panel === 'follow') {
        $intent += ['maker' => $clip->maker->slug, 'follow' => '1'];
    }
    $intent['return_clip'] = $clip->id.'-'.$panel;
    $login = $account.'?'.http_build_query($intent);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $guest = $this->get($url)->assertOk()->assertSee($login);
    $page = $this->get($login)->assertOk()->assertSee('name="return_clip" value="'.$intent['return_clip'].'"', false);
    $viewer = Identity::create(['name' => 'Robin', 'email' => 'robin@example.test', 'active' => true]);
    if ($panel === 'follow') {
        $page->assertSeeText('Sign in and follow');
        IdentityFactor::create(['identity_id' => $viewer->id, 'version' => 1, 'password_hash' => Hash::make('example-local')]);
        $response = $this->post($account.'/password', [...$intent, 'email' => $viewer->email, 'password' => 'example-local']);
    } else {
        $this->post($account.'/link', [...$intent, 'email' => $viewer->email, 'entry' => 'signin'])->assertRedirect();
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->get($link)->assertOk()->assertSee('name="return_clip" value="'.$intent['return_clip'].'"', false);
        $response = $this->post($link);
    }
    $response->assertRedirect($url.'#resume-'.$panel);
    $member = $this->get($url)->assertOk()->assertSee('data-like-url');
    $this->assertDatabaseCount('marketplace_maker_follows', (int) ($panel === 'follow'));
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    $this->assertDatabaseCount('marketplace_social_reports', 0);
    $this->assertDatabaseCount('marketplace_video_likes', 0);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/return-guest.html', $guest->getContent());
        File::put($dir.'/return-login-'.$panel.'.html', $page->getContent());
        File::put($dir.'/return-member-'.$panel.'.html', $member->getContent());
    }
    Http::assertNothingSent();
})->with(['comments', 'report', 'like', 'follow']);

it('rechecks the Short and rejects mismatched follow destinations when consuming a sign-in link', function (string $scenario) {
    Mail::fake();
    $clip = ($this->film)('Along the stalls');
    $viewer = Identity::create(['email' => 'pat@example.test', 'active' => true]);
    $intent = ['entry' => 'signin', 'role' => 'customer', 'email' => $viewer->email, 'return_clip' => $clip->id.'-comments'];
    if ($scenario === 'other maker') {
        $other = Maker::create(['name' => 'Clay Studio', 'slug' => 'clay-studio', 'city' => 'Easley', 'story' => 'Local clay.', 'status' => 'approved']);
        $intent['maker'] = $other->slug;
        $intent['follow'] = 1;
        $intent['return_clip'] = $clip->id.'-follow';
    }
    $this->post($this->origin.'/account/link', $intent)->assertRedirect();
    $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    if ($scenario === 'missing file') {
        Storage::disk('marketplace_video')->delete($clip->render_path);
    } elseif ($scenario === 'unpublished') {
        $clip->update(['status' => 'draft']);
    }
    $this->post($link)->assertRedirect($this->origin.($scenario === 'other maker' ? '/makers/clay-studio' : '/watch'));
    $this->assertDatabaseMissing('marketplace_maker_follows', ['maker_id' => $clip->maker_id]);
    Http::assertNothingSent();
})->with(['other maker', 'unpublished', 'missing file']);
