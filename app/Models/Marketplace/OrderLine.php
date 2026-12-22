<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    protected $table = 'marketplace_order_lines';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fulfilled_at' => 'datetime'];
    }

    public function returns(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MakerReturn::class, 'order_line_id');
    }

    public function eventPickup(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(EventPickupLine::class, 'order_line_id');
    }

    public function order(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function maker(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function collectedAtPickup(): bool
    {
        return $this->fulfillment_status === 'fulfilled' && $this->fulfilled_at?->lte(now())
            && (! $this->eventPickup || ($this->eventPickup->status === 'collected' && $this->eventPickup->collected_at?->lte(now())));
    }

    public function fullyRefunded(): bool
    {
        return $this->quantity > 0 && $this->refunded_quantity >= $this->quantity;
    }

    public function netMerchandiseCents(): int
    {
        $discounted = $this->unit_price_cents * $this->quantity - $this->discount_cents;

        return $discounted - intdiv($discounted * $this->refunded_quantity, $this->quantity);
    }

    public function makerTotalCents(): int
    {
        return $this->maker_total_cents ?? $this->maker_unit_cents * $this->quantity;
    }

    public function makerRefundCents(int $additionalUnits): int
    {
        $total = $this->makerTotalCents();
        $after = $this->refunded_quantity + $additionalUnits;

        return intdiv($total * $after, $this->quantity) - intdiv($total * $this->refunded_quantity, $this->quantity);
    }

    public function retainedMakerCents(): int
    {
        return $this->makerRefundCents($this->quantity - $this->refunded_quantity);
    }
}
