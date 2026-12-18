<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HomeProducts
{
    private const SIZE = 12;

    public function __construct(private PublicDiscovery $discovery, private MarketplaceLocalAds $ads, private StoreProductCards $storeCards) {}

    public function cards(Request $request, ?Identity $identity, string $term): Collection
    {
        if ($term !== '') {
            [$listings, $store, $goods] = $this->discovery->products($term);

            return $this->collectCards($listings, $store, $goods);
        }

        // A saved card may be from an older tab than the latest home visit.
        $turn = $request->session()->pull('marketplace_saved_home_turn')
            ?? (($request->session()->get('marketplace_home_turn') ?? random_int(0, 999999)) + 1) % 1000000000;
        $request->session()->put('marketplace_home_turn', $turn);
        $partner = config('marketplace_editorial_shop.featured_maker');
        $follows = $identity ? DB::table('marketplace_maker_follows as f')
            ->join('marketplace_makers as m', 'm.id', '=', 'f.maker_id')->where('f.identity_id', $identity->id)
            ->where('m.status', 'approved')->pluck('m.id', 'm.slug') : collect();
        $partnerId = Maker::where('status', 'approved')->where('slug', $partner)->value('id');
        $placement = $this->ads->placement($request, 'home');
        $groups = $this->collectCards(
            $this->listings($follows, $partnerId), $this->storeProducts($follows, $partnerId),
            app(EditorialShopCatalog::class)->items()
        )->groupBy('maker');

        $cards = collect();
        if ($placement) {
            $slug = $placement['ad']->maker->slug;
            $cards->push(['kind' => 'ad', 'maker' => $slug, 'item' => $placement]);
            $groups->forget($slug);
        }

        // Give each eligible shop a first turn before repeating any shop.
        $featured = $groups->pull($partner);
        [$preferred, $other] = $groups->partition(fn ($items, $slug) => $follows->has($slug));
        $first = $cards->count();
        foreach ([$preferred, $other] as $tier) {
            $shops = $tier->values();
            $count = $shops->count();
            for ($i = 0; $i < $count; $i++) {
                $choices = $shops[($i + $turn) % $count];
                $cards->push($choices[$turn % $choices->count()]);
            }
        }
        if ($featured) {
            // Rotate inside the maker's tier, borrowing one adjacent spot if the tier is full or empty.
            $last = min(5, $cards->count());
            if ($follows->has($partner)) {
                $start = $first;
                $last = min($last, $first + max(1, $preferred->count()));
            } else {
                $start = min($first + $preferred->count(), max($first, $last - 1));
            }
            $cards->splice($start + $turn % ($last - $start + 1), 0, [$featured[$turn % $featured->count()]]);
        }

        $organic = $preferred->union($other);
        $rounds = $organic->max(fn ($items) => $items->count()) ?? 0;
        for ($round = 1; $cards->count() < self::SIZE && $round < $rounds; $round++) {
            foreach ($organic as $choices) {
                if ($choices->count() > $round) {
                    $cards->push($choices[($turn + $round) % $choices->count()]);
                }
            }
        }

        return $cards->take(self::SIZE)->values();
    }

    private function collectCards(iterable $listings, iterable $store, Collection $goods): Collection
    {
        $rows = collect();
        foreach ($listings as $listing) {
            $rows->push(['kind' => 'listing', 'maker' => $listing->maker->slug, 'item' => $listing]);
        }
        foreach ($store as $product) {
            if ($variant = $product['selected']) {
                $rows->push(['kind' => 'store', 'maker' => $variant->maker->slug, 'item' => $product]);
            }
        }
        foreach ($goods->sortBy(fn ($item) => $item['home_order'] ?? PHP_INT_MAX) as $item) {
            $rows->push(['kind' => 'editorial', 'maker' => $item['maker_slug'], 'item' => $item]);
        }

        return $rows;
    }

    // Rank before limiting so a single bulk import cannot displace every other maker.
    private function shortlist(Builder $query, Collection $follows, ?int $partnerId): Collection
    {
        return $query->getModel()->newQuery()->fromSub($query, 'candidates')->where('maker_rank', '<=', 3)
            ->when($partnerId, fn ($q) => $q->orderByRaw('case when maker_id = ? then 0 else 1 end', [$partnerId]))
            ->orderBy('maker_rank')
            ->when($follows->isNotEmpty(), fn ($q) => $q->orderByRaw('case when maker_id in ('.implode(',', array_fill(0, $follows->count(), '?')).') then 0 else 1 end', $follows->values()->all()))
            ->orderByDesc('id')->limit(self::SIZE * 3)->get();
    }

    private function listings(Collection $follows, ?int $partnerId): Collection
    {
        $ranked = Listing::publiclyVisible()->select('id', 'maker_id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY maker_id ORDER BY id DESC) AS maker_rank');
        $ids = $this->shortlist($ranked, $follows, $partnerId)->pluck('id');

        return Listing::publiclyVisible()->whereKey($ids)->with('maker')->latest('id')->get();
    }

    private function storeProducts(Collection $follows, ?int $partnerId): Collection
    {
        // Match the public shop's ordering and anchor, including products beyond its first page.
        $visible = ChannelVariant::publiclyVisible();
        $ranked = $this->storeCards->grouped($visible)
            ->selectRaw('ROW_NUMBER() OVER (ORDER BY MIN(title), MIN(id)) AS position_in_shop')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY maker_id ORDER BY MIN(id) DESC) AS maker_rank');
        $rows = $this->shortlist($ranked, $follows, $partnerId)->keyBy('id');

        return $this->storeCards->cardsFor($visible, $rows)->map(fn ($card, $id) => [
            'anchor' => $card['anchor'],
            'page' => intdiv($rows[$id]->position_in_shop - 1, StoreProductCards::PAGE_SIZE) + 1,
            'selected' => $card['selected'],
        ]);
    }
}
