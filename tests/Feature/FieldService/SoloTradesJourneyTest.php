<?php

use App\Models\FieldServiceJob;
use App\Models\FieldServiceMaterial;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WorkspaceAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Notification::fake();
    Mail::fake();
    Queue::fake();
    $this->diskName = 'fictional-trades-'.Str::uuid();
    config()->set(['filesystems.workspace_asset_disk' => $this->diskName, 'filesystems.disks.'.$this->diskName => ['driver' => 'local']]);
    $this->disk = Storage::fake($this->diskName);
    $this->baseline = collect(['tenants', 'users', 'tenant_user', 'tenant_access_profiles', 'tenant_module_entitlements',
        'marketing_profiles', 'field_service_jobs', 'field_service_materials', 'workspace_assets'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()]);
    DB::beginTransaction();

    $client = static function (string $name): array {
        $tenant = Tenant::query()->create(['name' => $name, 'slug' => Str::slug($name)]);
        TenantAccessProfile::query()->create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
        foreach (['field_service', 'customers', 'documents'] as $module) {
            TenantModuleEntitlement::query()->create(['tenant_id' => $tenant->id, 'module_key' => $module,
                'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'included_in_plan',
                'entitlement_source' => 'test', 'price_source' => 'catalog']);
        }
        $owner = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now()]);
        $owner->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);

        return [$tenant, $owner];
    };
    [$this->plumbing, $this->plumber] = $client('Fictional Brook Plumbing');
    [$this->painting, $this->painter] = $client('Fictional Slope Painting');
    $this->crew = User::factory()->create(['role' => 'member', 'is_active' => true, 'email_verified_at' => now()]);
    $this->crew->tenants()->attach($this->plumbing, ['role' => 'member', 'membership_active' => true]);
    $this->plumbingScope = ['tenant' => $this->plumbing->slug];
    $this->paintingScope = ['tenant' => $this->painting->slug];
});

afterEach(function (): void {
    DB::rollBack();
    $root = rtrim($this->disk->path(''), '\\/');
    expect(realpath(dirname($root)))->toBe(realpath(storage_path('framework/testing/disks')))
        ->and(basename($root))->toStartWith($this->diskName);
    File::deleteDirectory($root);
    expect(File::exists($root))->toBeFalse();
    foreach ($this->baseline as $table => $count) {
        expect(DB::table($table)->count())->toBe($count, $table);
    }
    Http::assertNothingSent();
    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('a trades owner schedules a customer, tracks material and returns to the right workspace', function (): void {
    $start = now()->addDay()->setTime(10, 0);
    $job = ['create_customer' => true, 'customer_name' => 'Fictional Customer', 'customer_email' => 'shared@example.test',
        'title' => 'Repair sink', 'scheduled_for' => $start->toDateTimeString(), 'assigned_user_id' => $this->plumber->id];
    $this->actingAs($this->plumber)->post(route('field-service.jobs.store', $this->plumbingScope),
        $job + ['scheduled_end_at' => $start->copy()->subHour()->toDateTimeString()])->assertSessionHasErrors('scheduled_end_at');
    expect(FieldServiceJob::withoutGlobalScopes()->count())->toBe($this->baseline['field_service_jobs']);
    $this->post(route('field-service.jobs.store', $this->plumbingScope), $job + ['scheduled_end_at' => $start->copy()->addHour()->toDateTimeString()])
        ->assertRedirect()->assertSessionHasNoErrors();
    $repair = FieldServiceJob::query()->forTenantId($this->plumbing->id)->sole();
    $customer = MarketingProfile::query()->forTenantId($this->plumbing->id)->sole();
    expect($repair->marketing_profile_id)->toBe($customer->id)->and($repair->assigned_user_id)->toBe($this->plumber->id)
        ->and($repair->operational_status)->toBe('scheduled')->and($repair->scheduled_for->equalTo($start))->toBeTrue();
    $this->get(route('field-service.calendar', $this->plumbingScope + ['month' => $start->format('Y-m')]))->assertOk()->assertSeeText('Repair sink');
    $this->post(route('field-service.materials.store', $this->plumbingScope), ['field_service_job_id' => $repair->id,
        'name' => 'Washer', 'quantity' => 2, 'unit' => 'each', 'unit_cost' => 1.25])->assertRedirect()->assertSessionHasNoErrors();
    expect($repair->materials()->sole()->name)->toBe('Washer');

    $this->actingAs($this->painter)->post(route('field-service.jobs.store', $this->paintingScope),
        ['title' => 'Paint fence', 'create_customer' => true, 'customer_name' => 'Distinct Client', 'customer_email' => 'shared@example.test'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $paint = FieldServiceJob::query()->forTenantId($this->painting->id)->sole();
    expect($paint->marketing_profile_id)->not->toBe($customer->id);
    $this->getJson(route('field-service.jobs.data'))->assertOk()->assertJsonPath('rows.0.title', 'Paint fence')->assertDontSee('Repair sink');
    $this->postJson(route('field-service.jobs.store', $this->paintingScope), ['title' => 'Invalid link', 'marketing_profile_id' => $customer->id])
        ->assertUnprocessable()->assertJsonValidationErrors('marketing_profile_id');
    $this->patchJson(route('field-service.jobs.update', ['job' => $repair] + $this->paintingScope), ['priority' => 'urgent'])->assertNotFound();
    $this->get(route('field-service.jobs.show', ['job' => $repair] + $this->paintingScope))->assertNotFound();
    $this->actingAs($this->crew)->patchJson(route('field-service.jobs.update', ['job' => $repair] + $this->plumbingScope), ['priority' => 'urgent'])->assertForbidden();
    $this->actingAs($this->plumber)->withSession(['tenant_id' => $this->painting->id])->getJson(route('field-service.jobs.data'))
        ->assertOk()->assertJsonPath('rows.0.title', 'Repair sink')->assertDontSee('Paint fence')->assertSessionHas('tenant_id', $this->plumbing->id);
    expect($repair->fresh()->priority)->toBe('normal');
});

test('job documents remain scoped to the client and owner-only files stay private from crew', function (): void {
    $repair = FieldServiceJob::query()->create(['tenant_id' => $this->plumbing->id, 'title' => 'Kitchen plumbing']);
    foreach (['owner', 'team'] as $visibility) {
        $this->actingAs($this->plumber)->post(route('documents.store', $this->plumbingScope), [
            'files' => [UploadedFile::fake()->createWithContent($visibility.'-survey.txt', $visibility.' observations')],
            'job_ids' => [$repair->id], 'visibility' => $visibility,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
    $private = WorkspaceAsset::query()->forTenantId($this->plumbing->id)->where('visibility', 'owner')->sole();
    $team = WorkspaceAsset::query()->forTenantId($this->plumbing->id)->where('visibility', 'team')->sole();
    $this->disk->assertExists([$private->storage_path, $team->storage_path]);
    $originalFiles = $this->disk->allFiles();
    expect($team->jobs()->sole()->id)->toBe($repair->id);
    $this->actingAs($this->crew)->get(route('documents.index', $this->plumbingScope))->assertOk()
        ->assertSeeText('team-survey.txt')->assertDontSeeText('owner-survey.txt');
    $this->get(route('documents.download', ['asset' => $team] + $this->plumbingScope))->assertOk()->assertStreamedContent('team observations');
    $this->get(route('documents.download', ['asset' => $private] + $this->plumbingScope))->assertForbidden();
    $this->delete(route('documents.destroy', ['asset' => $private] + $this->plumbingScope))->assertForbidden();
    $this->actingAs($this->painter)->withSession(['tenant_id' => $this->painting->id])
        ->get(route('documents.download', ['asset' => $team] + $this->paintingScope))->assertNotFound();
    $this->get(route('documents.index', $this->plumbingScope))->assertForbidden()
        ->assertDontSee('team-survey.txt')->assertDontSee('owner-survey.txt')->assertDontSee('Kitchen plumbing');
    $this->get(route('documents.download', ['asset' => $team] + $this->plumbingScope))->assertNotFound();
    $this->post(route('documents.store', $this->plumbingScope), [
        'files' => [UploadedFile::fake()->createWithContent('foreign.txt', 'Unrelated document')],
    ])->assertForbidden();
    expect(WorkspaceAsset::withoutGlobalScopes()->where('file_name', 'foreign.txt')->exists())->toBeFalse();
    expect($this->disk->allFiles())->toBe($originalFiles);
    $paint = FieldServiceJob::query()->create(['tenant_id' => $this->painting->id, 'title' => 'Paint fence']);
    $this->actingAs($this->plumber)->withSession(['tenant_id' => $this->plumbing->id])
        ->putJson(route('documents.links', ['asset' => $team] + $this->plumbingScope), ['job_ids' => [$paint->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('job_ids.0');
    $this->postJson(route('documents.store', $this->plumbingScope), [
        'files' => [UploadedFile::fake()->createWithContent('invalid-link.txt', 'Unrelated file')],
        'job_ids' => [$repair->id, $paint->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('job_ids.1');
    expect($this->disk->allFiles())->toBe($originalFiles);
    expect($team->jobs()->sole()->id)->toBe($repair->id);
    $this->crew->tenants()->updateExistingPivot($this->plumbing->id, ['membership_active' => false]);
    $this->actingAs($this->crew)->get(route('documents.index', $this->plumbingScope))->assertForbidden();
    $this->get(route('documents.download', ['asset' => $team] + $this->plumbingScope))->assertForbidden();
});

test('grid changes preserve appointment duration, clearing removes both ends and cancellation clears the calendar', function (): void {
    $start = now()->addDay()->setTime(10, 0);
    $job = FieldServiceJob::query()->create(['tenant_id' => $this->plumbing->id, 'title' => 'Repair sink',
        'scheduled_for' => $start, 'scheduled_end_at' => $start->copy()->addHour(), 'operational_status' => 'scheduled']);
    $grid = route('field-service.jobs.update', ['job' => $job] + $this->plumbingScope);
    $newStart = $start->copy()->addDay()->addMinutes(15);
    $this->actingAs($this->plumber)->patchJson($grid, ['scheduled_for' => $newStart->toDateTimeString()])->assertOk();
    expect($job->refresh()->scheduled_for->equalTo($newStart))->toBeTrue()
        ->and($job->scheduled_end_at->equalTo($newStart->copy()->addHour()))->toBeTrue();
    $this->patchJson($grid, ['scheduled_for' => null])->assertOk();
    expect($job->refresh()->scheduled_for)->toBeNull()->and($job->scheduled_end_at)->toBeNull()
        ->and($job->operational_status)->toBe('needs_details');
    $this->patchJson($grid, ['scheduled_for' => $start->toDateTimeString()])->assertOk();
    expect($job->refresh()->operational_status)->toBe('scheduled')->and($job->scheduled_end_at)->toBeNull();
    $calendar = route('field-service.calendar', $this->plumbingScope + ['month' => $start->format('Y-m')]);
    $this->get($calendar)->assertOk()->assertSeeText('Repair sink');
    $this->postJson(route('field-service.jobs.transitions', ['job' => $job] + $this->plumbingScope), ['action' => 'cancel', 'reason' => 'Customer rescheduled'])
        ->assertOk()->assertJsonPath('status', 'canceled');
    $this->get($calendar)->assertOk()->assertDontSeeText('Repair sink');
    $this->getJson(route('field-service.jobs.data', ['bucket' => 'past'] + $this->plumbingScope))->assertOk()->assertJsonPath('rows.0.title', 'Repair sink');
});

test('a material intended for a foreign job is rejected without creating unassigned stock', function (): void {
    $repair = FieldServiceJob::query()->create(['tenant_id' => $this->plumbing->id, 'title' => 'Repair sink']);
    $this->actingAs($this->painter)->postJson(route('field-service.materials.store', $this->paintingScope),
        ['field_service_job_id' => $repair->id, 'name' => 'Foreign washer'])->assertUnprocessable();
    expect(FieldServiceMaterial::withoutGlobalScopes()->where('name', 'Foreign washer')->exists())->toBeFalse();
    $this->post(route('field-service.materials.store', $this->paintingScope), ['name' => 'Unassigned paint'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(FieldServiceMaterial::query()->forTenantId($this->painting->id)->sole()->field_service_job_id)->toBeNull();
    $this->crew->tenants()->updateExistingPivot($this->plumbing->id, ['membership_active' => false]);
    $this->actingAs($this->crew)->postJson(route('field-service.materials.store', $this->plumbingScope),
        ['field_service_job_id' => $repair->id, 'name' => 'Inactive request'])->assertForbidden();
});
