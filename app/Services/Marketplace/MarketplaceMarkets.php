<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use Illuminate\Support\Facades\DB;

class MarketplaceMarkets
{
    public function pickupAvailable(Maker $maker, int $id, ?int $listingId = null): bool
    {
        $pickup = PickupLocation::whereKey($id)->where('active', true)->first();
        if (! $pickup || ! app(StudioPickup::class)->permits($maker, $id, $listingId)) {
            return false;
        }
        $market = Market::where('pickup_location_id', $id)->first();
        if (! $market) {
            return true;
        }

        app(MarketNotices::class)->attach($market->newCollection([$market]));

        return ! $market->hasCancellationNotice && ! $market->superseded_by_market_id && $market->status === 'published'
            && $market->ends_at->isFuture() && (! $market->pickup_cutoff_at || $market->pickup_cutoff_at->isFuture())
            && DB::table('marketplace_market_makers')->where('market_id', $market->id)->where('maker_id', $maker->id)->where('status', 'approved')->exists();
    }

    public function reviewPaidPickup(\App\Models\Marketplace\Order $order): void
    {
        if ($order->group_key === 'shipping' || ! empty($order->fulfillment_details['pickup'])) {
            return;
        }
        $lines = $order->lines()->whereNull('fulfilled_at')->where('fulfillment_status', '!=', 'fulfilled')
            ->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereDoesntHave('eventPickup', fn ($record) => $record->whereIn('status', ['alternative_confirmed', 'shipping_accepted', ...EventPickupLine::PAID_SHIPPING_STATUSES]))
            ->with('eventPickup')->get();
        if ($lines->isEmpty()) {
            return;
        }
        $frozen = $order->checkout->snapshot['pickup'] ?? null;
        if (! $frozen) {
            return;
        }
        $pickup = PickupLocation::find($frozen['id']);
        $market = Market::where('pickup_location_id', $frozen['id'])->first();
        $departure = $market && $lines->contains(fn ($line) => ! DB::table('marketplace_market_makers')->where('market_id', $market->id)->where('maker_id', $line->maker_id)->where('status', 'approved')->exists());
        $changed = $lines->contains(function ($line) use ($market, $pickup, $frozen) {
            if ($market && $line->eventPickup) {
                return (int) $line->eventPickup->market_id !== (int) $market->id || ! app(PickupDisruptions::class)->honors($market, $line->eventPickup->terms);
            }

            return $pickup && ($pickup->name !== $frozen['name'] || $pickup->instructions !== $frozen['instructions']);
        });
        if ($departure || ! $pickup || ! $pickup->active || ($market && $market->status !== 'published') || $pickup->address !== $frozen['address'] || $changed) {
            Order::whereKey($order->id)->where('review_required', false)->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
            $order->refresh();
        }
    }

    public function reviewMakerDeparture(Market $market, Maker $maker): void
    {
        if (! $market->pickup_location_id) {
            return;
        }
        Order::where('group_key', 'pickup:'.$market->pickup_location_id)->where('review_required', false)
            ->whereHas('lines', fn ($q) => $q->where('maker_id', $maker->id)->whereNull('fulfilled_at')->whereColumn('refunded_quantity', '<', 'quantity')
                ->whereDoesntHave('eventPickup', fn ($record) => $record->whereIn('status', EventPickupLine::PAID_SHIPPING_STATUSES)))
            ->update(['review_required' => true, 'review_reason' => Order::MAKER_WITHDREW]);
    }
}
