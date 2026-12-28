<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\User;
use App\Services\Marketplace\MakerCircles;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.customer_posts' => true, 'marketplace.host' => 'local-art.test',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.basket_design_preview' => true,
        'app.url' => 'https://app.local-art.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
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
    $this->site = 'https://local-art.test';
    $this->posts = $this->site.'/community/posts';
    $this->review = 'https://app.local-art.test/marketplace/operations/community';
    $this->writer = Identity::create(['email' => 'writer@example.test', 'name' => 'Private account', 'active' => true]);
    $this->reader = Identity::create(['email' => 'reader@example.test', 'active' => true]);
    $this->signIn = fn ($who) => $this->withSession(['marketplace_identity' => $who->id,
        'marketplace_factor_version' => 0, 'marketplace_authenticated_at' => now()->subHour()->timestamp]);
    $this->draft = fn ($body) => ['actor' => 'customer', 'body' => $body, 'request_key' => (string) Str::uuid()];
    $this->alerts = DB::table('marketplace_customer_notifications');
    ($this->signIn)($this->writer);
});

it('publishes a first personal photo and criticism, preserving consent, original time and report controls', function () {
    $draft = ($this->draft)('The glaze cracked. I was disappointed and asked for my money back.');
    $post = [...$draft, 'photo' => UploadedFile::fake()->image('cup.jpg'), 'alt' => 'A cracked handle'];
    $this->post($this->posts, $post)->assertSessionHas('status', 'Posted');
    $saved = CommunityEntry::sole();
    expect($saved->status)->toBe('published')->and($saved->reviewed_by)->toBeNull()
        ->and($saved->photo->feature_consented_at)->toBeNull()->and($saved->published_at)->not->toBeNull();
    $this->travel(3)->minutes();
    $this->post($this->posts, $post)->assertSessionHas('status', 'Posted');
    expect(CommunityEntry::sole()->published_at->equalTo($saved->published_at))->toBeTrue()
        ->and($this->alerts->where('kind', 'community_review')->count())->toBe(1);
    $this->postJson($this->posts, ['body' => 'Another message'] + $post)->assertJsonValidationErrors('request_key');
    ($this->signIn)($this->reader)->get($this->posts.'/'.$saved->id)->assertOk()->assertSeeText($draft['body'])->assertDontSee('Private account');
    $this->post($this->site.'/community/entries/'.$saved->id.'/report', ['reason' => 'Check this photo'])->assertRedirect();
    $this->get($this->posts.'/'.$saved->id)->assertOk()->assertSeeText($draft['body'])->assertDontSeeText('Check this photo');
    $this->actingAs($this->staff)->get($this->review.'?filter=reported')->assertOk()->assertSeeText('Check this photo');
    $this->post($this->review.'/'.$saved->id, ['action' => 'hide'])->assertRedirect();
    $this->get($this->posts.'/'.$saved->id)->assertNotFound();
    ($this->signIn)($this->writer)->post($this->posts, $post)->assertConflict();
    expect($saved->fresh()->status)->toBe('hidden');
});

it('publishes comments and answers once, then rechecks both participants when blocked', function () {
    $this->post($this->posts, ($this->draft)('What did you make this weekend?'))->assertSessionHas('status', 'Posted');
    $root = CommunityEntry::sole();
    $url = $this->posts.'/'.$root->id.'/comments';
    $question = ($this->draft)('A mug. Where is the next fair?');
    ($this->signIn)($this->reader)->postJson($url, $question)->assertOk()->assertJsonPath('status', 'Posted');
    $comment = $root->replies()->sole();
    $reply = ['reply_to_id' => $comment->id] + ($this->draft)('At City Hall this Friday!');
    ($this->signIn)($this->writer)->postJson($url, $reply)->assertOk()->assertJsonPath('published', true);
    $this->postJson($url, $reply)->assertOk()->assertJsonPath('status', 'Posted');
    expect($root->replies()->count())->toBe(2)
        ->and($this->alerts->where('kind', 'community_reply')->orderBy('id')->pluck('identity_id')->all())
        ->toBe([$this->writer->id, $this->reader->id]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->writer->id,
        'high_id' => $this->reader->id, 'low_blocked' => true]);
    $this->postJson($url, $reply)->assertJsonValidationErrors('reply_to_id');
    ($this->signIn)($this->reader)->postJson($url, $question)->assertNotFound();
});

it('keeps flagged submissions private until a single manual decision', function (string $field, string $text) {
    $draft = [$field => $text] + ($this->draft)('A note about the market');
    if ($field === 'alt') {
        $draft['photo'] = UploadedFile::fake()->image('mug.png');
    }
    $this->postJson($this->posts, $draft)->assertStatus(202)->assertJsonPath('status', 'In review')->assertJsonPath('url', null);
    $this->postJson($this->posts, $draft)->assertStatus(202);
    $item = CommunityEntry::sole();
    expect($item->published_at)->toBeNull()->and($this->alerts->count())->toBe(0);
    ($this->signIn)($this->reader)->get($this->posts.'/'.$item->id)->assertNotFound();
    $queue = $this->actingAs($this->staff)->get($this->review)->assertOk()->assertSeeText('Flagged for review');
    if (str_contains($text, 'Zelle')) {
        $queue->assertSeeText('Possible payment scam');
    }
    $this->post($this->review.'/'.$item->id, ['action' => 'approve'])->assertRedirect();
    $this->post($this->review.'/'.$item->id, ['action' => 'approve'])->assertConflict();
    expect($item->fresh()->reviewed_by)->toBe($this->staff->id)->and($this->alerts->count())->toBe(1);
})->with([
    'payment scam' => ['body', 'Send me a deposit via Zelle to reserve a spot.'],
    'off-platform payment' => ['body', 'Pay me directly via Cash App instead.'],
    'link flood' => ['body', 'https://a.test https://b.test https://c.test'],
    'false byline' => ['public_name', 'Claim your prize'],
    'photo description' => ['alt', 'Send me your verification code.'],
]);

it('requires completed sign-in and keeps queued retries in review across authentication changes', function () {
    $draft = ($this->draft)('Where do you buy your thread?');
    $this->withSession(['marketplace_authenticated_at' => null])->postJson($this->posts,
        $draft + ['marketplace_authenticated_at' => now()->timestamp])->assertStatus(202);
    ($this->signIn)($this->writer)->postJson($this->posts, $draft)->assertStatus(202);
    $this->withSession(['marketplace_challenge' => ['identity_id' => $this->writer->id]])
        ->postJson($this->posts, ($this->draft)('Another question'))->assertStatus(202);
    expect(CommunityEntry::where('status', 'pending')->count())->toBe(2);
    IdentityFactor::create(['identity_id' => $this->writer->id, 'version' => 1]);
    $this->postJson($this->posts, ($this->draft)('Stale session'))->assertForbidden();
    $this->writer->update(['active' => false]);
    ($this->signIn)($this->writer)->postJson($this->posts, $draft)->assertForbidden();
    $this->assertDatabaseCount('marketplace_community_entries', 2);
});

it('uses the real profile receipt and enforces the public customer posting gate', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->writer->id, 'public_name' => 'Holly', 'discoverable' => true]);
    $url = $this->site.'/community/network/profiles/person/'.$this->writer->id;
    $profile = ['profile_owner' => $this->writer->id, 'public_name' => 'Holly'];
    $draft = $profile + ($this->draft)('Painted a bridge');
    $this->postJson($this->posts, $draft)->assertOk()->assertJsonPath('profile', $url.'#posts')->assertJsonPath('status', 'Posted');
    $this->post($this->posts, $draft)->assertRedirect($url.'#posts');
    $this->get($url)->assertOk()->assertSeeText('Posted')->assertSeeText('Painted a bridge')->assertDontSee('Submitted for review');
    $this->postJson($this->posts, $profile + ($this->draft)('Send gift card codes'))->assertStatus(202)->assertJsonPath('status', 'In review');
    $this->get($url)->assertOk()->assertSeeText('In review')->assertDontSee('Send gift card codes');
    config(['marketplace.customer_posts' => false]);
    $this->post($this->posts, $profile + ($this->draft)('Try again'))->assertSessionHasErrors('actor');
});

it('checks current maker and organizer authority, story headings and interrupted story retries', function () {
    $maker = Maker::create(['slug' => 'elm', 'name' => 'Elm', 'city' => 'Easley', 'story' => 'Prints', 'status' => 'approved']);
    $makerUrl = $this->site.'/maker/'.$maker->id.'/update';
    $draft = ['story_format' => 'journal', 'heading' => 'Making prints'] + ($this->draft)('First try at linocut');
    $this->post($makerUrl, $draft)->assertForbidden();
    $this->writer->memberships()->create(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    $this->get($makerUrl)->assertOk()->assertDontSeeText('Submit for review');
    $this->post($makerUrl, $draft)->assertSessionHas('status', 'Posted');
    $this->post($makerUrl, $draft)->assertSessionHas('story_key', $draft['request_key']);
    $this->get($this->site.'/community/mine')->assertSeeText('Posted')->assertSee('data-story-receipt="'.$draft['request_key'].'"', false);
    $this->post($makerUrl, ['heading' => 'Double your money', 'request_key' => (string) Str::uuid()] + $draft)
        ->assertSessionHas('status', 'In review');
    $event = Market::create(['slug' => 'spring-market', 'name' => 'Spring market', 'kind' => 'market', 'status' => 'published',
        'address' => '10 Test Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2), 'created_by' => $this->staff->id]);
    MarketOrganizer::create(['identity_id' => $this->reader->id, 'market_id' => $event->id,
        'status' => 'approved', 'requested_name' => $event->name]);
    $storyUrl = $this->site.'/organizer/markets/'.$event->id.'/story';
    $update = ['story_format' => 'update'] + ($this->draft)('Open tomorrow!');
    $this->post($storyUrl, $update)->assertForbidden();
    ($this->signIn)($this->reader)->post($storyUrl, $update)->assertSessionHas('status', 'Posted');
    expect(CommunityEntry::where('status', 'published')->orderBy('id')->pluck('actor_kind')->all())->toBe(['maker', 'market'])
        ->and(CommunityEntry::where('status', 'pending')->sole()->story_context['title'])->toBe('Double your money');
});

it('screens poll choices and denies changes on retry or approval after the author leaves', function () {
    config(['marketplace_watch.owner_id' => $this->staff->id]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->writer->id, 'public_name' => 'Holly', 'discoverable' => true]);
    $circles = app(MakerCircles::class);
    $circle = $circles->createPersonal($this->writer, 'Clay circle', 'Local clay', 'private');
    $draft = ['circle_id' => $circle, 'poll_options' => ['Red', 'Claim your prize']] + ($this->draft)('Which color?');
    $this->postJson($this->posts, $draft)->assertStatus(202);
    $this->postJson($this->posts, $draft)->assertStatus(202);
    $this->postJson($this->posts, ['poll_options' => ['Green', 'Blue']] + $draft)->assertConflict();
    $item = CommunityEntry::sole();
    $circles->seat($circle, 'person', $this->writer->id)->delete();
    $this->actingAs($this->staff)->post($this->review.'/'.$item->id, ['action' => 'approve'])->assertConflict();
    expect($item->fresh()->status)->toBe('pending');
});

it('limits private Circle review to the flagged item, its photo and the authorized owner', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->writer->id, 'public_name' => 'Holly', 'discoverable' => true]);
    $circle = app(MakerCircles::class)->createPersonal($this->writer, 'Potters', 'Clay notes', 'private');
    $post = function (string $body) use ($circle): CommunityEntry {
        $data = ['circle_id' => $circle, 'photo' => UploadedFile::fake()->image('clay.jpg'),
            'alt' => 'Clay on a wheel'] + ($this->draft)($body);
        $this->post($this->posts, $data)->assertValid()->assertRedirect();

        return CommunityEntry::where('request_key', $data['request_key'])->sole();
    };
    $ordinary = $post('What does the booth fee cover?');
    $flag = $post('Send your booth deposit to my personal Venmo.');
    expect($ordinary->status)->toBe('published')->and($flag->status)->toBe('pending')
        ->and($flag->report_reason)->toBe('Possible payment scam')->and($flag->reported_at)->toBeNull();
    $url = $this->review.'?filter=pending&case='.$flag->id;
    $this->actingAs($this->staff)->get($this->review)->assertOk()->assertDontSeeText($flag->body)->assertDontSeeText('Private Circle cases');
    $this->get($url)->assertNotFound();
    $this->get($this->review.'/'.$flag->id.'/photo')->assertNotFound();
    $this->post($this->review.'/'.$flag->id, ['action' => 'approve'])->assertNotFound();
    config(['marketplace_watch.owner_id' => $this->staff->id]);
    $this->get($this->review.'?filter=published')->assertOk()->assertDontSeeText($ordinary->body);
    $this->get($this->review.'?filter=published&case='.$ordinary->id)->assertNotFound();
    $this->get($this->review.'/'.$ordinary->id.'/photo')->assertNotFound();
    $this->post($this->review.'/'.$ordinary->id, ['action' => 'hide'])->assertNotFound();
    $this->get($this->review)->assertOk()->assertSeeText('Review case #'.$flag->id)->assertDontSeeText($flag->body);
    expect(Audit::where('action', 'community.case_opened')->count())->toBe(0);
    $response = $this->get($url)->assertOk()->assertSeeText($flag->body)->assertDontSeeText($ordinary->body);
    expect($response->headers->hasCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $this->get($this->review.'/'.$flag->id.'/photo')->assertOk();
    config(['marketplace_watch.owner_id' => null]);
    $this->get($url)->assertNotFound();
    $this->get($this->review.'/'.$flag->id.'/photo')->assertNotFound();
    $this->post($this->review.'/'.$flag->id, ['action' => 'reject'])->assertNotFound();
    config(['marketplace_watch.owner_id' => $this->staff->id]);
    $accesses = Audit::where('action', 'community.case_opened')->where('subject_id', $flag->id)->get();
    expect($accesses->pluck('details.resource')->all())->toBe(['entry', 'photo'])
        ->and($accesses->first()->details)->toEqual(['resource' => 'entry', 'reason' => 'safety_flag'])
        ->and($accesses->first()->actor_user_id)->toBe($this->staff->id);
    $this->post($this->review.'/'.$flag->id, ['action' => 'reject'])->assertRedirect($this->review.'?filter=pending');
    $this->get($url)->assertNotFound();
    $this->get($this->review.'/'.$flag->id.'/photo')->assertNotFound();
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'community.reject', 'actor_user_id' => $this->staff->id, 'subject_id' => $flag->id]);
});

it('deduplicates a reported private reply and closes access without exposing the thread', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->writer->id, 'public_name' => 'Holly', 'discoverable' => true]);
    $circle = app(MakerCircles::class)->createPersonal($this->writer, 'Potters', 'Clay notes', 'private');
    $this->post($this->posts, ['circle_id' => $circle] + ($this->draft)('Other private content'))->assertRedirect();
    $post = CommunityEntry::sole();
    $thread = $this->posts.'/'.$post->id.'/comments';
    $this->postJson($thread, ($this->draft)('Original private question'))->assertOk();
    $question = $post->replies()->sole();
    $this->postJson($thread, ['reply_to_id' => $question->id] + ($this->draft)('Reported private answer'))->assertOk();
    $answer = CommunityEntry::where('reply_to_id', $question->id)->sole();
    foreach (range(1, 3) as $attempt) {
        $this->post($this->site.'/community/entries/'.$answer->id.'/report', ['topic' => 'safety', 'reason' => 'Private concern'])->assertRedirect();
    }
    $queue = $this->review.'?filter=reported';
    $case = $queue.'&case='.$answer->id;
    $this->actingAs($this->staff)->get($case)->assertNotFound();
    config(['marketplace_watch.owner_id' => $this->staff->id]);
    $this->get($queue)->assertOk()->assertDontSeeText($answer->body)->assertDontSeeText('Private concern')
        ->assertViewHas('privateCases', fn ($cases) => $cases->total() === 1);
    $this->get($case)->assertOk()->assertSeeText($answer->body)->assertSeeText('Private concern')
        ->assertDontSeeText($question->body)->assertDontSeeText($post->body);
    $this->post($this->review.'/'.$question->id, ['action' => 'dismiss'])->assertNotFound();
    $this->post($this->review.'/'.$answer->id, ['action' => 'dismiss'])->assertRedirect($queue);
    $this->get($case)->assertNotFound();
    $this->post($this->review.'/'.$answer->id, ['action' => 'hide'])->assertNotFound();
    expect($answer->fresh()->status)->toBe('published')->and($answer->fresh()->reported_at)->toBeNull();
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'community.dismiss', 'actor_user_id' => $this->staff->id, 'subject_id' => $answer->id]);
});

it('keeps whole private Circle reports out of a non-owner operator queue', function () {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->writer->id, 'public_name' => 'Holly', 'discoverable' => true]);
    $circle = app(MakerCircles::class)->createPersonal($this->writer, 'Potters', 'Clay notes', 'private');
    app(\App\Services\Marketplace\CommunityReports::class)->submit($this->writer, 'circle', $circle, 'Concern about a private Circle');
    $report = DB::table('marketplace_social_reports')->sole();
    $url = $this->review.'/social-reports/'.$report->id;
    $this->actingAs($this->staff)->get($this->review)->assertOk()->assertDontSeeText($report->reason);
    $this->post($url, ['action' => 'dismiss'])->assertNotFound();
    config(['marketplace_watch.owner_id' => $this->staff->id]);
    $this->get($this->review)->assertOk()->assertSeeText($report->reason);
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'community.circle_report_opened', 'subject_id' => $report->id, 'actor_user_id' => $this->staff->id]);
    $this->post($url, ['action' => 'dismiss'])->assertRedirect();
    $this->get($this->review)->assertDontSeeText($report->reason);
});

it('publishes on the correct playable Watch edition with one notification and keeps flagged replies pending', function () {
    Storage::fake('marketplace_video');
    Storage::disk('marketplace_video')->put('local.mp4', 'fixture');
    $maker = Maker::create(['slug' => 'elm', 'name' => 'Elm', 'city' => 'Easley', 'story' => 'Prints', 'status' => 'approved']);
    $this->reader->memberships()->create(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]);
    $film = MakerVideo::create(['maker_id' => $maker->id, 'title' => 'Woodcuts', 'format' => 'short', 'theme' => 'behind-the-scenes',
        'source_path' => 'raw.mp4', 'source_type' => 'video/mp4', 'render_path' => 'local.mp4',
        'status' => 'approved', 'publish_at' => now(), 'revision' => 2]);
    $url = $this->site.'/watch/'.$film->id.'/comments';
    $draft = ['video_revision' => 2, 'promise' => 1] + ($this->draft)('How do you sharpen that?');
    $this->postJson($url, $draft)->assertOk()->assertJsonPath('status', 'published')->assertJsonPath('message', 'Posted');
    $this->postJson($url, $draft)->assertOk()->assertJsonPath('status', 'published');
    $comment = CommunityEntry::sole();
    expect($this->alerts->where('kind', 'video_question')->sole()->identity_id)->toBe($this->reader->id);
    $reply = ['video_revision' => 2, 'promise' => 1, 'reply_to' => $comment->id];
    ($this->signIn)($this->reader)->postJson($url, $reply + ($this->draft)('With a whetstone!'))->assertJsonPath('status', 'published');
    $this->postJson($url, $reply + ($this->draft)('Wire money via Cash App'))->assertJsonPath('message', 'In review');
    $film->update(['revision' => 3]);
    $this->postJson($url, $reply + ($this->draft)('A new edition'))->assertConflict();
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'video_reply')->sole()->identity_id)->toBe($this->writer->id);
});
