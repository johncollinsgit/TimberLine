<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FieldServiceMaterial extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'field_service_job_id',
        'requested_by_user_id',
        'review_client_uuid',
        'field_material_catalog_item_id',
        'name',
        'quantity',
        'pulled_quantity',
        'loaded_quantity',
        'used_quantity',
        'unit',
        'unit_cost',
        'status',
        'external_source',
        'external_id',
        'notes',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'field_service_job_id' => 'integer',
        'requested_by_user_id' => 'integer',
        'review_client_uuid' => 'string',
        'field_material_catalog_item_id' => 'integer',
        'quantity' => 'decimal:2',
        'pulled_quantity' => 'decimal:2',
        'loaded_quantity' => 'decimal:2',
        'used_quantity' => 'decimal:2',
        'unit_cost' => 'decimal:2',
    ];

    public function handoffs(): HasMany
    {
        return $this->hasMany(FieldMaterialHandoff::class, 'field_service_material_id');
    }

    public function isFieldRequest(): bool
    {
        return $this->requested_by_user_id !== null
            || ($this->external_source === null && $this->field_material_catalog_item_id === null);
    }

    public function awaitingMaterials(): bool
    {
        if ($this->relationLoaded('handoffs') && $this->handoffs->isNotEmpty()) {
            return ! $this->handoffs->contains('stage', 'received');
        }

        return $this->status === 'needed';
    }

    public function isReady(bool $includeReceipts = true): bool
    {
        if ($includeReceipts && $this->relationLoaded('handoffs') && $this->handoffs->isNotEmpty()) {
            return ! $this->awaitingMaterials();
        }

        return in_array($this->status, ['purchased', 'loaded', 'used'], true) || (float) $this->loaded_quantity >= (float) $this->quantity;
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(FieldServiceJob::class, 'field_service_job_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(FieldMaterialCatalogItem::class, 'field_material_catalog_item_id');
    }
}
