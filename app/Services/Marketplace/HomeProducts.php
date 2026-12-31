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

    public function cards(Request $request, ?Identity $identity, string $term, ?Collection $shopLinks = null): Collection
    {
        $links = $shopLinks ?? app(ShowcaseProducts::class)->items($identity, $term);
        if ($term !== '') {
            [$listings, $store, $goods] = $this->discovery->products($term);

            return $this->collectCards($listings, $store, $goods)->concat($links);
        }

        // A saved card may be from an older tab than the latest home visit.
        $turn = $shopLinks !== null ? now()->dayOfYear : $request->session()->pull('marketplace_saved_home_turn')
            ?? (($request->session()->get('marketplace_home_turn') ?? random_int(0, 999999)) + 1) % 1000000000;
        if ($shopLinks === null) {
            $request->session()->put('marketplace_home_turn', $turn);
        }
        $follows = $identity ? DB::table('marketplace_maker_follows as f')
            ->join('marketplace_makers as m', 'm.id', '=', 'f.maker_id')->where('f.identity_id', $identity->id)
            ->where('m.status', 'approved')->pluck('m.id', 'm.slug') : collect();
        $blocked = $identity ? app(MakerCommunity::class)->blockedShops($identity)->pluck('maker_id') : collect();
        $cards = collect();
        $placement = $shopLinks === null ? $this->ads->placement($request, 'home') : null;
        if ($placement) {
            $ad = $placement['ad'];
            if (! $blocked->contains($ad->maker_id) && filled($ad->photo_url)
                && Listing::publiclyVisible()->inStock()->whereKey($ad->listing_id)->exists()) {
                $cards->push(['kind' => 'ad', 'maker' => $ad->maker->slug, 'item' => $placement]);
                $blocked->push($ad->maker_id);
            }
        }

        // Signed-off display pieces and maker links have their own non-checkout cards.
        $cutoff = now()->subDays(30)->startOfSecond();
        $groups = $this->inventory($follows, $blocked, $cutoff)
            ->concat($links->reject(fn ($link) => $cards->contains('maker', $link['maker'])))
            ->groupBy('maker')->map(function ($choices) use ($turn) {
                return $choices->groupBy(fn ($card) => $card['kind'] === 'showcase' ? 0 : ($card['fresh'] ? 2 : 1))->sortKeysDesc()
                    ->flatMap(fn ($tier) => $this->rotate($tier, $turn));
            });

        // Grow out of the launch placement as soon as a full row of distinct shops exists.
        $featured = $groups->count() + $cards->count() < self::SIZE
            ? config('marketplace_editorial_shop.featured_maker') : null;
        $shops = $groups->groupBy(function ($choices, $slug) use ($follows, $cutoff) {
            $first = $choices->first();
            $approved = $first['approved_at'];

            return match (true) {
                $follows->has($slug) => 0,
                $approved && $approved->between($cutoff, now()) => 1,
                $first['fresh'] => 2,
                default => 3,
            };
        })->sortKeys()->flatMap(fn ($tier) => $this->rotate($tier, $turn));

        // Offer one card per maker each round. A single shop can fill every empty slot.
        for ($round = 0; $round < self::SIZE && $cards->count() < self::SIZE; $round++) {
            $next = $shops->map(fn ($choices) => $choices->get($round))->filter()->values();
            if ($next->isEmpty()) {
                break;
            }
            if ($round === 0 && $featured && ($index = $next->search(fn ($card) => $card['maker'] === $featured)) !== false) {
                $partner = $next->splice($index, 1);
                $last = min(5 - $cards->count(), $next->count());
                $followCount = $next->filter(fn ($card) => $follows->has($card['maker']))->count();
                $start = $follows->has($featured) ? 0 : min($followCount, max(0, $last - 1));
                if ($follows->has($featured)) {
                    $last = min($last, max(1, $followCount));
                }
                $next->splice($start + $turn % ($last - $start + 1), 0, $partner);
            }
            // Lead each round with stocked goods. Give every maker a turn before repeating a shop.
            $cards = $cards->concat($next->sortBy(fn ($card) => $card['kind'] === 'showcase' ? 1 : 0));
        }

        return $cards->take(self::SIZE)->values();
    }

    private function rotate(Collection $items, int $turn): Collection
    {
        $offset = $turn % $items->count();

        return $items->slice($offset)->concat($items->take($offset))->values();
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

    // Apply stock, photo and audience filters before ranking. Bound hydration on large imports.
    private function shortlist(Builder $ranked, Collection $follows, Collection $blocked, \DateTimeInterface $cutoff): Collection
    {
        return $ranked->getModel()->newQuery()->fromSub($ranked, 'candidates')
            ->join('marketplace_makers as shops', 'shops.id', '=', 'candidates.maker_id')
            ->select('candidates.*')->withCasts(['added' => 'datetime'])->whereNotIn('candidates.maker_id', $blocked)
            ->orderBy('maker_rank')
            ->when($follows->isNotEmpty(), fn ($q) => $q->orderByRaw('case when candidates.maker_id in ('.implode(',', array_fill(0, $follows->count(), '?')).') then 0 else 1 end', $follows->values()->all()))
            ->orderByRaw('case when shops.approved_at between ? and ? then 0 else 1 end', [$cutoff, now()])
            ->orderByDesc('added')->orderByDesc('candidates.id')->limit(self::SIZE * 4)->get();
    }

    private function inventory(Collection $follows, Collection $blocked, \DateTimeInterface $cutoff): Collection
    {
        $native = Listing::publiclyVisible()->inStock()->whereNotNull('images->[0]')->where('images->[0]', '!=', '')
            ->where('images->[0]', 'not like', 'marketplace-drafts/%')->onePerProduct();
        $ranked = (clone $native)->select('id', 'maker_id', 'created_at as added')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY maker_id ORDER BY created_at DESC, id DESC) AS maker_rank');
        $ids = $this->shortlist($ranked, $follows, $blocked, $cutoff)->pluck('id');
        $listings = $native->whereKey($ids)->with('maker')->latest()->latest('id')->get();

        $visible = ChannelVariant::publiclyVisible()->where('snapshot->available', true)
            ->whereNotNull('snapshot->photo')->where('snapshot->photo', '!=', '')
            ->where('snapshot->price_cents', '>', 0);
        $ranked = $this->storeCards->grouped($visible)->selectRaw('MIN(created_at) AS added')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY maker_id ORDER BY MIN(created_at) DESC, MIN(id) DESC) AS maker_rank');
        $rows = $this->shortlist($ranked, $follows, $blocked, $cutoff)->keyBy('id');
        $store = $this->storeCards->cardsFor($visible, $rows)->map(function ($card, $id) use ($rows) {
            $selected = $card['variants']->sortBy('snapshot.price_cents')->first();

            return [
                'selected' => $selected,
                'added' => $rows[$id]->added,
                'from' => $card['variants']->pluck('snapshot.price_cents')->unique()->count() > 1,
            ];
        });

        return $this->collectCards($listings, $store, collect())->map(function ($card) use ($cutoff) {
            $native = $card['kind'] === 'listing';
            $item = $native ? $card['item'] : $card['item']['selected'];
            $added = $native ? $item->created_at : $card['item']['added'];
            $key = $native ? $item->shopify_product_gid : 'gid://shopify/Product/'.$item->product_id;

            return $card + [
                'key' => $item->maker_id.'|'.($key ?: 'listing-'.$item->id),
                'approved_at' => $item->maker->approved_at,
                'fresh' => $added && $added->between($cutoff, now()),
            ];
        })->unique('key')->values();
    }
}
