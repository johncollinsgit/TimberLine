<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\SquarespaceStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Listing extends Model
{
    protected $table = 'marketplace_listings';

    protected $guarded = [];

    public function needsDeliverySetup(): bool
    {
        return in_array($this->status, ['draft', 'pending'], true) && $this->published_revision === null
            && ! $this->shipping && empty($this->pickup_location_ids);
    }

    public function draftPhotoDirectory(): string
    {
        return 'marketplace-drafts/'.$this->maker_id;
    }

    public function editorImages(): array
    {
        $prefix = $this->draftPhotoDirectory().'/';

        return array_map(fn ($image) => str_starts_with($image, $prefix)
            ? route('marketplace.public.maker.draft-photo', [$this->maker_id, $this->id, basename($image)])
            : $image, $this->images ?? []);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('marketplace_listings.status', 'approved')
            ->whereHas('maker', fn (Builder $maker) => $maker->where('status', 'approved'));
    }

    /** Only group explicitly linked options. Filter by maker, visibility, delivery and budget first. */
    public function scopeOnePerProduct(Builder $query): Builder
    {
        $ids = (clone $query)->withoutEagerLoads()->reorder()
            ->selectRaw('MIN(marketplace_listings.id)')
            ->groupBy('marketplace_listings.maker_id')
            ->groupByRaw('COALESCE(marketplace_listings.variant_family_id, marketplace_listings.id)');

        return $query->whereIn('marketplace_listings.id', $ids);
    }

    /** Apply source freshness before limiting recommendations or showing a product as in stock. */
    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('marketplace_listings.stock_quantity', '>', 0)->where(function (Builder $stock) {
            $stock->whereDoesntHave('squarespaceVariant');
            if (SquarespaceStock::enabled()) {
                $stock->orWhereHas('squarespaceVariant', fn ($variant) => $variant
                    ->where('confirmed_at', '>', now()->subMinutes(SquarespaceStock::FRESH_MINUTES))->where('confirmed_at', '<=', now())
                    ->whereNull(['marketplace_listings.connection_id', 'marketplace_listings.source_variant_id',
                        'marketplace_listings.shopify_product_gid', 'marketplace_listings.shopify_variant_gid'])
                    ->whereHas('store', fn ($store) => $store->where('status', 'connected')
                        ->whereColumn('marketplace_squarespace_stores.maker_id', 'marketplace_listings.maker_id')));
            }
        });
    }

    public function squarespaceVariant(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SquarespaceVariant::class, 'listing_id');
    }

    protected function casts(): array
    {
        return ['images' => 'array', 'pickup_location_ids' => 'array', 'shipping' => 'boolean', 'price_cents' => 'integer', 'stock_quantity' => 'integer', 'revision' => 'integer', 'published_revision' => 'integer', 'synced_at' => 'datetime'];
    }

    /** The purchased option must survive price changes without being silently substituted. */
    public function receiptOption(): array
    {
        return [
            'source' => (string) $this->source_variant_id,
            'variant' => (string) $this->shopify_variant_gid,
            'label' => trim((string) $this->variant_label),
        ];
    }

    public function maker(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function levels(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InventoryLevel::class, 'listing_id');
    }
}
