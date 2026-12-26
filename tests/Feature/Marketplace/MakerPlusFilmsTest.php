<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MakerPlus;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->marketHost = 'https://marketsandmakers.test';
    $this->films = $this->marketHost.'/maker-plus/films';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations';
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.operator_user_ids' => [$this->staff->id], 'marketplace_alerts.email_enabled' => false,
        'marketplace_alerts.sms_enabled' => false, 'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::fake();
    $this->profile = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Clay Shop', 'slug' => 'clay-shop', 'city' => 'Easley', 'story' => 'Pottery', 'status' => 'approved']);
    $this->member = Membership::create(['identity_id' => $this->profile->id, 'maker_id' => $this->shop->id, 'role' => 'owner', 'active' => true]);
    $this->event = Market::create(['name' => 'Spring Fest', 'slug' => 'spring-fest', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $this->staff->id]);
    $this->claim = MarketOrganizer::create(['market_id' => $this->event->id, 'identity_id' => $this->profile->id,
        'requested_name' => $this->event->name, 'status' => 'requested']);
    $this->sessionId = ['marketplace_identity' => $this->profile->id];
    $this->dashboard = $this->marketHost.'/maker/'.$this->shop->id.'?tab=more';
    $this->invite = $this->marketHost.'/maker/'.$this->shop->id.'/plus-invitation';
    $this->workspace = $this->marketHost.'/maker/'.$this->shop->id.'/upcoming-markets';
    $this->media = Storage::fake('marketplace_video');
    $manifest = [];
    foreach (range(91, 110) as $id) {
        $manifest[] = ['id' => $id, 'title' => 'Private lesson '.$id, 'caption' => 'How to plan a market', 'duration' => 15.35];
        $this->media->put("maker-plus/$id.mp4", '0123456789');
        $this->media->put("maker-plus/$id.jpg", 'poster');
        $this->media->put("maker-plus/$id.vtt", "WEBVTT\n\n");
    }
    $this->media->put('maker-plus/catalog.json', json_encode($manifest));
});

test('each dashboard offers one muted player and the correct Plus action for the current role', function () {
    $this->claim->update(['status' => 'approved', 'reviewed_by' => $this->staff->id]);
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
    }
    $this->withSession($this->sessionId);
    $organizerInvite = $this->marketHost.route('marketplace.public.plus.organizer-invite', [], false);
    foreach (['maker' => $this->dashboard, 'organizer' => $this->marketHost.'/organizer'] as $role => $url) {
        $page = $this->get($url)->assertOk()->assertSee('data-plus-feature')
            ->assertSee('Private lesson 91')->assertSee('Private lesson 110')
            ->assertSee('Discover Maker Plus')->assertSee('href="'.$this->films.'?start=', false)
            ->assertSee($role === 'maker' ? 'Try Maker Plus free' : 'Request an invite')->assertDontSee('catalog.json')->assertDontSee('maker-plus/91.mp4');
        if ($role === 'maker') {
            $page->assertSee('href="'.$this->workspace.'"', false)->assertDontSee($this->invite)
                ->assertDontSee($organizerInvite);
        } else {
            $page->assertSee('action="'.$organizerInvite.'"', false)->assertSee('name="market_id"', false)
                ->assertDontSee($this->invite);
        }
        $html = $page->getContent();
        expect(preg_match_all('/<video\b[^>]*>/', $html, $players))->toBe(1);
        expect($players[0][0])->toContain('muted', 'playsinline');
        expect($html)->not->toMatch('/<track\b[^>]*\sdefault\b/');
        if (isset($directory)) {
            file_put_contents($directory.'/plus-'.$role.'.html', $html);
        }
    }
    $this->assertDatabaseCount('marketplace_audits', 0);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->assertDatabaseCount('marketplace_alert_subscriptions', 0);
    Http::assertNothingSent();
});

test('discover opens the selected private short first without duplicating or losing the other films', function () {
    $this->withSession($this->sessionId);
    foreach ([94 => 94, 110 => 110, 0 => 91, 111 => 91] as $start => $first) {
        $films = $this->get($this->films.'?start='.$start)->assertOk()->viewData('films');
        expect($films[0]['id'])->toBe($first)
            ->and(collect($films)->pluck('id')->sort()->values()->all())->toBe(range(91, 110));
    }
});

test('the maker dashboard only promotes an approved shop to its active owner', function () {
    $this->get($this->dashboard)->assertForbidden();
    $this->member->update(['role' => 'staff']);
    $this->withSession($this->sessionId)->get($this->dashboard)->assertForbidden();
    $this->member->update(['role' => 'owner']);
    $this->shop->update(['status' => 'pending']);
    $this->get($this->dashboard)->assertOk()->assertDontSee('data-plus-feature')->assertDontSee('Private lesson')
        ->assertDontSee('/maker-plus/films')->assertDontSee($this->invite);
    $this->member->update(['active' => false]);
    $this->get($this->dashboard)->assertForbidden();
});

test('organizers can select a market and distinguish an existing invitation from a new one', function () {
    $this->member->delete();
    $this->claim->update(['status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $other = $this->event->replicate()->fill(['name' => 'Second Market', 'slug' => 'second-market',
        'starts_at' => now()->addWeeks(2), 'ends_at' => now()->addWeeks(2)->addHours(3)]);
    $other->save();
    $this->claim->replicate()->fill(['market_id' => $other->id, 'requested_name' => $other->name])->save();
    $dashboard = $this->marketHost.'/organizer';
    $invite = $this->marketHost.'/organizer/maker-plus-invite';
    $this->withSession($this->sessionId)->get($dashboard)->assertOk()
        ->assertSee('select name="market_id"', false)->assertSee('Request an invite');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/plus-multi.html', $this->get($dashboard)->assertOk()->getContent());
    }
    $this->post($invite, ['market_id' => $this->event->id])->assertRedirect($dashboard);
    $html = $this->get($dashboard)->assertOk()->assertSee('Request an invite')->getContent();
    expect($html)->toMatch('/<option value="'.$this->event->id.'"[^>]*disabled[^>]*>[^<]+Requested/')
        ->toMatch('/<option value="'.$other->id.'"[^>]*selected[^>]*>Second Market/');
    $this->post($invite, ['market_id' => $other->id])->assertRedirect($dashboard);
    $this->get($dashboard)->assertOk()->assertSee('Invitation requested')->assertDontSee('Request an invite')
        ->assertSee('Discover Maker Plus')->assertDontSee('action="'.$invite.'"', false);
    $this->assertDatabaseCount('marketplace_audits', 2);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    Http::assertNothingSent();
});

test('a dashboard invite returns to the same shop and avoids a second invitation or trial', function () {
    $this->withSession($this->sessionId)->post($this->invite, ['source' => 'dashboard'])->assertRedirect($this->dashboard);
    $this->get($this->dashboard)->assertOk()->assertSee('Invitation requested')->assertDontSee('Request an invite')
        ->assertDontSee($this->invite)->assertSee('Discover Maker Plus');
    $this->assertDatabaseCount('marketplace_audits', 1);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    DB::table('maker_plus_trials')->insert(['maker_id' => $this->shop->id, 'started_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->get($this->dashboard)->assertOk()->assertDontSee('Request an invite')->assertDontSee($this->invite);
    $this->travel(31)->days();
    $this->get($this->dashboard)->assertOk()->assertDontSee('Request an invite')->assertDontSee($this->invite);
    Http::assertNothingSent();
});

test('guests, shoppers, non-owners, unapproved shops and pending organizers cannot fetch films or byte ranges', function () {
    foreach (['', '/91/poster', '/91/captions', '/91/video'] as $path) {
        $this->get($this->films.$path)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
    $this->get($this->marketHost.'/advertising')->assertOk()->assertDontSee('/maker-plus/films');
    $this->actingAs($this->staff)->get($this->films)->assertNotFound();
    $this->member->update(['role' => 'staff']);
    $this->withSession($this->sessionId)->get($this->films.'/91/video', ['Range' => 'bytes=0-3'])->assertNotFound();
    $this->post($this->invite)->assertForbidden();
    $this->member->update(['role' => 'owner']);
    foreach (['pending', 'suspended', 'rejected'] as $status) {
        $this->shop->update(['status' => $status]);
        $this->get($this->films)->assertNotFound();
        $this->get($this->films.'/91/captions')->assertNotFound();
        $this->post($this->invite)->assertNotFound();
    }
    $this->member->delete();
    $this->get($this->films)->assertNotFound();
    $this->assertDatabaseCount('marketplace_audits', 0);
});

test('an approved owner can play, seek and read captions, but stale links and revoked access fail closed', function () {
    $this->withSession($this->sessionId)->get($this->marketHost.'/advertising')->assertOk()->assertSee('/maker-plus/films');
    $this->get($this->workspace)->assertOk()->assertSee('/maker-plus/films')->assertSee('Start 30 days free');
    $gallery = $this->get($this->films)->assertOk()->assertSee('Private lesson 91')->assertSee('Private lesson 110')
        ->assertSee('Start 30 days free')->assertDontSee('catalog.json')->assertDontSee('/storage/')
        ->assertSee('Market Monday')->assertSee('printable QR sign')->assertSee('break-even calculator')
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    expect(preg_match_all('/<track\b[^>]*kind="captions"[^>]*>/', $gallery->getContent()))->toBe(20);
    expect($gallery->getContent())->not->toMatch('/<track\b[^>]*\sdefault\b/');
    foreach (['poster' => 'image/jpeg', 'captions' => 'text/vtt; charset=utf-8', 'video' => 'video/mp4'] as $file => $type) {
        $this->get($this->films.'/91/'.$file)->assertOk()->assertHeader('Content-Type', $type)
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }
    $this->get($this->films.'/91/video', ['Range' => 'bytes=3-6'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 3-6/10')->assertHeader('Content-Length', 4);
    $this->head($this->films.'/91/video')->assertOk()->assertHeader('Content-Length', 10)->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    $this->get($this->films.'/91/video', ['Range' => 'bytes=30-31'])->assertStatus(416);
    $this->get($this->films.'/111/video')->assertNotFound();
    $this->get($this->marketHost.'/watch')->assertOk()->assertDontSee('Private lesson')->assertDontSee('/maker-plus/films');
    $this->member->update(['active' => false]);
    $this->head($this->films.'/91/video')->assertNotFound();
    $this->get($this->films.'/91/video', ['Range' => 'bytes=2-5'])->assertNotFound();
    $this->get($this->films.'/91/poster')->assertNotFound();
    $this->get($this->films.'/91/captions')->assertNotFound();
    $this->post($this->invite)->assertForbidden();
    $this->member->update(['active' => true]);
    $this->withSession(['marketplace_factor_version' => 25])->get($this->films)->assertNotFound();
    $this->profile->update(['active' => false]);
    $this->withSession($this->sessionId)->get($this->films.'/91/video')->assertNotFound();
});

test('an organizer needs an active approved assignment and cannot act for vendors', function () {
    $this->member->delete();
    $this->withSession($this->sessionId)->get($this->films)->assertNotFound();
    $this->claim->update(['status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->get($this->marketHost.'/organizer')->assertOk()->assertSee('/maker-plus/films');
    $this->get($this->films)->assertOk()->assertSee('Market dashboard')->assertDontSee('/plus-invitation');
    $this->get($this->films.'/110/video')->assertOk();
    $this->post($this->invite)->assertForbidden();
    $this->claim->update(['status' => 'revoked']);
    $this->get($this->films.'/110/video')->assertNotFound();
    $this->claim->update(['status' => 'approved']);
    foreach (['draft', 'cancelled'] as $status) {
        $this->event->update(['status' => $status]);
        $this->get($this->films)->assertNotFound();
    }
    $this->event->update(['status' => 'published', 'superseded_by_market_id' => $this->event->id]);
    $this->get($this->films.'/91/poster')->assertNotFound();
    $this->event->update(['superseded_by_market_id' => null]);
    $this->event->update(['status' => 'published', 'ends_at' => now()->subMinute()]);
    $this->get($this->films)->assertNotFound();
    $this->get($this->marketHost.'/organizer')->assertOk()->assertDontSee('/maker-plus/films');
});

test('incomplete or malformed film collections do not advertise or expose media', function () {
    $this->media->delete('maker-plus/105.vtt');
    $this->withSession($this->sessionId)->get($this->films)->assertNotFound();
    $this->get($this->workspace)->assertOk()->assertDontSee('/maker-plus/films')->assertSee('Start 30 days free');
    $this->claim->update(['status' => 'approved', 'reviewed_by' => $this->staff->id]);
    foreach ([$this->dashboard, $this->marketHost.'/organizer'] as $url) {
        $this->get($url)->assertOk()->assertDontSee('data-plus-feature')->assertDontSee('Private lesson')->assertDontSee('/maker-plus/films');
    }
    $this->media->put('maker-plus/105.vtt', 'WEBVTT');
    $rows = json_decode($this->media->get('maker-plus/catalog.json'), true);
    $rows[1]['id'] = $rows[0]['id'];
    $this->media->put('maker-plus/catalog.json', json_encode($rows));
    $this->get($this->films.'/91/poster')->assertNotFound();
    $this->media->put('maker-plus/catalog.json', '{invalid');
    $this->get($this->films.'/91/video')->assertNotFound();
    $this->media->delete('maker-plus/catalog.json');
    $this->get($this->marketHost.'/advertising')->assertOk()->assertDontSee('/maker-plus/films');
});

test('a dual-role member requests a single invite only for an approved shop they own', function () {
    $this->claim->update(['status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Tea', 'status' => 'approved']);
    $this->withSession($this->sessionId)->get($this->films)->assertOk()->assertSee('Market dashboard')->assertSee('/maker/'.$this->shop->id.'/plus/start')->assertDontSee('/maker/'.$other->id.'/plus/start');
    $this->post($this->marketHost.'/maker/'.$other->id.'/plus-invitation')->assertForbidden();
    foreach (range(1, 2) as $i) {
        $this->post($this->invite, ['maker_id' => $other->id, 'source' => 'films'])->assertRedirect($this->films);
    }
    $this->assertDatabaseCount('marketplace_audits', 1);
    $this->assertDatabaseHas('marketplace_audits', ['identity_id' => $this->profile->id, 'action' => 'maker_plus.invite_requested', 'subject_id' => $this->shop->id]);
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->get($this->workspace)->assertOk()->assertSee('Invitation requested')->assertDontSee('Request an invite');
    $this->actingAs($this->staff)->get($this->ops.'?tab=makers')->assertOk()->assertSee('Maker Plus invitation requests')->assertSee('Clay Shop')->assertSee('#maker-plus');
    $this->get($this->ops.'/makers/'.$this->shop->id)->assertOk()->assertSee('Trials are on hold')->assertSee('An owner of this shop requested an invitation.');
    $this->member->update(['active' => false]);
    expect(app(MakerPlus::class)->invitations()->exists())->toBeFalse();
    $this->get($this->films)->assertOk()->assertDontSee('/plus-invitation');
    Http::assertNothingSent();
});

test('an operator must confirm working Market Monday email before the one free trial starts', function () {
    $grant = $this->ops.'/makers/'.$this->shop->id.'/plus-trial';
    $this->withSession($this->sessionId)->post($this->invite, ['source' => 'https://example.test'])->assertRedirect($this->workspace);
    $this->actingAs(User::factory()->create())->post($grant, ['digest_confirmed' => true])->assertForbidden();
    $this->actingAs($this->staff)->post($grant, ['digest_confirmed' => true])->assertStatus(409);
    config(['marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => null]);
    $this->post($grant, ['digest_confirmed' => true])->assertStatus(409);
    config(['services.sendgrid.api_key' => 'fixture', 'marketplace_alerts.from' => '']);
    $this->post($grant, ['digest_confirmed' => true])->assertStatus(409);
    config(['marketplace_alerts.from' => 'events@example.test']);
    $this->postJson($grant)->assertUnprocessable();
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->post($grant, ['digest_confirmed' => true])->assertRedirect();
    $end = DB::table('maker_plus_trials')->value('ends_at');
    expect(app(MakerPlus::class)->invitations()->exists())->toBeFalse();
    $this->get($this->films)->assertOk()->assertSee('Your trial')->assertDontSee('Request an invite');
    $this->travel(31)->days();
    $this->post($grant, ['digest_confirmed' => true])->assertRedirect();
    $this->withSession($this->sessionId)->post($this->invite)->assertRedirect();
    $this->assertDatabaseCount('maker_plus_trials', 1);
    expect(DB::table('maker_plus_trials')->value('ends_at'))->toBe($end);
    $this->assertDatabaseCount('marketplace_alert_subscriptions', 0);
    Http::assertNothingSent();
});

test('only current trial owners see the calculator and links for each confirmed appearance', function () {
    config(['marketplace_alerts.email_enabled' => true, 'services.sendgrid.api_key' => 'fixture', 'marketplace_alerts.from' => 'events@example.test']);
    $this->event->makers()->attach($this->shop, ['status' => 'approved', 'booth' => 'C-6']);
    $this->withSession($this->sessionId)->get($this->workspace)->assertOk()->assertDontSee('data-plus-plan')->assertDontSee('/booth-kit');
    DB::table('maker_plus_trials')->insert(['maker_id' => $this->shop->id, 'started_at' => now()->addDay(), 'ends_at' => now()->addDays(31)]);
    $this->get($this->workspace)->assertOk()->assertDontSee('data-plus-plan')->assertDontSee('/booth-kit');
    $this->post($this->workspace.'/'.$this->event->id)->assertForbidden();
    $this->travel(2)->days();
    $active = $this->get($this->workspace.'?tool=booth')->assertOk();
    $this->get($this->workspace.'?tool=kit')->assertOk()->assertSee('/'.$this->event->id.'/booth-kit')->assertSee('Feature in Market Monday');
    expect(substr_count($active->getContent(), 'data-plus-plan '))->toBe(1);
    $this->event->makers()->updateExistingPivot($this->shop->id, ['status' => 'withdrawn']);
    $this->get($this->workspace.'?tool=booth')->assertOk()->assertSee('data-plus-plan');
    $this->get($this->workspace.'?tool=kit')->assertOk()->assertDontSee('/booth-kit');
    $this->travel(31)->days();
    $this->get($this->workspace)->assertOk()->assertDontSee('data-plus-plan')->assertDontSee('/booth-kit')->assertDontSee('Request an invite');
});

test('an approved owner starts once from the current offer, sees planning tools immediately and keeps the free shop', function () {
    config(['marketplace_alerts.email_enabled' => false]);
    $start = $this->marketHost.'/maker/'.$this->shop->id.'/plus/start';
    $offer = ['days' => 30, 'price' => 500];
    Http::preventStrayRequests();
    $this->post($start, $offer)->assertForbidden();
    $this->withSession($this->sessionId)->get($this->workspace)->assertOk()->assertSee('Start 30 days free')
        ->assertSee('$5')->assertSee('plus applicable tax')->assertSee('No card')->assertSee($start)->assertDontSee('id="opportunities"', false);
    $this->post($start, ['price' => 1500, 'days' => 30])->assertSessionHasErrors('offer');
    $this->post($start, ['price' => 500, 'days' => 60])->assertSessionHasErrors('offer');
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->post($start, $offer)->assertRedirect($this->workspace)->assertSessionHas('plus_started', true);
    $this->get($this->workspace)->assertOk()->assertSee('Trial started')->assertSee('id="opportunities"', false)
        ->assertSee('Booth calculator')->assertDontSee('Start 30 days free')->assertDontSee('billing_consent');
    $end = DB::table('maker_plus_trials')->sole()->ends_at;
    $this->travel(2)->days();
    $this->post($start, $offer)->assertSessionHas('plus_started', false);
    $this->travel(29)->days();
    $this->post($start, $offer)->assertSessionHas('plus_started', false);
    expect(DB::table('maker_plus_trials')->sole()->ends_at)->toBe($end);
    expect(DB::table('marketplace_audits')->where('action', 'maker_plus.trial_started')->count())->toBe(1);
    $this->get($this->workspace)->assertOk()->assertDontSee('id="opportunities"', false)->assertDontSee('Start 30 days free')->assertSee('Find an event');
    $this->assertDatabaseCount('maker_plus_subscriptions', 0);
    $this->assertDatabaseCount('marketplace_alert_subscriptions', 0);
    $this->get($this->dashboard)->assertOk();
    Http::assertNothingSent();
});

test('trial creation requires a current owner of the selected approved shop and never uses a posted shop id', function () {
    $start = $this->marketHost.'/maker/'.$this->shop->id.'/plus/start';
    $data = ['days' => 30, 'price' => 500];
    $this->withSession($this->sessionId);
    $this->member->update(['role' => 'staff']);
    $this->post($start, $data)->assertForbidden();
    $this->member->update(['role' => 'owner', 'active' => false]);
    $this->post($start, $data)->assertForbidden();
    $this->member->update(['active' => true]);
    $this->shop->update(['status' => 'pending']);
    $this->post($start, $data)->assertNotFound();
    $this->assertDatabaseCount('maker_plus_trials', 0);
    $this->shop->update(['status' => 'approved']);
    $this->post($start, $data + ['maker_id' => 999])->assertRedirect($this->workspace);
    expect(DB::table('maker_plus_trials')->sole()->maker_id)->toBe($this->shop->id);
});
