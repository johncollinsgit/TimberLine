<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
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
