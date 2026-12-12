<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const PICKUP_CHANGED = 'The market pickup schedule or location changed. Contact the customer and record a reschedule or refund before fulfillment.';

    public const MAKER_WITHDREW = 'A maker withdrew from this market. Contact the customer and record a pickup alternative or refund before fulfillment.';

    public const PICKUP_HOLDS = [self::PICKUP_CHANGED, self::MAKER_WITHDREW];

    protected $table = 'marketplace_orders';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fulfillment_details' => 'encrypted:array', 'customer' => 'encrypted:array', 'review_required' => 'boolean', 'test_mode' => 'boolean', 'shipping_allocated_at' => 'datetime', 'shipping_refunds' => 'array'];
    }

    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_id');
    }

    public function heldForPickupChange(): bool
    {
        return $this->review_required && str_starts_with($this->group_key, 'pickup:') && in_array($this->review_reason, self::PICKUP_HOLDS, true);
    }

    public function checkout(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Checkout::class, 'checkout_id');
    }

    public function pickupDetails(): array
    {
        if (! empty($this->fulfillment_details['pickup'])) {
            return $this->fulfillment_details['pickup'];
        }
        if (! empty($this->checkout->snapshot['pickup'])) {
            return $this->checkout->snapshot['pickup'];
        }
        $location = PickupLocation::find((int) substr($this->group_key, 7));

        return ['name' => $location?->name, 'address' => $location?->address, 'instructions' => $location?->instructions];
    }
}
