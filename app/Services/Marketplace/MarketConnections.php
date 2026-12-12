<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use Illuminate\Support\Facades\DB;

class MarketConnections
{
    /** Public destinations from the signed-in customer's own recent purchases. */
    public function choices(Identity $member, ?Order $receipt = null, array $purchases = []): array
    {
        $orders = Order::where('identity_id', $member->id)->where('test_mode', false)->where('status', 'paid')
            ->when($receipt, fn ($q) => $q->whereKey($receipt->id))
            ->with('lines.eventPickup')->latest('id')->limit(12)->get(['id']);
        $lines = $orders->flatMap->lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
        $makers = $lines->pluck('maker_id')->merge(array_column($purchases, 'maker_id'))->unique();
        $markets = $lines->pluck('eventPickup.market_id')->merge(array_column($purchases, 'market_id'))->filter()->unique();

        return [
            'makers' => Maker::whereIn('id', $makers)->where('status', 'approved')->orderBy('name')->get(['id', 'name', 'slug']),
            'markets' => Market::whereIn('id', $markets)->where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('ends_at', '>', now())->orderBy('starts_at')->get(),
            'following' => DB::table('marketplace_maker_follows')->where('identity_id', $member->id)->whereIn('maker_id', $makers)->pluck('maker_id'),
            'saved' => DB::table('marketplace_saved_events')->where('identity_id', $member->id)->whereIn('market_id', $markets)->pluck('market_id'),
        ];
    }
}
