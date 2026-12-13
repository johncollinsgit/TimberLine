<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class MarketSource extends Model
{
    protected $table = 'marketplace_market_sources';

    protected $primaryKey = 'market_id';

    public $timestamps = false;

    public $incrementing = false;

    protected $guarded = [];

    public function external(): bool
    {
        return ! str_starts_with($this->source_key, 'local:pin:');
    }

    protected function casts(): array
    {
        return ['latitude' => 'decimal:6', 'longitude' => 'decimal:6'];
    }
}
