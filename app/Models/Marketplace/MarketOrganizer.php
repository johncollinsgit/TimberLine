<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketOrganizer extends Model
{
    protected $table = 'marketplace_market_organizers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'encrypted'];
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }
}
