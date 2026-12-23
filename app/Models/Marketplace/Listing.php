<?php

namespace App\Models\Marketplace;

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
