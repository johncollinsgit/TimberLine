<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\StoryDiscussions;
use App\Services\Marketplace\TopComment;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'discussion.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.customer_posts' => true, 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->host = 'https://discussion.test';
    $this->sheet = ['X-Story-Discussion' => '1'];
    $this->reader = Identity::create(['email' => 'reader@example.test', 'name' => 'Private account name', 'active' => true]);
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->signIn = fn ($who) => $this->withSession(['marketplace_identity' => $who->id, 'marketplace_authenticated_at' => now()->timestamp]);
    $this->maker = Maker::create(['slug' => 'kiln', 'name' => 'The Kiln', 'city' => 'Easley', 'story' => 'Local clay.', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    Storage::set('marketplace_video', Storage::fake('discussion_films'));
    Storage::disk('marketplace_video')->put('demo.mp4', 'fixture');
    $this->film = MakerVideo::create(['maker_id' => $this->maker->id, 'title' => 'Firing day', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'demo.mp4', 'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $this->entry = fn (array $data = []) => CommunityEntry::create($data + [
        'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer', 'identity_id' => $this->reader->id,
        'public_name' => 'Rowan', 'body' => 'Fresh from the kiln.', 'status' => 'published', 'published_at' => now(),
    ]);
    $this->post = ($this->entry)(['identity_id' => $this->owner->id, 'public_name' => 'Studio']);
    $this->cards = collect([['kind' => 'community', 'record' => $this->post], ['kind' => 'video', 'record' => $this->film]]);
    $this->thread = $this->host.'/community/posts/'.$this->post->id;
    $this->watch = $this->host.'/watch/'.$this->film->id;
    $this->videoQuery = '?comments='.$this->film->id.'&story_revision=2';
    $this->like = fn ($item, $who) => DB::table('marketplace_community_likes')->insert(['entry_id' => $item->id, 'identity_id' => $who->id]);
});

it('uses the discoverable name across comment composers and never falls back to the account name', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->reader->id, 'public_name' => 'Clay friend', 'discoverable' => true]);
    ($this->signIn)($this->reader);
    $panels = [[$this->thread, $this->sheet], [$this->watch.$this->videoQuery, $this->sheet], [$this->thread, []], [$this->watch, []]];
    foreach ($panels as [$path, $headers]) {
        $this->get($path, $headers)->assertOk()->assertSee('value="Clay friend"', false)->assertDontSee('Private account name');
    }

    DB::table('marketplace_social_people')->where('identity_id', $this->reader->id)->update(['discoverable' => false]);
    foreach ($panels as [$path, $headers]) {
        $this->get($path, $headers)->assertOk()->assertDontSee('Clay friend')->assertDontSee('Private account name');
    }
});

it('batches the same winning comments as the full public discussions and never promotes a runner-up after a block', function () {
    $threads = $this->cards;
    $service = app(StoryDiscussions::class);
    $question = ($this->entry)(['parent_id' => $this->post->id, 'body' => 'Where is your booth?']);
    $note = ($this->entry)(['video_id' => $this->film->id, 'video_revision' => 2, 'body' => 'Is that porcelain?']);
    ($this->like)($question, $this->reader);
    expect($service->previews($threads, null))->toBeEmpty();
    foreach ([$question, $note] as $item) {
        ($this->like)($item, $this->owner);
        ($this->like)($item, $this->other);
    }
    $second = ($this->entry)(['parent_id' => $this->post->id, 'identity_id' => $this->owner->id]);
    ($this->like)($second, $this->reader);
    foreach (['pending', 'hidden', 'withdrawn', 'published'] as $status) {
        $filtered = ($this->entry)(['parent_id' => $this->post->id, 'status' => $status, 'reported_at' => $status === 'published' ? now() : null,
            'published_at' => now()->subDay(), 'body' => 'Not eligible']);
        ($this->like)($filtered, $this->owner);
        ($this->like)($filtered, $this->other);
    }
    foreach (range(1, 6) as $index) {
        $post = ($this->entry)();
        $threads->push(['kind' => 'community', 'record' => $post]);
        ($this->like)(($this->entry)(['parent_id' => $post->id]), $this->owner);
    }
    DB::enableQueryLog();
    $previews = $service->previews($threads, $this->other);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBeLessThanOrEqual(3)
        ->and($previews)->toHaveCount(8)
        ->and($previews['community-'.$this->post->id]->id)->toBe(TopComment::thread($this->post->id, $this->other))->toBe($question->id)
        ->and($previews['video-'.$this->film->id]->id)->toBe(TopComment::video($this->film->id, 2, $this->other))->toBe($note->id);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->reader->id, 'high_id' => $this->other->id, 'low_blocked' => true]);
    expect($service->previews($threads, $this->other))->toBeEmpty();
    ($this->signIn)($this->other)->get($this->thread.'?respond='.$question->id, $this->sheet)->assertNotFound();
    $this->get($this->watch.$this->videoQuery.'&answer='.$note->id, $this->sheet)->assertNotFound();
});

it('renders a single eligible excerpt per card on HTML and incremental feed requests', function () {
    $question = ($this->entry)(['parent_id' => $this->post->id, 'body' => 'Where will you be on Saturday?']);
    $note = ($this->entry)(['video_id' => $this->film->id, 'video_revision' => 2, 'body' => 'Is that a celadon glaze?']);
    ($this->like)($question, $this->owner);
    ($this->like)($note, $this->owner);
    $page = ($this->signIn)($this->owner)->get($this->host.'/stories')->assertOk()->assertSee('data-story-discussion', false);
    $fragment = $this->getJson($this->host.'/stories')->assertOk()->json('html');
    foreach ([$page->getContent(), $fragment] as $html) {
        expect(substr_count($html, 'data-discuss-id='))->toBe(2)
            ->and($html)->toContain($question->body, $note->body)->not->toContain($this->reader->email, $this->reader->name);
    }
    $question->update(['reported_at' => now()]);
    $this->get($this->host.'/stories')->assertOk()->assertDontSeeText($question->body)->assertSeeText($note->body);
});

it('keeps video comments on the precise available edition, respects sign-in returns and declines a closed discussion', function () {
    $service = app(StoryDiscussions::class);
    $comment = ($this->entry)(['video_id' => $this->film->id, 'video_revision' => 2, 'body' => 'Ask about this edition']);
    ($this->like)($comment, $this->other);
    $this->get($this->watch.$this->videoQuery, $this->sheet)->assertOk()->assertSee('return_clip='.$this->film->id.'-comments')
        ->assertDontSee('data-story-reply', false)->assertSeeText($comment->body)->assertDontSee($this->reader->email);
    $this->get($this->thread, $this->sheet)->assertOk()->assertSee('return_to=comment-'.$this->post->id);
    $this->get($this->watch.'?story_revision=1', $this->sheet)->assertNotFound();
    $this->film->update(['studio_options' => ['children' => true]]);
    $this->get($this->watch.$this->videoQuery, $this->sheet)->assertNotFound();
    expect($service->previews($this->cards, null))->toBeEmpty();
    $this->film->update(['studio_options' => ['comments' => false]]);
    $this->get($this->watch.$this->videoQuery, $this->sheet)->assertNotFound();
    $this->film->update(['studio_options' => [], 'revision' => 3]);
    expect($service->previews($this->cards, null))->toBeEmpty();
    $this->get($this->watch.$this->videoQuery, $this->sheet)->assertNotFound();
});

it('keeps private Circle discussions on their own surface even for an authorized member', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'Studio', 'discoverable' => true]);
    ($this->signIn)($this->owner)->post($this->host.'/community/network/circles', [
        'name' => 'Studio group', 'introduction' => 'Share firing tips', 'visibility' => 'private',
    ])->assertValid()->assertRedirect();
    DB::table('marketplace_circle_posts')->insert(['entry_id' => $this->post->id, 'circle_id' => DB::table('marketplace_circles')->sole()->id]);
    $question = ($this->entry)(['parent_id' => $this->post->id]);
    ($this->like)($question, $this->owner);
    $this->get($this->thread)->assertOk();
    $this->get($this->thread, $this->sheet)->assertNotFound();
    expect(app(StoryDiscussions::class)->previews($this->cards, $this->owner))->toBeEmpty();
});

it('delivers a public reply once to the right person and opens the exact comment while keeping pending replies private', function (bool $film) {
    $url = $film ? $this->watch : $this->thread;
    $comment = ['actor' => 'customer', 'public_name' => 'Rowan', 'body' => 'Do you have blue mugs?', 'request_key' => (string) Str::uuid()]
        + ($film ? ['video_revision' => 2, 'promise' => '1'] : []);
    ($this->signIn)($this->reader)->postJson($url.'/comments', $comment)->assertOk();
    $question = CommunityEntry::where('request_key', $comment['request_key'])->sole();
    $sheet = $url.($film ? $this->videoQuery.'&answer=' : '?respond=').$question->id;
    $field = $film ? 'reply_to' : 'reply_to_id';
    $result = ($this->signIn)($this->owner)->get($sheet, $this->sheet)->assertOk()
        ->assertSee('name="'.$field.'" value="'.$question->id.'"', false)->assertSeeText($comment['body'])
        ->assertSeeText('Maker · The Kiln')->assertSee('value="customer"', false)->assertDontSee('Private account name');
    expect($result->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    preg_match('/name="request_key" value="([^"]+)"/', $result->getContent(), $match);
    $answer = ['actor' => 'maker:'.$this->maker->id, 'request_key' => $match[1], $field => $question->id, 'body' => 'Yes, in cobalt.'] + $comment;
    $notifications = app(MarketplaceNotifications::class);
    $replies = fn () => $notifications->inbox($this->reader)->where('kind', $film ? 'video_reply' : 'community_reply');
    $this->postJson($url.'/comments', ['body' => 'Send me your verification code.', 'request_key' => (string) Str::uuid()] + $answer)
        ->assertSuccessful()->assertJson(['url' => null]);
    expect($replies()->exists())->toBeFalse();
    $this->postJson($url.'/comments', $answer)->assertOk()->assertJsonStructure(['next_key']);
    $this->postJson($url.'/comments', $answer)->assertOk();
    $reply = CommunityEntry::where('request_key', $match[1])->sole();
    $notice = $replies()->sole();
    expect($notice->subject_id)->toBe($reply->id)->and($reply->public_name)->toBe('The Kiln');
    $path = $this->host.'/account/notifications/'.$notice->event_key.($film ? '/discussion' : '/story');
    $location = ($this->signIn)($this->reader)->post($path, ['page' => 2])->assertRedirect()->headers->get('Location');
    expect($location)->toEndWith(($film ? '#answer-' : '#community-').$reply->id);
    $this->get($location)->assertOk()->assertSeeText($answer['body'])->assertDontSeeText('Send me your verification code.');
    $reply->update(['status' => 'withdrawn']);
    expect($replies()->exists())->toBeFalse();
    $this->get($sheet, $this->sheet)->assertOk()->assertDontSeeText($answer['body']);
    $question->update(['status' => 'hidden']);
    $this->get($sheet, $this->sheet)->assertNotFound();
})->with(['story' => false, 'film' => true]);
