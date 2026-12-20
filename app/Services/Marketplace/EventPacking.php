<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Outstanding units across all order pages. Each listing is one sellable variant. */
final class EventPacking
{
    public function totals(Maker $maker, ?int $marketId = null): Collection
    {
        $units = 'item.quantity - item.refunded_quantity';
        $counts = DB::table('marketplace_event_pickup_lines as pickup')
            ->join('marketplace_order_lines as item', 'item.id', 'pickup.order_line_id')
            ->join('marketplace_orders as sale', 'sale.id', 'item.order_id')
            ->where('item.maker_id', $maker->id)->where('sale.status', 'paid')->where('sale.test_mode', false)
            ->where('sale.group_key', 'like', 'pickup:%')->whereNull('item.fulfilled_at')->where('item.fulfillment_status', '!=', 'fulfilled')
            ->whereColumn('item.quantity', '>', 'item.refunded_quantity')->whereNull('pickup.collected_at')
            ->whereIn('pickup.status', ['reserved', 'alternative_requested', 'alternative_offered', 'shipping_requested', 'shipping_offered'])
            ->where(fn ($q) => $q->where('pickup.resolve_at', '>', now())->orWhere('sale.review_required', true))
            ->when($marketId, fn ($q) => $q->where('pickup.market_id', $marketId)
                ->whereIn('pickup.market_id', app(MakerPlus::class)->appearances()->where('maker.id', $maker->id)->select('event.id')->reorder()))
            ->groupBy('pickup.market_id', 'item.listing_id')->select('pickup.market_id', 'item.listing_id')
            ->selectRaw("MAX(item.id) as representative, SUM($units) as paid")
            ->selectRaw("SUM(CASE WHEN sale.review_required OR pickup.status <> 'reserved' THEN $units ELSE 0 END) as review")
            ->selectRaw("SUM(CASE WHEN NOT sale.review_required AND pickup.status = 'reserved' AND item.fulfillment_status = 'ready' THEN $units ELSE 0 END) as ready");

        // Use one purchased title per listing, even if it was renamed while sales were open.
        return DB::query()->fromSub($counts, 'totals')
            ->join('marketplace_markets as event', 'event.id', 'totals.market_id')
            ->join('marketplace_order_lines as product', 'product.id', 'totals.representative')
            ->orderBy('event.starts_at')->orderBy('product.title')->orderBy('totals.listing_id')
            ->get(['totals.*', 'event.name', 'event.timezone', 'event.starts_at', 'product.title'])
            ->groupBy('market_id')->map(function ($products) {
                $event = $products->first();

                $paid = $products->sum('paid');
                $review = $products->sum('review');
                $packing = $paid - $review - $products->sum('ready');

                return ['name' => $event->name, 'date' => Carbon::parse($event->starts_at)->timezone($event->timezone)->format('M j'),
                    'paid' => $paid, 'review' => $review, 'packing' => $packing, 'products' => $products];
            });
    }
}
