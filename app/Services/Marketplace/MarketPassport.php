<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Facades\DB;

class MarketPassport
{
    public function __construct(private CustomerFavorites $favorites) {}

    public function forMember(Identity $member, bool $public = false): ?array
    {
        $visible = DB::table('marketplace_social_people')->where('identity_id', $member->id)
            ->where('discoverable', true)->where('share_passport', true)->exists();
        if ($public && ! $visible) {
            return null;
        }

        $list = CustomerTopEight::find($member->id);
        $makers = $this->favorites->makers($list);
        // A pickup with multiple items still earns one stamp. Imported receipts never qualify.
        $pickups = OrderLine::whereHas('order', fn ($order) => $order->where([
            'identity_id' => $member->id, 'test_mode' => false, 'status' => 'paid', 'review_required' => false,
        ])->where('group_key', 'like', 'pickup:%'))
            ->where('fulfillment_status', 'fulfilled')->whereColumn('quantity', '>', 'refunded_quantity')
            ->whereRaw('unit_price_cents * quantity > discount_cents')->distinct()->count('order_id');
        $saved = DB::table('marketplace_product_preferences')->where('identity_id', $member->id)
            ->whereIn('kind', ['saved', 'selection', 'referral', 'video_tag'])->count();

        $stamps = collect([
            ['pickup', 'Market regular', $pickups, [1, 3, 10, 25], 'verified pickups', 'purchases'],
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
