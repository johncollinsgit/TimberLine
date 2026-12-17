<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteProductVariant extends Model
{
    use HasTenantScope;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'website_product_id' => 'integer', 'price_cents' => 'integer', 'wholesale_price_cents' => 'integer', 'compare_at_price_cents' => 'integer', 'inventory_quantity' => 'integer', 'shipping_weight_ounces' => 'integer', 'shipping_length_inches' => 'integer', 'shipping_width_inches' => 'integer', 'shipping_height_inches' => 'integer', 'is_available' => 'boolean', 'options' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(WebsiteProduct::class, 'website_product_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WebsiteInventoryMovement::class);
    }

    /** A single aggregate for the whole variant list, scoped to each variant's tenant. */
    public function scopeWithActiveHolds(Builder $query): Builder
    {
        return $query->addSelect(['held_quantity' => WebsiteInventoryReservation::query()
            ->whereColumn('website_inventory_reservations.tenant_id', 'website_product_variants.tenant_id')
            ->whereColumn('website_product_variant_id', 'website_product_variants.id')
            ->where('status', 'active')->selectRaw('COALESCE(SUM(quantity), 0)')]);
    }

    /** Null means tracking was deliberately disabled. A missing tracked count cannot be sold. */
    public function availableStock(bool $tracked, bool $lock = false): ?int
    {
        if (! $tracked) {
            return null;
        }
        if (! $lock && isset($this->held_quantity)) {
            $held = $this->held_quantity;
        } else {
            $holds = WebsiteInventoryReservation::query()->forTenantId($this->tenant_id)
                ->where('website_product_variant_id', $this->id)->where('status', 'active');
            // After locking the variant, use a current read for holds created while we waited (MySQL RR).
            $held = $lock ? $holds->lockForUpdate()->get()->sum('quantity') : $holds->sum('quantity');
        }

        return max(0, (int) $this->inventory_quantity - (int) $held);
    }

    public function storefrontMaximum(bool $tracked): int
    {
        return $this->is_available ? min(20, $this->availableStock($tracked) ?? 20) : 0;
    }
}
