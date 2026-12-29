<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->site = 'https://marketsandmakers.test';
    $this->picker = $this->site.'/account/home';
    $this->member = Identity::create(['email' => 'owner@example.test', 'active' => true, 'preferred_workspace' => 'maker']);
    $this->credentials = ['email' => $this->member->email, 'password' => 'fixture password'];
    $this->factor = IdentityFactor::create(['identity_id' => $this->member->id, 'version' => 1, 'password_hash' => Hash::make($this->credentials['password'])]);
    $this->session = ['marketplace_identity' => $this->member->id, 'marketplace_factor_version' => 1];
    $shop = function (string $slug, string $role = 'owner') {
        $maker = Maker::create(['name' => ucfirst($slug).' Studio', 'slug' => $slug, 'city' => 'Easley', 'story' => 'Pottery', 'status' => 'approved']);
        $this->member->memberships()->create(['maker_id' => $maker->id, 'role' => $role, 'active' => true]);

        return $maker;
    };
    $this->first = $shop('pine');
    $this->second = $shop('willow');
    $this->other = $shop('unrelated', 'staff');
    $event = Market::create(['name' => 'Sunday Market', 'slug' => 'sunday', 'status' => 'published', 'address' => 'Market Street',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'created_by' => 1]);
    $this->organizer = MarketOrganizer::create(['market_id' => $event->id, 'identity_id' => $this->member->id,
        'status' => 'approved', 'requested_name' => $event->name]);
    $this->choose = function (string $role, ?int $id = null) {
        $target = match ($role) {
            'maker' => '/maker/'.$id, 'market' => '/organizer', 'customer' => '/stories',
        };
        $response = $this->post($this->picker, array_filter(['role' => $role, 'maker_id' => $id, 'next' => 'https://unrelated.test']))
            ->assertStatus(303)->assertRedirect($this->site.$target);
        $cookie = collect($response->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
        expect($cookie->getDomain())->toBeNull()->and($cookie->getPath())->toBe('/')
            ->and($cookie->isHttpOnly())->toBeTrue()->and($cookie->isSecure())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
            ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addMonth()->timestamp)
            ->and($cookie->getValue())->not->toContain($role.':');
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());

        return $cookie;
    };
    $this->links = function (string $path, string $expected) {
        $response = $this->get($this->site.$path)->assertOk();
        $doc = new DOMDocument;
        $doc->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new DOMXPath($doc))->query('//a[@data-member-home]');
        expect($links->length)->toBeGreaterThan(0);
        foreach ($links as $link) {
            expect(parse_url($link->getAttribute('href'), PHP_URL_PATH) ?: '/')->toBe($expected);
        }
        expect(collect($response->headers->getCookies())->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_')))->toBeFalse();

        return $response;
    };
});

it('opens the same Home from the public and workspace shells without hijacking a direct visit', function () {
    ($this->links)('/shop', '/')->assertDontSee('data-home-switch');
    ($this->links)('/invite', '/')->assertHeader('X-Marketplace-Card', 'public');
    $this->withSession($this->session);
    ($this->links)('/stories', '/account/home')->assertSee('/account/home?first=1', false)->assertDontSee('data-home-switch');
    $this->get($this->site.'/')->assertSee('data-first-home')->assertDontSee('data-home-dialog');
    $this->get($this->site.'/?find=clay')->assertDontSee('data-first-home');
    $this->get($this->picker.'?first=1')->assertOk()->assertSee('data-home-dialog')->assertDontSee('Current Home');
    $this->get($this->site.'/account')->assertSee('Home on this device')->assertSee('data-home-settings');
    $this->get($this->picker)->assertOk()->assertSee('data-home-choice="market"', false)
        ->assertSee('data-home-choice="customer"', false)->assertDontSeeText($this->other->name)->assertDontSee('Current Home');
    ($this->choose)('maker', $this->second->id);
    $home = '/maker/'.$this->second->id;
    ($this->links)('/invite', $home)->assertHeader('X-Marketplace-Card', 'personalized');
    foreach (['/', '/?find=clay', '/?feed=following', '/stories', '/watch', '/account', '/organizer', '/maker/'.$this->first->id.'?tab=orders'] as $page) {
        ($this->links)($page, $home)->assertDontSee('data-home-switch')->assertDontSee('data-first-home');
    }
    $this->get($this->picker.'?first=1')->assertRedirect($this->site.$home);
    ($this->links)('/makers/pine?visitor=1', '/')->assertDontSee('data-home-switch')->assertDontSee($home);
    ($this->links)('/account/home?role=market', $home)->assertSee('Current Home');
    ($this->choose)('market');
    ($this->links)('/maker/'.$this->first->id, '/organizer')->assertSee('data-home-community');
    ($this->links)('/organizer', '/organizer')->assertSee('data-home-community');
    ($this->choose)('customer');
    ($this->links)('/shop', '/stories');
    expect($this->member->fresh()->preferred_workspace)->toBe('maker');
    Http::assertNothingSent();
});

it('uses the choice only on this browser and member, even after signing out', function () {
    $this->withSession($this->session);
    $cookie = ($this->choose)('maker', $this->second->id);
    $this->post($this->site.'/account/logout')->assertRedirect('/');
    ($this->links)('/shop', '/')->assertDontSeeText($this->second->name);
    $this->post($this->site.'/account/password', $this->credentials)->assertRedirect($this->site.'/maker/'.$this->second->id);
    $this->post($this->site.'/account/logout');
    $other = Identity::create(['email' => 'another@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id]);
    ($this->links)('/account', '/stories')->assertDontSeeText($this->second->name);
    $another = ($this->choose)('customer');
    expect($another->getName())->not->toBe($cookie->getName());
    $this->withSession($this->session);
    ($this->links)('/account', '/maker/'.$this->second->id);
    $this->withUnencryptedCookie($cookie->getName(), 'maker:'.$this->first->id);
    ($this->links)('/account', '/account/home');
    $this->withUnencryptedCookie($cookie->getName(), '');
    ($this->links)('/account', '/account/home');
});

it('keeps two independently signed-in devices on their chosen Home even when one role is revoked', function () {
    $session = 'markets-and-makers-session';
    $signIn = function () use ($session) {
        // Use fresh encrypted session cookies for both devices. Only the credentials are shared.
        $this->flushSession()->withUnencryptedCookie($session, '');
        $response = $this->post($this->site.'/account/password', $this->credentials)->assertRedirect();

        return collect($response->headers->getCookies())->sole(fn ($cookie) => $cookie->getName() === $session);
    };
    $desktop = $signIn();
    $this->withUnencryptedCookie($session, $desktop->getValue());
    $shop = ($this->choose)('maker', $this->first->id);
    $this->withUnencryptedCookie($shop->getName(), '');
    $phone = $signIn();
    $this->withUnencryptedCookie($session, $phone->getValue());
    $events = ($this->choose)('market');
    $switch = function ($sessionCookie, $homeCookie) {
        $this->flushSession();
        foreach ([$sessionCookie, $homeCookie] as $cookie) {
            $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        }
    };
    ($this->links)('/watch', '/organizer');
    $switch($desktop, $shop);
    ($this->links)('/stories', '/maker/'.$this->first->id);
    $shop = ($this->choose)('maker', $this->second->id);
    $switch($phone, $events);
    ($this->links)('/watch', '/organizer');
    $this->second->memberships()->update(['active' => false]);
    $switch($desktop, $shop);
    ($this->links)('/account/home', '/account/home')->assertDontSeeText($this->second->name);
    $this->post($this->site.'/account/logout')->assertRedirect('/');
    $switch($phone, $events);
    ($this->links)('/watch', '/organizer');
});

it('rechecks access after a second factor and never offers revoked or staff-only workspaces', function () {
    $this->withSession($this->session);
    ($this->choose)('market');
    $this->post($this->site.'/account/logout');
    $this->factor->update(['secret' => 'fixture', 'recovery_hashes' => [hash('sha256', 'sample-recovery')]]);
    $this->post($this->site.'/account/password', $this->credentials)->assertRedirect($this->site.'/account/challenge');
    $this->organizer->update(['status' => 'revoked']);
    $this->post($this->site.'/account/challenge', ['authenticator_code' => 'sample-recovery'])->assertRedirect($this->site.'/maker/switch');
    $this->get($this->picker)->assertDontSee('data-home-choice="market"', false);
    $this->get($this->site.'/organizer/markets/'.$this->organizer->market_id.'/vendors?filter=unpaid')
        ->assertNotFound()->assertSee('href="/account/home"', false)->assertDontSeeText('Sunday Market');
    $this->post($this->picker, ['role' => 'market'])->assertForbidden();
    $this->post($this->picker, ['role' => 'maker', 'maker_id' => $this->other->id])->assertForbidden();
    ($this->choose)('maker', $this->first->id);
    $this->first->memberships()->update(['active' => false]);
    $this->get($this->site.'/maker/'.$this->first->id.'?tab=orders')
        ->assertForbidden()->assertSee('href="/account/home"', false)->assertDontSeeText($this->first->name);
    ($this->links)('/account/home', '/account/home')->assertDontSeeText($this->first->name);
    $this->post($this->picker, ['role' => 'maker', 'maker_id' => $this->first->id])->assertForbidden();
    $this->second->memberships()->update(['active' => false]);
    ($this->links)('/shop', '/stories')->assertDontSee('data-home-switch');
    $this->factor->update(['version' => 2]);
    $this->post($this->picker, ['role' => 'customer'])->assertForbidden()->assertSessionMissing('marketplace_identity')
        ->assertSee('href="/account"', false);
});

it('honors normal email and password returns and gives explicit destinations priority', function () {
    $this->withSession($this->session);
    ($this->choose)('market');
    $this->post($this->site.'/account/logout');
    $this->post($this->site.'/account/link', ['entry' => 'signin', 'email' => $this->member->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($this->site.'/organizer');
    $this->post($this->site.'/account/logout');
    $this->post($this->site.'/account/password', $this->credentials + ['role' => 'customer', 'return_to' => 'bag'])->assertRedirect($this->site.'/cart');
    ($this->links)('/shop', '/organizer');
    ($this->choose)('customer');
    $this->post($this->site.'/account/logout');
    $this->post($this->site.'/account/password', $this->credentials)->assertRedirect($this->site.'/stories');
});

it('requires a deliberate CSRF-protected switch by the current member', function () {
    $this->get($this->picker)->assertForbidden();
    $this->post($this->picker, ['role' => 'customer'])->assertForbidden();
    $this->withSession($this->session);
    $this->post($this->picker, ['role' => 'customer'], ['Sec-Purpose' => 'prefetch;prerender'])->assertForbidden();
    $this->post($this->picker.'?visitor=1', ['role' => 'customer'])->assertForbidden();
    $this->post($this->picker.'?preview=1', ['role' => 'customer'])->assertForbidden();
    $this->postJson($this->picker, ['role' => 'maker'])->assertUnprocessable();
    $this->postJson($this->picker, ['role' => 'customer', 'maker_id' => $this->first->id])->assertUnprocessable();
    $this->app->instance(ValidateCsrfToken::class, new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->postJson($this->picker, ['role' => 'customer'])->assertStatus(419);
    $this->post($this->picker, ['_token' => session()->token(), 'role' => 'customer'])->assertRedirect($this->site.'/stories');
});

it('lets a new maker choose setup until their shop exists, while shoppers go straight to Community', function () {
    $maker = Identity::create(['email' => 'new-setup@example.test', 'active' => true, 'preferred_workspace' => 'maker']);
    $this->withSession(['marketplace_identity' => $maker->id]);
    ($this->links)('/sell', '/account/home')->assertDontSee('data-home-switch');
    $this->get($this->picker)->assertOk()->assertSee('data-home-choice="setup"', false)->assertDontSee('data-home-choice="market"', false);
    $response = $this->post($this->picker, ['role' => 'setup'])->assertRedirect($this->site.'/sell');
    $cookie = collect($response->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    ($this->links)('/stories', '/sell');
    $maker->memberships()->create(['maker_id' => $this->first->id, 'role' => 'owner', 'active' => true]);
    ($this->links)('/stories', '/maker/'.$this->first->id);
    $this->post($this->picker, ['role' => 'setup'])->assertForbidden();

    $shopper = Identity::create(['email' => 'shopper-only@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $shopper->id]);
    ($this->links)('/account', '/stories')->assertDontSee('data-home-settings')->assertDontSee('data-first-home');
    $this->get($this->picker.'?first=1')->assertRedirect($this->site.'/stories');
    $this->post($this->picker, ['role' => 'setup'])->assertForbidden();
});

test('browsing exposes only authorized maker destinations and never silently picks between shops', function () {
    $this->withSession($this->session);
    $this->get($this->site.'/account/favorites')->assertOk()
        ->assertSee('href="'.route('marketplace.public.maker.switch').'" class="mm-workspace-jump"', false);
    ($this->choose)('maker', $this->second->id);
    $selected = $this->site.'/maker/'.$this->second->id;
    foreach (['/stories', '/shop', '/account', '/account/favorites'] as $url) {
        $this->get($this->site.$url)->assertOk()
            ->assertSee('href="'.$selected.'" class="mm-workspace-jump"', false)
            ->assertSee('href="'.$selected.'" class="mm-phone-workspace"', false);
    }
    $this->get($this->site.'/account')->assertSee($selected.'?tab=products')->assertSee('Switch shops')
        ->assertSee('Organizer workspace')->assertDontSee($this->site.'/maker/'.$this->other->id.'?tab=products');
    $this->member->memberships()->where('maker_id', $this->second->id)->update(['active' => false]);
    $this->get($this->site.'/account')->assertOk()->assertDontSee($selected.'?tab=orders')
        ->assertSee($this->site.'/maker/'.$this->first->id.'?tab=orders');
    $this->member->memberships()->where('role', 'owner')->update(['active' => false]);
    $this->get($this->site.'/account')->assertOk()->assertDontSee('mm-workspace-jump')
        ->assertDontSee('mm-phone-workspace')->assertSee('Set up a maker shop');
});
