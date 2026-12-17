<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupOffer;
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\StoreProductCards;
use Illuminate\Http\Request;

class MarketShopController extends Controller
{
    public function __invoke(Request $request, string $slug, MarketNotices $notices, EventPickupOffers $pickup, StoreProductCards $cards)
    {
        $market = Market::where('slug', $slug)->whereNull('superseded_by_market_id')->where('status', 'published')
            ->with(['pickupLocation', 'makers' => fn ($q) => $q->where('marketplace_makers.status', 'approved')
                ->where('marketplace_market_makers.status', 'approved')->orderBy('name')])->firstOrFail();
        $notices->attach($market->newCollection([$market]));
        if ($market->hasCancellationNotice || $market->ends_at->isPast()) {
            return redirect()->route('marketplace.public.markets.show', $market->slug);
        }

        $maker = $request->filled('maker') ? $market->makers->firstWhere('id', $request->integer('maker')) : null;
        abort_if($request->filled('maker') && ! $maker, 404);
        $ids = $maker ? [$maker->id] : $market->makers->modelKeys();
        $offers = collect();
        if ($market->pickupLocation?->active && $pickup->cutoff($market)->isFuture()) {
            $offers = PickupOffer::where('market_id', $market->id)->whereIn('maker_id', $ids)->where('active', true)
                ->whereHas('listing', fn ($q) => $q->publiclyVisible())->with(['maker', 'listing', 'program.organizer.identity', 'market.pickupLocation'])
                ->orderBy('maker_id')->get()->filter(fn ($offer) => $pickup->eligible($offer) && $pickup->availableUnits($offer) > 0);
        }
        // Only a real event pickup offer authorizes collection. A shared Shopify
        // preview is still browse-only unless the store's own gates allow sales.
        $store = $cards->paginate(ChannelVariant::publiclyVisible()->whereIn('maker_id', $ids), 0);

        return response()->view('marketplace.market-shop', compact('market', 'maker', 'offers', 'store'))
            ->header('Cache-Control', 'private, no-store');
    }
}
