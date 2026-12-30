<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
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

it('opens a player before the Clips shelf and links the same films from Community', function () {
    $long = ($this->film)('A morning at the market', ['format' => 'long', 'duration' => 78]);
    $short = ($this->film)('Along the stalls');
    ($this->film)('Main Street makers');
    ($this->film)('A print by hand');
    ($this->film)('Private draft', ['status' => 'draft']);
    ($this->film)('Scheduled tomorrow', ['publish_at' => now()->addDay()]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $watch = $this->get($this->origin.'/watch')->assertOk()->assertSee('data-watch-index')->assertSee('aria-label="Clips"', false)
        ->assertSeeInOrder(['data-watch-lead', 'data-film-stage', 'Full video', 'cinema-shorts', 'Along the stalls'])
        ->assertSee('id="watch-card-'.$short->id.'"', false)->assertDontSee('private/raw.mp4');
    $watch->assertSeeInOrder(['aria-label="Video channels"', '/watch"', 'aria-current="page"', '/watch/clips', '/watch/live', 'class="cinema-search"'], false);
    $watch->assertSee('Join as a maker')->assertSee('Explore Community');
    config(['marketplace.profile' => 'markets']);
    $live = $this->get($this->origin.'/watch/live')->assertOk()->assertSee('aria-label="Video channels"', false)
        ->assertSeeInOrder(['aria-label="Video channels"', '/watch/live"', 'aria-current="page"'], false)->assertSee('data-watch-tools')->assertDontSee('class="site-header"', false);
    $live->assertSeeText('Featured replay')->assertSeeText($long->title)->assertSeeText('Browse videos');
    $full = $this->get($this->origin.'/watch/'.$long->id)->assertOk()->assertSee('data-watch-back')->assertDontSee('cinema-destinations')
        ->assertSee('data-film-stage')->assertDontSee('data-clips')
        ->assertSee('aria-label="Clips by Field Notes"', false)
        ->assertSee('href="'.$this->origin.'/watch/'.$short->id.'?maker=field-notes"', false)
        ->assertSeeInOrder(['Along the stalls', 'Main Street makers', 'A print by hand'])
        ->assertDontSee('class="watch-suggestions"', false);
    $clips = $this->get($this->origin.'/watch/'.$short->id)->assertOk()->assertSee('data-watch-back')
        ->assertSee('data-clips')->assertSee('aria-label="Clips"', false)->assertSee('data-clip-id="'.$short->id.'"', false)->assertDontSee($long->title);
    $community = $this->get($this->origin.'/stories')->assertOk()
        ->assertSee('id="post-video-'.$long->id.'"', false)->assertSee('id="post-video-'.$short->id.'"', false)
        ->assertSee('href="'.$this->origin.'/watch/'.$long->id.'"', false)
        ->assertSee('href="'.$this->origin.'/watch/'.$short->id.'"', false);
    foreach (['watch' => $watch, 'watch-long' => $full, 'watch-short' => $clips, 'watch-community' => $community, 'watch-live' => $live] as $name => $page) {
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

it('scopes interrupted clip comments to the current shopper and edition', function (): void {
    ($this->film)('Long film', ['format' => 'long']);
    $clip = ($this->film)('Studio questions');
    $path = $this->origin.'/watch/'.$clip->id;
    $member = Identity::create(['email' => 'commenter@example.test', 'active' => true]);
    $other = Identity::create(['email' => 'other-commenter@example.test', 'active' => true]);
    $this->get($path)->assertOk()->assertDontSee('data-comment-scope', false);
    $export = function (Identity $viewer, string $name) use ($path): string {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $this->withVite();
        }
        $body = $this->withSession(['marketplace_identity' => $viewer->id])->get($path)->assertOk()->getContent();
        expect(preg_match('/data-comment-scope="([a-f0-9]{64})"/', $body, $match))->toBe(1);
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/watch-retry-'.$name.'.html', $body);
        }

        return $match[1];
    };
    $original = $export($member, 'member');
    expect($export($member, 'returning'))->toBe($original);
    expect($export($other, 'other'))->not->toBe($original);
    $clip->update(['revision' => $clip->revision + 1]);
    expect($export($member, 'edited'))->not->toBe($original);
});

it('keeps the Clips action row and shop drawer in sync for the current shopper only', function () {
    ($this->film)('First film', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    ($this->film)('Main Street makers', ['studio_options' => ['comments' => false]]);
    $path = $this->origin.'/watch/'.$clip->id;
    $follow = $this->origin.'/makers/field-notes/follow';
    $this->get($path)->assertOk()->assertSee('Sign in to follow Field Notes')
        ->assertSee('data-clip-followers>0 followers', false)->assertSee('data-video-views="'.$clip->id.'"', false)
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
        $this->postJson($follow, ['following' => $following])->assertOk()->assertHeader('X-Maker-Followers', (string) (int) $following)->assertExactJson(['selected' => $following]);
        $this->assertDatabaseCount('marketplace_maker_follows', (int) $following);
        $html = $this->get($path)->assertOk()->getContent();
        expect($html)->toContain('data-clip-followers>'.($following ? '1 follower' : '0 followers').'</span>');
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

it('can lead with a clip without duplicating clips or exposing removed renders', function () {
    ($this->film)('Missing film', ['format' => 'long', 'render_path' => 'missing.mp4']);
    $first = ($this->film)('First short');
    foreach (range(1, 8) as $n) {
        ($this->film)('Another short '.$n);
    }
    $watch = $this->get($this->origin.'/watch')->assertOk()->assertSee('data-watch-lead')->assertSee('Open Clips')
        ->assertSee('cinema-shorts')->assertSee('cinema-more')->assertSee('More Clips')
        ->assertSee('aria-controls="more-clips-rail"', false)->assertSee('id="more-clips-rail"', false)
        ->assertSee('data-library-count')->assertSee('Join as a maker')->assertDontSee('Missing film')->getContent();
    expect(substr_count($watch, 'id="watch-card-'.$first->id.'"'))->toBe(1)
        ->and(substr_count($watch, 'id="watch-card-'))->toBe(9);
    $this->get($this->origin.'/stories')->assertOk()->assertDontSee('Missing film')->assertSee('First short');
    $shopper = Identity::create(['email' => 'watch-index@example.test', 'active' => true]);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $index = $this->withSession(['marketplace_identity' => $shopper->id])->get($this->origin.'/watch')
        ->assertOk()->assertSee('Find makers')->assertDontSee('Join as a maker')->assertSee('More Clips');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/watch-index-member.html', $index->getContent());
    }
    config(['marketplace.basket_design_preview' => false]);
    $this->get($this->origin.'/watch')->assertOk()->assertDontSee('data-watch-index')->assertDontSee('data-watch-lead');
});

it('keeps clip product questions private through follow, retry and the exact reply alert', function () {
    Mail::fake();
    ($this->film)('Opening scene', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    $maker = $clip->maker;
    $owner = Identity::create(['email' => 'studio@example.test', 'active' => true]);
    $viewer = Identity::create(['email' => 'guest@example.test', 'name' => 'Private shopper name', 'active' => true]);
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
    $firstQuestion = MakerMessage::sole();
    $moss = $maker->listings()->create(['slug' => 'speckled-cup-moss', 'title' => $cup->title, 'variant_label' => 'Moss',
        'category' => 'Ceramics', 'description' => 'Hand thrown.', 'price_cents' => 2400,
        'images' => ['/images/marketplace/categories/ceramics.jpg'], 'status' => 'approved', 'stock_quantity' => 2]);
    $clip->tags()->create(['product_key' => 'marketplace:'.$moss->id, 'label' => 'Moss cup', 'start_seconds' => 0, 'end_seconds' => 15]);
    expect($this->getJson($base.'/shop')->assertOk()->json('html'))->toContain($moss->slug);
    $mossKey = 'listing:'.$moss->id;
    $mossDraft = $this->get($thread.'?'.http_build_query(['product' => $mossKey]))->assertOk();
    $mossBody = 'Can you show me the inside of the green glaze?';
    $this->post($thread, ['action' => 'product_send', 'product' => $mossKey, 'stamp' => $mossDraft->viewData('question')['stamp'],
        'request_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => $mossBody])->assertRedirect($thread);
    $secondQuestion = MakerMessage::latest('id')->firstOrFail();
    $room = $this->origin.'/maker/'.$maker->id.'/messages/'.$firstQuestion->conversation_id;
    $alerts = $this->origin.'/account/notifications';
    $pages['maker-alerts'] = $this->withSession(['marketplace_identity' => $owner->id])->get($alerts)->assertOk()
        ->assertSeeText('Question about Speckled cup (Oat)')->assertSeeText('Question about Speckled cup (Moss)')
        ->assertDontSeeText($body)->assertDontSeeText($mossBody)->assertDontSeeText($viewer->name)->getContent();

    $mossReply = 'The inside has a glossy green glaze.';
    $oatReply = 'An oat glaze saucer is available.';
    $this->post($room, ['action' => 'send', 'reply_to' => $secondQuestion->id,
        'request_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => $mossReply])->assertRedirect($room);
    $mossAnswer = MakerMessage::latest('id')->firstOrFail();
    $this->post($room, ['action' => 'send', 'reply_to' => $firstQuestion->id,
        'request_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => $oatReply])->assertRedirect($room);

    $pages['buyer-alerts'] = $this->withSession(['marketplace_identity' => $viewer->id])->get($alerts)->assertOk()
        ->assertSeeText('Reply about Speckled cup (Oat)')->assertSeeText('Reply about Speckled cup (Moss)')
        ->assertDontSeeText($mossReply)->assertDontSeeText($oatReply)->getContent();
    $openMoss = $alerts.'/'.hash('sha256', 'shopper_chat:'.$mossAnswer->id).'/message';
    $alertReply = $thread.'?message='.$mossAnswer->id.'&alerts=all&alerts_page=1#message-'.$mossAnswer->id;
    $this->post($openMoss)->assertRedirect($alertReply);
    $pages['moss-answer'] = $this->get($alertReply)->assertOk()->assertSeeText($mossReply)
        ->assertSee('id="message-'.$mossAnswer->id.'" class="chat-received chat-focused"', false)->getContent();

    $other = Identity::create(['email' => 'another-shopper@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($alerts)->assertOk()->assertDontSeeText('Reply about');
    $this->post($openMoss)->assertRedirect($alerts);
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
    $this->get($this->origin.'/account/favorites?view=saved')->assertOk()
        ->assertSeeText('Stoneware cup · Oat')->assertDontSeeText('Stoneware cup · Moss');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        config(['marketplace.checkout_provider' => 'everbranch']);
        $tenant = \App\Models\Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store']);
        \App\Models\Marketplace\Store::create(['tenant_id' => $tenant->id, 'name' => 'Market', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
        $this->mock(\App\Services\Marketplace\MarketplaceRates::class)->shouldReceive('accepted')->andReturnTrue();
        $this->mock(\App\Services\Marketplace\MarketplaceCheckout::class)->shouldReceive('blockers')->andReturn([]);
        $live = $this->withSession(['marketplace_identity' => null])->getJson($base.'/shop')->assertOk()->json('html');
        expect($live)->toContain('data-clip-destination="'.$this->origin.'/products/cup-oat"');
        File::put($directory.'/tagged-live.html', $live);
        $this->post($base.'/products/2')->assertStatus(303)->assertRedirect($this->origin.'/products/cup-oat');
    }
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

it('returns to a public clip without applying the requested action on sign-in except an explicit follow', function (string $panel) {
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

it('rechecks the clip and rejects mismatched follow destinations when consuming a sign-in link', function (string $scenario) {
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

it('reopens a clip shop or maker follow after sign-in without applying a stale choice', function (string $panel) {
    ($this->film)('First film', ['format' => 'long']);
    $clip = ($this->film)('Along the stalls');
    $account = $this->origin.'/account';
    $intent = ['role' => 'customer', 'return_clip' => $clip->id.'-'.$panel];
    $viewer = Identity::create(['name' => 'Robin', 'email' => 'robin@example.test', 'active' => true]);
    IdentityFactor::create(['identity_id' => $viewer->id, 'version' => 1, 'password_hash' => Hash::make('example-local')]);
    $login = $account.'?'.http_build_query($intent);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->get($login)->assertOk()->assertSee('name="return_clip" value="'.$intent['return_clip'].'"', false)
        ->assertDontSeeText('Sign in and follow');
    $redirect = $this->origin.'/watch/'.$clip->id.'#resume-'.$panel;
    $this->post($account.'/password', $intent + ['email' => $viewer->email, 'password' => 'example-local'])->assertRedirect($redirect);
    $this->get($login)->assertRedirect($redirect);
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/expiry-login-'.$panel.'.html', $page->getContent());
    }
    $clip->update(['status' => 'draft']);
    $this->get($login)->assertRedirect($this->origin.'/watch');
})->with(['shop', 'follow']);

it('shares a private Shopify option between the clip, its product page and favorites', function () {
    ($this->film)('Long film', ['format' => 'long']);
    $video = ($this->film)('Along the stalls');
    $maker = $video->maker;
    $tenant = \App\Models\Tenant::create(['name' => 'Clay shop', 'slug' => 'clay-shop']);
    $maker->update(['tenant_id' => $tenant->id]);
    $domain = 'field-notes.myshopify.com';
    $store = \App\Models\ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => $domain, 'store_key' => 'retail',
        'store_role' => 'retail', 'access_token' => 'retail-fixture', 'installed_at' => now()]);
    $row = \App\Models\Marketplace\ChannelVariant::create(['maker_id' => $maker->id, 'shopify_store_id' => $store->id,
        'shop_domain' => $domain, 'product_id' => '90', 'variant_id' => '87', 'inventory_item_id' => '108', 'title' => 'Stoneware cup',
        'checked_at' => now(), 'visible' => true, 'snapshot' => ['price_cents' => 2400, 'option' => 'Oat', 'photo' => '/images/marketplace/categories/ceramics.jpg', 'available' => true]]);
    $source = \App\Models\Marketplace\VideoCatalogSource::create(['maker_id' => $maker->id, 'provider' => 'shopify', 'reference' => $domain,
        'credentials' => [], 'selections' => [87 => ['label' => 'Stoneware cup', 'variant' => 'Oat']]]);
    $tag = $video->tags()->create(['product_key' => 'shopify:'.$source->id.':87', 'label' => 'Stoneware cup', 'start_seconds' => 0, 'end_seconds' => 10]);
    cache()->put('mm-video-variant:'.$source->id.':87', ['label' => 'Stoneware cup', 'variant' => 'Oat',
        'available' => true, 'price' => '$24.00', 'href' => 'https://'.$domain.'/products/cup'], 300);
    $buyer = Identity::create(['email' => 'pottery@example.test', 'active' => true]);
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $buyer->id]);
    $catalog = $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class);
    $catalog->shouldReceive('refresh')->with($row->id);
    $watch = $this->origin.'/watch/'.$video->id;
    $handoff = $watch.'/products/'.$tag->id;
    $product = $this->origin.'/shop/store/'.$row->id;
    $capture = getenv('BASKET_PREVIEW_FIXTURES');
    if ($capture) {
        $this->withVite();
    }
    $save = function ($name, $body) use ($capture) {
        if ($capture) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            File::put($dir.'/connected-'.$name.'.html', $body);
        }
    };
    $this->withSession(['marketplace_identity' => null]);
    $moss = $row->replicate();
    $moss->fill(['variant_id' => '88', 'inventory_item_id' => '109', 'snapshot' => [...$row->snapshot, 'option' => 'Moss']])->save();
    $catalog->shouldReceive('refresh')->with($moss->id);
    $save('moss', $this->get($this->origin.'/shop/store/'.$moss->id)->assertOk()->assertSee('return_store='.$moss->id)->getContent());
    $save('guest', $this->get($product)->assertOk()->assertSee('return_store='.$row->id)->assertSee('data-store-options', false)->getContent());
    $account = $this->origin.'/account';
    $save('login', $this->get($account.'?role=customer&return_store='.$row->id)->assertOk()
        ->assertSeeText('Stoneware cup · Oat')->assertSee('name="return_store" value="'.$row->id.'"', false)->getContent());
    $save('preview', $this->get($watch)->assertOk()->getContent());
    $save('browse', $this->getJson($watch.'/shop')->assertOk()->json('html'));
    $intent = ['role' => 'customer', 'email' => $buyer->email, 'password' => 'example-local', 'return_store' => $row->id];
    IdentityFactor::create(['identity_id' => $buyer->id, 'version' => 1, 'password_hash' => Hash::make('example-local')]);
    $this->post($account.'/password', $intent)->assertRedirect($product.'#product-actions');
    $this->get($account.'?role=customer&return_store='.$row->id)->assertRedirect($product.'#product-actions');
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    $save('film', $this->get($watch)->assertOk()->assertSee('data-clip-destination="'.$product.'"', false)->getContent());
    $save('shop', $this->getJson($watch.'/shop')->assertOk()->json('html'));
    $this->post($handoff)->assertRedirect($handoff);
    $this->get($handoff)->assertRedirect($product);
    $save('product', $this->get($product)->assertOk()->getContent());
    $this->postJson($handoff.'/save', ['selected' => true])->assertExactJson(['selected' => true]);
    $save('saved', $this->getJson($watch.'/shop')->assertOk()->json('html'));
    $save('bookmarked', ($page = $this->get($product)->assertOk())->getContent());
    $save('favorites', $this->get($this->origin.'/account/favorites?view=saved')->assertOk()->getContent());
    $page->assertSee('aria-label="Remove from favorites"', false);
    $this->assertDatabaseHas('marketplace_product_preferences', ['identity_id' => $buyer->id, 'listing_id' => $row->id, 'kind' => 'selection']);
    $this->postJson($product.'/save', ['selected' => false])->assertExactJson(['selected' => false]);
    expect($this->getJson($watch.'/shop')->json('html'))->not->toContain('>Saved privately</button>');
    $this->postJson($product.'/save', ['selected' => true])->assertExactJson(['selected' => true]);
    expect($this->getJson($watch.'/shop')->json('html'))->toContain('>Saved privately</button>');
    $this->withSession(['marketplace_identity' => $other->id, 'marketplace_factor_version' => 0])
        ->get($product)->assertSee('aria-label="Save product"', false)->assertDontSee('aria-label="Remove from favorites"', false);
    expect($this->getJson($watch.'/shop')->json('html'))->not->toContain('>Saved privately</button>');
    $this->withSession(['marketplace_identity' => $buyer->id, 'marketplace_factor_version' => 1])->postJson($handoff.'/save', ['selected' => false])->assertOk();
    $this->assertDatabaseCount('marketplace_product_preferences', 0);

    // An old video-only save should have one visible entry even if the product was also saved.
    $favorites = app(\App\Services\Marketplace\CustomerFavorites::class);
    $favorites->saveTag($buyer, $tag->id, true);
    $this->get($product)->assertSee('aria-label="Remove from favorites"', false);
    expect($this->getJson($watch.'/shop')->json('html'))->toContain('>Saved privately</button>');
    $this->get($this->origin.'/account/favorites')->assertOk()->assertViewHas('savedCount', 1)->assertSee($product)
        ->assertSeeText('Stoneware cup · Oat')->assertSeeText('$24.00');
    $row->refresh()->update(['snapshot' => [...$row->snapshot, 'available' => false]]);
    $this->get($this->origin.'/account/favorites')->assertSeeText('Sold out')->assertDontSee('href="'.$product.'"', false);
    $this->assertDatabaseHas('marketplace_product_preferences', ['kind' => 'video_tag', 'identity_id' => $buyer->id]);
    $this->post($product.'/save', ['selected' => false, 'from' => 'favorites'])
        ->assertRedirect($this->origin.'/account/favorites?view=saved');
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    $source->update(['reference' => 'other.myshopify.com']);
    expect(\App\Services\Marketplace\TaggedStoreOptions::forTags(collect([$tag])))->toBeEmpty();
    $this->postJson($product.'/save', ['selected' => true])->assertExactJson(['selected' => true]);
    $row->update(['visible' => false, 'snapshot' => [...$row->snapshot, 'available' => true]]);
    $favorites = $this->origin.'/account/favorites';
    $this->get($favorites)->assertOk()->assertSee('Unavailable saves')->assertSee('Store option')
        ->assertDontSee('Stoneware cup · Oat')->assertViewHas('savedCount', 1);
    $this->delete($favorites.'/selection/'.$row->id)->assertStatus(303);
    $this->get($favorites)->assertDontSee('Unavailable saves')->assertViewHas('savedCount', 0);
    $this->withSession(['marketplace_identity' => null])->post($account.'/password', $intent)->assertRedirect($this->origin.'/shop');
    $this->postJson($product.'/save', ['selected' => true])->assertNotFound();
    $this->assertDatabaseCount('marketplace_product_preferences', 0);
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->assertDatabaseCount('marketplace_customer_notifications', 0);
    Http::assertNothingSent();
});
