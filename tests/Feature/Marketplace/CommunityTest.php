<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CommunityPhoto;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.customer_posts' => true, 'marketplace.enabled' => true, 'marketplace.host' => 'community-market.test', 'marketplace.checkout_provider' => 'shopify',
        'app.url' => 'https://app.community.test', 'marketplace.operator_user_ids' => [$this->operator->id]]);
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
    $this->withoutVite();
    $this->market = 'https://community-market.test';
    $this->community = $this->market.'/community';
    $this->review = 'https://app.community.test/marketplace/operations/community';
    $this->shopper = Identity::create(['email' => 'secret@example.test', 'name' => 'Private profile name', 'active' => true]);
    $this->other = Identity::create(['email' => 'other@example.test', 'active' => true]);
});

describe('maker workspace posts', function (): void {
    beforeEach(function (): void {
        $this->maker = Maker::create(['slug' => 'cedar', 'name' => 'Cedar Studio', 'city' => 'Easley', 'story' => 'Wood bowls', 'status' => 'approved']);
        $this->membership = $this->shopper->memberships()->create(['maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
        $this->withSession(['marketplace_identity' => $this->shopper->id]);
        $this->home = $this->market.'/maker/'.$this->maker->id;
        $this->compose = $this->home.'/update';
        $this->note = ['request_key' => (string) Str::uuid(), 'body' => 'Fresh off the lathe!'];
    });

    describe('studio and organizer stories', function () {
        beforeEach(function () {
            $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-08 12:00:00', 'UTC'));
            $photo = '/images/marketplace/categories/ceramics.jpg';
            $this->maker->update(['name' => 'Clay Studio', 'image_url' => $photo]);
            DB::table('marketplace_video_invitations')->insert(['maker_id' => $this->maker->id]);
            $event = Market::create(['slug' => 'spring-market', 'name' => 'Spring Market', 'kind' => 'market', 'status' => 'published',
                'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays(2)->setTime(14, 0),
                'ends_at' => now()->addDays(2)->setTime(18, 0), 'created_by' => $this->operator->id]);
            $event->makers()->attach($this->maker->id, ['status' => 'approved', 'booth' => 'B4', 'notes' => 'Private booth notes']);
            \App\Models\Marketplace\MarketOrganizer::create(['identity_id' => $this->other->id, 'market_id' => $event->id, 'status' => 'approved', 'requested_name' => 'Spring Market']);
            $listing = \App\Models\Marketplace\Listing::create(['maker_id' => $this->maker->id, 'slug' => 'breakfast-bowl', 'title' => 'Breakfast bowl', 'category' => 'Pottery', 'status' => 'approved', 'stock_quantity' => 8, 'price_cents' => 2400, 'description' => 'Speckled oatmeal glaze', 'images' => [$photo], 'shipping' => true]);

            $this->event = $event;
            $this->listing = $listing;
            $this->storyRoute = $this->market.'/organizer/markets/'.$event->id.'/story';
            $this->journal = [...$this->note, 'story_format' => 'journal', 'heading' => 'Inside the kiln',
                'body' => str_repeat('This is the beginning. ', 200).'The very last line.',
                'product' => 'marketplace:'.$listing->id, 'market' => $event->id];
            $this->intro = [...$this->note, 'story_format' => 'introduction', 'vendor' => $this->maker->id];
        });

        it('keeps a single pending photo story after an interrupted submission and retry', function (string $role) {
            config(['marketplace.basket_design_preview' => true]);
            $organizer = $role === 'organizer';
            if ($organizer) {
                $this->withSession(['marketplace_identity' => $this->other->id]);
            }
            $url = $organizer ? $this->storyRoute : $this->compose;
            $capture = function ($page, string $state) use ($role) {
                if (getenv('STUDIO_RECOVERY_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/studio-'.$role.'-'.$state.'.html', $page->getContent());
                }
            };
            if (getenv('STUDIO_RECOVERY_FIXTURES')) {
                $this->withVite();
            }
            $mine = $this->get($this->community.'/mine')->assertOk();
            expect($mine->headers->hasCacheControlDirective('no-store'))->toBeTrue();
            $scope = $organizer ? 'event-'.$this->event->id : 'shop-'.$this->maker->id;
            $foreign = $organizer ? 'shop-'.$this->maker->id : 'event-'.$this->event->id;
            $mine->assertSee('data-workspace="'.$scope.'"', false)->assertDontSee('data-workspace="'.$foreign.'"', false);
            if ($organizer) {
                $mine->assertSeeText('Apr 10 · 10 am EDT');
            }
            $capture($mine, 'drafts');
            if ($organizer) {
                $capture($this->get($url.'?introduce='.$this->maker->id)->assertOk(), 'introduction');
                $this->travelTo($this->event->ends_at->addMinute());
                $capture($this->get($url)->assertOk()->assertSee('Market recap'), 'recap');
                $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-08 12:00:00', 'UTC'));
            }
            $page = $this->get($url)->assertOk()->assertSee('data-skip-photo');
            $capture($page, 'start');
            preg_match('/name="request_key" value="([^"]+)"/', $page->getContent(), $key);
            preg_match('/name="draft_scope" value="([^"]+)"/', $page->getContent(), $scope);
            $data = [...($organizer ? $this->intro : $this->journal), 'request_key' => $key[1], 'draft_scope' => $scope[1],
                'body' => 'Our new breakfast bowls.', 'alt' => 'Blue bowls', 'photo_expected' => '1'];
            if (! $organizer) {
                $data['story_format'] = 'update';
                unset($data['heading']);
            }
            $this->from($url)->post($url, $data)->assertSessionHasErrors('photo');
            $this->get($url)->assertOk()->assertSee('name="photo_expected" value="1"', false);
            expect(CommunityEntry::count())->toBe(0);
            $upload = UploadedFile::fake()->image('bowl.png', 60, 60);
            $this->post($url, [...$data, 'photo' => $upload])->assertRedirect($this->community.'/mine');
            $capture($this->get($this->community.'/mine')->assertOk()->assertSeeText('Pending review'), 'receipt');
            $this->post($url, [...$data, 'photo' => $upload])->assertRedirect($this->community.'/mine');
            expect(CommunityEntry::sole()->status)->toBe('pending')->and(CommunityPhoto::sole()->alt)->toBe('Blue bowls');
        })->with(['maker', 'organizer']);

        it('returns to the member’s own post drafts after signing in from an expired editor', function (string $role) {
            config(['marketplace.basket_design_preview' => true]);
            $chooser = $this->community.'/mine';
            $account = $this->market.'/account';
            $context = ['role' => 'customer', 'return_to' => 'posts'];
            $login = $account.'?'.http_build_query($context);
            $editor = $role === 'maker' ? $this->compose : $this->storyRoute;
            $member = $role === 'maker' ? $this->shopper : $this->other;
            $unrelated = $role === 'maker' ? $this->storyRoute : $this->compose;
            IdentityFactor::create(['identity_id' => $member->id, 'version' => 1, 'password_hash' => Hash::make('studio-fixture-password')]);
            $this->withSession(['marketplace_identity' => null])->get($editor)->assertRedirect($login);
            $this->get($chooser)->assertRedirect($login);
            $this->getJson($editor)->assertForbidden();
            if (getenv('STUDIO_RECOVERY_FIXTURES')) {
                $this->withVite();
            }
            $page = $this->get($login)->assertOk()->assertSee('Sign in to continue your draft.')
                ->assertSee('name="return_to" value="posts"', false);
            if (getenv('STUDIO_RECOVERY_FIXTURES')) {
                $path = storage_path('framework/testing/basket-review');
                \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                file_put_contents($path.'/studio-'.$role.'-signin.html', $page->getContent());
            }
            $this->post($account.'/password', $context + ['email' => $member->email, 'password' => 'studio-fixture-password'])->assertRedirect($chooser);
            $this->get($chooser)->assertOk()->assertSee('Unsent posts');
            $this->get($editor)->assertOk();
            $this->get($unrelated)->assertForbidden();
            $this->get($login)->assertRedirect($chooser);
            $this->assertDatabaseCount('marketplace_community_entries', 0);
        })->with(['maker', 'organizer']);

        it('repairs a pending introduction without approving a stale version or losing the post', function () {
            $this->withSession(['marketplace_identity' => $this->other->id])->post($this->storyRoute, [...$this->intro, 'body' => 'Meet Clay Studio this Saturday.'])->assertRedirect();
            $entry = CommunityEntry::sole();
            $this->event->makers()->detach($this->maker->id);
            $mine = $this->community.'/mine';
            $edit = $this->storyRoute.'?revise='.$entry->id;
            $capture = function ($response, string $name) {
                if (getenv('STORY_REPAIR_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/repair-'.$name.'.html', $response->getContent());
                }
            };
            if (getenv('STORY_REPAIR_FIXTURES')) {
                $this->withVite();
                config(['marketplace.basket_design_preview' => true]);
            }
            $pending = $this->get($mine)->assertOk();
            $capture($pending, 'pending');
            $pending->assertSeeText('Fix post')->assertSee($edit)->assertSeeText('This maker is no longer confirmed.');
            $this->actingAs($this->operator)->get($this->review)->assertOk()->assertSeeText('This maker is no longer confirmed.')->assertDontSee('value="approve"', false);
            $this->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertConflict();
            $form = $this->get($edit)->assertOk()->assertSeeText('Meet Clay Studio this Saturday.')->assertSeeText('Save for review')->assertDontSee('Private booth notes');
            $capture($form, 'form');
            $changes = [...$this->note, 'edit_entry' => $entry->id, 'story_version' => 0, 'story_format' => 'update', 'body' => 'The market opens at ten.'];
            $this->post($this->storyRoute, $changes)->assertRedirect($mine);
            $capture($this->get($mine)->assertOk()->assertSeeText('Edit post')->assertDontSeeText('Fix post'), 'saved');
            $this->post($this->storyRoute, $changes)->assertRedirect($mine);
            $this->post($this->storyRoute, [...$changes, 'body' => 'Old edit'])->assertConflict();
            foreach (['approve', 'reject'] as $action) {
                $this->post($this->review.'/'.$entry->id, ['action' => $action, 'story_version' => 0])->assertConflict();
            }
            expect(CommunityEntry::sole()->body)->toBe($changes['body'])->and($entry->refresh()->status)->toBe('pending');
            $this->post($this->review.'/'.$entry->id, ['action' => 'approve', 'story_version' => 1])->assertRedirect();
            $this->get($edit)->assertNotFound();
            $this->post($this->storyRoute, [...$changes, 'story_version' => 1])->assertNotFound();
            $this->get($this->community.'/posts/'.$entry->id)->assertOk()->assertSeeText($changes['body'])->assertDontSeeText('Meet Clay Studio');
        });

        it('protects a pending studio photo and isolates edits between shops and their owners', function () {
            $post = [...$this->journal, 'body' => 'Kiln day', 'alt' => 'Clay bowl', 'photo' => UploadedFile::fake()->image('bowl.png', 50, 50)];
            $this->post($this->compose, $post)->assertRedirect();
            $entry = CommunityEntry::sole();
            $original = CommunityPhoto::sole()->jpeg;
            $edit = $this->compose.'?revise='.$entry->id;
            $this->listing->update(['stock_quantity' => 0]);
            $this->get($this->community.'/mine')->assertOk()->assertSeeText('Fix post')->assertSeeText('This product is unavailable.', false);
            $this->get($edit)->assertOk()->assertSee('Inside the kiln')->assertSee('Clay bowl')->assertSee('Kiln day')->assertDontSee('Breakfast bowl');
            $repair = [...$this->journal, 'product' => '', 'edit_entry' => $entry->id, 'story_version' => 0, 'body' => 'New bowl'];
            $otherShop = Maker::create(['slug' => 'other', 'name' => 'Other studio', 'city' => 'Easley', 'story' => 'Other pots', 'status' => 'approved']);
            $this->shopper->memberships()->create(['maker_id' => $otherShop->id, 'role' => 'owner', 'active' => true]);
            $otherRoute = $this->market.'/maker/'.$otherShop->id.'/update';
            $this->get($otherRoute.'?revise='.$entry->id)->assertNotFound();
            $this->post($otherRoute, [...$repair, 'market' => null])->assertNotFound();
            $this->post($this->compose, [...$repair, 'photo' => UploadedFile::fake()->image('new.png')])->assertSessionHasErrors('photo');
            $this->post($this->compose, $repair)->assertRedirect($this->community.'/mine');
            expect(CommunityPhoto::sole()->jpeg)->toBe($original)->and($entry->refresh()->story_context)->not->toHaveKey('product');
            $this->membership->update(['active' => false]);
            $this->get($this->community.'/mine')->assertOk()->assertDontSeeText('Edit post');
            $this->other->memberships()->create(['maker_id' => $this->maker->id, 'role' => 'owner', 'active' => true]);
            $this->withSession(['marketplace_identity' => $this->other->id])->get($edit)->assertNotFound();
            $this->post($this->compose, [...$repair, 'story_version' => 1])->assertNotFound();
        });

        it('converts a delayed introduction into a recap without publishing an old booth', function () {
            $this->withSession(['marketplace_identity' => $this->other->id])->post($this->storyRoute, $this->intro)->assertRedirect();
            $entry = CommunityEntry::sole();
            $this->travel(3)->days();
            $this->get($this->community.'/mine')->assertOk()->assertSeeText('Share a recap instead.');
            $this->get($this->storyRoute.'?revise='.$entry->id)->assertOk()->assertSee('value="recap"', false)->assertDontSee('Booth B4');
            $this->post($this->storyRoute, [...$this->intro, 'story_format' => 'recap', 'story_version' => 0, 'edit_entry' => $entry->id, 'body' => 'What a weekend!'])->assertRedirect();
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve', 'story_version' => 1])->assertRedirect();
            $this->get($this->community.'/posts/'.$entry->id)->assertOk()->assertSeeText('Market recap')->assertSeeText('What a weekend!')->assertDontSee('Booth B4');
        });

        it('keeps a studio journal private through review then links current products, dates and booths', function () {
            foreach (['/community', '/stories'] as $page) {
                $this->get($this->market.$page)->assertOk()->assertSee($this->compose);
            }
            $this->get($this->compose)->assertOk()->assertSeeText('Breakfast bowl')->assertSeeText('Studio journal')->assertDontSee('Private booth notes');
            $this->post($this->compose, [...$this->journal, 'heading' => ''])->assertSessionHasErrors('heading');
            $this->post($this->compose, [...$this->journal, 'story_format' => 'update'])->assertSessionHasErrors('body');
            $journal = [...$this->journal, 'photo' => UploadedFile::fake()->image('post-photo.jpg', 520, 620), 'alt' => 'A bowl on the wheel'];
            $this->post($this->compose, [...$journal, 'actor' => 'customer', 'circle_id' => 99])->assertRedirect($this->community.'/mine');
            $this->get($this->community.'/mine')->assertOk()->assertSeeText('Pending review')->assertSeeText('Inside the kiln');
            $this->post($this->compose, $journal)->assertRedirect($this->community.'/mine');
            $this->post($this->compose, [...$journal, 'heading' => 'Different post'])->assertConflict();
            $entry = CommunityEntry::sole();
            expect($entry->maker_id)->toBe($this->maker->id)->and($entry->status)->toBe('pending')->and($entry->body)->not->toContain('Booth', 'https://');
            $thread = $this->community.'/posts/'.$entry->id;
            $photoUrl = $this->community.'/entries/'.$entry->id.'/photo';
            $this->withSession(['marketplace_identity' => $this->other->id])->get($thread)->assertNotFound();
            $this->get($photoUrl)->assertNotFound();
            $this->get($this->market.'/stories')->assertDontSeeText('Inside the kiln');
            $this->actingAs($this->operator)->get($this->review)->assertOk()->assertSeeText('Inside the kiln')->assertSeeText('Breakfast bowl');
            $this->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $this->get($this->market.'/stories')->assertOk()->assertSeeText('Read journal')->assertDontSeeText('The very last line.');
            $this->get($thread)->assertOk()->assertSeeText('The very last line.')->assertSeeText('Booth B4')->assertSeeText('Breakfast bowl')->assertSee('/products/breakfast-bowl')->assertDontSee('Private booth notes')->assertSee('alt="A bowl on the wheel"', false);
            $photo = $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            expect(array_slice(getimagesizefromstring($photo->getContent()), 0, 2))->toBe([520, 620]);
            $this->event->makers()->updateExistingPivot($this->maker->id, ['booth' => '9']);
            $this->listing->update(['stock_quantity' => 0]);
            $this->get($thread)->assertOk()->assertSeeText('Booth 9')->assertDontSeeText('Booth B4')->assertDontSeeText('Breakfast bowl');
            $this->event->update(['status' => 'cancelled']);
            $this->get($thread)->assertOk()->assertDontSeeText('Market details')->assertDontSeeText('Booth 9');
        });

        it('links only the makers own published video revision and keeps the post when it changes', function () {
            config(['marketplace.basket_design_preview' => true]);
            $disk = Storage::fake('marketplace_video');
            $make = function (string $title, array $fields = []) use ($disk) {
                $file = 'render/'.Str::slug($title).'.mp4';
                $disk->put($file, 'isolated video fixture');
                $disk->put($file.'.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));

                return MakerVideo::create([...[
                    'maker_id' => $this->maker->id, 'title' => $title, 'format' => 'short', 'source_path' => 'raw/'.$file,
                    'source_type' => 'video/mp4', 'render_path' => $file, 'status' => 'approved', 'publish_at' => now(), 'revision' => 2,
                ], ...$fields]);
            };
            $capture = function ($page, string $name) {
                if (getenv('STORY_VIDEO_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/story-video-'.$name.'.html', $page->getContent());
                }
            };
            if (getenv('STORY_VIDEO_FIXTURES')) {
                $this->withVite();
                $capture($this->get($this->compose)->assertOk()->assertDontSeeText('Link a video'), 'before');
            }
            $clip = $make('Glazing the breakfast bowl');
            $film = $make('From clay to kiln', ['format' => 'long']);
            $later = $make('Scheduled clip', ['publish_at' => now()->addDay()]);
            $draft = $make('Private clip', ['status' => 'draft']);
            $missing = $make('Missing render', ['render_path' => 'render/missing.mp4']);
            $outside = Maker::create(['slug' => 'other-kiln', 'name' => 'Other Kiln', 'city' => 'Easley', 'story' => 'Local clay.', 'status' => 'approved']);
            $foreign = $make('Other shop clip', ['maker_id' => $outside->id]);
            $unlisted = $make('Unlisted clip', ['status' => 'unlisted']);
            $page = $this->get($this->compose)->assertOk()->assertSeeText('Glazing the breakfast bowl')->assertSeeText('From clay to kiln');
            $capture($page, 'editor');
            foreach ([$later, $draft, $missing, $foreign, $unlisted] as $unavailable) {
                $page->assertDontSeeText($unavailable->title);
                $this->post($this->compose, [...$this->journal, 'video_ref' => $unavailable->id.':2'])->assertSessionHasErrors('video_ref');
            }
            $this->post($this->compose, [...$this->journal, 'video_ref' => $clip->id.':1'])->assertSessionHasErrors('video_ref');
            $this->post($this->compose, [...$this->journal, 'video_ref' => 'https://outside.test/film'])->assertSessionHasErrors('video_ref');
            expect(CommunityEntry::count())->toBe(0);
            $story = [...$this->journal, 'video_ref' => $clip->id.':2',
                'body' => 'I dip each breakfast bowl twice before it goes into the kiln. The oatmeal glaze comes out a little different every time.'];
            $this->post($this->compose, $story)->assertRedirect($this->community.'/mine');
            $this->post($this->compose, $story)->assertRedirect($this->community.'/mine');
            $post = CommunityEntry::sole();
            $thread = $this->community.'/posts/'.$post->id;
            $short = $this->market.'/watch/'.$clip->id.'?story_revision=2';
            expect($post->story_context['video_ref'])->toBe($clip->id.':2');
            $this->withSession(['marketplace_identity' => $this->other->id])->get($thread)->assertNotFound();
            $this->actingAs($this->operator)->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertRedirect();
            session()->forget('status');
            $capture($this->get($thread)->assertOk()->assertSee($short)->assertSeeText('Watch clip')
                ->assertSeeText('Breakfast bowl')->assertSeeText('Booth B4'), 'post');
            $capture($this->get($this->market.'/stories')->assertOk()->assertSee($short), 'feed');
            $capture($this->get($short)->assertOk()->assertSee('data-clips')->assertSeeText($clip->title), 'short');
            $poster = $this->market.'/watch/'.$clip->id.'/poster.jpg?story_revision=2';
            $this->get($poster)->assertOk();
            $this->withSession(['marketplace_identity' => $this->shopper->id]);
            $this->post($this->compose, [...$story, 'story_format' => 'update', 'body' => 'A tour of our kiln.', 'request_key' => (string) Str::uuid(),
                'video_ref' => $film->id.':2'])->assertRedirect();
            $waiting = CommunityEntry::latest('id')->firstOrFail();
            expect($waiting->status)->toBe('pending');
            $film->update(['revision' => 3]);
            $this->post($this->review.'/'.$waiting->id, ['action' => 'approve'])->assertConflict();
            $this->get($this->compose.'?revise='.$waiting->id)->assertOk()->assertSeeText('Video unavailable');
            $repair = ['request_key' => $waiting->request_key, 'edit_entry' => $waiting->id, 'story_version' => 0,
                'story_format' => 'update', 'body' => 'A tour of our kiln.'];
            $this->post($this->compose, [...$story, ...$repair, 'video_ref' => $film->id.':3'])->assertRedirect();
            $this->post($this->review.'/'.$waiting->id, ['action' => 'approve', 'story_version' => 1])->assertRedirect();
            $long = $this->market.'/watch/'.$film->id.'?story_revision=3';
            $capture($this->get($this->community.'/posts/'.$waiting->id)->assertOk()->assertSee($long)->assertSeeText('Watch video'), 'long-post');
            $capture($this->get($long)->assertOk()->assertSeeText($film->title), 'long');
            $clip->update(['revision' => 3]);
            $capture($this->get($thread)->assertOk()->assertSeeText('The oatmeal glaze comes out a little different every time.')
                ->assertDontSee($short)->assertDontSeeText('Watch clip'), 'withdrawn');
            $this->get($short)->assertNotFound();
            $this->get($poster)->assertNotFound();
        });

        it('keeps the featured Shopify option with its maker, photo and current price from draft through reopening', function () {
            Http::fake();
            $tenant = \App\Models\Tenant::create(['name' => 'Clay shop', 'slug' => 'clay-shop']);
            $this->maker->update(['tenant_id' => $tenant->id]);
            $shop = \App\Models\ShopifyStore::create(['tenant_id' => $tenant->id, 'shop_domain' => 'clay.myshopify.com',
                'store_key' => 'clay', 'store_role' => 'retail', 'installed_at' => now(), 'access_token' => 'synthetic']);
            $make = function (string $finish, int $id) use ($shop) {
                return \App\Models\Marketplace\ChannelVariant::create(['maker_id' => $this->maker->id, 'shopify_store_id' => $shop->id,
                    'shop_domain' => $shop->shop_domain, 'product_id' => '100024', 'variant_id' => (string) $id, 'inventory_item_id' => '7'.$id,
                    'title' => 'Stoneware cup', 'checked_at' => now(), 'visible' => true,
                    'snapshot' => ['option' => $finish, 'price_cents' => 2400, 'available' => true,
                        'stock' => 73381, 'photo' => '/images/marketplace/categories/ceramics.jpg']]);
            };
            $cup = $make('Oat', 926171);
            $other = $make('Moss', 926172);
            $other->update(['snapshot' => [...$other->snapshot, 'price_cents' => 2800]]);
            $stale = $make('Old glaze', 926173);
            $stale->update(['checked_at' => now()->subHours(2)]);
            $hidden = $make('Hidden finish', 926174);
            $hidden->update(['visible' => false]);
            $sold = $make('Sold finish', 926175);
            $sold->update(['snapshot' => [...$sold->snapshot, 'available' => false]]);
            $foreign = $make('Other shop finish', 926176);
            $seller = Maker::create(['slug' => 'elsewhere', 'name' => 'Other shop', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Other pots']);
            $foreign->update(['maker_id' => $seller->id]);
            $capture = function ($response, string $name) {
                if (getenv('STORY_PRODUCT_FIXTURES')) {
                    $dir = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
                    file_put_contents($dir.'/story-product-'.$name.'.html', $response->getContent());
                }
            };
            if (getenv('STORY_PRODUCT_FIXTURES')) {
                $this->withVite();
                config(['marketplace.basket_design_preview' => true]);
            }
            $editor = $this->get($this->compose)->assertOk();
            $capture($editor, 'editor');
            $post = [...$this->note, 'story_format' => 'update', 'body' => 'Oat glaze is back from the kiln.', 'product' => 'selection:'.$cup->id];
            $this->post($this->compose, [...$post, 'product' => null, 'request_key' => (string) Str::uuid()])->assertRedirect();
            $plain = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$plain->id, ['action' => 'approve'])->assertRedirect();
            $capture($this->get($this->community.'/posts/'.$plain->id)->assertOk(), 'plain');
            $editor->assertSeeText('Stoneware cup · Oat')->assertSeeText('Stoneware cup · Moss')->assertSeeText('Breakfast bowl')
                ->assertDontSee('926171')->assertDontSee('73381')->assertDontSee('clay.myshopify.com');
            foreach ([$foreign, $hidden, $sold, $stale] as $invalid) {
                $editor->assertDontSee($invalid->snapshot['option']);
                $this->post($this->compose, [...$post, 'product' => 'selection:'.$invalid->id])->assertSessionHasErrors('product');
            }
            $this->post($this->compose, $post)->assertRedirect($this->community.'/mine');
            $this->post($this->compose, $post)->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::where('status', 'pending')->sole();
            expect($entry->story_context)->toBe(['format' => 'update', 'product' => $post['product']]);
            $review = $this->review.'/'.$entry->id;
            $thread = $this->community.'/posts/'.$entry->id;
            $url = $this->market.'/shop/store/'.$cup->id;
            $this->get($this->compose.'?revise='.$entry->id)->assertSee('value="'.$post['product'].'" selected', false);
            $cup->update(['snapshot' => [...$cup->snapshot, 'available' => false]]);
            $this->post($review, ['action' => 'approve'])->assertConflict();
            $this->get($this->community.'/mine')->assertSeeText('Fix post');
            $this->get($thread)->assertNotFound();
            $cup->update(['snapshot' => [...$cup->snapshot, 'available' => true, 'price_cents' => 2600]]);
            $this->post($review, ['action' => 'approve'])->assertRedirect();
            $this->get($this->community.'/mine')->assertOk();
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $storyUrl = $url.'?story='.$entry->id;
            $public = $this->get($thread)->assertOk()->assertSee($storyUrl)->assertSeeText('Stoneware cup · Oat')
                ->assertSeeText('$26.00')->assertDontSeeText('$24.00')->assertDontSee('926171')->assertDontSee('73381')
                ->assertDontSee('clay.myshopify.com')->assertDontSeeText('Moss');
            $capture($public, 'post');
            $this->get($this->market.'/stories')->assertSee($storyUrl);
            $catalog = $this->mock(\App\Services\Marketplace\ShopifySelectedCatalog::class);
            $this->get($url.'?story='.$plain->id)->assertNotFound();
            $catalog->shouldReceive('refresh')->once()->with($cup->id);
            $capture($this->get($storyUrl)->assertOk()->assertSeeText('Oat')->assertSeeText('$26.00'), 'item');
            $catalog->shouldReceive('refresh')->once()->with($cup->id)->andReturnUsing(function () use ($cup) {
                $cup->update(['snapshot' => [...$cup->snapshot, 'available' => false]]);
            });
            $this->get($storyUrl)->assertRedirect($thread);
            $unavailable = $this->get($thread)->assertOk()->assertDontSee($url)->assertDontSeeText('Moss')
                ->assertSeeText($post['body'])->assertSeeText('Shop Clay Studio');
            $capture($unavailable, 'unavailable');
            $cup->update(['visible' => false]);
            $this->get($storyUrl)->assertRedirect($thread);
            $this->get($url)->assertNotFound();
            $this->get($thread)->assertDontSee($url)->assertDontSeeText('$26.00');
            $cup->update(['visible' => true, 'snapshot' => [...$cup->snapshot, 'available' => true]]);
            $shop->update(['installed_at' => null]);
            $this->get($thread)->assertDontSee($url)->assertDontSeeText('Stoneware cup');
            Http::assertNothingSent();
        });

        it('rejects foreign products, revoked links and invalid stock before publishing', function () {
            $second = Maker::create(['slug' => 'river', 'name' => 'River', 'story' => 'Glass', 'city' => 'Greenville', 'status' => 'approved']);
            $this->listing->update(['maker_id' => $second->id]);
            $this->post($this->compose, $this->journal)->assertSessionHasErrors('product');
            $this->listing->update(['maker_id' => $this->maker->id, 'stock_quantity' => 0]);
            $this->post($this->compose, $this->journal)->assertSessionHasErrors('product');
            $this->listing->update(['stock_quantity' => 1]);
            $this->post($this->compose, [...$this->journal, 'product' => 'https://outside.test'])->assertSessionHasErrors('product');
            $this->post($this->compose, $this->journal)->assertRedirect($this->community.'/mine');
            $review = $this->review.'/'.CommunityEntry::sole()->id;
            $this->listing->update(['stock_quantity' => 0]);
            $this->actingAs($this->operator)->post($review, ['action' => 'approve'])->assertConflict();
            $this->listing->update(['stock_quantity' => 1]);
            $this->event->update(['status' => 'cancelled']);
            $this->post($review, ['action' => 'approve'])->assertConflict();
            $this->event->update(['status' => 'published']);
            $this->event->makers()->detach($this->maker->id);
            $this->post($review, ['action' => 'approve'])->assertConflict();
            expect(CommunityEntry::sole()->status)->toBe('pending');
        });

        it('replaces stale market directions across the post and photo viewer', function (string $scenario) {
            config(['marketplace.basket_design_preview' => true]);
            if (getenv('STORY_DATE_FIXTURES')) {
                $this->withVite();
            }
            $capture = function (string $name, $page) use ($scenario): void {
                if (getenv('STORY_DATE_FIXTURES')) {
                    $directory = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
                    file_put_contents($directory.'/story-date-'.$scenario.'-'.$name.'.html', $page->getContent());
                }
            };
            $organizer = str_starts_with($scenario, 'organizer-');
            $editor = $organizer ? $this->storyRoute : $this->compose;
            if ($organizer) {
                $this->withSession(['marketplace_identity' => $this->other->id]);
            }
            $invitation = 'See you at the old market entrance.';
            $story = $organizer ? $this->intro : [...$this->note, 'story_format' => 'update', 'market' => $this->event->id];
            $this->post($editor, [...$story, 'body' => $invitation, 'alt' => 'Handmade bowls',
                'photo' => UploadedFile::fake()->image('bowls.png', 70, 70)])->assertRedirect();
            $entry = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $this->withSession(['marketplace_identity' => $organizer ? $this->shopper->id : $this->other->id]);
            $thread = $this->community.'/posts/'.$entry->id;
            $capture('confirmed', $this->get($thread)->assertOk()->assertSeeText('Find booth')->assertSeeText('Booth B4'));

            $replacement = null;
            if (str_ends_with($scenario, '-moved')) {
                $replacement = $this->event->replicate();
                $replacement->fill(['slug' => 'spring-market-current', 'name' => 'Spring Market at the library',
                    'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(4)])->save();
                $this->event->update(['superseded_by_market_id' => $replacement->id]);
            } elseif ($scenario === 'maker-removed') {
                $this->event->makers()->detach($this->maker->id);
            } elseif (str_ends_with($scenario, '-notice')) {
                app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$this->event->id, $this->event->id,
                    ['notice_text' => 'Closed for storms.', 'notice_type' => 'cancelled'], false);
            } else {
                $this->event->update(['status' => 'cancelled']);
            }
            if ($scenario === 'organizer-cancelled') {
                $this->get($thread)->assertNotFound();
                $this->getJson($this->community.'/entries/'.$entry->id)->assertNotFound();

                return;
            }
            [$title, $caption] = match (true) {
                $replacement !== null => ['Market details changed', 'Check the current listing for this market.'],
                $scenario === 'maker-removed' => ['Lineup changed', 'This maker is no longer listed for this date.'],
                default => ['Market canceled', 'This market date was canceled.'],
            };
            $post = $this->get($thread)->assertOk();
            $capture('changed', $post);
            $post->assertSeeText($title)->assertSeeText('Original post')->assertSeeText($invitation)
                ->assertDontSeeText('Find booth')->assertDontSeeText('Booth B4')->assertDontSee('Private booth notes');
            $this->getJson($this->community.'/entries/'.$entry->id)->assertOk()->assertJsonPath('caption', $caption);
            if ($replacement !== null) {
                $url = $this->market.'/markets/'.$replacement->slug;
                $post->assertSeeText('View current date')->assertSee($url, false)->assertDontSee($url.'?maker');
                $capture('replacement', $this->get($url)->assertOk()->assertSeeText($replacement->name));
                $replacement->update(['status' => 'draft', 'name' => 'Private replacement plan']);
                $this->get($thread)->assertOk()->assertSeeText($title)->assertDontSee($url, false)
                    ->assertDontSeeText('Private replacement plan');
                $this->getJson($this->community.'/entries/'.$entry->id)->assertOk()
                    ->assertJsonPath('caption', 'The updated market listing is unavailable.');
            } elseif (! str_ends_with($scenario, '-notice') && $scenario !== 'maker-removed') {
                $post->assertDontSeeText('Market details');
            }
            expect($entry->fresh()->body)->toBe($invitation)->and($entry->fresh()->status)->toBe('published');
        })->with(['maker-cancelled', 'organizer-cancelled', 'maker-notice', 'organizer-notice', 'maker-removed', 'maker-moved', 'organizer-moved']);

        it('retries the same photo once and refuses different files or shop identities', function () {
            $data = [...$this->note, 'body' => '', 'story_format' => 'update', 'alt' => 'Blue ceramic pot', 'photo' => UploadedFile::fake()->image('studio.png', 50, 50)];
            $this->post($this->compose, $data)->assertRedirect($this->community.'/mine');
            $this->post($this->compose, $data)->assertRedirect($this->community.'/mine');
            $this->post($this->compose, [...$data, 'photo' => UploadedFile::fake()->image('other.png', 10, 30)])->assertConflict();
            $second = Maker::create(['slug' => 'river', 'name' => 'River', 'city' => 'Easley', 'story' => 'Pottery', 'status' => 'approved']);
            $this->shopper->memberships()->create(['maker_id' => $second->id, 'role' => 'owner', 'active' => true]);
            $this->post($this->market.'/maker/'.$second->id.'/update', $data)->assertConflict();
            $entry = CommunityEntry::sole();
            expect($entry->photo->alt)->toBe('Blue ceramic pot')->and($entry->maker_id)->toBe($this->maker->id);
            $this->post($this->community.'/entries/'.$entry->id.'/withdraw')->assertRedirect();
            $this->post($this->compose, $data)->assertConflict();
        });

        it('honors an active cancellation on a still published date from drafts through the public lineup', function () {
            if (getenv('INTRO_FIXTURES')) {
                $this->withVite();
                config(['marketplace.basket_design_preview' => true]);
            }
            $capture = function ($page, string $name) {
                if (getenv('INTRO_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/intro-'.$name.'.html', $page->getContent());
                }
            };
            $this->post($this->compose, [...$this->journal, 'body' => 'Meet us at the market.'])->assertRedirect();
            $journal = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$journal->id, ['action' => 'approve'])->assertRedirect();
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $start = $this->storyRoute.'?introduce='.$this->maker->id;
            $this->get($start)->assertOk()->assertSeeText('Booth B4');
            $post = [...$this->intro, 'body' => 'Meet Clay Studio this Saturday.'];
            $this->post($this->storyRoute, $post)->assertRedirect();
            $intro = CommunityEntry::where('actor_kind', 'market')->sole();
            $this->post($this->review.'/'.$intro->id, ['action' => 'approve'])->assertRedirect();
            $this->post($this->storyRoute, [...$post, 'request_key' => (string) Str::uuid()])->assertRedirect();
            $pending = CommunityEntry::where('status', 'pending')->sole();
            $date = $this->event->id;
            $notice = app(\App\Services\Marketplace\MarketNotices::class);
            $notice->save('market:'.$date, $date, ['notice_type' => 'cancelled', 'notice_text' => 'Rain has closed the field.'], false);

            $thread = $this->community.'/posts/'.$intro->id;
            $dashboard = $this->get($this->market.'/organizer?date='.$date)->assertOk();
            $form = $this->get($start)->assertOk();
            $update = $this->get($this->storyRoute)->assertOk();
            $capture($dashboard, 'closed-desk');
            $capture($form, 'closed-editor');
            $capture($update, 'closed-update');
            $this->withSession(['marketplace_identity' => null]);
            $shopper = $this->get($thread)->assertOk();
            $details = $this->get($this->market.'/markets/spring-market')->assertOk();
            $capture($shopper, 'closed-post');
            $capture($details, 'closed-event');
            $shopper->assertSeeText('Market canceled')->assertDontSeeText('Booth B4')->assertDontSeeText('Visit maker')
                ->assertDontSeeText('Meet a maker')->assertSeeText('Original post');
            $details->assertSeeText('Rain has closed the field.');
            $dashboard->assertSeeText('Canceled')->assertSeeText('Post update')->assertDontSee($start);
            $form->assertSeeText('Market canceled')->assertDontSeeText('Booth B4')->assertDontSeeText('Submit for review');
            $update->assertSeeText('Market canceled')->assertDontSeeText('Meet a maker')->assertDontSeeText('Booth B4');
            $this->get($this->community.'/posts/'.$journal->id)->assertSeeText('Market canceled')
                ->assertSeeText('Breakfast bowl')->assertDontSeeText('Booth B4');
            $this->get($this->market.'/stories')->assertSeeText('Market canceled')->assertDontSeeText('Booth B4');
            CommunityPhoto::create(['entry_id' => $intro->id, 'alt' => 'A blue plate', 'jpeg' => base64_encode('fixture')]);
            $this->getJson($this->community.'/entries/'.$intro->id)->assertOk()->assertJsonPath('caption', 'This market date was canceled.');
            $this->post($this->review.'/'.$pending->id, ['action' => 'approve'])->assertConflict();
            expect($pending->fresh()->status)->toBe('pending');
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $this->post($this->storyRoute, [...$post, 'request_key' => (string) Str::uuid()])->assertSessionHasErrors('story_format');
            $this->get($this->community.'/mine')->assertSeeText('This market was canceled. Share a market update instead.');
            $this->post($this->storyRoute, [...$this->note, 'story_format' => 'update', 'request_key' => (string) Str::uuid(),
                'body' => 'We will announce a new date soon.'])->assertRedirect($this->community.'/mine');
            $this->withSession(['marketplace_identity' => $this->shopper->id]);
            $this->get($this->compose)->assertDontSeeText('Booth B4');
            $this->post($this->compose, [...$this->journal, 'request_key' => (string) Str::uuid()])->assertSessionHasErrors('market');
            $notice->save('market:'.$date, $date, ['notice_type' => 'weather', 'notice_text' => 'Bring a jacket.'], false);
            $this->event->makers()->updateExistingPivot($this->maker->id, ['booth' => 'C7']);
            $this->get($thread)->assertSeeText('Booth C7')->assertSeeText('Visit maker')->assertDontSeeText('Market canceled');
            $this->get($this->compose.'?market='.$date)->assertSeeText('Booth C7');
            $this->post($this->review.'/'.$pending->id, ['action' => 'approve'])->assertRedirect();
        });

        it('keeps a lasting cancellation in the feed after closing and prevents a recap from a stale editor', function () {
            $this->withSession(['marketplace_identity' => $this->other->id])
                ->post($this->storyRoute, $this->intro)->assertRedirect();
            $post = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertRedirect();
            $id = $this->event->id;
            app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$id, $id, [
                'notice_type' => 'cancelled', 'notice_text' => 'Closed for storms.', 'notice_keep_closed' => true,
            ], false);
            $this->travel(4)->days();
            $this->get($this->market.'/stories')->assertSeeText('Market canceled')->assertDontSeeText('Booth B4');
            $this->get($this->community.'/posts/'.$post->id)->assertSeeText('Market canceled')->assertDontSeeText('Visit maker');
            $this->get($this->storyRoute)->assertOk()->assertSeeText('This market date was canceled.')->assertDontSeeText('Submit for review');
            $this->post($this->storyRoute, [...$this->intro, 'request_key' => (string) Str::uuid(), 'story_format' => 'recap'])
                ->assertSessionHasErrors('story_format');
            expect(CommunityEntry::count())->toBe(1);
        });

        it('keeps venue cancellations on the intended date and restores the current lineup on expiry', function () {
            $other = $this->event->replicate();
            $other->fill(['slug' => 'spring-market-two', 'starts_at' => now()->addDays(9), 'ends_at' => now()->addDays(9)->addHours(4)])->save();
            $other->makers()->attach($this->maker->id, ['status' => 'approved', 'booth' => 'D5']);
            $venue = \App\Services\Marketplace\TravelersRest::VENUE;
            foreach ([$this->event, $other] as $event) {
                $event->source()->create(['source_key' => 'fixture:studio-'.$event->id, 'source_url' => 'https://example.test/market',
                    'venue_slug' => $venue, 'verified_on' => today(), 'content_hash' => hash('sha256', 'sample')]);
            }
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $this->post($this->storyRoute, $this->intro)->assertRedirect();
            $first = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$first->id, ['action' => 'approve'])->assertRedirect();
            $notices = app(\App\Services\Marketplace\MarketNotices::class);
            $notices->save('market:'.$this->event->id, $this->event->id, ['notice_type' => 'weather', 'notice_text' => 'Cloudy.'], false);
            $notices->save('venue:'.$venue, 0, ['notice_type' => 'cancelled', 'notice_text' => 'Flooding.',
                'notice_for' => $this->event->id, 'notice_until' => today()->toDateString()], false);
            $thread = $this->community.'/posts/'.$first->id;
            $this->get($thread)->assertOk()->assertSeeText('Market canceled')->assertDontSeeText('Booth B4');
            $this->withSession(['marketplace_identity' => $this->shopper->id]);
            $this->get($this->compose.'?market='.$other->id)->assertOk()->assertSeeText('Booth D5')->assertDontSee('Booth B4');
            $this->post($this->compose, [...$this->journal, 'market' => $other->id])->assertRedirect($this->community.'/mine');
            $this->travel(1)->day();
            $this->get($thread)->assertOk()->assertSeeText('Booth B4')->assertDontSeeText('Market canceled');
        });

        it('limits maker introductions to approved organizers and confirmed booths', function () {
            $capture = function ($response, string $name) {
                if (getenv('INTRO_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/intro-'.$name.'.html', $response->getContent());
                }
            };
            if (getenv('INTRO_FIXTURES')) {
                $this->withVite();
                config(['marketplace.basket_design_preview' => true]);
            }
            $this->get($this->storyRoute)->assertForbidden();
            $this->post($this->storyRoute, $this->intro)->assertForbidden();
            $this->withSession(['marketplace_identity' => $this->other->id])->get($this->storyRoute)
                ->assertOk()->assertSeeText('Meet a maker')->assertSeeText('Clay Studio')->assertDontSee('Private booth notes');
            $start = $this->storyRoute.'?introduce='.$this->maker->id;
            $dashboard = $this->get($this->market.'/organizer?date='.$this->event->id)->assertOk();
            $capture($dashboard, 'roster');
            $form = $this->get($start)->assertOk();
            $capture($form, 'form');
            $dashboard->assertSee($start)->assertSee('Introduce Clay Studio');
            $form->assertSeeText('Clay Studio')->assertSeeText('Booth B4')->assertDontSee('Private booth notes')
                ->assertSee('name="vendor" value="'.$this->maker->id.'"', false)
                ->assertSee('-introduce-'.$this->maker->id)->assertDontSeeText('Choose a maker');
            foreach (['/community', '/stories', '/market-feed', '/organizer?date='.$this->event->id] as $page) {
                $this->get($this->market.$page)->assertOk()->assertSee($this->storyRoute);
            }
            $this->post($this->storyRoute, [...$this->intro, 'story_format' => 'recap'])->assertSessionHasErrors('story_format');
            $this->post($this->storyRoute, [...$this->intro, 'vendor' => null])->assertSessionHasErrors('vendor');
            $this->post($this->storyRoute, [...$this->intro, 'vendor' => 999])->assertSessionHasErrors('vendor');
            $this->post($this->storyRoute, [...$this->intro, 'body' => 'Clay Studio is bringing a new series of breakfast bowls.', 'actor' => 'maker:'.$this->maker->id, 'feature_consent' => 1])->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::sole();
            expect($entry->actor_kind)->toBe('market')->and($entry->market_id)->toBe($this->event->id);
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $thread = $this->community.'/posts/'.$entry->id;
            $this->get($thread)->assertOk();
            $capture($this->get($thread)->assertOk(), 'post');
            $this->get($thread)->assertSee('/images/marketplace/categories/ceramics.jpg')->assertDontSeeText('Lineup changed');
            $this->get($thread)->assertOk()->assertSeeText('Meet a maker')->assertSeeText('Visit maker')->assertSeeText('Booth B4')->assertDontSee('Private booth notes');
            $this->event->makers()->detach($this->maker->id);
            $capture($this->get($thread)->assertOk(), 'changed');
            $unavailable = $this->get($start)->assertOk()->assertSeeText('This maker is no longer confirmed.')
                ->assertDontSeeText('Submit for review')->assertDontSeeText('Clay Studio');
            $capture($unavailable, 'unavailable');
            $this->get($thread)->assertSeeText('Lineup changed')->assertSeeText('Market details')
                ->assertSeeText('Original post')->assertSeeText($entry->body)->assertDontSeeText('Meet a maker');
            CommunityPhoto::create(['entry_id' => $entry->id, 'alt' => 'A blue plate', 'jpeg' => base64_encode('fixture')]);
            $this->getJson($this->community.'/entries/'.$entry->id)->assertOk()
                ->assertJsonPath('caption', 'This maker is no longer listed for this date.');
            $this->get($thread)->assertOk()->assertDontSeeText('Visit maker')->assertDontSeeText('Booth B4');
            $this->post($this->storyRoute, $this->intro)->assertSessionHasErrors('vendor');
            $this->event->update(['status' => 'cancelled']);
            $this->get($this->storyRoute)->assertNotFound();
            $this->get($thread)->assertNotFound();
        });

        it('keeps the roster shortcut scoped to this date and the original maker on revision', function () {
            $start = $this->storyRoute.'?introduce='.$this->maker->id;
            $this->get($start)->assertForbidden();
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $other = Maker::create(['slug' => 'loom', 'name' => 'Loom Works', 'city' => 'Easley', 'story' => 'Towels', 'status' => 'approved']);
            $this->event->makers()->attach($other->id, ['status' => 'invited']);
            $otherLink = $this->storyRoute.'?introduce='.$other->id;
            $this->get($otherLink)->assertOk()->assertSeeText('Choose another maker')->assertDontSee('Loom Works');
            $this->get($this->market.'/organizer?date='.$this->event->id)->assertSee($start)->assertDontSee($otherLink);
            $this->event->makers()->updateExistingPivot($other->id, ['status' => 'approved']);
            $this->post($this->storyRoute, $this->intro)->assertRedirect();
            $this->get($otherLink.'&revise='.CommunityEntry::sole()->id)->assertOk()
                ->assertSee('value="'.$this->maker->id.'" selected', false)->assertDontSee('-introduce-');
            $this->travel(3)->days();
            $this->get($start)->assertOk()->assertSeeText('Write a recap')->assertDontSeeText('Submit for review')->assertDontSee('Booth B4');
        });

        it('lets an organizer correct a pending introduction when the market is canceled', function () {
            if (getenv('BOOTH_LINK_FIXTURES')) {
                $this->withVite();
                config(['marketplace.basket_design_preview' => true]);
            }
            $this->withSession(['marketplace_identity' => $this->other->id])
                ->post($this->storyRoute, $this->intro)->assertRedirect();
            $entry = CommunityEntry::sole();
            app(\App\Services\Marketplace\MarketNotices::class)
                ->save('market:'.$this->event->id, $this->event->id, ['notice_text' => 'Closed for storms.', 'notice_type' => 'cancelled'], false);

            $this->get($this->storyRoute.'?introduce='.$this->maker->id)->assertOk()
                ->assertSeeText('This market date was canceled.')->assertSeeText('Write a market update')->assertDontSeeText('Submit for review');
            $this->post($this->storyRoute, [...$this->intro, 'request_key' => (string) Str::uuid()])->assertSessionHasErrors('story_format');
            $mine = $this->get($this->community.'/mine')->assertOk()->assertSeeText('Fix post')->assertSeeText('Share a market update instead.');
            $review = $this->review.'/'.$entry->id;
            $this->actingAs($this->operator)->post($review, ['action' => 'approve'])->assertConflict();
            $editor = $this->get($this->storyRoute.'?revise='.$entry->id)->assertOk()->assertSeeText($entry->body)
                ->assertSee('name="story_format" value="update"', false)->assertDontSee('name="vendor"', false);
            if (getenv('BOOTH_LINK_FIXTURES')) {
                $path = storage_path('framework/testing/basket-review');
                \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                \Illuminate\Support\Facades\File::put($path.'/booth-link-cancelled-mine.html', $mine->getContent());
                \Illuminate\Support\Facades\File::put($path.'/booth-link-cancelled-editor.html', $editor->getContent());
            }

            $update = [...$this->intro, 'edit_entry' => $entry->id, 'story_version' => 0, 'story_format' => 'update',
                'body' => 'We will announce a new date soon.'];
            $this->post($this->storyRoute, $update)->assertRedirect($this->community.'/mine');
            expect(CommunityEntry::sole()->id)->toBe($entry->id);
            expect($entry->refresh()->story_context)->not->toHaveKey('vendor');
            $this->post($review, ['action' => 'approve', 'story_version' => 1])->assertRedirect();
            $this->withSession(['marketplace_identity' => $this->shopper->id])
                ->get($this->community.'/posts/'.$entry->id)->assertOk()
                ->assertSeeText('Market canceled')->assertSeeText($update['body'])->assertDontSeeText('Find booth');
        });

        it('lets a shopper find the latest confirmed booth from a published introduction', function () {
            config(['marketplace.basket_design_preview' => true]);
            \Illuminate\Support\Facades\Http::preventStrayRequests();
            $viewer = Identity::create(['email' => 'weekend-shopper@example.test', 'active' => true]);
            $first = Maker::create(['slug' => 'acorn-paper', 'name' => 'Acorn Paper', 'city' => 'Easley',
                'story' => 'Printed goods', 'status' => 'approved']);
            $this->event->makers()->attach($first->id, ['status' => 'approved', 'booth' => 'A2']);
            $capture = function ($page, string $name): void {
                if (getenv('BOOTH_LINK_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    \Illuminate\Support\Facades\File::put($path.'/booth-link-'.$name.'.html', $page->getContent());
                }
            };
            if (getenv('BOOTH_LINK_FIXTURES')) {
                $this->withVite();
            }

            $eventUrl = $this->market.route('marketplace.public.markets.show', $this->event->slug, absolute: false);
            $focusUrl = $eventUrl.'?maker='.$this->maker->slug;
            $boothLink = $focusUrl.'#directory';
            $assignment = $this->market.route('marketplace.public.organizer.participants', $this->event->id, absolute: false);
            $change = ['action' => 'booth', 'maker_id' => $this->maker->id, 'booth' => 'C12'];
            $this->withSession(['marketplace_identity' => $viewer->id])->post($assignment, $change)->assertNotFound();
            $this->withSession(['marketplace_identity' => $this->other->id])->post($this->storyRoute, $this->intro)
                ->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $thread = $this->community.'/posts/'.$entry->id;
            $this->withSession(['marketplace_identity' => $viewer->id]);
            $this->get($thread)->assertOk()->assertSeeText('Find booth')->assertSee($boothLink, false)->assertSeeText('Booth B4');
            $before = $this->get($eventUrl)->assertOk()->assertViewIs('marketplace.tr.directory');
            expect($before->viewData('makers')->pluck('name')->all())->toBe(['Acorn Paper', 'Clay Studio']);
            $capture($before, 'before');

            $this->withSession(['marketplace_identity' => $this->other->id])->post($assignment, $change)->assertRedirect();
            $this->withSession(['marketplace_identity' => $viewer->id, 'status' => null]);
            $after = $this->get($focusUrl)->assertOk()->assertDontSeeText('Booth B4')->assertDontSee('Private booth notes')
                ->assertDontSeeText('Market roster updated.');
            expect($after->viewData('makers')->first())->toMatchArray(['slug' => $this->maker->slug, 'sub' => 'Booth C12', 'focused' => true]);
            $capture($after, 'after');
            $capture($this->get($thread)->assertOk()->assertSeeText('Booth C12')->assertSee($boothLink, false)->assertDontSeeText('Booth B4'), 'post');
            expect($this->get($eventUrl.'?maker[]=cedar')->assertOk()->viewData('makers')->first()['slug'])->toBe($first->slug);
            $alias = $this->event->replicate()->fill(['slug' => 'original-spring-market', 'superseded_by_market_id' => $this->event->id]);
            $alias->save();
            $this->get(route('marketplace.public.markets.show', ['slug' => $alias->slug, 'maker' => $this->maker->slug]))
                ->assertMovedPermanently()->assertRedirect($focusUrl);

            $notice = app(\App\Services\Marketplace\MarketNotices::class);
            $notice->save('market:'.$this->event->id, $this->event->id, ['notice_text' => 'Closed for storms.', 'notice_type' => 'cancelled'], false);
            $cancelledPost = $this->get($thread)->assertOk()->assertSeeText('Market canceled')->assertSeeText('Original post')
                ->assertSeeText('Market details')->assertSee($eventUrl, false)->assertDontSee($boothLink, false)
                ->assertDontSeeText('Find booth')->assertDontSeeText('Visit maker')->assertDontSeeText('Booth C12');
            $capture($cancelledPost, 'cancelled-post');
            $cancelled = $this->get($focusUrl)->assertOk()->assertSeeText('Closed for storms.')->assertDontSeeText('Booth C12');
            $capture($this->get($eventUrl)->assertOk()->assertSeeText('Closed for storms.'), 'cancelled-date');
            expect($cancelled->viewData('makers')->first()['slug'])->toBe($first->slug);
            CommunityPhoto::create(['entry_id' => $entry->id, 'alt' => 'Clay Studio', 'jpeg' => base64_encode('fixture')]);
            $this->event->makers()->updateExistingPivot($this->maker->id, ['booth' => null]);
            $this->getJson($this->community.'/entries/'.$entry->id)->assertOk()
                ->assertJsonPath('caption', 'This market date was canceled.');
            $this->event->makers()->updateExistingPivot($this->maker->id, ['booth' => 'C12']);
            $notice->save('market:'.$this->event->id, $this->event->id, [], true);
            $this->get($thread)->assertOk()->assertSeeText('Find booth')->assertDontSeeText('Market canceled');

            \App\Models\Marketplace\MarketOrganizer::where('market_id', $this->event->id)->update(['status' => 'declined']);
            $fallback = $this->get($focusUrl)->assertOk()->assertViewIs('marketplace.market-event')
                ->assertSee('data-focused-maker', false)->assertSee('id="directory"', false)->assertSeeText('Booth C12');
            expect($fallback->viewData('roster')->first()->slug)->toBe($this->maker->slug);
            $this->event->makers()->detach($this->maker->id);
            $this->get($focusUrl)->assertOk()->assertDontSee('data-focused-maker')->assertDontSeeText('Booth C12');
            $this->get($thread)->assertOk()->assertDontSeeText('Find booth')->assertDontSee($boothLink, false);
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });

        it('takes a shopper from the past date to its approved recap and makers without offering expired pickup', function () {
            config(['marketplace.basket_design_preview' => true]);
            if (getenv('RECAP_FIXTURES')) {
                $this->withVite();
            }
            $render = function ($name, $response) {
                $response->assertOk();
                if (getenv('RECAP_FIXTURES')) {
                    $path = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                    file_put_contents($path.'/recap-'.$name.'.html', $response->getContent());
                }

                return $response;
            };
            $pickup = \App\Models\Marketplace\PickupLocation::create(['name' => 'Spring tent', 'address' => '10 Test Street',
                'instructions' => 'Look for the yellow tent.', 'active' => true, 'shopify_location_gid' => 'eb:pickup:77']);
            $weaver = Maker::create(['slug' => 'loom-and-pine', 'name' => 'Loom & Pine', 'city' => 'Easley', 'story' => 'Table linens', 'status' => 'approved']);
            $outsider = Maker::create(['slug' => 'other-date-studio', 'name' => 'Other Date Studio', 'city' => 'Easley', 'story' => 'Art prints', 'status' => 'approved']);
            $this->event->makers()->attach($weaver->id, ['status' => 'approved', 'booth' => 'F8']);
            $this->event->update(['pickup_location_id' => $pickup->id, 'pickup_cutoff_at' => $this->event->starts_at->copy()->subDay()]);
            $date = $this->market.'/markets/spring-market';
            $this->withSession(['marketplace_identity' => $this->other->id]);
            $this->get($date)->assertOk()->assertSeeText('Reserve for event pickup');
            $this->post($this->storyRoute, [...$this->intro, 'vendors' => [$weaver->id]])->assertSessionHasErrors('vendors');
            $this->travelTo($this->event->ends_at);
            $this->get($this->storyRoute)->assertOk()->assertSeeText('Market recap')->assertDontSeeText('Meet a maker');
            $this->post($this->storyRoute, $this->intro)->assertSessionHasErrors('story_format');
            $this->travel(1)->minute();
            $render('dashboard', $this->get($this->market.'/organizer?when=past&date='.$this->event->id))
                ->assertSeeText('Write a recap')->assertSee($this->storyRoute);
            $render('editor', $this->get($this->storyRoute))->assertSeeText('Loom & Pine')->assertDontSeeText('Other Date Studio');
            $post = [...$this->note, 'story_format' => 'recap', 'body' => 'Thanks for joining us at the pottery table.',
                'vendors' => [$this->maker->id, $weaver->id]];
            $this->post($this->storyRoute, [...$post, 'vendors' => [$this->maker->id, $outsider->id]])->assertSessionHasErrors('vendors');
            $this->post($this->storyRoute, [...$post, 'vendors' => [$weaver->id, $weaver->id]])->assertSessionHasErrors('vendors.1');
            $this->post($this->storyRoute, [...$post, 'vendors' => range(1, 5)])->assertSessionHasErrors('vendors');
            $this->post($this->storyRoute, $post)->assertRedirect($this->community.'/mine');
            $this->post($this->storyRoute, [...$post, 'vendors' => array_reverse($post['vendors'])])->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::sole();
            expect($entry->story_context['vendors'])->toBe($post['vendors']);
            $this->get($this->storyRoute.'?revise='.$entry->id)->assertOk()
                ->assertSee('value="'.$weaver->id.'" checked', false);
            $thread = $this->community.'/posts/'.$entry->id;
            $this->get($date)->assertOk()->assertDontSee($thread);
            $this->event->makers()->detach($weaver->id);
            $this->get($this->community.'/mine')->assertSeeText('A featured maker is no longer confirmed. Check your recap.');
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertConflict();
            $this->event->makers()->attach($weaver->id, ['status' => 'approved', 'booth' => 'F8']);
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $this->withSession(['marketplace_identity' => $this->shopper->id]);
            $render('post', $this->get($thread))->assertSee('/makers/cedar')->assertSee('/makers/loom-and-pine')
                ->assertSee('/markets/spring-market')->assertDontSee('Booth F8')->assertDontSee('Booth B4');
            $closed = fn ($page) => $page->assertSeeText('Past market')->assertSee('Clay Studio')
                ->assertDontSee('Booth B4')->assertDontSee('Private booth notes')->assertDontSeeText('Reserve for event pickup')
                ->assertDontSeeText('Start checkout by')->assertDontSeeText('Look for the yellow tent.')
                ->assertDontSeeText('Plan your visit')->assertDontSeeText('Get directions')->assertDontSeeText('Add to Google Calendar');
            $closed($render('guide-before', $this->get($date)))->assertDontSeeText('Next market');
            $source = function (Market $market, string $venue = 'bridgeway-station'): void {
                $market->source()->create(['source_key' => 'local:pin:'.$market->slug, 'source_url' => 'https://market.example.test/'.$market->slug,
                    'verified_on' => now()->toDateString(), 'venue_slug' => $venue, 'content_hash' => hash('sha256', $market->slug)]);
            };
            $newDate = function (string $slug, string $name, int $after, array $fields = []) use ($source): Market {
                $next = Market::create($fields + ['slug' => $slug, 'name' => $name, 'kind' => 'market', 'status' => 'published',
                    'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays($after)->setTime(14, 0),
                    'ends_at' => now()->addDays($after)->setTime(18, 0), 'created_by' => $this->operator->id]);
                $source($next);

                return $next;
            };
            $source($this->event);
            $next = $newDate('spring-market-next-date', 'Spring Market Next Date', 8);
            $cancelled = $newDate('venue-cancelled', 'Venue Cancelled', 6);
            $newDate('unpublished-market', 'Unpublished Market', 2, ['status' => 'draft']);
            $newDate('superseded-market', 'Superseded Market', 3, ['superseded_by_market_id' => $next->id]);
            $elsewhere = $newDate('elsewhere-market', 'Market Elsewhere', 4);
            $elsewhere->source()->update(['venue_slug' => 'pendleton-village-green']);
            app(\App\Services\Marketplace\MarketNotices::class)->save('venue:bridgeway-station', 0, [
                'notice_text' => 'This date is cancelled.', 'notice_type' => 'cancelled', 'notice_for' => $cancelled->id,
            ], false);
            $nextPath = '/markets/spring-market-next-date';
            $nextOn = fn ($page) => $page->assertSeeText('Next market')->assertSee($nextPath)
                ->assertDontSee('/markets/venue-cancelled')->assertDontSee('/markets/unpublished-market')
                ->assertDontSee('/markets/superseded-market')->assertDontSee('/markets/elsewhere-market');
            $nextOn($closed($render('guide', $this->get($date))))->assertSeeText('Read recap')->assertSee($thread);
            $render('next', $this->get($this->market.$nextPath))->assertSeeText($next->name)->assertDontSeeText('Next market');
            $render('shop', $this->get($this->market.'/makers/cedar'));
            $render('weaver', $this->get($this->market.'/makers/loom-and-pine'));
            $this->event->makers()->detach($weaver->id);
            $this->get($thread)->assertOk()->assertSee('/makers/cedar')->assertDontSee('/makers/loom-and-pine');
            DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id,
                'high_id' => $this->other->id, 'high_blocked' => true]);
            $this->get($date)->assertOk()->assertDontSee($thread);
            $this->withSession(['marketplace_identity' => null])->get($date)->assertOk()->assertSee($thread);
            $entry->update(['reported_at' => now()]);
            $this->get($date)->assertOk()->assertDontSee($thread);
            $entry->update(['reported_at' => null]);
            $this->event->organizers()->delete();
            $nextOn($closed($render('standard', $this->get($date))))->assertDontSee($thread)->assertSee('/makers/cedar');
            $next->update(['status' => 'cancelled']);
            $this->get($date)->assertOk()->assertDontSeeText('Next market');
        });

        it('links an independent organizer recap to the next matching public date', function (): void {
            $fixture = getenv('INDEPENDENT_RECAP_FIXTURES');
            if ($fixture) {
                $this->withVite();
            }
            config(['marketplace.basket_design_preview' => true]);
            $capture = function (string $stage, $response) use ($fixture): void {
                if ($fixture) {
                    $dir = storage_path('framework/testing/basket-review');
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
                    file_put_contents($dir.'/independent-recap-'.$stage.'.html', $response->getContent());
                }
            };
            $this->travel(4)->days();
            $this->withSession(['marketplace_identity' => $this->other->id])
                ->post($this->storyRoute, [...$this->intro, 'story_format' => 'recap', 'body' => 'Clay Studio thanks everyone who came.'])
                ->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();

            $date = function (string $slug, int $days, Identity $organizer, string $assignment = 'approved', array $changes = []): Market {
                $next = $this->event->replicate();
                $next->fill($changes + ['slug' => $slug, 'starts_at' => now()->addDays($days)->setTime(14, 0),
                    'ends_at' => now()->addDays($days)->setTime(18, 0)])->save();
                $next->organizers()->create(['identity_id' => $organizer->id, 'status' => $assignment, 'requested_name' => $next->name]);

                return $next;
            };
            $similar = $date('another-organizer', 1, $this->shopper);
            $pending = $date('unapproved-organizer', 2, $this->other, 'requested');
            $different = $date('different-address', 3, $this->other, changes: ['address' => '20 Other Street']);
            $differentName = $date('different-market', 3, $this->other, changes: ['name' => 'Craft Fair']);
            $cancelled = $date('independent-date-cancelled', 4, $this->other);
            app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$cancelled->id, $cancelled->id,
                ['notice_text' => 'This date is canceled.', 'notice_type' => 'cancelled'], false);
            $next = $date('independent-next-date', 5, $this->other);

            $this->flushSession();
            $past = $this->market.'/markets/'.$this->event->slug;
            $recap = $this->community.'/posts/'.$entry->id;
            $page = $this->get($past)->assertOk()->assertSeeText('Read recap')->assertSee($recap);
            $capture('past', $page);
            $page->assertSeeText('Next market')->assertSee('/markets/'.$next->slug)
                ->assertSeeText($next->starts_at->copy()->timezone($next->timezone)->format('D, M j'))
                ->assertDontSee('/markets/'.$similar->slug)->assertDontSee('/markets/'.$pending->slug)
                ->assertDontSee('/markets/'.$different->slug)->assertDontSee('/markets/'.$differentName->slug)
                ->assertDontSee('/markets/'.$cancelled->slug);
            $capture('post', $this->get($recap)->assertOk()->assertSeeText('Clay Studio thanks everyone who came.')->assertDontSee('Booth B4'));
            $capture('next', $this->get($this->market.'/markets/'.$next->slug)->assertOk()->assertSeeText($next->name)->assertDontSeeText('Next market'));

            $next->organizers()->update(['status' => 'revoked']);
            $this->get($past)->assertOk()->assertSee($recap)->assertDontSeeText('Next market');
        });

        it('allows recaps only after closing and drops booth directions', function () {
            $this->travel(4)->days();
            $this->withSession(['marketplace_identity' => $this->other->id])->get($this->storyRoute)->assertOk()
                ->assertSeeText('Market recap')->assertDontSeeText('Booth B4')->assertDontSeeText('Meet a maker');
            $this->post($this->storyRoute, $this->intro)->assertSessionHasErrors('story_format');
            $this->post($this->storyRoute, [...$this->intro, 'story_format' => 'update'])->assertSessionHasErrors('story_format');
            $this->post($this->storyRoute, [...$this->intro, 'story_format' => 'recap'])->assertRedirect($this->community.'/mine');
            $this->post($this->storyRoute, [...$this->note, 'story_format' => 'recap', 'vendors' => [$this->maker->id]])
                ->assertRedirect($this->community.'/mine');
            $entry = CommunityEntry::sole();
            $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
            $this->get($this->community.'/posts/'.$entry->id)->assertOk()->assertSeeText('Past market')->assertSeeText('Visit maker')->assertDontSeeText('Booth B4');
            \App\Models\Marketplace\MarketOrganizer::where('market_id', $this->event->id)->where('identity_id', $this->other->id)->delete();
            $this->post($this->storyRoute, [...$this->intro, 'story_format' => 'recap'])->assertForbidden();
        });
    });

    it('posts once as the current approved shop and preserves photo review, permissions and privacy', function (): void {
        $this->get($this->compose)->assertOk()->assertSeeText('Posting as')->assertSeeText('Cedar Studio')
            ->assertDontSee('name="actor"', false)->assertDontSeeText('Create a clip')->assertDontSeeText('Link a market');
        DB::table('marketplace_video_invitations')->insert(['maker_id' => $this->maker->id]);
        $this->get($this->compose)->assertOk()->assertSee($this->home.'/studio/new')->assertSeeText('Create a clip');
        $data = [...$this->note, 'actor' => 'customer', 'public_name' => 'Another shop', 'feature_consent' => 1, 'circle_id' => 99];
        $this->post($this->compose, [...$data, 'photo' => UploadedFile::fake()->image('bowl.png')])->assertSessionHasErrors('alt');
        $this->post($this->compose, [...$data, 'photo' => UploadedFile::fake()->image('bowl.png'), 'alt' => 'A cedar bowl'])
            ->assertRedirect($this->home)->assertSessionHas('status', 'Update submitted for review.');
        $this->post($this->compose, $data)->assertRedirect($this->home);
        $post = CommunityEntry::sole();
        expect($post->status)->toBe('pending')->and($post->maker_id)->toBe($this->maker->id)->and($post->public_name)->toBe('Cedar Studio')
            ->and($post->photo->alt)->toBe('A cedar bowl')->and($post->photo->feature_consented_at)->toBeNull()
            ->and(DB::table('marketplace_circle_posts')->count())->toBe(0);
        $this->get($this->community.'/posts/'.$post->id)->assertNotFound();
    });

    it('rejects nonowners, revoked owners and unapproved shops for both viewing and writing', function (): void {
        $this->withSession(['marketplace_identity' => $this->other->id])->get($this->compose)->assertForbidden();
        $this->post($this->compose, $this->note)->assertForbidden();
        $this->withSession(['marketplace_identity' => $this->shopper->id]);
        $this->maker->update(['status' => 'pending']);
        $this->get($this->compose)->assertForbidden();
        $this->post($this->compose, $this->note)->assertForbidden();
        $this->maker->update(['status' => 'approved']);
        $this->membership->update(['active' => false]);
        $this->post($this->compose, $this->note)->assertForbidden();
        expect(CommunityEntry::count())->toBe(0);
    });

    it('attaches only confirmed upcoming markets, with the actual local time and booth', function (): void {
        $event = Market::create(['slug' => 'spring-market', 'name' => 'Spring Market', 'kind' => 'market', 'status' => 'published',
            'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay()->setTime(15, 0),
            'ends_at' => now()->addDays(2)->setTime(19, 0), 'created_by' => $this->operator->id]);
        $data = [...$this->note, 'market' => $event->id, 'url' => 'https://outside.test/markets/fake'];
        $this->post($this->compose, $data)->assertSessionHasErrors('market');
        $event->makers()->attach($this->maker, ['status' => 'approved', 'booth' => 'B-4']);
        $clock = $event->starts_at->timezone($event->timezone)->format('g:i a T');
        $closing = $event->ends_at->timezone($event->timezone)->format('g:i a T');
        $this->get($this->compose.'?market='.$event->id)->assertOk()->assertSeeText('Spring Market')->assertSee($clock)->assertSee($closing)->assertSee('Booth B-4');
        $this->post($this->compose, $data)->assertRedirect($this->home);
        $post = CommunityEntry::sole();
        expect($post->body)->toContain('Spring Market', $clock, $closing, 'Booth B-4', $this->market.'/markets/spring-market')->not->toContain('outside.test');
        $this->actingAs($this->operator)->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertRedirect();
        $this->get($this->community.'/posts/'.$post->id)->assertOk()->assertSee('href="'.$this->market.'/markets/spring-market"', false);
        $event->update(['status' => 'cancelled']);
        $this->post($this->compose, $data)->assertRedirect($this->compose)->assertSessionHasErrors('market');
    });

    it('offers an editable thank you for another approved shop and only links local public pages', function (): void {
        $neighbor = Maker::create(['slug' => 'weaver', 'name' => 'Ashley Textiles', 'city' => 'Easley', 'story' => 'Weaving', 'status' => 'approved']);
        $this->get($this->compose.'?neighbor='.$this->maker->id)->assertNotFound();
        $this->get($this->compose.'?neighbor='.$neighbor->id)->assertOk()->assertSeeText('Thank you, Ashley Textiles!');
        expect(CommunityEntry::count())->toBe(0);
        $data = [...$this->note, 'neighbor' => $neighbor->id, 'body' => 'Thanks for helping set up!'];
        $this->post($this->compose, [...$data, 'body' => str_repeat('a', 3000)])->assertSessionHasErrors('body');
        $this->post($this->compose, $data)->assertRedirect($this->home);
        $post = CommunityEntry::sole();
        $this->actingAs($this->operator)->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertRedirect();
        $thread = $this->community.'/posts/'.$post->id;
        $this->get($thread)->assertOk()->assertSee('Thanks for helping set up!')->assertSee('href="'.$this->market.'/makers/weaver"', false);
        $post->update(['body' => '<script>bad()</script>'."\n".'https://outside.test/makers/weaver']);
        $this->get($thread)->assertDontSee('<script>bad()', false)->assertDontSee('href="https://outside.test/', false);
        $neighbor->update(['status' => 'suspended']);
        $this->post($this->compose, $data)->assertRedirect($this->compose)->assertSessionHasErrors('neighbor');
        $neighbor->update(['status' => 'approved']);
        $this->shopper->memberships()->create(['maker_id' => $neighbor->id, 'role' => 'owner', 'active' => true]);
        $this->get($this->compose.'?neighbor='.$neighbor->id)->assertNotFound();
    });
});

test('members report public videos once per edit and staff can return an edit without exposing the reporter', function (): void {
    $maker = Maker::create(['slug' => 'pottery', 'name' => 'Pottery studio', 'city' => 'Easley', 'story' => 'Local clay.', 'status' => 'approved']);
    $video = MakerVideo::create(['maker_id' => $maker->id, 'title' => 'Wheel work', 'format' => 'short', 'source_path' => 'private/raw.mp4',
        'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $page = $this->market.'/watch/'.$video->id;
    $report = $this->community.'/network/reports/video/'.$video->id;
    $data = ['topic' => 'rights', 'reason' => 'Review the photo at the beginning.'];
    $this->get($page)->assertOk()->assertSeeText('Sign in to report this video');
    $this->post($report, $data)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($page)->assertOk()->assertSeeText('Report this video')->assertSee($report);
    $this->post($report, ['topic' => 'invalid', 'reason' => 'Details'])->assertSessionHasErrors('topic');
    $this->post($report, $data)->assertRedirect();
    $this->post($report, $data)->assertRedirect();
    $flag = DB::table('marketplace_social_reports')->sole();
    $resolve = $this->review.'/social-reports/'.$flag->id;
    $hide = ['action' => 'hide_video', 'note' => 'Please remove the image at the start.'];
    $this->get($page)->assertOk()->assertDontSee($data['reason']);
    $this->actingAs($this->operator)->get($this->review.'?filter=reported')->assertOk()
        ->assertSeeText('Copied work or privacy concern')->assertSeeText('Watch reported video')->assertDontSee($this->shopper->email);
    $this->post($resolve, ['action' => 'hide_video'])->assertSessionHasErrors('note');
    $video->update(['revision' => 3]);
    $this->post($resolve, $hide)->assertConflict();
    $this->get($this->review.'?filter=reported')->assertSeeText('The reported edit is no longer public.');
    $this->post($resolve, ['action' => 'dismiss'])->assertRedirect();
    $this->post($report, $data)->assertRedirect();
    $second = DB::table('marketplace_social_reports')->whereNull('reviewed_at')->sole();
    $this->post($this->review.'/social-reports/'.$second->id, $hide)->assertRedirect();
    $this->post($this->review.'/social-reports/'.$second->id, $hide)->assertRedirect();
    $this->get($page)->assertNotFound();
    $this->post($report, $data)->assertNotFound();
    expect($video->fresh()->status)->toBe('changes')->and($video->fresh()->review_note)->toBe($hide['note'])
        ->and($video->fresh()->publish_at)->toBeNull()->and(DB::table('marketplace_social_reports')->whereNull('reviewed_at')->count())->toBe(0);
    $audit = Audit::where('action', 'community.video_hidden')->sole();
    expect($audit->actor_user_id)->toEqual($this->operator->id)->and($audit->subject_id)->toEqual($second->id)
        ->and($audit->details['target_id'])->toEqual($video->id)->and($audit->details['revision'])->toEqual(3);
});

test('business reports keep existing operator controls and never accept a video action for a shop', function (): void {
    $maker = Maker::create(['slug' => 'weaver', 'name' => 'Weaver', 'city' => 'Easley', 'story' => 'Textiles.', 'status' => 'approved']);
    $page = $this->market.'/makers/weaver';
    $report = $this->community.'/network/reports/maker/'.$maker->id;
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($page)->assertOk()->assertSeeText('Report this business')->assertSee($report);
    $this->post($report, ['reason' => 'Please check the store name.'])->assertRedirect();
    $flag = DB::table('marketplace_social_reports')->sole();
    $resolve = $this->review.'/social-reports/'.$flag->id;
    $this->actingAs($this->operator)->get($this->review.'?filter=reported')->assertOk()
        ->assertSeeText('Review business')->assertSeeText('Suspend business')->assertDontSeeText('Hide this video');
    $this->post($resolve, ['action' => 'hide_video', 'note' => 'Wrong action'])->assertUnprocessable();
    expect($maker->fresh()->status)->toBe('approved');
    $this->post($resolve, ['action' => 'review'])->assertRedirect();
    expect(Audit::where('action', 'community.profile_report_reviewed')->sole()->details['target_kind'])->toBe('maker');
    $maker->update(['status' => 'suspended']);
    $this->post($report, ['reason' => 'A private shop.'])->assertNotFound();
});

test('a submitted customer photo is reviewed before publication and separately requires revocable owner permission to feature', function (): void {
    $key = (string) Str::uuid();
    $form = ['request_key' => $key, 'actor' => 'customer', 'body' => 'Kiln day at the studio.', 'alt' => 'A green bowl on a workbench'];
    $this->post($this->community.'/posts', $form)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($this->community.'/posts', [...$form, 'photo' => UploadedFile::fake()->image('green-bowl.png', 110, 90)])
        ->assertRedirect($this->community.'/mine');
    $this->post($this->community.'/posts', $form)->assertRedirect();
    $item = CommunityEntry::sole();
    $photo = $this->community.'/entries/'.$item->id.'/photo';
    $featuredPhoto = $this->community.'/featured/'.$item->id.'/photo';
    $consent = $this->community.'/entries/'.$item->id.'/feature-permission';
    $decision = $this->review.'/'.$item->id;
    $this->get($this->community.'/mine')->assertOk()->assertSee('Pending');
    $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(CommunityPhoto::find($item->id)->feature_consented_at)->toBeNull();
    $this->withSession(['marketplace_identity' => $this->other->id]);
    $this->get($photo)->assertNotFound();
    $this->get($this->community)->assertOk()->assertDontSee('Kiln day');
    $this->post($consent, ['allowed' => 1])->assertNotFound();
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->get($this->review)->assertForbidden();
    $this->actingAs($this->operator)->get($decision.'/photo')->assertOk();
    $this->get($this->review)->assertOk()->assertSee('Kiln day');
    $this->post($decision, ['action' => 'approve'])->assertRedirect();
    $this->get($this->community)->assertOk()->assertSee('Kiln day')->assertSee('Market member')
        ->assertDontSee('Private profile name')->assertDontSee('secret@example.test');
    $this->get($photo)->assertOk();
    $this->post($decision, ['action' => 'feature'])->assertConflict();
    $this->get($this->community.'/featured')->assertOk()->assertDontSee($featuredPhoto, false);
    $this->get($featuredPhoto)->assertNotFound();
    $this->get($this->community)->assertDontSee($featuredPhoto, false);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($consent, ['allowed' => 1])->assertRedirect();
    $this->post($decision, ['action' => 'feature'])->assertRedirect();
    $this->get($this->community.'/featured')->assertOk()->assertSee($featuredPhoto, false);
    $this->get($this->community)->assertSee($photo, false);
    $this->get($featuredPhoto)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->post($consent, ['allowed' => 0])->assertRedirect();
    $this->get($this->community.'/featured')->assertDontSee($featuredPhoto, false);
    $this->get($featuredPhoto)->assertNotFound();
    $this->get($photo)->assertOk();
    $this->get($this->community)->assertDontSee($featuredPhoto, false);
    $this->post($this->community.'/entries/'.$item->id.'/withdraw')->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($photo)->assertNotFound();
    $this->get($this->community.'/posts/'.$item->id)->assertNotFound();
});

test('only approved organizers can publish as their assigned market', function (): void {
    $market = \App\Models\Marketplace\Market::create(['slug' => 'spring-market', 'name' => 'Spring market', 'kind' => 'market', 'status' => 'published',
        'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'created_by' => $this->operator->id]);
    $form = ['request_key' => (string) Str::uuid(), 'actor' => 'market:'.$market->id, 'body' => 'Meet the spring vendors'];
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($this->community.'/posts', $form)->assertForbidden();
    $claim = DB::table('marketplace_market_organizers')->insertGetId(['identity_id' => $this->shopper->id, 'market_id' => $market->id,
        'context' => encrypt('Fixture'), 'requested_name' => $market->name, 'status' => 'requested']);
    $this->post($this->community.'/posts', $form)->assertForbidden();
    DB::table('marketplace_market_organizers')->where('id', $claim)->update(['status' => 'approved']);
    $this->post($this->community.'/posts', $form)->assertRedirect();
    $entry = CommunityEntry::sole();
    $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->community.'?market=spring-market')->assertOk()->assertSee('Meet the spring vendors')->assertSee('Market organizer');
    $this->withSession(['marketplace_identity' => $this->other->id])->post($this->community.'/posts', $form)->assertForbidden();
    $market->update(['status' => 'draft']);
    $this->get($this->community.'/posts/'.$entry->id)->assertNotFound();
});

test('maker attribution requires approved ownership and published posts enter the maker feed with moderated comments', function (): void {
    $maker = Maker::create(['slug' => 'maple-studio', 'name' => 'Maple studio', 'city' => 'Easley', 'story' => 'Original prints.', 'status' => 'approved']);
    $form = ['request_key' => (string) Str::uuid(), 'actor' => 'maker:'.$maker->id, 'public_name' => 'False brand', 'body' => 'Fresh from the press'];
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->post($this->community.'/posts', $form)->assertForbidden();
    $this->post($this->community.'/posts', [...$form, 'actor' => 'market:987'])->assertForbidden();
    $member = Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->shopper->id, 'role' => 'owner', 'active' => true]);
    $this->post($this->community.'/posts', $form)->assertRedirect();
    $post = CommunityEntry::sole();
    $thread = $this->community.'/posts/'.$post->id;
    $member->update(['active' => false]);
    $this->actingAs($this->operator)->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertConflict();
    $member->update(['active' => true]);
    $this->post($this->review.'/'.$post->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->market.'/stories')->assertOk()->assertSee('Fresh from the press');
    $this->get($this->community.'?maker=maple-studio')->assertSee('Fresh from the press')->assertDontSee('False brand');
    $this->get($this->market.'/makers/maple-studio')->assertOk()->assertSee('Fresh from the press')->assertSee($thread.'#comments', false);
    $this->withSession(['marketplace_identity' => $this->other->id]);
    $this->post($thread.'/comments', ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'Love the ink texture'])->assertRedirect();
    $reply = CommunityEntry::where('parent_id', $post->id)->sole();
    $this->get($thread)->assertOk()->assertDontSee('Love the ink texture');
    $this->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertRedirect();
    $this->get($thread)->assertOk()->assertSee('Love the ink texture');
    $reaction = $this->community.'/entries/'.$post->id.'/like';
    $this->post($reaction, ['liked' => 1])->assertRedirect($thread);
    $this->post($reaction, ['liked' => 1])->assertRedirect($thread);
    expect(DB::table('marketplace_community_likes')->count())->toBe(1);
    $this->get($thread)->assertSee('1 like');
    $this->post($reaction, ['liked' => 0])->assertRedirect($thread);
    expect(DB::table('marketplace_community_likes')->count())->toBe(0);
    $this->post($this->community.'/entries/'.$post->id.'/report', ['reason' => 'Please review this attribution'])->assertRedirect();
    $this->get($this->review.'?filter=reported')->assertOk()->assertSee('Please review this attribution');
    $this->post($this->review.'/'.$post->id, ['action' => 'hide'])->assertRedirect();
    $this->get($thread)->assertNotFound();
    $this->post($this->community.'/entries/'.$reply->id.'/like', ['liked' => 1])->assertNotFound();
    $this->get($this->market.'/')->assertDontSee('Fresh from the press');
    $this->get($this->market.'/makers/maple-studio')->assertOk()->assertDontSee('Fresh from the press');
});

describe('story alerts', function () {
    beforeEach(function () {
        config(['marketplace.basket_design_preview' => true]);
        if (getenv('STORY_ALERT_FIXTURES') === '1') {
            $this->withVite();
        }
        $this->saveView = function ($response, $name) {
            if (getenv('STORY_ALERT_FIXTURES') === '1') {
                $folder = storage_path('framework/testing/basket-review');
                \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
                file_put_contents($folder.'/story-alert-'.$name.'.html', $response->getContent());
            }
        };
        $this->alerts = $this->market.'/account/notifications';
        $this->notices = app(\App\Services\Marketplace\MarketplaceNotifications::class);
        $this->makeEntry = fn ($author, $name, $body, $parent = null) => CommunityEntry::create([
            'identity_id' => $author->id, 'public_name' => $name, 'actor_kind' => 'customer', 'request_key' => (string) Str::uuid(),
            'body' => $body, 'status' => 'published', 'published_at' => now()->subMinute(), 'parent_id' => $parent?->id,
        ]);
        $this->story = ($this->makeEntry)($this->other, 'Mae', 'Stoneware mugs are back for Saturday.');
        $this->thread = $this->community.'/posts/'.$this->story->id;
        $this->asShopper = fn () => $this->withSession(['marketplace_identity' => $this->shopper->id]);
        $this->open = fn ($notice) => $this->alerts.'/'.$notice->event_key.'/story';
    });

    it('reopens the actual published comment and marks only that alert read after a retry', function () {
        foreach (range(1, 20) as $i) {
            ($this->makeEntry)($this->other, 'Mae', 'Earlier reply '.$i, $this->story);
        }
        $text = 'Will you have the sea glass glaze at the market?';
        $draft = ['actor' => 'customer', 'public_name' => 'Robin', 'body' => $text, 'request_key' => (string) Str::uuid()];
        ($this->asShopper)()->post($this->thread.'/comments', $draft)->assertRedirect();
        $this->post($this->thread.'/comments', $draft)->assertRedirect();
        $reply = CommunityEntry::where('identity_id', $this->shopper->id)->sole();
        expect($reply->status)->toBe('pending');
        $pending = $this->get($this->community.'/mine')->assertOk()->assertSee('Back to discussion')->assertSee($this->thread.'#comments');
        ($this->saveView)($pending, 'pending');
        $this->postJson($this->thread.'/comments', [...$draft, 'body' => 'Edited on retry'])->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $this->from($this->thread)->post($this->thread.'/comments', [...$draft, 'body' => 'One more question'])
            ->assertRedirect($this->thread)->assertSessionHasErrors('request_key');
        $this->get($this->thread)->assertSee('Check My posts')->assertSee('One more question')->assertDontSee($draft['request_key']);
        expect($reply->fresh()->body)->toBe($text);
        $this->withSession(['marketplace_identity' => $this->other->id])->get($this->alerts)->assertDontSee($text);
        $this->actingAs($this->operator)->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertRedirect();
        $this->notices->communityReviewed($reply->fresh());
        $this->post($this->community.'/entries/'.$reply->id.'/like', ['liked' => 1])->assertRedirect();
        $owner = $this->notices->inbox($this->other)->where('kind', 'community_reply')->sole();
        $published = $this->notices->inbox($this->shopper)->where('kind', 'community_review')->sole();
        $heart = $this->notices->inbox($this->shopper)->where('kind', 'community_like')->sole();
        $index = ($this->asShopper)()->get($this->alerts)->assertOk();
        ($this->saveView)($index, 'inbox');
        ($this->saveView)($this->get($this->community.'/mine')->assertOk(), 'mine');
        $index->assertSee($text)->assertSee(($this->open)($published))->assertSee(($this->open)($heart))
            ->assertDontSee(($this->open)($owner))->assertDontSee($this->shopper->email)->assertDontSee('Private profile name');
        $this->post(($this->open)($owner))->assertRedirect($this->alerts);
        $target = $this->thread.'?page=2#community-'.$reply->id;
        $this->post(($this->open)($published), ['page' => 1])->assertStatus(303)->assertRedirect($target);
        $thread = $this->get($target)->assertOk()->assertSee($text)->assertSee($this->alerts.'?page=1#story-notice-'.$published->event_key);
        ($this->saveView)($thread, 'thread');
        ($this->saveView)($this->get($this->alerts)->assertOk(), 'read');
        $this->post(($this->open)($published), ['page' => 3])->assertRedirect($target);
        $this->get($target)->assertOk()->assertSee($this->alerts.'?page=3#story-notice-'.$published->event_key);
        expect($this->notices->inbox($this->shopper)->whereNull('read_at')->sole()->event_key)->toBe($heart->event_key);
        expect($this->notices->inbox($this->other)->sole()->read_at)->toBeNull();
        $this->post(($this->open)($heart))->assertRedirect($target);
        $this->withSession(['marketplace_identity' => $this->other->id])->post(($this->open)($owner))->assertRedirect($target);
    });

    it('keeps a private decision off the public thread and opens the current page in My posts', function () {
        $entry = ($this->makeEntry)($this->shopper, 'Robin', 'Private draft after review', $this->story);
        $entry->update(['status' => 'rejected', 'published_at' => null]);
        $this->notices->communityReviewed($entry);
        $event = $this->notices->inbox($this->shopper)->sole();
        $url = ($this->open)($event);
        ($this->asShopper)()->get($this->alerts)->assertSee($url)->assertDontSee($entry->body);
        foreach (range(1, 15) as $i) {
            ($this->makeEntry)($this->shopper, 'Robin', 'Newer post '.$i);
        }
        $target = $this->community.'/mine?page=2#contribution-'.$entry->id;
        $this->post($url)->assertStatus(303)->assertRedirect($target);
        $this->get($target)->assertOk()->assertSee('id="contribution-'.$entry->id.'"', false)->assertSee($entry->body);
        $this->withSession(['marketplace_identity' => $this->other->id])->post($url)->assertRedirect($this->alerts);
        $this->get($target)->assertDontSee($entry->body);
        $this->get($this->thread)->assertDontSee($entry->body);
    });

    it('opens a post like with a direct return to its alerts page', function () {
        ($this->asShopper)()->post($this->community.'/entries/'.$this->story->id.'/like', ['liked' => 1])->assertRedirect();
        $event = $this->notices->inbox($this->other)->sole();
        $this->withSession(['marketplace_identity' => $this->other->id])->post(($this->open)($event), ['page' => 2])
            ->assertStatus(303)->assertRedirect($this->thread);
        $this->get($this->thread)->assertOk()->assertSee('Back to alerts')->assertSee('?page=2#story-notice-'.$event->event_key);
        $this->get($this->thread)->assertOk()->assertDontSee('Back to alerts');
    });

    it('rechecks story visibility when opening a stale alert', function (string $change) {
        $reply = ($this->makeEntry)($this->shopper, 'Robin', 'Are these dishwasher safe?', $this->story);
        $this->notices->communityReviewed($reply);
        $event = $this->notices->inbox($this->other)->sole();
        $url = ($this->open)($event);
        $this->withSession(['marketplace_identity' => $this->other->id])->get($this->alerts)->assertSee($url);
        match ($change) {
            'withdraw' => $reply->update(['status' => 'withdrawn']),
            'hidden root' => $this->story->update(['status' => 'hidden']),
            'block' => DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id,
                'high_id' => $this->other->id, 'high_blocked' => true]),
        };
        $this->post($url)->assertRedirect($this->alerts)->assertSessionHas('status', 'This discussion is no longer available.');
        $this->get($this->alerts)->assertDontSee($reply->body)->assertDontSee($url);
        $this->assertDatabaseHas('marketplace_customer_notifications', ['event_key' => $event->event_key, 'read_at' => null]);
    })->with(['withdraw', 'hidden root', 'block']);
});

test('reactions and approved replies deliver private deduplicated notifications pointing to the correct conversation page', function (): void {
    $make = fn (Identity $identity, array $fields = []) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $identity->id, 'actor_kind' => 'customer',
        'public_name' => 'Market member', 'body' => 'A community contribution', 'status' => 'published', 'published_at' => now()->subMinute(), ...$fields,
    ]);
    $post = $make($this->shopper);
    foreach (range(1, 20) as $i) {
        $make($this->shopper, ['parent_id' => $post->id]);
    }
    $reply = $make($this->other, ['parent_id' => $post->id, 'status' => 'pending', 'published_at' => null]);
    $reaction = $this->community.'/entries/'.$post->id.'/like';
    $permalink = $this->community.'/entries/'.$reply->id;
    $inbox = $this->market.'/account/notifications';
    $this->withSession(['marketplace_identity' => $this->shopper->id])->post($reaction, ['liked' => 1])->assertRedirect();
    $this->get($inbox)->assertOk()->assertDontSee('Someone liked')->assertDontSee('Someone commented');
    $this->get($permalink)->assertNotFound();

    $this->withSession(['marketplace_identity' => $this->other->id])->post($reaction, ['liked' => 1])->assertRedirect();
    $this->post($reaction, ['liked' => 1])->assertRedirect();
    $this->get($inbox)->assertOk()->assertDontSee('Someone liked');
    $this->actingAs($this->operator)->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->community.'/mine')->assertOk()->assertSee($permalink)->assertSeeText('View comment');
    $this->get($inbox)->assertOk()->assertSee('Your community contribution was published.')->assertDontSee('Someone commented');
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($inbox)->assertOk()
        ->assertSee('Someone commented on your post.')->assertSee($permalink, false)
        ->assertSee('Someone liked your post.')->assertDontSee('other@example.test');
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'community_like')->count())->toBe(1);
    $replyUrl = $this->community.'/posts/'.$post->id.'?page=2#community-'.$reply->id;
    $this->get($permalink)->assertRedirect($replyUrl);
    $this->post($permalink.'/like', ['liked' => 1])->assertRedirect($replyUrl);
    $this->post($permalink.'/report', ['reason' => 'Review this comment'])->assertRedirect($replyUrl);
    $this->withSession(['marketplace_identity' => $this->other->id])->post($reaction, ['liked' => 0])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($inbox)->assertDontSee('Someone liked your post.');
    $this->post($this->review.'/'.$reply->id, ['action' => 'hide'])->assertRedirect();
    $this->get($inbox)->assertDontSee('Someone commented');
    $this->get($permalink)->assertNotFound();
});

describe('direct story answers', function () {
    beforeEach(function () {
        config(['marketplace.basket_design_preview' => true]);
        if (getenv('ANSWER_CAPTURE')) {
            $this->withVite();
        }
        $this->capture = function ($page, $step) {
            if ($label = getenv('ANSWER_CAPTURE')) {
                $path = storage_path('framework/testing/basket-review');
                \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
                file_put_contents($path.'/answer-'.$label.'-'.$step.'.html', $page->getContent());
            }
        };
        $this->studio = Maker::create(['slug' => 'spruce', 'name' => 'Spruce Studio', 'city' => 'Easley', 'story' => 'Small batch pottery', 'status' => 'approved']);
        $this->seat = $this->other->memberships()->create(['maker_id' => $this->studio->id, 'role' => 'owner', 'active' => true]);
        $this->owner = Identity::create(['email' => 'host@example.test', 'active' => true]);
        $this->addNote = fn ($who, $name, $body, $parent = null) => CommunityEntry::create([
            'identity_id' => $who->id, 'actor_kind' => 'customer', 'public_name' => $name,
            'status' => 'published', 'published_at' => now()->subMinute(), 'request_key' => (string) Str::uuid(),
            'parent_id' => $parent?->id, 'body' => $body,
        ]);
        $this->postItem = ($this->addNote)($this->owner, 'Mae', 'Spruce Studio is bringing new mugs on Saturday.');
        $this->question = ($this->addNote)($this->shopper, 'Robin', 'Can I put these in the dishwasher?', $this->postItem);
        $this->another = ($this->addNote)($this->owner, 'Mae', 'I love the sea glass glaze.', $this->postItem);
        $this->path = $this->community.'/posts/'.$this->postItem->id;
        $this->payload = ['request_key' => (string) Str::uuid(), 'actor' => 'maker:'.$this->studio->id,
            'body' => 'Yes, the whole collection is dishwasher safe.', 'reply_to_id' => $this->question->id];
        $this->withSession(['marketplace_identity' => $this->other->id]);
    });

    it('answers one shopper as a maker and opens the published answer in context', function () {
        $page = $this->get($this->path)->assertOk();
        ($this->capture)($page, 'thread');
        $page->assertSee('Reply to Robin');
        $this->get($this->path.'?respond='.$this->question->id)->assertOk()->assertSee('Replying to Robin');
        $this->post($this->path.'/comments', $this->payload)->assertRedirect();
        $this->post($this->path.'/comments', $this->payload)->assertRedirect();
        $reply = CommunityEntry::where('reply_to_id', $this->question->id)->sole();
        expect($reply->status)->toBe('pending')->and($reply->maker_id)->toBe($this->studio->id);
        $this->postJson($this->path.'/comments', [...$this->payload, 'reply_to_id' => $this->another->id])
            ->assertUnprocessable()->assertJsonValidationErrors('request_key');
        $notices = app(\App\Services\Marketplace\MarketplaceNotifications::class);
        expect($notices->inbox($this->shopper)->count())->toBe(0);
        $this->get($this->path)->assertDontSee($reply->body);
        $this->actingAs($this->operator)->get($this->review)->assertOk()->assertSee($this->question->body)->assertSee($reply->body);
        $this->actingAs($this->operator)->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertRedirect();
        $notices->communityReviewed($reply->fresh());
        $notice = $notices->inbox($this->shopper)->sole();
        expect($notice->subject_id)->toBe($reply->id)->and($notice->kind)->toBe('community_reply')
            ->and($notices->inbox($this->owner)->count())->toBe(0);
        $this->withSession(['marketplace_identity' => $this->shopper->id]);
        $this->get($this->community.'/entries/'.$notice->subject_id)->assertRedirect($this->path.'?page=1#community-'.$reply->id);
        $result = $this->get($this->path)->assertOk()->assertSee('to Robin')->assertSee($reply->body)
            ->assertDontSee('Reply to Spruce Studio')->assertDontSee($this->shopper->email);
        ($this->capture)($result, 'published');
        $this->post($this->community.'/entries/'.$reply->id.'/like', ['liked' => 1])->assertRedirect();
        expect(\App\Services\Marketplace\TopComment::thread($this->postItem->id))->toBeNull();
        $this->postJson($this->path.'/comments', [...$this->payload, 'actor' => 'customer', 'reply_to_id' => $reply->id])
            ->assertUnprocessable()->assertJsonValidationErrors('reply_to_id');
        $this->post($this->community.'/entries/'.$this->question->id.'/withdraw')->assertRedirect();
        $this->get($this->path)->assertDontSee($reply->body);
        $this->get($this->community.'/entries/'.$reply->id)->assertNotFound();
        expect($notices->inbox($this->shopper)->count())->toBe(0);
    });

    it('rejects unavailable questions and stale permissions at review', function (string $change) {
        $this->post($this->path.'/comments', $this->payload)->assertRedirect();
        $reply = CommunityEntry::where('reply_to_id', $this->question->id)->sole();
        match ($change) {
            'block' => DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id,
                'high_id' => $this->other->id, 'low_blocked' => true]),
            'revoked' => $this->seat->update(['active' => false]),
            'removed' => $this->question->update(['status' => 'hidden']),
        };
        $this->actingAs($this->operator)->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertStatus(409);
        expect($reply->fresh()->status)->toBe('pending');
        if ($change !== 'revoked') {
            $this->postJson($this->path.'/comments', $this->payload)->assertUnprocessable()->assertJsonValidationErrors('reply_to_id');
            $this->get($this->path.'?respond='.$this->question->id)->assertDontSee('Replying to Robin');
        }
    })->with(['block', 'revoked', 'removed']);

    it('keeps questions inside their own story and hides answers when the questioner is blocked', function () {
        $another = ($this->addNote)($this->owner, 'Mae', 'Another post');
        $this->postJson($this->community.'/posts/'.$another->id.'/comments', $this->payload)
            ->assertUnprocessable()->assertJsonValidationErrors('reply_to_id');
        $this->post($this->path.'/comments', $this->payload)->assertRedirect();
        $reply = CommunityEntry::where('reply_to_id', $this->question->id)->sole();
        $this->actingAs($this->operator)->post($this->review.'/'.$reply->id, ['action' => 'approve'])->assertRedirect();
        CommunityPhoto::create(['entry_id' => $this->postItem->id, 'alt' => 'Teacup', 'jpeg' => base64_encode('fixture')]);
        $url = $this->community.'/entries/'.$this->postItem->id;
        $this->withSession(['marketplace_identity' => $this->owner->id])->getJson($url)->assertJsonPath('total', 3)->assertJsonFragment(['answerTo' => 'Robin']);
        DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id,
            'high_id' => $this->owner->id, 'high_blocked' => true]);
        $this->getJson($url)->assertJsonPath('total', 1)->assertDontSee('Robin')->assertDontSee($reply->body);
        $this->get($this->path)->assertDontSee('Robin')->assertDontSee($reply->body);
        $this->get($this->community.'/entries/'.$reply->id)->assertNotFound();
        $this->post($this->community.'/entries/'.$reply->id.'/like', ['liked' => 1])->assertNotFound();
    });
});

test('photo viewer shares visible reactions, paged public comments and the moderated reply path', function (): void {
    $post = CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $this->other->id, 'actor_kind' => 'customer',
        'public_name' => 'Blue pottery', 'body' => 'Just glazed', 'status' => 'published', 'published_at' => now()->subHour(),
    ]);
    CommunityPhoto::create(['entry_id' => $post->id, 'alt' => 'A blue plate', 'jpeg' => base64_encode('fixture')]);
    $url = $this->community.'/entries/'.$post->id;
    $discussion = $this->community.'/posts/'.$post->id;
    $this->get($this->community)->assertOk()->assertSee('data-photo-entry="'.$url.'"', false);
    $this->get($url)->assertRedirect($discussion);
    $this->getJson($url)->assertOk()->assertJsonPath('author', 'Blue pottery')
        ->assertJsonPath('like', null)->assertJsonPath('reply', null)->assertJsonPath('likes', 0)->assertJsonPath('total', 0)
        ->assertDontSee('other@example.test')->assertDontSee('request_key')->assertDontSee('identity_id');
    $this->postJson($url.'/like', ['liked' => true])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    foreach ([true, true, false] as $liked) {
        $this->postJson($url.'/like', ['liked' => $liked])->assertOk()->assertJson(['liked' => $liked, 'likes' => (int) $liked]);
    }
    $this->postJson($url.'/like', ['liked' => true])->assertOk();
    $reply = ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'Where can I see this?'];
    $this->postJson($discussion.'/comments', $reply)->assertStatus(202);
    $this->postJson($discussion.'/comments', $reply)->assertStatus(202);
    expect($post->replies()->count())->toBe(1);
    $this->getJson($url)->assertOk()->assertJsonPath('liked', true)->assertJsonPath('total', 0)
        ->assertJsonPath('reply', $discussion.'/comments')->assertDontSee('Where can I see this?');
    $first = $post->replies()->sole();
    $first->update(['status' => 'published', 'published_at' => now()->subMinute()]);
    $this->getJson($this->community.'/entries/'.$first->id)->assertNotFound();
    foreach (range(1, 20) as $n) {
        $first->replicate()->fill(['request_key' => (string) Str::uuid(), 'body' => 'Comment '.$n, 'published_at' => now()])->save();
    }
    $page = $this->getJson($url)->assertOk()->assertJsonPath('total', 21)->assertJsonCount(20, 'comments')
        ->assertJsonPath('comments.0.text', $reply['body'])->assertDontSee('secret@example.test')->assertDontSee('Private profile name');
    $this->getJson($page->json('next'))->assertOk()->assertJsonPath('comments.0.text', 'Comment 20')->assertJsonPath('next', null);
    CommunityPhoto::create(['entry_id' => $first->id, 'alt' => 'A place setting', 'jpeg' => base64_encode('fixture')]);
    $child = $this->community.'/entries/'.$first->id;
    $this->getJson($child)->assertOk()->assertJsonPath('likes', 0)->assertJsonPath('reply', $discussion.'/comments');
    $this->postJson($child.'/like', ['liked' => true])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->other->id]);
    foreach ([true, true, false, true] as $liked) {
        $this->postJson($child.'/like', ['liked' => $liked])->assertExactJson([
            'liked' => $liked, 'likes' => (int) $liked, 'top' => $liked ? $first->id : null,
        ]);
    }
    $this->get($discussion)->assertOk()->assertSee('data-top-comment="'.$first->id.'" >', false)->assertSee('Unlike comment');
    $this->get($discussion.'?page=2')->assertOk()->assertSeeInOrder(['data-top-link=', 'href="'.$child.'"', '>Top comment</a>'], false);
    $this->get($child)->assertRedirect($discussion.'?page=1#community-'.$first->id);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $this->withVite();
        file_put_contents($directory.'/comment-thread.html', $this->get($discussion)->assertOk()->getContent());
        file_put_contents($directory.'/comment-photo.json', $this->getJson($url)->assertOk()->getContent());
        $this->withoutVite();
    }
    $this->getJson($url)->assertJsonPath('comments.0.like', $child.'/like')->assertJsonPath('comments.0.likes', 1)
        ->assertJsonPath('comments.0.liked', true)->assertJsonPath('top', $first->id);
    $this->withSession(['marketplace_identity' => null])->getJson($url)->assertOk()->assertJsonPath('liked', false)
        ->assertJsonPath('comments.0.like', null)->assertJsonPath('comments.0.liked', false);
    $post->update(['status' => 'withdrawn']);
    $this->getJson($url)->assertNotFound();
    $this->getJson($child)->assertNotFound();
});

test('community bylines link only a selected post or a matching public comment to its own profile', function () {
    config(['marketplace.basket_design_preview' => true]);
    $author = $this->community.'/network/profiles/person/'.$this->shopper->id;
    $reader = $this->community.'/network/profiles/person/'.$this->other->id;
    $write = fn ($member, $name, $parent = null, $question = null) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $member->id, 'actor_kind' => 'customer',
        'public_name' => $name, 'body' => 'On the shelf', 'parent_id' => $parent?->id, 'reply_to_id' => $question?->id,
        'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $post = $write($this->shopper, 'Robin');
    $hidden = $write($this->shopper, 'Robin');
    CommunityPhoto::create(['entry_id' => $post->id, 'alt' => 'Blue bowl', 'jpeg' => base64_encode('fixture'),
        'feature_consented_at' => now(), 'featured_at' => now()]);
    $reply = $write($this->other, 'Robin', $post);
    $write($this->shopper, 'Robin', $post, $reply);
    $write($this->other, 'robin', $post);
    $write($this->other, 'Market member', $post);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $this->shopper->id, 'public_name' => 'Robin', 'discoverable' => true, 'showcase' => json_encode(['timeline' => [$post->id]])],
        ['identity_id' => $this->other->id, 'public_name' => 'Robin', 'discoverable' => true, 'showcase' => null],
    ]);
    $entry = $this->community.'/entries/'.$post->id;
    $thread = $this->community.'/posts/'.$post->id;
    $this->get($thread)->assertOk()->assertSee('href="'.$author.'">Robin</a>', false)->assertSee('href="'.$reader.'">Robin</a>', false)
        ->assertSee('<strong>robin</strong>', false)->assertSee('<strong>Market member</strong>', false)
        ->assertDontSee($this->shopper->name)->assertDontSee($this->shopper->email);
    $this->get($this->community.'/posts/'.$hidden->id)->assertOk()->assertDontSee($author);
    $this->get($this->community.'/featured')->assertOk()->assertSee($author);
    $this->getJson($entry)->assertOk()->assertJsonPath('authorUrl', $author)
        ->assertJsonPath('comments.0.authorUrl', $reader)->assertJsonPath('comments.1.authorUrl', $author)
        ->assertJsonPath('comments.2.authorUrl', null)->assertJsonPath('comments.3.authorUrl', null);
    $replies = CommunityEntry::forFeed(null)->where('parent_id', $post->id)->orderBy('id');
    DB::enableQueryLog();
    $urls = (clone $replies)->get()->map(fn ($entry) => $entry->authorUrl());
    // Count the batched byline lookup, excluding nested profile checks for circle visibility.
    $lookups = collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with(
        ltrim(Str::after($query['query'], ' from '), '"`'), 'marketplace_social_people'));
    DB::disableQueryLog();
    expect($urls->all())->toBe([$reader, $author, null, null])->and($lookups)->toHaveCount(1)
        ->and($replies->pluck('id'))->toHaveCount(4);
    DB::table('marketplace_social_people')->where('identity_id', $this->other->id)->update(['public_name' => 'Market member']);
    $this->get($thread)->assertOk()->assertDontSee($reader);
    DB::table('marketplace_social_people')->where('identity_id', $this->shopper->id)->update(['discoverable' => false]);
    $this->get($this->community.'/featured')->assertOk()->assertDontSee($author);
    $this->getJson($entry)->assertOk()->assertJsonPath('authorUrl', null)->assertJsonPath('comments.1.authorUrl', null);
});

test('member blocks apply to discussions, photos, replies and old links in both directions', function () {
    if (getenv('BLOCK_FIXTURES')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $third = Identity::create(['email' => 'potter@example.test', 'active' => true]);
    $make = fn ($member, $name, $body, $parent = null) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $member->id, 'actor_kind' => 'customer',
        'public_name' => $name, 'body' => $body, 'parent_id' => $parent?->id, 'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $root = $make($third, 'Mae', 'The first batch of speckled cups is out of the kiln.');
    $hidden = $make($this->other, 'Alex', 'Can I reserve one for Saturday?', $root);
    $seen = $make($this->shopper, 'Robin', 'I love the new glaze.', $root);
    $own = $make($this->shopper, 'Robin', 'I found a matching saucer.');
    $pending = $make($this->other, 'Alex', 'Which stall?', $own);
    $pending->update(['status' => 'pending', 'published_at' => null]);
    $theirPost = $make($this->other, 'Alex', 'See you at the pottery stand.');
    $orphan = $make($third, 'Mae', 'See you soon!', $theirPost);
    CommunityPhoto::create(['entry_id' => $theirPost->id, 'alt' => 'Blue cup', 'jpeg' => base64_encode('fixture'),
        'feature_consented_at' => now(), 'featured_at' => now()]);
    $thread = $this->community.'/posts/'.$root->id;
    $link = fn ($entry) => $this->community.'/entries/'.$entry->id;
    $this->withSession(['marketplace_identity' => $third->id])->postJson($link($hidden).'/like', ['liked' => true])->assertJsonPath('top', $hidden->id);
    $this->withSession(['marketplace_identity' => $this->shopper->id]);
    $this->get($thread)->assertSeeText($hidden->body);
    $this->get($link($theirPost).'/photo')->assertOk();
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'low_blocked' => true]);
    $response = $this->get($thread)->assertOk();
    if (getenv('BLOCK_FIXTURES')) {
        $path = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
        file_put_contents($path.'/block-thread.html', $response->getContent());
    }
    $response->assertSeeText($seen->body)->assertDontSeeText($hidden->body)->assertDontSee($link($hidden), false)->assertViewHas('top', fn ($top) => $top === null);
    $this->get($this->community)->assertOk()->assertDontSeeText($theirPost->body);
    $this->get($this->community.'/featured')->assertOk()->assertDontSee('Blue cup');
    $this->get($this->community.'/featured/'.$theirPost->id.'/photo')->assertNotFound();
    $this->get($link($theirPost).'/photo')->assertNotFound();
    $this->getJson($link($theirPost))->assertNotFound();
    $this->get($link($orphan))->assertNotFound()->assertSeeText('This discussion is unavailable')->assertDontSeeText($orphan->body);
    $this->get($this->community.'/posts/'.$theirPost->id)->assertNotFound()
        ->assertHeaderContains('Cache-Control', 'no-store')->assertSeeText('This discussion is unavailable')->assertDontSeeText($theirPost->body);
    $this->postJson($link($orphan).'/like', ['liked' => true])->assertNotFound();
    $this->postJson($link($theirPost).'/like', ['liked' => true])->assertNotFound();
    $this->postJson($this->community.'/posts/'.$theirPost->id.'/comments', ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'A stale reply'])->assertNotFound();
    $this->actingAs($this->operator)->post($this->review.'/'.$pending->id, ['action' => 'approve'])->assertConflict();
    expect($pending->fresh()->status)->toBe('pending');
    $this->withSession(['marketplace_identity' => $this->other->id])->get($link($own))->assertNotFound();
    $this->get($thread)->assertSeeText($hidden->body)->assertDontSeeText($seen->body);
    $this->withSession(['marketplace_identity' => $third->id])->get($thread)->assertSeeText($hidden->body)->assertSeeText($seen->body)->assertViewHas('top', $hidden->id);
    DB::table('marketplace_friendships')->where('low_id', $this->shopper->id)->update(['low_blocked' => false]);
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($link($theirPost).'/photo')->assertOk();
});

test('blocked comments stop affecting inbox counts and page boundaries in threads and photo viewers', function () {
    $third = Identity::create(['email' => 'neighbor@example.test', 'active' => true]);
    $make = fn ($author, $parent = null) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $author->id, 'actor_kind' => 'customer',
        'public_name' => 'Shopper', 'body' => 'A question', 'parent_id' => $parent?->id, 'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $root = $make($this->shopper);
    CommunityPhoto::create(['entry_id' => $root->id, 'alt' => 'Teacup', 'jpeg' => base64_encode('fixture')]);
    $first = $make($this->other, $root);
    app(\App\Services\Marketplace\MarketplaceNotifications::class)->communityReviewed($first);
    foreach (range(1, 20) as $i) {
        $last = $make($third, $root);
    }
    $url = $this->community.'/entries/'.$root->id;
    $link = $this->community.'/entries/'.$last->id;
    $thread = $this->community.'/posts/'.$root->id;
    $inbox = $this->market.'/account/notifications';
    $this->withSession(['marketplace_identity' => $this->shopper->id])->get($link)->assertRedirect($thread.'?page=2#community-'.$last->id);
    $this->get($inbox)->assertSee('Someone commented on your post.');
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'low_blocked' => true]);
    $this->get($inbox)->assertOk()->assertDontSee('Someone commented on your post.');
    $this->get($link)->assertRedirect($thread.'?page=1#community-'.$last->id);
    $this->getJson($url)->assertOk()->assertJsonPath('total', 20)->assertJsonPath('next', null)->assertJsonPath('comments.19.url', $link);
    expect(CommunityEntry::forFeed($this->shopper)->findOrFail($root->id)->replies_count)->toBe(20);
});

test('guest discussion sign-in restores a visible target and never reacts on the shopper’s behalf', function (string $target) {
    \Illuminate\Support\Facades\Mail::fake();
    config(['marketplace.basket_design_preview' => true]);
    $export = function ($response, $name) {
        if (getenv('DISCUSSION_LOGIN_FIXTURES') === '1') {
            $folder = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
            file_put_contents($folder.'/discussion-login-'.$name.'.html', $response->getContent());
        }
    };
    if (getenv('DISCUSSION_LOGIN_FIXTURES') === '1') {
        $this->withVite();
    }
    $make = fn ($parent = null) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $this->other->id, 'actor_kind' => 'customer',
        'public_name' => 'Mae', 'body' => $parent ? 'Find us near the flower stall.' : 'The first batch of speckled cups is out of the kiln.',
        'parent_id' => $parent?->id, 'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $post = $make();
    if ($target === 'reply') {
        foreach (range(1, 20) as $i) {
            $make($post);
        }
    }
    $reply = $make($post);
    $thread = $this->community.'/posts/'.$post->id;
    $guest = $this->get($thread.($target === 'reply' ? '?page=2' : ''))->assertOk()
        ->assertSee('return_to=comment-'.$post->id, false)->assertSee('return_to=entry-'.$post->id, false)
        ->assertSee('return_to=entry-'.$reply->id, false);
    $intent = ['role' => 'customer', 'return_to' => match ($target) {
        'post' => 'entry-'.$post->id, 'reply' => 'entry-'.$reply->id, default => 'comment-'.$post->id,
    }];
    $login = $this->market.'/account?'.http_build_query($intent);
    $entry = $this->get($login)->assertOk()->assertSee('You’ll return to the discussion.')
        ->assertSee('name="return_to" value="'.$intent['return_to'].'"', false);
    $this->get($this->market.'/join/shopper?'.http_build_query($intent))->assertOk()
        ->assertSee('name="return_to" value="'.$intent['return_to'].'"', false);
    if ($target === 'password') {
        $password = 'example-for-test';
        \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1,
            'password_hash' => \Illuminate\Support\Facades\Hash::make($password)]);
        $credentials = [...$intent, 'email' => $this->shopper->email];
        $this->from($login)->post($this->market.'/account/password', [...$credentials, 'password' => 'wrong'])
            ->assertRedirect($login)->assertSessionHasErrors('email');
        $this->get($login)->assertOk()->assertSee('name="return_to" value="'.$intent['return_to'].'"', false);
        $this->post($this->market.'/account/password', [...$credentials, 'password' => $password])
            ->assertRedirect($thread.'#add-comment');
        $this->assertDatabaseCount('marketplace_community_likes', 0);

        return;
    }
    $this->post($this->market.'/account/link', [...$intent, 'email' => $this->shopper->email, 'entry' => 'signin'])->assertRedirect($login);
    $link = \Illuminate\Support\Facades\Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->get($link)->assertOk()->assertSee('name="return_to" value="'.$intent['return_to'].'"', false);
    if ($target === 'blocked') {
        DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'low_blocked' => true]);
    } elseif ($target === 'withdrawn') {
        $post->update(['status' => 'withdrawn']);
    }
    $response = $this->post($link);
    $this->assertDatabaseCount('marketplace_community_likes', 0);
    expect(CommunityEntry::count())->toBe($target === 'reply' ? 22 : 2);
    if (in_array($target, ['blocked', 'withdrawn'], true)) {
        $response->assertRedirect($this->market.'/stories')->assertSessionHas('status', 'This discussion is no longer available.');

        return;
    }
    if ($target === 'reply') {
        $response->assertRedirect($this->community.'/entries/'.$reply->id);
        $this->get($response->headers->get('Location'))->assertRedirect($thread.'?page=2#community-'.$reply->id);

        return;
    }
    $response->assertRedirect($thread.($target === 'post' ? '#story-actions-'.$post->id : '#add-comment'));
    $signed = $this->get($thread)->assertOk()->assertSee('id="add-comment"', false)->assertSee('id="story-actions-'.$post->id.'"', false);
    if ($target === 'comment') {
        $draft = ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'Will you bring a blue cup?'];
        $this->postJson($thread.'/comments', $draft)->assertOk()->assertJsonPath('status', 'Posted');
        $this->postJson($thread.'/comments', $draft)->assertOk()->assertJsonPath('status', 'Posted');
        $saved = CommunityEntry::where('identity_id', $this->shopper->id)->sole();
        expect($saved->parent_id)->toBe($post->id)->and($saved->status)->toBe('published');
    }
    if ($target === 'comment' && getenv('DISCUSSION_LOGIN_FIXTURES') === '1') {
        $export($guest, 'guest');
        $export($entry, 'login');
        $export($signed, 'signed');
        $export($this->get($this->market.'/account')->assertOk(), 'account');
    }
})->with(['post', 'comment', 'blocked', 'withdrawn', 'reply', 'password']);

test('discussion destinations reject malformed identifiers and external URLs', function () {
    foreach (['comment-0', 'entry-01', 'comment-2?next=3', 'entry-1/2', 'https://example.test', ['comment-4'], "entry-2\n"] as $bad) {
        expect(\App\Services\Marketplace\MemberSession::shopperIntent(['return_to' => $bad]))->toBe([]);
    }
});
