<?php

use App\Models\FieldServiceFinancialDocument;
use App\Models\FieldServiceJob;
use App\Models\FieldServiceTimeSession;
use App\Models\FieldServiceVehicle;
use App\Models\FieldServiceWorkShift;
use App\Models\FleetLocationPoint;
use App\Models\FleetTrackingDevice;
use App\Models\FleetTrackingPolicyAcknowledgement;
use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantFleetTrackingSetting;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\FieldService\FieldServiceTimeClockService;
use App\Services\FieldService\FieldServiceWorkCandidateService;
use App\Services\FieldService\FieldServiceWorkforceService;
use App\Services\FieldService\TeamCommunicationService;
use App\Services\FleetTracking\FleetLocationIngestionService;
use App\Services\Integrations\Bouncie\BouncieConnector;
use App\Services\Tenancy\TenantEmployeeInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

test('the field clock enforces one active job and reconciles idempotent breaks and stop actions', function (): void {
    [$tenant, $employee] = fieldOperationsWorkspace('clock');
    $first = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Panel swap', 'status' => 'open', 'operational_status' => 'active']);
    $second = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Service call', 'status' => 'open', 'operational_status' => 'scheduled']);
    $clock = app(FieldServiceTimeClockService::class);

    // Keep the first interval on the same whole-second clock as the stored timestamps.
    $this->freezeSecond();
    $session = $clock->start($tenant, $employee, $first, '11111111-1111-4111-8111-111111111111');
    expect($clock->start($tenant, $employee, $first, '11111111-1111-4111-8111-111111111111')->id)->toBe($session->id)
        ->and($session->active_user_key)->toBe($employee->id);
    expect(fn () => $clock->start($tenant, $employee, $second, '22222222-2222-4222-8222-222222222222'))->toThrow(ValidationException::class);

    $this->travel(30)->minutes();
    expect($clock->startBreak($tenant, $employee, '33333333-3333-4333-8333-333333333333')->status)->toBe('paused');
    $this->travel(10)->minutes();
    expect($clock->resume($tenant, $employee, '44444444-4444-4444-8444-444444444444')->status)->toBe('running');
    $this->travel(20)->minutes();
    $stopped = $clock->stop($tenant, $employee, '55555555-5555-4555-8555-555555555555', 'Finished and cleaned up');

    expect($stopped->status)->toBe('submitted')
        ->and($stopped->active_user_key)->toBeNull()
        ->and($stopped->break_seconds)->toBe(600)
        ->and($stopped->duration_seconds)->toBe(3000)
        ->and($stopped->clock_out_notes)->toBe('Finished and cleaned up');
});

test('a tenant can require an assigned shift window before an employee clocks into the assigned job', function (): void {
    [$tenant, $employee] = fieldOperationsWorkspace('scheduled-clock');
    $job = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Scheduled panel swap', 'status' => 'open', 'operational_status' => 'scheduled']);
    $workforce = app(FieldServiceWorkforceService::class);
    $workforce->settings($tenant)->forceFill(['enforce_scheduled_clocking' => true, 'clock_early_minutes' => 15, 'clock_late_minutes' => 15])->save();
    $clock = app(FieldServiceTimeClockService::class);

    expect(fn () => $clock->start($tenant, $employee, $job, '12345678-1111-4111-8111-111111111111'))->toThrow(ValidationException::class);
    FieldServiceWorkShift::query()->create(['tenant_id' => $tenant->id, 'user_id' => $employee->id, 'field_service_job_id' => $job->id, 'status' => 'scheduled', 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHours(2), 'unpaid_break_minutes' => 30]);

    expect($clock->start($tenant, $employee, $job, '12345678-2222-4222-8222-222222222222')->status)->toBe('running');
});

test('employee timecard corrections retain the requested snapshot and return corrected sessions to review', function (): void {
    [$tenant, $employee] = fieldOperationsWorkspace('time-change');
    $manager = User::factory()->create();
    $manager->tenants()->attach($tenant->id, ['role' => 'manager', 'membership_active' => true]);
    $job = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Service correction', 'status' => 'open', 'operational_status' => 'active']);
    $clock = app(FieldServiceTimeClockService::class);
    $this->freezeSecond();
    $session = $clock->start($tenant, $employee, $job, '12345678-3333-4333-8333-333333333333');
    $this->travel(2)->hours();
    $session = $clock->stop($tenant, $employee, '12345678-4444-4444-8444-444444444444');
    $workforce = app(FieldServiceWorkforceService::class);
    $change = $workforce->requestSessionCorrection($tenant, $employee, $session, ['clocked_in_at' => $session->clocked_in_at->copy()->subMinutes(15)->toDateTimeString(), 'clocked_out_at' => $session->clocked_out_at->copy()->addMinutes(15)->toDateTimeString(), 'break_minutes' => 15, 'clock_out_notes' => 'Missed break'], 'I missed the first 15 minutes and a break.');
    $resolved = $workforce->resolveSessionCorrection($tenant, $manager, $change, 'approved', 'Reviewed against dispatch notes.');

    expect($resolved->status)->toBe('approved')
        ->and($resolved->before_snapshot['duration_seconds'])->toBe(7200)
        ->and($session->fresh()->status)->toBe('submitted')
        ->and($session->fresh()->break_seconds)->toBe(900)
        ->and($session->fresh()->reviewed_at)->toBeNull();
});

test('a signed Bouncie vehicle event maps only to the configured tenant device and deduplicates retries', function (): void {
    [$tenant] = fieldOperationsWorkspace('bouncie');
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['fleet', 'time_tracking', 'fleet_tracking'] as $module) {
        TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'configured']);
    }
    $vehicle = FieldServiceVehicle::query()->create(['tenant_id' => $tenant->id, 'name' => 'Service Van', 'status' => 'active']);
    FleetTrackingDevice::query()->create(['tenant_id' => $tenant->id, 'field_service_vehicle_id' => $vehicle->id, 'provider' => 'bouncie', 'external_device_id' => '8675309', 'status' => 'active']);
    TenantFleetTrackingSetting::query()->create(['tenant_id' => $tenant->id, 'bouncie_tracking_enabled' => true, 'policy_version' => '2026-08', 'policy_sha256' => hash('sha256', 'approved policy'), 'approval_basis' => 'owner', 'approval_reference' => 'Owner approval 2026-08-13', 'approved_at' => now(), 'retention_days' => 30]);
    config()->set('services.fleet_tracking.enabled', true);
    config()->set('services.fleet_tracking.bouncie_webhook_key', 'test-bouncie-key');
    $payload = ['id' => 'evt-1', 'type' => 'tripData', 'device' => ['imei' => '8675309'], 'location' => ['latitude' => 35.2271, 'longitude' => -80.8431], 'timestamp' => now()->toIso8601String()];
    $request = Request::create('/webhooks/bouncie', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BOUNCIE_AUTHORIZATION' => 'test-bouncie-key'], json_encode($payload, JSON_THROW_ON_ERROR));
    $service = app(FleetLocationIngestionService::class);

    expect($service->ingestBouncie($request))->toBe(['accepted' => 1, 'ignored' => 0]);
    expect($service->ingestBouncie($request))->toBe(['accepted' => 1, 'ignored' => 0])
        ->and(FleetLocationPoint::query()->forTenantId($tenant->id)->count())->toBe(1);
});

test('an administrator can activate company vehicle tracking with a recorded owner approval', function (): void {
    [$tenant, $admin] = fieldOperationsWorkspace('owner-approved-tracking', 'admin');
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['fleet', 'time_tracking', 'fleet_tracking'] as $module) {
        TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'configured']);
    }
    config()->set('services.fleet_tracking.enabled', true);
    $policy = 'Company vehicles are tracked for dispatch and safety. Phone sharing remains off.';
    $request = Request::create('/field-service/fleet-tracking/settings', 'POST', [
        'bouncie_tracking_enabled' => '1',
        'policy_version' => 'CUE-LT-2026-09',
        'policy_text' => $policy,
        'approval_reference' => 'Internal owner approval — Nate Collins — September 5, 2026',
        'retention_days' => '30',
        'approval_confirmed' => '1',
    ]);
    $request->setUserResolver(fn (): User => $admin);
    $request->attributes->set('current_tenant', $tenant);

    app(\App\Http\Controllers\FleetTrackingController::class)->updateSettings($request);

    $settings = TenantFleetTrackingSetting::query()->forTenantId($tenant->id)->sole();
    expect($settings->bouncie_tracking_enabled)->toBeTrue()
        ->and($settings->phone_tracking_enabled)->toBeFalse()
        ->and($settings->approval_basis)->toBe('owner')
        ->and($settings->approval_reference)->toContain('Nate Collins')
        ->and($settings->approved_by_user_id)->toBe($admin->id)
        ->and($settings->policy_sha256)->toBe(hash('sha256', $policy))
        ->and(app(\App\Services\FleetTracking\FleetTrackingAccessService::class)->isPolicyApproved($settings))->toBeTrue();
});

test('Bouncie OAuth stores a full tenant-scoped encrypted connection and rotates refresh tokens', function (): void {
    [$tenant] = fieldOperationsWorkspace('bouncie-oauth', 'admin');
    config()->set('services.fleet_tracking.bouncie_client_id', 'everbranch-test');
    config()->set('services.fleet_tracking.bouncie_client_secret', 'client-secret-test');
    config()->set('services.fleet_tracking.bouncie_redirect_uri', 'https://app.example.test/integrations/bouncie/callback');
    config()->set('services.fleet_tracking.bouncie_api_base', 'https://api.bouncie.dev/v1');
    config()->set('services.fleet_tracking.bouncie_token_url', 'https://auth.bouncie.com/oauth/token');
    Http::fake([
        'https://auth.bouncie.com/oauth/token' => Http::sequence()
            ->push(['access_token' => 'access-one', 'refresh_token' => 'refresh-one', 'expires_in' => 3600, 'token_type' => 'Bearer'])
            ->push(['access_token' => 'access-two', 'refresh_token' => 'refresh-two', 'expires_in' => 3600, 'token_type' => 'Bearer']),
        'https://api.bouncie.dev/v1/user' => Http::response(['id' => 'bouncie-user-42', 'email' => 'fleet@example.test', 'name' => 'Fleet Owner']),
    ]);
    $request = Request::create('/integrations/bouncie/callback?code=auth-code', 'GET');
    $request->attributes->set('bouncie_code_verifier', str_repeat('v', 64));
    $connector = app(BouncieConnector::class);

    $connection = $connector->handleCallback($tenant, $request);
    expect($connection->tenant_id)->toBe($tenant->id)
        ->and($connection->provider)->toBe('bouncie')
        ->and($connection->external_account_label)->toBe('Fleet Owner')
        ->and($connection->access_token)->toBe('access-one')
        ->and($connection->refresh_token)->toBe('refresh-one');

    $raw = DB::table('integration_connections')->where('id', $connection->id)->first();
    expect((string) $raw->access_token)->not->toContain('access-one')
        ->and((string) $raw->refresh_token)->not->toContain('refresh-one')
        ->and((string) $raw->external_account_secret)->not->toContain('bouncie-user-42');

    $connection->forceFill(['expires_at' => now()->subMinute()])->save();
    $refreshed = $connector->refresh($connection->fresh());
    expect($refreshed->access_token)->toBe('access-two')->and($refreshed->refresh_token)->toBe('refresh-two');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://auth.bouncie.com/oauth/token'
        && $request['client_id'] === 'everbranch-test'
        && $request['client_secret'] === 'client-secret-test');
});

test('an administrator can idempotently import and map every vehicle from the tenant Bouncie account', function (): void {
    [$tenant, $admin] = fieldOperationsWorkspace('bouncie-import', 'admin');
    $connection = IntegrationConnection::query()->create([
        'tenant_id' => $tenant->id,
        'provider' => 'bouncie',
        'status' => IntegrationConnection::STATUS_CONNECTED,
        'access_token' => 'tenant-access-token',
        'external_account_id' => hash('sha256', 'bouncie-import-account'),
        'external_account_label' => 'Fleet Owner',
    ]);
    config()->set('services.fleet_tracking.bouncie_api_base', 'https://api.bouncie.dev/v1');
    Http::fake([
        'https://api.bouncie.dev/v1/vehicles*' => Http::response([
            ['imei' => '867530900000001', 'nickName' => 'Service Van 1'],
            ['imei' => '867530900000002', 'nickName' => '', 'model' => ['year' => 2024, 'make' => 'Ford', 'name' => 'Transit']],
        ]),
    ]);

    $request = Request::create('/field-service/fleet-tracking/bouncie/sync-vehicles', 'POST');
    $request->setUserResolver(fn (): User => $admin);
    $request->attributes->set('current_tenant', $tenant);
    $controller = app(\App\Http\Controllers\FleetTrackingController::class);

    $controller->syncBouncieVehicles($request);
    $controller->syncBouncieVehicles($request);

    expect(FieldServiceVehicle::query()->forTenantId($tenant->id)->count())->toBe(2)
        ->and(FleetTrackingDevice::query()->forTenantId($tenant->id)->count())->toBe(2)
        ->and(FleetTrackingDevice::query()->forTenantId($tenant->id)->where('label', 'Service Van 1')->exists())->toBeTrue()
        ->and(FleetTrackingDevice::query()->forTenantId($tenant->id)->where('label', '2024 Ford Transit')->exists())->toBeTrue()
        ->and($connection->fresh()->access_token)->toBe('tenant-access-token');
});

test('a manager sees only current on-duty locations from their own workspace', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('crew-map', 'manager');
    $employee = User::factory()->create(['is_active' => true]);
    $employee->tenants()->attach($tenant->id, ['role' => 'member', 'membership_active' => true]);
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['fleet', 'time_tracking', 'fleet_tracking'] as $module) {
        TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'configured']);
    }
    config()->set('services.fleet_tracking.enabled', true);
    $settings = TenantFleetTrackingSetting::query()->create([
        'tenant_id' => $tenant->id, 'phone_tracking_enabled' => true, 'bouncie_tracking_enabled' => true, 'policy_version' => '2026-09',
        'policy_sha256' => hash('sha256', 'approved policy'), 'approval_basis' => 'owner',
        'approval_reference' => 'Owner approval 2026-09-05', 'approved_at' => now(), 'retention_days' => 30,
    ]);
    FleetTrackingPolicyAcknowledgement::query()->create([
        'tenant_id' => $tenant->id, 'user_id' => $employee->id, 'policy_version' => $settings->policy_version,
        'policy_sha256' => $settings->policy_sha256, 'accepted_at' => now(), 'acceptance_source' => 'mobile',
    ]);
    $job = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Smoke detector trim-out', 'status' => 'open', 'operational_status' => 'active']);
    $session = FieldServiceTimeSession::query()->create([
        'tenant_id' => $tenant->id, 'field_service_job_id' => $job->id, 'user_id' => $employee->id,
        'client_uuid' => '77777777-7777-4777-8777-777777777777', 'active_user_key' => $employee->id,
        'status' => 'running', 'clocked_in_at' => now()->subHour(), 'break_seconds' => 0, 'source' => 'mobile',
    ]);
    FleetLocationPoint::query()->create([
        'tenant_id' => $tenant->id, 'user_id' => $employee->id, 'field_service_time_session_id' => $session->id,
        'source' => 'mobile', 'event_key' => hash('sha256', 'crew-map-point'), 'latitude' => 34.8526,
        'longitude' => -82.3940, 'accuracy_meters' => 12, 'recorded_at' => now()->subSeconds(15), 'received_at' => now(),
    ]);
    $vehicle = FieldServiceVehicle::query()->create(['tenant_id' => $tenant->id, 'name' => 'Service Van 4', 'identifier' => 'VAN-4', 'status' => 'active']);
    $device = FleetTrackingDevice::query()->create(['tenant_id' => $tenant->id, 'field_service_vehicle_id' => $vehicle->id, 'provider' => 'bouncie', 'external_device_id' => '867530900000004', 'label' => 'Van 4', 'status' => 'active']);
    FleetLocationPoint::query()->create([
        'tenant_id' => $tenant->id, 'fleet_tracking_device_id' => $device->id, 'field_service_vehicle_id' => $vehicle->id,
        'source' => 'bouncie', 'event_key' => hash('sha256', 'crew-map-vehicle'), 'latitude' => 34.8530,
        'longitude' => -82.3950, 'recorded_at' => now()->subSeconds(20), 'received_at' => now(),
    ]);

    Sanctum::actingAs($manager, ['mobile:read']);
    $this->getJson('/api/mobile/v1/workspaces/'.$tenant->slug.'/field-service/crew-map')
        ->assertOk()
        ->assertJsonPath('tracking.available', true)
        ->assertJsonPath('summary.on_duty', 1)
        ->assertJsonPath('summary.sharing_now', 1)
        ->assertJsonPath('summary.tracked_vehicles', 1)
        ->assertJsonPath('vehicles.0.vehicle.name', 'Service Van 4')
        ->assertJsonFragment(['id' => $employee->id, 'name' => $employee->name, 'role' => 'member'])
        ->assertJsonFragment(['title' => 'Smoke detector trim-out'])
        ->assertJsonFragment(['freshness' => 'live']);

    $session->forceFill(['status' => 'paused', 'active_user_key' => null])->save();
    $this->getJson('/api/mobile/v1/workspaces/'.$tenant->slug.'/field-service/crew-map')
        ->assertOk()->assertJsonPath('summary.on_duty', 0)->assertJsonPath('summary.sharing_now', 0);
});

test('quickbooks estimates and unlinked open invoices enter an explicit tenant review queue', function (): void {
    [$tenant, $owner] = fieldOperationsWorkspace('candidates', 'admin');
    $estimate = FieldServiceFinancialDocument::query()->create(['tenant_id' => $tenant->id, 'source' => 'quickbooks', 'document_type' => 'estimate', 'external_id' => 'EST-1', 'document_number' => '101', 'status' => 'Pending', 'total_amount' => 1250, 'balance' => 1250]);
    FieldServiceFinancialDocument::query()->create(['tenant_id' => $tenant->id, 'source' => 'quickbooks', 'document_type' => 'invoice', 'external_id' => 'INV-PAID', 'status' => 'Paid', 'total_amount' => 200, 'balance' => 0]);
    $service = app(FieldServiceWorkCandidateService::class);

    $pending = $service->pending($tenant);
    expect($pending)->toHaveCount(1)->and($pending->first()->source_type)->toBe('estimate');
    $job = $service->createJob($tenant, $owner, $pending->first());

    expect($job->tenant_id)->toBe($tenant->id)
        ->and($job->operational_status)->toBe('needs_details')
        ->and($estimate->fresh()->field_service_job_id)->toBe($job->id)
        ->and($pending->first()->fresh()->status)->toBe('converted');
});

test('job channels are permission scoped and message client uuids are idempotent', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('channels', 'manager');
    $employee = User::factory()->create();
    $outsider = User::factory()->create();
    $employee->tenants()->attach($tenant->id, ['role' => 'member', 'membership_active' => true]);
    $outsider->tenants()->attach($tenant->id, ['role' => 'member', 'membership_active' => true]);
    $job = FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'assigned_user_id' => $employee->id, 'title' => 'Generator', 'status' => 'open', 'operational_status' => 'active']);
    $team = app(TeamCommunicationService::class);
    $channel = $team->jobChannel($tenant, $employee, $job);
    $uuid = '66666666-6666-4666-8666-666666666666';

    $first = $team->post($tenant, $employee, $channel, 'Bring the transfer switch.', $uuid, [$manager->id]);
    $second = $team->post($tenant, $employee, $channel, 'Duplicate retry', $uuid);

    expect($second->id)->toBe($first->id)->and($channel->messages()->count())->toBe(1);
    $team->assertAccess($tenant, $outsider, $channel);
    $foreign = User::factory()->create();
    expect(fn () => $team->assertAccess($tenant, $foreign, $channel))->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
});

test('employee invitations are single use and preserve an existing explicit tenant role', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('invites', 'manager');
    $employee = User::factory()->create(['email' => 'crew@example.com']);
    $employee->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => false]);
    $service = app(TenantEmployeeInvitationService::class);
    $result = $service->create($tenant, $manager, null, 'crew@example.com', 'member');
    parse_str((string) parse_url($result['invite_url'], PHP_URL_QUERY), $query);

    expect($service->accept($employee, $query['token'])->id)->toBe($tenant->id);
    $membership = $employee->tenants()->whereKey($tenant->id)->firstOrFail()->pivot;
    expect($membership->role)->toBe('admin')->and((bool) $membership->membership_active)->toBeTrue();
    expect(fn () => $service->accept($employee, $query['token']))->toThrow(ValidationException::class);
});

test('the text invitation link authenticates before joining the employee to the workspace', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('invite-link', 'manager');
    $employee = User::factory()->create(['email' => 'field-link@example.com']);
    $result = app(TenantEmployeeInvitationService::class)->create($tenant, $manager, null, $employee->email, 'member');
    parse_str((string) parse_url($result['invite_url'], PHP_URL_QUERY), $query);
    $path = '/join-team?token='.$query['token'];

    $this->get($path)->assertOk()->assertSee('Sign in to your account');
    $this->actingAs($employee)->get($path)->assertOk()->assertSee('Join '.$tenant->name);
    $this->post(route('employee-invitations.accept'), ['token' => $query['token']])->assertRedirect();

    $membership = $employee->tenants()->whereKey($tenant->id)->firstOrFail()->pivot;
    expect($membership->role)->toBe('member')->and((bool) $membership->membership_active)->toBeTrue();
});

test('an email-bound invitation lets a new employee create a limited login once', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('invite-new-login', 'manager');
    $result = app(TenantEmployeeInvitationService::class)->create($tenant, $manager, null, 'new-crew@example.com', 'member');
    parse_str((string) parse_url($result['invite_url'], PHP_URL_QUERY), $query);
    $token = $query['token'];

    $this->get('/join-team?token='.$token)->assertOk()->assertSee('Create account and join')->assertSee('new-crew@example.com');
    $this->post(route('employee-invitations.register'), [
        'token' => $token, 'name' => 'New Crew', 'password' => 'ExampleSecurePass123!', 'password_confirmation' => 'ExampleSecurePass123!',
    ])->assertRedirect();

    $user = User::query()->where('email', 'new-crew@example.com')->firstOrFail();
    expect($user->role)->toBe('pouring')
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->tenants()->whereKey($tenant->id)->firstOrFail()->pivot->role)->toBe('member')
        ->and($result['invitation']->fresh()->status)->toBe('accepted');
    $this->assertAuthenticatedAs($user);
    $this->post(route('logout'));
    $this->post(route('employee-invitations.register'), [
        'token' => $token, 'name' => 'Other', 'password' => 'ExampleSecurePass123!', 'password_confirmation' => 'ExampleSecurePass123!',
    ])->assertSessionHasErrors('token');
});

test('a phone-only invitation cannot create an account and an existing email must sign in', function (): void {
    [$tenant, $manager] = fieldOperationsWorkspace('invite-guard', 'manager');
    $service = app(TenantEmployeeInvitationService::class);
    $phoneOnly = $service->create($tenant, $manager, '+18285550101', null, 'member');
    parse_str((string) parse_url($phoneOnly['invite_url'], PHP_URL_QUERY), $phoneQuery);
    $this->get('/join-team?token='.$phoneQuery['token'])->assertOk()->assertDontSee('Create account and join');
    $this->post(route('employee-invitations.register'), [
        'token' => $phoneQuery['token'], 'name' => 'Unverified', 'password' => 'ExampleSecurePass123!', 'password_confirmation' => 'ExampleSecurePass123!',
    ])->assertSessionHasErrors('token');

    $existing = User::factory()->create(['email' => 'already@example.com']);
    $emailInvite = $service->create($tenant, $manager, null, $existing->email, 'member');
    parse_str((string) parse_url($emailInvite['invite_url'], PHP_URL_QUERY), $emailQuery);
    $this->get('/join-team?token='.$emailQuery['token'])->assertOk()->assertSee('Sign in with already@example.com')->assertDontSee('Create account and join');
    $this->post(route('employee-invitations.register'), [
        'token' => $emailQuery['token'], 'name' => 'Impostor', 'password' => 'ExampleSecurePass123!', 'password_confirmation' => 'ExampleSecurePass123!',
    ])->assertSessionHasErrors('token');
    expect($emailInvite['invitation']->fresh()->status)->toBe('pending');
});

/** @return array{0:Tenant,1:User} */
function fieldOperationsWorkspace(string $suffix, string $role = 'member'): array
{
    $tenant = Tenant::query()->create(['name' => 'Field Team '.$suffix, 'slug' => 'field-team-'.$suffix]);
    $user = User::factory()->create();
    $user->tenants()->attach($tenant->id, ['role' => $role, 'membership_active' => true]);

    return [$tenant, $user];
}

test('Bouncie trip samples deduplicate overlaps and ignore invalid or expired GPS without losing valid samples', function (): void {
    [$tenant] = fieldOperationsWorkspace('bouncie-samples');
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['fleet', 'time_tracking', 'fleet_tracking'] as $module) {
        TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'configured']);
    }
    $vehicle = FieldServiceVehicle::query()->create(['tenant_id' => $tenant->id, 'name' => 'Van', 'status' => 'active']);
    FleetTrackingDevice::query()->create(['tenant_id' => $tenant->id, 'field_service_vehicle_id' => $vehicle->id, 'provider' => 'bouncie', 'external_device_id' => 'sample-imei', 'status' => 'active']);
    $settings = TenantFleetTrackingSetting::query()->create(['tenant_id' => $tenant->id, 'bouncie_tracking_enabled' => true, 'policy_version' => 'v1', 'policy_sha256' => hash('sha256', 'policy'), 'approval_basis' => 'owner', 'approval_reference' => 'Owner approved', 'approved_at' => now(), 'retention_days' => 7]);
    config(['services.fleet_tracking.enabled' => true, 'services.fleet_tracking.bouncie_webhook_key' => 'test-key']);
    $sample = fn ($time, $lat = 35.2) => ['timestamp' => $time, 'gps' => ['lat' => $lat, 'lon' => -80.8, 'heading' => 135], 'speed' => 45];
    $a = $sample(now()->subMinutes(2)->toISOString());
    $b = $sample(now()->subMinute()->toISOString(), 35.3);
    $deliver = function ($data, $key = 'test-key') {
        $request = Request::create('/webhooks/bouncie', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BOUNCIE_AUTHORIZATION' => $key], json_encode(['eventType' => 'tripData', 'imei' => 'sample-imei', 'transactionId' => 'same-trip', 'data' => $data]));

        return app(FleetLocationIngestionService::class)->ingestBouncie($request);
    };
    expect($deliver([$a, $b, $sample('bad-date'), $sample(now()->subDays(8)->toISOString()), $sample(now()->addHour()->toISOString()), $sample(now()->toISOString(), 95)]))->toBe(['accepted' => 1, 'ignored' => 0]);
    $deliver([$b, $a]);
    expect(FleetLocationPoint::query()->forTenantId($tenant->id)->count())->toBe(2)
        ->and(FleetLocationPoint::query()->forTenantId($tenant->id)->first()->safe_payload)->toBe(['speed' => 45]);
    expect(fn () => $deliver([$a], 'wrong-key'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $settings->update(['bouncie_tracking_enabled' => false]);
    expect($deliver([$sample(now()->toISOString())]))->toBe(['accepted' => 0, 'ignored' => 1]);
});

test('crew map recovers mapped Bouncie snapshots with bounded refreshes and preserves saved positions during outages', function (): void {
    [$tenant, $admin] = fieldOperationsWorkspace('bouncie-recovery', 'admin');
    TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['fleet', 'time_tracking', 'fleet_tracking'] as $module) {
        TenantModuleState::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module, 'enabled_override' => true, 'setup_status' => 'configured']);
    }
    config(['services.fleet_tracking.enabled' => true, 'services.fleet_tracking.bouncie_api_base' => 'https://api.bouncie.dev/v1']);
    TenantFleetTrackingSetting::query()->create(['tenant_id' => $tenant->id, 'bouncie_tracking_enabled' => true, 'policy_version' => 'v1', 'policy_sha256' => hash('sha256', 'policy'), 'approval_basis' => 'owner', 'approval_reference' => 'Owner approved', 'approved_at' => now(), 'retention_days' => 7]);
    $vehicle = FieldServiceVehicle::query()->create(['tenant_id' => $tenant->id, 'name' => 'Mapped van', 'status' => 'active']);
    FleetTrackingDevice::query()->create(['tenant_id' => $tenant->id, 'field_service_vehicle_id' => $vehicle->id, 'provider' => 'bouncie', 'external_device_id' => 'our-imei', 'status' => 'active']);
    IntegrationConnection::query()->create(['tenant_id' => $tenant->id, 'provider' => 'bouncie', 'status' => IntegrationConnection::STATUS_CONNECTED, 'access_token' => 'test-token', 'expires_at' => now()->addHour()]);
    $snapshot = ['imei' => 'our-imei', 'stats' => ['lastUpdated' => now()->subHours(2)->toISOString(), 'location' => ['lat' => 35.2, 'lon' => -80.8]]];
    Http::fake(['api.bouncie.dev/*' => Http::sequence()->push([$snapshot, array_replace($snapshot, ['imei' => 'unmapped'])])->whenEmpty(Http::response([], 503))]);
    Sanctum::actingAs($admin, ['mobile:read']);
    $url = '/api/mobile/v1/workspaces/'.$tenant->slug.'/field-service/crew-map';
    $this->getJson($url)->assertOk()->assertJsonPath('vehicles.0.location.latitude', 35.2)
        ->assertJsonPath('vehicles.0.location.source', 'provider_snapshot')
        ->assertJsonPath('vehicles.0.location.freshness', 'stale')
        ->assertJsonPath('tracking.vehicle_feed.status', 'connected');
    $this->getJson($url)->assertOk();
    Http::assertSentCount(1);
    expect(FleetLocationPoint::query()->forTenantId($tenant->id)->count())->toBe(1);
    $this->travel(31)->seconds();
    $this->getJson($url)->assertOk()->assertJsonPath('tracking.vehicle_feed.status', 'unavailable')
        ->assertJsonPath('vehicles.0.location.latitude', 35.2);
    // A stale provider snapshot never gets a new "now" timestamp, even if pruning has not run.
    $this->travel(8)->days();
    $this->getJson($url)->assertOk()->assertJsonPath('vehicles.0.location', null);
});
