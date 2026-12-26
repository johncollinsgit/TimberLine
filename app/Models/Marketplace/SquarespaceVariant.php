<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SquarespaceVariant extends Model
{
    protected $table = 'marketplace_squarespace_variants';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $binding): void {
            if ($binding->isDirty(['store_id', 'product_id', 'variant_id', 'listing_id'])) {
                throw new \LogicException('The Squarespace option and listing cannot be reassigned.');
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(SquarespaceStore::class, 'store_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }
}
