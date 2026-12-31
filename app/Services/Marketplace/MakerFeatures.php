<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Storage;

/** Staff-produced features are independent of the owner's Studio posts and checkout listings. */
final class MakerFeatures
{
    public static function available(Maker $maker): array
    {
        $clips = config('marketplace-makers.'.$maker->slug.'.clips');
        if (! $clips || $maker->status !== 'approved' || ! MakerVideo::invited($maker->id)
            || ! preg_match('/^[a-z0-9-]+$/D', $maker->slug)) {
            return [];
        }
        $folder = self::folder($maker);
        $disk = Storage::disk('marketplace_video');
        if (! $disk->exists($folder.'/edition.json')) {
            return [];
        }
        $edition = json_decode($disk->get($folder.'/edition.json'), true);
        if (($edition['maker'] ?? null) !== $maker->id || ($edition['slug'] ?? null) !== $maker->slug
            || ($edition['clips'] ?? []) !== array_keys($clips)) {
            return [];
        }

        return $clips + config('marketplace-makers.'.$maker->slug.'.products', []);
    }

    public static function folder(Maker $maker): string
    {
        return 'editorial/'.$maker->id.'/'.$maker->slug;
    }

    public static function visible(Maker $maker, ?Identity $viewer): array
    {
        $clips = self::available($maker);
        if (! $clips || ($viewer && app(MakerCommunity::class)->blockedShops($viewer)->where('maker_id', $maker->id)->exists())) {
            return [];
        }

        return array_diff_key($clips, $maker->private_details['hidden_features'] ?? []);
    }

    /** Resolve only exact product IDs inside this shop. Never route a shopper to a source storefront. */
    public static function products(Maker $maker, ?Identity $viewer): array
    {
        $features = self::visible($maker, $viewer);
        if (! $features) {
            return [];
        }
        $ids = array_column($features, 'source_product_id');
        $mapped = collect($maker->private_details['import_references'] ?? [])
            ->filter(fn ($entry) => in_array($entry['product_id'] ?? null, $ids, true));
        $listings = $maker->listings()->publiclyVisible()
            ->where(fn ($query) => $query->whereIn('id', $mapped->keys())
                ->orWhereHas('squarespaceVariant', fn ($variants) => $variants->whereIn('product_id', $ids)
                    ->whereHas('store', fn ($store) => $store->where('maker_id', $maker->id))))
            ->with('squarespaceVariant')->orderByDesc('stock_quantity')->orderBy('id')->get();
        $native = [];
        foreach ($listings as $listing) {
            $id = $listing->squarespaceVariant?->product_id ?? ($mapped[$listing->id]['product_id'] ?? null);
            if ($id) {
                $native[$id] ??= route('marketplace.public.product', $listing->slug);
            }
        }
        // Only the reviewed public edition can supply a preview. Never read a private import here.
        $catalog = config('marketplace-makers.'.$maker->slug.'.catalog', []);
        foreach ($features as $key => &$item) {
            $item['native'] = isset($native[$item['source_product_id'] ?? '']);
            if (! $item['native'] && isset($catalog[$item['source_product_id'] ?? ''])) {
                $item['catalog'] = $catalog[$item['source_product_id']];
                $item['size'] = $item['catalog']['size'];
            }
            $item['url'] = $native[$item['source_product_id'] ?? ''] ?? route('marketplace.public.maker.feature.preview', [$maker->slug, $key]);
        }
        unset($item);

        return $features;
    }

    public static function artwork(Maker $maker, string $name): string
    {
        return route('marketplace.public.maker.feature.asset', [$maker->slug, $name]);
    }
}
