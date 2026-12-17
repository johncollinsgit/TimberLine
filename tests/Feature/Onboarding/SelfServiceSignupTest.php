<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\User;
use App\Notifications\SelfServiceVerifyEmail;
use App\Services\Onboarding\BranchSelectionService;
use App\Services\Onboarding\SelfServiceTemplateSelectionService;
use App\Services\Tenancy\PreAuthTenantContextResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->withoutVite();
    Notification::fake();
    config()->set('self_service.registration_enabled', true);
});

test('public email signup saves basket and requires verification without operator approval', function (): void {
    $this->get(route('self-service.signup'))->assertOk()->assertSeeText('Create account')->assertSee('name="password"', false);
    $this->withSession([BranchSelectionService::SESSION_KEY => ['managed_website'], SelfServiceTemplateSelectionService::SESSION_KEY => 'custom'])->post(route('self-service.signup.store'), [
        'name' => 'Fictional Owner', 'email' => 'fictional-owner@example.test',
        'password' => 'a-secure-fictional-password', 'password_confirmation' => 'a-secure-fictional-password', 'terms' => '1',
    ])->assertRedirect(route('self-service.verify.notice'));
    $user = User::query()->where('email', 'fictional-owner@example.test')->firstOrFail();
    expect($user->is_active)->toBeTrue()->and($user->role)->toBe('self_service_pending')
        ->and($user->email_verified_at)->toBeNull()->and(Hash::check('a-secure-fictional-password', $user->password))->toBeTrue()
        ->and(data_get($user->onboarding_guide_answers, 'branch_selection'))->toBe(['managed_website'])
        ->and(data_get($user->onboarding_guide_answers, 'business_template'))->toBe('custom');
    Notification::assertSentTo($user, SelfServiceVerifyEmail::class);
    $this->get(route('workspace.first-login'))->assertRedirect(route('self-service.verify.notice'));
    $this->post(route('workspace.first-login.store'), ['workspace_name' => 'Bypass'])->assertRedirect(route('self-service.verify.notice'));
    expect(Tenant::query()->count())->toBe(0);
});

test('signed email verification is bound to the current account and cannot be forged', function (): void {
    $user = User::factory()->create(['is_active' => true, 'role' => 'self_service_pending', 'requested_via' => 'self_service_registration', 'email_verified_at' => null]);
    $url = URL::temporarySignedRoute('self-service.verify', now()->addMinutes(10), ['id' => $user->id, 'hash' => sha1($user->email)]);
    $other = User::factory()->create(['is_active' => true]);
    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($user)->get($url.'&invalid=1')->assertForbidden();
    expect($user->refresh()->email_verified_at)->toBeNull();
    $this->get($url)->assertRedirect(route('workspace.first-login', absolute: false).'?verified=1');
    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('verified signup creates only one provisional workspace and continues to a private trial before explicit checkout', function (): void {
    $user = User::factory()->create(['is_active' => true, 'role' => 'self_service_pending', 'requested_via' => 'self_service_registration', 'email_verified_at' => now(), 'onboarding_guide_answers' => ['business_template' => 'generic', 'branch_selection' => ['managed_website']]]);
    $this->actingAs($user)->get(route('workspace.first-login'))->assertOk()->assertSeeText('Your business')->assertSeeText('General business')->assertDontSee('name="workspace_theme"', false);
    $input = ['us_business' => '1', 'workspace_name' => 'Fictional Public Workshop', 'workspace_theme' => 'steve-jobs', 'template_key' => 'generic', 'start_path' => 'self'];
    $this->post(route('workspace.first-login.store'), $input)->assertRedirectContains('/workspace/guide');
    $tenant = $user->tenants()->firstOrFail();
    $profile = TenantAccessProfile::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect(data_get($profile->metadata, 'self_service_registration'))->toBeTrue()
        ->and($profile->plan_key)->toBe('base')
        ->and((array) $tenant->brandProfile->metadata)->not->toHaveKey('workspace_appearance')
        ->and($tenant->pivot->role)->toBe('owner')
        ->and($tenant->setupStatus->module_interests)->toContain('managed_website');
    $this->actingAs($user->refresh())->get(route('self-service.purchase', ['tenant' => $tenant->slug]))->assertOk()
        ->assertSeeText('Activate plan')->assertSeeText('$798.00')
        ->assertDontSeeText('Build your website');
    expect(\App\Support\Auth\HomeRedirect::pathFor($user->refresh(), $tenant))->toBe(route('workspace.guide', ['tenant' => $tenant->slug], false));
    $this->post(route('workspace.first-login.store'), array_replace($input, ['workspace_theme' => 'forestry-green']));
    expect($user->tenants()->count())->toBe(1)
        ->and((array) $tenant->fresh()->brandProfile->metadata)->not->toHaveKey('workspace_appearance');
});

test('unverified Google accounts must verify before creating a workspace', function (): void {
    $user = User::factory()->create(['is_active' => true, 'requested_via' => 'google', 'email_verified_at' => null]);
    $this->actingAs($user)->get(route('workspace.first-login'))->assertRedirect(route('self-service.verify.notice'));
    $this->post(route('workspace.first-login.store'), ['workspace_name' => 'Unverified'])->assertRedirect(route('self-service.verify.notice'));
    expect(Tenant::query()->count())->toBe(0);
});

test('new verified Google accounts receive the same private trial path', function (): void {
    $user = User::factory()->create(['is_active' => true, 'requested_via' => 'google', 'email_verified_at' => now()]);
    $this->actingAs($user)->get(route('workspace.first-login'))->assertRedirect(route('platform.build'));
    $this->post(route('platform.build.save'), ['template' => 'electrician', 'continue' => 1])->assertRedirect(route('workspace.first-login'));
    $this->get(route('workspace.first-login'))->assertOk()->assertSeeText('Your business')->assertSeeText('Electrical');
    $this->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'Fictional Google Workshop', 'template_key' => 'generic', 'start_path' => 'self'])->assertRedirectContains('/workspace/guide');
    $tenant = $user->tenants()->firstOrFail();
    expect($tenant->pivot->role)->toBe('owner')->and(data_get($tenant->accessProfile->metadata, 'self_service_registration'))->toBeTrue()
        ->and(data_get($user->fresh()->onboarding_guide_answers, 'business_template'))->toBe('electrician');
    $tenant->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $this->actingAs($user->refresh())->get(route('self-service.purchase', ['tenant' => $tenant->slug]))->assertForbidden();
    $this->get(route('self-service.purchase.status', ['tenant' => $tenant->slug]))->assertForbidden();
});

test('signup rejects missing terms and cannot overwrite an existing account', function (): void {
    $user = User::factory()->create(['email' => 'existing@example.test']);
    $this->post(route('self-service.signup.store'), ['name' => 'Other', 'email' => $user->email, 'password' => 'fictional-secret', 'password_confirmation' => 'fictional-secret'])
        ->assertSessionHasErrors(['email', 'terms']);
    expect(User::query()->count())->toBe(1);
});

test('production signup cannot pretend a log-only verification email was delivered', function (): void {
    $this->app->detectEnvironment(fn () => 'production');
    config()->set('mail.default', 'log');
    $this->withSession(['_token' => 'fictional-csrf-token'])->from('https://theeverbranch.com/platform/signup')->post('https://theeverbranch.com/platform/signup', [
        '_token' => 'fictional-csrf-token',
        'name' => 'Fictional Owner', 'email' => 'mail-not-ready@example.test',
        'password' => 'a-secure-fictional-password', 'password_confirmation' => 'a-secure-fictional-password', 'terms' => 1,
    ])->assertRedirect('https://theeverbranch.com/platform/signup')->assertSessionHas('status_error');
    expect(User::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('new workspace addresses avoid platform hosts and fit a DNS label', function (): void {
    config()->set('tenancy.domains.canonical.landlord_host', 'control.theeverbranch.com');
    $workspaces = app(\App\Services\Onboarding\FirstLoginWorkspaceProvisioner::class);
    expect($workspaces->uniqueTenantSlug('App'))->toBe('app-2')
        ->and($workspaces->uniqueTenantSlug('WWW'))->toBe('www-2')
        ->and($workspaces->uniqueTenantSlug('Control'))->toBe('control-2')
        ->and(strlen($workspaces->uniqueTenantSlug(str_repeat('a', 120))))->toBeLessThanOrEqual(63);
});

test('verified signup provisions an available address without claiming a platform host', function (string $name, string $target, ?string $existingSlug, string $expectedSlug): void {
    Http::preventStrayRequests();
    config()->set('tenancy.domains.canonical.base_domain', 'theeverbranch.com');
    config()->set('managed_website.custom_domain_target', $target);
    if ($existingSlug !== null) {
        Tenant::query()->create(['name' => 'Fictional existing workspace', 'slug' => $existingSlug]);
    }
    $user = User::factory()->create([
        'is_active' => true, 'role' => 'self_service_pending', 'requested_via' => 'self_service_registration', 'email_verified_at' => now(),
        'onboarding_guide_answers' => ['business_template' => 'generic', 'branch_selection' => ['managed_website']],
    ]);

    $this->actingAs($user)->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => $name, 'template_key' => 'generic', 'start_path' => 'self'])
        ->assertRedirectContains('/workspace/guide')->assertSessionHasNoErrors();
    $tenant = $user->tenants()->sole();
    expect($tenant->slug)->toBe($expectedSlug)->and($tenant->pivot->role)->toBe('owner');
    $resolved = app(PreAuthTenantContextResolver::class)->resolveForRequest(Request::create('https://'.$expectedSlug.'.theeverbranch.com/'));
    expect($resolved->tenant?->id)->toBe($tenant->id);
})->with([
    'admin namespace' => ['Admin', '', null, 'admin-2'],
    'sites relay namespace' => ['Sites', '', null, 'sites-2'],
    'configured same-base target' => ['Origin', 'origin.theeverbranch.com', null, 'origin-2'],
    'configured target plus occupied suffix' => ['Origin', 'origin.theeverbranch.com', 'origin-2', 'origin-3'],
    'normalized configured target' => ['Relay', 'RELAY.theeverbranch.com.', null, 'relay-2'],
    'unrelated external target' => ['Origin', 'origin.provider.example', null, 'origin'],
    'nested target does not reserve another address' => ['Assets', 'assets.origin.theeverbranch.com', null, 'assets'],
    'existing reserved address suffix' => ['App', '', 'app-2', 'app-3'],
    'existing workspace address' => ['Fictional Studio', '', 'fictional-studio', 'fictional-studio-2'],
]);

test('the store link survives verification in a fresh session and opens a private product without a template gate', function (): void {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-15T12:00:00Z'));
    config()->set(['self_service.trial_enabled' => true, 'managed_website.editor_enabled' => true]);
    $this->get(route('platform.start', ['intent' => 'store', 'branch' => 'customers']))
        ->assertRedirect(route('self-service.signup'));
    $this->get(route('self-service.signup'))->assertOk()->assertSeeText('$24/month')->assertSeeText('U.S. businesses only')->assertSeeText('Jan 31, 2027 (ET)')->assertDontSeeText('Template');
    $this->post(route('self-service.signup.store'), [
        'name' => 'Fictional Retailer', 'email' => 'west-valley-shop@example.test',
        'password' => 'a-secure-fictional-password', 'password_confirmation' => 'a-secure-fictional-password', 'terms' => '1',
    ])->assertRedirect(route('self-service.verify.notice'));
    $user = User::query()->where('email', 'west-valley-shop@example.test')->sole();
    expect($user->onboarding_guide_answers)->toMatchArray(['store_branch' => 'customers', 'store_start' => true]);
    $this->flushSession();
    $this->actingAs($user)->get(URL::temporarySignedRoute('self-service.verify', now()->addMinutes(10),
        ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
    $this->actingAs($user->fresh())->get(route('workspace.first-login'))->assertOk()->assertSeeText('Name your store')->assertDontSeeText('Change template');
    $response = $this->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'West Valley Shop', 'template_key' => 'generic']);
    $response->assertSessionHasNoErrors()->assertRedirectContains('/website/products/create');
    $tenant = $user->tenants()->sole();
    expect($tenant->accessProfile->metadata['self_service_offer'])->toBe('store');
    $this->actingAs($user->fresh())->withSession(['tenant_id' => $tenant->id]);
    $url = fn ($path) => 'https://app.theeverbranch.com/'.$path.'?tenant='.$tenant->slug;
    $modules = app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->resolveForTenant($tenant->id)['modules'];
    expect($modules['field_service']['has_access'])->toBeFalse()
        ->and($modules['documents']['has_access'])->toBeFalse()
        ->and($modules['customers']['has_access'])->toBeTrue();
    foreach (['field-service.index', 'documents.index'] as $route) {
        $this->get(route($route, ['tenant' => $tenant->slug]))->assertStatus(423);
    }
    $this->get($url('website/products/create'))->assertOk()->assertSeeText('Add product');
    $this->get($url('workspace/guide'))->assertOk()->assertSeeText('Add your first product')->assertSeeText('Connect payments')->assertDontSeeText('Preview your first homepage')
        ->assertSeeText('25 products')->assertSeeText('Product and website photos are included.')->assertDontSeeText('25 jobs')->assertDontSeeText('20 files');
    $this->travel(95)->seconds();
    $this->post($url('website/products'), ['title' => 'Solstice teapot'])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($url('workspace/guide'))->assertOk()->assertSeeText('Solstice teapot')->assertSeeText('Preview store')->assertSeeText('Private draft');
    $this->get($url('website/preview/shop'))->assertOk()->assertSeeText('Solstice teapot');
    $this->artisan('store:trial-report', ['--days' => 7])
        ->expectsTable(['Store accounts in the last 7 days', 'Count or value'], [
            ['Created accounts', 1], ['Awaiting email verification', 0], ['Started trials', 1],
            ['Excluded incomplete trial records', 0], ['Owners who saved a product', 1],
            ['Median seconds from trial start to first save', 95], ['First saves under 3 minutes', 1],
            ['Trials with a verified purchase', 0], ['Verified conversion to date', '0%'],
            ['Currently paid', 0], ['Support tickets since trial start', 0],
        ])->assertSuccessful();
    $this->get($url('platform/start').'&intent=store')->assertRedirect();
    expect($user->tenants()->count())->toBe(1);
});
