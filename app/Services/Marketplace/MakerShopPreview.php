<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Collection;

/** Private, owner-only presentation. This never publishes or changes a listing. */
final class MakerShopPreview
{
    // Respect explicit variant families as well as legacy imported groups.
    public function groups(Maker $maker, ?string $title = null): Collection
    {
        $rows = $maker->listings()->whereIn('status', ['draft', 'pending', 'approved'])
            ->when($title !== null, fn ($query) => $query->where('title', $title))
            ->latest('id')->get(['id', 'slug', 'title', 'variant_label', 'variant_family_id', 'price_cents'])->toBase();

        return $this->byProduct($maker, $rows);
    }

    /** Limit film work to a single shelf, including for very large shops. */
    public function shelf(Maker $maker): Collection
    {
        $recent = $maker->listings()
            ->whereIn('status', $maker->status === 'approved' ? ['approved'] : ['draft', 'pending', 'approved'])
            ->latest('id')->limit(24)
            ->get(['id', 'maker_id', 'slug', 'title', 'variant_label', 'variant_family_id', 'price_cents', 'images']);

        return $this->byProduct($maker, $recent->toBase())->take(4);
    }

    private function byProduct(Maker $maker, Collection $rows): Collection
    {
        $references = $maker->private_details['import_references'] ?? [];

        return $rows->groupBy(function (Listing $item) use ($references) {
            if ($item->variant_family_id) {
                return 'family:'.$item->variant_family_id;
            }
            if (! str_starts_with($item->slug, 'brought-') || blank($item->variant_label)) {
                return 'listing:'.$item->id;
            }

            return 'import:'.($references[$item->id]['product_id'] ?? '').'|'.$item->title;
        })->values();
    }
}
