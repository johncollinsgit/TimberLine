<?php

use App\Models\ClassEnrollment;
use App\Models\ClassReminder;
use App\Models\FieldServiceJob;
use App\Models\MarketingProfile;
use App\Models\ScheduledClass;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WorkspaceAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function operationalWorkspace(string $slug): array
{
    $tenant = Tenant::create(['name' => 'Fictional '.Str::headline($slug), 'slug' => $slug]);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    foreach (['class_scheduling', 'documents', 'field_service', 'customers'] as $module) {
        TenantModuleEntitlement::create(['tenant_id' => $tenant->id, 'module_key' => $module,
            'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped',
            'entitlement_source' => 'entitlement', 'price_source' => 'fixture']);
    }
    $owner = User::factory()->tenantAdmin()->create(['email' => $slug.'@example.test', 'email_verified_at' => now()]);
    $owner->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);

    return [$tenant, $owner];
}

function freshOperationalSession(?Tenant $tenant = null, ?User $owner = null): void
{
    Auth::logout();
    session()->invalidate();
    Auth::forgetGuards();
    if ($owner) {
        test()->actingAs($owner->fresh())->withSession(['tenant_id' => $tenant->id]);
    }
}

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    [$this->tenant, $this->owner] = operationalWorkspace('pottery-bench');
    [$this->other, $this->neighbor] = operationalWorkspace('neighbor-workshop');
    freshOperationalSession($this->tenant, $this->owner);
});

afterEach(function () {
    Mail::assertNothingSent();
    Notification::assertNothingSent();
    Http::assertNothingSent();
});

test('last-seat signup confirms, preserves an opt-out and stops future reminders when the class is cancelled', function () {
    $this->put(route('class-scheduling.settings.update'), [
        'public_signup_enabled' => 1, 'timezone' => 'America/New_York', 'public_heading' => 'Studio workshops',
        'brand_color' => '#112233', 'default_reminder_hours' => 24,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $class = ['title' => 'Wheel throwing', 'starts_at' => now()->addDays(6)->toDateTimeString(),
        'capacity' => 2, 'status' => 'published', 'registration_open' => 1];
    $this->post(route('class-scheduling.store'), $class)->assertSessionHasNoErrors()->assertRedirect();
    $row = ScheduledClass::query()->forTenantId($this->tenant->id)->sole();
    $signup = route('public.classes.show', ['tenant' => $this->tenant->slug, 'class' => $row->slug]);
    $roster = route('class-scheduling.show', $row);
    freshOperationalSession();
    $this->get($signup)->assertOk()->assertSeeText('Wheel throwing');
    $guest = ['name' => 'Fictional Student', 'email' => 'clay@example.test', 'seats' => 1, 'email_reminders_enabled' => 1];
    $this->post($signup, $guest)->assertSessionHasNoErrors()->assertRedirect();
    $this->from($signup)->post($signup, ['email' => 'CLAY@example.test'] + $guest)->assertSessionHasErrors('email');
    $confirmation = $this->post($signup, ['name' => 'Second Student', 'email' => 'stone@example.test', 'seats' => 1])->assertSessionHasNoErrors();
    $this->followRedirects($confirmation)->assertOk()->assertSeeText('You are signed up!');
    expect($row->fresh()->seats_remaining)->toBe(0)
        ->and(ClassEnrollment::query()->forTenantId($this->tenant->id)->count())->toBe(2)
        ->and(ClassReminder::query()->forTenantId($this->tenant->id)->count())->toBe(1)
        ->and(MarketingProfile::query()->forTenantId($this->tenant->id)->count())->toBe(2);
    $this->get($signup)->assertNotFound();
    // Views and redirects must not consume the ten submissions per minute.
    for ($attempt = 4; $attempt <= 10; $attempt++) {
        $this->post($signup, ['email' => 'full@example.test'] + $guest)->assertStatus(422);
    }
    $this->post($signup, ['email' => 'full@example.test'] + $guest)->assertTooManyRequests();
    $this->get($signup)->assertNotFound();
    freshOperationalSession($this->other, $this->neighbor);
    $this->get($roster)->assertNotFound();
    $this->put($roster, ['status' => 'cancelled'] + $class)->assertNotFound();
    freshOperationalSession($this->tenant, $this->owner);
    $this->get($roster)->assertOk()->assertSeeText('Second Student');
    $this->put($roster, ['status' => 'cancelled'] + $class)->assertSessionHasNoErrors()->assertRedirect();
    expect($row->fresh()->registration_open)->toBeFalse()
        ->and(ClassReminder::query()->forTenantId($this->tenant->id)->sole()->status)->toBe('cancelled');
    $first = ClassEnrollment::query()->where('email', 'clay@example.test')->sole();
    $this->post(route('class-scheduling.reminders.store', $first), ['scheduled_for' => now()->addDay()->toDateTimeString(), 'channel' => 'email'])
        ->assertStatus(422);
    freshOperationalSession();
    $this->get($signup)->assertNotFound();
    $admin = User::factory()->tenantAdmin()->create(['email' => 'mobile-scheduler@example.test', 'email_verified_at' => now()]);
    $admin->tenants()->attach($this->tenant, ['role' => 'admin', 'membership_active' => true]);
    Sanctum::actingAs($admin, ['mobile:read', 'mobile:write']);
    $this->postJson('/api/mobile/v1/workspaces/'.$this->tenant->slug.'/class-scheduling/enrollments/'.$first->id.'/reminders',
        ['channel' => 'email', 'scheduled_for' => now()->addDay()->toIso8601String()])->assertStatus(422);
});

test('a real private job attachment survives a session and disk reset, rejects foreign reads and deletes cleanly', function () {
    $root = storage_path('framework/testing/ops-'.Str::uuid());
    config(['filesystems.workspace_asset_disk' => 'ops_private', 'filesystems.disks.ops_private' => [
        'driver' => 'local', 'root' => $root, 'throw' => true,
    ]]);
    try {
        $scope = ['tenant' => $this->tenant->slug];
        $this->post(route('field-service.jobs.store', $scope), [
            'create_customer' => true, 'customer_name' => 'Fictional Customer', 'customer_email' => 'work@example.test',
            'title' => 'Kiln inspection', 'scheduled_for' => now()->addDays(3)->toDateTimeString(),
            'assigned_user_id' => $this->owner->id, 'first_task' => 'Record condition', 'first_material' => 'Glaze sample',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $job = FieldServiceJob::query()->forTenantId($this->tenant->id)->sole();
        expect($job->scheduled_for)->not->toBeNull();
        $this->post(route('documents.store', $scope), [
            'files' => [UploadedFile::fake()->image('kiln-photo.png', 80, 60)], 'job_ids' => [$job->id],
            'caption' => 'Kiln photo',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $asset = WorkspaceAsset::query()->forTenantId($this->tenant->id)->sole();
        $scope['asset'] = $asset;
        $path = Storage::disk('ops_private')->path($asset->storage_path);
        expect($asset->storage_disk)->toBe('ops_private')->and(is_file($path))->toBeTrue();
        $original = file_get_contents($path);
        Storage::forgetDisk('ops_private');
        freshOperationalSession($this->tenant, $this->owner);
        foreach ([1, 2] as $attempt) {
            $this->put(route('documents.links', $scope), ['job_ids' => [$job->id]])->assertSessionHasNoErrors()->assertRedirect();
        }
        expect($asset->fresh()->jobs()->count())->toBe(1);
        $this->get(route('documents.preview', $scope))->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($original);
        $this->get(route('documents.download', $scope))->assertOk()->assertStreamedContent($original);
        freshOperationalSession($this->other, $this->neighbor);
        $foreign = ['tenant' => $this->other->slug, 'asset' => $asset];
        $this->get(route('documents.preview', $foreign))->assertNotFound();
        $this->get(route('documents.download', $foreign))->assertNotFound();
        $this->delete(route('documents.destroy', $foreign))->assertNotFound();
        $this->get(route('field-service.jobs.show', ['tenant' => $this->other->slug, 'job' => $job]))->assertNotFound();
        freshOperationalSession($this->tenant, $this->owner);
        $this->get(route('documents.index', ['tenant' => $this->tenant->slug, 'q' => 'kiln']))->assertOk()->assertSeeText('kiln-photo.png');
        $this->delete(route('documents.destroy', $scope))->assertRedirect();
        $this->get(route('documents.preview', $scope))->assertNotFound();
        expect(is_file($path))->toBeFalse()->and(WorkspaceAsset::query()->whereKey($asset->id)->exists())->toBeFalse();
    } finally {
        Storage::forgetDisk('ops_private');
        File::deleteDirectory($root);
        expect(is_dir($root))->toBeFalse();
    }
});
