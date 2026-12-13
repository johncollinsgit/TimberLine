<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-04-01 11:00:00 UTC'));
    $this->owner = Identity::create(['email' => 'print@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'June & Clay', 'slug' => 'june-clay', 'city' => 'Easley', 'story' => 'Stoneware', 'status' => 'approved']);
    $this->membership = Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $this->shop->id, 'role' => 'owner', 'active' => true]);
    $this->market = Market::create(['slug' => 'spring-market', 'name' => 'Spring Market', 'kind' => 'market', 'status' => 'published',
        'address' => 'Town Square, Easley', 'created_by' => User::factory()->create()->id, 'timezone' => 'America/New_York',
        'starts_at' => '2027-04-03 13:00:00', 'ends_at' => '2027-04-03 18:00:00']);
    $this->market->makers()->attach($this->shop, ['status' => 'approved', 'booth' => 'B12', 'notes' => 'Private setup notes']);
    $this->path = "https://marketsandmakers.test/maker/{$this->shop->id}/upcoming-markets/{$this->market->id}/booth-kit";
    $this->sessionId = ['marketplace_identity' => $this->owner->id];
    DB::table('maker_plus_trials')->insert(['maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDays(30)]);
});

test('the sign leads to a public profile and the story uses confirmed public details in local time', function () {
    $page = $this->withSession($this->sessionId)->get($this->path.'?booth=bad&shopUrl=other');
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $page->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertViewHas('shopUrl', 'https://marketsandmakers.test/makers/june-clay')
        ->assertSee('data:image/svg+xml;base64,')->assertSee('width="1080" height="1920"', false)
        ->assertSee('June & Clay')->assertSee('Sat, Apr 3, 2027')->assertSee('9:00 am – 2:00 pm EDT')
        ->assertSee('Spring Market')->assertSee('Town Square, Easley')->assertSee('Booth B12')
        ->assertDontSee('Booth bad')->assertDontSee('Private setup notes');
    $this->assertDatabaseCount('marketplace_alert_subscriptions', 0);
    $this->assertDatabaseCount('maker_plus_appearances', 0);
    Http::assertNothingSent();
});

test('the booth kit follows multi-day dates and omits an absent booth', function () {
    $this->market->update(['ends_at' => '2027-04-04 18:00:00']);
    $this->market->makers()->updateExistingPivot($this->shop->id, ['booth' => null]);
    $this->withSession($this->sessionId)->get($this->path)->assertOk()
        ->assertSee('Sat, Apr 3, 2027 – Sun, Apr 4, 2027')->assertSee('Starts at 9:00 am EDT')
        ->assertViewHas('booth', '')->assertDontSee('Booth B12');
});

test('a booth kit requires active ownership of this approved shop', function () {
    $this->get($this->path)->assertForbidden();
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($this->path)->assertNotFound();
    $this->membership->update(['active' => false]);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
    $this->membership->update(['active' => true]);
    $this->shop->update(['status' => 'suspended']);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
    $this->shop->update(['status' => 'approved']);
    $this->owner->update(['active' => false]);
    $this->withSession($this->sessionId)->get($this->path)->assertForbidden();
});

test('a trial must have started and must still be active', function () {
    DB::table('maker_plus_trials')->update(['started_at' => now()->addHour()]);
    $this->withSession($this->sessionId)->get($this->path)->assertForbidden();
    DB::table('maker_plus_trials')->update(['started_at' => now()->subDays(30), 'ends_at' => now()]);
    $this->withSession($this->sessionId)->get($this->path)->assertForbidden();
    DB::table('maker_plus_trials')->where('maker_id', $this->shop->id)->delete();
    $this->withSession($this->sessionId)->get($this->path)->assertForbidden();
});

test('withdrawn, cancelled, replaced and ended appearances cannot be exported', function () {
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
    $this->market->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->market->update(['status' => 'cancelled']);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
    $replacement = $this->market->replicate();
    $replacement->fill(['slug' => 'other-day', 'status' => 'published'])->save();
    $this->market->update(['status' => 'published', 'superseded_by_market_id' => $replacement->id]);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
    $this->market->update(['superseded_by_market_id' => null, 'starts_at' => now()->subHours(3), 'ends_at' => now()]);
    $this->withSession($this->sessionId)->get($this->path)->assertNotFound();
});
