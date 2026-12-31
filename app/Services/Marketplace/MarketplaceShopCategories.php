<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Listing;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MarketplaceShopCategories
{
    private const FEATURED = [
        'art-prints' => ['Art & Prints', ['Art', 'Prints', 'Art and Prints']],
        'jewelry' => ['Jewelry', ['Jewellery']],
        'ceramics' => ['Ceramics', ['Pottery']],
        'candles' => ['Candles', ['Candle']],
    ];

    public function menu(?\App\Models\Marketplace\Identity $viewer = null): Collection
    {
        $blocked = $viewer ? app(MakerCommunity::class)->blockedShops($viewer)->pluck('maker_id')->all() : [];
        $hidden = $blocked ? \App\Models\Marketplace\Maker::whereKey($blocked)->pluck('slug') : collect();
        $goods = app(EditorialShopCatalog::class)->items()->whereNotIn('maker_slug', $hidden);

        return $this->populated($this->all(app(ShowcaseProducts::class)->items($viewer), $blocked), $goods);
    }

    public function populated(Collection $categories, Collection $goods): Collection
    {
        foreach ($goods as $item) {
            $slug = $item['category_slug'];
            $category = $categories->get($slug) ?? ['slug' => $slug, 'name' => $item['category'], 'labels' => []];
            $category['discoverable'] = true;
            $category['photo'] ??= $item['photo_url'];
            $categories->put($slug, $category);
        }

        return $categories->filter(fn ($category) => $category['labels'] || ! empty($category['discoverable']));
    }

    public function all(?Collection $showcases = null, array $blocked = []): Collection
    {
        $categories = [];
        $aliases = [];
        foreach (self::FEATURED as $slug => [$name, $alternates]) {
            $categories[$slug] = ['slug' => $slug, 'name' => $name, 'labels' => [], 'photo' => '/images/marketplace/categories/'.$slug.'.jpg'];
            foreach ([$name, ...$alternates] as $label) {
                $aliases[Str::slug($label)] = $slug;
            }
        }

        $groups = Listing::publiclyVisible()->whereNotIn('maker_id', $blocked)->select('category')->selectRaw('max(id) as sample_id')->groupBy('category')->orderBy('category')->get();
        $photos = Listing::publiclyVisible()->whereKey($groups->pluck('sample_id'))->get(['id', 'images'])->keyBy('id');
        foreach ($groups as $group) {
            $label = $group->category;
            $slug = Str::slug($label) ?: 'category-'.substr(hash('sha256', $label), 0, 12);
            $slug = $aliases[$slug] ?? $slug;
            $categories[$slug] ??= ['slug' => $slug, 'name' => $label, 'labels' => [], 'photo' => null];
            $categories[$slug]['labels'][] = $label;
            $categories[$slug]['photo'] ??= $photos->get($group->sample_id)?->images[0] ?? null;
        }

        if ($showcases !== null) {
            $connected = ChannelVariant::publiclyVisible()->whereNotIn('maker_id', $blocked)
                ->whereNotNull('snapshot->category')->selectRaw('MAX(id) as sample_id')->groupBy('snapshot->category')->pluck('sample_id');
            $sources = ChannelVariant::publiclyVisible()->whereKey($connected)->get(['id', 'snapshot'])
                ->map(fn ($v) => ['category' => $v->snapshot['category'] ?? null, 'photo' => $v->snapshot['photo'] ?? null, 'channel' => true])
                ->toBase()->concat($showcases->pluck('item'));
            foreach ($sources as $item) {
                $label = $item['category'];
                if (! is_string($label) || blank($label) || mb_strlen($label) > 80) {
                    continue;
                }
                $slug = Str::slug($label) ?: 'category-'.substr(hash('sha256', $label), 0, 12);
                $slug = $aliases[$slug] ?? $slug;
                $categories[$slug] ??= ['slug' => $slug, 'name' => trim($label), 'labels' => [], 'photo' => null];
                $categories[$slug]['photo'] ??= $item['photo'];
                $categories[$slug]['discoverable'] = true;
                $categories[$slug][isset($item['channel']) ? 'channels' : 'showcases'][] = $label;
            }
        }

        return collect($categories);
    }
}
