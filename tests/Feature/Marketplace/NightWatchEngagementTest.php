<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\NightWatchPages;
use App\Services\Marketplace\NightWatchSignup;
use App\Services\Marketplace\NightWatchTraffic;
use App\Services\Marketplace\NightWatchWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true,
        'marketplace.host' => 'marketsandmakers.test', 'marketplace.timezone' => 'America/New_York',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.profile' => 'markets',
        'marketplace_watch.measure' => true, 'marketplace_watch.member_id' => null]);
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
    $this->withHeader('User-Agent', 'Mozilla/5.0');
    Mail::fake();
    Http::preventStrayRequests();
    $this->starts = fn () => Audit::where('action', NightWatchSignup::ACTION);
    $this->counts = fn () => app(NightWatchSignup::class)->measure(new NightWatchWindow(7, CarbonImmutable::now()));
    $this->issue = function (string $email) {
        $this->post($this->site.'/join/maker', ['email' => $email, 'maker_guide' => '1', 'quick_maker' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
    };
    $this->endpoint = function () {
        $page = $this->get($this->site.'/join/maker?source=do-not-store')->assertOk()->assertSee('data-engagement');
        preg_match('/data-engagement="([^"]+)"/', $page->getContent(), $match);

        return html_entity_decode($match[1]);
    };
});

it('counts a first shop once across resends, a different browser and submission retries without keeping personal data', function () {
    $email = 'fern@example.test';
    ($this->issue)(strtoupper($email));
    $this->travel(2)->minutes();
    $this->flushSession();
    $url = ($this->issue)($email);
    expect($url)->not->toContain($email, 'signup_progress');
    $this->flushSession();
    $this->get($url)->assertOk();
    $start = ($this->starts)()->sole();
    expect($start->details)->toBe([])->and($start->subject_id)->toBeNull()->and($start->identity_id)->toBeNull();
    $this->post($url)->assertRedirect($this->site.'/sell?start=quick');
    $verified = now()->timestamp;
    expect($start->refresh()->details)->toBe(['verified' => $verified]);
    $this->travel(3)->minutes();
    $details = ['name' => 'Copper Fern', 'city' => 'Easley', 'story' => 'Botanical art', 'quick_maker' => '1'];
    $this->post($this->site.'/sell', $details)->assertSessionHasErrors('maker_promise');
    expect(($this->counts)()['current'])->toMatchArray(['started' => 1, 'verified' => 1, 'submitted' => 0, 'pending' => 1]);
    $details['maker_promise'] = '1';
    $this->post($this->site.'/sell', $details)->assertRedirect()->assertSessionHasNoErrors();
    $submitted = now()->timestamp;
    $this->travel(1)->minutes();
    $this->post($this->site.'/sell', $details)->assertSessionHasErrors('name');
    $this->flushSession();
    ($this->issue)($email);
    expect(($this->starts)()->sole()->details)->toBe(['verified' => $verified, 'submitted' => $submitted])
        ->and(($this->counts)()['current'])->toMatchArray(['started' => 1, 'verified' => 1, 'submitted' => 1, 'pending' => 0, 'abandoned' => 0])
        ->and(json_encode(($this->counts)()))->not->toContain('Copper', 'Easley', $email);
    Http::assertNothingSent();
});

it('keeps an unverified start separate when another member submits their first shop', function () {
    ($this->issue)('first@example.test');
    $this->flushSession();
    $url = ($this->issue)('second@example.test');
    $this->post($url)->assertRedirect();
    $this->post($this->site.'/sell', ['name' => 'Clay', 'city' => 'Easley', 'story' => 'Pots',
        'quick_maker' => '1', 'maker_promise' => '1'])->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->starts)()->oldest('id')->first()->details)->toBe([])
        ->and(($this->counts)()['current'])->toMatchArray(['started' => 2, 'verified' => 1, 'submitted' => 1, 'pending' => 1]);
    $this->travel(24)->hours();
    expect(($this->counts)()['current'])->toMatchArray(['matured' => 2, 'submitted' => 1, 'abandoned' => 1, 'pending' => 0]);
});

it('measures only starts old enough to abandon by each local cutoff and never backfills a late completion', function () {
    $window = new NightWatchWindow(7, CarbonImmutable::now());
    $record = fn ($at, $details = []) => Audit::create(['action' => NightWatchSignup::ACTION, 'details' => $details, 'created_at' => $at->utc()]);
    $record($window->priorFrom->subSecond());
    $record($window->priorTo->addSecond());
    $record($window->priorTo->subHour(), ['verified' => $window->priorTo->timestamp, 'submitted' => $window->priorTo->addSecond()->timestamp]);
    $record($window->priorTo->subHours(24));
    $record($window->from, ['submitted' => $window->from->addSeconds(86401)->timestamp]);
    $record($window->to->subSeconds(86399));
    $record($window->to, ['submitted' => $window->to->timestamp]);
    $record($window->to->addSecond());
    $counts = ($this->counts)();
    expect($counts['current'])->toMatchArray(['started' => 3, 'verified' => 1, 'submitted' => 1, 'matured' => 1, 'pending' => 1, 'abandoned' => 1])
        ->and($counts['previous'])->toMatchArray(['started' => 2, 'verified' => 1, 'submitted' => 0, 'matured' => 1, 'pending' => 1, 'abandoned' => 1]);
    config(['marketplace_watch.measure' => false]);
    expect(($this->counts)()['enabled'])->toBeFalse()->and(($this->counts)()['current']['started'])->toBe(0);
});

it('excludes returning owners, organizer and shopper requests, claims, the operator and invalid addresses', function () {
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $shop = Maker::create(['name' => 'Studio', 'slug' => 'studio', 'story' => 'Art', 'city' => 'Easley']);
    Membership::create(['identity_id' => $owner->id, 'maker_id' => $shop->id, 'role' => 'owner', 'active' => true]);
    $operator = Identity::create(['email' => 'operator@example.test', 'active' => true]);
    config(['marketplace_watch.member_id' => $operator->id]);
    ($this->issue)($owner->email);
    ($this->issue)($operator->email);
    foreach (['shopper', 'organizer'] as $role) {
        $this->post($this->site.'/join/'.$role, ['email' => $role.'@example.test'])->assertRedirect();
    }
    $this->post($this->site.'/join/maker', ['email' => 'claim@example.test', 'claim_maker' => 'studio'])->assertRedirect();
    $this->post($this->site.'/join/maker', ['email' => 'bad'])->assertSessionHasErrors('email');
    expect(($this->starts)()->count())->toBe(0);
});

it('never starts the signup clock on mail failure', function () {
    $email = 'unavailable@example.test';
    Mail::shouldReceive('to')->once()->with($email)->andThrow(new RuntimeException('Unavailable'));
    $this->post($this->site.'/join/maker', ['email' => $email])->assertSessionHasErrors('email');
    expect(($this->starts)()->count())->toBe(0);
});

it('honors turning measurement off even when someone has an old page open', function () {
    $endpoint = ($this->endpoint)();
    config(['marketplace_watch.measure' => false]);
    $this->get($this->site.'/join/maker')->assertOk()->assertDontSee('data-engagement');
    ($this->issue)('off@example.test');
    $this->postJson($this->site.$endpoint, ['event' => (string) Str::uuid(), 'kind' => 'link'], ['Origin' => $this->site])->assertNoContent();
    expect(($this->starts)()->count())->toBe(0)
        ->and(app(NightWatchTraffic::class)->report(7)['history'])->toBe([])
        ->and(Operation::where('kind', 'mm_watch_day')->sole()->payload['pages'])->toBe(['Maker signup' => ['views' => 1]]);
});

it('only identifies public catalog slugs and uses fixed names on pages with private route parameters', function () {
    $page = function (string $path) {
        $request = Request::create($this->site.$path, 'GET');
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);

        return NightWatchPages::page($request);
    };
    expect($page('/maker/701'))->toBe('Maker dashboard')
        ->and($page('/account/orders'))->toBeNull()
        ->and($page('/account/favorites'))->toBeNull()
        ->and($page('/account/makers/701/messages'))->toBeNull()
        ->and($page('/maker/701/launch'))->toBe('Shop launch')
        ->and($page('/maker/701/upcoming-markets'))->toBe('Plus workspace')
        ->and($page('/maker-plus'))->toBe('Maker Plus')
        ->and($page('/shop/goods/river-clay/blue-cup?utm_source=private'))->toBe('Product / river-clay / blue-cup')
        ->and($page('/markets/farm-day'))->toBe('Market / farm-day')
        ->and($page('/makers/private@example.test'))->not->toContain('private', 'example')
        ->and($page('/account/verify/'.Str::random(64)))->toBeNull();
});

it('uses the signed stateless endpoint from the rendered page and counts one tap per distinct event', function () {
    $endpoint = ($this->endpoint)();
    expect($endpoint)->toStartWith('/api/marketplace/engagement?')->not->toContain('do-not-store');
    $headers = ['Origin' => $this->site];
    $tap = ['event' => (string) Str::uuid(), 'kind' => 'join', 'email' => 'never@example.test', 'page' => 'ignore-me'];
    $this->postJson($this->site.$endpoint, $tap, $headers)->assertNoContent()->assertHeaderMissing('Set-Cookie')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson($this->site.$endpoint, $tap, $headers)->assertNoContent();
    $this->postJson($this->site.$endpoint, ['event' => (string) Str::uuid(), 'kind' => 'button'], $headers)->assertNoContent();
    $day = Operation::where('kind', 'mm_watch_day')->sole()->payload;
    expect($day['pages'])->toBe(['Maker signup' => ['views' => 1, 'join' => 1, 'button' => 1]])
        ->and($day['visits'])->toBe(1)
        ->and(app(NightWatchTraffic::class)->report(7)['history']['2026-12-30']['pages'])->toBe($day['pages'])
        ->and(json_encode($day))->not->toContain('do-not-store', $tap['event'], $tap['email'], $tap['page'], session()->getId());
});

it('rejects altered, expired, foreign or malformed events and prevents arbitrary measurement keys', function () {
    $endpoint = ($this->endpoint)();
    $headers = ['Origin' => $this->site];
    $tap = ['event' => (string) Str::uuid(), 'kind' => 'plus'];
    $this->postJson($this->site.$endpoint.'&page=bad', $tap, $headers)->assertForbidden();
    $this->postJson($this->site.$endpoint, $tap, ['Origin' => 'https://other.test'])->assertForbidden();
    $this->postJson('https://other.test'.$endpoint, $tap, ['Origin' => 'https://other.test'])->assertNotFound();
    $this->post($this->site.$endpoint, $tap, $headers)->assertForbidden();
    foreach ([['kind' => 'views'], ['kind' => 'buyer@example.test'], ['kind' => ['plus']], ['event' => 'test']] as $bad) {
        $this->postJson($this->site.$endpoint, $bad + $tap, $headers)->assertUnprocessable();
    }
    $this->travel(3)->hours();
    $this->postJson($this->site.$endpoint, $tap, $headers)->assertForbidden();
    expect(Operation::where('kind', 'mm_watch_day')->sole()->payload['pages'])->toBe(['Maker signup' => ['views' => 1]]);
});

it('respects privacy and crawler exclusions on page load, signup and an already issued click link', function (array $excluded) {
    $endpoint = ($this->endpoint)();
    $this->withHeaders($excluded);
    $this->get($this->site.'/join/maker')->assertOk()->assertDontSee('data-engagement');
    ($this->issue)('visitor@example.test');
    $this->postJson($this->site.$endpoint, ['event' => (string) Str::uuid(), 'kind' => 'link'], ['Origin' => $this->site])->assertNoContent();
    expect(($this->starts)()->count())->toBe(0)
        ->and(Operation::where('kind', 'mm_watch_day')->sole()->payload['pages'])->toBe(['Maker signup' => ['views' => 1]]);
})->with([
    'DNT' => [['DNT' => '1']], 'global privacy' => [['Sec-GPC' => '1']],
    'bot' => [['User-Agent' => 'ExampleBot']], 'prefetch' => [['Sec-Purpose' => 'prefetch']],
]);

it('omits private paths, previews and operator sessions while capping public catalog detail', function () {
    $this->get($this->site.'/account')->assertOk()->assertDontSee('data-engagement');
    $this->get($this->site.'/join/maker?fixture=1')->assertOk()->assertDontSee('data-engagement');
    $operator = Identity::create(['email' => 'operator@example.test', 'active' => true]);
    config(['marketplace_watch.member_id' => $operator->id]);
    $this->withSession(['marketplace_identity' => $operator->id])->get($this->site.'/seller-fees')->assertOk()->assertDontSee('data-engagement');
    expect(Operation::where('kind', 'mm_watch_day')->sole()->payload['pages'] ?? [])->toBe([]);
    $row = [];
    for ($i = 1; $i <= 260; $i++) {
        $row = NightWatchPages::add($row, 'Product / studio / item-'.$i, 'views');
    }
    $row = NightWatchPages::add($row, 'Maker Plus', 'button');
    expect($row['pages'])->toHaveCount(252)->and($row['pages']['Other catalog pages']['views'])->toBe(10)
        ->and($row['pages']['Maker Plus']['button'])->toBe(1);
});
