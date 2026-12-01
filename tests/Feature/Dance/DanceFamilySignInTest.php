<?php

use App\Http\Middleware\DanceStudioAccess;
use App\Models\DanceFamily;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Dance\DanceFamilySignInLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function danceMailLink(string $email): string
{
    $url = null;
    Notification::assertSentOnDemand(DanceFamilySignInLink::class, function ($notice, $channels, $notifiable) use ($email, &$url) {
        if ($notifiable->routes['mail'] !== $email) {
            return false;
        }
        $url = $notice->url;

        return true;
    });

    return $url;
}

beforeEach(function () {
    $this->withoutVite();
    $this->host = 'https://'.DanceStudioAccess::HOST;
    $this->tenant = Tenant::forceCreate(['id' => 23, 'name' => 'Dance & Sign', 'slug' => 'danceandsigncamp']);
    Notification::fake();
});

it('admits the verified mailbox to a family-only session without creating any business accounts or memberships', function () {
    $email = 'new-family@example.test';
    $path = '/family?program=tuesday-family&session=tuesday-1230';
    $originalUsers = User::count();
    $this->get($this->host.$path)->assertRedirect('/family/sign-in');
    $this->post($this->host.'/family/join', ['email' => $email])->assertSessionHas('status');
    $url = danceMailLink($email);
    expect(parse_url($url, PHP_URL_HOST))->toBe(DanceStudioAccess::HOST);
    expect($url)->not->toContain($email);
    $this->assertDatabaseCount('dance_families', 0);
    $this->app['session']->flush(); // Parent opens the email in a fresh browser.
    $this->get($url)->assertOk()->assertViewIs('dance.activate')->assertHeader('Referrer-Policy', 'origin');
    $this->getJson($this->host.'/dance/api/family')->assertUnauthorized();
    $this->post($url)->assertRedirect($path);
    $this->assertGuest('web');
    $this->getJson($this->host.'/dance/api/family')->assertOk()->assertJsonPath('user.email', $email)->assertJsonPath('user.isAdmin', false);
    $this->postJson($this->host.'/dance/api/family', [
        'programId' => 'tuesday-family', 'sessionId' => 'tuesday-1230', 'parentName' => 'Verified Parent',
        'phone' => '8645550100', 'dancers' => [['name' => 'Child', 'age' => 5]],
    ])->assertCreated();
    $this->getJson($this->host.'/dance/api/studio')->assertForbidden();
    $this->getJson($this->host.'/dance/api/family')->assertOk()->assertJsonCount(1, 'registrations');
    $this->assertDatabaseCount('users', $originalUsers);
    $this->assertDatabaseCount('tenant_user', 0);
    $this->assertDatabaseCount('dance_families', 1);
    $this->post($this->host.'/family/sign-out')->assertRedirect('/');
    $this->getJson($this->host.'/dance/api/family')->assertUnauthorized();
    $this->post($url)->assertRedirect('/family/sign-in')->assertSessionHasErrors('email');
    $this->getJson($this->host.'/dance/api/family')->assertUnauthorized();

    $existing = User::factory()->create(['is_active' => true, 'email' => $email]);
    $this->actingAs($existing)->getJson($this->host.'/dance/api/family')->assertJsonCount(1, 'registrations');
    $this->assertDatabaseCount('dance_families', 1);
});

it('rejects expired, altered and foreign-host links and leaves family sessions isolated', function () {
    $email = 'verified@example.test';
    $this->post($this->host.'/family/join', ['email' => $email]);
    $url = danceMailLink($email);
    $this->post($url.'&another=value')->assertRedirect('/family/sign-in');
    $this->post(str_replace(DanceStudioAccess::HOST, 'theeverbranch.com', $url))->assertNotFound();
    $this->travel(21)->minutes();
    $this->post($url)->assertRedirect('/family/sign-in')->assertSessionHasErrors('email');
    $this->getJson($this->host.'/dance/api/family')->assertUnauthorized();
    $this->assertDatabaseCount('dance_families', 0);
    expect(DB::table('dance_family_links')->whereNotNull('consumed_at')->count())->toBe(0);

    $foreign = DanceFamily::query()->create(['tenant_id' => 999, 'email' => 'foreign@example.test']);
    $this->withSession(['dance' => ['family_id' => $foreign->id, 'expires_at' => now()->addDay()->timestamp]])
        ->getJson($this->host.'/dance/api/family')->assertUnauthorized();
});

it('limits verification email requests for one mailbox independently of browser identity', function () {
    for ($i = 0; $i < 7; $i++) {
        $this->post($this->host.'/family/join', ['email' => 'limit@example.test'])->assertSessionHas('status');
    }
    Notification::assertSentOnDemandTimes(DanceFamilySignInLink::class, 5);
    $this->assertDatabaseCount('dance_family_links', 5);
});
