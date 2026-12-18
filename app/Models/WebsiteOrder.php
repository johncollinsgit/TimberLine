<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteOrder extends Model
{
    use HasTenantScope;

    protected $guarded = [];

    /** Practice orders are available only through the separately gated POS lane. */
    public function scopeWithoutPosSimulation(Builder $query): Builder
    {
        $source = $query->getModel()->qualifyColumn('source');

        return $query->where(fn (Builder $query) => $query->whereNull($source)->orWhere($source, '!=', 'pos_simulation'));
    }

    public function assertNotPosSimulation(): void
    {
        abort_if($this->source === 'pos_simulation', 404);
        // A supplied/stale model must not bypass the persisted source boundary.
        // Shared reads see current values inside retained MySQL RR snapshots.
        $query = static::query()->forTenantId($this->tenant_id)->whereKey($this->getKey());
        if ($this->getConnection()->transactionLevel() > 0) {
            $query->sharedLock();
        }
        $stored = $query->firstOrFail(['id', 'source']);
        abort_if($stored->source === 'pos_simulation', 404);
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'tenant_site_id' => 'integer', 'website_customer_id' => 'integer', 'subtotal_cents' => 'integer', 'discount_cents' => 'integer', 'tax_cents' => 'integer', 'shipping_cents' => 'integer', 'refunded_cents' => 'integer', 'total_cents' => 'integer', 'customer_snapshot' => 'encrypted:array', 'shipping_address' => 'encrypted:array', 'billing_address' => 'encrypted:array', 'shipping_rate_snapshot' => 'array', 'service_request' => 'encrypted:array', 'paid_at' => 'datetime', 'fulfilled_at' => 'datetime', 'cancelled_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function fulfillmentAddress(): ?array
    {
        if ($this->fulfillment_method === 'local_delivery') {
            $request = $this->service_request;
            $address = data_get($request, 'checkout.tax_address') ?: data_get($request, 'delivery_address');

            return is_array($address) && $address !== [] ? $address : $this->shipping_address;
        }

        return $this->fulfillment_method === 'pickup' ? null : $this->shipping_address;
    }

    /** Carrier scans and invoice workflows have their own states. */
    public function localPreparationStatus(): ?string
    {
        return $this->source === 'native' ? match ($this->fulfillment_method) {
            'pickup' => 'ready_for_pickup',
            'local_delivery' => 'out_for_delivery',
            default => null,
        } : null;
    }

    public function localUpdateKind(): ?string
    {
        $preparation = $this->localPreparationStatus();
        if (! $preparation || $this->payment_status !== 'paid' || $this->cancelled_at || $this->order_status === 'cancelled') {
            return null;
        }
        if ($this->fulfillment_status === 'fulfilled' && $this->fulfilled_at) {
            return $this->fulfillment_method === 'pickup' ? 'picked_up' : 'local_delivered';
        }

        return $this->fulfillment_status === $preparation && ! $this->localPreparationRefundPending() ? $preparation : null;
    }

    /** An unresolved card refund blocks invitations to collect goods, even while the order still shows paid. */
    public function localPreparationRefundPending(): bool
    {
        $preparation = $this->localPreparationStatus();

        return $preparation && $this->fulfillment_status === $preparation && $this->nativeRefundPending();
    }

    public function nativeRefundPending(): bool
    {
        if ($this->source !== 'native' || $this->payment_status !== 'paid' || $this->cancelled_at
            || $this->order_status === 'cancelled' || $this->fulfillment_status === 'cancelled') {
            return false;
        }

        return $this->payments()->forTenantId($this->tenant_id)->where('provider', 'stripe')
            ->where('metadata->checkout_version', 1)
            ->when($this->getConnection()->transactionLevel() > 0, fn ($query) => $query->sharedLock())
            ->get(['metadata'])->contains(function (WebsitePayment $payment) {
                return collect((array) ($payment->metadata['refunds'] ?? []))
                    ->contains(fn ($operation) => ! in_array($operation['status'] ?? '', ['succeeded', 'failed', 'canceled'], true));
            });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(WebsiteOrderLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(WebsitePayment::class);
    }

    public function fulfillments(): HasMany
    {
        return $this->hasMany(WebsiteFulfillment::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(WebsiteShipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(WebsiteOrderEvent::class)->latest();
    }
}
