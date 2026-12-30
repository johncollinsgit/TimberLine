<?php

namespace App\Services\FieldService;

use App\Models\FieldMaterialHandoff;
use App\Models\FieldServiceJob;
use App\Models\FieldServiceMaterial;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Auth\CollinsField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FieldMaterialHandoffService
{
    private array $available = [];

    public function __construct(private FieldServiceJobNotificationService $notifications) {}

    public function enabled(int $tenantId): bool
    {
        return $this->available[$tenantId] ??= Tenant::whereKey($tenantId)->where('slug', CollinsField::SLUG)->exists()
            && Schema::hasTable('field_material_handoffs');
    }

    // The same tenant can have older store clients and the new Field shell.
    // This header selects a view of the queue. It never grants permissions.
    public function tracksReceipts(int $tenantId): bool
    {
        return request()->header('X-Everbranch-Material-Receipts') === '1' && $this->enabled($tenantId);
    }

    public function relations(int $tenantId, string $prefix = '', bool $summary = false): array
    {
        if (! $this->enabled($tenantId)) {
            return [];
        }

        return [$prefix.'handoffs' => fn ($q) => $q->where('tenant_id', $tenantId)
            ->when($summary, fn ($q) => $q->select('id', 'field_service_material_id', 'stage'),
                fn ($q) => $q->with(['actor' => fn ($actors) => $actors->select('id', 'name')->where('is_active', true)
                    ->whereHas('tenants', fn ($tenants) => $tenants->whereKey($tenantId)->where('tenant_user.membership_active', true)
                        ->where(fn ($roles) => $roles->whereIn('tenant_user.role', FieldServiceAccessService::MANAGER_ROLES)
                            ->orWhere('users.role', 'platform_admin')))]))];
    }

    public function outstanding(int $tenantId, Builder $visibleJobs): Builder
    {
        $includeDeliveries = $this->tracksReceipts($tenantId);

        return FieldServiceMaterial::query()->forTenantId($tenantId)
            ->whereIn('field_service_job_id', $visibleJobs->select('field_service_jobs.id'))
            ->where(fn ($q) => $q->whereNotNull('requested_by_user_id')
                ->orWhere(fn ($legacy) => $legacy->whereNull('external_source')->whereNull('field_material_catalog_item_id')))
            ->where(fn ($q) => $q->where('status', 'needed')->when($includeDeliveries,
                fn ($q) => $q->orWhereHas('handoffs', fn ($events) => $events->forTenantId($tenantId))))
            ->when($includeDeliveries, fn ($q) => $q->whereDoesntHave('handoffs',
                fn ($events) => $events->forTenantId($tenantId)->where('stage', 'received')))
            ->with(['requestedBy:id,name', 'job:id,tenant_id,title', ...$this->relations($tenantId)]);
    }

    /** No handoff is inferred from historical purchases or unrelated inventory. */
    public function payload(FieldServiceMaterial $material, User $viewer, bool $canManage, bool $canUpdate = true): ?array
    {
        if (! $this->enabled($material->tenant_id) || ! $material->isFieldRequest()) {
            return null;
        }
        $material->loadMissing($this->relations($material->tenant_id));
        $events = $material->handoffs;
        if ($events->isEmpty() && $material->status !== 'needed') {
            return null;
        }

        $canUpdate = $canUpdate && $viewer->tokenCan('mobile:write');
        $canManage = $canManage && $canUpdate;
        $purchase = $events->firstWhere('stage', 'purchased');
        // A departed or demoted buyer releases the claim. Never revive an earlier claim.
        $claim = $events->where('stage', 'claimed')->sortByDesc('id')->first();
        $buyer = ($purchase ?? $claim)?->actor;
        $received = $events->sum(fn ($event) => $this->hundredths($event->quantity_received));
        $remaining = max(0, $this->hundredths($material->quantity) - $received);

        return [
            'stage' => $events->contains('stage', 'received') ? 'received' : ($purchase ? 'purchased' : ($buyer ? 'claimed' : 'requested')),
            'buyer' => $buyer ? ['id' => (int) $buyer->id, 'name' => $buyer->name] : null,
            'received_quantity' => $received / 100,
            'remaining_quantity' => $remaining / 100,
            'can_claim' => $canManage && ! $buyer && ! $purchase,
            'can_purchase' => $canManage && ! $purchase && (! $buyer || (int) $buyer->id === (int) $viewer->id),
            'can_receive' => $canUpdate && $purchase !== null && $remaining > 0 && ! $events->contains('stage', 'received'),
        ];
    }

    public function request(FieldServiceJob $job, User $user, array $attributes, ?string $uuid, array $officeIds): FieldServiceMaterial
    {
        abort_if($uuid && ! $this->enabled($job->tenant_id), 503, 'Please retry this request shortly.');

        return DB::transaction(function () use ($job, $user, $attributes, $uuid, $officeIds) {
            if ($uuid) {
                // Serialize simultaneous retries even before the first material exists.
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $key = 'request:'.$user->id.':'.strtolower($uuid);
                $event = FieldMaterialHandoff::query()->forTenantId($job->tenant_id)->where('event_key', $key)->first();
                if ($event) {
                    $existing = FieldServiceMaterial::query()->forTenantId($job->tenant_id)
                        ->where('field_service_job_id', $job->id)->where('requested_by_user_id', $user->id)
                        ->find($event->field_service_material_id);
                    abort_unless($existing && $existing->name === $attributes['name']
                        && (float) $existing->quantity === $attributes['quantity'] && $existing->unit === $attributes['unit'],
                        409, 'This request was changed or removed. Refresh materials.');

                    return $existing;
                }
            }

            $material = FieldServiceMaterial::query()->create($attributes);
            if ($uuid) {
                $this->record($material, $user, 'requested', $key);
            }
            $this->notifications->notifyJobEvent($job, $user, 'material_requested', 'Material requested: '.$material->name, 'material-requested:'.$material->id, $officeIds);

            return $material;
        }, 3);
    }

    /** Check the latest state only after acquiring the material row lock. */
    public function update(FieldServiceJob $job, FieldServiceMaterial $material, User $user, array $input, bool $canManage): FieldServiceMaterial
    {
        $action = $input['action'] ?? null;
        if ($action === 'claim' || ($input['status'] ?? null) === 'purchased' || array_key_exists('notes', $input)) {
            abort_unless($canManage, 403);
        }
        abort_if($action && ! $this->enabled($job->tenant_id), 503, 'Please retry this update shortly.');

        return DB::transaction(function () use ($job, $material, $user, $input, $action, $canManage) {
            $locked = FieldServiceMaterial::query()->forTenantId($job->tenant_id)->where('field_service_job_id', $job->id)
                ->lockForUpdate()->findOrFail($material->id);
            $state = $this->payload($locked, $user, $canManage);
            abort_if($action && ! $state, 409, 'This material has no open request.');
            $requester = $state ? array_filter([$locked->requested_by_user_id]) : [];

            if ($action === 'claim') {
                if (($state['buyer']['id'] ?? null) === $user->id) {
                    return $locked;
                }
                abort_unless($state['can_claim'], 409, 'Another buyer has this request. Refresh materials.');
                $previous = $locked->handoffs->where('stage', 'claimed')->max('id') ?? 0;
                $claim = $this->record($locked, $user, 'claimed', 'claim:'.$locked->id.':'.$previous);
                $this->notifications->notifyJobEvent($job, $user, 'material_claimed',
                    $user->name.' claimed '.$locked->name, 'material-claimed:'.$locked->id.':'.$claim->id, $requester);
            } elseif ($action === 'receive') {
                $this->receive($job, $locked, $user, $input, $state);
            } elseif (($input['status'] ?? null) === 'purchased') {
                if ($state) {
                    if (in_array($state['stage'], ['purchased', 'received'], true) && ($state['buyer']['id'] ?? null) === $user->id) {
                        abort_if(array_key_exists('notes', $input) && $input['notes'] !== $locked->notes, 409,
                            'Already purchased. Refresh materials to edit the notes.');

                        return $locked;
                    }
                    abort_unless($state['can_purchase'], 409, 'Another buyer has this request. Refresh materials.');
                    $this->record($locked, $user, 'purchased', 'purchase:'.$locked->id);
                    // A purchase must not reset a crew member's inventory progress.
                    if ($locked->status !== 'needed') {
                        unset($input['status']);
                    }
                }
                $alreadyPurchased = $locked->status === 'purchased';
                $locked->forceFill($input)->save();
                if (! $alreadyPurchased) {
                    $body = 'Purchased: '.$locked->name.(filled($locked->notes) ? ' · '.$locked->notes : '');
                    $this->notifications->notifyJobEvent($job, $user, 'material_purchased', $body,
                        'material-purchased:'.$locked->id.':'.($state ? 'handoff' : $locked->updated_at?->timestamp), $requester);
                }
            } else {
                $locked->forceFill($input)->save();
            }

            return $locked;
        }, 3);
    }

    private function receive(FieldServiceJob $job, FieldServiceMaterial $material, User $user, array $input, array $state): void
    {
        $key = 'receipt:'.$material->id.':'.strtolower($input['receipt_uuid']);
        $amount = $this->hundredths($input['quantity_received']);
        if ($existing = $material->handoffs->firstWhere('event_key', $key)) {
            abort_unless($existing->actor_id === (int) $user->id && $this->hundredths($existing->quantity_received) === $amount,
                409, 'That receipt was already recorded with different details.');

            return;
        }
        abort_unless($state['can_receive'], 409, 'This request is not awaiting delivery.');
        $remaining = $this->hundredths($state['remaining_quantity']);
        abort_if($amount > $remaining, 422, 'Received quantity exceeds the amount still due.');
        $stage = $amount === $remaining ? 'received' : 'partial';
        $event = $this->record($material, $user, $stage, $key, $amount / 100);
        $unit = $material->unit ? ' '.$material->unit : '';
        $body = 'Received '.($amount / 100).$unit.' · '.$material->name;
        $body .= $stage === 'received' ? ' · Complete' : ' · '.(($remaining - $amount) / 100).$unit.' remaining';
        $this->notifications->notifyJobEvent($job, $user, 'material_received', $body,
            'material-received:'.$material->id.':'.$event->id, array_filter([$material->requested_by_user_id, $state['buyer']['id'] ?? null]));
    }

    private function record(FieldServiceMaterial $material, User $user, string $stage, string $key, ?float $amount = null): FieldMaterialHandoff
    {
        $event = $material->handoffs()->create([
            'tenant_id' => $material->tenant_id, 'actor_id' => $user->id, 'stage' => $stage,
            'event_key' => $key, 'quantity_received' => $amount,
        ]);
        $material->unsetRelation('handoffs');

        return $event;
    }

    private function hundredths(mixed $quantity): int
    {
        return (int) round((float) $quantity * 100);
    }
}
