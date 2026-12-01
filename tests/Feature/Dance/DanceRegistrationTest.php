<?php

use App\Http\Middleware\DanceStudioAccess;
use App\Models\DanceRegistration;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Dance\DanceCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

test('a verified family can be admitted and revoked without any workspace permissions', function () {
    $parent = User::factory()->create(['is_active' => true, 'role' => 'member']);
    $this->getJson(danceTestUrl('family'))->assertUnauthorized();
    $this->actingAs($parent)->getJson(danceTestUrl('family'))->assertForbidden();
    $this->actingAs($this->danceStaff)->postJson(danceTestUrl('studio/families'), ['email' => $parent->email, 'action' => 'grant'])->assertOk();
    $this->actingAs($parent)->getJson(danceTestUrl('family'))->assertOk()->assertJsonPath('user.isAdmin', false);
    $this->getJson(danceTestUrl('studio'))->assertForbidden();
    $this->postJson(danceTestUrl('studio/families'), ['email' => 'another@example.test', 'action' => 'grant'])->assertForbidden();
    $this->assertDatabaseMissing('tenant_user', ['user_id' => $parent->id, 'tenant_id' => 23]);
    $this->withHeader('Origin', 'https://other.theeverbranch.com')->postJson(danceTestUrl('family'), danceTestPayload())->assertForbidden();
    $this->flushHeaders();
    $this->actingAs($this->danceStaff)->postJson(danceTestUrl('studio/families'), ['email' => $parent->email, 'action' => 'revoke'])->assertOk();
    $this->actingAs($parent)->getJson(danceTestUrl('family'))->assertForbidden();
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
        DB::table('dance_family_access')->insert(['tenant_id' => 23, 'email' => strtolower($parent->email)]);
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
    $this->postJson(danceTestUrl('family'), danceTestPayload('coop-elementary', null, 8))->assertCreated();
    $programs = collect(DanceCatalog::programs())->keyBy('id');
    expect($programs['tuesday-family']['priceLabel'])->toBe('$20 per family per week')
        ->and($programs['barclay']['priceLabel'])->toBe('$10 per family')
        ->and($programs['friday-ultra-minis']['priceLabel'])->toBe('$10 per family');
});

test('dated camps close one calendar month ahead and preserve their registration history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'America/New_York'));
    $this->actingAs($this->danceStaff);
    $holiday = 'camp-christmas-younger';
    $camps = collect($this->getJson(danceTestUrl('availability'))->assertOk()->json('camps'))->keyBy('programId');
    expect($camps[$holiday])->toMatchArray(['startDate' => '2026-12-07', 'deadline' => '2026-11-07', 'open' => false]);
    $this->postJson(danceTestUrl('family'), danceTestPayload($holiday, null) + ['campStartDate' => '2026-12-07'])->assertConflict();
    $this->postJson(danceTestUrl('studio/camps'), ['programId' => $holiday, 'startDate' => null])->assertUnprocessable();
    $camp = 'camp-summer-younger';
    $pending = $this->postJson(danceTestUrl('family'), danceTestPayload($camp, null))->assertCreated()->assertJsonPath('registration.status', 'interested');
    $this->postJson(danceTestUrl('studio/'.$pending->json('registration.id')), ['action' => 'contact'])->assertOk();
    $this->postJson(danceTestUrl('studio/camps'), ['programId' => $camp, 'startDate' => '2028-03-31'])->assertOk()->assertJsonPath('camp.deadline', '2028-02-29');
    $this->postJson(danceTestUrl('family'), danceTestPayload($camp, null))->assertConflict();
    $dated = danceTestPayload($camp, null) + ['campStartDate' => '2028-03-31'];
    $this->travelTo(CarbonImmutable::parse('2028-02-29 23:59', 'America/New_York'));
    $this->postJson(danceTestUrl('family'), $dated)->assertCreated()->assertJsonPath('registration.status', 'requested');
    $this->travelTo(CarbonImmutable::parse('2028-03-01 00:00', 'America/New_York'));
    $this->getJson(danceTestUrl('availability'))->assertJsonPath('camps.0.open', false);
    $this->postJson(danceTestUrl('family'), $dated)->assertConflict();
});
