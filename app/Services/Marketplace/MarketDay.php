<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Shop discovery only. A preferred market never assigns fulfillment to a bag. */
final class MarketDay
{
    public const COOKIE = 'mm_preferred_market';

    public function __construct(
        private PublicDiscovery $discovery,
        private MarketNotices $notices,
        private EventPickupCatalog $pickup,
        private EventPickupOffers $deadlines,
    ) {}

    public function dates(?string $selected, ?string $preferred): Collection
    {
        $dates = $this->discovery->matchingMarkets('')->with('source')
            ->orderBy('starts_at')->orderBy('id')->limit(100)->get();
        $extra = array_filter([$selected, $preferred]);
        if ($extra && array_diff($extra, $dates->pluck('slug')->all())) {
            $dates = $dates->merge($this->discovery->matchingMarkets('')->with('source')->whereIn('slug', $extra)->get())->sortBy('starts_at');
        }
        $this->notices->attach($dates);

        return $dates->reject(fn ($date) => $date->hasCancellationNotice)->keyBy('slug');
    }

    public function browse(Request $request, ?Identity $viewer, Collection $goods, Collection $listings, Collection $store, Collection $categories, Collection $saved, Collection $showcases): array
    {
        $requested = $request->validate(['market' => 'nullable|string|max:200'])['market'] ?? null;
        $preferred = $request->cookie(self::COOKIE);
        $dates = $this->dates($requested, $preferred);
        $selectedMarket = $dates->get($requested) ?? $dates->get($preferred);
        $regions = ['SC' => 'Upstate SC', 'NC' => 'Western NC', 'GA' => 'North GA'];
        $groups = $dates->groupBy(function ($date) {
            preg_match('/(?:^|,\s*)(SC|NC|GA|South Carolina|North Carolina|Georgia)\b/i', $date->address ?? '', $match);

            return match (strtoupper($match[1] ?? '')) {
                'SC', 'SOUTH CAROLINA' => 'SC',
                'NC', 'NORTH CAROLINA' => 'NC',
                'GA', 'GEORGIA' => 'GA',
                default => 'all',
            };
        });
        $regions = array_intersect_key($regions, $groups->all()) + ['all' => 'All areas'];
        $area = $request->string('area')->toString();
        $area = isset($regions[$area]) ? $area : array_key_first($regions);
        $nearby = ($area === 'all' ? $dates : $groups->get($area))->unique('name')->take(3);
        $savedDates = $viewer && $nearby->isNotEmpty() ? DB::table('marketplace_saved_events')
            ->where('identity_id', $viewer->id)->whereIn('market_id', $nearby->pluck('id'))->pluck('market_id') : collect();
        $market = $selectedMarket ?? $nearby->first();
        $blocked = $viewer ? app(MakerCommunity::class)->blockedShops($viewer)->pluck('maker_id')->all() : [];
        $followed = $viewer ? DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)
            ->whereNotIn('maker_id', $blocked)->pluck('maker_id') : collect();
        $market?->load(['pickupLocation', 'makers' => fn ($q) => $q->where('marketplace_makers.status', 'approved')
            ->where('marketplace_market_makers.status', 'approved')->whereNotIn('marketplace_makers.id', $blocked)->orderBy('name')]);
        $lineup = $market?->makers->sortByDesc(fn ($maker) => $followed->contains($maker->id))->values() ?? collect();
        $offers = $market && $lineup->isNotEmpty() ? $this->pickup->available($market)->sortByDesc('listing.created_at') : collect();
        $deadlines = $offers->mapWithKeys(fn ($offer) => [$offer->id => $this->deadlines->offerCutoff($offer)->copy()->timezone($market->timezone)]);
        $place = $market ? $this->place($market) : 'Markets';
        $towns = Maker::where('status', 'approved')->whereNotIn('id', $blocked)->whereNotNull('city')->where('city', '<>', '')
            ->distinct()->orderBy('city')->limit(20)->pluck('city');
        $collections = $categories->filter(fn ($category) => $category['labels'] || ! empty($category['discoverable']) || $goods->contains('category_slug', $category['slug']))
            ->map(function ($category) use ($goods) {
                $category['photo'] ??= $goods->firstWhere('category_slug', $category['slug'])['photo_url'] ?? null;

                return $category;
            });
        $pool = $this->tiles($goods, $listings, $store, $blocked, $showcases);
        $placement = app(MarketplaceLocalAds::class)->placement($request, 'shop');
        if ($placement && (collect($blocked)->contains($placement['ad']->maker_id)
            || ! Listing::inStock()->whereKey($placement['ad']->listing_id)->exists())) {
            $placement = null;
        }
        $priced = $pool->filter(fn ($tile) => isset($tile['price']));
        $morning = $priced->filter(fn ($tile) => preg_match('/coffee|espresso|latte|\bmugs?\b|breakfast|honey|pancake/i', $tile['title']))
            ->sortByDesc(fn ($tile) => str_contains(strtolower($tile['title']), 'coffeehouse'));
        $weekend = ($morning->isNotEmpty() ? $morning : $priced)->take(8);
        $gift = $priced->filter(fn ($tile) => $tile['price'] <= 2500)
            ->sortByDesc(fn ($tile) => preg_match('/wax melts?$/i', $tile['title']))->first();
        $candidates = ($priced->isNotEmpty() ? $priced : $pool)->unique('maker.id')->values();
        $highlight = $placement ? $placement['ad']->maker : ($candidates->get(now('America/New_York')->dayOfYear % max(1, $candidates->count()))['maker'] ?? null);
        $picks = $highlight ? $pool->filter(fn ($item) => $item['maker']->is($highlight))->take(3) : collect();
        $shelves = [];
        $savedListings = collect();
        if ($viewer) {
            $shelves['Following'] = $pool->filter(fn ($t) => $followed->contains($t['maker']->id))->unique('maker.id')->take(4);
            $savedListings = DB::table('marketplace_product_preferences')->where(['identity_id' => $viewer->id, 'kind' => 'saved'])->pluck('listing_id');
            $shelves['Saved'] = $pool->filter(fn ($t) => isset($t['listing']) ? $savedListings->contains($t['listing']) : $saved->containsStrict($t['referral'] ?? null))->take(4);
            if (config('marketplace.shop_again')) {
                $shelves['Buy again'] = Order::forBuyer($viewer)->where('identity_id', $viewer->id)->where('test_mode', false)->with(['checkout', 'lines'])->latest('id')->limit(8)->get()
                    ->filter(fn ($order) => app(ShopAgain::class)->available($order, $viewer))->take(4)
                    ->map(fn ($order) => ['title' => 'Order '.$order->id, 'caption' => $order->created_at->format('M j, Y'),
                        'url' => route('marketplace.public.account.shop-again', $order->id)]);
            }
            $shelves = array_filter($shelves, fn ($items) => $items->isNotEmpty());
        }
        [$clips] = $this->discovery->videos('', format: 'short', limit: 8, viewer: $viewer);

        $quickShip = [];
        if ($listings->isNotEmpty() && app(MarketplaceCheckout::class)->blockers() === []) {
            $quickShip = $listings->filter(fn ($item) => $item->shipping && ! $item->variant_family_id && ! $item->pickup_location_ids
                && ! $item->shopify_variant_gid && $item->stock_quantity > 0 && ! $item->squarespaceVariant
                && app(ExternalOrderStores::class)->available($item) && app(MarketplaceRates::class)->accepted($item)
                && app(SellerLaunch::class)->allowed($item, 'shipping') && app(MarketplacePilotAccess::class)->canShop($viewer, $item))->pluck('id')->all();
        }

        return compact('regions', 'area', 'nearby', 'savedDates', 'selectedMarket', 'weekend', 'morning', 'gift', 'savedListings', 'quickShip', 'dates', 'market', 'preferred', 'lineup', 'followed', 'offers', 'deadlines', 'place', 'towns', 'collections', 'placement', 'highlight', 'picks', 'shelves', 'clips');
    }

    private function place(Market $market): string
    {
        $parts = array_map('trim', explode(',', (string) $market->address));
        foreach ($parts as $index => $part) {
            if ($index && preg_match('/^(SC|NC|GA|South Carolina|North Carolina|Georgia)\b/i', $part)) {
                return $parts[$index - 1] ?: 'Markets';
            }
        }

        return 'Markets';
    }

    private function tiles(Collection $goods, Collection $listings, Collection $store, array $blocked, Collection $showcases): Collection
    {
        $makers = Maker::where('status', 'approved')->whereIn('slug', $goods->pluck('maker_slug')->concat($showcases->pluck('maker'))->unique())->get()->keyBy('slug');
        $tiles = collect();
        foreach ($goods as $item) {
            $maker = $makers->get($item['maker_slug']);
            if ($maker && $item['photo_url'] && isset($item['price_cents']) && $item['purchase_mode'] !== 'quote' && empty($item['affiliate'])) {
                $tiles->push(['maker' => $maker, 'photo' => $item['photo_url'], 'price' => $item['price_cents'],
                    'from' => $item['price_is_from'] ?? false, 'title' => $item['title'], 'referral' => $item['preference_id'] ?? null,
                    'url' => route('marketplace.public.shop.good', [$maker->slug, $item['slug']])]);
            }
        }
        $inStock = Listing::inStock()->whereKey($listings->pluck('id'))->pluck('id');
        foreach ($listings as $listing) {
            if ($inStock->contains($listing->id) && filled($listing->images[0] ?? null)) {
                $tiles->push(['maker' => $listing->maker, 'photo' => $listing->images[0], 'price' => $listing->price_cents,
                    'title' => $listing->title, 'listing' => $listing->id, 'url' => route('marketplace.public.product', $listing->slug)]);
            }
        }
        foreach ($store as $card) {
            if ($card['selected'] && ($tile = StoreProductCards::tile($card)) && $tile['url'] && $tile['photo']) {
                $tiles->push($tile);
            }
        }

        foreach ($showcases as $showcase) {
            if ($maker = $makers->get($showcase['maker'])) {
                $tiles->push(['maker' => $maker] + $showcase['item']);
            }
        }

        return $tiles->whereNotIn('maker.id', $blocked)->unique(fn ($tile) => $tile['maker']->id.'|'.mb_strtolower($tile['title']))->values();
    }
}
