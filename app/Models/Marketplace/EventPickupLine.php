<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPickupLine extends Model
{
    protected $table = 'marketplace_event_pickup_lines';

    protected $guarded = [];

    protected $primaryKey = 'order_line_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['terms' => 'array', 'private_details' => 'encrypted:array', 'reminder_at' => 'datetime', 'reminded_at' => 'datetime', 'resolve_at' => 'datetime', 'collected_at' => 'datetime'];
    }

    public function quoteKey(): string
    {
        $details = $this->private_details ?? [];

        return hash('sha256', json_encode([$this->order_line_id, $details['shipping_key'] ?? null, $details['alternative_at'] ?? null,
            $details['alternative_terms'] ?? null, $details['invoice']['id'] ?? null, $details['invoice']['cents'] ?? null], JSON_THROW_ON_ERROR));
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class, 'market_id');
    }
}
