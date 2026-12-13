<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupOffer extends Model
{
    protected $table = 'marketplace_pickup_offers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function requiresReadinessConfirmation(): bool
    {
        return $this->kind === 'personalized' && filled($this->listing?->lead_time);
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class, 'market_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(PickupProgram::class, 'market_id');
    }
}
