<?php

namespace App\Models\Marketplace;

use App\Models\ShopifyStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelVariant extends Model
{
    protected $table = 'marketplace_channel_variants';

    protected $guarded = [];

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
