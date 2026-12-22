<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\VideoCatalogSource;
use Illuminate\Support\Collection;

final class TaggedStoreOptions
{
    /** Map public Shopify tags to the exact option opened by the player. */
    public static function forTags(Collection $tags): Collection
    {
        $keys = [];
        foreach ($tags as $tag) {
            if (preg_match('/^shopify:([1-9][0-9]{0,18}):([1-9][0-9]{0,19})$/D', $tag->product_key, $parts)) {
                $keys[$tag->id] = ['video' => $tag->video_id, 'source' => $parts[1], 'variant' => $parts[2]];
            }
        }
        if (! $keys) {
            return collect();
        }

        $makers = MakerVideo::published()->whereKey(array_column($keys, 'video'))->pluck('maker_id', 'id');
        $sources = VideoCatalogSource::where('provider', 'shopify')->whereKey(array_column($keys, 'source'))
            ->whereIn('maker_id', $makers)->get(['id', 'maker_id', 'reference', 'selections'])->keyBy('id');
        $matches = ChannelVariant::publiclyVisible()->whereIn('maker_id', $makers)
            ->whereIn('variant_id', array_column($keys, 'variant'))->whereIn('shop_domain', $sources->pluck('reference'))
            ->get(['id', 'maker_id', 'variant_id', 'shop_domain'])
            ->groupBy(fn ($row) => $row->maker_id.':'.$row->shop_domain.':'.$row->variant_id);

        $result = collect();
        foreach ($keys as $tagId => ['video' => $video, 'source' => $id, 'variant' => $variant]) {
            $source = $sources->get($id);
            if (! $source || $makers->get($video) !== $source->maker_id || ! isset($source->selections[$variant])) {
                continue;
            }
            $rows = $matches->get($source->maker_id.':'.$source->reference.':'.$variant);
            if ($rows?->count() === 1) {
                $result->put($tagId, $rows->first()->id);
            }
        }

        return $result;
    }
}
