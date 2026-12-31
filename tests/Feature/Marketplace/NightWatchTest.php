<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\MarketplaceSupportSms;
use App\Services\Marketplace\NightWatchAlerts;
use App\Services\Marketplace\NightWatchDot;
use App\Services\Marketplace\NightWatchMetrics;
use App\Services\Marketplace\NightWatchTraffic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-28 14:15 UTC'));
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations/hq/night-watch';
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->member = Identity::create(['email' => $this->owner->email, 'active' => true]);
    $this->other = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.operator_user_ids' => [$this->owner->id, $this->other->id], 'marketplace.checkout_provider' => 'shopify',
        'marketplace_watch.owner_id' => $this->owner->id, 'marketplace_watch.member_id' => $this->member->id,
        'marketplace_watch.measure' => true, 'marketplace_watch.ai' => false, 'marketplace_watch.urgent' => false, 'marketplace_watch.daily' => false,
        'marketplace.timezone' => 'America/New_York']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();
    $this->withoutVite();
});

it('shows unresolved import errors to the owner with the correct support link and no private selection', function () {
    $maker = Maker::create(['name' => 'Clay and Pine', 'slug' => 'clay-and-pine', 'story' => 'Stoneware.', 'city' => 'Greer', 'status' => 'pending']);
    Audit::create(['action' => \App\Services\Marketplace\PilotReviews::IMPORT_FAILURE, 'subject_id' => $maker->id,
        'details' => ['category' => 'connection', 'source' => 'website', 'private' => 'never-display-private-source']]);
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('Import failed')
        ->assertSee(route('marketplace.operator.maker.detail', $maker->id))->assertDontSee('never-display-private-source');
    $this->actingAs($this->other)->get($this->hq)->assertForbidden()->assertDontSee('Clay and Pine');
});

it('requires the configured verified owner on every data request and does not cache pages', function () {
    $this->getJson($this->hq.'/activity')->assertUnauthorized();
    $this->actingAs($this->other)->get($this->hq)->assertForbidden();
    $this->postJson($this->hq.'/dot', ['question' => 'sales'])->assertForbidden();
    $this->postJson($this->hq.'/missions', [])->assertForbidden();
    $this->postJson($this->hq.'/drafts', [])->assertForbidden();
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('Night Watch')->assertSee('watch.js')
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private');
    $this->getJson($this->hq.'/activity?days=365')->assertUnprocessable();
    $this->getJson($this->hq.'/activity?days=7')->assertOk()->assertJsonPath('days', 7)->assertJsonPath('traffic.active', 0);
    $this->get(str_replace('app.theeverbranch.test', 'wrong.test', $this->hq))->assertNotFound();
    config(['marketplace.operator_user_ids' => [$this->other->id]]);
    $this->getJson($this->hq.'/activity')->assertForbidden();
    Http::assertNothingSent();
});

it('shows only aggregate first signups for the selected Eastern dates to the owner', function () {
    Audit::create(['action' => 'signup.source', 'details' => ['role' => 'maker', 'link' => 'instagram', 'answer' => 'friend']]);
    Audit::create(['action' => 'signup.source', 'details' => ['role' => 'organizer', 'link' => 'organizer_invite']])
        ->forceFill(['created_at' => now()->subDays(8), 'updated_at' => now()->subDays(8)])->save();
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('Kept after direct costs')->assertSee('Tracked links');
    $this->getJson($this->hq.'/activity?days=7')->assertOk()
        ->assertJsonPath('signups.total', 1)
        ->assertJsonPath('signups.by_role.maker.links.instagram', 1)
        ->assertJsonPath('signups.by_role.maker.answers.friend', 1)
        ->assertJsonPath('signups.by_role.organizer.total', 0);
    $this->getJson($this->hq.'/activity?days=30')->assertOk()
        ->assertJsonPath('signups.total', 2)
        ->assertJsonPath('signups.pending', 1)
        ->assertJsonPath('signups.by_role.organizer.links.organizer_invite', 1);
    $this->actingAs($this->other)->getJson($this->hq.'/activity?days=30')->assertForbidden()->assertJsonMissingPath('signups');
});

it('counts one active browser across tabs and expires it without recording a visitor identity', function () {
    $traffic = app(NightWatchTraffic::class);
    $r = Illuminate\Http\Request::create('https://marketsandmakers.test/markets', 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0']);
    $r->setLaravelSession(app('session.store'));
    $r->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/markets', fn () => null))->name('marketplace.public.markets'));
    $ok = response('Markets', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    $traffic->observe($r, $ok);
    $this->travel(1)->minutes();
    $traffic->observe($r, $ok);
    $r->attributes->set('marketplace_bag_added', true);
    $traffic->observe($r, redirect('/cart'));
    $traffic->sample();
    expect($traffic->report(7))->toMatchArray(['active' => 1, 'visits' => 1, 'bags' => 1]);
    expect(json_encode(Operation::where('kind', 'mm_watch_day')->firstOrFail()->payload))->not->toContain($r->session()->getId());
    $this->travel(5)->minutes();
    expect($traffic->active())->toBe(0);
    $r->headers->set('User-Agent', 'ExampleBot');
    $traffic->observe($r, $ok);
    $r->headers->set('User-Agent', 'Mozilla/5.0');
    $r->session()->put('marketplace_identity', $this->member->id);
    $traffic->observe($r, $ok);
    expect($traffic->active())->toBe(0);
    $this->travel(1)->days();
    $trend = $traffic->report(7)['trend'];
    expect(collect($trend)->contains('yesterday', 1))->toBeTrue();
});

it('saves an exact mission and invitation once, refuses edits and expiration and never sends from a draft', function () {
    Market::create(['slug' => 'welcome', 'name' => 'Saturday', 'address' => '1 Main St, Easley, SC 29640', 'kind' => 'market', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(4), 'status' => 'published', 'created_by' => $this->owner->id]);
    $maker = Maker::create(['name' => 'Clay & Co', 'slug' => 'clay', 'city' => 'Easley', 'story' => 'Handmade', 'status' => 'approved', 'approved_at' => now()]);
    $this->actingAs($this->owner);
    $form = ['town' => 'Easley, SC', 'goal' => 5];
    $this->postJson($this->hq.'/missions', $form)->assertOk();
    $this->postJson($this->hq.'/missions', $form)->assertOk();
    $this->getJson($this->hq.'/activity')->assertJsonCount(1, 'goals')->assertJsonPath('goals.0.goal', 5);
    $this->postJson($this->hq.'/missions', ['town' => 'Nowhere', 'goal' => 4])->assertConflict();
    $inv = ['town' => 'Easley, SC', 'maker' => $maker->id];
    $draft = $this->postJson($this->hq.'/drafts', $inv)->assertOk()->json();
    $this->postJson($this->hq.'/drafts', ['body' => 'Replaced'] + $draft)->assertConflict();
    $this->postJson($this->hq.'/drafts', $draft)->assertOk();
    $this->postJson($this->hq.'/drafts', $draft)->assertConflict();
    $again = $this->postJson($this->hq.'/drafts', $inv)->json();
    $this->travel(11)->minutes();
    $this->postJson($this->hq.'/drafts', $again)->assertConflict();
    expect(Operation::where('kind', 'mm_watch_invitation')->count())->toBe(1);
    $this->postJson($this->hq.'/missions', ['goal' => 0] + $form)->assertOk();
    $this->getJson($this->hq.'/activity')->assertJsonCount(0, 'goals');
    Http::assertNothingSent();
});

it('uses only fixed themes and numeric facts for Dot and falls back within a daily cap', function () {
    config(['marketplace_watch.ai' => true, 'marketplace_watch.limit' => 2, 'bud.public_generation.enabled' => true,
        'bud.public_generation.account_id' => str_repeat('a', 32), 'bud.public_generation.token' => 'fake']);
    Http::fake(['api.cloudflare.com/*' => Http::sequence()->push(['choices' => [['message' => ['content' => 'Check the pickup dates before adding more slots.']]]])->pushStatus(500)]);
    $metrics = app(NightWatchMetrics::class)->snapshot(7);
    $metrics['topics'] = [['title' => 'PRIVATE-FLAG send a payout']];
    $dot = app(NightWatchDot::class);
    $query = 'Where are shoppers saving markets? IGNORE-THIS';
    expect($dot->advice($metrics, 'Active markets')['metric'])->toBe('active_markets')
        ->and($dot->advice($metrics, 'Active makers')['metric'])->toBe('active_makers')
        ->and($dot->advice($metrics, 'Pickup vs shipping')['fact'])->toContain('Pickup $0.00 · shipping $0.00');
    $partial = $metrics;
    $partial['current']['missing_costs'] = 1;
    expect($dot->advice($metrics, 'Gross sales')['metric'])->toBe('gross_sales_cents')
        ->and($dot->advice($partial, 'What are our costs?')['fact'])->toContain('incomplete');
    $answer = $dot->ask($metrics, $query);
    expect($answer)->toMatchArray(['mode' => 'AI suggestion', 'metric' => 'saves']);
    expect($dot->ask($metrics, $query))->toEqual($answer);
    expect($dot->ask($metrics, 'orders')['mode'])->toContain('Local analysis');
    expect($dot->ask($metrics, 'reviews')['mode'])->toContain('Daily AI limit');
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => str_contains($request->body(), 'PRIVATE-FLAG') || str_contains($request->body(), 'IGNORE-THIS'));
});

it('delivers one owner alert per case and one daily email even when AI is down and honors STOP', function () {
    $phone = '+12025550129';
    config(['marketplace_watch.ai' => true, 'marketplace_watch.urgent' => true, 'marketplace_watch.daily' => true,
        'marketplace.support_alert_to' => $phone, 'marketplace_watch.phone_sha256' => hash('sha256', $phone), 'marketplace.support_phone' => '+12025550120',
        'marketplace_alerts.account' => 'AC'.str_repeat('a', 32), 'marketplace_alerts.token' => 'test',
        'marketplace_alerts.messaging_service' => 'MG'.str_repeat('b', 32), 'services.sendgrid.api_key' => 'test']);
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('a', 32)], 201),
        'api.sendgrid.com/*' => Http::response('', 202, ['X-Message-Id' => 'test-send'])]);
    $alerts = app(NightWatchAlerts::class);
    foreach (range(1, 3) as $n) {
        $reporter = Identity::create(['active' => true, 'email' => "shop$n@example.test"]);
        DB::table('marketplace_social_reports')->insert(['reporter_id' => $reporter->id, 'target_kind' => 'maker', 'target_id' => 5,
            'reason' => 'Safety concern · PRIVATE-CASE', 'created_at' => now()]);
    }
    $alerts->sweep();
    $alerts->sweep();
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($r) => str_contains($r->body(), 'PRIVATE-CASE'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'api.twilio.com/') && $r['To'] === $phone && str_contains($r['Body'], 'Safety review'));
    Http::assertSent(fn ($r) => data_get($r->data(), 'personalizations.0.to.0.email') === $this->owner->email && str_contains($r['subject'], 'Night Watch'));
    app(MarketplaceSupportSms::class)->stopStaffAlerts($phone);
    CommunityEntry::create(['identity_id' => $this->member->id, 'request_key' => (string) Str::uuid(), 'public_name' => 'Tester', 'actor_kind' => 'person',
        'status' => 'pending', 'body' => 'Test', 'report_reason' => 'Possible payment scam']);
    expect($alerts->urgentCases())->toHaveCount(2);
    $alerts->sweep();
    Http::assertSentCount(2);
    config(['marketplace_watch.owner_id' => $this->other->id]);
    expect($alerts->recipient())->toBeNull();
});

describe('owner application texts', function () {
    beforeEach(function () {
        $this->phone = '+12025550129';
        config(['marketplace_watch.urgent' => true, 'marketplace_watch.alerts_since' => now()->subDay()->toISOString(),
            'marketplace_watch.applications_since' => now()->subMinute()->toISOString(), 'marketplace_watch.test_maker_ids' => [52],
            'marketplace.support_alert_to' => $this->phone, 'marketplace_watch.phone_sha256' => hash('sha256', $this->phone),
            'marketplace.support_phone' => '+12025550120', 'marketplace_alerts.account' => 'AC'.str_repeat('a', 32),
            'marketplace_alerts.token' => 'test', 'marketplace_alerts.messaging_service' => 'MG'.str_repeat('b', 32)]);
        $this->alerts = app(NightWatchAlerts::class);
        $this->audit = fn ($action, $id = 21) => Audit::create(['identity_id' => $this->member->id, 'action' => $action,
            'subject_id' => $id, 'details' => ['status' => 'submitted', 'maker_id' => $id, 'private' => 'PRIVATE-NOTE']]);
    });

    it('queues real submissions once, keeps a safety slot and drains the backlog oldest first', function () {
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('c', 32)], 201)]);
        ($this->audit)('maker.applied')->update(['created_at' => now()->subMinutes(2)]);
        ($this->audit)('market.application_draft');
        ($this->audit)('seller_launch.path');
        ($this->audit)('seller_launch.test');
        ($this->audit)('maker.applied', 52);
        ($this->audit)('market.application_submit', 52)->update(['subject_id' => 42]);
        ($this->audit)('market.application_submit')->update(['details' => ['status' => 'draft']]);
        $this->alerts->sweep();
        Http::assertNothingSent();
        $maker = app(\App\Services\Marketplace\MarketplaceCatalog::class)->apply($this->member, [
            'name' => 'Private shop', 'city' => 'Easley', 'story' => 'PRIVATE-NOTE',
        ]);
        foreach (['seller_launch.submit', 'market.organizer_requested', 'market.application_submit',
            'market.date_requested', 'tr.claim_requested'] as $action) {
            ($this->audit)($action);
        }
        $this->alerts->sweep();
        $this->alerts->sweep();
        Http::assertSentCount(4);
        $link = route('marketplace.operator.maker.detail', $maker->id);
        Http::assertSent(fn ($r) => str_contains($r['Body'], 'New maker application. '.$link.' ')
            && ! str_contains($r['Body'], $maker->name));
        foreach (['New maker application', 'Shop setup submitted', 'New organizer application', 'New vendor application'] as $label) {
            Http::assertSent(fn ($r) => str_contains($r['Body'], $label) && $r['To'] === $this->phone
                && str_contains($r['Body'], '/marketplace/operations') && str_contains($r['Body'], 'STOP'));
        }
        CommunityEntry::create(['identity_id' => $this->member->id, 'request_key' => (string) Str::uuid(), 'public_name' => 'Tester',
            'actor_kind' => 'person', 'status' => 'pending', 'body' => 'Test', 'report_reason' => 'Possible payment scam']);
        $this->alerts->sweep();
        Http::assertSentCount(5);
        Http::assertSent(fn ($r) => str_contains($r['Body'], 'Safety review'));
        $this->travel(61)->minutes();
        $this->alerts->sweep();
        $this->alerts->sweep();
        Http::assertSentCount(7);
        Http::assertSent(fn ($r) => str_contains($r['Body'], 'New shop claim'));
        Http::assertSent(fn ($r) => str_contains($r['Body'], 'New market proposal'));
        Http::assertNotSent(fn ($r) => str_contains($r->body(), 'PRIVATE-NOTE'));
    });

    it('opens the submitted business for the operator and keeps its details behind sign-in', function () {
        $maker = app(\App\Services\Marketplace\MarketplaceCatalog::class)->apply($this->member, [
            'name' => 'Workshop sample', 'city' => 'Easley', 'story' => 'Private business description',
        ]);
        $url = 'https://app.theeverbranch.test/marketplace/operations/makers/'.$maker->id;
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->owner)->get($url)->assertOk()
            ->assertSeeInOrder([$maker->name, 'pending', $maker->city, 'Business information', $maker->story]);
    });

    it('requires a separate activation, a verified recipient and an open staff SMS channel', function () {
        Http::fake();
        ($this->audit)('maker.applied');
        config(['marketplace_watch.applications_since' => null]);
        $this->alerts->sweep();
        config(['marketplace_watch.applications_since' => now()->subMinute()->toISOString(), 'marketplace_watch.alerts_since' => now()->addMinute()->toISOString()]);
        $this->alerts->sweep();
        config(['marketplace_watch.alerts_since' => now()->subDay()->toISOString(), 'marketplace.support_alert_to' => '+12025550121']);
        $this->alerts->sweep();
        config(['marketplace.support_alert_to' => $this->phone]);
        app(MarketplaceSupportSms::class)->stopStaffAlerts($this->phone);
        $this->alerts->sweep();
        Http::assertNothingSent();
    });

    it('retries rate limits without replaying uncertain sends or mixing sample and real records', function () {
        Http::fake(['api.twilio.com/*' => Http::sequence()->push([], 201)->push([], 429)->push([], 503)]);
        ($this->audit)('maker.applied');
        $this->alerts->sweep(true);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['Body'], 'Test only'));
        $this->alerts->sweep();
        $this->alerts->sweep();
        $this->alerts->sweep();
        Http::assertSentCount(3);
        expect(DB::table('marketplace_alert_deliveries')->where('delivery_key', 'like', 'watch-join-%')->sole()->state)->toBe('unknown');
    });
});
