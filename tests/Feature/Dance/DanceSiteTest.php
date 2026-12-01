<?php

use App\Http\Middleware\DanceStudioAccess;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 12:00:00', 'America/New_York'));
    $this->withoutVite();
    $this->danceHost = 'https://'.DanceStudioAccess::HOST;
    $this->studioTenant = Tenant::forceCreate(['id' => 23, 'name' => 'Dance & Sign', 'slug' => 'danceandsigncamp']);
});

it('serves the private studio on its exact native root and keeps the platform homepage separate', function (): void {
    $this->get($this->danceHost.'/')->assertRedirect('/login');
    $user = User::factory()->create(['is_active' => true]);
    $this->studioTenant->users()->attach($user->id, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($user)->get($this->danceHost.'/')->assertOk()
        ->assertViewIs('dance.home')->assertSee('CHEE homeschool group')->assertSee('Registration and payment through CHEE.')
        ->assertSee('Little Wiggles')->assertSee('Beginner ballet technique')->assertSee('Ultra Minis')
        ->assertSee('Patrick Square')->assertSee('tuesday-1230')->assertSee('tuesday-1300')->assertDontSee('chatgpt.site');
    $this->get($this->danceHost.'/programs/camps')->assertOk()->assertSee('June 7–11')->assertSee('July 12–17')
        ->assertSee('December 7–11, 2026')->assertSee('Accepting requests for Tina to review')->assertDontSee('November 7, 2026');
    $this->get($this->danceHost.'/studio')->assertOk()->assertViewIs('dance.portal');
    $this->get('https://theeverbranch.com/')->assertDontSee('The teaching week.');
});

it('returns an invited family to their selected session after native password login', function (): void {
    $family = User::factory()->create(['is_active' => true, 'role' => 'member', 'email_verified_at' => now()]);
    DB::table('dance_family_access')->insert(['tenant_id' => $this->studioTenant->id, 'email' => strtolower($family->email)]);
    $path = '/family?program=tuesday-family&session=tuesday-1230';
    $this->get($this->danceHost.$path)->assertRedirect('/login');
    $this->post($this->danceHost.'/login', ['email' => $family->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect($path);
    $this->get($this->danceHost.$path)->assertOk()->assertViewIs('dance.portal');
    $this->get($this->danceHost.'/studio')->assertForbidden();
    expect($family->tenants()->count())->toBe(0);
});

it('preserves ordinary first-login onboarding for uninvited accounts', function (): void {
    $other = User::factory()->create(['is_active' => true, 'role' => 'member', 'email_verified_at' => now()]);
    $this->get($this->danceHost.'/family')->assertRedirect('/login');
    $this->post($this->danceHost.'/login', ['email' => $other->email, 'password' => 'password'])
        ->assertRedirect(route('workspace.first-login', absolute: false));
    $this->get($this->danceHost.'/family')->assertForbidden();
});
