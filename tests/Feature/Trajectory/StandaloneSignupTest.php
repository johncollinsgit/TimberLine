<?php

use App\Models\Trajectory\Space;
use App\Models\User;
use App\Notifications\TrajectoryVerifyEmail;
use App\Services\Trajectory\PilotService;
use App\Support\Auth\TrajectoryApp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    config([
        'trajectory.enabled' => true,
        'trajectory.standalone.host' => 'plan.example.test',
        'trajectory.standalone.signup_enabled' => true,
    ]);
    $this->withoutVite();
    $this->origin = 'https://plan.example.test';
});

test('brand host keeps its own sign-in and session and does not serve platform operations', function (): void {
    $this->get($this->origin.'/')->assertRedirect('/trajectory/welcome');
    $this->get($this->origin.'/trajectory/welcome')->assertOk()->assertSee('Create account');
    $this->get($this->origin.'/login')->assertOk()->assertSee('Trajectory')->assertCookie('trajectory-session');
    $this->get($this->origin.'/dashboard')->assertNotFound();
    $this->get($this->origin.'/workspaces/first-login')->assertNotFound();
    $this->postJson($this->origin.'/api/trajectory/webhooks/plaid')->assertNotFound();
    $this->get($this->origin.'/register')->assertNotFound();
    $this->get($this->origin.'/trajectory/manifest.webmanifest')->assertOk()
        ->assertJsonPath('name', 'Trajectory')->assertJsonPath('start_url', '/trajectory/start');
    $this->get('http://localhost/trajectory/signup')->assertNotFound();
    config(['trajectory.standalone.signup_enabled' => false]);
    $this->get($this->origin.'/trajectory/signup')->assertNotFound();
    $this->get($this->origin.'/login')->assertOk();
});

test('verified Trajectory signup can open the same private household twice without a tenant membership', function (): void {
    Notification::fake();
    $this->post($this->origin.'/trajectory/signup', [
        'name' => 'Jordan Lee',
        'email' => 'Jordan@example.test',
        'password' => 'Example-password-99',
        'password_confirmation' => 'Example-password-99',
        'terms' => '1',
    ])->assertRedirect('/trajectory/start');

    $user = User::query()->where('email', 'jordan@example.test')->sole();
    expect(TrajectoryApp::customerOnly($user))->toBeTrue();
    expect($user->hasVerifiedEmail())->toBeFalse();
    expect($user->tenants()->count())->toBe(0);
    $this->get($this->origin.'/trajectory/start')->assertOk()->assertSee('Check your email');
    $this->post($this->origin.'/trajectory/start')->assertForbidden();
    expect(Space::query()->where('owner_user_id', $user->id)->exists())->toBeFalse();

    Notification::assertSentTo($user, TrajectoryVerifyEmail::class);
    $link = Notification::sent($user, TrajectoryVerifyEmail::class)->sole()->toMail($user)->actionUrl;
    expect($link)->toStartWith($this->origin.'/trajectory/verify/');
    $this->get($link.'&changed=1')->assertForbidden()->assertSee('This link couldn’t be verified');
    $this->get($link)->assertRedirect('/trajectory/start');
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user);
    $this->get($this->origin.'/trajectory/start')->assertOk()->assertSee('Open my plan');
    $this->post($this->origin.'/trajectory/start')->assertRedirect('/trajectory');
    $this->post($this->origin.'/trajectory/start')->assertRedirect('/trajectory');
    expect($user->tenants()->count())->toBe(0);
    $household = Space::query()->where('owner_user_id', $user->id)->sole();
    expect($household->kind)->toBe('household')->and($household->enabled)->toBeTrue();
    $this->get($this->origin.'/trajectory')->assertOk()->assertSee('My household')->assertSee('Sign out');

    $other = User::factory()->create(['role' => 'member', 'is_active' => true]);
    [$otherHousehold] = app(PilotService::class)->prepare($other, null, true, 'personal');
    $this->getJson($this->origin.'/trajectory/spaces/'.$otherHousehold->id.'/dashboard')->assertForbidden();
    $this->getJson($this->origin.'/trajectory/businesses')->assertOk()->assertExactJson([]);
    $this->post($this->origin.'/logout')->assertRedirect();
    $this->assertGuest();
});

test('returning customer can sign in to their existing household and an unverified account needs proof', function (): void {
    $user = User::factory()->create(['role' => 'member', 'is_active' => true]);
    [$household] = app(PilotService::class)->prepare($user, null, true, 'personal');
    $household->update(['name' => 'Existing household']);
    $this->post($this->origin.'/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/trajectory/start');
    $this->get($this->origin.'/trajectory/start')->assertRedirect('/trajectory');
    $this->get($this->origin.'/trajectory')->assertOk()->assertSee('Existing household');
    expect(Space::query()->where('owner_user_id', $user->id)->count())->toBe(1);

    URL::forceRootUrl($this->origin);
    $other = User::factory()->unverified()->create(['role' => 'member', 'is_active' => true]);
    $link = URL::temporarySignedRoute('trajectory.verify', now()->addMinutes(10), [
        'id' => $other->id,
        'hash' => sha1($other->email),
    ]);
    URL::forceRootUrl(null);
    $this->get($link)->assertForbidden();
    expect($other->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('customer credentials belong to the Trajectory host and disabled households stay disabled', function (): void {
    $user = User::factory()->create([
        'role' => TrajectoryApp::CUSTOMER_ROLE,
        'requested_via' => TrajectoryApp::REGISTRATION_SOURCE,
        'is_active' => true,
    ]);
    $this->postJson('http://localhost/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    $this->assertGuest();

    [$household] = app(PilotService::class)->prepare($user, null, false, 'personal');
    $this->actingAs($user)->post($this->origin.'/trajectory/start')->assertForbidden();
    expect($household->refresh()->enabled)->toBeFalse();
});

test('Plaid on the brand host preserves the same browser return and existing space allowlist', function (): void {
    $user = User::factory()->create(['role' => 'member', 'is_active' => true]);
    [$household] = app(PilotService::class)->prepare($user, null, true, 'personal');
    config([
        'trajectory.plaid.client_id' => 'sample-client',
        'trajectory.plaid.secret' => 'sample-secret',
        'trajectory.plaid.link_space_ids' => [$household->id],
        'trajectory.standalone.plaid_redirect_uri' => $this->origin.'/trajectory',
    ]);
    Http::fake(['https://sandbox.plaid.com/link/token/create' => Http::response([
        'link_token' => 'sample-link',
        'expiration' => now()->addHour()->toIso8601String(),
    ])]);
    $url = $this->origin.'/trajectory/spaces/'.$household->id.'/banks/link';
    $this->actingAs($user)->postJson($url)->assertOk()->assertJsonPath('link_token', 'sample-link');
    Http::assertSent(fn ($request) => $request['redirect_uri'] === $this->origin.'/trajectory');

    config(['trajectory.standalone.plaid_redirect_uri' => 'https://other.example.test/trajectory']);
    $this->postJson($url)->assertStatus(503);
    Http::assertSentCount(1);
});
