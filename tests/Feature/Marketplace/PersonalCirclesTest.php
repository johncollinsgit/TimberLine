<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\MakerCircles;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'potters.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.customer_posts' => false, 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->community = 'https://potters.test/community';
    $this->network = $this->community.'/network';
    $this->founder = Identity::create(['email' => 'founder@potters.test', 'active' => true]);
    $this->neighbor = Identity::create(['email' => 'neighbor@potters.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'other@potters.test', 'active' => true]);
    foreach (['founder' => 'Indigo Glaze', 'neighbor' => 'Lime Glaze', 'other' => 'Clear Glaze'] as $key => $name) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $this->$key->id, 'public_name' => $name,
            'discoverable' => true, 'public_portrait' => base64_encode('portrait '.$key)]);
    }
    $this->signIn = fn ($person) => $this->withSession(['marketplace_identity' => $person?->id, 'marketplace_authenticated_at' => now()->timestamp]);
    $this->newCircle = function (string $visibility): object {
        ($this->signIn)($this->founder)->post($this->network.'/circles', [
            'name' => 'Kiln journal', 'introduction' => 'Share firing tips', 'visibility' => $visibility,
        ])->assertValid()->assertRedirect();

        return DB::table('marketplace_circles')->sole();
    };
    $this->postIn = function (object $circle, string $text = 'Temperatures by shelf'): CommunityEntry {
        $key = (string) Str::uuid();
        $this->post($this->community.'/posts', ['actor' => 'customer', 'circle_id' => $circle->id, 'body' => $text,
            'request_key' => $key, 'photo' => UploadedFile::fake()->image('cone.jpg'), 'alt' => 'Private kiln chart'])
            ->assertValid()->assertRedirect();

        return CommunityEntry::where('request_key', $key)->where('status', 'published')->sole();
    };
});

test('verified shoppers create personal public circles and only members can start threads', function (): void {
    $create = ['name' => 'Kiln journal', 'introduction' => 'Share firing tips', 'visibility' => 'public'];
    $this->withSession(['marketplace_identity' => $this->founder->id])->post($this->network.'/circles', $create)->assertForbidden();
    ($this->signIn)($this->founder)->get($this->network.'?create_circle=1')->assertOk()
        ->assertSeeText('Start a circle')->assertSee(base64_encode('portrait founder'))->assertDontSee('Founding maker');
    $this->post($this->network.'/circles', ['actor' => 'maker:1'] + $create)->assertForbidden();
    $this->post($this->network.'/circles', ['actor' => 'person:'.$this->neighbor->id] + $create)->assertForbidden();
    $this->post($this->network.'/circles', ['visibility' => 'secret'] + $create)->assertInvalid('visibility');
    $circle = ($this->newCircle)('public');
    $url = $this->network.'/circles/'.$circle->id;
    expect($circle->founder_identity_id)->toBe($this->founder->id)->and($circle->founder_maker_id)->toBeNull();
    $this->assertDatabaseHas('marketplace_circle_members', ['circle_id' => $circle->id, 'actor_id' => $this->founder->id,
        'actor_kind' => 'person', 'status' => 'member', 'moderator' => true]);
    $this->get($url.'?compose=1')->assertOk()->assertSeeText('Manage circle members')->assertSeeText('Add a poll')
        ->assertDontSee('<select name="actor"', false)->assertSee('value="customer"', false);
    $post = ($this->postIn)($circle);
    ($this->signIn)(null)->get($url)->assertOk()->assertSeeText($post->body)->assertSeeText('Indigo Glaze');
    $thread = $this->community.'/posts/'.$post->id;
    $this->get($thread)->assertOk()->assertSeeText($post->body);
    ($this->signIn)($this->neighbor)->get($url)->assertOk()->assertSeeText('Join')->assertDontSeeText('Share with the circle');
    $this->get($this->network)->assertOk()->assertSee('aria-label="Join Kiln journal"', false);
    $draft = ['actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'What about the upper rack?'];
    $this->post($this->community.'/posts', ['circle_id' => $circle->id] + $draft)->assertForbidden();
    $this->postJson($thread.'/comments', ['public_name' => 'Impostor'] + $draft)->assertOk();
    expect(CommunityEntry::where('parent_id', $post->id)->sole()->public_name)->toBe('Lime Glaze');
    $like = $this->community.'/entries/'.$post->id.'/like';
    $this->postJson($like, ['liked' => true])->assertOk();
    $this->assertDatabaseCount('marketplace_circle_members', 1);
    $join = ['actor' => 'person:'.$this->neighbor->id, 'action' => 'join'];
    $this->post($url.'/members', $join)->assertRedirect();
    $this->post($url.'/members', $join)->assertRedirect();
    $this->get($url)->assertOk()->assertSeeText('Share with the circle')->assertDontSeeText('Request pending');
    ($this->postIn)($circle, 'Next firing date');
    $remove = ['actor' => 'person:'.$this->founder->id, 'target' => $join['actor'], 'action' => 'remove'];
    ($this->signIn)($this->founder)->post($url.'/members', $remove)->assertRedirect();
    ($this->signIn)($this->neighbor)->post($url.'/members', $join)->assertConflict();
    $this->get($this->network)->assertOk()->assertDontSee('aria-label="Join Kiln journal"', false);
    $this->postJson($like, ['liked' => false])->assertForbidden();
    $this->postJson($thread.'/comments', ['request_key' => (string) Str::uuid()] + $draft)->assertForbidden();
    $this->get($url)->assertOk()->assertSeeText($post->body)->assertDontSeeText('Share with the circle');
});

test('private invitations require approval and membership never transfers to another shop owner', function (): void {
    $maker = Maker::create(['slug' => 'kiln', 'name' => 'Two potters', 'city' => 'Greer', 'story' => 'Shared studio', 'status' => 'approved']);
    foreach ([$this->founder, $this->neighbor] as $owner) {
        Membership::create(['identity_id' => $owner->id, 'maker_id' => $maker->id, 'active' => true, 'role' => 'owner']);
    }
    $circle = ($this->newCircle)('private');
    $url = $this->network.'/circles/'.$circle->id;
    $post = ($this->postIn)($circle);
    $thread = $this->community.'/posts/'.$post->id;
    $image = route('marketplace.public.community.photo', $post->id);
    $permalink = $this->community.'/entries/'.$post->id;
    $moderator = 'person:'.$this->founder->id;
    $applicant = 'person:'.$this->neighbor->id;
    $target = ['actor' => $moderator, 'target' => $applicant];
    $this->post($url.'/members', ['actor' => $moderator, 'action' => 'leave'])->assertConflict();
    $this->post($url.'/members', ['actor' => $moderator, 'action' => 'invite', 'target' => 'maker:'.$maker->id])->assertForbidden();
    $this->post($url.'/members', ['action' => 'invite'] + $target)->assertRedirect();
    $this->post($url.'/members', ['action' => 'approve'] + $target)->assertConflict();
    DB::table('marketplace_circle_members')->insert(['circle_id' => $circle->id, 'actor_kind' => 'maker',
        'actor_id' => $maker->id, 'status' => 'member', 'moderator' => true]);
    foreach ([null, $this->neighbor, $this->other] as $visitor) {
        ($this->signIn)($visitor)->get($url)->assertOk()->assertSeeText($circle->name)->assertSeeText($circle->introduction)
            ->assertDontSeeText('Indigo Glaze')->assertDontSee(base64_encode('portrait founder'))
            ->assertDontSeeText('Members & tools')->assertDontSeeText('Circle discussion')->assertDontSeeText($post->body);
        $this->get($thread)->assertNotFound();
        $this->getJson($permalink)->assertNotFound();
        $this->get($image)->assertNotFound();
        $this->get($this->network.'/profiles/person/'.$this->founder->id)->assertOk()->assertDontSeeText($circle->name);
    }
    $this->get($this->network)->assertOk()->assertSeeText($circle->name)->assertSeeText($circle->introduction)->assertDontSeeText('Indigo Glaze');
    ($this->signIn)($this->neighbor)->post($url.'/moderation', ['actor' => 'maker:'.$maker->id, 'entry' => $post->id])->assertForbidden();
    $this->post($url.'/members', ['actor' => $applicant, 'action' => 'accept'])->assertRedirect();
    $this->get($url)->assertOk()->assertSeeText('Request pending')->assertDontSeeText($post->body);
    $this->postJson($thread.'/comments', ['actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Before approval'])->assertNotFound();
    $this->postJson($permalink.'/like', ['liked' => true])->assertNotFound();
    ($this->signIn)($this->founder)->get($url)->assertOk()->assertSeeText('Membership requests')->assertSeeText('Lime Glaze');
    $this->post($url.'/members', ['action' => 'approve'] + $target)->assertRedirect();
    ($this->signIn)($this->neighbor)->get($url)->assertOk()->assertSeeText($post->body)->assertDontSee('data-share-post', false);
    $this->get($image)->assertOk();
    $this->getJson($permalink)->assertOk()->assertJsonPath('caption', $post->body);
    $this->get($this->community)->assertOk()->assertDontSeeText($post->body);
    $this->postJson($thread.'/comments', ['actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Members only reply'])->assertOk();
    $reply = CommunityEntry::where('parent_id', $post->id)->sole();
    $this->get($thread)->assertOk()->assertSeeText($reply->body);
    $this->get($this->community.'/mine')->assertOk()->assertSeeText($reply->body);
    $ownPost = ($this->postIn)($circle, 'Private post by removed member');
    $ownImage = route('marketplace.public.community.photo', $ownPost->id);
    $this->get($ownImage)->assertOk();
    $inbox = fn () => app(MarketplaceNotifications::class)->inbox($this->neighbor)->whereIn('kind', ['community_like', 'community_review', 'community_reply'])->count();
    expect($inbox())->toBeGreaterThan(0);
    ($this->signIn)($this->founder)->postJson($this->community.'/entries/'.$reply->id.'/like', ['liked' => true])->assertOk();
    $this->post($url.'/members', ['action' => 'remove'] + $target)->assertRedirect();
    $deliveries = DB::table('marketplace_customer_notifications')->where('identity_id', $this->neighbor->id);
    $before = $deliveries->count();
    $this->postJson($this->community.'/entries/'.$ownPost->id.'/like', ['liked' => true])->assertOk();
    $this->postJson($this->community.'/posts/'.$ownPost->id.'/comments', [
        'actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Reply after removal',
    ])->assertOk();
    expect($deliveries->count())->toBe($before);
    ($this->signIn)($this->neighbor)->get($thread)->assertNotFound();
    $this->getJson($permalink)->assertNotFound();
    $this->get($image)->assertNotFound();
    $this->get($ownImage)->assertNotFound();
    $this->get($this->community.'/mine')->assertOk()->assertDontSeeText($reply->body)->assertDontSeeText($ownPost->body);
    $this->get('https://potters.test/account/notifications')->assertOk()->assertDontSeeText($reply->body)->assertDontSeeText($ownPost->body);
    expect($inbox())->toBe(0)->and(CommunityEntry::visible()->count())->toBe(0)
        ->and(CommunityEntry::visible($this->neighbor)->count())->toBe(0)->and(CommunityEntry::visible($this->founder)->count())->toBe(4);
});

test('circle pages and threads show polls and only current chosen personal badges', function (string $visibility): void {
    $maker = Maker::create(['slug' => 'wheel', 'name' => 'Wheel Works', 'city' => 'Greer', 'story' => 'A studio', 'status' => 'approved']);
    $role = Membership::create(['identity_id' => $this->founder->id, 'maker_id' => $maker->id, 'active' => true, 'role' => 'owner']);
    $profile = DB::table('marketplace_social_people')->where('identity_id', $this->founder->id);
    $profile->update(['showcase' => json_encode(['affiliations' => ['maker:'.$role->id]])]);
    $circle = ($this->newCircle)($visibility);
    $url = $this->network.'/circles/'.$circle->id;
    $badge = 'aria-label="Maker · Wheel Works"';
    $this->get($url)->assertOk()->assertSee($badge, false)->assertSeeText('Add a poll')
        ->assertDontSee('<select name="actor"', false);
    $this->post($this->community.'/posts', ['actor' => 'customer', 'circle_id' => $circle->id,
        'request_key' => (string) Str::uuid(), 'body' => 'Which workshop?', 'poll_options' => ['Throwing', 'Carving']])->assertValid();
    $item = CommunityEntry::sole();
    $thread = $this->community.'/posts/'.$item->id;
    if (getenv('PERSONAL_CIRCLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/circle-build-1226');
        File::ensureDirectoryExists($directory);
        $portrait = base64_encode(File::get(public_path('images/marketplace/categories/ceramics.jpg')));
        foreach (['member' => $url, 'thread' => $thread, 'hub' => $this->network.'?create_circle=1', 'visitor' => $url] as $page => $location) {
            ($this->signIn)(in_array($page, ['member', 'thread'], true) ? $this->founder : $this->neighbor);
            $html = $this->get($location)->assertOk()->getContent();
            File::put($directory.'/'.$visibility.'-'.$page.'.html',
                str_replace([base64_encode('portrait founder'), base64_encode('portrait neighbor')], $portrait, $html));
        }
        ($this->signIn)($this->founder);
    }
    foreach ([$url, $thread] as $location) {
        $this->get($location)->assertOk()->assertSee($badge, false)->assertSeeText('Throwing')->assertSeeText('Carving')
            ->assertSee(base64_encode('portrait founder'))->assertSeeText('Indigo Glaze');
    }
    ($this->signIn)(null);
    if ($visibility === 'public') {
        $this->get($url)->assertOk()->assertSee($badge, false)->assertSeeText('Throwing');
    } else {
        $this->get($url)->assertOk()->assertDontSee($badge, false)->assertDontSeeText('Throwing');
    }
    ($this->signIn)($this->founder);
    $profile->update(['showcase' => null]);
    $this->get($thread)->assertOk()->assertDontSee($badge, false)->assertSeeText('Indigo Glaze');
    $profile->update(['showcase' => json_encode(['affiliations' => ['maker:'.$role->id]])]);
    $role->update(['active' => false]);
    $this->get($url)->assertOk()->assertDontSee($badge, false);
    $this->get($thread)->assertOk()->assertDontSee($badge, false);
})->with(['public', 'private']);

test('a private membership can use a chosen name without enabling discovery and respects a later block', function (): void {
    $circle = ($this->newCircle)('private');
    $url = $this->network.'/circles/'.$circle->id;
    $member = 'person:'.$this->neighbor->id;
    DB::table('marketplace_social_people')->where('identity_id', $this->neighbor->id)->update(['discoverable' => false]);
    ($this->signIn)($this->neighbor)->get($url)->assertOk()->assertSeeText('Request to join');
    $this->post($url.'/members', ['actor' => $member, 'action' => 'join'])->assertRedirect();
    $this->get($this->network)->assertOk()->assertSeeText('Request pending');
    ($this->signIn)($this->founder)->get($this->network)->assertOk()->assertSeeText('1 request');
    $this->get($url)->assertOk()->assertSeeText('Lime Glaze')->assertDontSee(base64_encode('portrait neighbor'));
    $this->post($url.'/members', ['actor' => 'person:'.$this->founder->id, 'target' => $member, 'action' => 'approve'])->assertRedirect();
    $this->get($this->network.'/profiles/person/'.$this->neighbor->id)->assertNotFound();
    ($this->signIn)($this->neighbor);
    $post = ($this->postIn)($circle);
    expect($post->public_name)->toBe('Lime Glaze');
    ($this->signIn)($this->founder)->get($url)->assertOk()->assertSeeText($post->body)
        ->assertDontSee(base64_encode('portrait neighbor'))->assertDontSee($this->network.'/profiles/person/'.$this->neighbor->id);
    $this->post($this->network.'/profiles/person/'.$this->founder->id.'/friend', ['actor' => $member, 'action' => 'block'])->assertForbidden();
    ($this->signIn)($this->neighbor)->post($this->network.'/profiles/person/'.$this->founder->id.'/friend', ['actor' => $member, 'action' => 'block'])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->get($this->community.'/posts/'.$post->id)->assertNotFound();
    expect(app(MakerCircles::class)->canContribute($circle->id, $this->neighbor))->toBeFalse();
});

test('founders on shared market Wi-Fi have separate creation limits and retain an interrupted form', function () {
    $input = ['name' => 'Saturday shopping crew', 'visibility' => 'private', 'introduction' => 'Local weekend plans'];
    $url = $this->network.'/circles';
    ($this->signIn)($this->founder);
    foreach (range(1, 5) as $number) {
        $this->post($url, ['name' => 'Group '.$number] + $input)->assertValid()->assertRedirect();
    }
    $this->postJson($url, $input)->assertStatus(429)->assertHeader('Retry-After');
    $this->post($url, $input)->assertSessionHasErrors('circle_profile')->assertSessionHasInput('name', $input['name']);
    ($this->signIn)($this->neighbor)->post($url, $input)->assertValid()->assertRedirect();
    $this->assertDatabaseCount('marketplace_circles', 6);
});

test('a reaction and a busy neighbor cannot lock someone out of joining on shared market Wi-Fi', function () {
    $circle = ($this->newCircle)('public');
    $entry = ($this->postIn)($circle);
    $join = $this->network.'/circles/'.$circle->id.'/members';
    $like = $this->community.'/entries/'.$entry->id.'/like';
    $data = ['action' => 'join', 'actor' => 'person:'.$this->neighbor->id];

    ($this->signIn)($this->neighbor)->postJson($like, ['liked' => true])->assertOk();
    foreach (range(1, 30) as $attempt) {
        $this->post($join, $data)->assertRedirect()->assertSessionHasNoErrors();
    }
    $this->postJson($join, $data)->assertStatus(429)->assertHeader('Retry-After');
    $this->post($join, $data)->assertRedirect()->assertSessionHasErrors('membership');
    $this->postJson($like, ['liked' => false])->assertOk();
    ($this->signIn)($this->other)->post($join, ['action' => 'join', 'actor' => 'person:'.$this->other->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('marketplace_circle_members', 3);
    $this->travel(61)->seconds();
    ($this->signIn)($this->neighbor)->post($join, $data)->assertRedirect()->assertSessionHasNoErrors();
});

test('comment limits stay with the signed-in participant across public circles', function () {
    $circle = ($this->newCircle)('public');
    $entry = ($this->postIn)($circle);
    $url = $this->community.'/posts/'.$entry->id.'/comments';
    $draft = fn () => ['actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Where is the booth?'];
    ($this->signIn)($this->neighbor);
    foreach (range(1, 12) as $attempt) {
        $this->postJson($url, $draft())->assertOk();
    }
    $this->postJson($url, $draft())->assertStatus(429);
    ($this->signIn)($this->other)->postJson($url, $draft())->assertOk();
    $this->post($this->community.'/posts', ['circle_id' => $circle->id] + $draft())->assertForbidden();
});
