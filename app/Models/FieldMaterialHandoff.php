<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One immutable transition. Request and receipt keys are independent of assistant review keys. */
class FieldMaterialHandoff extends Model
{
    use HasTenantScope;

    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'field_service_material_id', 'actor_id', 'stage', 'event_key', 'quantity_received'];

    protected $casts = [
        'tenant_id' => 'integer',
        'field_service_material_id' => 'integer',
        'actor_id' => 'integer',
        'quantity_received' => 'decimal:2',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
