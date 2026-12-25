<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ShopperActivity
{
    public function __construct(private VerifiedPurchase $verified) {}

    public function plans(Identity $member): Collection
    {
        $tickets = (config('marketplace.market_reminders') || config('marketplace_alerts.pickup_reminders')) ? app(PaidMarketAttendance::class)->marketIds($member->id) : [];

        return Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->where(fn ($query) => $query
                ->whereIn('id', DB::table('marketplace_market_rsvps')->where('identity_id', $member->id)->select('market_id'))
                ->orWhereIn('id', $tickets))
            ->orderBy('starts_at')->get();
    }

    /** Only the shopper can access attached booth receipts and individual products. */
    public function forMember(Identity $member): array
    {
        [$items, $markets, $pickups] = $this->purchases($member);
        foreach (app(VerifiedMarketSale::class)->receipts($member->id) as $receipt) {
            $markets[] = $receipt['market_id'];
            foreach ($receipt['items'] as $item) {
                if (is_numeric($item['quantity']) && $item['quantity'] > 0) {
                    $items->push(['maker_id' => $receipt['maker_id'], 'title' => $item['title'], 'units' => (int) $item['quantity']]);
                }
            }
        }

        $visits = Market::where('status', 'published')->whereIn('id', $markets)->latest('starts_at')->get();
        $top = $items->groupBy(fn ($item) => $item['maker_id'].'|'.$item['title'])
            ->map(fn ($group) => [...$group->first(), 'units' => $group->sum('units')])->sortByDesc('units')->take(3);
        $makers = Maker::where('status', 'approved')->whereIn('id', $top->pluck('maker_id'))->get(['id', 'name', 'slug'])->keyBy('id');

        return ['products' => $items->sum('units'), 'markets' => $visits->count(), 'pickups' => $pickups,
            'top' => $top, 'makers' => $makers, 'visits' => $visits, 'plans' => $this->plans($member)];
    }

    /** Never expose private POS links, market plans, receipt details or spending. */
    public function publicCounts(Identity $member): array
    {
        $ownShops = $member->memberships()->select('maker_id')->whereNotNull('maker_id');
        $orders = Order::where('identity_id', $member->id)
            ->whereIn('status', ['paid', 'partially_refunded'])
            ->where(['test_mode' => false, 'review_required' => false])
            ->where('total_cents', '>', 0)
            ->with(['checkout', 'lines' => fn ($lines) => $lines->where('fulfillment_status', 'fulfilled')
                ->whereNotIn('maker_id', $ownShops)->with(['maker', 'eventPickup', 'returns'])]);

        $products = $pickups = 0;
        $markets = [];
        foreach ($orders->lazyById(100) as $order) {
            if ($order->lines->isEmpty() || ! $this->verified->eligibleRetainedOrder($order)) {
                continue;
            }
            $pickupOrder = str_starts_with($order->group_key, 'pickup:');
            $collected = false;
            foreach ($order->lines->filter($this->verified->eligibleLine(...)) as $line) {
                $products += $line->quantity - $line->refunded_quantity;
                $event = $line->eventPickup;
                if ($pickupOrder && (! $event || $event->status === 'collected')) {
                    $collected = true;
                    if ($event) {
                        $markets[$event->market_id] = true;
                    }
                }
            }
            $pickups += (int) $collected;
        }

        return ['products' => $products, 'markets' => count($markets), 'pickups' => $pickups];
    }

    private function purchases(Identity $member): array
    {
        $lines = OrderLine::with(['order:id,group_key', 'eventPickup:order_line_id,status,market_id'])
            ->whereHas('order', fn ($query) => $query->forBuyer($member)
                ->where(['status' => 'paid', 'test_mode' => false, 'review_required' => false]))
            ->whereColumn('quantity', '>', 'refunded_quantity')->whereRaw('unit_price_cents * quantity > discount_cents')
            ->get(['id', 'order_id', 'maker_id', 'title', 'quantity', 'refunded_quantity', 'fulfillment_status']);
        $items = collect();
        $pickups = $markets = [];
        foreach ($lines as $line) {
            $items->push(['maker_id' => $line->maker_id, 'title' => $line->title, 'units' => $line->quantity - $line->refunded_quantity]);
            if (! str_starts_with($line->order->group_key, 'pickup:')) {
                continue;
            }
            if ($line->eventPickup?->status === 'collected') {
                $markets[] = $line->eventPickup->market_id;
                $pickups[$line->order_id] = true;
            } elseif (! $line->eventPickup && $line->fulfillment_status === 'fulfilled') {
                $pickups[$line->order_id] = true;
            }
        }
        foreach (app(PurchaseHistory::class)->storeReceipts($member) as $checkout) {
            // A partial refund does not identify which individual items were returned.
            if ($checkout->status !== 'paid' || ($checkout->provider_cart['receipt']['refund_cents'] ?? 0) > 0) {
                continue;
            }
            $snapshot = $checkout->snapshot;
            foreach ($snapshot['lines'] ?? [$snapshot] as $item) {
                if (! empty($item['title']) && ($item['quantity'] ?? 0) > 0) {
                    $items->push(['maker_id' => $snapshot['maker_id'], 'title' => $item['title'], 'units' => (int) $item['quantity']]);
                }
            }
        }

        return [$items, $markets, count($pickups)];
    }
}
