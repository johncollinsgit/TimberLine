<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class MarketPassport
{
    public function __construct(private CustomerFavorites $favorites, private VerifiedPurchase $purchase) {}

    private const PICKUP_LEVELS = [1, 3, 10, 25];

    // A shipment substituted for an event pickup is still fulfilled, but never a visit.
    private function pickups(Identity $member, ?int $receiptId = null): LazyCollection
    {
        $verifiedOrders = [];

        return OrderLine::whereHas('order', fn ($order) => $order->where([
            'identity_id' => $member->id, 'test_mode' => false, 'review_required' => false,
        ])->whereIn('status', ['paid', 'partially_refunded'])->where('total_cents', '>', 0)->where('group_key', 'like', 'pickup:%'))
            ->when($receiptId !== null, fn ($lines) => $lines->where('order_id', $receiptId))
            ->whereNotIn('maker_id', $member->memberships()->select('maker_id')->whereNotNull('maker_id'))
            ->where('fulfillment_status', 'fulfilled')->where('fulfilled_at', '<=', now())
            ->whereColumn('quantity', '>', 'refunded_quantity')
            ->whereRaw('unit_price_cents * quantity > discount_cents')
            ->where(fn ($items) => $items->whereDoesntHave('eventPickup')
                ->orWhereHas('eventPickup', fn ($event) => $event->where('status', 'collected')
                    ->where('collected_at', '<=', now())->whereNull('refund_key')))
            ->with(['order', 'maker', 'returns', 'eventPickup'])->lazyById(100)
            ->filter(function (OrderLine $line) use (&$verifiedOrders): bool {
                return $this->purchase->eligibleLine($line)
                    && ($verifiedOrders[$line->order_id] ??= $this->purchase->eligibleRetainedOrder($line->order));
            });
    }

    public function receipt(Identity $member, Order $order): ?array
    {
        if (! str_starts_with($order->group_key, 'pickup:') || (int) $order->identity_id !== $member->id) {
            return null;
        }

        $lines = $this->pickups($member, $order->id)->collect();
        if ($lines->isEmpty()) {
            return null;
        }

        $count = $this->pickups($member)->unique('order_id')->count();
        $next = collect(self::PICKUP_LEVELS)->first(fn ($level) => $count < $level);
        $maker = $lines->pluck('maker')
            ->first(fn ($shop) => $shop?->status === 'approved' && filled($shop->slug));

        return $count ? compact('count', 'next', 'maker') : null;
    }

    public function forMember(Identity $member, bool $public = false): ?array
    {
        $visible = DB::table('marketplace_social_people')->where('identity_id', $member->id)
            ->where('discoverable', true)->where('share_passport', true)->exists();
        if ($public && ! $visible) {
            return null;
        }

        $list = CustomerTopEight::find($member->id);
        $makers = $this->favorites->makers($list);
        $pickups = $this->pickups($member)->unique('order_id')->count();
        $saved = DB::table('marketplace_product_preferences')->where('identity_id', $member->id)
            ->whereIn('kind', ['saved', 'selection', 'referral', 'video_tag'])->count();

        $stamps = collect([
            ['pickup', 'Market regular', $pickups, self::PICKUP_LEVELS, 'verified pickups', 'purchases'],
            ['makers', 'Maker fan', $makers->count(), [1, 4, 8], 'Top 8 makers', 'account.favorites'],
            ['finds', 'Collector', $saved, [1, 5, 12, 24], 'saved finds', 'account.favorites'],
        ])->map(function ($stamp) use ($public) {
            [$icon, $title, $count, $levels, $unit, $route] = $stamp;
            $earned = collect($levels)->last(fn ($level) => $count >= $level) ?? 0;
            $next = collect($levels)->first(fn ($level) => $count < $level);
            if ($public) {
                return $earned ? compact('icon', 'title', 'earned', 'unit') : null;
            }

            return compact('icon', 'title', 'earned', 'unit', 'count', 'next', 'route');
        })->filter()->values();

        if ($public && ! $list?->share_key) {
            $makers = collect();
        }
        if ($public && $stamps->isEmpty()) {
            return null;
        }

        return compact('stamps', 'makers', 'public', 'visible');
    }
}
