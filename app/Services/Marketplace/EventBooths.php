<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Booth directions follow the confirmed roster. They never change the agreement or authorize a sale. */
final class EventBooths
{
    public static function canBrowse(Market $market): bool
    {
        return $market->ends_at->isFuture() && ! $market->hasCancellationNotice
            && $market->makers->contains(fn ($maker) => self::label($maker->pivot->booth) !== 'Booth pending');
    }

    public static function label(?string $booth): string
    {
        $label = Str::squish((string) $booth);
        if ($label === '') {
            return 'Booth pending';
        }

        return preg_match('/^booth\b/i', $label) ? $label : 'Booth '.$label;
    }

    /** The caller supplies the confirmed maker's assignment and attaches any current market notices. */
    public static function appearanceLink(Market $market, ?string $makerSlug, ?string $assignment): array
    {
        $label = self::label($assignment);
        $booth = $makerSlug && $label !== 'Booth pending' && $market->ends_at->isFuture() && ! $market->hasCancellationNotice
            ? $label : null;

        return [
            'booth' => $booth,
            'url' => $booth
                ? route('marketplace.public.markets.show', ['slug' => $market->slug, 'maker' => $makerSlug]).'#directory'
                : route('marketplace.public.markets.show', $market->slug),
        ];
    }

    public function current(int $marketId, int $makerId): ?string
    {
        return $this->labels([$marketId], [$makerId])[$marketId][$makerId] ?? null;
    }

    /** Resolve all visible orders together, including two makers at the same event. */
    public function forOrders(Collection $orders): array
    {
        $pickups = [];
        foreach ($orders as $order) {
            if (! str_starts_with($order->group_key, 'pickup:')) {
                continue;
            }
            foreach ($order->lines as $line) {
                if ($line->eventPickup && self::collectingAtEvent($order, $line, $line->eventPickup)) {
                    $pickups[$line->id] = [$line->eventPickup->market_id, $line->maker_id];
                }
            }
        }
        $labels = $this->labels(array_unique(array_column($pickups, 0)), array_unique(array_column($pickups, 1)));

        return array_map(fn ($pair) => $labels[$pair[0]][$pair[1]] ?? null, $pickups);
    }

    public static function collectingAtEvent(Order $order, OrderLine $line, EventPickupLine $pickup): bool
    {
        return $order->status === 'paid' && ! $order->review_required && empty($order->fulfillment_details['pickup'])
            && str_starts_with($order->group_key, 'pickup:') && ! $line->fulfilled_at && $line->quantity > $line->refunded_quantity
            && ! $pickup->collected_at && in_array($pickup->status, ['reserved', 'alternative_requested', 'alternative_offered', 'shipping_requested', 'shipping_offered'], true);
    }

    /** All market reminder channels must agree on the current published date. */
    public static function marketReminderDue(Order $order, OrderLine $line, EventPickupLine $pickup): bool
    {
        if (! $pickup->reminder_at?->lte(now()) || ! self::collectingAtEvent($order, $line, $pickup)
            || ! ($market = $pickup->market) || $market->status !== 'published' || $market->superseded_by_market_id
            || ! $market->ends_at?->isFuture() || ! $market->starts_at?->copy()->subDay()->equalTo($pickup->reminder_at)) {
            return false;
        }

        return ! app(MarketNotices::class)->cancelled($market);
    }

    private function labels(array $marketIds, array $makerIds): array
    {
        if (! $marketIds) {
            return [];
        }
        $dates = Market::whereKey($marketIds)->where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now())->whereHas('pickupLocation', fn ($q) => $q->where('active', true))
            ->with(['makers' => fn ($q) => $q->whereIn('marketplace_makers.id', $makerIds)
                ->where('marketplace_makers.status', 'approved')->where('marketplace_market_makers.status', 'approved')
                ->select('marketplace_makers.id')])->get();
        app(MarketNotices::class)->attach($dates);
        $labels = [];
        foreach ($dates as $market) {
            if (! $market->hasCancellationNotice) {
                foreach ($market->makers as $maker) {
                    $labels[$market->id][$maker->id] = self::label($maker->pivot->booth);
                }
            }
        }

        return $labels;
    }
}
