<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\MemberSession;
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
    $this->post($url, ['entry' => 'join'])->assertRedirect(route('marketplace.public.join.path', ['path' => 'maker', 'claim_maker' => $id]))
        ->assertSessionMissing('mm_directory_return');
    $this->post($url, ['entry' => 'login'])->assertRedirect(route('marketplace.public.account', ['role' => 'maker', 'claim_maker' => $id]));
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->get($this->base.'/claim/'.$this->maker->id)->assertNotFound();
    $this->postJson($url, ['website' => 'javascript:test', 'evidence' => 'An example of verification'])->assertUnprocessable();
    foreach ([1, 2] as $pass) {
        $this->post($url, ['website' => 'https://maker.example.org', 'evidence' => 'An example of verification'])->assertSessionHasNoErrors();
    }
    $claim = Operation::where('kind', TravelersRest::CLAIM)->sole();
    $this->get($url)->assertOk()->assertSeeText('Your ownership request is awaiting admin review.')->assertDontSee('Request admin review');
    $other = Identity::create(['email' => 'other-owner@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($url)->assertOk()->assertSeeText('Request admin review')
        ->assertDontSee('Your ownership request is awaiting admin review.')->assertDontSee($this->member->email);
    $this->withSession(['marketplace_identity' => $this->member->id]);
    expect(Maker::find($id)->memberships()->count())->toBe(0);
    $this->get($this->ops.'claims')->assertOk()->assertSee('An example of verification');
    $data = ['decision' => 'approved', 'claim' => $claim->id];
    $this->postJson($this->ops.'claims', $data)->assertUnprocessable();
    $this->post($this->ops.'claims', $data + ['verified' => '1'])->assertSessionHasNoErrors();
    $this->post($this->ops.'claims', $data + ['verified' => '1'])->assertConflict();
    expect(Maker::find($id)->memberships()->sole()->identity_id)->toEqual($this->member->id)
        ->and(Maker::find($id)->status)->toBe('pending')->and(app(TravelersRest::class)->roster()->firstWhere('id', $id)['url'])->toBe('https://maker.example.org');
});
it('returns a maker to the invited listing after expired email, a new browser and a password sign-in without claiming it', function () {
    Mail::fake();
    app(\App\Services\Marketplace\TravelersRestRoster::class)->save(['action' => 'add', 'name' => 'Oak Paper', 'cat' => 'Handmade'], null, $this->staff->id);
    $shop = Maker::where('name', 'Oak Paper')->sole();
    $claim = $this->base.'/claim/'.$shop->id;
    $site = dirname($this->base);
    $join = $site.'/join/maker';
    $fields = ['claim_maker' => $shop->id, 'email' => 'invited-owner@example.test'];
    $start = $this->post($claim, ['entry' => 'join'])->assertRedirect()->headers->get('Location');
    $this->get($start)->assertOk()->assertSeeText('Claim your maker page')->assertSee('name="claim_maker" value="'.$shop->id.'"', false)
        ->assertDontSee('name="maker_guide"', false);
    $this->post($join, $fields)->assertSessionHasNoErrors()->assertRedirect($site.'/account?role=maker&claim_maker='.$shop->id);
    $expired = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
    $this->flushSession();
    $this->travel(16)->minutes();
    $this->get($expired)->assertNotFound()->assertSee('claim_maker='.$shop->id)->assertSessionMissing('marketplace_identity');
    $this->post($join, $fields)->assertSessionHasNoErrors();
    $verify = Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
    $this->flushSession();
    $this->get($verify)->assertOk()->assertSee('name="claim_maker" value="'.$shop->id.'"', false)->assertSessionMissing('marketplace_identity');
    $this->post($verify)->assertRedirect($site.'/account/set-password');
    $password = 'fixture-owner-6384';
    $this->post($site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])->assertRedirect($claim);
    $this->get($claim)->assertOk()->assertSeeText('Request admin review');
    $this->flushSession();
    $this->post($verify)->assertNotFound()->assertSessionMissing('marketplace_identity');
    $this->post($site.'/account/password', [...$fields, 'password' => $password, 'role' => 'maker'])->assertRedirect($claim);
    $this->get($start)->assertRedirect($claim);
    expect($shop->memberships()->exists())->toBeFalse()->and(Operation::where('kind', TravelersRest::CLAIM)->exists())->toBeFalse();
    $shop->update(['status' => 'pending']);
    $this->get($claim)->assertNotFound()->assertDontSee('Request admin review');
    $this->post($claim, ['evidence' => 'A stale claim cannot be submitted.'])->assertNotFound();
    expect(Operation::where('kind', TravelersRest::CLAIM)->exists())->toBeFalse();
});

it('keeps the invited maker through link retries and separates listing views from requests', function () {
    Mail::fake();
    app(\App\Services\Marketplace\TravelersRestRoster::class)->save(['action' => 'add', 'name' => 'Oak Paper', 'cat' => 'Handmade'], null, $this->staff->id);
    $shop = Maker::where('name', 'Oak Paper')->sole();
    $claim = $this->base.'/claim/'.$shop->id;
    $signup = dirname($this->base).'/join/maker';
    $fields = ['claim_maker' => $shop->id, 'role' => 'maker', 'email' => 'owner@example.test'];
    foreach (range(1, 3) as $i) {
        $this->post($signup, $fields)->assertRedirect();
    }
    $this->post($signup, $fields)->assertTooManyRequests()->assertSee('claim_maker='.$shop->id);
    Mail::assertSentCount(3);
    foreach (range(1, 12) as $i) {
        $this->flushSession();
        $this->get($claim)->assertOk();
        $this->post($claim, ['entry' => 'join'])->assertRedirect($signup.'?claim_maker='.$shop->id);
    }
    expect($shop->memberships()->exists())->toBeFalse()->and(Operation::where('kind', TravelersRest::CLAIM)->exists())->toBeFalse();
});

it('ignores listing destinations outside maker sign-in and rejects malformed identifiers', function () {
    expect(MemberSession::makerClaimIntent(['role' => 'market', 'claim_maker' => 7]))->toBe([])
        ->and(MemberSession::makerClaimIntent(['role' => 'customer', 'claim_maker' => 7]))->toBe([]);
    foreach (['https://example.test', '7/other', -1, 0, [7], null] as $id) {
        expect(MemberSession::makerClaimIntent(['role' => 'maker', 'claim_maker' => $id]))->toBe([]);
    }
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
    $this->get($url)->assertOk()->assertSee('See updates');
    $response = $this->get($this->base)->assertSee('See updates');
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->withSession(['marketplace_identity' => $other->id])->get($this->base)->assertDontSee('See updates');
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

it('reviews one immutable market request for all posted dates and notifies makers once', function () {
    $this->actingAs($this->staff)->post($this->ops.'import', ['confirmed' => 1])->assertSessionHasNoErrors();
    $dates = app(TravelersRest::class)->dates()->orderBy('starts_at')->get();
    $future = $dates->filter(fn ($m) => $m->ends_at->isFuture())->values();
    $host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $guest = Identity::create(['email' => 'notify@example.test', 'active' => true]);
    $signup = $this->base.'/connect/0';
    $this->get($signup)->assertOk()->assertSee('Sign up for notifications');
    $this->post($signup, ['action' => 'notify'])->assertForbidden();
    $this->post($signup, ['action' => 'join'])->assertRedirect(route('marketplace.public.join.path', 'shopper'))->assertSessionHas('mm_directory_return');
    $this->withSession(['marketplace_identity' => $guest->id])->post($signup, ['action' => 'notify'])->assertSessionHasNoErrors();
    $this->get($signup)->assertOk()->assertSee('Turn off notification');
    $directory = $this->get($this->base)->assertOk()->assertSee('Claim this market');
    if (getenv('MM_DIRECTORY_DEMO')) {
        file_put_contents(storage_path('framework/testing/marketplace-console/tr-public.html'), $this->withSession(['marketplace_identity' => null])->get($this->base)->assertOk()->getContent());
    }
    $this->withSession(['marketplace_identity' => $host->id]);
    $setup = route('marketplace.public.organizer.setup');
    $page = $this->get($setup.'?claim_market='.$future->last()->id)->assertOk()->assertSee($dates->count().' posted dates');
    expect($page->viewData('markets')->filter(fn ($m) => $m->source?->venue_slug === TravelersRest::VENUE))->toHaveCount(1);
    foreach ($future as $event) {
        $this->post($setup, ['market_id' => $event->id, 'context' => 'Independent market role evidence', 'dates' => [1234]])->assertSessionHasNoErrors();
    }
    $request = MarketOrganizer::sole();
    $op = Operation::where('kind', \App\Services\Marketplace\MarketClaimSeries::KIND)->sole();
    $ops = 'https://app.theeverbranch.test/marketplace/operations';
    $path = $ops.'/market-organizers/'.$request->id;
    $this->get($ops.'?tab=markets')->assertOk()->assertSee('Review all '.$dates->count().' dates')->assertSee($op->uuid);
    $this->post($path, ['decision' => 'approve'])->assertConflict();
    $this->post($path, ['decision' => 'approve', 'series' => (string) Str::uuid()])->assertConflict();
    $notices = fn ($kind) => DB::table('marketplace_customer_notifications')->where('kind', $kind);
    expect($notices('organizer_joined')->count())->toBe(0);
    $body = ['decision' => 'approve', 'series' => $op->uuid];
    $this->actingAs(User::factory()->create())->post($path, $body)->assertForbidden();
    $this->actingAs($this->staff)->post($path, $body)->assertRedirect();
    expect(MarketOrganizer::where('status', 'approved')->orderBy('market_id')->pluck('market_id')->all())->toBe($dates->pluck('id')->sort()->values()->all())
        ->and($notices('organizer_joined')->sole()->identity_id)->toBe($this->member->id)
        ->and($notices('tr_organizer')->sole()->identity_id)->toBe($guest->id);
    $this->post($path, $body)->assertConflict();
    $this->get($this->base)->assertOk()->assertDontSee('Claim this market');
    $this->get($setup)->assertOk()->assertViewHas('claims', fn ($items) => $items->total() === 1);
    $this->get(route('marketplace.public.organizer.dashboard', ['date' => $future->last()->id]))->assertOk();
    $this->get(route('marketplace.public.organizer.dashboard', ['date' => $dates->first()->id, 'when' => 'past']))->assertOk();
    expect(app(\App\Services\Marketplace\TravelersRestManagers::class)->allowed($host))->toBeFalse();
    $this->post($path, ['decision' => 'revoke', 'series' => $op->uuid])->assertRedirect();
    expect(MarketOrganizer::where('status', 'approved')->count())->toBe(0);
    $this->post($setup, ['market_id' => $future->first()->id, 'context' => 'Review again'])->assertSessionHasNoErrors();
    $next = Operation::where('kind', \App\Services\Marketplace\MarketClaimSeries::KIND)->where('status', 'requested')->sole();
    $this->post($path, $body)->assertConflict();
    $this->post($path, ['decision' => 'approve', 'series' => $next->uuid])->assertRedirect();
    expect($notices('organizer_joined')->count())->toBe(1);
});

it('prevents stale series approvals and does not grant other markets at the same address', function () {
    $this->actingAs($this->staff)->post($this->ops.'import', ['confirmed' => 1])->assertSessionHasNoErrors();
    $dates = app(TravelersRest::class)->dates()->where('ends_at', '>', now())->orderBy('starts_at')->get();
    $this->withSession(['marketplace_identity' => $this->member->id])->post(route('marketplace.public.organizer.claim'),
        ['market_id' => $dates->first()->id, 'context' => 'Market coordinator'])->assertSessionHasNoErrors();
    $op = Operation::where('kind', \App\Services\Marketplace\MarketClaimSeries::KIND)->sole();
    $dates->last()->source->update(['venue_slug' => 'bridgeway-station']);
    $this->post('https://app.theeverbranch.test/marketplace/operations/market-organizers/'.$op->subject_id,
        ['decision' => 'approve', 'series' => $op->uuid])->assertConflict();
    expect(MarketOrganizer::sole()->status)->toBe('requested');
});

it('keeps one-time invitations private and publishes notifications only on seller approval', function () {
    config(['mail.default' => 'array', 'mail.mailers.array' => ['transport' => 'array']]);
    Mail::purge('array');
    $transport = Mail::mailer('array')->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class);
    $roster = app(\App\Services\Marketplace\TravelersRestRoster::class);
    $roster->save(['action' => 'add', 'name' => 'River Clay', 'cat' => 'Handmade'], null, $this->staff->id);
    $shop = Maker::where('name', 'River Clay')->sole();
    $url = $this->base.'/connect/'.$shop->id;
    $this->get($url)->assertOk()->assertSee('Copy link');
    $this->post($url, ['action' => 'invite', 'confirm' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->get($url)->assertOk()->assertDontSee('Send invitation');
    $this->post($url, ['action' => 'invite', 'confirm' => 1])->assertSessionHasErrors('invite');
    $contact = 'business@example.test';
    $roster->save(['action' => 'edit', 'maker_id' => $shop->id, 'invitation_email' => $contact], null, $this->staff->id);
    expect($shop->fresh()->getRawOriginal('private_details'))->not->toContain($contact)
        ->and(json_encode(app(TravelersRest::class)->roster()))->not->toContain($contact);
    $this->app['session']->forget('errors');
    $prompt = $this->get($url)->assertOk()->assertSee('Send invitation')->assertSee('blue-ridge-email.jpg')->assertDontSee($contact);
    if (getenv('MM_DIRECTORY_DEMO')) {
        file_put_contents(storage_path('framework/testing/marketplace-console/tr-invite.html'), $prompt->getContent());
    }
    $this->postJson($url, ['action' => 'invite', 'confirm' => 1, 'email' => 'other@example.test'])->assertUnprocessable();
    $this->postJson($url, ['action' => 'invite'])->assertUnprocessable();
    expect($transport->messages())->toBeEmpty();
    $this->post($url, ['action' => 'invite', 'confirm' => 1])->assertSessionHasNoErrors();
    $this->post($url, ['action' => 'invite', 'confirm' => 1])->assertSessionHasErrors('invite');
    $email = $transport->messages()->sole()->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe($contact)
        ->and($email->getHtmlBody())->toContain('River Clay', 'Review your profile', $this->base.'/claim/'.$shop->id)
        ->not->toContain($contact, $this->member->email, 'token=', '&rarr;', '→')
        ->and(collect($email->getAttachments())->map(fn ($part) => $part->getFilename())->all())->toEqualCanonicalizing(['wordmark-email.png', 'blue-ridge-email.jpg'])
        ->and($email->getTextBody())->toContain('River Clay', $this->base.'/claim/'.$shop->id);
    if (getenv('MM_DIRECTORY_DEMO')) {
        $dir = storage_path('framework/testing/marketplace-console/');
        $preview = $email->getHtmlBody();
        foreach ($email->getAttachments() as $part) {
            $preview = str_replace('cid:'.$part->getContentId(), '/images/marketplace/welcome/'.$part->getFilename(), $preview);
        }
        file_put_contents($dir.'invite-preview.html', $preview);
        file_put_contents($dir.'directory-notify.html', $this->get($url)->assertOk()->getContent());
    }
    $this->post($url, ['action' => 'notify'])->assertSessionHasNoErrors();
    $this->post($url, ['action' => 'notify'])->assertSessionHasNoErrors();
    $other = Identity::create(['email' => 'opted-out@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($url, ['action' => 'notify'])->assertSessionHasNoErrors();
    $this->post($url, ['action' => 'stop'])->assertSessionHasNoErrors();
    $shop->memberships()->create(['role' => 'owner', 'active' => true, 'identity_id' => $other->id]);
    $shop->update(['status' => 'pending']);
    $notices = fn () => DB::table('marketplace_customer_notifications')->where('kind', 'maker_joined');
    expect($notices()->count())->toBe(0);
    $ops = 'https://app.theeverbranch.test/marketplace/operations/makers/'.$shop->id;
    foreach ([1, 2] as $i) {
        $this->actingAs($this->staff)->post($ops, ['status' => 'approved'])->assertRedirect();
    }
    expect($notices()->sole()->identity_id)->toBe($this->member->id);
    $this->get($url)->assertOk()->assertSee('Visit shop')->assertDontSee('Send invitation');
    $this->post($url, ['action' => 'notify'])->assertConflict();
});
