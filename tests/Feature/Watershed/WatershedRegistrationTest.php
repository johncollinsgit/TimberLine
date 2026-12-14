<?php

use App\Mail\WatershedMail;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\Community\CommunityWebPush;
use App\Services\Soccer\SoccerStore;
use App\Services\Soccer\WrenSignupSms;
use App\Services\Watershed\WatershedAuth;
use App\Services\Watershed\WatershedPlacement;
use App\Services\Watershed\WatershedRegistration;
use App\Services\Watershed\WatershedStore;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    config(['watershed.enabled' => true, 'watershed.spring_2027_standard_cents' => 9100, 'watershed.spring_2027_returning_cents' => 6300, 'soccer.enabled' => true, 'watershed.bridge_secret' => str_repeat('k', 40), 'logging.default' => 'null']);
    $this->tenant = Tenant::create(['name' => 'Fictional Wren', 'slug' => 'wren-family-soccer']);
    TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['workspace_focus' => 'soccer']]);
    TenantModuleState::create(['tenant_id' => $this->tenant->id, 'module_key' => 'soccer', 'enabled_override' => true]);
    $this->s = app(WatershedStore::class);
    $this->shared = app(SoccerStore::class);
    $this->svc = app(WatershedRegistration::class);
    $this->term = $this->s->insert('terms', $this->tenant->id, ['term_key' => 'spring-2027', 'name' => 'Spring 2027', 'school_year' => 2026, 'registration_open' => true]);
    $this->fid = $this->shared->insert('families', $this->tenant->id, ['email' => 'fictional@example.com', 'profile' => $this->shared->encrypt(['parentName' => 'Example Parent', 'phone' => '+18645550123', 'emergencyContact' => 'Example Contact', 'emergencyPhone' => '+18645550124'])]);
    $this->family = $this->shared->row('families', $this->tenant->id, $this->fid);
    $this->pid = $this->shared->insert('players', $this->tenant->id, ['family_id' => $this->fid, 'name' => 'Example Child', 'birthday' => '2022-09-01', 'profile' => $this->shared->encrypt([])]);
    $this->submission = ['term_id' => $this->term, 'request_id' => (string) Str::uuid(), 'expected_version' => 0, 'expected_paid_student_cents' => 9100, 'teaching' => true, 'medicalReviewed' => true, 'guardianAccepted' => true, 'releaseAccepted' => true, 'guardianSignature' => 'Example Parent', 'releaseSignature' => 'Example Parent', 'children' => [['player_id' => $this->pid, 'grade' => -1, 'class' => 'kinder', 'reason' => '', 'medical' => ['allergies' => 'no', 'epipen' => 'no']]]];
    Mail::fake();
    Http::preventStrayRequests();
});
it('uses inclusive September 1 entry boundaries and grows the oldest class annually', function () {
    $p = app(WatershedPlacement::class);
    foreach (['2023-09-02' => [-2, 'nursery'], '2023-09-01' => [-1, 'kinder'], '2021-09-02' => [-1, 'kinder'], '2021-09-01' => [0, 'kinder'], '2020-09-01' => [1, 'lower'], '2017-09-01' => [4, 'upper'], '2015-09-01' => [6, 'upper']] as $dob => $expected) {
        $a = $p->assess($dob, 2026);
        expect([$a['grade'], $a['class']])->toBe($expected);
    }
    expect($p->assess('2014-09-01', 2026)['eligible'])->toBeFalse()->and($p->assess('2014-09-01', 2027)['eligible'])->toBeFalse()->and($p->assess('2015-09-01', 2027)['grade'])->toBe(7)->and($p->maximum(2027))->toBe(7);
});
it('holds new families without an invoice and preserves immutable semester releases', function () {
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('pending')->and($this->s->query('invoices', $this->tenant->id)->count())->toBe(0);
    $release = $this->s->query('releases', $this->tenant->id)->sole();
    expect($this->s->decrypt($release->answers)['guardianSignature'])->toBe('Example Parent')->and($this->shared->query('releases', $this->tenant->id)->count())->toBe(0);
    expect($this->svc->submit($this->tenant->id, $this->family, $this->submission))->toBe($id)->and($this->s->query('releases', $this->tenant->id)->count())->toBe(1);
});
it('automatically accepts complete preapproved families and uses the regular fee without returning enrollment', function () {
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('accepted')->and($this->s->query('invoices', $this->tenant->id)->sole()->amount_cents)->toBe(9100)->and($this->svc->profile($this->tenant->id, $this->family)['applications']->first()['releases'])->toHaveCount(1);
});
it('privately quotes the matched Watershed household for every paying sibling while Nursery stays free', function () {
    $tenant = $this->tenant->id;
    $this->s->insert('imports', $tenant, ['family_id' => $this->fid, 'fingerprint' => hash('sha256', 'returning fixture'), 'payload' => $this->s->encrypt([])]);
    $quote = $this->svc->profile($tenant, $this->family)['tuition'];
    expect($quote)->toBe(['paid_student_cents' => 6300, 'grandfathered' => true]);
    $otherId = $this->shared->insert('families', $tenant, ['email' => 'other@example.test', 'profile' => $this->shared->encrypt([])]);
    expect($this->svc->profile($tenant, $this->shared->row('families', $tenant, $otherId))['tuition'])
        ->toBe(['paid_student_cents' => 9100, 'grandfathered' => false]);
    $request = \Illuminate\Http\Request::create('/api/watershed/portal/info');
    $request->attributes->set('watershed_tenant', $this->tenant);
    $controller = app(\App\Http\Controllers\Watershed\WatershedPortalController::class);
    expect($controller->handle($request, 'info')->getData(true))->not->toHaveKey('tuition');
    expect(fn () => $controller->handle($request, 'profile'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    foreach ([['Sibling', '2020-09-01', 1, 'lower'], ['Baby', '2025-01-01', -2, 'nursery']] as [$name, $birthday, $grade, $group]) {
        $player = $this->svc->child($tenant, $this->family, ['name' => $name, 'birthday' => $birthday]);
        $this->submission['children'][] = [...$this->submission['children'][0], 'player_id' => $player, 'grade' => $grade, 'class' => $group];
    }
    $this->submission['expected_paid_student_cents'] = $quote['paid_student_cents'];
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    $this->svc->decision($tenant, $id, 1, 'accept', null, null, 1);
    $app = $this->svc->profile($tenant, $this->family)['applications']->first();
    expect($app['payload']['tuition'])->toBe($quote)->and($app['invoice']['amount_cents'])->toBe(2 * $quote['paid_student_cents']);
});

it('recognizes a prior accepted Watershed semester and excludes pending and future applications', function () {
    $tenant = $this->tenant->id;
    $future = $this->s->insert('terms', $tenant, ['term_key' => 'fall-2027', 'name' => 'Fall 2027', 'school_year' => 2027, 'registration_open' => true]);
    $past = $this->s->insert('terms', $tenant, ['term_key' => 'fall-2026', 'name' => 'Fall 2026', 'school_year' => 2026, 'registration_open' => true]);
    $futureId = $this->svc->submit($tenant, $this->family, [...$this->submission, 'term_id' => $future, 'request_id' => (string) Str::uuid(),
        'children' => [[...$this->submission['children'][0], 'grade' => 0]]]);
    $this->svc->decision($tenant, $futureId, 1, 'accept', null, null, 1);
    $pastId = $this->svc->submit($tenant, $this->family, [...$this->submission, 'term_id' => $past, 'request_id' => (string) Str::uuid()]);
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    expect($this->s->decrypt($this->s->row('applications', $tenant, $id)->payload)['tuition']['grandfathered'])->toBeFalse();
    $this->svc->decision($tenant, $pastId, 1, 'accept', null, null, 1);
    $this->svc->decision($tenant, $id, 1, 'accept', null, null, 1);
    $app = $this->s->row('applications', $tenant, $id);
    expect($app->amount_cents)->toBe(6300)->and($this->s->decrypt($app->payload)['tuition']['grandfathered'])->toBeTrue();
    expect($this->s->row('applications', $tenant, $pastId)->amount_cents)->toBe($this->s->row('applications', $tenant, $futureId)->amount_cents)
        ->and($this->svc->profile($tenant, $this->family)['tuition']['grandfathered'])->toBeFalse();
});

it('rejects an out-of-date or missing private rate without creating a signature or invoice', function () {
    $tenant = $this->tenant->id;
    foreach ([6300, null] as $expected) {
        $d = [...$this->submission, 'expected_paid_student_cents' => $expected, 'grandfathered' => true];
        expect(fn () => $this->svc->submit($tenant, $this->family, $d))->toThrow('Reload your registration');
    }
    config(['watershed.spring_2027_standard_cents' => null]);
    expect($this->svc->profile($tenant, $this->family)['tuition'])->toBeNull();
    expect(fn () => $this->svc->submit($tenant, $this->family, $this->submission))->toThrow('Tuition is temporarily unavailable');
    foreach (['applications', 'releases', 'invoices', 'deliveries'] as $table) {
        expect($this->s->query($table, $tenant)->count())->toBe(0);
    }
});

it('honors the fee ceiling on an earlier pending submission and preserves the issued invoice', function () {
    $tenant = $this->tenant->id;
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    $payload = $this->s->decrypt($this->s->row('applications', $tenant, $id)->payload);
    unset($payload['tuition']);
    $this->s->query('applications', $tenant)->where('id', $id)->update(['payload' => $this->s->encrypt($payload)]);
    $this->svc->decision($tenant, $id, 1, 'accept', null, null, 1);
    $invoice = $this->s->query('invoices', $tenant)->where('application_id', $id)->sole();
    expect($invoice->amount_cents)->toBe(7500);
    $this->s->insert('imports', $tenant, ['family_id' => $this->fid, 'fingerprint' => hash('sha256', 'late fixture'), 'payload' => $this->s->encrypt([])]);
    $profile = $this->svc->profile($tenant, $this->family);
    expect($profile['tuition']['grandfathered'])->toBeTrue()->and($profile['applications']->first()['invoice']['amount_cents'])->toBe($invoice->amount_cents);
});

it('holds a younger child requested into Kinder until leadership resolves the placement and charges by class', function () {
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2024-01-01']);
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $this->submission['children'][0]['reason'] = 'Ready to participate with older siblings.';
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('pending');
    $this->svc->decision($this->tenant->id, $id, 1, 'approve-placement', $this->pid, 'Reviewed with parent.', 1);
    expect($this->s->row('applications', $this->tenant->id, $id)->amount_cents)->toBe(9100)->and($this->s->query('adjustments', $this->tenant->id)->count())->toBe(1);
});
it('flags the child’s requested and recommended placement and sends the branded approval email', function () {
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'role' => 'admin']);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2024-01-01']);
    $this->submission['children'][0]['reason'] = 'Ready to participate with older siblings.';
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $scope = ['tenant' => $this->tenant->slug];

    $this->actingAs($leader)->get(route('watershed.workspace', $scope))->assertOk()
        ->assertSeeText('1 placement request to review')
        ->assertSeeText('Age 2 at the September 1, 2026 cutoff')
        ->assertSeeText('Outside recommended placement')
        ->assertSeeText('Kinder (age 3 through kindergarten)')
        ->assertSeeText('Nursery (under age 3)')
        ->assertSeeText('Approve requested placement')->assertSeeText('Use Nursery');

    $this->post(route('watershed.action', ['action' => 'approve-placement', ...$scope]), [
        'application_id' => $id, 'player_id' => $this->pid, 'version' => 1,
    ])->assertRedirect();
    $this->get(route('watershed.workspace', $scope))->assertOk()
        ->assertSeeText('Placement exception approved')
        ->assertDontSeeText('Use Nursery');

    $this->artisan('watershed:process')->assertSuccessful();
    Mail::assertSent(WatershedMail::class, function (WatershedMail $mail) {
        if ($mail->heading !== 'Your Watershed family is accepted' || ! $mail->hasTo($this->family->email)) {
            return false;
        }

        $notice = 'After the first two weeks of classes, we’ll contact you if your child’s teachers determine that a different class would be a better fit.';
        $mail->assertSeeInHtml('https://watershedfellowship.com/watershed-mark.png');
        $mail->assertSeeInHtml($notice);
        $mail->assertSeeInText($notice);
        $mail->assertDontSeeInHtml('Example Child');

        return true;
    });
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('accepted')
        ->and($this->s->query('invoices', $this->tenant->id)->count())->toBe(1);

});

it('requires a reason and prevents edited grade fields from bypassing the maximum', function () {
    $this->submission['children'][0]['grade'] = 1;
    $this->submission['children'][0]['class'] = 'lower';
    expect(fn () => $this->svc->submit($this->tenant->id, $this->family, $this->submission))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2014-09-01']);
    $this->submission['children'][0]['reason'] = 'Please place lower';
    expect(fn () => $this->svc->submit($this->tenant->id, $this->family, $this->submission))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
it('completes free Nursery registrations without a payment attempt', function () {
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2024-01-01']);
    $this->submission['children'][0]['grade'] = -2;
    $this->submission['children'][0]['class'] = 'nursery';
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('registered')->and($this->s->query('invoices', $this->tenant->id)->count())->toBe(0);
});
it('assigns the recommended class and completes approval when leadership denies an exception', function () {
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2024-01-01']);
    $this->submission['children'][0]['reason'] = 'Request Kinder with siblings.';
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $originalRelease = (array) $this->s->query('releases', $this->tenant->id)->sole();

    $this->svc->decision($this->tenant->id, $id, 1, 'decline-placement', $this->pid, 'Nursery for the first two weeks.', 1);
    $application = $this->s->row('applications', $this->tenant->id, $id);
    $child = $this->s->decrypt($application->payload)['children'][0];
    expect($application->status)->toBe('registered')
        ->and($application->amount_cents)->toBe(0)
        ->and($child['class'])->toBe('nursery')
        ->and($child['grade'])->toBe(-2)
        ->and($child['placement_status'])->toBe('approved')
        ->and($child['requested_class'])->toBe('kinder')
        ->and($child['leadership_note'])->toBe('Nursery for the first two weeks.')
        ->and($this->s->decrypt($this->s->query('adjustments', $this->tenant->id)->sole()->payload)['class'])->toBe('nursery')
        ->and((array) $this->s->query('releases', $this->tenant->id)->sole())->toBe($originalRelease)
        ->and($this->s->query('invoices', $this->tenant->id)->count())->toBe(0);
    expect(fn () => $this->svc->decision($this->tenant->id, $id, 1, 'accept', null, null, 1))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('keeps a family pending until leadership resolves every sibling and then accepts once', function () {
    $sibling = $this->shared->insert('players', $this->tenant->id, [
        'family_id' => $this->fid, 'name' => 'Example Sibling', 'birthday' => '2022-01-01', 'profile' => $this->shared->encrypt([]),
    ]);
    $this->submission['children'][0]['grade'] = 1;
    $this->submission['children'][0]['class'] = 'lower';
    $this->submission['children'][0]['reason'] = 'A placement request.';
    $this->submission['children'][] = [...$this->submission['children'][0], 'player_id' => $sibling];
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $this->svc->decision($this->tenant->id, $id, 1, 'decline-placement', $this->pid, 'Use the recommended class.', 1);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('pending')
        ->and($this->s->query('invoices', $this->tenant->id)->count())->toBe(0);
    $this->svc->decision($this->tenant->id, $id, 2, 'approve-placement', $sibling, 'Approved after review.', 1);

    $application = $this->s->row('applications', $this->tenant->id, $id);
    $payload = $this->s->decrypt($application->payload);
    expect($application->status)->toBe('accepted')
        ->and(array_column($payload['children'], 'placement_status'))->toBe(['approved', 'approved'])
        ->and($payload['children'][0]['class'])->toBe('kinder')
        ->and($payload['children'][1]['class'])->toBe('lower')
        ->and($this->s->query('invoices', $this->tenant->id)->sole()->amount_cents)->toBe(18200);
    expect(fn () => $this->svc->decision($this->tenant->id, $id, 2, 'approve-placement', $sibling, null, 1))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->s->query('invoices', $this->tenant->id)->count())->toBe(1);
});

it('lets leadership approve an older parent review without new signatures', function () {
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'role' => 'admin']);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['birthday' => '2024-01-01']);
    $this->submission['children'][0]['reason'] = 'An older placement request.';
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $application = $this->s->row('applications', $this->tenant->id, $id);
    $payload = $this->s->decrypt($application->payload);
    $payload['children'][0]['placement_status'] = 'declined';
    $payload['children'][0]['leadership_note'] = 'Use Nursery and observe for two weeks.';
    $this->s->query('applications', $this->tenant->id)->where('id', $id)->update([
        'status' => 'needs_parent_review', 'version' => 2, 'payload' => $this->s->encrypt($payload),
    ]);

    $profile = $this->svc->profile($this->tenant->id, $this->family)['applications']->sole();
    expect($profile['status'])->toBe('pending')
        ->and($profile['payload']['children'][0]['class'])->toBe('nursery')
        ->and($profile['payload']['children'][0]['placement_status'])->toBe('approved');
    $this->actingAs($leader)->post(route('watershed.action', ['action' => 'accept', 'tenant' => $this->tenant->slug]), [
        'application_id' => $id, 'version' => 2,
    ])->assertRedirect();
    $application = $this->s->row('applications', $this->tenant->id, $id);
    $child = $this->s->decrypt($application->payload)['children'][0];
    expect($application->status)->toBe('registered')
        ->and($child['class'])->toBe('nursery')
        ->and($child['leadership_note'])->toBe('Use Nursery and observe for two weeks.')
        ->and($this->s->query('releases', $this->tenant->id)->count())->toBe(1);
});
it('reuses approvals within the year but signs fresh releases each semester', function () {
    $this->submission['children'][0]['grade'] = 1;
    $this->submission['children'][0]['class'] = 'lower';
    $this->submission['children'][0]['reason'] = 'Request';
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $this->svc->decision($this->tenant->id, $id, 1, 'approve-placement', $this->pid, null, 1);
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $term = $this->s->insert('terms', $this->tenant->id, ['term_key' => 'second-test', 'name' => 'Second Semester', 'school_year' => 2026, 'registration_open' => true]);
    $this->submission['term_id'] = $term;
    $this->submission['request_id'] = (string) Str::uuid();
    $next = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    expect($this->s->row('applications', $this->tenant->id, $next)->status)->toBe('accepted')->and($this->s->query('releases', $this->tenant->id)->count())->toBe(2);
});
it('does not change Wren SMS consent while saving shared contacts', function () {
    $this->shared->query('families', $this->tenant->id)->where('id', $this->fid)->update(['sms_consent_at' => '2026-01-01 00:00:00']);
    $this->svc->contact($this->tenant->id, $this->family, ['parentName' => 'Parent', 'phone' => '+18645550123', 'emergencyContact' => 'Contact', 'emergencyPhone' => '+18645550124']);
    expect($this->shared->row('families', $this->tenant->id, $this->fid)->sms_consent_at)->not->toBeNull();
});
it('reuses verified family identity but isolates Watershed challenges and sessions', function () {
    $auth = app(WatershedAuth::class);
    $auth->code($this->tenant->id, 'fictional@example.com');
    Mail::assertSent(\App\Mail\WatershedMail::class, function ($mail) use ($auth) {
        $token = $auth->verify($this->tenant->id, 'fictional@example.com', $mail->code);
        expect($auth->family($this->tenant->id, $token)->id)->toBe($this->fid);

        return true;
    });
    expect($this->shared->query('families', $this->tenant->id)->count())->toBe(1)->and($this->shared->query('sessions', $this->tenant->id)->count())->toBe(0);
});
it('blocks unsigned bridge traffic and requires authenticated household ownership', function () {
    $this->getJson('/api/watershed/portal/profile')->assertUnauthorized();
    $other = $this->shared->insert('families', $this->tenant->id, ['email' => 'another@example.com', 'profile' => $this->shared->encrypt([])]);
    expect(fn () => $this->svc->child($this->tenant->id, $this->shared->row('families', $this->tenant->id, $other), ['id' => $this->pid, 'name' => 'Changed', 'birthday' => '2022-09-01']))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
it('allows only the named active tenant leaders to administer Watershed', function () {
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(), 'role' => 'admin']);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($leader)->get('/watershed?tenant=wren-family-soccer')->assertOk()->assertSeeText('Family preapproval');
    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(), 'role' => 'admin']);
    $other->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($other)->get('/watershed?tenant=wren-family-soccer')->assertForbidden();
});
it('opens both authorized programs from the Watershed Fellowship workspace', function () {
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(), 'role' => 'admin']);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $scope = ['tenant' => $this->tenant->slug];
    $hub = route('watershed.fellowship', $scope);
    $soccer = route('soccer.workspace', $scope);
    $coOp = route('watershed.workspace', $scope);

    expect(\App\Support\Auth\HomeRedirect::pathFor($leader, $this->tenant))
        ->toBe(route('watershed.fellowship', $scope, absolute: false));
    $this->actingAs($leader)->get(route('dashboard', $scope))->assertRedirect($hub);
    $this->get($hub)->assertOk()
        ->assertSee('community-assets/soccer.webp')->assertSee('community-assets/watershed.webp')
        ->assertSee($soccer)->assertSee($coOp)
        ->assertSee('data-sidebar-key="fellowship-soccer"', false)
        ->assertSee('data-sidebar-key="fellowship-co-op"', false)
        ->assertDontSee('data-sidebar-key="soccer-players"', false);
    $this->get($soccer)->assertOk()
        ->assertSeeText('Back to Watershed Fellowship')
        ->assertSee('data-sidebar-key="soccer-players"', false)
        ->assertDontSee('data-sidebar-key="co-op-class-rosters"', false);
    $this->get($coOp)->assertOk()
        ->assertSeeText('Back to Watershed Fellowship')
        ->assertSee($coOp.'#class-rosters')->assertSee('id="class-rosters"', false)
        ->assertDontSee('data-sidebar-key="soccer-players"', false);

    $other = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now(), 'role' => 'admin']);
    $other->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($other)->get($hub)->assertForbidden();
    $this->get(route('dashboard', $scope))->assertRedirect($soccer);
    $this->get($soccer)->assertOk()->assertDontSeeText('Back to Watershed Fellowship')->assertDontSeeText('Watershed Co-op');
});

it('exports the immutable signed snapshot for the church renderer without losing long notes', function () {
    $notes = str_repeat('Detailed care instructions. ', 65);
    $this->submission['children'][0]['medical']['comments'] = $notes;
    $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $release = $this->s->query('releases', $this->tenant->id)->sole();
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['name' => 'Later name']);
    $response = app(\App\Services\Watershed\WatershedReleaseExport::class)->response($release);
    $data = $response->getData(true);
    expect($data['playerName'])->toBe('Example Child')->and($data['answers']['comments'])->toBe($notes)
        ->and($data['answers']['guardianSignature'])->toBe('Example Parent')->and($data['season_key'])->toBe('spring-2027')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('prefills medical answers from both Wren seasons while keeping canonical edits and pickup phones', function () {
    foreach (['fall-2026' => '2026-08-01', 'spring-2027' => '2026-11-01'] as $season => $date) {
        $this->shared->insert('releases', $this->tenant->id, ['family_id' => $this->fid, 'player_id' => $this->pid, 'season_key' => $season, 'source_key' => (string) Str::uuid(), 'form_version' => 'fixture', 'answers' => $this->shared->encrypt(['allergies' => 'yes', 'allergenList' => $season]), 'sha256' => hash('sha256', $season), 'signed_at' => $date]);
    }
    $this->shared->query('players', $this->tenant->id)->where('id', $this->pid)->update(['profile' => $this->shared->encrypt(['allergenList' => 'Parent reviewed details'])]);
    $this->svc->contact($this->tenant->id, $this->family, [...$this->shared->decrypt($this->family->profile), 'pickupPhone' => '8645550125']);
    $profile = $this->svc->profile($this->tenant->id, $this->shared->row('families', $this->tenant->id, $this->fid));
    expect($profile['children']->first()['medical'])->toBe(['allergies' => 'yes', 'allergenList' => 'Parent reviewed details'])
        ->and($profile['family']['profile']['pickupPhone'])->toBe('8645550125');
});

it('requires an unexpired signed export link and rechecks current leadership access', function () {
    $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $id = $this->s->query('releases', $this->tenant->id)->sole()->id;
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'email_verified_at' => now()]);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('watershed.release-data', now()->addMinutes(5), ['id' => $id, 'actor' => $leader->id], absolute: false);
    $this->getJson('/api/watershed/release-data/'.$id.'?actor='.$leader->id)->assertForbidden();
    $this->getJson($url)->assertOk()->assertJsonPath('playerName', 'Example Child');
    $this->getJson($url.'&tenant=unrelated')->assertForbidden();
    $leader->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->getJson($url)->assertForbidden();
    $leader->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => true]);
    $this->travel(6)->minutes();
    $this->getJson($url)->assertForbidden();
});

it('keeps parent release exports within the authenticated household', function () {
    $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $id = $this->s->query('releases', $this->tenant->id)->sole()->id;
    $token = 'fictional-export-session';
    $session = $this->s->insert('sessions', $this->tenant->id, ['family_id' => $this->fid, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour()]);
    $request = \Illuminate\Http\Request::create('/api/watershed/portal/release', 'POST', ['release_id' => $id]);
    $request->headers->set('X-Watershed-Session', $token);
    $request->attributes->set('watershed_tenant', $this->tenant);
    $controller = app(\App\Http\Controllers\Watershed\WatershedPortalController::class);
    expect($controller->handle($request, 'release')->getData(true)['playerName'])->toBe('Example Child');
    $other = $this->shared->insert('families', $this->tenant->id, ['email' => 'other@example.test', 'profile' => $this->shared->encrypt([])]);
    $this->s->query('sessions', $this->tenant->id)->where('id', $session)->update(['family_id' => $other]);
    expect(fn () => $controller->handle($request, 'release'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('rejects checkout before acceptance and across households', function () {
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $invoice = $this->s->insert('invoices', $this->tenant->id, ['application_id' => $id, 'amount_cents' => 7500]);
    expect(fn () => app(\App\Services\Watershed\WatershedPayment::class)->checkout($this->tenant->id, 'another-family', $invoice))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Http::assertNothingSent();
});

it('recovers uncertain checkout with the same frozen provider request and confirms payment only once', function () {
    config(['services.stripe.secret' => 'test-key']);
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $invoice = $this->s->query('invoices', $this->tenant->id)->sole();
    $ready = Mockery::mock(\App\Services\Billing\TenantPaymentsReadinessService::class);
    $ready->shouldReceive('readinessFor')->andReturn(['ready' => true, 'account' => (object) ['provider_account_id' => 'acct_fixture']]);
    app()->instance(\App\Services\Billing\TenantPaymentsReadinessService::class, $ready);
    $attempts = [];
    Http::fake(function ($request) use (&$attempts, $invoice) {
        if ($request->method() === 'POST') {
            $attempts[] = ['key' => $request->header('Idempotency-Key'), 'body' => $request->data()];
            if (count($attempts) === 1) {
                throw new \Illuminate\Http\Client\ConnectionException('Synthetic timeout');
            }

            return Http::response(['id' => 'cs_fixture', 'url' => 'https://checkout.stripe.com/fixture']);
        }

        return Http::response(['id' => 'cs_fixture', 'payment_status' => 'paid', 'currency' => 'usd', 'amount_total' => $invoice->amount_cents, 'metadata' => ['watershed_invoice_id' => $invoice->id], 'payment_intent' => ['id' => 'pi_fixture', 'status' => 'succeeded', 'on_behalf_of' => 'acct_fixture', 'transfer_data' => ['destination' => 'acct_fixture']]]);
    });
    $payments = app(\App\Services\Watershed\WatershedPayment::class);
    expect(fn () => $payments->checkout($this->tenant->id, $this->fid, $invoice->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($this->s->row('invoices', $this->tenant->id, $invoice->id)->status)->toBe('unknown');
    expect($payments->checkout($this->tenant->id, $this->fid, $invoice->id))->toBe('https://checkout.stripe.com/fixture')->and($attempts[0])->toBe($attempts[1]);
    $payments->reconcile($this->tenant->id, $invoice->id);
    $payments->reconcile($this->tenant->id, $invoice->id);
    expect($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('registered')->and($this->s->query('events', $this->tenant->id)->where('action', 'payment_confirmed')->count())->toBe(1);
});

it('keeps mismatched payment evidence in review instead of confirming enrollment', function () {
    config(['services.stripe.secret' => 'test-key']);
    $this->svc->preapprove($this->tenant->id, $this->fid, true, 1);
    $id = $this->svc->submit($this->tenant->id, $this->family, $this->submission);
    $invoice = $this->s->query('invoices', $this->tenant->id)->sole();
    $this->s->query('invoices', $this->tenant->id)->where('id', $invoice->id)->update(['checkout_id' => 'cs_wrong', 'account_id' => 'acct_expected']);
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_wrong', 'payment_status' => 'paid', 'currency' => 'usd', 'amount_total' => 1, 'metadata' => ['watershed_invoice_id' => $invoice->id], 'payment_intent' => ['id' => 'pi_wrong', 'status' => 'succeeded', 'on_behalf_of' => 'acct_other', 'transfer_data' => ['destination' => 'acct_other']]])]);
    app(\App\Services\Watershed\WatershedPayment::class)->reconcile($this->tenant->id, $invoice->id);
    expect($this->s->row('invoices', $this->tenant->id, $invoice->id)->status)->toBe('review')->and($this->s->row('applications', $this->tenant->id, $id)->status)->toBe('accepted');
});

it('queues one organizer text on initial family submission while preserving the existing emails', function () {
    $tenant = $this->tenant->id;
    $payload = ['channel' => 'roster_sms', 'program' => 'watershed'];
    $daytime = false;
    $sms = $this->mock(WrenSignupSms::class);
    $sms->shouldReceive('payload')->once()->with($tenant, 'watershed')->andReturn($payload);
    $sms->shouldReceive('withinSendingHours')->andReturnUsing(function () use (&$daytime) {
        return $daytime;
    });

    $second = $this->svc->child($tenant, $this->family, ['name' => 'Example Sibling', 'birthday' => '2025-01-01']);
    $this->submission['children'][] = [...$this->submission['children'][0], 'player_id' => $second, 'grade' => -2, 'class' => 'nursery'];
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    expect($this->svc->submit($tenant, $this->family, $this->submission))->toBe($id);
    $this->svc->submit($tenant, $this->family, [...$this->submission, 'request_id' => (string) Str::uuid(), 'expected_version' => 1]);
    $this->svc->decision($tenant, $id, 2, 'accept', null, null, 1);

    $signup = $this->s->query('deliveries', $tenant)->where('delivery_key', 'like', 'signup:%')->sole();
    expect($signup->delivery_key)->toBe('signup:'.$id)->and($this->s->decrypt($signup->payload))->toBe($payload);
    $this->artisan('watershed:process')->assertSuccessful();
    Mail::assertSent(WatershedMail::class, fn ($mail) => $mail->hasTo($this->family->email) && $mail->heading === 'Application received');
    foreach (config('watershed.leaders') as $email) {
        Mail::assertSent(WatershedMail::class, fn ($mail) => $mail->hasTo($email) && $mail->heading === 'Watershed application received');
    }
    expect($this->s->row('deliveries', $tenant, $signup->id)->status)->toBe('pending');
    $daytime = true;
    $sms->shouldReceive('deliver')->once()->with($tenant, $payload, 'watershed:'.$signup->delivery_key.':1')
        ->andReturn(['status' => 'accepted', 'provider_message_id' => 'test-message', 'error' => null]);
    $this->artisan('watershed:process')->assertSuccessful();
    $this->artisan('watershed:process')->assertSuccessful();
    $sent = $this->s->row('deliveries', $tenant, $signup->id);
    expect($sent->status)->toBe('accepted')->and($sent->provider_message_id)->toBe('test-message');
});

it('bounds rate-limited Watershed signup retries and never retries ambiguous sends', function () {
    $tenant = $this->tenant->id;
    $payload = $this->s->encrypt(['channel' => 'roster_sms', 'program' => 'watershed']);
    $limited = $this->s->insert('deliveries', $tenant, ['delivery_key' => 'signup:rate-limited', 'payload' => $payload]);
    $unknown = $this->s->insert('deliveries', $tenant, ['delivery_key' => 'signup:unknown', 'payload' => $payload]);
    $sms = $this->mock(WrenSignupSms::class);
    $sms->shouldReceive('withinSendingHours')->andReturn(true);
    foreach (range(1, 5) as $attempt) {
        $sms->shouldReceive('deliver')->once()->with($tenant, Mockery::type('array'), 'watershed:signup:rate-limited:'.$attempt)
            ->andReturn(['status' => 'failed', 'provider_message_id' => null, 'error' => '20429']);
    }
    $sms->shouldReceive('deliver')->once()->with($tenant, Mockery::type('array'), 'watershed:signup:unknown:1')
        ->andThrow(new RuntimeException('timeout'));

    $this->artisan('watershed:process')->assertSuccessful();
    $this->artisan('watershed:process')->assertSuccessful();
    expect($this->s->row('deliveries', $tenant, $unknown)->status)->toBe('uncertain');
    $retry = $this->s->row('deliveries', $tenant, $limited);
    expect($retry->status)->toBe('retry')->and($this->s->decrypt($retry->payload)['attempts'])->toBe(1);
    foreach (range(1, 5) as $tick) {
        $this->travel(5)->minutes();
        $this->artisan('watershed:process')->assertSuccessful();
    }
    $final = $this->s->row('deliveries', $tenant, $limited);
    expect($final->status)->toBe('failed')->and($this->s->decrypt($final->payload)['attempts'])->toBe(5);
});

it('delivers newer Watershed emails when overnight signup texts fill the batch', function () {
    $tenant = $this->tenant->id;
    $payload = $this->s->encrypt(['channel' => 'roster_sms', 'program' => 'watershed']);
    foreach (range(1, 50) as $signup) {
        $this->s->insert('deliveries', $tenant, ['delivery_key' => 'signup:'.$signup, 'payload' => $payload, 'created_at' => now()->subHour()]);
    }
    $this->svc->notify($tenant, $this->family->email, 'Application received', 'We received your application.', 'night-test');
    $sms = $this->mock(WrenSignupSms::class);
    $sms->shouldReceive('withinSendingHours')->andReturn(false);
    $sms->shouldNotReceive('deliver');
    $this->artisan('watershed:process')->assertSuccessful();
    Mail::assertSent(WatershedMail::class, fn ($mail) => $mail->hasTo($this->family->email));
    expect($this->s->query('deliveries', $tenant)->where('status', 'pending')->count())->toBe(50);
});

it('freezes the subscribed device on the first Watershed submission and processes web push at night', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-30 21:30', 'America/New_York'));
    Mail::fake();
    $tenant = $this->tenant->id;
    $device = ['subscription_id' => 19, 'user_id' => 11, 'revision' => (string) Str::uuid()];
    $transport = $this->mock(CommunityWebPush::class);
    $transport->shouldReceive('recipients')->once()->with($tenant, 'watershed')->andReturn([$device]);
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    expect($this->svc->submit($tenant, $this->family, $this->submission))->toBe($id);
    $this->svc->submit($tenant, $this->family, [...$this->submission, 'request_id' => (string) Str::uuid(), 'expected_version' => 1]);
    $this->svc->decision($tenant, $id, 2, 'accept', null, null, 1);
    $row = $this->s->query('deliveries', $tenant)->where('delivery_key', 'like', 'push:%')->sole();
    $payload = $this->s->decrypt($row->payload);
    expect($payload)->toBe(['channel' => 'web_push', ...$device, 'term' => $this->submission['term_id']])
        ->and($row->payload)->not->toContain($device['revision']);
    $transport->shouldReceive('deliver')->once()->with($tenant, 'watershed', $payload, 'watershed:signup-push:'.$row->id)
        ->andThrow(new RuntimeException('uncertain request outcome'));
    $this->artisan('watershed:process')->assertSuccessful();
    $this->travel(6)->minutes();
    $this->artisan('watershed:process')->assertSuccessful();
    expect($this->s->row('deliveries', $tenant, $row->id)->status)->toBe('uncertain');
    Mail::assertSent(WatershedMail::class, fn ($mail) => $mail->hasTo($this->family->email) && $mail->heading === 'Application received');
});

it('delivers Watershed email even with a full backlog of Community web push jobs', function () {
    Mail::fake();
    $tenant = $this->tenant->id;
    $payload = $this->s->encrypt(['channel' => 'web_push', 'subscription_id' => 2, 'user_id' => 1, 'revision' => (string) Str::uuid()]);
    foreach (range(1, 50) as $application) {
        $this->s->insert('deliveries', $tenant, ['delivery_key' => 'push:2:'.$application, 'payload' => $payload, 'created_at' => now()->subHour()]);
    }
    $this->mock(CommunityWebPush::class)->shouldReceive('deliver')->andReturn(['status' => 'suppressed', 'error' => 'subscription_removed']);
    $this->svc->notify($tenant, $this->family->email, 'Application received', 'We received your application.', 'signup-push-backlog');
    $this->artisan('watershed:process')->assertSuccessful();
    Mail::assertSent(WatershedMail::class, fn ($mail) => $mail->hasTo($this->family->email));
    expect($this->s->query('deliveries', $tenant)->where('status', 'pending')->count())->toBeGreaterThan(0);
});

it('shows searchable household contacts and actual invoice state only to leadership', function () {
    $leader = User::factory()->create(['email' => config('watershed.leaders')[0], 'is_active' => true, 'role' => 'admin']);
    $leader->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    $tenant = $this->tenant->id;
    $this->shared->query('families', $tenant)->where('id', $this->fid)->update(['profile' => $this->shared->encrypt([
        ...$this->shared->decrypt($this->family->profile),
        'motherName' => 'Morgan Example', 'motherPhone' => '(864) 555-0101',
        'fatherName' => 'Jordan Example', 'fatherPhone' => '864-555-0102',
    ])]);
    $this->svc->preapprove($tenant, $this->fid, true, $leader->id);
    $id = $this->svc->submit($tenant, $this->family, $this->submission);
    $url = route('watershed.workspace', ['tenant' => $this->tenant->slug]);
    $response = $this->actingAs($leader)->get($url)->assertOk()
        ->assertSeeText('Search registrants')->assertSee('data-payment="Unpaid"', false)
        ->assertSeeTextInOrder(['Mother', 'Morgan Example', 'Father', 'Jordan Example'])
        ->assertSee('tel:8645550101')->assertSee('tel:8645550102')->assertSeeText('$91.00');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    preg_match('/data-registrant="([^"]+)"/', $response->getContent(), $matches);
    expect(json_decode(html_entity_decode($matches[1]), true))->toContain('Example Child', 'Morgan Example', 'Jordan Example', 'fictional@example.com');
    $this->s->query('invoices', $tenant)->where('application_id', $id)->update(['status' => 'paid', 'paid_at' => now()]);
    $this->get($url)->assertSee('data-payment="Paid"', false);
});
