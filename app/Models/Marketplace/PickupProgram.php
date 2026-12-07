<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupProgram extends Model
{
    protected $table = 'marketplace_pickup_programs';

    protected $guarded = [];

    protected $primaryKey = 'market_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketOrganizer::class, 'organizer_assignment_id');
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class, 'market_id');
    }
}
