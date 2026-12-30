<?php

use App\Models\MobileAuthorizationCode;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Support\Auth\CollinsField;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    $this->crew = Tenant::create(['name' => 'Test crew', 'slug' => 'collins-electric']);
    $this->second = Tenant::create(['name' => 'Other company', 'slug' => 'other-company']);
    foreach ([$this->crew, $this->second] as $tenant) {
        TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
        TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => 'field_service', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'entitlement_source' => 'test']);
    }
    $this->member = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'password' => bcrypt('local-password')]);
    $this->member->tenants()->attach([$this->crew->id, $this->second->id], ['role' => 'member', 'membership_active' => true]);
    $this->credentials = ['email' => $this->member->email, 'password' => 'local-password'];
    $this->withHeaders(['X-Everbranch-Field-Web' => 'collins-electric', 'Origin' => 'http://localhost']);
});

it('issues a separate company cookie and keeps a multi-workspace member inside Collins', function () {
    $login = $this->postJson('/api/mobile/v1/auth/password', $this->credentials)->assertOk()->assertJsonPath('access_token', 'field-cookie-session');
    $cookie = collect($login->headers->getCookies())->sole();
    expect($cookie->getName())->toBe('everbranch_collins_field_session')->and($cookie->isHttpOnly())->toBeTrue()->and($cookie->isSecure())->toBeTrue();
    $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    $this->getJson('/api/mobile/v1/workspaces')->assertOk()->assertJsonCount(1, 'workspaces')
        ->assertJsonPath('workspaces.0.slug', 'collins-electric')->assertJsonPath('landlord_access', false);
    $this->getJson('/api/mobile/v1/workspaces/collins-electric/field-service/web/job-order')->assertOk();
    $this->getJson('/api/mobile/v1/workspaces/other-company/field-service/web/job-order')->assertNotFound();
    $this->getJson('/api/mobile/v1/landlord/bootstrap')->assertNotFound();
    Auth::forgetGuards();
    $this->withHeader('X-Everbranch-Field-Web', '1')->getJson('/api/mobile/v1/workspaces')->assertUnauthorized();
    $this->withHeader('X-Everbranch-Field-Web', 'collins-electric')->postJson('/api/mobile/v1/auth/logout')->assertOk();
    expect($this->member->tokens()->count())->toBe(0);
    expect(CollinsField::dashboardUrl($this->second))->toBe(url('/field/'));
});

it('rejects an inactive company membership while keeping shared Field available to another company', function () {
    $this->member->tenants()->updateExistingPivot($this->crew->id, ['membership_active' => false]);
    $this->postJson('/api/mobile/v1/auth/password', $this->credentials)->assertForbidden();
    expect($this->member->tokens()->count())->toBe(0);
    $this->withHeader('X-Everbranch-Field-Web', '1')->postJson('/api/mobile/v1/auth/password', $this->credentials)->assertOk();
    $this->withToken($this->member->createToken('Field', ['mobile:read'])->plainTextToken)
        ->postJson('/api/mobile/v1/workspaces/other-company/field-service/web/push/status')->assertForbidden();
});

it('binds the sign-in code to the company callback, app and active membership', function () {
    $verifier = str_repeat('a', 64);
    $intent = ['client_id' => 'everbranch-mobile', 'redirect_uri' => 'https://app.theeverbranch.com/field-collins/',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256', 'state' => str_repeat('s', 32), 'auth_method' => 'google'];
    $this->actingAs($this->member);
    $url = '/mobile/authorize?'.http_build_query($intent);
    $response = $this->get($url)->assertRedirectContains($intent['redirect_uri'].'?code=');
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    $payload = ['client_id' => $intent['client_id'], 'redirect_uri' => $intent['redirect_uri'], 'code' => $query['code'], 'code_verifier' => $verifier];
    $this->withHeader('X-Everbranch-Field-Web', '1')->postJson('/api/mobile/v1/auth/exchange', $payload)->assertForbidden();
    $this->withHeader('X-Everbranch-Field-Web', 'collins-electric')->postJson('/api/mobile/v1/auth/exchange', $payload)
        ->assertOk()->assertJsonPath('access_token', 'field-cookie-session');
    $this->postJson('/api/mobile/v1/auth/exchange', $payload)->assertUnprocessable();
    $this->member->tenants()->detach($this->crew->id);
    $this->get($url)->assertForbidden();
});

function collinsGoogleStart(): array
{
    config([
        'services.google.enabled' => true,
        'services.google.client_id' => 'test',
        'services.google.client_secret' => 'test',
        'services.google.redirect' => 'http://localhost/auth/google/callback',
    ]);

    return [
        'client_id' => 'everbranch-mobile',
        'redirect_uri' => CollinsField::REDIRECT,
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('a', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
        'state' => str_repeat('s', 32),
        'auth_method' => 'google',
    ];
}

it('offers the Google account chooser and exchanges a verified Collins member in the same flow', function () {
    $intent = collinsGoogleStart();
    $this->get('/mobile/authorize?'.http_build_query($intent))->assertRedirect(route('auth.google.redirect'));
    $google = (new GoogleUser)->setRaw(['email_verified' => true])->map(['id' => 'collins-user', 'email' => $this->member->email]);
    $provider = Mockery::mock();
    $provider->shouldReceive('scopes')->once()->with(['openid', 'profile', 'email'])->andReturnSelf();
    $provider->shouldReceive('with')->once()->with(['prompt' => 'select_account'])->andReturnSelf();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($google);
    Socialite::shouldReceive('driver')->twice()->with('google')->andReturn($provider);
    $this->get('/auth/google/redirect')->assertRedirect('https://accounts.google.com/');
    $callback = $this->get('/auth/google/callback')->assertRedirectContains('/mobile/authorize');
    $authorized = $this->get($callback->headers->get('Location'))->assertRedirectContains(CollinsField::REDIRECT.'?code=');
    parse_str(parse_url($authorized->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['state'])->toBe($intent['state']);
    $this->postJson('/api/mobile/v1/auth/exchange', [
        'client_id' => $intent['client_id'], 'redirect_uri' => $intent['redirect_uri'],
        'code' => $query['code'], 'code_verifier' => str_repeat('a', 64),
    ])->assertOk()->assertJsonPath('access_token', 'field-cookie-session');
});

it('returns a wrong Google account to Collins without creating, linking or signing in a user', function ($kind) {
    $intent = collinsGoogleStart();
    $this->get('/mobile/authorize?'.http_build_query($intent))->assertRedirect(route('auth.google.redirect'));
    if ($kind === 'unrelated') {
        $this->member->tenants()->detach($this->crew->id);
    }
    if ($kind === 'linked') {
        $this->member->forceFill(['google_id' => 'already-linked'])->save();
    }
    $google = (new GoogleUser)->setRaw(['email_verified' => $kind !== 'unverified'])->map([
        'id' => 'new-google-id', 'email' => $kind === 'unknown' ? 'unknown@example.test' : $this->member->email,
    ]);
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->once()->andReturn($google);
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    $this->get('/auth/google/callback')->assertRedirect(CollinsField::REDIRECT.'#sign-in=account&state='.$intent['state'])
        ->assertSessionMissing('everbranch.mobile.authorization_intent')->assertSessionMissing('url.intended');
    $this->assertGuest();
    expect(User::count())->toBe(1)->and($this->member->fresh()->google_id)->toBe($this->member->google_id)
        ->and(MobileAuthorizationCode::count())->toBe(0);
})->with(['unknown', 'unrelated', 'unverified', 'linked']);

it('keeps Google cancellation and service errors inside the registered Collins return path', function ($case, $reason) {
    $intent = collinsGoogleStart();
    $this->get('/mobile/authorize?'.http_build_query($intent))->assertRedirect();
    if ($case === 'unavailable') {
        config(['services.google.enabled' => false]);
    }
    $response = $this->get('/auth/google/callback?error='.$case.'&error_description=ignored&state=ignored');
    $response->assertRedirect(CollinsField::REDIRECT.'#sign-in='.$reason.'&state='.$intent['state'])
        ->assertSessionMissing('everbranch.mobile.authorization_intent')->assertSessionMissing('url.intended');
    $this->assertGuest();
})->with([['access_denied', 'cancelled'], ['service_error', 'failed'], ['unavailable', 'unavailable']]);
