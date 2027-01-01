<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\ActivityEmails;
use App\Services\Marketplace\ConversationAlerts;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MarketplaceEventAlerts;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

it('keeps the activity email limit separate from profile edits on a shared network', function () {
    ($this->asViewer)($this->owner);
    $choice = $this->host.'/account/notifications/activity-email';
    $this->post($this->host.'/account/profile', ['name' => 'Studio Owner'])->assertValid()->assertRedirect();
    foreach (range(1, 12) as $attempt) {
        $this->post($choice, ['enabled' => 0])->assertRedirect($this->host.'/account/notifications/preferences');
    }
    $this->post($choice, ['enabled' => 0])->assertTooManyRequests();
});

it('sends one branded activity email only for opted-in unread notices without disclosing private content', function () {
    Http::preventStrayRequests();
    Http::fake(['api.sendgrid.com/*' => Http::response([], 202)]);
    config(['marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => 'fixture',
        'marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $prefs = $this->host.'/account/notifications/preferences';
    $choice = $this->host.'/account/notifications/activity-email';
    $run = fn () => app(ActivityEmails::class)->run(app(MarketplaceEventAlerts::class));
    $notices = app(MarketplaceNotifications::class);
    $this->post($choice, ['enabled' => 1])->assertForbidden();
    $notices->makerPageApproved($this->shop);
    $run();
    Http::assertNothingSent();
    $this->travel(2)->seconds();
    ($this->asViewer)($this->owner)->get($prefs)->assertOk()->assertSee('Activity emails');
    $this->post($choice, ['enabled' => 1])->assertRedirect($prefs);
    $run();
    Http::assertNothingSent();
    $this->travel(2)->seconds();
    app(MakerFollows::class)->follow($this->shopper, $this->shop);
    $chat = app(MakerConversations::class);
    foreach (['Private question', 'Second question'] as $body) {
        $chat->send($this->shopper->id, $this->shop->id, false, ['body' => $body, 'request_id' => Str::uuid()->toString()]);
    }
    $thread = DB::table('marketplace_maker_conversations')->sole();
    $mute = fn ($mute) => app(ConversationAlerts::class)->setMuted($this->owner, true, $this->shop->id, $thread->id, $mute);
    $mute(true);
    $run();
    Http::assertNothingSent();
    $mute(false);
    $run();
    $run();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['from']['name'] === 'Markets & Makers'
        && $request['personalizations'][0]['to'][0]['email'] === $this->owner->email
        && str_contains($request['content'][1]['value'], 'wordmark-mail.png')
        && str_contains($request['content'][1]['value'], $prefs)
        && str_contains($request['content'][0]['value'], 'new private message')
        && ! str_contains($request->body(), 'Private question') && ! str_contains($request->body(), 'Second question')
        && ! str_contains($request->body(), $this->shopper->email));
    $this->travel(2)->seconds();
    $chat->send($this->shopper->id, $this->shop->id, false, ['body' => 'One more', 'request_id' => Str::uuid()->toString()]);
    $this->owner->update(['email' => 'new@example.test']);
    $run();
    $this->post($choice, ['enabled' => 0])->assertRedirect($prefs);
    $this->owner->update(['email' => 'owner@example.test']);
    $run();
    Http::assertSentCount(1);
});
