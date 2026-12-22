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

    /** Only show a photograph belonging to this order line and this maker. */
    public function itemPhoto(?OrderLine $line): ?string
    {
        return $line ? ($this->itemSnapshot($line)['images'][0] ?? null) : null;
    }

    /** The name on a receipt comes from the purchase, even after a catalog edit. */
    public function itemOption(OrderLine $line): ?string
    {
        $label = $this->itemSnapshot($line)['receipt_option']['label'] ?? null;
        $label = is_string($label) ? trim($label) : '';

        return $label !== '' && strcasecmp($label, 'Default Title') !== 0 ? $label : null;
    }

    private function itemSnapshot(OrderLine $line): ?array
    {
        if ($line->order_id !== $this->id) {
            return null;
        }

        return collect($this->checkout?->snapshot['lines'] ?? [])
            ->first(fn ($item) => $line->listing_id && (int) ($item['maker_id'] ?? 0) === (int) $line->maker_id
                && (int) ($item['listing_id'] ?? 0) === (int) $line->listing_id);
    }

    public function canShowPickupCode(OrderLine $line): bool
    {
        return (int) $line->order_id === (int) $this->id && str_starts_with($this->group_key, 'pickup:')
            && $this->status === 'paid' && ! $this->review_required && $line->fulfillment_status === 'ready'
            && $line->quantity > $line->refunded_quantity
            && (! $line->eventPickup || in_array($line->eventPickup->status, [
                'reserved', 'alternative_requested', 'alternative_offered', 'alternative_confirmed', 'shipping_requested', 'shipping_offered',
            ], true));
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
