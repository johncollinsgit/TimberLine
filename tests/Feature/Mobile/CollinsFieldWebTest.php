<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Support\Auth\CollinsField;
use Illuminate\Support\Facades\Auth;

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
