<?php

use App\Http\Middleware\DanceStudioAccess;
use App\Models\DanceFamily;
use App\Models\DanceRegistration;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Dance\DanceStudioRegistrationUpdate;
use App\Services\Dance\DanceCatalog;
use App\Services\Marketing\CustomerMergeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

function danceTestUrl(string $path): string
{
    return 'https://'.DanceStudioAccess::HOST.'/dance/api/'.$path;
}

function danceTestPayload(string $program = 'tuesday-family', ?string $session = 'tuesday-1230', int $age = 5): array
{
    return ['programId' => $program, 'sessionId' => $session, 'parentName' => 'Caregiver Example', 'phone' => '(864) 555-0100', 'dancers' => [['name' => 'Example', 'age' => $age]]];
}

beforeEach(function () {
    $this->withoutVite();
    $this->danceTenant = Tenant::forceCreate(['id' => 23, 'name' => 'Dance and Sign Camp', 'slug' => 'danceandsigncamp']);
    $this->danceStaff = User::factory()->create(['is_active' => true, 'role' => 'member']);
    $this->danceStaff->tenants()->attach(23, ['role' => 'manager', 'membership_active' => true]);
});

test('public availability and family participation do not require business membership', function () {
    $parent = User::factory()->create(['is_active' => true, 'role' => 'member']);
    $this->getJson(danceTestUrl('availability'))->assertOk()->assertJsonCount(2, 'sessions')->assertJsonCount(4, 'camps')->assertJsonMissingPath('registrations');
    $this->getJson(danceTestUrl('family'))->assertUnauthorized();
    $this->getJson(danceTestUrl('studio'))->assertUnauthorized();
    $this->actingAs($parent)->getJson(danceTestUrl('family'))->assertOk()->assertJsonPath('user.isAdmin', false);
    $this->getJson(danceTestUrl('studio'))->assertForbidden();
    $this->assertDatabaseMissing('tenant_user', ['user_id' => $parent->id, 'tenant_id' => 23]);
    $this->withHeader('Origin', 'https://other.theeverbranch.com')->postJson(danceTestUrl('family'), danceTestPayload())->assertForbidden();
    $this->flushHeaders();
    $parent->forceFill(['is_active' => false])->save();
    $this->getJson(danceTestUrl('family'))->assertForbidden();
});

test('staff and parent checks use the resolved host and active tenant membership', function () {
    $this->actingAs($this->danceStaff)->getJson('https://theeverbranch.com/dance/api/studio?tenant=danceandsigncamp')->assertNotFound();
    $other = Tenant::create(['name' => 'A different organization', 'slug' => 'other-dance']);
    $admin = User::factory()->create(['is_active' => true, 'role' => 'admin']);
    $admin->tenants()->attach($other->id, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($admin)->getJson(danceTestUrl('studio').'?tenant=other-dance')->assertForbidden();
    $admin->tenants()->attach(23, ['role' => 'admin', 'membership_active' => false]);
    $this->getJson(danceTestUrl('studio'))->assertForbidden();
    $admin->tenants()->updateExistingPivot(23, ['role' => 'member', 'membership_active' => true]);
    $this->getJson(danceTestUrl('family'))->assertOk()->assertJsonPath('user.isAdmin', false);
    $this->getJson(danceTestUrl('studio'))->assertForbidden();
    $admin->forceFill(['email_verified_at' => null])->save();
    $this->getJson(danceTestUrl('family'))->assertForbidden();
});

test('family session placement, waitlist and roster keep independent families scoped', function () {
    $families = User::factory()->count(6)->create(['role' => 'member', 'is_active' => true]);
    $ids = [];
    foreach ($families as $i => $parent) {
        $saved = $this->actingAs($parent)->postJson(danceTestUrl('family'), danceTestPayload());
        $saved->assertCreated()->assertJsonPath('registration.status', $i === 5 ? 'waitlisted' : 'requested');
        $ids[] = $saved->json('registration.id');
    }
    $this->getJson(danceTestUrl('family'))->assertJsonCount(1, 'registrations');
    $this->postJson(danceTestUrl('family'), danceTestPayload())->assertConflict();
    $this->postJson(danceTestUrl('family/'.$ids[0]), ['action' => 'cancel'])->assertNotFound();
    $this->getJson(danceTestUrl('availability'))->assertJsonPath('sessions.0.available', 0)->assertJsonPath('sessions.1.available', 5);
    $this->postJson(danceTestUrl('family'), danceTestPayload('tuesday-family', 'tuesday-1300', 9))->assertCreated();
    $this->actingAs($this->danceStaff)->postJson(danceTestUrl('studio/'.$ids[5]), ['action' => 'confirm'])->assertConflict();
    $this->actingAs($families[0])->postJson(danceTestUrl('family/'.$ids[0]), ['action' => 'cancel'])->assertOk();
    $this->actingAs($this->danceStaff)->postJson(danceTestUrl('studio/'.$ids[5]), ['action' => 'confirm'])->assertOk()->assertJsonPath('registration.status', 'confirmed');

    $foreign = DanceRegistration::whereKey($ids[0])->firstOrFail()->replicate();
    $foreign->tenant_id = 56;
    $foreign->save();
    $this->postJson(danceTestUrl('studio/'.$foreign->id), ['action' => 'cancel'])->assertNotFound();
    $this->getJson(danceTestUrl('studio'))->assertJsonCount(7, 'registrations');
    expect(DB::table('dance_registrations')->value('family_details'))->not->toContain('Caregiver Example');
});

test('classes enforce the supplied ages, family prices and independent program rules', function () {
    $this->actingAs($this->danceStaff);
    $this->postJson(danceTestUrl('family'), danceTestPayload('tuesday-family', 'tuesday-1230', 7))->assertUnprocessable();
    $this->postJson(danceTestUrl('family'), danceTestPayload('tuesday-family', 'tuesday-1300', 7))->assertUnprocessable();
    $this->postJson(danceTestUrl('family'), danceTestPayload('friday-ultra-minis', null, 5))->assertUnprocessable();
    $this->postJson(danceTestUrl('family'), danceTestPayload('friday-ultra-minis', null, 3))->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->postJson(danceTestUrl('family'), danceTestPayload('barclay', null))->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->postJson(danceTestUrl('family'), danceTestPayload('chee', null))->assertUnprocessable();
    $this->postJson(danceTestUrl('family'), danceTestPayload('coop-early', null, 6))->assertUnprocessable();
    $this->postJson(danceTestUrl('family'), danceTestPayload('coop-elementary', null, 8))->assertUnprocessable();
    $programs = collect(DanceCatalog::programs())->keyBy('id');
    expect($programs['tuesday-family']['priceLabel'])->toBe('$20 per family per week')
        ->and($programs['barclay']['priceLabel'])->toBe('$10 per family')
        ->and($programs['friday-ultra-minis']['priceLabel'])->toBe('$10 per family');
});

test('a listed Christmas camp accepts late requests until staff set an explicit cutoff', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'America/New_York'));
    $this->actingAs($this->danceStaff);
    $camp = 'camp-christmas-younger';
    $camps = collect($this->getJson(danceTestUrl('availability'))->assertOk()->json('camps'))->keyBy('programId');
    expect($camps[$camp])->toMatchArray(['startDate' => '2026-12-07', 'deadline' => null, 'open' => true]);
    $payload = danceTestPayload($camp, null) + ['campStartDate' => '2026-12-07'];
    $saved = $this->postJson(danceTestUrl('family'), $payload)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->postJson(danceTestUrl('family/'.$saved->json('registration.id')), ['action' => 'cancel'])->assertOk();
    $this->postJson(danceTestUrl('studio/camps'), ['programId' => $camp, 'startDate' => null])->assertUnprocessable();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00', 'America/New_York'));
    $late = $this->postJson(danceTestUrl('family'), $payload)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->postJson(danceTestUrl('family/'.$late->json('registration.id')), ['action' => 'cancel'])->assertOk();
    $schedule = ['programId' => $camp, 'startDate' => '2026-12-07'];
    $this->postJson(danceTestUrl('studio/camps'), $schedule + ['deadline' => '2026-12-08'])
        ->assertOk()->assertJsonPath('camp.open', true);
    $this->travelTo(CarbonImmutable::parse('2026-12-08 23:59', 'America/New_York'));
    $this->postJson(danceTestUrl('family'), $payload)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->travelTo(CarbonImmutable::parse('2026-12-09 00:00', 'America/New_York'));
    $closed = collect($this->getJson(danceTestUrl('availability'))->assertOk()->json('camps'))->keyBy('programId');
    expect($closed[$camp]['open'])->toBeFalse();
    $this->postJson(danceTestUrl('family'), $payload)->assertConflict()->assertJsonPath('message', 'Registration for this camp has closed.');
    $this->postJson(danceTestUrl('studio/camps'), $schedule + ['deadline' => null])
        ->assertOk()->assertJsonPath('camp.open', true);
});

test('staff can set or clear an explicit camp cutoff and registrations honor that date in the studio timezone', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 12:00', 'America/New_York'));
    $this->actingAs($this->danceStaff);
    $camp = 'camp-summer-younger';
    $campUrl = danceTestUrl('studio/camps');
    $pending = $this->postJson(danceTestUrl('family'), danceTestPayload($camp, null))->assertCreated()->assertJsonPath('registration.status', 'interested');
    $this->postJson(danceTestUrl('studio/'.$pending->json('registration.id')), ['action' => 'contact'])->assertOk();
    $this->postJson($campUrl, ['programId' => $camp, 'startDate' => null, 'deadline' => '2027-04-15'])->assertUnprocessable();
    $schedule = ['programId' => $camp, 'startDate' => '2027-06-07'];
    $this->postJson($campUrl, $schedule)->assertOk()->assertJsonPath('camp.deadline', null)->assertJsonPath('camp.open', true);
    $this->postJson($campUrl, $schedule + ['deadline' => '2027-06-03'])->assertOk()->assertJsonPath('camp.deadline', '2027-06-03');
    $this->postJson($campUrl, $schedule)->assertOk()->assertJsonPath('camp.deadline', '2027-06-03');
    $this->postJson(danceTestUrl('family'), danceTestPayload($camp, null))->assertConflict();
    $dated = danceTestPayload($camp, null) + ['campStartDate' => '2027-06-07'];
    $before = $this->postJson(danceTestUrl('family'), $dated)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->postJson(danceTestUrl('family/'.$before->json('registration.id')), ['action' => 'cancel'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-06-03 23:59', 'America/New_York'));
    $this->postJson(danceTestUrl('family'), $dated)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->travelTo(CarbonImmutable::parse('2027-06-04 00:00', 'America/New_York'));
    $this->getJson(danceTestUrl('availability'))->assertJsonPath('camps.0.open', false);
    $this->postJson(danceTestUrl('family'), $dated)->assertConflict()->assertJsonPath('message', 'Registration for this camp has closed.');
    $this->postJson($campUrl, $schedule + ['deadline' => null])->assertOk()->assertJsonPath('camp.deadline', null)->assertJsonPath('camp.open', true);
});

test('a customer merge updates a dance signup’s profile link while preserving its family ownership and contact snapshot', function () {
    $parent = $this->danceStaff;
    $donor = MarketingProfile::factory()->create(['tenant_id' => 23, 'normalized_email' => strtolower($parent->email), 'email' => $parent->email]);
    $survivor = MarketingProfile::factory()->create(['tenant_id' => 23]);
    $saved = $this->actingAs($parent)->postJson(danceTestUrl('family'), danceTestPayload())->assertCreated();
    $row = DanceRegistration::query()->findOrFail($saved->json('registration.id'));
    expect((int) $row->marketing_profile_id)->toBe((int) $donor->id);
    $before = $row->getRawOriginal('family_details');

    $service = app(CustomerMergeService::class);
    $merge = $service->createOperation(23, [$survivor->id, $donor->id], $survivor->id, 'retail', 'studio-family-merge');
    $service->apply($merge);
    $row->refresh();

    expect((int) $row->marketing_profile_id)->toBe((int) $survivor->id)
        ->and((int) $row->tenant_id)->toBe(23)
        ->and((int) $row->family_id)->toBe((int) DanceFamily::query()->where('tenant_id', 23)->where('email', $parent->email)->value('id'))
        ->and($row->getRawOriginal('family_details'))->toBe($before);
});

test('a saved family cart can be edited and submits only the assigned dancers together', function () {
    Notification::fake();
    $this->actingAs($this->danceStaff);
    $revision = $this->getJson(danceTestUrl('family'))->json('revision');
    $cart = [
        'revision' => $revision, 'parentName' => 'Parent', 'phone' => '8645550100',
        'dancers' => [['key' => 0, 'name' => 'Younger', 'age' => 3], ['key' => 1, 'name' => 'Older', 'age' => 9]],
        'items' => [
            ['programId' => 'friday-ultra-minis', 'dancerKeys' => [0]],
            ['programId' => 'tuesday-family', 'sessionId' => 'tuesday-1300', 'dancerKeys' => [1]],
        ],
    ];
    $saved = $this->postJson(danceTestUrl('family/cart'), $cart)->assertOk()->json('revision');
    $this->getJson(danceTestUrl('family'))->assertJsonPath('cart.items.1.dancerKeys', [1])->assertJsonCount(0, 'registrations');
    expect(DB::table('dance_families')->value('saved_cart'))->not->toContain('Younger');
    $this->postJson(danceTestUrl('family/cart'), $cart)->assertConflict();
    $cart['revision'] = $saved;
    $cart['items'][1]['dancerKeys'] = [0];
    $invalid = $this->postJson(danceTestUrl('family/cart'), $cart)->assertOk()->json('revision');
    $this->postJson(danceTestUrl('family/checkout'), ['revision' => $invalid])->assertUnprocessable();
    $this->getJson(danceTestUrl('family'))->assertJsonCount(0, 'registrations');
    Notification::assertNothingSent();
    $cart['revision'] = $invalid;
    $cart['items'][1]['dancerKeys'] = [1];
    $valid = $this->postJson(danceTestUrl('family/cart'), $cart)->assertOk()->json('revision');
    $this->postJson(danceTestUrl('family/checkout'), ['revision' => $valid])->assertCreated()
        ->assertJsonPath('registrations.0.dancers.0.name', 'Younger')->assertJsonPath('registrations.1.dancers.0.name', 'Older');
    $this->getJson(danceTestUrl('family'))->assertJsonPath('cart', null)->assertJsonCount(2, 'registrations');
    $this->postJson(danceTestUrl('family/checkout'), ['revision' => $valid])->assertConflict();
    Notification::assertSentOnDemandTimes(DanceStudioRegistrationUpdate::class, 3);
    foreach (config('dance.studio_notification_emails') as $email) {
        Notification::assertSentOnDemand(DanceStudioRegistrationUpdate::class,
            fn ($notification, $channels, $notifiable) => $notification->count === 2 && $notifiable->routes['mail'] === $email);
    }
});
