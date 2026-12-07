<?php

namespace App\Services\Marketplace;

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

    public function all(): Collection
    {
        $categories = [];
        $aliases = [];
        foreach (self::FEATURED as $slug => [$name, $alternates]) {
            $categories[$slug] = ['slug' => $slug, 'name' => $name, 'labels' => [], 'photo' => '/images/marketplace/categories/'.$slug.'.jpg'];
            foreach ([$name, ...$alternates] as $label) {
                $aliases[Str::slug($label)] = $slug;
            }
        }

        $groups = Listing::publiclyVisible()->select('category')->selectRaw('max(id) as sample_id')->groupBy('category')->orderBy('category')->get();
        $photos = Listing::publiclyVisible()->whereKey($groups->pluck('sample_id'))->get(['id', 'images'])->keyBy('id');
        foreach ($groups as $group) {
            $label = $group->category;
            $slug = Str::slug($label) ?: 'category-'.substr(hash('sha256', $label), 0, 12);
            $slug = $aliases[$slug] ?? $slug;
            $categories[$slug] ??= ['slug' => $slug, 'name' => $label, 'labels' => [], 'photo' => null];
            $categories[$slug]['labels'][] = $label;
            $categories[$slug]['photo'] ??= $photos->get($group->sample_id)?->images[0] ?? null;
        }

        return collect($categories);
    }
}
