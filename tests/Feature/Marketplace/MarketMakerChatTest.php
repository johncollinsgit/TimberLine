<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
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
    $this->host = 'https://marketsandmakers.test';
    $this->owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->shopper = Identity::create(['email' => 'shopper@example.test', 'active' => true]);
    $this->vendor = function ($slug, $status) {
        $maker = Maker::create(['name' => Str::headline($slug), 'slug' => $slug, 'city' => 'Greenville', 'story' => 'Handmade', 'status' => $status]);
        Operation::create(['kind' => TravelersRest::ENTRY, 'uuid' => Str::uuid(), 'status' => 'listed', 'subject_id' => $maker->id,
            'payload' => ['i' => $maker->id, 'cat' => 'Handmade', 'sub' => 'Prints', 'photo' => '', 'detail' => 'Hand printed', 'dates' => [], 'url' => '']]);

        return $maker;
    };
    $this->shop = ($this->vendor)('firefly-prints', 'approved');
    $this->membership = $this->shop->memberships()->create(['identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->thread = $this->host.'/account/makers/'.$this->shop->id.'/messages';
    $this->asViewer = fn ($user) => $this->withSession(['marketplace_identity' => $user->id]);
});

it('offers market chat only on approved shops with an active owner and respects closed conversations', function () {
    $unclaimed = ($this->vendor)('unclaimed-pottery', 'unclaimed');
    $pending = ($this->vendor)('pending-paper', 'pending');
    $pending->memberships()->create(['identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $empty = ($this->vendor)('no-owner', 'approved');

    $guest = $this->get($this->host.'/Tr')->assertOk()
        ->assertSee('Sign in to message')->assertSee('maker=firefly-prints')->assertDontSee('data-market-mail')
        ->assertDontSee('market-chat-'.$unclaimed->id)->assertDontSee('market-chat-'.$pending->id)->assertDontSee('market-chat-'.$empty->id)
        ->assertDontSee($this->owner->email);
    expect($guest->headers->get('Cache-Control'))->toContain('no-store', 'private');
    ($this->asViewer)($this->owner)->get($this->host.'/Tr')->assertDontSee('market-chat-'.$this->shop->id);
    ($this->asViewer)($this->shopper)->get($this->host.'/Tr')->assertOk()
        ->assertSee('Follow &amp; message', false)->assertSee('action="'.$this->thread.'"', false)
        ->assertDontSee('market-chat-'.$empty->id)->assertDontSee('market-chat-'.$pending->id);
    $this->assertDatabaseCount('marketplace_maker_follows', 0);
    $this->post($this->thread, ['action' => 'follow_to_chat'])->assertRedirect($this->thread);
    $this->get($this->host.'/Tr')->assertSee('Message maker')->assertSee('href="'.$this->thread.'"', false);
    $this->assertDatabaseCount('marketplace_maker_messages', 0);
    $this->assertDatabaseCount('marketplace_maker_conversations', 0);

    $this->membership->update(['active' => false]);
    $this->get($this->host.'/Tr')->assertDontSee('market-chat-'.$this->shop->id);
    $this->membership->update(['active' => true]);
    $this->owner->update(['active' => false]);
    $this->get($this->host.'/Tr')->assertDontSee('market-chat-'.$this->shop->id);
    $this->owner->update(['active' => true]);
    $chat = app(MakerConversations::class);
    $chat->invite($this->shopper, $this->shop->id);
    $chat->stop($this->shopper->id, $this->shop->id);
    $this->get($this->host.'/Tr')->assertDontSee('market-chat-'.$this->shop->id);
});

it('shows private unread counts and inbox actions on the market without consuming or exposing replies', function () {
    app(MakerFollows::class)->follow($this->shopper, $this->shop);
    $chat = app(MakerConversations::class);
    $chat->invite($this->shopper, $this->shop->id);
    $chat->send($this->shopper->id, $this->shop->id, true, ['body' => 'Private reply', 'request_id' => Str::uuid()->toString()]);
    ($this->asViewer)($this->shopper)->get($this->host.'/Tr')->assertOk()
        ->assertSee('data-market-mail')->assertSee('Inbox and notifications, 1 unread')->assertSee('Inbox, 1 unread')
        ->assertSee('/account/messages?new=1')->assertSee('/account/notifications')->assertSee('Open chat')
        ->assertDontSee('Private reply')->assertDontSee($this->owner->email);
    $this->getJson($this->host.'/account/notifications/counts')->assertJson(['total' => 1, 'chats' => 1]);
    $this->get($this->thread)->assertOk()->assertSee('Private reply');
    $this->get($this->host.'/Tr')->assertDontSee('Inbox, 1 unread')->assertDontSee('Notifications, 1 unread');
});
