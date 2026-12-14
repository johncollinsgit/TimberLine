<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class StoreProductCards
{
    public function paginate(Builder $visible, int $selectedId, ?int $page = null): LengthAwarePaginator
    {
        $keys = ['maker_id', 'shop_domain', 'product_id'];
        $products = (clone $visible)->select($keys)->selectRaw('MIN(title) AS product_title, MIN(id) AS first_variant_id')
            ->groupBy(...$keys)->orderBy('product_title')->orderBy('first_variant_id')
            ->paginate(12, ['*'], 'store_page', $page)->withQueryString();

        if ($products->isEmpty()) {
            return $products;
        }

        // Fetch the visible options for just this page, retaining the shop's search and price filters.
        $options = (clone $visible)->with('maker')->where(function ($query) use ($products, $keys) {
            foreach ($products as $product) {
                $query->orWhere($product->only($keys));
            }
        })->orderBy('id')->get()->groupBy(fn (ChannelVariant $row) => $this->productKey($row));

        return $products->through(function (ChannelVariant $product) use ($options, $selectedId) {
            $variants = $options->get($this->productKey($product), collect());

            return [
                'anchor' => 'store-product-'.$product->first_variant_id,
                'variants' => $variants,
                'selected' => $variants->firstWhere('id', $selectedId)
                    ?? $variants->first(fn ($row) => $row->snapshot['available']) ?? $variants->first(),
            ];
        });
    }

    private function productKey(ChannelVariant $row): string
    {
        return $row->maker_id.'|'.$row->shop_domain.'|'.$row->product_id;
    }
}
