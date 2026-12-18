<?php

namespace App\Models\Marketplace;

use App\Models\ShopifyStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class ChannelVariant extends Model
{
    protected $table = 'marketplace_channel_variants';

    protected $guarded = [];

    protected $hidden = ['product_id', 'variant_id', 'inventory_item_id'];

    /** A channel refresh replaces this together with the catalog row. Clearing the snapshot clears it too. */
    public static function sealedReference(array $variant, array $collections = [], array $covers = []): string
    {
        return Crypt::encryptString(json_encode([
            'collections' => $collections,
            'collection_photos' => $covers,
            'sku' => $variant['sku'] ?? null,
            'quantity' => ($variant['inventoryItem']['tracked'] ?? true) ? ($variant['sellableOnlineQuantity'] ?? null) : null,
        ], JSON_THROW_ON_ERROR));
    }

    /** Only for the authenticated source picker. Collection membership is private shop metadata. */
    public function privateCollectionData(): array
    {
        $snapshot = $this->fromJson($this->attributes['snapshot'] ?? null);
        if (! isset($snapshot['seller_reference'])) {
            return [];
        }

        $data = json_decode(Crypt::decryptString($snapshot['seller_reference']), true, flags: JSON_THROW_ON_ERROR);

        return ['collections' => $data['collections'] ?? [], 'collection_photos' => $data['collection_photos'] ?? []];
    }

    public function getSnapshotAttribute(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $public = $this->fromJson($value);
        // Older rows kept exact quantities in stock. Public pages only need availability.
        unset($public['seller_reference'], $public['stock']);

        return $public;
    }

    /** Only called from authenticated maker setup. Never used to create or adjust inventory. */
    public function sourceReference(Maker $maker): array
    {
        abort_unless((int) $this->maker_id === $maker->id, 403);
        $snapshot = $this->fromJson($this->attributes['snapshot'] ?? null);
        if (! $snapshot) {
            return [];
        }
        $details = isset($snapshot['seller_reference'])
            ? json_decode(Crypt::decryptString($snapshot['seller_reference']), true, flags: JSON_THROW_ON_ERROR)
            : ['quantity' => $snapshot['stock'] ?? null];

        return array_filter([
            'product_id' => (string) $this->product_id, 'variant_id' => (string) $this->variant_id,
            'sku' => $details['sku'] ?? null, 'quantity' => $details['quantity'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'visible' => 'boolean', 'checked_at' => 'immutable_datetime'];
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(ShopifyStore::class, 'shopify_store_id');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('visible', true)->where('checked_at', '>=', now()->subHour())
            ->where(function ($sources): void {
                $sources->whereExists(function ($sub): void {
                    $sub->selectRaw('1')->from('marketplace_makers as m')->join('shopify_stores as s', 's.tenant_id', '=', 'm.tenant_id')
                        ->whereColumn('m.id', 'marketplace_channel_variants.maker_id')->where('m.status', 'approved')
                        ->whereColumn('s.id', 'marketplace_channel_variants.shopify_store_id')->whereColumn('s.shop_domain', 'marketplace_channel_variants.shop_domain')
                        ->whereNull('marketplace_channel_variants.channel_installation_id')->where('s.store_role', 'retail')->whereNotNull('s.installed_at')->whereNotNull('s.access_token');
                })->orWhereExists(function ($sub): void {
                    $sub->selectRaw('1')->from('marketplace_operations as i')->join('marketplace_makers as m', 'm.id', '=', 'i.subject_id')
                        ->whereColumn('i.id', 'marketplace_channel_variants.channel_installation_id')->whereColumn('m.id', 'marketplace_channel_variants.maker_id')
                        ->where('i.kind', 'mm_direct_store_install')->where('i.status', 'connected')->where('m.status', 'approved')->whereNull('marketplace_channel_variants.shopify_store_id');
                });
            });
    }
}
