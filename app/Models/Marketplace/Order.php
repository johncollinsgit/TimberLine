<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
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

    public function scopeForBuyer(Builder $query, Identity $buyer): Builder
    {
        // Older guest checkouts have no member ID. A conflicting member ID never belongs to this buyer.
        return $query->where('email_hash', hash('sha256', $buyer->email))
            ->where(fn ($owner) => $owner->whereNull('identity_id')->orWhere('identity_id', $buyer->id));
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

    public function remainingShippingCents(): int
    {
        return $this->shipping_cents - (int) collect($this->shipping_refunds ?? [])->sum('amount_cents');
    }

    public function shippingRefundTaxCents(int $shipping): int
    {
        if ($shipping === 0) {
            return 0;
        }
        // Cumulative rounding gives the last partial refund the exact remaining tax.
        $originalTax = (int) ($this->checkout->provider_cart['shipping_tax_cents'] ?? 0);
        $refunded = $this->shipping_cents - $this->remainingShippingCents();

        return intdiv($originalTax * ($refunded + $shipping), $this->shipping_cents)
            - intdiv($originalTax * $refunded, $this->shipping_cents);
    }

    public function canRefundShippingOnly(): bool
    {
        return $this->group_key === 'shipping' && $this->status === 'paid' && $this->currency === 'USD'
            && in_array($this->provider, ['stripe', 'paypal'], true)
            && ! $this->review_required && ! isset($this->fulfillment_details['stripe_disputes'])
            && empty($this->fulfillment_details['unallocated_refunds'])
            && $this->remainingShippingCents() > 0;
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
