<?php

use App\Models\FieldMaterialHandoff;
use App\Models\FieldServiceJob;
use App\Models\FieldServiceJobNotification;
use App\Models\FieldServiceMaterial;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Services\FieldService\FieldMaterialHandoffService;
use App\Services\FieldService\FieldServiceJobNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->withHeader('X-Everbranch-Material-Receipts', '1');
    Queue::fake();
    $this->tenant = Tenant::create(['slug' => 'collins-electric', 'name' => 'Field Handoff']);
    TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'field_service', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'entitlement_source' => 'test']);
    [$this->crew, $this->manager, $this->admin, $this->receiver] = User::factory()->count(4)->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->tenant->users()->attach([$this->crew->id, $this->receiver->id], ['role' => 'member', 'membership_active' => true]);
    $this->tenant->users()->attach($this->manager->id, ['role' => 'manager', 'membership_active' => true]);
    $this->tenant->users()->attach($this->admin->id, ['role' => 'admin', 'membership_active' => true]);
    $this->beFieldUser = fn (User $user) => Sanctum::actingAs($user, ['mobile:read', 'mobile:write']);
    ($this->beFieldUser)($this->crew);
    $this->job = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Pump wiring', 'status' => 'open', 'operational_status' => 'active']);
    $this->base = '/api/mobile/v1/workspaces/collins-electric/field-service';
    $this->jobUrl = $this->base.'/jobs/'.$this->job->id;
    $this->materials = $this->jobUrl.'/materials/';
    $this->payload = ['name' => 'Conduit', 'quantity' => 3.25, 'unit' => 'ft', 'request_uuid' => (string) Str::uuid()];
    $this->requestItem = fn () => $this->postJson($this->materials.'requests', $this->payload)
        ->assertCreated()->assertJsonPath('material.handoff.stage', 'requested')->json('material.id');
    $this->receipt = fn ($quantity) => ['action' => 'receive', 'quantity_received' => $quantity, 'receipt_uuid' => (string) Str::uuid()];
});

it('replays a lost manual response without a second request, office alert or assistant token', function () {
    $id = ($this->requestItem)();
    $this->postJson($this->materials.'requests', $this->payload)->assertOk()->assertJsonPath('material.id', $id);
    $this->postJson($this->materials.'requests', [...$this->payload, 'quantity' => 2])->assertConflict();
    $this->postJson($this->materials.'requests', [...$this->payload, 'quantity' => 1.001])->assertUnprocessable();
    $this->postJson($this->materials.'requests', [...$this->payload, 'client_uuid' => (string) Str::uuid(), 'review_source_token' => 'invalid'])->assertUnprocessable();
    $other = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Other job', 'status' => 'open']);
    $this->postJson($this->base.'/jobs/'.$other->id.'/materials/requests', $this->payload)->assertConflict();
    expect(FieldServiceMaterial::sole()->review_client_uuid)->toBeNull()
        ->and(FieldMaterialHandoff::sole()->stage)->toBe('requested')
        ->and(FieldServiceJobNotification::where('event_type', 'material_requested')->count())->toBe(2);
    // A delayed retry must not resurrect a request the office already removed.
    FieldServiceMaterial::findOrFail($id)->delete();
    $this->postJson($this->materials.'requests', $this->payload)->assertConflict();
    expect(FieldServiceMaterial::count())->toBe(0);
});

it('allows one manager to claim and purchase, with deep links for the unassigned requester', function () {
    $id = ($this->requestItem)();
    $url = $this->materials.$id;
    $claim = ['action' => 'claim'];
    $buy = ['status' => 'purchased', 'notes' => 'Arriving Tuesday'];
    $this->patchJson($url, $claim)->assertForbidden();
    $this->patchJson($url, $buy)->assertForbidden();
    $this->patchJson($url, ($this->receipt)(1))->assertConflict();
    ($this->beFieldUser)($this->manager);
    $this->patchJson($url, $claim + $buy)->assertUnprocessable();
    $this->patchJson($url, $claim)->assertOk()->assertJsonPath('material.handoff.buyer.id', $this->manager->id)
        ->assertJsonPath('material.handoff.can_purchase', true);
    $this->patchJson($url, $claim)->assertOk();
    ($this->beFieldUser)($this->admin);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('materials.0.handoff.can_claim', false)
        ->assertJsonPath('materials.0.handoff.can_purchase', false);
    $this->patchJson($url, $claim)->assertConflict();
    $this->patchJson($url, $buy)->assertConflict();
    ($this->beFieldUser)($this->manager);
    $this->patchJson($url, $buy)->assertOk()->assertJsonPath('material.handoff.stage', 'purchased');
    $this->patchJson($url, [...$buy, 'notes' => 'Changed on a stale screen'])->assertConflict();
    $this->travel(2)->seconds();
    $this->patchJson($url, $buy)->assertOk();
    ($this->beFieldUser)($this->crew);
    $this->getJson($this->base.'/notifications')->assertOk()->assertJsonCount(2, 'notifications')
        ->assertJsonPath('notifications.0.event_type', 'material_purchased')->assertJsonPath('notifications.1.event_type', 'material_claimed')
        ->assertJsonPath('notifications.0.destination.material_id', $id)->assertJsonPath('notifications.1.destination.material_id', $id);
    expect(FieldMaterialHandoff::count())->toBe(3);
});

it('keeps partial deliveries in every queue, handles exact decimals and preserves stock progress', function () {
    $id = ($this->requestItem)();
    $url = $this->materials.$id;
    ($this->beFieldUser)($this->admin);
    $this->patchJson($url, ['status' => 'purchased'])->assertOk()->assertJsonPath('material.handoff.buyer.id', $this->admin->id);
    ($this->beFieldUser)($this->receiver);
    $this->patchJson($url, ['status' => 'pulled', 'pulled_quantity' => 1])->assertOk();
    $partial = ($this->receipt)(1.15);
    $this->patchJson($url, $partial)->assertOk()->assertJsonPath('material.handoff.remaining_quantity', 2.1);
    $this->patchJson($url, $partial)->assertOk()->assertJsonPath('material.handoff.received_quantity', 1.15);
    $this->patchJson($url, [...$partial, 'quantity_received' => 1])->assertConflict();
    foreach ([0, -1, 0.001, 2.11] as $invalid) {
        $this->patchJson($url, ($this->receipt)($invalid))->assertUnprocessable();
    }
    $this->patchJson($url, ['action' => 'receive', 'quantity_received' => 1])->assertUnprocessable();
    ($this->beFieldUser)($this->admin);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.material_handoffs_enabled', true)
        ->assertJsonPath('job.material_readiness.needed', 1)->assertJsonPath('job.material_readiness.ready', 0)
        ->assertJsonPath('job.materials.0.handoff.can_receive', true);
    $this->getJson($this->base.'?view=list&bucket=current&filter=active')->assertOk()->assertJsonPath('jobs.0.material_readiness.needed', 1);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('materials.0.handoff.remaining_quantity', 2.1);
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('counts.material_requests', 1)
        ->assertJsonPath('requested_materials.0.can_purchase', false)->assertJsonPath('requested_materials.0.handoff.remaining_quantity', 2.1);
    ($this->beFieldUser)($this->receiver);
    $final = ($this->receipt)(2.1);
    $this->patchJson($url, $final)->assertOk()->assertJsonPath('material.handoff.stage', 'received')
        ->assertJsonPath('material.handoff.received_quantity', 3.25)->assertJsonPath('material.handoff.remaining_quantity', 0)
        ->assertJsonPath('material.status', 'pulled')->assertJsonPath('material.pulled_quantity', 1);
    $this->patchJson($url, $final)->assertOk();
    $this->patchJson($url, ($this->receipt)(1))->assertConflict();
    ($this->beFieldUser)($this->admin);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 0);
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('counts.material_requests', 0);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.material_readiness.needed', 0)
        ->assertJsonPath('job.material_readiness.ready', 1)->assertJsonPath('job.materials.0.handoff.can_receive', false);
    expect(FieldServiceJobNotification::where('event_type', 'material_received')->where('user_id', $this->crew->id)->count())->toBe(2);
});

it('rechecks stale competing receipts and rolls back an interrupted recording before retry', function () {
    $id = ($this->requestItem)();
    ($this->beFieldUser)($this->admin);
    $this->patchJson($this->materials.$id, ['status' => 'purchased'])->assertOk();
    $stale = FieldServiceMaterial::with('handoffs')->findOrFail($id);
    $receipt = ($this->receipt)(2);
    $broken = Mockery::mock(FieldServiceJobNotificationService::class);
    $broken->shouldReceive('notifyJobEvent')->once()->andThrow(new RuntimeException('Interrupted'));
    expect(fn () => (new FieldMaterialHandoffService($broken))->update($this->job, $stale, $this->crew, $receipt, false))
        ->toThrow(RuntimeException::class, 'Interrupted');
    expect(FieldMaterialHandoff::where('stage', 'partial')->count())->toBe(0);
    ($this->beFieldUser)($this->crew);
    $this->patchJson($this->materials.$id, $receipt)->assertOk()->assertJsonPath('material.handoff.remaining_quantity', 1.25);
    ($this->beFieldUser)($this->receiver);
    $service = app(FieldMaterialHandoffService::class);
    expect(fn () => $service->update($this->job, $stale, $this->receiver, ($this->receipt)(2), false))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'Received quantity exceeds');
    expect(FieldMaterialHandoff::where('stage', 'partial')->count())->toBe(1);
});

it('isolates tenants, job IDs, inactive requesters, inventory and historic purchases', function () {
    $id = ($this->requestItem)();
    ($this->beFieldUser)($this->admin);
    $other = FieldServiceJob::create(['tenant_id' => $this->tenant->id, 'title' => 'Other job', 'status' => 'open']);
    $this->patchJson($this->base.'/jobs/'.$other->id.'/materials/'.$id, ['action' => 'claim'])->assertNotFound();
    $tenant = Tenant::create(['slug' => 'another-field-team', 'name' => 'Another team']);
    $foreign = FieldServiceJob::create(['tenant_id' => $tenant->id, 'title' => 'Private', 'status' => 'open']);
    $row = FieldServiceMaterial::create(['tenant_id' => $tenant->id, 'field_service_job_id' => $foreign->id, 'name' => 'Private request', 'status' => 'needed']);
    $this->patchJson($this->base.'/jobs/'.$foreign->id.'/materials/'.$row->id, ['action' => 'claim'])->assertNotFound();
    $attributes = ['tenant_id' => $this->tenant->id, 'field_service_job_id' => $this->job->id, 'quantity' => 1];
    $inventory = FieldServiceMaterial::create($attributes + ['name' => 'Imported stock', 'external_source' => 'quickbooks', 'status' => 'needed']);
    $history = FieldServiceMaterial::create($attributes + ['name' => 'Historic', 'status' => 'purchased']);
    $this->patchJson($this->materials.$inventory->id, ['action' => 'claim'])->assertConflict();
    $this->patchJson($this->materials.$history->id, ['status' => 'purchased'])->assertOk()->assertJsonPath('material.handoff', null);
    $this->patchJson($this->materials.$history->id, ($this->receipt)(1))->assertConflict();
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 1);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.material_readiness.requests', 1)
        ->assertJsonPath('job.material_readiness.needed', 2);
    $this->tenant->users()->updateExistingPivot($this->crew->id, ['membership_active' => false]);
    $this->patchJson($this->materials.$id, ['status' => 'purchased'])->assertOk();
    expect(FieldServiceJobNotification::where('user_id', $this->crew->id)->count())->toBe(0);
});

it('continues serving legacy clients during rollout without accepting unprotected retries', function () {
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Temporary schema changes are isolated in the in-memory database.');
    }
    Schema::rename('field_material_handoffs', 'handoffs_pending');
    try {
        $this->postJson($this->materials.'requests', $this->payload)->assertStatus(503);
        $id = $this->postJson($this->materials.'requests', ['name' => 'Legacy request'])->assertCreated()
            ->assertJsonPath('material.handoff', null)->json('material.id');
        ($this->beFieldUser)($this->admin);
        $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.material_handoffs_enabled', false);
        $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 1);
        $this->patchJson($this->materials.$id, ['action' => 'claim'])->assertStatus(503);
        $this->patchJson($this->materials.$id, ['status' => 'purchased'])->assertOk()->assertJsonPath('material.status', 'purchased');
        $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 0);
    } finally {
        Schema::rename('handoffs_pending', 'field_material_handoffs');
    }
});

it('releases only abandoned claims and hides write actions from read-only devices', function () {
    $id = ($this->requestItem)();
    $url = $this->materials.$id;
    ($this->beFieldUser)($this->manager);
    $this->patchJson($url, ['action' => 'claim'])->assertOk();
    $this->tenant->users()->updateExistingPivot($this->manager->id, ['membership_active' => false]);
    Sanctum::actingAs($this->admin, ['mobile:read']);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.materials.0.handoff.can_claim', false)
        ->assertJsonPath('job.materials.0.handoff.can_purchase', false);
    ($this->beFieldUser)($this->admin);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('materials.0.handoff.can_claim', true)
        ->assertJsonPath('materials.0.handoff.buyer', null);
    $this->patchJson($url, ['action' => 'claim'])->assertOk()->assertJsonPath('material.handoff.buyer.id', $this->admin->id);
    $this->tenant->users()->updateExistingPivot($this->manager->id, ['membership_active' => true]);
    ($this->beFieldUser)($this->manager);
    $this->patchJson($url, ['status' => 'purchased'])->assertConflict();
    ($this->beFieldUser)($this->admin);
    $this->patchJson($url, ['status' => 'purchased'])->assertOk();
    Sanctum::actingAs($this->crew, ['mobile:read']);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.materials.0.handoff.can_receive', false);
    $this->patchJson($url, ($this->receipt)(1))->assertForbidden();
});

it('keeps the old buying queue compatible while showing the new client a pending delivery', function () {
    $this->job->update(['assigned_user_id' => $this->crew->id, 'scheduled_for' => now()]);
    $id = $this->postJson($this->materials.'requests', $this->payload)
        ->assertCreated()->assertJsonPath('material.can_delete', false)->json('material.id');
    ($this->beFieldUser)($this->admin);
    $this->patchJson($this->materials.$id, ['status' => 'purchased'])->assertOk();
    $this->withHeader('X-Everbranch-Material-Receipts', '0');
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('counts.material_requests', 0);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 0);
    $this->getJson($this->jobUrl)->assertOk()->assertJsonPath('job.material_readiness.ready', 1);
    $this->withHeader('X-Everbranch-Material-Receipts', '1');
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('counts.material_requests', 1);
    $this->getJson($this->base.'/web/materials')->assertOk()->assertJsonPath('total', 1);
    ($this->beFieldUser)($this->crew);
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('today_jobs.0.material_readiness.requests', 1)
        ->assertJsonCount(0, 'requested_materials');
    $this->patchJson($this->materials.$id, ($this->receipt)(3.25))->assertOk();
    $this->getJson($this->base.'/my-day')->assertOk()->assertJsonPath('today_jobs.0.material_readiness.requests', 0);
});

it('keeps legacy purchases outside Collins out of the receipt ledger even with the header', function () {
    $other = Tenant::create(['slug' => 'legacy-company', 'name' => 'Other company']);
    TenantAccessProfile::create(['tenant_id' => $other->id, 'plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test']);
    TenantModuleEntitlement::create(['tenant_id' => $other->id, 'module_key' => 'field_service', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'entitlement_source' => 'test']);
    $other->users()->attach($this->admin->id, ['role' => 'admin', 'membership_active' => true]);
    ($this->beFieldUser)($this->admin);
    $job = FieldServiceJob::create(['tenant_id' => $other->id, 'title' => 'Lighting', 'status' => 'open', 'operational_status' => 'active']);
    $url = '/api/mobile/v1/workspaces/legacy-company/field-service/jobs/'.$job->id;
    $this->getJson($url)->assertOk()->assertJsonPath('job.material_handoffs_enabled', false);
    $id = $this->postJson($url.'/materials/requests', ['name' => 'Switch'])->assertCreated()
        ->assertJsonPath('material.handoff', null)->json('material.id');
    $this->patchJson($url.'/materials/'.$id, ['action' => 'claim'])->assertStatus(503);
    $this->patchJson($url.'/materials/'.$id, ['status' => 'purchased'])->assertOk()
        ->assertJsonPath('material.status', 'purchased')->assertJsonPath('material.handoff', null);
    expect(FieldMaterialHandoff::count())->toBe(0);
});
