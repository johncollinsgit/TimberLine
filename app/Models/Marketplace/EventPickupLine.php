<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventPickupLine extends Model
{
    public const PAID_SHIPPING_STATUSES = ['shipping_paid', 'shipped'];

    public const HANDOFF_STATUSES = ['reserved', 'alternative_requested', 'alternative_offered', 'shipping_requested', 'alternative_confirmed'];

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

    public function canArrange(): bool
    {
        $line = $this->line;

        return ! $line->fulfilled_at && $line->refunded_quantity < $line->quantity &&
            ($line->order->heldForPickupChange() || (! $line->order->review_required && $this->resolve_at->isFuture()));
    }

    public function makerCanOffer(): bool
    {
        return $this->canArrange() && ($this->status === 'alternative_requested' ||
            ($this->line->order->heldForPickupChange() && in_array($this->status, ['reserved', 'shipping_requested', 'shipping_suggested'], true)));
    }

    public function buyerCanRequest(): bool
    {
        return $this->canArrange() && (in_array($this->status, ['reserved', 'alternative_confirmed', 'shipping_suggested'], true)
            || ($this->status === 'alternative_offered' && ! \Illuminate\Support\Carbon::parse($this->private_details['alternative_at'])->isFuture()));
    }

    public function allows(string $choice): bool
    {
        // A cancellation or maker withdrawal is not a buyer no-show. Preserve all remedies.
        return $this->line->order->heldForPickupChange() || ($this->terms['policy'][$choice] ?? true);
    }

    public function resolutionHours(): int
    {
        return $this->terms['policy']['hours'] ?? 48;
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
