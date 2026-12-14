<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizerPickupStatement extends Model
{
    protected $table = 'marketplace_pickup_organizer_statements';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'identity_id' => 'integer', 'week_ending' => 'date', 'paid_at' => 'datetime', 'payment_reference' => 'encrypted'];
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class, 'identity_id');
    }
}
