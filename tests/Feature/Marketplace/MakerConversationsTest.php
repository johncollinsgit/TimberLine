<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'shopify']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Mail::fake();
    $this->host = 'https://marketsandmakers.test';
    $this->shop = Maker::create(['name' => 'Firefly Prints', 'slug' => 'firefly', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Paper prints']);
    $member = fn ($name) => Identity::create(['email' => $name.'@example.test', 'name' => 'Private '.$name, 'active' => true]);
    $this->owner = $member('owner');
    $this->buyer = $member('buyer');
    $this->other = $member('other');
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->follow = $this->host.'/makers/firefly/follow';
    $this->account = $this->host.'/account/makers/'.$this->shop->id.'/messages';
    $this->workspace = $this->host.'/maker/'.$this->shop->id;
    $this->asMember = fn ($who) => $this->withSession(['marketplace_identity' => $who->id]);
    $this->message = fn ($body) => ['action' => 'send', 'request_id' => (string) Str::uuid(), 'body' => $body];
});

it('keeps follows anonymous until the shopper shares a discoverable name with this shop', function () {
    ($this->asMember)($this->buyer)->post($this->follow, ['following' => 1])->assertRedirect();
    $this->post($this->account, ['action' => 'privacy', 'share_name' => 1])->assertSessionHasErrors('share_name');
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->buyer->id, 'public_name' => 'Paper Finch', 'discoverable' => true]);
    ($this->asMember)($this->owner)->get($this->workspace.'/audience')->assertOk()->assertSeeText('1 follower')->assertDontSeeText('Paper Finch')->assertDontSeeText('Private buyer');
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'privacy', 'share_name' => 1])->assertRedirect();
    ($this->asMember)($this->owner)->get($this->workspace.'/audience')->assertOk()->assertSeeText('Paper Finch')->assertDontSeeText('Private buyer')->assertDontSeeText($this->buyer->email);
    ($this->asMember)($this->other)->get($this->workspace.'/audience')->assertForbidden();
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'privacy', 'share_name' => 0])->assertRedirect();
    ($this->asMember)($this->owner)->get($this->workspace.'/audience')->assertDontSeeText('Paper Finch')->assertSeeText('1 follower');
});

it('only lets a followed shopper open a private thread, and scope, deduplication and revocation survive a retry', function (string $close) {
    $note = ($this->message)('Is this paper recycled?');
    $this->get($this->account)->assertForbidden();
    ($this->asMember)($this->buyer)->get($this->account)->assertNotFound();
    $this->post($this->account, $note)->assertSessionHasErrors('body');
    $this->post($this->follow, ['following' => 1])->assertRedirect();
    ($this->asMember)($this->owner)->post($this->workspace.'/messages/444', ($this->message)('Unsolicited'))->assertNotFound();
    ($this->asMember)($this->buyer)->get($this->account)->assertSeeText('Send a private message to let this shop reply.');
    $this->post($this->account, $note)->assertRedirect();
    $this->post($this->account, $note)->assertRedirect();
    $id = DB::table('marketplace_maker_conversations')->sole()->id;
    expect(DB::table('marketplace_maker_messages')->count())->toBe(1)
        ->and(DB::table('marketplace_maker_messages')->value('body'))->not->toContain($note['body']);
    $room = $this->workspace.'/messages/'.$id;
    $this->get($this->host.'/account/messages')->assertOk()->assertSeeText($this->shop->name);
    ($this->asMember)($this->other)->get($this->account)->assertNotFound();
    $this->get($room)->assertForbidden();
    $this->get($this->host.'/account/messages')->assertDontSeeText($this->shop->name);
    $this->post($room, ($this->message)('Not the recipient'))->assertForbidden();
    ($this->asMember)($this->owner)->get($room)->assertOk()->assertSeeText($note['body'])->assertDontSeeText($this->buyer->email)->assertDontSeeText('Private buyer');
    $this->post($room, ($this->message)('Yes, the paper is recycled.'))->assertRedirect();
    ($this->asMember)($this->buyer)->get($this->account)->assertSeeText('Yes, the paper is recycled.');
    if ($close === 'shopper') {
        $this->post($this->account, ['action' => 'stop'])->assertRedirect();
    } elseif ($close === 'maker') {
        ($this->asMember)($this->owner)->post($room, ['action' => 'stop'])->assertRedirect();
    } else {
        $this->post($this->follow, ['following' => 0])->assertRedirect();
        $this->post($this->follow, ['following' => 1])->assertRedirect();
    }
    ($this->asMember)($this->buyer)->post($this->account, ($this->message)('Late shopper reply'))->assertSessionHasErrors('body');
    $this->get($this->account)->assertSeeText('This conversation is closed.')->assertSeeText($note['body']);
    ($this->asMember)($this->owner)->post($room, ($this->message)('Late maker reply'))->assertSessionHasErrors('body');
    expect(DB::table('marketplace_maker_messages')->count())->toBe(2);
    Mail::assertNothingSent();
})->with(['shopper', 'maker', 'unfollow']);
