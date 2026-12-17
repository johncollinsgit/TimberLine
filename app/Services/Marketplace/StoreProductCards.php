<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class StoreProductCards
{
    public const PAGE_SIZE = 12;

    private const PRODUCT_KEYS = ['maker_id', 'shop_domain', 'product_id'];

    public function grouped(Builder $visible): Builder
    {
        return (clone $visible)->select(self::PRODUCT_KEYS)->selectRaw('MIN(title) AS product_title, MIN(id) AS id')
            ->groupBy(...self::PRODUCT_KEYS);
    }

    public function paginate(Builder $visible, int $selectedId, ?int $page = null): LengthAwarePaginator
    {
        $products = $this->grouped($visible)->orderBy('product_title')->orderBy('id')
            ->paginate(self::PAGE_SIZE, ['*'], 'store_page', $page)->withQueryString();

        return $products->setCollection($this->cardsFor($visible, $products->getCollection(), $selectedId));
    }

    public function cardsFor(Builder $visible, Collection $products, int $selectedId = 0): Collection
    {
        if ($products->isEmpty()) {
            return collect();
        }

        // Keep the first visible ID as the link anchor even when another option is in stock.
        $options = (clone $visible)->with('maker')->where(function ($query) use ($products) {
            foreach ($products as $product) {
                $query->orWhere($product->only(self::PRODUCT_KEYS));
            }
        })->orderBy('id')->get()->groupBy(fn (ChannelVariant $row) => $this->productKey($row));

        return $products->map(function (ChannelVariant $product) use ($options, $selectedId) {
            $variants = $options->get($this->productKey($product), collect());

            return [
                'anchor' => 'store-product-'.$product->id,
                'variants' => $variants,
                'selected' => $variants->firstWhere('id', $selectedId)
                    ?? $variants->first(fn ($row) => $row->snapshot['available'] ?? false) ?? $variants->first(),
            ];
        });
    }

    private function productKey(ChannelVariant $row): string
    {
        return $row->maker_id.'|'.$row->shop_domain.'|'.$row->product_id;
    }
}
