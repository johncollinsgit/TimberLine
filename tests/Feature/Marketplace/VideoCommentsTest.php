<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('marketplace_video');
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'community-market.test', 'marketplace.checkout_provider' => 'shopify',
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
    $this->host = 'https://community-market.test';
    $this->review = 'https://app.community.test/marketplace/operations/community';
    $this->shopper = Identity::create(['email' => 'nonpublic@example.test', 'name' => 'Private personal name', 'active' => true]);
    $this->other = Identity::create(['email' => 'reporter@example.test', 'active' => true]);
    $this->asMember = fn ($who) => $this->withSession(['marketplace_identity' => $who->id]);
    $this->maker = Maker::create(['slug' => 'clay', 'name' => 'Clay studio', 'city' => 'Easley', 'story' => 'Local clay.', 'status' => 'approved']);
    Storage::disk('marketplace_video')->put('render.mp4', 'local fixture');
    $this->film = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Pottery demo', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'private/raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $this->page = $this->host.'/watch/'.$this->film->id;
    $this->postUrl = $this->page.'/comments';
    $this->backToFilm = $this->page.'?comments='.$this->film->id.'#video-comments-'.$this->film->id;
    $this->question = ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'body' => 'What clay did you use?', 'video_revision' => 2, 'promise' => '1'];
});

test('video comments need consent and review and stay out of unrelated posts and private identities', function () {
    $this->get($this->page)->assertOk()->assertSeeText('Sign in to comment')->assertDontSee('name="body"', false);
    $this->post($this->postUrl, $this->question)->assertForbidden();
    ($this->asMember)($this->shopper)->get($this->page)->assertOk()->assertSeeText('Leave a comment')->assertSee($this->postUrl);
    $this->post($this->postUrl, [...$this->question, 'actor' => 'maker:'.$this->maker->id])->assertForbidden();
    $this->post($this->postUrl, [...$this->question, 'promise' => '0', 'body' => ' '])->assertRedirect($this->backToFilm)
        ->assertSessionHasErrorsIn('videoComment'.$this->film->id, ['promise', 'body']);
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->post($this->postUrl, $this->question)->assertRedirect($this->backToFilm);
    $this->get($this->page)->assertSeeText('Your comment is waiting for review.')->assertDontSeeText($this->question['body']);
    $this->post($this->postUrl, $this->question)->assertRedirect();
    $item = CommunityEntry::sole();
    expect($item->status)->toBe('pending')->and($item->public_name)->toBe('Market member')->and($item->video_id)->toBe($this->film->id);
    ($this->asMember)($this->other)->get($this->page)->assertDontSeeText($item->body);
    $this->actingAs($this->operator)->get($this->review)->assertOk()->assertSeeText('Video comment')->assertSeeText($item->body);
    $this->post($this->review.'/'.$item->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->page)->assertSeeText($item->body)->assertDontSee($this->shopper->email)->assertDontSeeText($this->shopper->name);
    $this->get($this->host.'/community')->assertOk()->assertDontSeeText($item->body);
    $this->get($this->host.'/community/entries/'.$item->id)->assertNotFound();
    $this->post($this->host.'/community/posts/'.$item->id.'/comments', [...$this->question, 'request_key' => (string) Str::uuid()])->assertNotFound();
    $this->post($this->postUrl.'/'.$item->id.'/withdraw')->assertNotFound();
    $report = $this->postUrl.'/'.$item->id.'/report';
    $this->post($report, ['topic' => 'off_topic', 'reason' => 'A private concern'])->assertRedirect($this->backToFilm);
    $this->post($report, ['topic' => 'spam', 'reason' => 'A second reason'])->assertRedirect();
    $this->get($this->page)->assertDontSee('A private concern');
    $this->get($this->review.'?filter=reported')->assertOk()->assertSeeText('A private concern')->assertDontSeeText('A second reason');
    $this->post($this->review.'/'.$item->id, ['action' => 'hide'])->assertRedirect();
    $this->get($this->page)->assertDontSeeText($item->body);
    $this->post($report, ['reason' => 'Hidden'])->assertNotFound();
});

test('watch comments and replies link to the chosen public actor without revealing the account behind a shop', function () {
    config(['marketplace.basket_design_preview' => true]);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $this->shopper->id, 'public_name' => 'Rowan', 'discoverable' => true],
        ['identity_id' => $this->other->id, 'public_name' => $this->maker->name, 'discoverable' => true],
    ]);
    $author = $this->host.'/community/network/profiles/person/'.$this->shopper->id;
    $owner = $this->host.'/community/network/profiles/person/'.$this->other->id;
    $business = $this->host.'/makers/'.$this->maker->slug;
    $comment = CommunityEntry::create(['identity_id' => $this->shopper->id, 'request_key' => (string) Str::uuid(),
        'actor_kind' => 'customer', 'public_name' => 'Rowan', 'body' => 'Is this porcelain?',
        'video_id' => $this->film->id, 'video_revision' => 2, 'status' => 'published', 'published_at' => now()]);
    CommunityEntry::create(['identity_id' => $this->other->id, 'request_key' => (string) Str::uuid(), 'parent_id' => $comment->id,
        'actor_kind' => 'maker', 'maker_id' => $this->maker->id, 'public_name' => $this->maker->name, 'body' => 'Yes!',
        'video_id' => $this->film->id, 'video_revision' => 2, 'status' => 'published', 'published_at' => now()]);
    $event = Market::create(['name' => 'Pottery Fair', 'slug' => 'pottery-fair', 'status' => 'published', 'address' => 'Town Hall',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(2), 'created_by' => $this->operator->id, 'timezone' => 'America/New_York']);
    CommunityEntry::create(['identity_id' => $this->other->id, 'request_key' => (string) Str::uuid(), 'parent_id' => $comment->id,
        'actor_kind' => 'market', 'market_id' => $event->id, 'public_name' => $event->name, 'body' => 'Come see it on Saturday.',
        'video_id' => $this->film->id, 'video_revision' => 2, 'status' => 'published', 'published_at' => now()]);
    $this->get($this->page)->assertOk()->assertSee('href="'.$author.'">Rowan</a>', false)
        ->assertSee('href="'.$business.'">Clay studio</a>', false)
        ->assertSee('href="'.$this->host.'/markets/pottery-fair">Pottery Fair</a>', false)->assertDontSee($owner);
    $comment->update(['public_name' => 'Pen name']);
    $this->get($this->page)->assertSeeText('Pen name')->assertDontSee($author);
});

test('signing in to a long film reopens its comments without submitting anything', function () {
    $this->film->update(['format' => 'long']);
    IdentityFactor::create(['identity_id' => $this->shopper->id, 'version' => 1, 'password_hash' => Hash::make('fictional-watch-only')]);
    $export = function (string $name, $page) {
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/video-alert-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
    }
    $intent = ['role' => 'customer', 'return_to' => 'film-'.$this->film->id];
    $signin = $this->host.'/account?'.http_build_query($intent);
    $password = $this->host.'/account/password';
    $export('long-guest', $this->get($this->backToFilm)->assertOk()->assertSee($signin)->assertSee('data-film-login', false));
    $export('long-signin', $this->get($signin)->assertOk()->assertSee('You’ll return to this video’s comments.')
        ->assertSee('name="return_to" value="'.$intent['return_to'].'"', false));
    $credentials = ['email' => $this->shopper->email, 'password' => 'fictional-watch-only'];
    $this->post($password, $intent + ['password' => 'incorrect'] + $credentials)
        ->assertRedirect($this->host.'/account?return_to=film-'.$this->film->id.'&role=customer')->assertSessionHasErrors('email');
    $this->post($password, $intent + $credentials)->assertRedirect($this->backToFilm);
    $export('long-returned', $this->get($this->backToFilm)->assertOk()->assertSee('data-video-thread class="watch-about"  open', false)
        ->assertSee('data-public-comment', false)->assertDontSeeText($this->question['body']));
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    $this->post($this->host.'/account/logout')->assertRedirect();
    $this->film->update(['status' => 'pending']);
    $this->post($password, $intent + $credentials)->assertRedirect($this->host.'/watch');
    $this->assertDatabaseCount('marketplace_community_entries', 0);
    Http::assertNothingSent();
});

test('comments remain bound to the exact public edition even across moderation, replay, and withdrawal', function () {
    $otherFilm = $this->film->replicate()->fill(['title' => 'A different piece']);
    $otherFilm->save();
    $otherPage = $this->host.'/watch/'.$otherFilm->id;
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $entry = CommunityEntry::sole();
    $this->post($otherPage.'/comments', $this->question)->assertConflict();
    $this->film->update(['revision' => 3]);
    $this->post($this->postUrl, $this->question)->assertConflict();
    $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertConflict();
    $this->film->update(['revision' => 2]);
    $this->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->page)->assertSeeText($entry->body);
    // The same feed can also contain the original short. Only its own panel may show this comment.
    $otherFeed = $this->get($otherPage)->assertOk();
    $panel = Str::before(Str::after($otherFeed->getContent(), 'id="video-comments-'.$otherFilm->id.'"'), '</section>');
    expect($panel)->toContain('Leave a comment')->not->toContain($entry->body);
    $this->post($otherPage.'/comments/'.$entry->id.'/withdraw')->assertNotFound();
    $this->film->update(['revision' => 3]);
    $this->get($this->page)->assertDontSeeText($entry->body);
    $this->film->update(['status' => 'draft']);
    $this->post($this->postUrl, [...$this->question, 'video_revision' => 3])->assertNotFound();
    $this->post($this->host.'/community/entries/'.$entry->id.'/withdraw')->assertRedirect();
    expect($entry->fresh()->status)->toBe('withdrawn');
});

test('maker comments return to the correct clip with a signed context and escaped text', function () {
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->shopper->id, 'role' => 'owner', 'active' => true]);
    $clips = $this->host.'/watch/clips?maker=clay';
    $shelf = ($this->asMember)($this->shopper)->get($clips)->assertOk()->assertSee('name="clip_origin"', false);
    preg_match('/name="clip_origin" value="([^"]+)"/', $shelf->getContent(), $matches);
    $input = [...$this->question, 'actor' => 'maker:'.$this->maker->id, 'public_name' => 'Fake brand', 'clip_origin' => $matches[1], 'body' => 'Clay <script>alert(3)</script>'];
    $this->post($this->postUrl, $input)->assertRedirect($this->host.'/watch/clips?comments='.$this->film->id.'&maker=clay#clip-'.$this->film->id);
    $entry = CommunityEntry::sole();
    expect($entry->public_name)->toBe('Clay studio');
    $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();
    $this->get($clips)->assertOk()->assertSee($input['body'])->assertDontSee($input['body'], false);
    $this->post($this->postUrl.'/'.$entry->id.'/withdraw', ['clip_origin' => 'https://untrusted.invalid'])->assertRedirect($this->backToFilm);
    $this->get($clips)->assertDontSee($input['body']);
});

test('older comments stay on their clip and invalid reports return privately to the same page', function () {
    foreach (range(1, 11) as $index) {
        $comment = CommunityEntry::create(['identity_id' => $this->shopper->id, 'actor_kind' => 'customer', 'public_name' => 'Market member',
            'video_id' => $this->film->id, 'video_revision' => 2, 'request_key' => (string) Str::uuid(),
            'status' => 'published', 'published_at' => now(), 'body' => 'Comment number '.$index.'.']);
        $oldest ??= $comment->id;
    }
    $clips = $this->host.'/watch/clips?maker=clay';
    $page = $this->host.'/watch/clips?comments='.$this->film->id.'&maker=clay&comments_page=2#clip-'.$this->film->id;
    ($this->asMember)($this->other)->get($clips)->assertOk()->assertSee($page)->assertDontSeeText('Comment number 1.');
    // The discussion link must still select this clip after it falls beyond the first batch.
    foreach (range(1, 7) as $index) {
        $this->film->replicate()->fill(['title' => 'Newer demo '.$index])->save();
    }
    $this->get($clips)->assertOk()->assertDontSee('id="clip-'.$this->film->id.'"', false);
    $second = $this->get($page)->assertOk()->assertSeeText('Comment number 1.')->assertDontSeeText('Comment number 11.')
        ->assertSeeInOrder(['id="clip-'.$this->film->id.'"', 'id="video-comments-'.$this->film->id.'"', 'Newer demo 7'], false);
    preg_match('/name="clip_origin" value="([^"]+)"/', $second->getContent(), $matches);
    $response = $this->post($this->postUrl.'/'.$oldest.'/report', ['topic' => 'invalid', 'reason' => 'Only for review',
        'comments_page' => 2, 'clip_origin' => $matches[1]]);
    $response->assertSessionHasErrorsIn('videoReport'.$oldest, ['topic'])->assertRedirect();
    $this->get($response->headers->get('location'))->assertOk()->assertSee('Only for review');
    ($this->asMember)($this->shopper)->get($page)->assertDontSee('Only for review');
    $this->shopper->update(['active' => false]);
    $this->get($this->page)->assertDontSeeText('Comment number');
});

test('maker profiles separate portrait shorts from films and keep disclosures on the linked posters', function () {
    $this->film->update(['duration' => 14, 'studio_options' => ['paid' => true]]);
    $long = $this->film->replicate()->fill(['format' => 'long', 'duration' => 3662, 'title' => 'Clay & glaze', 'studio_options' => ['altered' => true]]);
    $long->save();
    $this->get($this->host.'/makers/clay')->assertOk()
        ->assertSeeInOrder(['id="maker-videos"', 'mm-profile-shorts', 'href="'.$this->page.'"', $this->page.'/poster.jpg',
            'Watch Pottery demo by Clay studio', 'Paid promotion', '0:14', 'mm-profile-films', 'href="'.$this->host.'/watch/'.$long->id.'"',
            'Watch Clay &amp; glaze by Clay studio', 'Includes realistic altered or synthetic footage', '1:01:02'], false)
        ->assertDontSee('film-play')->assertDontSee('data-video-template')->assertDontSeeText('Share video');
    $this->get($this->host.'/makers/clay?section=products')->assertOk()->assertDontSee('id="maker-videos"', false);
});

test('native views come from playback, stay deduplicated and never count a preview', function (string $format) {
    $this->film->update(['format' => $format, 'views' => 107]);
    $this->get($this->host.'/makers/clay')->assertOk()->assertSee('href="'.$this->page.'"', false)
        ->assertSee($this->page.'/poster.jpg')->assertDontSee('data-video-views=')->assertDontSee('data-video-like=')->assertDontSee('data-video-comment=');
    $feeds = $format === 'short' ? [$this->host.'/watch/clips', $this->host.'/watch?format=short'] : [$this->host.'/watch'];
    foreach ([$this->host.'/stories', $this->page, $this->host.'/watch/live', ...$feeds] as $url) {
        $this->get($url)->assertOk()->assertSee('data-video-views="'.$this->film->id.'"', false)
            ->assertSeeText('107 views')->assertSee('Sign in to like this video')->assertSee('data-video-comment="'.$this->film->id.'"', false);
    }
    expect($this->film->refresh()->views)->toEqual(107);
    // The host middleware selects the marketplace cookie on the first visit.
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->post($this->page.'/play')->assertNoContent()->assertHeader('X-Video-Views', '108');
    $this->post($this->page.'/play')->assertNoContent()->assertHeader('X-Video-Views', '108');
    $this->get($this->page)->assertSeeText('108 views');
    $this->travel(25)->hours();
    $this->post($this->page.'/play')->assertNoContent()->assertHeader('X-Video-Views', '109');
})->with(['short', 'long']);

test('public video likes belong to a signed-in member and an exact edition independently of saves', function () {
    $url = $this->page.'/like';
    $like = ['video_revision' => 2, 'liked' => true];
    $this->postJson($url, $like)->assertForbidden();
    ($this->asMember)($this->shopper)->postJson($url, [])->assertUnprocessable();
    $this->postJson($url, $like)->assertExactJson(['liked' => true, 'likes' => 1]);
    $this->postJson($url, $like)->assertExactJson(['liked' => true, 'likes' => 1]);
    foreach ([$this->page, $this->host.'/watch/clips', $this->host.'/watch?format=short', $this->host.'/stories'] as $target) {
        $this->get($target)->assertOk()->assertSee('aria-label="Unlike video"', false)->assertDontSee('Private personal name');
    }
    ($this->asMember)($this->other)->get($this->page)->assertSee('aria-label="Like video"', false);
    $this->postJson($url, $like)->assertExactJson(['liked' => true, 'likes' => 2]);
    $this->postJson($url, [...$like, 'liked' => false])->assertExactJson(['liked' => false, 'likes' => 1]);
    $this->assertDatabaseCount('marketplace_video_likes', 1);
    $this->shopper->update(['active' => false]);
    $this->postJson($url, $like)->assertExactJson(['liked' => true, 'likes' => 1]);
    $this->film->update(['revision' => 3]);
    $this->postJson($url, $like)->assertConflict();
    $this->get($this->page)->assertSee('aria-label="Like video"', false)->assertSee('class="video-total" aria-live="polite">0', false);
    $this->postJson($url, [...$like, 'video_revision' => 3])->assertExactJson(['liked' => true, 'likes' => 1]);
    $this->other->update(['active' => false]);
    $this->postJson($url, $like)->assertForbidden();
});

test('a stale like cannot target a withdrawn, private, future or unavailable video or maker', function () {
    $like = ['video_revision' => 2, 'liked' => true];
    ($this->asMember)($this->shopper);
    foreach (['draft', 'pending', 'unlisted', 'rejected'] as $status) {
        $this->film->update(['status' => $status]);
        $this->postJson($this->page.'/like', $like)->assertNotFound();
    }
    $this->film->update(['status' => 'approved', 'publish_at' => now()->addHour()]);
    $this->postJson($this->page.'/like', $like)->assertNotFound();
    $this->film->update(['publish_at' => now()->subMinute()]);
    $this->maker->update(['status' => 'paused']);
    $this->postJson($this->page.'/like', $like)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    Storage::disk('marketplace_video')->delete('render.mp4');
    $this->postJson($this->page.'/like', $like)->assertNotFound();
    $this->assertDatabaseCount('marketplace_video_likes', 0);
});

test('only visible replies count, with no discussion shortcut when a maker has disabled comments', function () {
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $comment = CommunityEntry::sole();
    $this->get($this->page)->assertSee('class="video-total">0</span>', false);
    $comment->update(['status' => 'published', 'published_at' => now()]);
    foreach ([$this->host.'/stories', $this->page, $this->host.'/watch/clips'] as $url) {
        $this->get($url)->assertSee('class="video-total">1</span>', false);
    }
    $comment->update(['status' => 'reported']);
    $this->get($this->page)->assertSee('class="video-total">0</span>', false);
    $comment->update(['status' => 'published']);
    $this->film->update(['studio_options' => ['comments' => false]]);
    $this->get($this->host.'/watch/clips')->assertDontSee('data-video-comment=')->assertDontSeeText($this->question['body']);
    $this->film->update(['studio_options' => ['children' => true]]);
    $this->get($this->page)->assertDontSee('data-video-comment=')->assertDontSeeText($this->question['body']);
});

it('routes an approved question to the maker and returns the shopper to the exact approved reply on an older page', function () {
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    $notices = app(\App\Services\Marketplace\MarketplaceNotifications::class);
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $question = CommunityEntry::sole();
    expect($notices->inbox($this->other)->where('kind', 'video_question')->exists())->toBeFalse();
    $this->actingAs($this->operator)->post($this->review.'/'.$question->id, ['action' => 'approve'])->assertRedirect();
    expect($notices->inbox($this->other)->where('kind', 'video_question')->value('subject_id'))->toBe($question->id);
    ($this->asMember)($this->other)->get($this->page)->assertSee('data-reply-to="'.$question->id.'"', false);
    $reply = [...$this->question, 'reply_to' => $question->id, 'actor' => 'maker:'.$this->maker->id,
        'request_key' => (string) Str::uuid(), 'body' => 'Carolina red clay.'];
    $this->post($this->postUrl, $reply)->assertRedirect();
    $this->post($this->postUrl, $reply)->assertRedirect();
    $answer = CommunityEntry::where('parent_id', $question->id)->sole();
    $jump = $this->host.'/watch/discussion/'.$answer->id;
    $this->get($jump)->assertNotFound();
    $this->post($this->review.'/'.$answer->id, ['action' => 'approve'])->assertRedirect();
    ($this->asMember)($this->other)->get($this->host.'/community/mine')->assertOk()->assertSee($jump)->assertSeeText('View reply');
    expect($notices->inbox($this->shopper)->where('kind', 'video_reply')->sole()->subject_id)->toBe($answer->id);
    expect($notices->inbox($this->other)->where('kind', 'video_reply')->exists())->toBeFalse();
    for ($i = 0; $i < 11; $i++) {
        $another = $question->fresh()->replicate();
        $another->forceFill(['request_key' => (string) Str::uuid(), 'body' => 'Next visitor '.$i, 'published_at' => now()->addMinute()])->save();
    }
    ($this->asMember)($this->shopper)->post($this->postUrl, [...$this->question,
        'request_key' => (string) Str::uuid(), 'reply_to' => $answer->id])->assertNotFound();
    $link = $this->get($jump)->assertRedirect()->headers->get('Location');
    expect($link)->toEndWith('#answer-'.$answer->id);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
    }
    $opened = $this->get($link)->assertOk()->assertSee('data-focus-answer', false)->assertSeeText($reply['body'])->assertDontSeeText('Next visitor 10');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/watch-answer.html', $opened->getContent());
        $this->maker->update(['image_url' => '/images/marketplace/categories/ceramics.jpg']);
        foreach (['maker' => $this->other, 'shopper' => $this->shopper] as $role => $member) {
            $alerts = ($this->asMember)($member)->get($this->host.'/account/notifications')->assertOk();
            file_put_contents($directory.'/video-alert-'.$role.'.html', $alerts->getContent());
            $event = $notices->inbox($member)->where('kind', $role === 'maker' ? 'video_question' : 'video_reply')->sole();
            $destination = $this->post($this->host.'/account/notifications/'.$event->event_key.'/discussion')
                ->assertRedirect()->headers->get('Location');
            $panel = $this->get($destination)->assertOk()->assertSee('Back to notifications');
            file_put_contents($directory.'/video-alert-open-'.$role.'.html', $panel->getContent());
        }
        CommunityEntry::where('body', 'like', 'Next visitor %')->where('body', '!=', 'Next visitor 0')->delete();
        $example = CommunityEntry::where('body', 'Next visitor 0')->sole();
        $example->update(['public_name' => 'June', 'body' => 'That glaze looks like river stone.', 'identity_id' => $this->other->id]);
        $this->postJson($this->postUrl.'/'.$example->id.'/like', ['liked' => true, 'video_revision' => 2])->assertOk();
        file_put_contents($directory.'/watch-liked.html', $this->get($link)->assertOk()->getContent());
        $this->withoutVite();
    }
    $this->assertDatabaseMissing('marketplace_product_preferences', ['identity_id' => $this->shopper->id]);
    $this->film->update(['studio_options' => ['comments' => false]]);
    $this->get($jump)->assertNotFound();
    expect($notices->inbox($this->shopper)->where('kind', 'video_reply')->exists())->toBeFalse();
    $this->film->update(['studio_options' => ['comments' => true]]);
    $this->post($this->postUrl.'/'.$question->id.'/withdraw')->assertRedirect();
    $this->get($jump)->assertNotFound();
    $this->get($this->page.'?comments='.$this->film->id.'&comments_page=2')->assertDontSeeText($reply['body']);
    expect($notices->inbox($this->shopper)->where('kind', 'video_reply')->exists())->toBeFalse();
});

it('requires a visible root in the same edition and respects member blocks at submission and approval', function () {
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $question = CommunityEntry::sole();
    $reply = [...$this->question, 'request_key' => (string) Str::uuid(), 'reply_to' => $question->id];
    ($this->asMember)($this->other)->post($this->postUrl, $reply)->assertNotFound();
    $this->actingAs($this->operator)->post($this->review.'/'.$question->id, ['action' => 'approve'])->assertRedirect();
    $another = $this->film->replicate();
    $another->save();
    $this->post($this->host.'/watch/'.$another->id.'/comments', $reply)->assertNotFound();
    $this->post($this->postUrl, $reply)->assertRedirect();
    $answer = CommunityEntry::where('parent_id', $question->id)->sole();
    \Illuminate\Support\Facades\DB::table('marketplace_friendships')->insert([
        'actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'low_blocked' => true,
    ]);
    $this->post($this->postUrl, [...$reply, 'request_key' => (string) Str::uuid()])->assertForbidden();
    $this->post($this->review.'/'.$answer->id, ['action' => 'approve'])->assertStatus(409);
    expect($answer->fresh()->status)->toBe('pending');
    $this->film->increment('revision');
    $this->post($this->postUrl, [...$reply, 'video_revision' => 3])->assertNotFound();
});

it('lets a member mute new video alerts without affecting other members or replaying muted alerts', function () {
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    $alerts = $this->host.'/account/notifications/video-alerts';
    $this->post($alerts, ['enabled' => '0'])->assertForbidden();
    ($this->asMember)($this->other)->post($alerts, ['enabled' => 'sometimes'])->assertSessionHasErrors('enabled');
    $this->post($alerts, ['enabled' => '0', 'identity_id' => $this->shopper->id])->assertRedirect();
    $this->get($this->host.'/account/notifications/preferences')->assertOk()->assertSeeText('Turn on video alerts');
    expect($this->shopper->fresh()->video_notices_muted_at)->toBeNull();
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $this->actingAs($this->operator)->post($this->review.'/'.CommunityEntry::sole()->id, ['action' => 'approve'])->assertRedirect();
    ($this->asMember)($this->other)->post($alerts, ['enabled' => '1'])->assertRedirect();
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['kind' => 'video_question']);
    ($this->asMember)($this->shopper)->post($this->postUrl, [...$this->question, 'request_key' => (string) Str::uuid()])->assertRedirect();
    $this->post($this->review.'/'.CommunityEntry::latest('id')->first()->id, ['action' => 'approve'])->assertRedirect();
    ($this->asMember)($this->other)->get($this->host.'/account/notifications')->assertOk()->assertSeeText('Open question');
    Http::assertNothingSent();
});

it('mutes replies for one video while keeping other alerts and the followed maker', function () {
    $fixture = getenv('VIDEO_PREFERENCES_FIXTURES');
    if ($fixture) {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
    }
    $capture = function (string $stage, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/alert-settings-'.$stage.'.html', $response->getContent());
        }
    };
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    $otherFilm = $this->film->replicate();
    $otherFilm->fill(['title' => 'Glazing workshop'])->save();
    $notices = $this->host.'/account/notifications';
    $settings = $notices.'/preferences';
    $selected = $settings.'?video='.$this->film->id;
    $post = $notices.'/video-alerts';
    $approve = function (MakerVideo $video, Identity $member, string $body, ?CommunityEntry $parent = null): CommunityEntry {
        $data = ['body' => $body, 'request_key' => (string) Str::uuid()] + $this->question;
        if ($parent) {
            $data['reply_to'] = $parent->id;
        }
        ($this->asMember)($member)->post($this->host.'/watch/'.$video->id.'/comments', $data)->assertSessionHasNoErrors();
        $entry = CommunityEntry::where('request_key', $data['request_key'])->sole();
        $this->actingAs($this->operator)->post($this->review.'/'.$entry->id, ['action' => 'approve'])->assertRedirect();

        return $entry;
    };
    $question = $approve($this->film, $this->shopper, 'Which clay works for a mug?');
    $original = $approve($this->film, $this->other, 'I used stoneware clay.', $question);
    ($this->asMember)($this->shopper)->post($this->host.'/makers/'.$this->maker->slug.'/follow', ['following' => 1])->assertRedirect();
    $inbox = $this->get($notices)->assertOk()->assertSeeText($original->body);
    $capture('inbox', $inbox->assertSee($selected));
    $capture('single', $this->get($selected)->assertOk()->assertSeeTextInOrder(['Alert settings', 'Pottery demo', 'Mute this video']));
    $this->flushSession();
    $this->get($selected)->assertRedirect($this->host.'/account');
    $this->post($post, ['enabled' => 0, 'video' => $this->film->id])->assertForbidden();
    ($this->asMember)($this->shopper);
    foreach ([1, 2] as $attempt) {
        $this->post($post, ['enabled' => 0, 'video' => $this->film->id, 'view' => 'video', 'identity_id' => $this->other->id])
            ->assertStatus(303)->assertRedirect($selected);
    }
    $capture('muted', $this->get($selected)->assertOk()->assertSeeText('Unmute this video'));
    $capture('settings', $this->get($settings)->assertOk()
        ->assertSeeTextInOrder(['Video alerts', 'Market alerts', 'Email and text', 'Muted videos', 'Pottery demo', 'Unmute'])
        ->assertSee(route('marketplace.public.plus.preferences')));
    $capture('market', $this->get(route('marketplace.public.plus.preferences'))->assertOk()
        ->assertSeeTextInOrder(['Market alerts', 'All alert settings', 'Text alerts', 'Market Monday', 'Saved events'])
        ->assertSee($settings));
    $hidden = $approve($this->film, $this->other, 'A muted reply is still visible in the discussion.', $question);
    $anotherQuestion = $approve($otherFilm, $this->shopper, 'What makes the colored glaze?');
    $anotherReply = $approve($otherFilm, $this->other, 'The glaze contains iron.', $anotherQuestion);
    ($this->asMember)($this->shopper)->get($this->page)->assertSeeText($hidden->body);
    $this->get($notices)->assertOk()->assertSeeText($original->body)->assertSeeText($anotherReply->body)->assertDontSeeText($hidden->body);
    $this->assertDatabaseHas('marketplace_maker_follows', ['identity_id' => $this->shopper->id, 'maker_id' => $this->maker->id]);
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['identity_id' => $this->shopper->id, 'kind' => 'video_reply', 'subject_id' => $hidden->id]);
    ($this->asMember)($this->other)->get($selected)->assertOk()->assertSeeText('Mute this video')->assertDontSeeText('Unmute this video');
    ($this->asMember)($this->shopper)->post($post, ['enabled' => 0])->assertStatus(303)->assertRedirect($settings);
    $capture('all-off-settings', $this->get($settings)->assertOk()->assertSeeText('Turn on video alerts')->assertSeeText('Pottery demo'));
    $capture('all-off-video', $this->get($selected)->assertOk()
        ->assertSeeTextInOrder(['All video alerts are off', 'This video is also muted', 'Unmute this video']));
    $this->post($post, ['enabled' => 1, 'video' => $this->film->id, 'view' => 'video'])
        ->assertStatus(303)->assertRedirect($selected)->assertSessionHas('video_alerts_result', 'Removed from muted videos.');
    $capture('all-off-restored', $this->get($selected)->assertOk()->assertSeeText('All video alerts are off')
        ->assertDontSeeText('This video is also muted')->assertDontSeeText('Mute this video'));
    $capture('all-off-overview', $this->get($settings)->assertOk()
        ->assertSeeText('Turn on video alerts')->assertSeeText('No muted videos.'));
    expect($this->shopper->fresh()->video_notices_muted_at)->not->toBeNull();
    $whileOff = $approve($this->film, $this->other, 'This reply arrived while all alerts were off.', $question);
    ($this->asMember)($this->shopper)->get($notices)->assertOk()->assertDontSeeText($whileOff->body);
    $this->post($post, ['enabled' => 1])->assertStatus(303)->assertRedirect($settings);
    $capture('restored', $this->get($settings)->assertOk()->assertSeeText('No muted videos.'));
    $last = $approve($this->film, $this->other, 'New replies arrive after unmuting.', $question);
    ($this->asMember)($this->shopper)->get($notices)->assertOk()->assertSeeText($last->body)
        ->assertDontSeeText($hidden->body)->assertDontSeeText($whileOff->body);
    $this->post($post, ['enabled' => 0, 'video' => $this->film->id])->assertStatus(303);
    $this->film->update(['status' => 'draft']);
    $this->get($selected)->assertOk()->assertSeeText('This video is unavailable.')->assertDontSeeText($this->film->title);
    $this->get($settings)->assertOk()->assertSeeText('Unavailable video')->assertDontSeeText($this->film->title);
    $this->post($post, ['enabled' => 1, 'video' => $this->film->id])->assertRedirect($settings);
    $this->get($settings)->assertOk()->assertSeeText('No muted videos.');
    Http::assertNothingSent();
});

it('acknowledges the exact submitted question once and accepts a new question on a re-edited clip', function () {
    ($this->asMember)($this->shopper);
    $this->postJson($this->postUrl, ['promise' => 0] + $this->question)->assertUnprocessable()->assertJsonValidationErrors('promise');
    $receipt = $this->postJson($this->postUrl, $this->question)->assertOk()->assertJsonPath('status', 'pending');
    $key = $receipt->json('next_key');
    expect(Str::isUuid($key))->toBeTrue()->and($key)->not->toBe($this->question['request_key']);
    $this->postJson($this->postUrl, $this->question)->assertOk()->assertJsonPath('status', 'pending');
    $this->postJson($this->postUrl, ['body' => 'A different question'] + $this->question)->assertConflict();
    $this->postJson($this->postUrl, ['public_name' => 'A different name'] + $this->question)->assertConflict();
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->shopper->id, 'role' => 'owner', 'active' => true]);
    $this->postJson($this->postUrl, ['actor' => 'maker:'.$this->maker->id] + $this->question)->assertConflict();
    $original = CommunityEntry::sole();
    expect($original->body)->toBe($this->question['body']);
    $this->actingAs($this->operator)->post($this->review.'/'.$original->id, ['action' => 'approve'])->assertRedirect();
    $this->postJson($this->postUrl, $this->question)->assertOk()->assertJsonPath('status', 'published');
    $this->film->update(['revision' => 3]);
    $this->postJson($this->postUrl, $this->question)->assertConflict();
    $this->get($this->host.'/watch/discussion/'.$original->id)->assertNotFound();
    $this->get($this->host.'/community/mine')->assertOk()->assertDontSee('/watch/discussion/'.$original->id);
    $next = ['request_key' => $key, 'video_revision' => 3, 'body' => 'Is the new glaze matte?'] + $this->question;
    $this->postJson($this->postUrl, $next)->assertOk()->assertJsonPath('status', 'pending');
    $item = CommunityEntry::where('video_revision', 3)->sole();
    $this->post($this->review.'/'.$item->id, ['action' => 'approve'])->assertRedirect();
    $this->get($this->page)->assertSeeText($next['body'])->assertDontSeeText($original->body);
    $this->post($this->postUrl.'/'.$item->id.'/withdraw')->assertRedirect();
    $this->postJson($this->postUrl, $next)->assertConflict();
    expect(CommunityEntry::count())->toBe(2);
});

test('likes rank only published original comments in one edition and follow blocks, reports and withdrawals', function () {
    $make = fn (array $changes = []) => CommunityEntry::create($changes + [
        'request_key' => (string) Str::uuid(), 'identity_id' => $this->shopper->id, 'actor_kind' => 'customer',
        'video_id' => $this->film->id, 'video_revision' => 2, 'public_name' => 'Sam', 'body' => 'What glaze did you use?',
        'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $first = $make();
    $second = $make(['body' => 'Are these dishwasher safe?']);
    $answer = $make(['parent_id' => $first->id, 'identity_id' => $this->other->id, 'public_name' => 'Clay studio',
        'body' => 'A speckled ash glaze.', 'actor_kind' => 'maker', 'maker_id' => $this->maker->id]);
    $url = fn ($item) => $this->postUrl.'/'.$item->id.'/like';
    $vote = ['video_revision' => 2, 'liked' => true];
    $this->postJson($url($first), $vote)->assertForbidden();
    ($this->asMember)($this->shopper)->postJson($url($first), $vote)->assertForbidden();
    $this->postJson($url($answer), $vote)->assertExactJson(['liked' => true, 'likes' => 1, 'top' => null]);
    ($this->asMember)($this->other)->postJson($url($second), $vote)->assertJsonPath('top', $second->id);
    foreach ([1, 2] as $attempt) {
        $this->postJson($url($first), $vote)->assertExactJson(['liked' => true, 'likes' => 1, 'top' => $first->id]);
    }
    $this->get($this->page)->assertSee('data-top-comment="'.$first->id.'" >', false)
        ->assertSeeInOrder([$first->body, $answer->body, $second->body])->assertDontSee('Private personal name');
    $third = Identity::create(['email' => 'third@example.test', 'active' => true]);
    ($this->asMember)($third)->postJson($url($second), $vote)->assertJsonPath('top', $second->id);
    $this->postJson($url($second), ['liked' => false] + $vote)->assertJsonPath('top', $first->id);
    $first->update(['reported_at' => now()]);
    $this->postJson($url($answer), $vote)->assertJsonPath('top', $second->id);
    $this->postJson($url($make(['status' => 'pending'])), $vote)->assertNotFound();
    $this->postJson($url($make(['video_revision' => 1])), $vote)->assertNotFound();
    $this->postJson($url($first), ['video_revision' => 1] + $vote)->assertConflict();
    $first->update(['status' => 'withdrawn']);
    $this->postJson($url($answer), $vote)->assertNotFound();
    \Illuminate\Support\Facades\DB::table('marketplace_friendships')->insert([
        'actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'high_blocked' => true,
    ]);
    ($this->asMember)($this->other)->postJson($url($second), $vote)->assertForbidden();
    expect(\App\Services\Marketplace\TopComment::video($this->film->id, 2))->toBeNull();
    $this->film->update(['studio_options' => ['comments' => false]]);
    $this->postJson($url($second), $vote)->assertNotFound();
});

test('pinning a much older comment preserves a direct link on either side of a page boundary', function () {
    $items = collect(range(1, 12))->map(fn ($i) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $this->shopper->id, 'actor_kind' => 'customer',
        'video_id' => $this->film->id, 'video_revision' => 2, 'public_name' => 'Sam', 'body' => "Question $i?",
        'status' => 'published', 'published_at' => now()->subMinutes(13 - $i),
    ]));
    ($this->asMember)($this->other)->postJson($this->postUrl.'/'.$items[0]->id.'/like', ['video_revision' => 2, 'liked' => true])->assertOk();
    foreach ([0, 2, 3] as $i) {
        $this->get($this->page.'?comments='.$this->film->id.'&answer='.$items[$i]->id)
            ->assertSee('id="answer-'.$items[$i]->id.'" tabindex="-1"  data-focus-answer', false);
    }
});

it('offers shop replies only to the active owner of the featured maker and rechecks that role on send', function (string $format) {
    $this->film->update(['format' => $format]);
    $studio = $this->maker->replicate();
    $studio->fill(['name' => 'Also clay', 'slug' => 'also-clay'])->save();
    $owner = ['identity_id' => $this->other->id, 'role' => 'owner', 'active' => true];
    Membership::create([...$owner, 'maker_id' => $studio->id]);
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $question = CommunityEntry::sole();
    $this->actingAs($this->operator)->post($this->review.'/'.$question->id, ['action' => 'approve'])->assertRedirect();

    ($this->asMember)($this->other)->get($this->page)->assertSee('data-reply-to="'.$question->id.'"', false)
        ->assertDontSee('data-reply-actor', false);
    $membership = Membership::create([...$owner, 'maker_id' => $this->maker->id]);
    $actor = 'maker:'.$this->maker->id;
    $this->get($this->page)->assertSee('data-reply-actor="'.$actor.'"', false)
        ->assertDontSee('data-reply-actor="maker:'.$studio->id.'"', false)->assertSeeText('Reply as maker');
    $reply = [...$this->question, 'reply_to' => $question->id, 'actor' => $actor,
        'request_key' => (string) Str::uuid(), 'body' => 'Carolina red clay.'];
    $membership->update(['active' => false]);
    $this->postJson($this->postUrl, $reply)->assertForbidden();
    $this->get($this->page)->assertDontSee('data-reply-actor', false);
    $this->assertDatabaseCount('marketplace_community_entries', 1);
    $membership->update(['active' => true]);
    $this->postJson($this->postUrl, $reply)->assertOk()->assertJsonPath('status', 'pending');
    $this->postJson($this->postUrl, $reply)->assertOk();
    $answer = CommunityEntry::where('parent_id', $question->id)->sole();
    expect($answer->public_name)->toBe('Clay studio')->and($answer->maker_id)->toBe($this->maker->id);
    $this->post($this->review.'/'.$answer->id, ['action' => 'approve'])->assertRedirect();
    ($this->asMember)($this->shopper)->get($this->page)->assertSeeText($answer->body)->assertSeeText('Clay studio');
    Http::assertNothingSent();
})->with(['short', 'long']);

it('opens only the signed-in recipient’s video notice, keeps other notices unread and returns to the same page', function (string $format) {
    $this->film->update(['format' => $format]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    $notices = app(\App\Services\Marketplace\MarketplaceNotifications::class);
    $alerts = $this->host.'/account/notifications';
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $question = CommunityEntry::sole();
    $this->actingAs($this->operator)->post($this->review.'/'.$question->id, ['action' => 'approve'])->assertRedirect();
    $event = $notices->inbox($this->other)->where('kind', 'video_question')->sole();
    $open = $alerts.'/'.$event->event_key.'/discussion';
    $this->post($open)->assertRedirect($alerts)->assertSessionHas('status', 'This discussion is no longer available.');
    ($this->asMember)($this->other)->get($alerts)->assertOk()->assertSeeText('Pottery demo')->assertSeeText($question->body)
        ->assertDontSeeText('Private personal name')->assertDontSee('nonpublic@example.test')->assertSee($open);
    $this->get($alerts.'?messages=1')->assertDontSee($open)->assertDontSeeText($question->body);
    expect($notices->inbox($this->other)->where('event_key', $event->event_key)->sole()->read_at)->toBeNull();
    $location = $this->post($open, ['page' => 3])->assertStatus(303)->headers->get('Location');
    if (getenv('BASKET_PREVIEW_FIXTURES') && $format === 'long') {
        config(['marketplace.basket_design_preview' => true]);
        $this->withVite();
    }
    $discussion = $this->get($location)->assertOk()->assertSee($alerts.'?page=3#video-notice-'.$question->id, false)
        ->assertSee('data-focus-answer', false)->assertSee('Back to notifications')->assertDontSee($event->event_key);
    if (getenv('BASKET_PREVIEW_FIXTURES') && $format === 'long') {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/video-alert-long.html', $discussion->getContent());
    }
    expect($notices->inbox($this->other)->where('event_key', $event->event_key)->sole()->read_at)->not->toBeNull();
    $this->post($this->postUrl, [...$this->question, 'reply_to' => $question->id, 'actor' => 'maker:'.$this->maker->id,
        'request_key' => (string) Str::uuid(), 'body' => 'Carolina red clay.'])->assertRedirect();
    $answer = CommunityEntry::where('parent_id', $question->id)->sole();
    $this->post($this->review.'/'.$answer->id, ['action' => 'approve'])->assertRedirect();
    $reply = $notices->inbox($this->shopper)->where('kind', 'video_reply')->sole();
    $read = $alerts.'/'.$reply->event_key.'/discussion';
    $inbox = ($this->asMember)($this->shopper)->get($alerts)->assertOk();
    $inbox->assertSeeText('Your comment is live')->assertSeeText('View comment');
    $inbox->assertSeeText('Clay studio replied')->assertSeeText('Carolina red clay.')->assertSee($read)->assertDontSee($open);
    $untouched = $notices->inbox($this->shopper)->whereNull('read_at')->count();
    expect($untouched)->toBeGreaterThan(1);
    $url = $this->post($read, ['entry' => $question->id])->assertStatus(303)->headers->get('Location');
    expect($url)->toEndWith('#answer-'.$answer->id);
    $this->get($url)->assertSee('Back to notifications')->assertSeeText('Carolina red clay.');
    $this->post($read)->assertRedirect($url);
    expect($notices->inbox($this->shopper)->whereNull('read_at')->count())->toBe($untouched - 1);
    $published = $notices->inbox($this->shopper)->where('kind', 'community_review')->sole();
    $viewMine = $this->post($alerts.'/'.$published->event_key.'/discussion')->assertStatus(303);
    expect($viewMine->headers->get('Location'))->toEndWith('#answer-'.$question->id);
    $this->post($this->postUrl.'/'.$question->id.'/withdraw')->assertRedirect();
    $this->post($read)->assertRedirect($alerts)->assertSessionHas('status', 'This discussion is no longer available.');
    $this->get($alerts)->assertDontSeeText('Carolina red clay.')->assertDontSee($read);
    Http::assertNothingSent();
})->with(['short', 'long']);

it('keeps a stale or inaccessible question out of the player and never clears unrelated alerts', function (string $scenario) {
    $membership = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    ($this->asMember)($this->shopper)->post($this->postUrl, $this->question)->assertRedirect();
    $question = CommunityEntry::sole();
    $this->actingAs($this->operator)->post($this->review.'/'.$question->id, ['action' => 'approve'])->assertRedirect();
    $event = app(\App\Services\Marketplace\MarketplaceNotifications::class)->inbox($this->other)->where('kind', 'video_question')->sole();
    $alerts = $this->host.'/account/notifications';
    $open = $alerts.'/'.$event->event_key.'/discussion';
    ($this->asMember)($this->other)->get($alerts)->assertSee($open);
    match ($scenario) {
        'membership' => $membership->update(['active' => false]),
        'blocked' => \Illuminate\Support\Facades\DB::table('marketplace_friendships')->insert([
            'actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'low_blocked' => true,
        ]),
        'file' => Storage::disk('marketplace_video')->delete($this->film->render_path),
        'comments off' => $this->film->update(['studio_options' => ['comments' => false]]),
        'edition' => $this->film->increment('revision'),
    };
    $this->post($open)->assertRedirect($alerts)->assertSessionHas('status', 'This discussion is no longer available.');
    $this->assertDatabaseHas('marketplace_customer_notifications', ['identity_id' => $this->other->id, 'event_key' => $event->event_key, 'read_at' => null]);
    $this->get($alerts)->assertDontSee($open)->assertDontSeeText($question->body);
})->with(['membership', 'blocked', 'file', 'comments off', 'edition']);

test('blocked questions and child answers stay out of Clips, totals and old discussion links', function () {
    $third = Identity::create(['email' => 'neutral@example.test', 'active' => true]);
    $make = fn ($author, $text, $parent = null) => CommunityEntry::create([
        'request_key' => (string) Str::uuid(), 'identity_id' => $author->id, 'actor_kind' => 'customer',
        'video_id' => $this->film->id, 'video_revision' => 2, 'public_name' => 'Member', 'body' => $text,
        'parent_id' => $parent?->id, 'status' => 'published', 'published_at' => now()->subMinute(),
    ]);
    $root = $make($this->other, 'Where do you find the clay?');
    $child = $make($third, 'Upstate South Carolina.', $root);
    $visible = $make($third, 'Do you teach classes?');
    $reply = $make($this->other, 'Try the Saturday workshop.', $visible);
    $jump = $this->host.'/watch/discussion/';
    ($this->asMember)($third)->postJson($this->postUrl.'/'.$root->id.'/like', ['video_revision' => 2, 'liked' => true])->assertJsonPath('top', $root->id);
    ($this->asMember)($this->shopper)->get($jump.$child->id)->assertRedirect();
    \Illuminate\Support\Facades\DB::table('marketplace_friendships')->insert([
        'actor_kind' => 'person', 'low_id' => $this->shopper->id, 'high_id' => $this->other->id, 'high_blocked' => true,
    ]);
    $this->get($this->page.'?comments='.$this->film->id.'&answer='.$child->id)->assertOk()
        ->assertSeeText($visible->body)->assertDontSeeText($root->body)->assertDontSeeText($child->body)
        ->assertDontSeeText($reply->body)->assertDontSee('data-focus-answer', false);
    $this->get($jump.$root->id)->assertNotFound();
    $this->get($jump.$child->id)->assertNotFound();
    $this->get($jump.$reply->id)->assertNotFound();
    $this->get($jump.$visible->id)->assertRedirect();
    $summary = fn ($who) => app(\App\Services\Marketplace\VideoEngagement::class)->summary(collect([$this->film]), $who)[$this->film->id];
    expect($summary($this->shopper)['comments'])->toBe(1)->and($summary(null)['comments'])->toBe(4);
    $this->postJson($this->postUrl.'/'.$visible->id.'/like', ['video_revision' => 2, 'liked' => true])->assertOk()->assertJsonPath('top', null);
    expect(\App\Services\Marketplace\TopComment::video($this->film->id, 2))->toBe($root->id);
});
