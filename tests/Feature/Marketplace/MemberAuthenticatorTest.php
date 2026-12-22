<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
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
    Http::preventStrayRequests();
    Mail::fake();
    $this->withoutVite();
    $this->freezeTime();
    $this->host = 'https://marketsandmakers.test';
    $this->member = Identity::create(['email' => 'member@example.test', 'active' => true]);
    $this->emailSignIn = function (array $destination = []) {
        $token = Str::random(64);
        LoginLink::create(['email' => $this->member->email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);

        return $this->post($this->host.'/account/verify/'.$token, $destination);
    };
    $this->enable = function () {
        ($this->emailSignIn)(['security' => 1])->assertRedirect($this->host.'/account/security');
        $this->post($this->host.'/account/security/enroll')->assertRedirect();
        $secret = Crypt::decryptString(session('marketplace_enrollment.secret'));
        $code = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
        $response = $this->post($this->host.'/account/security/confirm', ['authenticator_code' => $code])->assertOk();

        return [$secret, $code, $response->viewData('codes')];
    };
});

test('ordinary account activity leaves the separate three-link sign-in allowance intact', function () {
    $url = $this->host.'/account/link';
    $data = ['role' => 'maker', 'email' => $this->member->email];
    $this->post($url, $data)->assertRedirect();
    ($this->emailSignIn)();
    $this->post($this->host.'/account/profile', ['name' => 'Returning maker'])->assertRedirect();
    $this->post($this->host.'/account/logout')->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $count = LoginLink::count();
    $limited = $this->post($url, $data)->assertStatus(429)->assertHeader('Retry-After')
        ->assertSeeText('Try again in 10 minutes.')->assertSeeText('Back to sign-in')
        ->assertViewHas('retryUrl', $this->host.'/account?role=maker&access=email');
    expect(LoginLink::count())->toBe($count);
    $this->travel((int) $limited->headers->get('Retry-After') + 1)->seconds();
    $this->post($url, $data)->assertRedirect();
    expect(LoginLink::count())->toBe($count + 1);
});

test('recent email sign-in and a code from the locally rendered authenticator are required for enrollment', function () {
    $this->get($this->host.'/account/security')->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->member->id]);
    $this->get($this->host.'/account/security')->assertOk()->assertSee('Email me a confirmation link');
    $this->post($this->host.'/account/security/enroll')->assertForbidden();
    ($this->emailSignIn)(['security' => 1])->assertRedirect($this->host.'/account/security');
    $this->post($this->host.'/account/security/enroll')->assertRedirect();
    $secret = Crypt::decryptString(session('marketplace_enrollment.secret'));
    $page = $this->get($this->host.'/account/security')->assertOk()->assertSee($secret)->assertSee('data:image/svg+xml;base64,');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
    $this->post($this->host.'/account/security/confirm', ['authenticator_code' => 'bad'])->assertSessionHasErrors('authenticator_code')
        ->assertSessionMissing('_old_input.authenticator_code');
    expect(IdentityFactor::count())->toBe(0);

    $code = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    $response = $this->post($this->host.'/account/security/confirm', ['authenticator_code' => $code])->assertOk()
        ->assertSee('Save your recovery codes')->assertSessionMissing('marketplace_enrollment')->assertSessionHas('marketplace_factor_version', 1);
    $codes = $response->viewData('codes');
    $raw = DB::table('marketplace_identity_factors')->where('identity_id', $this->member->id)->first();
    expect($codes)->toHaveCount(8)->and($raw->secret)->not->toContain($secret)
        ->and($raw->recovery_hashes)->not->toContain($codes[0])->and($raw->recovery_hashes)->toContain(hash('sha256', $codes[0]));
    $this->get($this->host.'/account/security')->assertOk()->assertDontSee($codes[0])->assertDontSee($secret)->assertSee('8 single-use recovery');
    $this->post($this->host.'/account/security/confirm', ['authenticator_code' => $code])->assertStatus(409);
    Http::assertNothingSent();
});

test('member roles complete a second factor before accessing the saved destination', function (string $role, string $landing) {
    [$secret, $used] = ($this->enable)();
    ($this->emailSignIn)(['role' => $role])->assertRedirect($this->host.'/account/challenge')
        ->assertSessionMissing('marketplace_identity')->assertSessionMissing('marketplace_authenticated_at');
    $this->get($this->host.'/account/challenge')->assertOk()->assertSee('Confirm your sign-in');
    $this->get($this->host.'/account/security')->assertForbidden();
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $used])->assertSessionHasErrors('authenticator_code')->assertSessionMissing('marketplace_identity');
    $this->travel(30)->seconds();
    $code = app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $code, 'role' => 'external', 'next' => 'https://unrelated.test'])
        ->assertRedirect($this->host.$landing)->assertSessionHas('marketplace_identity', $this->member->id)->assertSessionMissing('marketplace_challenge');
})->with(['customer' => ['customer', '/account'], 'maker without shop' => ['maker', '/sell'], 'market organizer' => ['market', '/organizer']]);

test('a completed challenge cannot be resumed with another code and a spent recovery code stays spent across sign-ins', function () {
    [, , $codes] = ($this->enable)();
    ($this->emailSignIn)();
    $pending = session('marketplace_challenge');
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertRedirect($this->host.'/account');
    $this->post($this->host.'/account/logout');
    $this->withSession(['marketplace_challenge' => $pending]);
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[1]])->assertForbidden()->assertSessionMissing('marketplace_identity');
    ($this->emailSignIn)();
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertSessionHasErrors('authenticator_code');
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[1]])->assertRedirect($this->host.'/account');
    expect(IdentityFactor::findOrFail($this->member->id)->recovery_hashes)->toHaveCount(6);
});

test('settings changes require fresh sign-in and proof and revoke prior codes, sessions and challenges', function () {
    [, , $codes] = ($this->enable)();
    ($this->emailSignIn)();
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertRedirect();
    $this->travel(11)->minutes();
    $this->post($this->host.'/account/security/disable', ['authenticator_code' => $codes[1]])->assertForbidden();
    ($this->emailSignIn)(['security' => 1]);
    $staleChallenge = session('marketplace_challenge');
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[1]])->assertRedirect($this->host.'/account/security');
    $this->post($this->host.'/account/security/recovery-codes', ['authenticator_code' => 'invalid'])->assertSessionHasErrors('authenticator_code');
    $newCodes = $this->post($this->host.'/account/security/recovery-codes', ['authenticator_code' => $codes[2]])->assertOk()->viewData('codes');
    $this->post($this->host.'/account/security/disable', ['authenticator_code' => $codes[3]])->assertSessionHasErrors('authenticator_code');
    $this->post($this->host.'/account/security/disable', ['authenticator_code' => $newCodes[0]])->assertRedirect($this->host.'/account/security');
    $factor = IdentityFactor::findOrFail($this->member->id);
    expect($factor->version)->toBe(3)->and($factor->secret)->toBeNull()->and($factor->recovery_hashes)->toBeNull();
    $this->withSession(['marketplace_factor_version' => 1])->get($this->host.'/account/security')->assertForbidden()
        ->assertSessionMissing('marketplace_identity');
    $this->withSession(['marketplace_challenge' => $staleChallenge])->post($this->host.'/account/challenge', ['authenticator_code' => $newCodes[1]])->assertForbidden();
    ($this->emailSignIn)()->assertRedirect($this->host.'/account')->assertSessionHas('marketplace_factor_version', 3);
});

test('expired organizer challenges preserve only a safe retry destination without granting access', function () {
    ($this->enable)();
    ($this->emailSignIn)(['role' => 'market', 'claim_market' => '42'])->assertRedirect($this->host.'/account/challenge');
    $this->travel(11)->minutes();
    $this->post($this->host.'/account/challenge', ['next' => 'https://unrelated.test', 'claim_market' => 7])
        ->assertRedirect($this->host.'/account?role=market&claim_market=42')
        ->assertSessionMissing('marketplace_identity')->assertSessionMissing('marketplace_challenge');
    ($this->emailSignIn)(['role' => 'market', 'action' => 'propose'])->assertRedirect($this->host.'/account/challenge');
    $this->travel(11)->minutes();
    $this->get($this->host.'/account/challenge')->assertRedirect($this->host.'/account?role=market&action=propose')
        ->assertSessionMissing('marketplace_identity')->assertSessionMissing('marketplace_challenge');
    $this->assertDatabaseCount('marketplace_market_organizers', 0);
});

test('pending proof expires, honors deactivation and is rate-limited by identity across fresh email links', function () {
    [, , $codes] = ($this->enable)();
    ($this->emailSignIn)(['role' => 'maker']);
    $this->travel(11)->minutes();
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertRedirect($this->host.'/account')
        ->assertSessionHas('_old_input.role', 'maker')
        ->assertSessionMissing('marketplace_identity')->assertSessionMissing('marketplace_challenge');
    ($this->emailSignIn)();
    $this->member->update(['active' => false]);
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertNotFound()->assertSessionMissing('marketplace_identity');
    $this->member->update(['active' => true]);
    $this->travel(61)->seconds();
    foreach (range(1, 8) as $attempt) {
        $this->post($this->host.'/account/challenge', ['authenticator_code' => 'invalid'])->assertSessionHasErrors('authenticator_code');
    }
    ($this->emailSignIn)();
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertStatus(429)->assertSessionMissing('marketplace_identity');
    expect(IdentityFactor::findOrFail($this->member->id)->recovery_hashes)->toHaveCount(8);
});

test('joining from Follow applies once after the second factor and honors the selected workspace', function (string $role, string $landing) {
    [, , $codes] = ($this->enable)();
    $this->post($this->host.'/account/logout');
    $maker = \App\Models\Marketplace\Maker::create(['slug' => 'clay-circle', 'name' => 'Clay Circle', 'city' => 'Greenville', 'story' => 'Handmade pottery.', 'status' => 'approved']);
    $flow = ['role' => $role, 'maker' => $maker->slug, 'follow' => 1];
    $this->get($this->host.'/join?'.http_build_query($flow))->assertOk()->assertSee('Follow Clay Circle');
    $this->post($this->host.'/account/link', ['email' => $this->member->email, ...$flow])->assertRedirect();
    $mail = Mail::sent(\App\Mail\MarketplaceSignInMail::class)->last();
    parse_str(parse_url($mail->signInUrl, PHP_URL_QUERY), $destination);
    $this->get($mail->signInUrl)->assertOk()->assertSee('Sign in and follow');
    $this->post($this->host.parse_url($mail->signInUrl, PHP_URL_PATH), $destination)->assertRedirect($this->host.'/account/challenge');
    expect(DB::table('marketplace_maker_follows')->count())->toBe(0);
    $this->post($this->host.'/account/challenge', ['authenticator_code' => $codes[0]])->assertRedirect($this->host.$landing);
    expect(DB::table('marketplace_maker_follows')->where(['maker_id' => $maker->id, 'identity_id' => $this->member->id])->count())->toBe(1);
})->with([['customer', '/makers/clay-circle'], ['maker', '/sell'], ['market', '/organizer']]);
