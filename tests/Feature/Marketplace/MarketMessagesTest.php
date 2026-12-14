<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations/hq';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->owner->id], 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->shop = Maker::create(['name' => 'Meadow Ceramics', 'slug' => 'meadow', 'city' => 'Seneca', 'status' => 'approved', 'story' => 'Clay cups']);

    $this->event = Market::create(['name' => 'Travelers Rest Test', 'slug' => 'tr-test', 'status' => 'published', 'address' => 'Square',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'created_by' => $this->owner->id]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true, 'name' => 'Robin']);
    $this->vendor = Identity::create(['email' => 'vendor@example.test', 'active' => true]);
    $this->grant = MarketOrganizer::create(['market_id' => $this->event->id, 'requested_name' => $this->event->name, 'status' => 'approved', 'identity_id' => $this->host->id]);
    Membership::create(['identity_id' => $this->vendor->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $this->seat = \App\Models\Marketplace\VendorAccount::create(['market_id' => $this->event->id, 'name' => $this->shop->name, 'maker_id' => $this->shop->id, 'status' => 'confirmed']);
    $this->room = $this->site.'/organizer/markets/'.$this->event->id.'/messages';
    $this->postBody = ['action' => 'send', 'body' => 'Doors open at nine', 'nonce' => (string) \Illuminate\Support\Str::uuid()];
});

it('isolates threads, authorizes every download, deduplicates sends and revokes access', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $room = $this->room;
    $vendor = $room.'?channel=vendors';
    $this->get($room)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($room)->assertOk()->assertSee('Team');
    $this->post($room, $this->postBody)->assertRedirect()->assertSessionHasNoErrors();
    $team = Operation::where('kind', 'mm_room_team')->sole();
    $this->post($vendor, ['reply' => $team->id] + $this->postBody)->assertNotFound();
    $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('map.pdf', "%PDF-1.4\nFootball field");
    $this->post($vendor, ['attachment' => $file] + $this->postBody)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($vendor, $this->postBody)->assertRedirect();
    $msg = Operation::where('kind', 'mm_room_vendors')->sole();
    expect($msg->getRawOriginal('payload'))->not->toContain('Doors open');
    $link = $room.'/'.$msg->id.'/file?channel=vendors';
    $this->post($vendor, ['entry' => $msg->id, 'action' => 'pin'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->vendor->id])->get($room.'?channel=team')->assertForbidden();
    $this->get($vendor)->assertOk()->assertSee('Doors open')->assertSee('Pinned')->assertSee('Mark as read');
    $this->get($link)->assertOk()->assertSee('Football field');
    $this->get($room.'/'.$msg->id.'/file?channel=shop_'.$this->seat->id)->assertNotFound();
    $this->post($vendor, ['entry' => $msg->id, 'action' => 'pin'])->assertForbidden();
    $this->post($vendor, ['entry' => $msg->id, 'action' => 'react', 'reaction' => 'Done'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($vendor, ['entry' => $msg->id, 'action' => 'read'])->assertRedirect();
    $this->get($vendor)->assertOk()->assertSee('Done 1')->assertDontSee('Mark as read');
    $this->post($vendor, ['action' => 'report', 'entry' => $msg->id])->assertRedirect();
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'market.message_reported', 'identity_id' => $this->vendor->id]);
    $review = dirname($this->hq).'/market-messages/'.$msg->id.'/review';
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('Reported event messages')->assertSee('Doors open');
    $this->post($review, ['decision' => 'hide'])->assertRedirect();
    $this->post($review, ['decision' => 'keep'])->assertConflict();
    $this->get($link)->assertNotFound();
    $this->get($vendor)->assertOk()->assertDontSee('Doors open');
    $this->seat->update(['status' => 'cancelled']);
    $this->get($vendor)->assertForbidden();
    $this->get($link)->assertForbidden();
    $this->post($vendor, $this->postBody)->assertForbidden();
    $this->grant->update(['status' => 'revoked']);
    $this->withSession(['marketplace_identity' => $this->host->id])->get($room)->assertForbidden();
});

it('separates private shop messages, replies and search from all vendors', function () {
    $url = $this->room.'?channel=shop_'.$this->seat->id;
    $this->withSession(['marketplace_identity' => $this->vendor->id])->post($url, $this->postBody)->assertRedirect();
    $id = Operation::where('kind', 'mm_room_shop_'.$this->seat->id)->sole()->id;
    $this->get($this->room.'?channel=vendors')->assertOk()->assertDontSee('Doors open');
    $this->get($url.'&q=elephant')->assertDontSee('Doors open');
    $this->withSession(['marketplace_identity' => $this->host->id])->get($url.'&reply='.$id)->assertOk()->assertSee('Cancel reply');
    $this->post($url, ['reply' => $id, 'body' => 'Bring a table'] + $this->postBody)->assertRedirect();
    $this->get($url)->assertOk()->assertSee('Bring a table');
    $this->withSession(['marketplace_identity' => Identity::create(['email' => 'intruder@example.test', 'active' => true])->id])->get($url)->assertForbidden();
});
