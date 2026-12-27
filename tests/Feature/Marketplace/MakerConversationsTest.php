<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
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
    $this->alert = fn ($kind, $event) => $this->host.'/account/notifications/'.hash('sha256', $kind.':'.$event).'/message';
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
    $this->getJson($this->account)->assertForbidden();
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

it('keeps private messages and unread receipts scoped to the viewer, shop and role', function () {
    $inbox = $this->host.'/account/messages';
    $audience = $this->workspace.'/audience';
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect($this->account);
    $this->get($inbox)->assertOk()->assertSeeText('Start a conversation')->assertSeeText($this->shop->name);
    $note = ($this->message)('Private paper question');
    $this->post($this->account, $note)->assertRedirect();
    $this->post($this->account, $note)->assertRedirect();
    $id = DB::table('marketplace_maker_conversations')->sole()->id;
    $room = $this->workspace.'/messages/'.$id;
    ($this->asMember)($this->owner)->get($inbox)->assertOk()->assertSeeText('Shop inboxes')->assertSeeText('1 unread')->assertDontSeeText($note['body']);
    $this->get($audience)->assertOk()->assertSeeText('1 unread')->assertSeeText('Private shopper')->assertDontSeeText('Private buyer');
    $this->get($this->host.'/account/notifications')->assertOk()
        ->assertSee(($this->alert)('maker_chat', DB::table('marketplace_maker_messages')->sole()->id))->assertDontSeeText($note['body']);
    ($this->asMember)($this->other)->get($room)->assertForbidden();
    $this->get($inbox)->assertDontSeeText($this->shop->name);
    ($this->asMember)($this->owner)->get($room)->assertOk()->assertSeeText($note['body']);
    $this->get($audience)->assertDontSeeText('1 unread');
    $this->post($room, ($this->message)('Secret shop reply'))->assertRedirect();
    ($this->asMember)($this->buyer)->get($inbox)->assertSeeText('1 unread')->assertDontSeeText('Secret shop reply');
    $this->get($this->account)->assertSeeText('Secret shop reply');
    $this->get($inbox)->assertDontSeeText('1 unread');
    Mail::assertNothingSent();
});

it('mutes alerts for one participant without muting the inbox or another owner', function () {
    $notifications = $this->host.'/account/notifications';
    $inbox = $this->host.'/account/messages';
    $counts = $notifications.'/counts?shop='.$this->shop->id;
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'alerts', 'muted' => 1])->assertNotFound();
    $this->post($this->follow, ['following' => 1])->assertRedirect();
    $this->post($this->account, ($this->message)('A private note about paper'))->assertRedirect();
    $thread = DB::table('marketplace_maker_conversations')->sole();
    $room = $this->workspace.'/messages/'.$thread->id;

    ($this->asMember)($this->other)->post($room, ['action' => 'alerts', 'muted' => 1])->assertForbidden();
    ($this->asMember)($this->owner)->post($room, ['action' => 'alerts', 'muted' => 1])->assertRedirect($room);
    $this->getJson($counts)->assertExactJson(['total' => 1, 'chats' => 1, 'shop_chats' => 1]);
    $this->get($notifications)->assertOk()->assertDontSeeText('Open message');
    $this->post($notifications.'/read')->assertRedirect();
    $this->get($this->workspace.'/audience')->assertSeeText('1 unread');

    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    ($this->asMember)($this->buyer)->post($this->account, ($this->message)('Can you hold it until Saturday?'))->assertRedirect();
    ($this->asMember)($this->other)->getJson($counts)->assertExactJson(['total' => 1, 'chats' => 1, 'shop_chats' => 1]);
    $this->get($room)->assertSeeText('Mute alerts')->assertSeeText('Can you hold it until Saturday?');

    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'alerts', 'muted' => 1])->assertRedirect($this->account);
    $this->post($this->account, ['action' => 'alerts', 'muted' => 1])->assertRedirect($this->account);
    ($this->asMember)($this->owner)->post($room, ($this->message)('Yes, I will bring it Saturday.'))->assertRedirect();
    ($this->asMember)($this->buyer)->getJson($counts)->assertExactJson(['total' => 0, 'chats' => 1, 'shop_chats' => 0]);
    $this->get($notifications)->assertOk()->assertDontSeeText('Open message');
    $this->get($inbox)->assertSeeText('1 unread');
    $this->get($this->account)->assertSeeText('Yes, I will bring it Saturday.')->assertSeeText('Unmute alerts');
    $this->get($inbox)->assertDontSeeText('1 unread');

    $this->post($this->account, ['action' => 'alerts', 'muted' => 0])->assertRedirect($this->account);
    ($this->asMember)($this->owner)->post($room, ($this->message)('We will be at booth 5.'))->assertRedirect();
    ($this->asMember)($this->buyer)->getJson($counts)->assertExactJson(['total' => 1, 'chats' => 1, 'shop_chats' => 0]);
    $this->get($notifications)->assertOk()->assertSeeText('Open message');
    $this->assertDatabaseHas('marketplace_maker_follows', ['identity_id' => $this->buyer->id, 'maker_id' => $this->shop->id]);
    $this->assertDatabaseHas('marketplace_maker_conversations', ['id' => $thread->id, 'stopped_at' => null]);
    Mail::assertNothingSent();
});

it('permits an invited shop to write first and revokes access when owner membership ends', function () {
    $audience = $this->workspace.'/audience';
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'invite'])->assertNotFound();
    $this->post($this->follow, ['following' => 1])->assertRedirect();
    $this->get($this->account)->assertSeeText('Invite maker to message me');
    $this->post($this->account, ['action' => 'invite'])->assertRedirect();
    $this->post($this->account, ['action' => 'invite'])->assertRedirect();
    $id = DB::table('marketplace_maker_conversations')->sole()->id;
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $room = $this->workspace.'/messages/'.$id;
    ($this->asMember)($this->owner)->get($audience)->assertSeeText('Invited you to write first')->assertSeeText('1 unread');
    $this->get($room)->assertSeeText('This follower invited you')->assertDontSeeText($this->buyer->email);
    $this->post($room, ($this->message)('Thanks for connecting!'))->assertRedirect();
    Membership::where('maker_id', $this->shop->id)->update(['active' => false]);
    $this->get($room)->assertForbidden();
    $this->post($room, ($this->message)('No access'))->assertForbidden();
    $this->get($this->host.'/account/messages')->assertDontSeeText('Shop inboxes');
    ($this->asMember)($this->buyer)->get($this->account)->assertSeeText('Thanks for connecting!');
    $this->post($this->account, ['action' => 'stop'])->assertRedirect();
    $this->post($this->account, ['action' => 'invite'])->assertNotFound();
    $this->assertDatabaseCount('marketplace_maker_messages', 1);
    Mail::assertNothingSent();
});

it('starts the conversation from the maker profile without sending a message or exposing a private follower', function () {
    $url = $this->host.'/makers/firefly';
    $this->get($url)->assertOk()->assertSeeText('Sign in to message');
    ($this->asMember)($this->buyer)->get($url)->assertOk()->assertSeeText('Follow & message');
    $this->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect($this->account);
    $this->get($url)->assertSeeText('Message maker')->assertSee($this->account);
    ($this->asMember)($this->owner)->get($url)->assertDontSeeText('Follow & message');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $this->assertDatabaseCount('marketplace_maker_conversations', 0);
    $this->get($this->workspace.'/audience')->assertOk()->assertDontSeeText($this->buyer->email)->assertDontSeeText($this->buyer->name);
});
it('tracks each shop owner independently and only clears unread status for displayed pages', function () {
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->other->id, 'role' => 'owner', 'active' => true]);
    ($this->asMember)($this->buyer)->post($this->follow, ['following' => 1])->assertRedirect();
    $service = app(\App\Services\Marketplace\MakerConversations::class);
    for ($i = 1; $i <= 31; $i++) {
        $service->send($this->buyer->id, $this->shop->id, false, ($this->message)('Message '.$i));
    }
    $room = $this->workspace.'/messages/'.DB::table('marketplace_maker_conversations')->sole()->id;
    $audience = $this->workspace.'/audience';
    ($this->asMember)($this->owner)->get($room)->assertSeeText('Message 31');
    $this->get($audience)->assertSeeText('1 unread');
    $this->get($room.'?page=2')->assertSeeText('Message 1');
    $this->get($audience)->assertDontSeeText('1 unread');
    ($this->asMember)($this->other)->get($audience)->assertSeeText('31 unread');
});

it('keeps a compact private thread with a linked maker portrait and settings on demand', function () {
    ($this->asMember)($this->buyer)->post($this->follow, ['following' => 1])->assertRedirect();
    $this->get($this->account)->assertOk()->assertSeeText('FP')->assertSee($this->host.'/makers/firefly');
    $photo = '/images/marketplace/channels/john-collins-moloul-avatar.webp';
    $this->shop->update(['name' => 'John Collins', 'slug' => 'john-collins-moloul']);
    $this->post($this->account, ($this->message)('Will you bring the blue prints to Travelers Rest?'))->assertRedirect();
    $room = $this->workspace.'/messages/'.DB::table('marketplace_maker_conversations')->sole()->id;
    ($this->asMember)($this->owner)->post($room, ($this->message)('Yes, I’ll have them at my booth on Saturday.'))->assertRedirect();
    $this->get($room)->assertOk()->assertSeeText('Private shopper')->assertDontSeeText('Name visibility');
    ($this->asMember)($this->buyer)->get($this->account)->assertOk()
        ->assertSee('aria-label="Inbox"', false)
        ->assertSee('href="'.$this->host.'/makers/john-collins-moloul"', false)
        ->assertSee('src="'.$photo.'"', false)
        ->assertSee('aria-label="Send message"', false)
        ->assertSee('popovertarget="chat-settings"', false)
        ->assertSee('id="chat-settings" popover', false)
        ->assertSeeText('Name visibility')
        ->assertDontSeeText('Follower privacy')
        ->assertDontSeeText('Jump to reply')
        ->assertSeeInOrder(['have them at my booth', '<time datetime=', 'Will you bring', '<time datetime='], false);
});

it('finds only contactable makers and opens a composer without sending or identifying a follower', function () {
    $inbox = $this->host.'/account/messages';
    $new = $inbox.'?new=1';
    $this->getJson($new)->assertForbidden();
    $empty = Maker::create(['name' => 'Unclaimed Firefly', 'slug' => 'empty', 'city' => 'Greenville', 'story' => 'Handmade', 'status' => 'approved']);
    $own = Maker::create(['name' => 'My Firefly', 'slug' => 'own', 'city' => 'Greenville', 'story' => 'Handmade', 'status' => 'approved']);
    Membership::create(['maker_id' => $own->id, 'identity_id' => $this->buyer->id, 'role' => 'owner', 'active' => true]);
    ($this->asMember)($this->buyer)->get($inbox)->assertOk()->assertSee($new)->assertSeeText('New message');
    $results = $this->get($new.'&q=fiReFly')->assertOk()->assertSeeText('Firefly Prints')->assertSeeText('Follow & message');
    // The active shop also appears in the member switcher, outside the recipient list.
    expect($results->viewData('makers')->pluck('id')->all())->toBe([$this->shop->id])
        ->and(Str::between($results->getContent(), '<section class="chat-list">', '</section>'))
        ->toContain($this->shop->name)->not->toContain($empty->name, $own->name);
    $this->get($new.'&q=pottery')->assertSeeText('No available makers match that name.');
    $this->get($new.'&q[]=bad')->assertSessionHasErrors('q');
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect($this->account);
    $this->get($new)->assertSee($this->account)->assertDontSeeText('Follow & message');
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $audience = $this->workspace.'/audience?new=1';
    ($this->asMember)($this->owner)->get($audience)->assertOk()->assertDontSeeText('Private shopper')->assertDontSeeText($this->buyer->email);
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'invite'])->assertRedirect();
    ($this->asMember)($this->owner)->get($audience)->assertSeeText('Invited you to write first')->assertDontSeeText($this->buyer->email);
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'stop'])->assertRedirect();
    $this->get($new)->assertDontSeeText($this->shop->name);
    ($this->asMember)($this->owner)->get($audience)->assertDontSeeText('Invited you to write first');
    Mail::assertNothingSent();
});

it('moves the latest reply to the top for both sides when timestamps tie', function () {
    $this->freezeTime();
    $second = Maker::create(['name' => 'Juniper Pottery', 'slug' => 'juniper', 'city' => 'Greenville', 'story' => 'Handmade', 'status' => 'approved']);
    Membership::create(['maker_id' => $second->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $also = $this->host.'/account/makers/'.$second->id.'/messages';
    $inbox = $this->host.'/account/messages';
    $audience = $this->workspace.'/audience';
    foreach ([[$this->buyer, $this->account], [$this->buyer, $also], [$this->other, $this->account]] as [$person, $url]) {
        ($this->asMember)($person)->post($url, ['action' => 'follow_to_chat'])->assertRedirect();
        $this->post($url, ($this->message)('Private question'))->assertRedirect();
    }
    $ids = DB::table('marketplace_maker_conversations')->where('maker_id', $this->shop->id)->orderBy('id')->pluck('id');
    $firstRoom = $this->workspace.'/messages/'.$ids[0];
    $secondRoom = $this->workspace.'/messages/'.$ids[1];
    ($this->asMember)($this->buyer)->get($inbox)->assertSeeInOrder([$second->name, $this->shop->name]);
    ($this->asMember)($this->owner)->get($audience)->assertSeeInOrder([$secondRoom, $firstRoom]);
    $this->get($firstRoom)->assertSeeText('Private question');
    $this->post($firstRoom, ($this->message)('Latest answer'))->assertRedirect();
    $this->get($audience)->assertSeeInOrder([$firstRoom, $secondRoom])->assertDontSeeText('Private question');
    ($this->asMember)($this->buyer)->get($inbox)->assertSeeInOrder([$this->shop->name, $second->name])->assertSeeText('1 unread');
    $this->get($this->account)->assertSeeTextInOrder(['Latest answer', 'Private question']);
    $this->get($inbox)->assertDontSeeText('1 unread');
});

it('shows message notifications and scoped badges and clears only the requested inbox', function () {
    $notifications = $this->host.'/account/notifications';
    $filtered = $notifications.'?messages=1';
    $inbox = $this->host.'/account/messages';
    $audience = $this->workspace.'/audience';
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect();
    $this->post($this->account, ($this->message)('Courier note'))->assertRedirect();
    $id = DB::table('marketplace_maker_conversations')->sole()->id;
    $room = $this->workspace.'/messages/'.$id;
    ($this->asMember)($this->owner)->get($notifications)->assertOk()->assertSeeText('Inbox · 1 unread')->assertSee($filtered)->assertSee('Notifications, 2 unread');
    $this->get($audience)->assertSee('aria-label="1 unread message"', false);
    $this->get($filtered)->assertOk()->assertSee(($this->alert)('maker_chat', DB::table('marketplace_maker_messages')->sole()->id))
        ->assertDontSeeText('Courier note')->assertDontSeeText('A customer followed');
    $this->get($room)->assertDontSee('aria-label="1 unread message"', false)->assertSee('Notifications, 1 unread');
    $this->post($room, ($this->message)('Private reply'))->assertRedirect();
    ($this->asMember)($this->buyer)->get($filtered)->assertSee(($this->alert)('shopper_chat', DB::table('marketplace_maker_messages')->max('id')))
        ->assertSeeText($this->shop->name)->assertSeeText('Sent you a message')->assertDontSeeText('Private reply')->assertDontSee($room);
    $this->get($inbox)->assertSeeText('1 unread');
    $this->post($this->account, ($this->message)('New note'))->assertRedirect();
    ($this->asMember)($this->owner)->post($notifications.'/read', ['messages' => 1])->assertRedirect($filtered);
    $this->get($inbox)->assertDontSeeText('1 unread')->assertSee('Notifications, 1 unread');
    ($this->asMember)($this->buyer)->get($inbox)->assertSeeText('1 unread');
    $this->get($this->account)->assertDontSee('Notifications, 1 unread');
    Mail::assertNothingSent();
});

it('opens the exact private question and answer after newer messages without clearing someone else’s alerts', function () {
    $notices = $this->host.'/account/notifications';
    $conversations = app(\App\Services\Marketplace\MakerConversations::class);
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect();
    $this->post($this->account, ($this->message)('Can I pick up the oak print at the market?'))->assertRedirect();
    $thread = DB::table('marketplace_maker_conversations')->sole();
    $question = DB::table('marketplace_maker_messages')->sole()->id;
    $room = $this->workspace.'/messages/'.$thread->id;
    ($this->asMember)($this->owner)->post($room, ($this->message)('Yes, I’ll bring the oak print to booth 5.'))->assertRedirect();
    $reply = DB::table('marketplace_maker_messages')->max('id');
    for ($i = 1; $i <= 34; $i++) {
        $conversations->send($this->buyer->id, $this->shop->id, $i % 2 === 0, ($this->message)('Later message '.$i));
    }

    $buyerAlert = ($this->alert)('shopper_chat', $reply);
    $makerAlert = ($this->alert)('maker_chat', $question);
    $where = fn ($actor, $kind) => DB::table('marketplace_customer_notifications')
        ->where('identity_id', $actor->id)->where('kind', $kind)->whereNull('read_at');
    $buyerDestination = $this->account.'?message='.$reply.'&alerts=messages&alerts_page=2#message-'.$reply;
    ($this->asMember)($this->other)->post($buyerAlert)->assertRedirect($notices)->assertSessionHas('status', 'This message is no longer available.');
    ($this->asMember)($this->buyer)->post($makerAlert)->assertRedirect($notices);
    $count = $where($this->buyer, 'shopper_chat')->count();
    $this->post($buyerAlert, ['messages' => 1, 'page' => 2])->assertRedirect($buyerDestination)->assertStatus(303);
    expect($where($this->buyer, 'shopper_chat')->count())->toBe($count);
    $this->get($buyerDestination, ['Purpose' => 'prefetch'])->assertOk();
    expect($where($this->buyer, 'shopper_chat')->count())->toBe($count);
    $this->get($buyerDestination)->assertOk()->assertSeeText('Yes, I’ll bring the oak print to booth 5.')
        ->assertSee('id="message-'.$reply.'" class="chat-received chat-focused"', false)->assertDontSeeText('Later message 34')
        ->assertSee('messages=1&amp;page=2', false)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($buyerDestination)->assertOk();
    expect($where($this->buyer, 'shopper_chat')->count())->toBe($count - 1);

    $makerDestination = $room.'?message='.$question.'&alerts=all&alerts_page=1#message-'.$question;
    ($this->asMember)($this->owner)->post($makerAlert)->assertRedirect($makerDestination);
    $this->get($makerDestination)->assertOk()->assertSeeText('Can I pick up the oak print at the market?')
        ->assertSee('id="message-'.$question.'" class="chat-received chat-focused"', false);
    Membership::where('maker_id', $this->shop->id)->update(['active' => false]);
    $this->post($makerAlert)->assertRedirect($notices);
    $this->get($makerDestination)->assertForbidden();
    Mail::assertNothingSent();
});

it('reopens the exact message after password sign-in without putting message references in the login link', function () {
    config(['marketplace.basket_design_preview' => true]);
    if (getenv('MARKETPLACE_INBOX_RETURN_FIXTURES') === '1') {
        $this->withVite();
    }
    $capture = function ($response, string $name) {
        if (getenv('MARKETPLACE_INBOX_RETURN_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/marketplace-messages');
            File::ensureDirectoryExists($directory);
            File::put($directory.'/inbox-return-'.$name.'.html', $response->getContent());
        }
    };
    $listing = Listing::create(['maker_id' => $this->shop->id, 'slug' => 'oak-print', 'title' => 'Oak print',
        'category' => 'Art', 'description' => 'Woodland print', 'images' => [], 'price_cents' => 3200,
        'stock_quantity' => 4, 'status' => 'approved']);
    $product = ['product' => 'listing:'.$listing->id];
    $preview = $this->account.'?'.http_build_query($product);
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'] + $product)->assertRedirect($preview);
    $this->post($this->account, ['action' => 'product_send', 'stamp' => $this->get($preview)->viewData('question')['stamp'],
        'request_id' => (string) Str::uuid(), 'body' => 'Does the print come framed?'] + $product)->assertSessionHasNoErrors()->assertRedirect($this->account);
    $thread = DB::table('marketplace_maker_conversations')->sole();
    $question = DB::table('marketplace_maker_messages')->sole()->id;
    $room = $this->workspace.'/messages/'.$thread->id;
    ($this->asMember)($this->owner)->post($room, ($this->message)('Yes, it comes with an oak frame.') + ['reply_to' => $question])
        ->assertSessionHasNoErrors()->assertRedirect($room);
    $reply = DB::table('marketplace_maker_messages')->max('id');
    foreach ([$this->buyer, $this->owner, $this->other] as $identity) {
        IdentityFactor::create(['identity_id' => $identity->id, 'version' => 1, 'password_hash' => Hash::make('private-message-fixture')]);
    }
    $shopperLink = $this->account.'?message='.$reply.'&alerts=messages&alerts_page=2';
    $makerLink = $room.'?message='.$question;
    $linkedReply = $this->account.'?reply='.$reply;
    $login = function ($target, ?string $fixture = null) use ($capture) {
        $prompt = $this->withSession(['marketplace_identity' => null, 'marketplace_factor_version' => null])->get($target);
        $prompt->assertRedirect()->assertHeader('Referrer-Policy', 'no-referrer');
        $location = $prompt->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        expect(array_keys($query))->toBe(['role', 'return_to'])
            ->and($query['return_to'])->toMatch('/^inbox-[A-Za-z0-9]{24}$/D');
        $page = $this->get($location)->assertOk()->assertSeeText('Sign in to open your messages.')
            ->assertDontSeeText('Yes, it comes with an oak frame.');
        if ($fixture) {
            $capture($page, $fixture);
        }

        return $query;
    };
    $signIn = fn ($context, $actor) => $this->post($this->host.'/account/password',
        $context + ['email' => $actor->email, 'password' => 'private-message-fixture']);

    $shopper = $login($shopperLink);
    $maker = $login($makerLink, 'maker-signin');
    expect($shopper['return_to'])->not->toBe($maker['return_to']);
    $signIn($shopper, $this->buyer)->assertRedirect($shopperLink.'#message-'.$reply);
    $this->get($shopperLink)->assertOk()->assertSeeText('Yes, it comes with an oak frame.')->assertSee('messages=1&amp;page=2', false);
    $this->withSession(['marketplace_identity' => null, 'marketplace_factor_version' => null]);
    $signIn($maker, $this->owner)->assertRedirect($makerLink.'#message-'.$question);
    $capture($this->get($makerLink.'#message-'.$question)->assertOk()->assertSeeText('Does the print come framed?'), 'maker-thread');
    $this->withSession(['marketplace_identity' => null, 'marketplace_factor_version' => null]);
    $signIn($maker, $this->owner)->assertRedirect($this->host.'/account/messages');
    $signIn($login($shopperLink), $this->other)->assertRedirect($this->host.'/account/messages');
    $this->get($this->host.'/account/messages')->assertDontSeeText('Yes, it comes with an oak frame.');
    $signIn($login($linkedReply, 'shopper-signin'), $this->buyer)->assertRedirect($linkedReply.'#message-'.$reply);
    $capture($this->get($linkedReply)->assertOk()->assertSeeText('Reply to your question')
        ->assertSee('id="message-'.$reply.'" class="chat-received chat-focused"', false), 'shopper-thread');
    $signIn($login($linkedReply), $this->other)->assertRedirect($this->host.'/account/messages');
    expect(DB::table('marketplace_maker_messages')->count())->toBe(2);
    Mail::assertNothingSent();
});

it('keeps the alerts filter through sign-in and rejects stale or foreign message focus', function () {
    $inbox = $this->host.'/account/messages';
    $alerts = $this->host.'/account/notifications?messages=1&page=2';
    $prompt = $this->get($alerts);
    $prompt->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($prompt->headers->get('Location'))->assertRedirect($alerts);

    $this->getJson($this->account.'?message=19')->assertStatus(404);
    $prompt = $this->withSession(['marketplace_identity' => null])->get($this->account.'?message=19');
    $prompt->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($prompt->headers->get('Location'))->assertRedirect($inbox);

    $prompt = $this->withSession(['marketplace_identity' => null])->get($inbox.'?new=1');
    $prompt->assertRedirect();
    $this->travel(21)->minutes();
    $this->withSession(['marketplace_identity' => $this->buyer->id])->get($prompt->headers->get('Location'))->assertRedirect($inbox);
});

it('refreshes inbox badges without exposing or marking private messages read', function () {
    $url = $this->host.'/account/notifications/counts?shop='.$this->shop->id;
    $this->getJson($url)->assertForbidden();
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect();
    $this->post($this->account, ($this->message)('Private question'))->assertRedirect();
    $thread = DB::table('marketplace_maker_conversations')->sole();
    $empty = ['total' => 0, 'chats' => 0, 'shop_chats' => 0];
    ($this->asMember)($this->other)->getJson($url)->assertExactJson($empty);
    ($this->asMember)($this->owner)->get($this->workspace.'/audience')->assertOk()
        ->assertSee('data-new-replies hidden', false)->assertSee('data-badge-source="'.$url.'"', false);
    $refresh = $this->getJson($url)->assertOk()
        ->assertExactJson(['total' => 2, 'chats' => 1, 'shop_chats' => 1]);
    expect($refresh->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->getJson($url.'99')->assertExactJson(['total' => 2, 'chats' => 1, 'shop_chats' => 0]);
    $this->get($this->workspace.'/messages/'.$thread->id)->assertOk()->assertSeeText('Private question');
    $this->getJson($url)->assertExactJson(['total' => 1, 'chats' => 0, 'shop_chats' => 0]);
    $this->post($this->workspace.'/messages/'.$thread->id, ($this->message)('Private response'))->assertRedirect();
    ($this->asMember)($this->buyer)->getJson($url)->assertExactJson(['total' => 1, 'chats' => 1, 'shop_chats' => 0]);
    $this->get($this->account)->assertSeeText('Private response');
    $this->getJson($url)->assertExactJson($empty);
    Mail::assertNothingSent();
});

it('keeps prior chat history but stops new private messages on a block in either direction', function (bool $byShopper) {
    ($this->asMember)($this->buyer)->post($this->account, ['action' => 'follow_to_chat'])->assertRedirect();
    $this->post($this->account, ($this->message)('Original note'))->assertRedirect();
    $room = $this->workspace.'/messages/'.DB::table('marketplace_maker_conversations')->sole()->id;
    [$actor, $other] = $byShopper ? [$this->buyer, $this->owner] : [$this->owner, $this->buyer];
    DB::table('marketplace_social_people')->insert(['identity_id' => $other->id, 'public_name' => 'Paper Finch', 'discoverable' => true]);
    $community = app(\App\Services\Marketplace\MakerCommunity::class);
    $community->friendship($actor, 'person:'.$actor->id, $other->id, 'block');
    $notices = DB::table('marketplace_customer_notifications')->count();

    $this->get($this->account)->assertOk()->assertSeeText('Original note')->assertDontSee('id="chat-reply"', false);
    $this->post($this->account, ($this->message)('New buyer note'))->assertSessionHasErrors('body');
    $this->post($this->account, ['action' => 'follow_to_chat'])->assertNotFound();
    ($this->asMember)($this->owner)->get($room)->assertSeeText('Original note')->assertDontSee('id="chat-reply"', false);
    $this->post($room, ($this->message)('New maker note'))->assertSessionHasErrors('body');
    $this->assertDatabaseCount('marketplace_maker_messages', 1);
    $this->assertDatabaseCount('marketplace_customer_notifications', $notices);

    $community->friendship($actor, 'person:'.$actor->id, $other->id, 'unblock');
    $this->post($room, ($this->message)('After unblock'))->assertRedirect($room);
    ($this->asMember)($this->buyer)->get($this->account)->assertSeeText('After unblock');
})->with([true, false]);
