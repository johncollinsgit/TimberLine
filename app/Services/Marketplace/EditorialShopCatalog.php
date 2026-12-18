<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use Illuminate\Support\Collection;

class EditorialShopCatalog
{
    /** Public referrals stay attached to an approved maker and its reviewed storefront. */
    public function items(): Collection
    {
        $stores = config('marketplace_editorial_shop.makers', []);
        $makers = Maker::where('status', 'approved')->whereIn('slug', array_keys($stores))->get(['id', 'slug', 'name', 'city', 'image_url', 'tenant_id', 'status', 'private_details'])->keyBy('slug');

        return $this->reviewedItems($makers->keys()->all())->map(function (array $item) use ($makers): array {
            $maker = $makers[$item['maker_slug']];
            $photo = $item['photo_url'];
            $photoSources = [];
            if (str_starts_with($photo, 'https://theforestrystudio.com/cdn/shop/')) {
                foreach ([240, 480, 800, 1280] as $width) {
                    $photoSources[] = $photo.(str_contains($photo, '?') ? '&' : '?').'width='.$width.' '.$width.'w';
                }
            }

            return [...$item, 'photo_srcset' => implode(', ', $photoSources), 'id' => $maker->slug.'/'.$item['slug'], 'maker_name' => $maker->name, 'maker_avatar' => $maker->avatarUrl(), 'city' => $maker->city,
                'currency' => 'USD', 'checkout_url' => app(StoreOrderChannels::class)->editorialCheckout($maker, $item), 'purchase_location' => $item['purchase_mode'] === 'quote' ? 'maker_quote' : 'marketplace', 'verified_at' => config('marketplace_editorial_shop.verified_at')];
        });
    }

    /** Public product details only, without checking store channels for every tag on a video page. */
    public function reviewedFor(Maker $maker): Collection
    {
        return $maker->status === 'approved' ? $this->reviewedItems([$maker->slug]) : collect();
    }

    private function reviewedItems(array $makerSlugs): Collection
    {
        $stores = config('marketplace_editorial_shop.makers', []);
        $products = collect(config('marketplace_editorial_shop.products', []));
        $preferenceIds = $products->countBy(fn (array $item) => $item['preference_id'] ?? 0);

        return $products->filter(function (array $item) use ($makerSlugs, $stores): bool {
            $slug = $item['maker_slug'];
            if (($item['retired'] ?? false) || ! isset($stores[$slug]) || ! in_array($slug, $makerSlugs, true)) {
                return false;
            }
            foreach (['product_url', 'source_url', 'photo_url'] as $key) {
                $url = parse_url($item[$key]);
                if (($url['scheme'] ?? null) !== 'https' || ($url['host'] ?? null) !== $stores[$slug] || isset($url['user']) || isset($url['port'])) {
                    return false;
                }
            }

            return true;
        })->map(function (array $item) use ($preferenceIds): array {
            $saveId = $item['preference_id'] ?? null;
            $item['preference_id'] = is_int($saveId) && $saveId > 0 && $preferenceIds->get($saveId) === 1 ? $saveId : null;

            return $item;
        })->values();
    }
}
