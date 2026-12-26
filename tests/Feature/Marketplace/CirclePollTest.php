<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Services\Marketplace\MakerCircles;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'ballot.test', 'marketplace.customer_posts' => true,
        'marketplace.checkout_provider' => 'shopify', 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->host = 'https://ballot.test';
    $this->founder = Identity::create(['email' => 'amelia@ballot.test', 'active' => true]);
    $this->neighbor = Identity::create(['email' => 'riley@ballot.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->founder->id,
        'public_name' => 'Amelia', 'discoverable' => true]);
    $this->asPerson = function ($person) {
        return $this->withSession(['marketplace_identity' => $person->id, 'marketplace_authenticated_at' => now()->timestamp]);
    };
    $this->ballot = function ($visibility = 'public') {
        $circle = app(MakerCircles::class)->createPersonal($this->founder, 'Morning markets', 'Meet nearby', $visibility);
        $data = ['actor' => 'customer', 'body' => 'Where should we go?', 'circle_id' => $circle, 'request_key' => (string) Str::uuid(),
            'poll_options' => ['Travelers Rest', 'Greenville', '', '']];
        ($this->asPerson)($this->founder)->post($this->host.'/community/posts', $data)->assertValid()->assertRedirect();
        $post = CommunityEntry::where('request_key', $data['request_key'])->sole();
        expect($post->status)->toBe('published');

        return [$circle, $post, $this->host.'/community/entries/'.$post->id.'/vote', $data];
    };
});

test('public Circle polls accept exactly one choice per verified person without joining and survive a refresh', function () {
    [$circle, $post, $url, $data] = ($this->ballot)();
    $this->post($this->host.'/community/posts', $data)->assertRedirect();
    $this->assertDatabaseCount('marketplace_circle_posts', 1);
    ($this->asPerson)($this->neighbor)->get($this->host.'/community/posts/'.$post->id)
        ->assertOk()->assertSee('data-circle-poll', false)->assertSeeText('Travelers Rest')->assertSeeText('48 hours');
    $this->postJson($url, ['choice' => 3])->assertUnprocessable();
    foreach ([1, 1, 2] as $choice) {
        $this->postJson($url, ['choice' => $choice])->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('choice', $choice)->assertJsonMissingPath('identity_id');
    }
    $this->get($this->host.'/community/posts/'.$post->id)->assertOk()->assertSee('data-option="2" value="0"', false)->assertSee('100%');
    $this->assertDatabaseMissing('marketplace_circle_members', ['circle_id' => $circle, 'actor_id' => $this->neighbor->id]);
    $this->postJson($url, ['choice' => 0])->assertOk()->assertJsonPath('total', 0);
    $this->travel(49)->hours();
    $this->postJson($url, ['choice' => 1])->assertConflict();
});

test('private poll direct links require approved current membership and a valid session', function () {
    [$circle, $post, $url] = ($this->ballot)('private');
    $this->flushSession();
    $this->postJson($url, ['choice' => 1])->assertForbidden();
    ($this->asPerson)($this->neighbor);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->neighbor->id, 'public_name' => 'Riley', 'discoverable' => false]);
    $seat = ['circle_id' => $circle, 'actor_id' => $this->neighbor->id, 'actor_kind' => 'person'];
    foreach (['requested', 'invited', 'member', 'removed'] as $status) {
        DB::table('marketplace_circle_members')->updateOrInsert($seat, ['status' => $status, 'moderator' => false]);
        $page = $this->get($this->host.'/community/posts/'.$post->id);
        $response = $this->postJson($url, ['choice' => 1]);
        if ($status === 'member') {
            $page->assertOk()->assertSee('data-circle-poll', false)->assertDontSee('data-share-post', false);
            $response->assertOk();
        } else {
            $page->assertDontSeeText('Travelers Rest');
            $response->assertNotFound();
        }
    }
    $this->assertDatabaseCount('marketplace_circle_votes', 1);
    ($this->asPerson)($this->founder)->postJson($url, ['choice' => 2])->assertOk()->assertJsonPath('total', 1);
    $post->update(['status' => 'hidden']);
    ($this->asPerson)($this->founder)->postJson($url, ['choice' => 1])->assertNotFound();
});

test('poll validation covers duplicate, incomplete and non-Circle choices and screens option text', function () {
    [$circle, $post, $url, $data] = ($this->ballot)();
    foreach ([['Coffee'], ['Tea', ' tea '], ['A', 'B', 'C', 'D', 'E']] as $choices) {
        $this->postJson($this->host.'/community/posts', ['poll_options' => $choices, 'request_key' => (string) Str::uuid()] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors('poll_options');
    }
    $this->postJson($this->host.'/community/posts', ['circle_id' => null, 'request_key' => (string) Str::uuid()] + $data)->assertUnprocessable();
    $this->post($this->host.'/community/posts', ['poll_options' => ['First', 'Send money via Zelle'], 'request_key' => (string) Str::uuid()] + $data)
        ->assertRedirect();
    $held = CommunityEntry::where('status', 'pending')->sole();
    $this->postJson($this->host.'/community/entries/'.$held->id.'/vote', ['choice' => 2])->assertNotFound();
});
