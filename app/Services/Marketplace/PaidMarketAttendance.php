<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PaidMarketAttendance
{
    // Derive plans from settled lines. An unpaid bag, failed payment or reversed pickup cannot create a guest.
    public function pickups(): Builder
    {
        return EventPickupLine::query()
            ->whereIn('marketplace_event_pickup_lines.status', ['reserved', 'alternative_requested', 'alternative_offered', 'shipping_requested', 'shipping_offered', 'collected'])
            ->whereHas('line', fn ($line) => $line->whereColumn('quantity', '>', 'refunded_quantity')
                ->whereHas('order', fn ($order) => $order->where('status', 'paid')
                    ->where('test_mode', false)->where('review_required', false)
                    ->whereNotNull('identity_id')->where('group_key', 'like', 'pickup:%')));
    }

    public function identityIds(int $marketId): Collection
    {
        return $this->pickups()->where('marketplace_event_pickup_lines.market_id', $marketId)
            ->join('marketplace_order_lines as paid_lines', 'paid_lines.id', '=', 'marketplace_event_pickup_lines.order_line_id')
            ->join('marketplace_orders as paid_orders', 'paid_orders.id', '=', 'paid_lines.order_id')
            ->distinct()->pluck('paid_orders.identity_id')->map(fn ($id) => (int) $id);
    }

    public function marketIds(int $identityId): Collection
    {
        return $this->pickups()->whereHas('line.order', fn ($order) => $order->where('identity_id', $identityId))
            ->distinct()->pluck('market_id')->map(fn ($id) => (int) $id);
    }

    public function hasPickup(int $identityId, int $marketId): bool
    {
        return $this->pickups()->where('marketplace_event_pickup_lines.market_id', $marketId)
            ->whereHas('line.order', fn ($order) => $order->where('identity_id', $identityId))->exists();
    }
}
