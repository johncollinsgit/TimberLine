<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\TravelersRest;
use App\Services\Marketplace\VideoStudioOptions;
use App\Services\Marketplace\WatchMarkets;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 17));
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->base = 'https://marketsandmakers.test/Tr';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations/tr-';
    $this->member = Identity::create(['email' => 'artist@example.test', 'active' => true]);
    $this->maker = Maker::create(['slug' => 'modern-forestry-nmeiji', 'name' => 'Modern Forestry', 'status' => 'approved', 'story' => 'Test', 'city' => 'Test']);
    $this->maker->memberships()->create(['identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
});
it('imports the roster and sales-backed shows once and keeps owner approval separate from selling', function () {
    $this->actingAs(User::factory()->create())->post($this->ops.'import', ['confirmed' => 1])->assertForbidden();
    $this->actingAs($this->staff);
    foreach ([1, 2] as $pass) {
        $this->post($this->ops.'import', ['confirmed' => 1])->assertRedirect()->assertSessionHasNoErrors();
    }
    expect(Maker::count())->toBe(136)->and(Market::count())->toBe(100)->and(app(TravelersRest::class)->entries()->count())->toBe(136)
        ->and(Market::whereHas('makers')->count())->toBe(97)->and($this->maker->memberships()->count())->toBe(1);
    $this->get($this->base)->assertOk()->assertSee('Meet the makers')->assertDontSee('artist@example.test');
    $id = Maker::where('status', 'unclaimed')->firstOrFail()->id;
    $ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->get($ops.'?tab=makers')->assertOk()->assertViewHas('makers', fn ($makers) => $makers->modelKeys() === [$this->maker->id]);
    $this->post($ops.'/makers/'.$id, ['status' => 'approved'])->assertUnprocessable();
    $url = $this->base.'/claim/'.$id;
    $this->get($url)->assertOk();
    $this->post($url)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->get($this->base.'/claim/'.$this->maker->id)->assertNotFound();
    $this->postJson($url, ['website' => 'javascript:test', 'evidence' => 'An example of verification'])->assertUnprocessable();
    foreach ([1, 2] as $pass) {
        $this->post($url, ['website' => 'https://maker.example.org', 'evidence' => 'An example of verification'])->assertSessionHasNoErrors();
    }
    $claim = Operation::where('kind', TravelersRest::CLAIM)->sole();
    expect(Maker::find($id)->memberships()->count())->toBe(0);
    $this->get($this->ops.'claims')->assertOk()->assertSee('An example of verification');
    $data = ['decision' => 'approved', 'claim' => $claim->id];
    $this->postJson($this->ops.'claims', $data)->assertUnprocessable();
    $this->post($this->ops.'claims', $data + ['verified' => '1'])->assertSessionHasNoErrors();
    $this->post($this->ops.'claims', $data + ['verified' => '1'])->assertConflict();
    expect(Maker::find($id)->memberships()->sole()->identity_id)->toEqual($this->member->id)
        ->and(Maker::find($id)->status)->toBe('pending')->and(app(TravelersRest::class)->roster()->firstWhere('id', $id)['url'])->toBe('https://maker.example.org');
});
it('scopes vendor access to individually approved dates and published films to explicit tags', function () {
    $this->actingAs($this->staff)->post($this->ops.'import', ['confirmed' => 1])->assertSessionHasNoErrors();
    $dates = app(TravelersRest::class)->dates()->where('starts_at', '>', now())->get();
    $m = $dates->first();
    $this->get($this->base.'/admin')->assertOk()->assertSee('Claim this market date');
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->get($this->base.'/admin?date='.$m->id)->assertForbidden();
    MarketOrganizer::create(['identity_id' => $this->member->id, 'market_id' => $m->id, 'status' => 'approved', 'requested_name' => $m->name, 'context' => 'Test']);
    $this->get($this->base.'/admin?date='.$dates->last()->id)->assertForbidden();
    $this->get($this->base.'/admin')->assertOk()->assertSee('Add a vendor');
    $this->post('https://marketsandmakers.test/organizer/markets/'.$m->id.'/vendors', ['revision' => 0, 'name' => 'Example Guest', 'contact_email' => 'guest@example.test'])->assertSessionHasNoErrors();
    $this->get($this->base.'/admin')->assertOk()->assertSee('Example Guest');
    expect(VendorAccount::count())->toBe(1);
    $options = app(VideoStudioOptions::class)->read(request()->merge(['market_id' => $m->id]), $this->maker, false);
    $fields = ['maker_id' => $this->maker->id, 'format' => 'short', 'status' => 'approved', 'source_path' => 'test.mp4', 'source_type' => 'video/mp4', 'render_path' => 'render.mp4', 'publish_at' => now()->subHour()];
    $film = MakerVideo::create($fields + ['title' => 'Test vendor reel', 'description' => '/markets/'.$m->slug, 'studio_options' => $options]);
    MakerVideo::create($fields + ['title' => 'Unrelated clip']);
    MakerVideo::create($fields + ['title' => 'Unlisted clip', 'studio_options' => array_replace($options, ['visibility' => 'unlisted'])]);
    expect(WatchMarkets::forVideos(collect([$film]))->first())->toHaveCount(1);
    expect(WatchMarkets::forVideos(collect([$film]))->first()->first()['label'])->toBe($m->name);
    $this->get($this->base.'/media')->assertOk()->assertSee('Test vendor reel')->assertDontSee('Unrelated clip')->assertDontSee('Unlisted clip');
    $this->get($this->base.'/media?market='.$dates->last()->id)->assertOk()->assertDontSee('Test vendor reel');
    $this->get($this->base.'/media?q=other')->assertOk()->assertDontSee('Test vendor reel');
    $m->update(['status' => 'draft']);
    $this->get($this->base.'/media?market='.$m->id)->assertNotFound();
    expect(fn () => app(VideoStudioOptions::class)->read(request()->merge(['market_id' => $m->id]), $this->maker, false))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('follows a market privately across dates without changing attendance, other accounts or alert preferences', function () {
    $venue = TravelersRest::VENUE;
    $url = 'https://marketsandmakers.test/markets/venues/'.$venue;
    $follow = $url.'/follow';
    $follows = app(\App\Services\Marketplace\MarketFollows::class);
    $this->get($url)->assertOk()->assertSee('Follow market');
    $this->get($this->base)->assertOk()->assertSee('Sign in to follow')->assertSee('Pause photos');
    $this->post($follow, ['following' => 1])->assertRedirect('https://marketsandmakers.test/account?role=customer')
        ->assertSessionHas('mm_follow_venue.slug', $venue);
    $this->assertDatabaseCount('marketplace_operations', 0);
    $other = Identity::create(['email' => 'second@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->postJson($follow, ['following' => 'yes'])->assertUnprocessable();
    $this->post('https://marketsandmakers.test/markets/venues/unknown/follow', ['following' => 1])->assertNotFound();
    foreach ([1, 2] as $attempt) {
        $this->post($follow, ['following' => 1, 'identity_id' => $other->id])->assertRedirect($this->base);
    }
    expect($follows->venues($this->member))->toBe([$venue])->and($follows->venues($other))->toBe([]);
    $this->get($url)->assertOk()->assertSee('✓ Following market');
    $response = $this->get($this->base)->assertSee('✓ Following market');
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->withSession(['marketplace_identity' => $other->id])->get($this->base)->assertDontSee('✓ Following market');
    $this->post($follow, ['following' => 0])->assertRedirect();
    expect($follows->following($this->member, $venue))->toBeTrue();
    $this->withSession(['marketplace_identity' => $this->member->id])->post($follow, ['following' => 0])->assertRedirect();
    expect($follows->venues($this->member))->toBe([]);
    $this->assertDatabaseCount('marketplace_market_rsvps', 0);
    $this->assertDatabaseCount('marketplace_saved_events', 0);
});

it('shows only upcoming published TR dates and shares private attendance with My Markets', function () {
    $this->actingAs($this->staff)->post($this->ops.'import', ['confirmed' => 1])->assertSessionHasNoErrors();
    $events = app(TravelersRest::class)->dates()->where('ends_at', '>', now())->orderBy('starts_at')->get();
    expect($events)->toHaveCount(3);
    $first = $events->first();
    $this->get($this->base)->assertSee('Sign in to attend Winter Pop-Up on January 16, 2027')
        ->assertSee('2027-03-20T12:00:00-04:00')->assertSee('2027-01-16T15:00:00-05:00');
    $url = route('marketplace.public.market-life.going', $first->id);
    $this->post($url, ['going' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->from($this->base)->post($url, ['going' => 1])->assertRedirect($this->base);
    $this->get($this->base)->assertOk()->assertSee('✓ Attending')->assertSee('Follow market');
    expect(app(\App\Services\Marketplace\ShopperActivity::class)->plans($this->member)->modelKeys())->toBe([$first->id]);
    $this->post($url, ['going' => 0])->assertRedirect();
    $this->get($this->base)->assertDontSee('✓ Attending');
    $events[1]->update(['status' => 'draft']);
    $this->travelTo($first->ends_at->copy()->addMinute());
    $this->get($this->base)->assertDontSee('2027-01-16T')->assertDontSee('2027-02-20T')->assertSee('2027-03-20T');
    $this->post($url, ['going' => 1])->assertNotFound();
});
