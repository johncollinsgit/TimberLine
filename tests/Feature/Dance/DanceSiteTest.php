<?php

use App\Http\Middleware\DanceStudioAccess;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 12:00:00', 'America/New_York'));
    $this->withoutVite();
    $this->danceHost = 'https://'.DanceStudioAccess::HOST;
    $this->studioTenant = Tenant::forceCreate(['id' => 23, 'name' => 'Dance & Sign', 'slug' => 'danceandsigncamp']);
});

it('serves the public studio on its native root while keeping staff and family records private', function (): void {
    $this->get($this->danceHost.'/')->assertOk()
        ->assertViewIs('dance.home')->assertSee('CHEE homeschool group')->assertSee('Registration and payment through CHEE.')
        ->assertSee('Watershed co-op registration includes Little Wiggles')->assertSee('For Tina’s Monday class, sign up through CHEE.')
        ->assertSee('Little Wiggles')->assertSee('Beginner ballet technique')->assertSee('Ultra Minis')
        ->assertSee('Patrick Square')->assertSee('tuesday-1230')->assertSee('tuesday-1300')->assertDontSee('chatgpt.site');
    $this->get($this->danceHost.'/programs/camps')->assertOk()->assertSee('June 7–11')->assertSee('July 12–17')
        ->assertSee('December 7–11, 2026')->assertSee('Accepting requests for Tina to review')->assertDontSee('November 7, 2026');
    $this->getJson($this->danceHost.'/dance/api/family')->assertUnauthorized();
    $this->getJson($this->danceHost.'/dance/api/studio')->assertUnauthorized();
    $this->get($this->danceHost.'/studio')->assertRedirect('/login');
    $manager = User::factory()->create(['is_active' => true]);
    $this->studioTenant->users()->attach($manager->id, ['role' => 'manager', 'membership_active' => true]);
    $this->actingAs($manager)->get($this->danceHost.'/studio')->assertOk()->assertViewIs('dance.portal');
    $this->get('https://theeverbranch.com/')->assertDontSee('The teaching week.');
});

it('returns a verified Everbranch account to its selected family session after native password login', function (): void {
    $family = User::factory()->create(['is_active' => true, 'role' => 'member', 'email_verified_at' => now()]);
    $path = '/family?program=tuesday-family&session=tuesday-1230';
    $this->get($this->danceHost.$path)->assertRedirect('/family/sign-in');
    $this->post($this->danceHost.'/login', ['email' => $family->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect($path);
    $this->get($this->danceHost.$path)->assertOk()->assertViewIs('dance.portal');
    $this->get($this->danceHost.'/studio')->assertForbidden();
    expect($family->tenants()->count())->toBe(0);
});

it('preserves ordinary first-login onboarding on the platform host', function (): void {
    $other = User::factory()->create(['is_active' => true, 'role' => 'member', 'email_verified_at' => now()]);
    $this->post('https://app.theeverbranch.com/login', ['email' => $other->email, 'password' => 'password'])
        ->assertRedirect(route('workspace.first-login', absolute: false));
});

it('renders the studio title and sharing metadata in the homepage HTML', function () {
    $description = 'Explore weekly dance classes and seasonal dance and sign language camps with Tina Collins. View the teaching schedule and sign up as a family.';
    $this->get($this->danceHost.'/')->assertOk()
        ->assertSee('<title>Dance &amp; Sign with Tina Collins</title>', false)
        ->assertSee('<meta name="description" content="'.$description.'">', false)
        ->assertSee('<meta property="og:title" content="Dance &amp; Sign with Tina Collins">', false)
        ->assertSee('<meta property="og:description" content="'.$description.'">', false)
        ->assertSee('<meta property="og:image" content="'.$this->danceHost.'/dance/images/hero-wide.webp">', false);
});

it('renders each subsidiary page title and uses the selected program for its sharing metadata', function () {
    $description = 'Minis, beginner ballet technique, and dance for older students with Tina.';
    $this->get($this->danceHost.'/programs/private-lessons')->assertOk()
        ->assertSee('<title>Private lessons | Tina Collins Dance &amp; Sign</title>', false)
        ->assertSee('<meta property="og:title" content="Private lessons | Tina Collins">', false)
        ->assertSee('<meta property="og:description" content="'.$description.'">', false)
        ->assertSee('<meta property="og:image" content="'.$this->danceHost.'/dance/images/studio-at-the-barre.webp">', false);
    $this->get($this->danceHost.'/family/sign-in')->assertOk()
        ->assertSee('<title>Parent sign-in | Tina Collins Dance &amp; Sign</title>', false)
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
        ->assertDontSee('property="og:title"', false);
});

it('orders photographed weekly classes by their next Eastern start, including later today', function () {
    $this->get($this->danceHost.'/')->assertOk()
        ->assertViewHas('weeklyClasses', function ($rows) {
            return $rows->pluck('title')->all() === ['Minis', 'Beginner ballet technique', 'Friday Ultra Minis', 'Barclay Ballet', 'CHEE homeschool group', 'Little Wiggles', 'Elementary & middle school ASL']
                && $rows->first()['nextStart']->format('Y-m-d H:i') === '2026-12-01 12:30'
                && $rows->last()['nextStart']->format('Y-m-d H:i') === '2026-12-08 10:00'
                && $rows->every(fn ($row) => is_file(public_path('dance/images/'.$row['photo'].'.webp')));
        });
});

it('shows dated camps first and updates the order when Tina reschedules a group', function () {
    $url = $this->danceHost.'/programs/camps';
    $this->get($url)->assertOk()->assertSeeInOrder(['program=camp-christmas-younger', 'program=camp-christmas-older', 'program=camp-summer-younger', 'program=camp-summer-older']);
    $studio = app(\App\Services\Dance\DanceRegistrationService::class);
    $studio->setCamp($this->studioTenant, ['programId' => 'camp-summer-older', 'startDate' => '2026-12-02']);
    $studio->setCamp($this->studioTenant, ['programId' => 'camp-christmas-older', 'startDate' => '2026-11-30']);
    $this->get($url)->assertOk()->assertViewHas('choices', function ($choices) {
        return $choices->pluck('id')->all() === ['camp-summer-older', 'camp-christmas-younger', 'camp-summer-younger', 'camp-christmas-older']
            && $choices->every(fn ($program) => is_file(public_path('dance/images/'.$program['photo'].'.webp')));
    });
});
