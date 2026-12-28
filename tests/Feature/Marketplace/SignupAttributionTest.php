<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\User;
use App\Services\Marketplace\SignupAttribution;
use Carbon\CarbonImmutable;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'marketplace.timezone' => 'America/New_York', 'marketplace_watch.measure' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-30 15:00 UTC'));
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Mail::fake();
    Http::preventStrayRequests();
    $this->sources = fn () => Audit::where('action', SignupAttribution::ACTION);
    $this->sourceUrl = $this->site.'/account/signup-source';
    $this->issue = function (string $role = 'shopper', string $address = 'person@fixture.test') {
        $this->post($this->site.'/join/'.$role, ['email' => $address])->assertRedirect();

        return Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
    };
    $this->password = function () {
        $password = 'only-fixture-strong-password-123';
        $this->post($this->site.'/account/set-password', ['password' => $password, 'password_confirmation' => $password])->assertRedirect();
    };
});

it('hands off a guest arrival across browsers and separates the answer from the observed channel', function () {
    $this->get($this->site.'/join/shopper?utm_source=Instagram&utm_campaign=do-not-keep')->assertOk()->assertDontSee('data-signup-source');
    $this->get($this->site.'/join/shopper?source=google')->assertOk();
    $url = ($this->issue)();
    expect($url)->not->toContain('instagram', 'do-not-keep');
    $this->flushSession();
    $this->get($url)->assertOk();
    expect(($this->sources)()->count())->toBe(0);
    $this->post($url)->assertRedirect($this->site.'/account/set-password');
    $this->get($this->site.'/account/set-password')->assertOk()->assertDontSee('data-signup-source');
    $this->postJson($this->sourceUrl, ['source' => 'friend'])->assertForbidden();
    ($this->password)();
    $this->get($this->site.'/cart')->assertDontSee('data-signup-source');
    $this->get($this->site.'/community?filter=following')->assertDontSee('data-signup-source');
    $page = $this->get($this->site.'/community')->assertOk()->assertSee('data-signup-source');
    expect(substr_count($page->getContent(), 'class="source-choice"'))->toBe(7);
    $record = ($this->sources)()->sole();
    expect($record->identity_id)->toBeNull()->and($record->subject_id)->toBeNull()
        ->and($record->details)->toEqual(['role' => 'shopper', 'link' => 'instagram']);
    $prompt = session(SignupAttribution::PROMPT);
    $this->postJson($this->sourceUrl, ['source' => 'arbitrary text'])->assertUnprocessable();
    $this->postJson($this->sourceUrl, ['source' => ['maker']])->assertUnprocessable();
    $this->postJson($this->sourceUrl, ['source' => 'friend', 'role' => 'maker', 'link' => 'google', 'identity_id' => 65])->assertNoContent();
    $this->get($this->site.'/community')->assertOk()->assertDontSee('data-signup-source');
    $this->withSession([SignupAttribution::PROMPT => $prompt])->postJson($this->sourceUrl, ['source' => 'google'])->assertNoContent();
    expect(($this->sources)()->sole()->details)->toEqual(['role' => 'shopper', 'link' => 'instagram', 'answer' => 'friend']);
    $this->post($url);
    expect(($this->sources)()->count())->toBe(1);
    Http::assertNothingSent();
});

it('records actual invite paths, keeping market QR distinct from generic invites and skips', function (string $role, string $query, string $expected) {
    $market = Market::create(['name' => 'Paper Market', 'slug' => 'paper-market', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => User::factory()->create()->id]);
    $this->get($this->site.'/join/'.$role.'?'.str_replace('EVENT', (string) $market->id, $query))->assertOk();
    $url = ($this->issue)($role);
    $this->post($url)->assertRedirect($this->site.'/account/set-password');
    ($this->password)();
    $this->postJson($this->sourceUrl, ['source' => 'skip'])->assertNoContent();
    $this->get($this->site.'/community')->assertDontSee('data-signup-source');
    expect(($this->sources)()->sole()->details)->toEqual(['role' => $role, 'link' => $expected, 'answer' => 'skip']);
    $report = app(SignupAttribution::class)->report(1);
    expect($report)->toMatchArray(['total' => 1, 'answered' => 0, 'skipped' => 1, 'pending' => 0])
        ->and($report['by_role'][$role]['links'][$expected])->toBe(1)
        ->and($report['answers']['skip'])->toBe(1);
})->with([
    ['shopper', 'return_to=people&utm_source=friend', 'friend'],
    ['maker', 'via=invite&event=EVENT', 'market_qr'],
    ['maker', 'via=invite', 'maker_invite'],
    ['maker', 'via=invite&event=999999', 'maker_invite'],
    ['organizer', 'via=invite', 'organizer_invite'],
    ['shopper', 'source=market_qr&event=EVENT&ref=not-stored', 'unknown'],
    ['shopper', 'source=facebook', 'facebook'],
]);

it('never attributes a returning member, preserves authentication and clears the first session on logout', function () {
    $this->postJson($this->sourceUrl, ['source' => 'market'])->assertForbidden();
    $this->post(($this->issue)())->assertRedirect();
    ($this->password)();
    $this->post($this->site.'/account/logout')->assertSessionMissing(SignupAttribution::PROMPT);
    $this->get($this->site.'/join/maker?via=invite')->assertOk();
    $this->post(($this->issue)('maker'))->assertRedirect()->assertSessionMissing(SignupAttribution::PROMPT);
    expect(($this->sources)()->sole()->details)->toEqual(['role' => 'shopper', 'link' => 'unknown']);
    $this->postJson($this->sourceUrl, ['source' => 'maker'])->assertForbidden();
    $this->post($this->site.'/account/logout');
    Identity::create(['email' => 'legacy@fixture.test', 'active' => true]);
    $this->post(($this->issue)('shopper', 'legacy@fixture.test'))->assertRedirect()->assertSessionMissing(SignupAttribution::PROMPT);
    expect(($this->sources)()->count())->toBe(1);
});

it('respects the measurement switch and privacy headers across verification', function (string $mode) {
    if ($mode === 'disabled') {
        config(['marketplace_watch.measure' => false]);
    } elseif ($mode !== 'verify') {
        $this->withHeader($mode, '1');
    }
    $this->get($this->site.'/join/shopper?utm_source=facebook')->assertOk();
    $url = ($this->issue)();
    $this->flushHeaders();
    $this->flushSession();
    if ($mode === 'verify') {
        $this->withHeader('Sec-GPC', '1');
    }
    $this->post($url)->assertRedirect($this->site.'/account/set-password')->assertSessionMissing(SignupAttribution::PROMPT);
    expect(($this->sources)()->count())->toBe(0)->and(Identity::count())->toBe(1);
})->with(['disabled', 'DNT', 'Sec-GPC', 'verify']);

it('reports a single grouped query with ET calendar boundaries, role cohorts and point-in-time answers', function () {
    $asOf = CarbonImmutable::parse('2026-03-09 15:00:00 UTC');
    foreach ([
        ['2026-03-09 04:00', '2026-03-09 14:00', 'maker', 'market_qr', 'friend'],
        ['2026-03-09 03:59', '2026-03-09 04:00', 'organizer', 'organizer_invite', 'skip'],
        ['2026-03-09 14:00', '2026-03-09 15:01', 'shopper', 'google', 'maker'],
        ['2026-03-09 15:01', '2026-03-09 15:01', 'shopper', 'google', 'maker'],
        ['2026-03-03 04:59', '2026-03-03 04:59', 'maker', 'unknown', null],
        ['2026-03-03 05:00', '2026-03-03 05:00', 'maker', 'unknown', 'other'],
    ] as [$created,$updated,$role,$link,$answer]) {
        Audit::create(['action' => SignupAttribution::ACTION, 'details' => array_filter(compact('role', 'link', 'answer')),
            'created_at' => $created.':00', 'updated_at' => $updated.':00']);
    }
    $service = app(SignupAttribution::class);
    $today = $service->report(1, $asOf);
    expect($today)->toMatchArray(['total' => 2, 'pending' => 1, 'skipped' => 0, 'answered' => 1])
        ->and($today['by_role']['shopper']['answers']['maker'])->toBe(0)
        ->and($today['by_role']['maker']['answers']['friend'])->toBe(1)
        ->and($today['by_role']['maker']['links']['market_qr'])->toBe(1);
    $week = $service->report(7, $asOf);
    expect($week)->toMatchArray(['total' => 4, 'pending' => 1, 'answered' => 2, 'skipped' => 1])
        ->and($week['roles'])->toEqual(['shopper' => 1, 'maker' => 2, 'organizer' => 1])
        ->and($week['by_role']['organizer']['skipped'])->toBe(1)
        ->and($service->report(30, $asOf)['total'])->toBe(5);
    DB::enableQueryLog();
    $quarter = $service->report(90, $asOf);
    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($quarter)->not->toHaveKey('series')
        ->and($quarter['total'])->toBe(5)
        ->and(json_encode($quarter))->not->toContain('identity_id', 'email_hash', 'subject_id', 'token', 'event_id');
    DB::disableQueryLog();
});
