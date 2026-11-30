<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleState;
use App\Models\User;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    config(['soccer.enabled' => true, 'watershed.enabled' => true, 'watershed.leaders' => ['leader@example.test']]);
    $this->wren = Tenant::create(['name' => 'Wren', 'slug' => 'wren-family-soccer']);
    TenantAccessProfile::create(['tenant_id' => $this->wren->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['workspace_focus' => 'soccer']]);
    TenantModuleState::create(['tenant_id' => $this->wren->id, 'module_key' => 'soccer', 'enabled_override' => true]);
    $this->leader = User::factory()->create(['email' => 'leader@example.test', 'is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $this->leader->tenants()->attach($this->wren, ['role' => 'admin', 'membership_active' => true]);
    $this->scope = ['tenant' => $this->wren->slug];
});

it('opens the scoped app after login and serves an installable manifest and public worker', function () {
    $home = route('community.home', $this->scope);
    $this->get('/community')->assertRedirect($home);
    $this->get($home)->assertRedirect()->assertSessionHas('url.intended', $home);
    $this->get('/community/sw.js')->assertOk()->assertHeader('Content-Type', 'application/javascript')->assertHeader('Service-Worker-Allowed', '/community/');
    $manifest = json_decode(file_get_contents(public_path('community-assets/manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
    expect($manifest)->toMatchArray(['name' => 'Everbranch Community', 'scope' => '/community/', 'start_url' => '/community/home?tenant=wren-family-soccer', 'display' => 'standalone']);
    $this->actingAs($this->leader)->get($home)->assertOk()->assertSeeText('Wren Family Soccer')->assertSeeText('The Watershed')->assertSee('class-rosters')->assertSee('community-push-config');
});

it('shows only the programs this organizer can open and denies non-admin devices', function () {
    $home = route('community.home', $this->scope);
    $this->leader->update(['email' => 'soccer-only@example.test']);
    $this->actingAs($this->leader)->get($home)->assertOk()->assertSeeText('Wren Family Soccer')->assertDontSee('class-rosters');
    $this->leader->tenants()->updateExistingPivot($this->wren, ['role' => 'member']);
    $this->get($home)->assertForbidden();
    $this->postJson(route('community.push.subscribe', $this->scope))->assertForbidden();
    $this->postJson(route('community.push.status', $this->scope))->assertForbidden();
    $this->deleteJson(route('community.push.unsubscribe', $this->scope))->assertForbidden();
});

it('saves and revokes the signed-in browser subscription through the app endpoints', function () {
    $pair = VAPID::createVapidKeys();
    config(['community.public_key' => $pair['publicKey'], 'community.private_key' => $pair['privateKey'], 'community.subject' => 'mailto:app@example.test']);
    $sub = ['endpoint' => 'https://web.push.apple.com/community-test', 'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]];
    $endpoint = ['endpoint' => $sub['endpoint']];
    $this->actingAs($this->leader)->get(route('community.home', $this->scope))->assertOk()->assertSee($pair['publicKey'])->assertDontSee($pair['privateKey']);
    $this->postJson(route('community.push.subscribe', $this->scope), [])->assertUnprocessable();
    $this->postJson(route('community.push.status', $this->scope), $endpoint)->assertExactJson(['subscribed' => false]);
    $this->postJson(route('community.push.subscribe', $this->scope), $sub)->assertExactJson(['subscribed' => true]);
    $this->postJson(route('community.push.status', $this->scope), $endpoint)->assertExactJson(['subscribed' => true]);
    $this->deleteJson(route('community.push.unsubscribe', $this->scope), $endpoint)->assertExactJson(['subscribed' => false]);
    $this->postJson(route('community.push.status', $this->scope), $endpoint)->assertExactJson(['subscribed' => false]);
});
