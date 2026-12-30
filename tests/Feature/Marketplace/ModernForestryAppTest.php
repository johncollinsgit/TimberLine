<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->url = 'https://marketsandmakers.test/modern-forestry/app';
    $this->shop = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji',
        'city' => 'Powdersville', 'status' => 'approved', 'story' => 'Soy candles']);
    $this->member = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->membership = $this->member->memberships()->create(['maker_id' => $this->shop->id, 'role' => 'owner', 'active' => true]);
});

it('installs a separate maker app with working public links and private tools for the owner', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $guest = $this->get($this->url)->assertOk()
        ->assertSee('modern-forestry.webmanifest')->assertSee('Add to Home Screen')
        ->assertSee('data-device="ios"', false)->assertSee('data-device="android"', false)
        ->assertSee('/makers/modern-forestry-nmeiji?section=products')->assertSee('/makers/modern-forestry-nmeiji?section=markets')
        ->assertSee('/watch?format=short&maker=modern-forestry-nmeiji')->assertSee('/invite/booth/'.$this->shop->id)
        ->assertSee('/account?role=maker&maker=modern-forestry-nmeiji')
        ->assertSee('/account?access=email&role=maker&maker=modern-forestry-nmeiji')
        ->assertSee('/account?access=reset&role=maker&maker=modern-forestry-nmeiji')
        ->assertDontSee('/maker/'.$this->shop->id)->assertDontSee($this->member->email);
    $owner = $this->withSession(['marketplace_identity' => $this->member->id])->get($this->url)
        ->assertOk()->assertSee('Maker dashboard')
        ->assertSee('Add to Home Screen')->assertDontSee('Maker sign in')->assertDontSee($this->member->email);
    foreach ([$guest, $owner] as $response) {
        expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    }
    foreach (['?tab=orders', '/event-pickup', '/stats', '/studio', '/upcoming-markets', '/closeout'] as $path) {
        $owner->assertSee('/maker/'.$this->shop->id.$path);
    }
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $output = storage_path('framework/testing/marketplace-console');
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/forestry.html', $guest->getContent());
        file_put_contents($output.'/forestry-owner.html', $owner->getContent());
    }
    $manifest = File::json(public_path('images/marketplace/modern-forestry.webmanifest'));
    expect($manifest['id'])->toBe('/modern-forestry/app')->and($manifest['start_url'])->toBe('/modern-forestry/app')
        ->and($manifest['display'])->toBe('standalone');
    foreach ($manifest['icons'] as $icon) {
        expect(public_path('images/marketplace/'.$icon['src']))->toBeFile();
    }
    $this->get('https://app.theeverbranch.test/modern-forestry/app')->assertNotFound();
});

it('opens the shortcuts in the marketplace and checks ownership at each workspace destination', function () {
    $site = 'https://marketsandmakers.test';
    $profile = $site.'/makers/'.$this->shop->slug;
    foreach ([$profile, $profile.'?section=products', $profile.'?section=markets',
        $site.'/watch?format=short&maker='.$this->shop->slug, $site.'/invite/booth/'.$this->shop->id] as $url) {
        $this->get($url)->assertOk();
    }
    foreach (['', 'access=email&', 'access=reset&'] as $mode) {
        $this->get($site.'/account?'.$mode.'role=maker&maker='.$this->shop->slug)->assertOk()
            ->assertSee('name="maker" value="'.$this->shop->slug.'"', false)->assertSee('name="role" value="maker"', false);
    }
    $desk = $site.'/maker/'.$this->shop->id;
    $tools = ['', '?tab=more', '/event-pickup', '/stats', '/studio', '/upcoming-markets', '/closeout'];
    foreach ($tools as $path) {
        $this->get($desk.$path)->assertForbidden();
    }
    $this->withSession(['marketplace_identity' => $this->member->id]);
    foreach ($tools as $path) {
        $response = $this->get($desk.$path)->assertOk();
        if ($path === '' || $path === '?tab=more') {
            $response->assertSee($this->url);
        }
    }
});

it('keeps the requested shop for verified email, password setup and returning multi-shop owners', function () {
    Mail::fake();
    foreach (range(1, 4) as $n) {
        $other = Maker::create(['name' => 'Shop '.$n, 'slug' => 'other-'.$n, 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Soap']);
        $this->member->memberships()->create(['maker_id' => $other->id, 'role' => 'owner', 'active' => true]);
    }
    $site = 'https://marketsandmakers.test';
    $account = $site.'/account';
    $workspace = $site.'/maker/'.$this->shop->id;
    $intent = ['role' => 'maker', 'maker' => $this->shop->slug];
    $input = [...$intent, 'entry' => 'signin', 'email' => $this->member->email];
    $password = 'a fixture password';
    foreach ([false, true] as $reset) {
        $this->post($account.'/link', [...$input, 'password_setup' => $reset])
            ->assertRedirect($account.'?'.http_build_query($intent))->assertSessionMissing('marketplace_identity');
        $url = Mail::sent(MarketplaceSignInMail::class)->last()->signInUrl;
        parse_str(parse_url($url, PHP_URL_QUERY), $fields);
        expect($fields)->toMatchArray($intent);
        $this->get($url)->assertOk()->assertSee('name="maker" value="'.$this->shop->slug.'"', false);
        $this->post(strtok($url, '?'), $fields)->assertRedirect($reset ? $account.'/set-password' : $workspace);
        if ($reset) {
            $this->post($account.'/set-password', ['password' => $password, 'password_confirmation' => $password])->assertRedirect($workspace);
        }
        $this->post($account.'/logout');
    }
    $this->post($account.'/password', [...$input, 'password' => $password])->assertRedirect($workspace);
    $this->post($account.'/logout');
    $this->membership->update(['active' => false]);
    $this->post($account.'/password', [...$input, 'password' => $password])->assertRedirect($site.'/maker/switch');
    $this->get($workspace)->assertForbidden();
});

it('keeps a non-owner who requests Modern Forestry in their own eligible workspace', function () {
    Mail::fake();
    $visitor = Identity::create(['email' => 'other-owner@example.test', 'active' => true]);
    $other = Maker::create(['name' => 'Shop', 'slug' => 'another-shop', 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Soap']);
    $visitor->memberships()->create(['maker_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $site = 'https://marketsandmakers.test';
    $this->post($site.'/account/link', ['role' => 'maker', 'maker' => $this->shop->slug, 'entry' => 'signin', 'email' => $visitor->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)->assertRedirect($site.'/maker/'.$other->id);
    $this->get($site.'/maker/'.$this->shop->id)->assertForbidden();
});

it('keeps workspace links private for visitors, other shops, revoked owners and expired sessions', function () {
    $visitor = Identity::create(['email' => 'visitor@example.test', 'active' => true]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'another-maker', 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Soap']);
    $visitor->memberships()->create(['maker_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $visitor->id])->get($this->url.'?owner=1')
        ->assertOk()->assertSee('My account')->assertDontSee('Maker dashboard')->assertDontSee('/maker/'.$this->shop->id);
    $this->membership->update(['active' => false]);
    $this->withSession(['marketplace_identity' => $this->member->id])->get($this->url)
        ->assertOk()->assertDontSee('Maker dashboard');
    $this->membership->update(['active' => true]);
    IdentityFactor::create(['identity_id' => $this->member->id, 'version' => 2]);
    $this->withSession(['marketplace_identity' => $this->member->id, 'marketplace_factor_version' => 1])->get($this->url)
        ->assertOk()->assertSee('Maker sign in')->assertDontSee('Maker dashboard')->assertSessionMissing('marketplace_identity');
    $this->shop->update(['status' => 'pending']);
    $this->get($this->url)->assertNotFound();
});

it('remembers only an explicit choice in the private photo picker and rechecks revoked access', function () {
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
    }
    $site = 'https://marketsandmakers.test';
    $account = $site.'/account';
    $switch = $site.'/maker/switch';
    $forestry = $site.'/maker/'.$this->shop->id;
    $credentials = ['email' => $this->member->email, 'password' => 'fixture password'];
    IdentityFactor::create(['identity_id' => $this->member->id, 'password_hash' => Hash::make($credentials['password']), 'version' => 1]);

    $this->get($switch)->assertForbidden();
    foreach (['Valley Soap', 'Cedar Barn', 'Other Owner'] as $name) {
        $shop = Maker::create(['name' => $name, 'slug' => Str::slug($name), 'city' => 'Easley', 'status' => 'approved', 'story' => 'Handmade']);
        $memberships[$name] = $this->member->memberships()->create([
            'maker_id' => $shop->id, 'role' => $name === 'Other Owner' ? 'staff' : 'owner', 'active' => true,
        ]);
    }

    cache()->forever('mm-last-shop:'.$this->member->id, $this->shop->id);
    $this->post($account.'/password', $credentials)->assertRedirect($switch);
    $this->get($account)->assertOk()->assertSee($switch)->assertSee('Switch shops');
    $picker = $this->get($switch)->assertOk()->assertSee('Choose your shop')
        ->assertSee('/modern-forestry-story-cover.webp')->assertSee($forestry)
        ->assertSeeText('Valley Soap')->assertSeeText('Cedar Barn')->assertDontSeeText('Other Owner')
        ->assertDontSee('Current Home')->assertDontSee($this->member->email);
    expect($picker->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $picker->assertSee($site.'/sell?start=another');
    $adding = $this->get($site.'/sell?start=another')->assertOk()
        ->assertSee('data-maker-guide="website"', false)
        ->assertSee('data-guide-go="shops"', false)
        ->assertDontSee('class="maker-guide maker-quick-start"', false);
    expect($adding->getContent())->toMatch('/data-guide-step="shops"\s+hidden\b/');
    $this->get($site.'/sell')->assertOk()->assertSee('data-maker-guide="shops"', false);

    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $output = storage_path('framework/testing/marketplace-console');
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/maker-switch.html', $picker->getContent());
        file_put_contents($output.'/maker-signup.html', $this->get($site.'/sell')->assertOk()->getContent());
    }

    $valley = $site.'/maker/'.$memberships['Valley Soap']->maker_id;
    $this->get($valley)->assertOk();
    $this->get($switch)->assertDontSee('Current Home');
    $choice = $this->post($account.'/home', ['role' => 'maker', 'maker_id' => $memberships['Valley Soap']->maker_id])
        ->assertStatus(303)->assertRedirect($valley);
    $cookie = collect($choice->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    $this->get($forestry, ['Sec-Purpose' => 'prefetch'])->assertOk();
    $this->get($site.'/maker/'.$memberships['Other Owner']->maker_id)->assertForbidden();
    $this->get($switch)->assertSeeInOrder(['Current Home', 'Valley Soap']);
    $this->get($account)->assertSee($valley);
    $this->post($account.'/logout');
    $this->post($account.'/password', $credentials)->assertRedirect($valley);
    $this->post($account.'/logout');
    $this->post($account.'/password', [...$credentials, 'role' => 'maker', 'maker' => $this->shop->slug])->assertRedirect($forestry);
    $this->get($forestry)->assertOk();
    $this->post($account.'/logout');
    $this->post($account.'/password', $credentials)->assertRedirect($valley);
    $this->post($account.'/logout');
    $memberships['Valley Soap']->update(['active' => false]);
    $this->post($account.'/password', $credentials)->assertRedirect($switch);
    $this->get($switch)->assertDontSeeText('Valley Soap')->assertDontSee('Current Home');
    $this->get($valley)->assertForbidden();
    expect(cache()->get('mm-last-shop:'.$this->member->id))->toBe($this->shop->id);
});

it('keeps fee details behind a link and accepts a profile with no catalog', function () {
    $site = 'https://marketsandmakers.test';
    $this->get($site.'/sell')->assertOk()->assertSee('Become a Maker')->assertSee('Free to list.')
        ->assertSee('/seller-fees')->assertSeeInOrder(['data-guide-step="fees" hidden', '10%'], false)->assertDontSee('data-eb-volume');
    $new = Identity::create(['email' => 'new@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $new->id])->get($site.'/maker/switch')->assertRedirect($site.'/sell');
    $this->get($site.'/sell')->assertOk()->assertSee('Enter details by hand')
        ->assertSee('Fill from my website')->assertSee('Our community promise')
        ->assertSeeInOrder(['data-guide-step="fees" hidden', '10%'], false)->assertDontSee('data-eb-volume')->assertDontSee('Watch shorts');
    $data = ['name' => 'Blue Glass', 'city' => 'Easley', 'story' => 'Fused glass magnets.'];
    $this->post($site.'/sell', $data)->assertSessionHasErrors('maker_promise');
    $response = $this->post($site.'/sell', [...$data, 'maker_promise' => 1]);
    $shop = $new->memberships()->sole()->maker;
    $response->assertRedirect($site.'/maker/'.$shop->id.'/launch');
    expect($shop->status)->toBe('pending')->and($shop->listings()->count())->toBe(0);
    $this->get($site.'/maker/switch')->assertOk()->assertSeeText('Blue Glass')->assertSeeText('In review')->assertDontSeeText('Modern Forestry');
});

it('resumes just the requested shop and order after the owner signs back in', function () {
    Mail::fake();
    $site = 'https://marketsandmakers.test';
    $order = $site.'/maker/'.$this->shop->id.'?tab=orders&detail=line-24';
    $this->get($order.'&return_to=https%3A%2F%2Felsewhere.example.test&action=collected')
        ->assertRedirect($site.'/account?role=maker')
        ->assertSessionHas('status', 'Sign in to return to your orders.')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->post($site.'/account/link', ['role' => 'maker', 'entry' => 'signin', 'email' => $this->member->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)
        ->assertRedirect($order)->assertSessionMissing('mm_maker_orders_return');
    $this->get($order)->assertOk();
});

it('resumes orders after password login and drops any unsupported destination', function () {
    $site = 'https://marketsandmakers.test';
    $desk = $site.'/maker/'.$this->shop->id;
    $credentials = ['role' => 'maker', 'email' => $this->member->email, 'password' => 'fixture password'];
    IdentityFactor::create(['identity_id' => $this->member->id, 'password_hash' => Hash::make($credentials['password']), 'version' => 1]);
    $this->get($desk.'?tab=orders&detail=other&next=%2F%2Felsewhere.example.test')
        ->assertRedirect($site.'/account?role=maker');
    $this->post($site.'/account/password', $credentials)
        ->assertRedirect($desk.'?tab=orders')->assertSessionMissing('mm_maker_orders_return');
});

it('requires current ownership to resume a dashboard and keeps other accounts out', function () {
    Mail::fake();
    $site = 'https://marketsandmakers.test';
    $order = $site.'/maker/'.$this->shop->id.'?tab=orders&detail=line-24';
    $this->getJson($order)->assertForbidden()->assertSessionMissing('mm_maker_orders_return');
    $this->get($order, ['Purpose' => 'prefetch'])->assertForbidden()->assertSessionMissing('mm_maker_orders_return');
    $this->get($order)->assertRedirect($site.'/account?role=maker');
    $this->post($site.'/account/link', ['role' => 'maker', 'entry' => 'signin', 'email' => $this->member->email]);
    $this->membership->update(['active' => false]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)
        ->assertRedirect($site.'/account')->assertSessionMissing('mm_maker_orders_return');
    $this->get($order)->assertForbidden();
});

it('discards a stale maker order destination before a later sign-in', function () {
    Mail::fake();
    $site = 'https://marketsandmakers.test';
    $desk = $site.'/maker/'.$this->shop->id;
    $this->get($desk.'?tab=orders&detail=line-24')->assertRedirect($site.'/account?role=maker');
    $this->travel(16)->minutes();
    $this->post($site.'/account/link', ['role' => 'maker', 'entry' => 'signin', 'email' => $this->member->email]);
    $this->post(Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl)
        ->assertRedirect($desk)->assertSessionMissing('mm_maker_orders_return');
});
