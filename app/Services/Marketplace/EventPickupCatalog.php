<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupOffer;
use Illuminate\Support\Collection;

/** The public event, branded directory and shop all use the confirmed roster and the same stock check. */
final class EventPickupCatalog
{
    public function __construct(private EventPickupOffers $offers) {}

    public function available(Market $market, ?int $makerId = null): Collection
    {
        if ($market->hasCancellationNotice || ! $market->pickupLocation?->active || ! $this->offers->cutoff($market)->isFuture()) {
            return collect();
        }

        $makers = $market->makers->when($makerId, fn ($rows) => $rows->where('id', $makerId))->keyBy('id');

        return PickupOffer::where('market_id', $market->id)->whereIn('maker_id', $makers->keys())->where('active', true)
            ->whereHas('listing', fn ($query) => $query->publiclyVisible())
            ->with(['listing', 'program.organizer.identity'])->orderBy('maker_id')->get()
            ->each(fn ($offer) => $offer->setRelation('market', $market)->setRelation('maker', $makers->get($offer->maker_id)))
            ->filter(fn ($offer) => $this->offers->eligible($offer) && $this->offers->availableUnits($offer) > 0);
    }
}
