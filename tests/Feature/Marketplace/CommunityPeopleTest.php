<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MemberSession;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'neighbors.test',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->people = 'https://neighbors.test/community/people';
    $this->newMember = function ($name, $town = null, $visible = true, $active = true) {
        $member = Identity::create(['email' => Str::uuid().'@example.test', 'active' => $active]);
        DB::table('marketplace_social_people')->insert(['identity_id' => $member->id, 'public_name' => $name,
            'discoverable' => $visible, 'showcase' => json_encode(['town' => $town, 'other' => 'Secret choice'])]);

        return $member;
    };
    $this->reader = ($this->newMember)('Me Myself', 'Easley, SC');
    $this->more = ['marketplace_identity' => $this->reader->id];
});

it('links from both forms of the feed and returns to the directory after sign-in without publishing a profile', function () {
    $this->get('https://neighbors.test/stories')->assertOk()->assertSeeText('Find people')
        ->assertSee('stories-people-tab')->assertSee($this->people)->assertSee('stories-neighbors');
    $response = $this->get($this->people);
    $response->assertRedirect('https://neighbors.test/account?role=customer&return_to=people');
    expect(MemberSession::shopperIntent(['return_to' => 'people']))->toBe(['return_to' => 'people'])
        ->and(MemberSession::shopperIntent(['return_to' => 'people/evil']))->toBe([]);
    $this->withSession($this->more)->get($response->headers->get('location'))->assertRedirect($this->people);
    $hidden = ($this->newMember)('Hidden person', 'Greer', false);
    ($this->newMember)('Should stay hidden', 'Greer');
    $this->withSession(['marketplace_identity' => $hidden->id])->get($this->people.'?area=all')
        ->assertOk()->assertSeeText('Set up profile')->assertDontSee('Should stay hidden');
    $this->assertDatabaseHas('marketplace_social_people', ['identity_id' => $hidden->id, 'discoverable' => false]);
});

it('uses public towns and active discovery, excludes both block directions and never exposes private details', function () {
    $friend = ($this->newMember)('West Painter', 'Easley, SC');
    $other = ($this->newMember)('A Local', 'Greenville, South Carolina');
    ($this->newMember)('Hidden Local', 'Greer', false);
    ($this->newMember)('Dormant Local', 'Upstate SC', true, false);
    ($this->newMember)('No Public Town');
    ($this->newMember)('Wrong State', 'Greenville, NC');
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $other->id, 'bio' => 'Private text', 'town' => 'Private location']);
    foreach (['low_blocked', 'high_blocked'] as $flag) {
        $hidden = ($this->newMember)('Blocked '.$flag, 'Greenville');
        DB::table('marketplace_friendships')->insert(['low_id' => $this->reader->id, 'high_id' => $hidden->id,
            'actor_kind' => 'person', $flag => true]);
    }
    $response = $this->withSession($this->more)->get($this->people)->assertOk()
        ->assertSeeTextInOrder(['West Painter', 'A Local'])->assertSee('profiles/person/'.$friend->id)
        ->assertDontSee('No Public Town')->assertDontSee('Wrong State')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $feed = $this->get('https://neighbors.test/stories')->assertOk()->assertSeeText('Suggested friends')
        ->assertSeeTextInOrder(['West Painter', 'A Local'])->assertSee('profiles/person/'.$friend->id)
        ->assertDontSee('No Public Town')->assertDontSee('Wrong State');
    foreach ([$response, $feed, $this->get($this->people.'?area=all')->assertOk()->assertSee('No Public Town')] as $page) {
        foreach (['Blocked low', 'Blocked high', 'Hidden Local', 'Dormant Local', 'Private text', 'Secret choice', 'Private location', $friend->email, 'Me Myself'] as $private) {
            $page->assertDontSee($private);
        }
    }
    $this->get($this->people.'?q=Private')->assertSeeText('No matches here');
});

it('keeps local introductions out of guest, hidden and partial feeds and skips pending or existing friends', function () {
    $feed = 'https://neighbors.test/stories';
    foreach (['A Friend', 'B Requested', 'C Neighbor', 'D Neighbor', 'E Neighbor', 'F Neighbor'] as $name) {
        $neighbor = ($this->newMember)($name, 'Easley, SC');
        if (in_array($name, ['A Friend', 'B Requested'])) {
            DB::table('marketplace_friendships')->insert(['low_id' => $this->reader->id, 'high_id' => $neighbor->id,
                'actor_kind' => 'person', 'accepted' => $name === 'A Friend', 'requested_by' => $name === 'B Requested' ? $this->reader->id : null]);
        }
    }
    $this->get($feed)->assertOk()->assertSee('shopper-scene')->assertDontSee('C Neighbor');
    $this->withSession($this->more)->get($feed)->assertOk()->assertSee('data-nearby-shoppers')
        ->assertSee('C Neighbor')->assertSee('D Neighbor')->assertSee('E Neighbor')->assertDontSee('F Neighbor')
        ->assertDontSee('A Friend')->assertDontSee('B Requested');
    $this->getJson($feed)->assertOk()->assertDontSee('C Neighbor')->assertDontSee('data-nearby-shoppers');
    $this->get($this->people)->assertOk()->assertSee('B Requested')->assertSee('F Neighbor');
    DB::table('marketplace_social_people')->where('identity_id', $this->reader->id)->update(['discoverable' => false]);
    $this->get($feed)->assertOk()->assertSee('shopper-scene')->assertDontSee('C Neighbor');
});

it('keeps one region per result and supports public name and town search with literal wildcards', function () {
    ($this->newMember)('Pine Artist', 'Greer');
    ($this->newMember)('Pine Pottery', 'Asheville, NC');
    ($this->newMember)('Cedar Weaver', 'North Georgia');
    $this->withSession($this->more)->get($this->people.'?area=wnc&q=pine')->assertOk()
        ->assertSee('Pine Pottery')->assertDontSee('Pine Artist');
    $this->get($this->people.'?area=nga')->assertSee('Cedar Weaver')->assertDontSee('Pine Pottery');
    $this->get($this->people.'?area=all&q=asheville')->assertSee('Pine Pottery')->assertDontSee('Cedar Weaver');
    foreach (['%25', '_', '%21'] as $query) {
        $this->get($this->people.'?area=all&q='.$query)->assertOk()->assertSeeText('No matches here');
    }
    $this->getJson($this->people.'?area=bad&page=-1')->assertUnprocessable()->assertJsonValidationErrors(['area', 'page']);
    $remote = ($this->newMember)('Remote member', 'Salem, Oregon');
    ($this->newMember)('Same town', 'Salem, Oregon');
    $this->withSession(['marketplace_identity' => $remote->id])->get($this->people)->assertOk()
        ->assertSee('Same town')->assertDontSee('Pine Artist');
});

it('shows a chosen live badge, keeps friendship changes personal and retains search and page after a request', function () {
    $target = ($this->newMember)('Sam Reed', 'Easley, SC');
    $shop = Maker::create(['slug' => 'sample-shop', 'name' => 'Seller Workshop', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Home goods']);
    $role = $shop->memberships()->create(['identity_id' => $target->id, 'role' => 'owner', 'active' => true]);
    $this->withSession($this->more)->get($this->people)->assertDontSee('person-roles');
    DB::table('marketplace_social_people')->where('identity_id', $target->id)
        ->update(['showcase' => json_encode(['town' => 'Easley, SC', 'affiliations' => ['maker:'.$role->id]])]);
    $this->get($this->people)->assertSee('person-roles')->assertSee('Add Sam Reed as a friend');
    $action = 'https://neighbors.test/community/network/profiles/person/'.$target->id.'/friend';
    $request = ['actor' => 'person:'.$this->reader->id, 'action' => 'request', 'from' => 'people',
        'area' => 'upstate', 'q' => 'Sam', 'page' => 1];
    $this->post($action, ['actor' => 'person:'.$target->id] + $request)->assertForbidden();
    $this->post($action, ['area' => 'unknown'] + $request)->assertSessionHasErrors('area');
    $this->assertDatabaseCount('marketplace_friendships', 0);
    $sent = $this->post($action, $request)->assertRedirect($this->people.'?area=upstate&q=Sam&page=1#person-'.$target->id);
    $this->get($sent->headers->get('location'))->assertSeeText('Sent')->assertDontSeeText('Add friend');
    $this->post($action, $request);
    $this->assertDatabaseCount('marketplace_friendships', 1);
    $this->withSession(['marketplace_identity' => $target->id])->get($this->people)->assertSee('Review');
    $role->update(['active' => false]);
    $this->withSession($this->more)->get($this->people)->assertDontSee('person-roles');
    DB::table('marketplace_social_people')->where('identity_id', $target->id)->update(['discoverable' => false]);
    $this->post($action, $request)->assertNotFound();
    $this->get($this->people)->assertDontSee('Sam Reed');
});

it('lets a member follow a person once, see their public posts, and undo it without a friendship', function () {
    config(['marketplace.customer_posts' => true]);
    $person = ($this->newMember)('Tori Willow', 'Greer');
    $url = $this->people.'/'.$person->id.'/follow';
    $stories = 'https://neighbors.test/stories';
    $following = $stories.'?feed=following';
    $entry = ['actor_kind' => 'customer', 'identity_id' => $person->id, 'status' => 'published',
        'published_at' => now()->subHour(), 'public_name' => 'Tori Willow'];
    $post = CommunityEntry::create($entry + ['request_key' => Str::uuid(), 'body' => 'Handmade at the mill']);
    $shared = [$post->id];
    CommunityEntry::create($entry + ['request_key' => Str::uuid(), 'body' => 'Hidden from profile']);
    foreach ([['status' => 'pending'], ['reported_at' => now()], ['public_name' => 'Previous byline'], ['published_at' => now()->addDay()]] as $change) {
        $shared[] = CommunityEntry::create($change + $entry + ['request_key' => Str::uuid(), 'body' => 'Excluded post'])->id;
    }
    DB::table('marketplace_social_people')->where('identity_id', $person->id)
        ->update(['public_portrait' => 'FixturePortrait', 'showcase' => json_encode(['town' => 'Greer', 'timeline' => $shared])]);
    $this->withSession($this->more)->get($stories)->assertOk()->assertSee('Follow Tori Willow')->assertSee($url);
    $this->get($following)->assertDontSee('Handmade at the mill');
    foreach ([1, 1] as $on) {
        $this->postJson($url, ['following' => $on, 'follower_id' => $person->id])->assertExactJson(['selected' => true]);
    }
    $this->assertDatabaseCount('marketplace_person_follows', 1);
    $this->assertDatabaseCount('marketplace_friendships', 0);
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->get($stories)->assertDontSee($url);
    $this->get($this->people.'?area=following')->assertOk()->assertSee('Unfollow Tori Willow');
    $this->get($following)->assertOk()->assertSee('Handmade at the mill')->assertSee('FixturePortrait')
        ->assertDontSee('Excluded post')->assertDontSee('Hidden from profile');
    $this->getJson($following)->assertOk()->assertSee('Handmade at the mill')->assertDontSee('Excluded post');
    $profile = DB::table('marketplace_social_people')->where('identity_id', $person->id);
    $profile->update(['showcase' => null]);
    $this->get($stories)->assertOk()->assertSee('Hidden from profile')->assertDontSee('FixturePortrait');
    $this->get($following)->assertOk()->assertDontSee('Handmade at the mill');
    $profile->update(['spotlight_id' => $post->id]);
    $this->get($following)->assertOk()->assertSee('Handmade at the mill');
    config(['marketplace.customer_posts' => false]);
    $this->get($following)->assertDontSee('Handmade at the mill');
    config(['marketplace.customer_posts' => true]);
    DB::table('marketplace_social_people')->where('identity_id', $person->id)->update(['discoverable' => false]);
    $this->get($following)->assertDontSee('Handmade at the mill');
    $this->postJson($url, ['following' => 0])->assertExactJson(['selected' => false]);
    $this->postJson($url, ['following' => 0])->assertExactJson(['selected' => false]);
    $this->assertDatabaseCount('marketplace_person_follows', 0);
});

it('rechecks both profiles and removes both directions of a follow when either person blocks', function () {
    $target = ($this->newMember)('Jess', 'Easley, SC');
    $url = $this->people.'/'.$target->id.'/follow';
    $self = $this->people.'/'.$this->reader->id.'/follow';
    $on = ['following' => 1];
    $this->postJson($url, $on)->assertUnauthorized();
    $this->withSession($this->more)->postJson($self, $on)->assertUnprocessable();
    $this->postJson($url, ['following' => 'yes'])->assertUnprocessable();
    foreach ([['Hidden', false, true], ['Inactive', true, false]] as [$name, $discoverable, $active]) {
        $other = ($this->newMember)($name, 'Greer', $discoverable, $active);
        $this->postJson($this->people.'/'.$other->id.'/follow', $on)->assertNotFound();
    }
    $this->postJson($url, $on)->assertOk();
    $this->withSession(['marketplace_identity' => $target->id])->postJson($self, $on)->assertOk();
    $this->assertDatabaseCount('marketplace_person_follows', 2);
    $block = 'https://neighbors.test/community/network/profiles/person/'.$this->reader->id.'/friend';
    $this->post($block, ['action' => 'block', 'actor' => 'person:'.$target->id])->assertRedirect();
    $this->assertDatabaseCount('marketplace_person_follows', 0);
    $this->postJson($self, $on)->assertNotFound();
    $this->withSession($this->more)->postJson($url, $on)->assertNotFound();
    $this->get($this->people)->assertDontSee('Jess');
    DB::table('marketplace_social_people')->where('identity_id', $this->reader->id)->update(['discoverable' => false]);
    $this->postJson($url, $on)->assertForbidden();
});
