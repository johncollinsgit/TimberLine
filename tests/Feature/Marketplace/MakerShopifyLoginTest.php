<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\EvergroveChannelInstallation;
use Firebase\JWT\JWT;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->site = 'https://marketsandmakers.test';
    $this->admin = 'https://app.theeverbranch.test';
    $this->channel = $this->admin.'/integrations/markets-and-makers/channel/sign-in';
    $this->store = 'juniper-clay.myshopify.com';
    $this->person = ['id' => 451, 'account_owner' => true, 'email_verified' => true, 'collaborator' => false, 'email' => 'maker@example.test'];
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.profile' => 'markets',
        'marketplace.basket_design_preview' => true, 'marketplace.checkout_provider' => 'everbranch',
        'evergrove_channel.client_id' => 'fixture-client', 'evergrove_channel.client_secret' => str_repeat('fixture', 6),
        'app.url' => $this->admin, 'services.google.client_id' => 'fixture', 'services.google.client_secret' => 'fixture',
        'marketplace.google' => ['direct' => false], 'services.google.redirect' => $this->admin.'/auth/google/callback',
        'marketplace.studio_meta.id' => 'fixture', 'marketplace.studio_meta.secret' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    App\Models\Marketplace\Store::create(['tenant_id' => App\Models\Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake(['https://'.$this->store.'/admin/oauth/access_token' => function ($req) {
        expect($req['requested_token_type'])->toBe('urn:shopify:params:oauth:token-type:online-access-token');

        return Http::response(['access_token' => 'fixture-private', 'expires_in' => 3600, 'associated_user' => $this->person]);
    }]);
    $this->withoutVite();
    $this->token = JWT::encode(['iss' => 'https://'.$this->store.'/admin', 'dest' => 'https://'.$this->store,
        'aud' => 'fixture-client', 'sub' => '451', 'nbf' => time() - 1, 'iat' => time() - 1, 'exp' => time() + 59],
        config('evergrove_channel.client_secret'), 'HS256');
    $this->launch = function () {
        $this->post($this->site.'/account/shopify', ['entry' => 'signup'])->assertRedirect('https://admin.shopify.com/oauth/install?client_id=fixture-client');
        $response = $this->postJson($this->channel, [], ['Authorization' => 'Bearer '.$this->token])->assertOk()
            ->assertDontSee('fixture-private')->assertDontSee('maker@example.test');
        [$url, $proof] = explode('#', $response->json('url'));
        $this->get($url)->assertOk()->assertSee('data-shopify-login', false)->assertSee($this->store)->assertDontSee($proof);

        return [$url, $proof];
    };
});

it('offers one email signup while retaining existing member access and invitations', function () {
    config(['marketplace.maker_provider_signup' => false, 'marketplace.applications' => true]);
    foreach (['/join/maker?market=42', '/join/maker?via=invite', '/sell'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertSee('name="email"', false)
            ->assertDontSee('/account/shopify')->assertDontSee('social-login-google')->assertDontSee('social-login-facebook');
    }
    $this->get($this->site.'/join/maker?market=42')->assertSee('name="market" value="42"', false)
        ->assertSee('No listing fees')->assertSee('Social media without the drama')->assertSee('$8/month')
        ->assertSee('$43.25')->assertSee('/demo/soap')->assertSee('Continue with email');
    $this->get($this->site.'/account?role=maker')->assertSee('social-login-google')->assertSee('name="email"', false);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

it('shows the maker providers in order and keeps unrelated logins unchanged when enabled', function () {
    config(['marketplace.maker_provider_signup' => true]);
    foreach (['/join/maker', '/join/maker?via=invite', '/account?role=maker', '/sell'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertSeeInOrder(['/account/shopify', 'shopify-logo.svg', 'social-login-facebook', 'social-login-google', 'name="email"'], false)
            ->assertDontSee('More ways to sign in');
    }
    foreach (['/account', '/join/shopper', '/join/organizer', '/account?role=maker&access=reset'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertDontSee('/account/shopify');
    }
    config(['evergrove_channel.client_secret' => null]);
    $this->get($this->site.'/join/maker')->assertDontSee('/account/shopify')->assertSee('Sign up with Facebook');
    $this->post($this->site.'/account/shopify', ['entry' => 'signup'])->assertSessionHasErrors('store');
});

it('keeps a configured but unavailable Shopify install out of public signup and accepts no stale start', function () {
    config(['evergrove_channel.public_install' => false, 'marketplace.maker_provider_signup' => true]);
    expect(app(EvergroveChannelInstallation::class)->enabled())->toBeTrue();
    foreach (['/join/maker', '/join/maker?via=invite', '/account?role=maker', '/sell'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertDontSee('/account/shopify')
            ->assertSee('social-login-google')->assertSee('name="email"', false);
    }
    $this->from($this->site.'/join/maker')->post($this->site.'/account/shopify', ['entry' => 'signup'])
        ->assertRedirect($this->site.'/join/maker')->assertSessionHasErrors('store')
        ->assertSessionMissing('mm_shopify_signin');
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

it('binds only after mailbox proof, then returns the same owner to the correct private catalog', function () {
    [$url, $proof] = ($this->launch)();
    $this->post($url.'/login', ['proof' => $proof, 'email' => 'other@example.test'])->assertRedirect()->assertSessionMissing('marketplace_identity');
    expect(DB::table('marketplace_social_logins')->count())->toBe(0);
    $mail = Mail::sent(MarketplaceSignInMail::class)->sole();
    expect($mail->hasTo('maker@example.test'))->toBeTrue();
    $this->get($mail->signInUrl)->assertOk()->assertSee('Connect Shopify and sign in');
    $this->post($mail->signInUrl)->assertRedirect($url);
    $this->get($url)->assertRedirect($this->site.'/sell');
    $this->get($this->site.'/sell')->assertSee($this->store)->assertSee('Apply and link Shopify');
    $owner = Identity::where('email', 'maker@example.test')->sole();
    $this->assertDatabaseHas('marketplace_social_logins', ['identity_id' => $owner->id, 'provider' => 'shopify']);
    $shop = Maker::create(['name' => 'Juniper Clay', 'slug' => 'juniper-clay', 'status' => 'pending', 'city' => 'Easley', 'story' => 'Cups']);
    $shop->memberships()->create(['identity_id' => $owner->id, 'active' => true, 'role' => 'owner']);
    $this->post($url, ['maker_id' => $shop->id, 'accept' => 1, 'data_agreement' => 1, 'agreement_store' => $this->store,
        'agreement_digest' => ChannelAgreement::digest()])->assertRedirect()->assertSessionHasNoErrors();
    $row = Operation::where('kind', 'mm_direct_store_install')->where('subject_id', $shop->id)->sole();
    $row->update(['status' => 'preview', 'payload' => [...$row->payload, 'installed_at' => now()->timestamp]]);
    $this->post($this->site.'/account/logout');
    [$return, $key] = ($this->launch)();
    $this->post($return.'/login', ['proof' => $key])->assertRedirect($return)->assertSessionHas('marketplace_identity', $owner->id);
    $this->get($return)->assertRedirect($this->site.'/maker/'.$shop->id.'/bring?store='.$row->id);
    Mail::assertSentCount(1);
    expect(app(EvergroveChannelInstallation::class)->picker($this->store, $owner->id + 1))->toBeNull()
        ->and(app(EvergroveChannelInstallation::class)->consumeLogin(basename($return), $key))->toBeNull();
    $this->post($this->site.'/account/logout');
    IdentityFactor::create(['identity_id' => $owner->id, 'secret' => 'fixture-secret', 'version' => 1]);
    [$challenge, $new] = ($this->launch)();
    $this->post($challenge.'/login', ['proof' => $new])->assertRedirect($this->site.'/account/challenge')->assertSessionMissing('marketplace_identity');
});

it('rejects invalid Shopify ownership or an unverified user', function (array $change) {
    $this->person = [...$this->person, ...$change];
    $this->postJson($this->channel, [], ['Authorization' => 'Bearer '.$this->token])->assertForbidden();
    Mail::assertNothingSent();
})->with([[['id' => 452]], [['account_owner' => false]], [['email_verified' => false]], [['collaborator' => true]]]);

it('does not allow a catalog link, expired proof or an uninitiated session to authorize sign-in', function () {
    $this->postJson($this->channel, [], ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
    Http::assertNothingSent();
    [$url,$proof] = ($this->launch)();
    $this->post($url.'/login', ['proof' => str_repeat('x', 64)])->assertSessionHasErrors('store');
    $this->flushSession();
    $this->get($url)->assertDontSee('data-shopify-login');
    $this->post($url.'/login', ['proof' => $proof])->assertSessionHasErrors('store');
    $this->post($this->site.'/account/shopify', ['entry' => 'signin']);
    $this->get($url);
    $this->travel(3)->minutes();
    $this->post($url.'/login', ['proof' => $proof])->assertSessionHasErrors('store');
    Mail::assertNothingSent();
    expect(DB::table('marketplace_social_logins')->count())->toBe(0);
});
