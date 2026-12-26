<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MakerSupporters
{
    public function forMaker(Maker $maker): Collection
    {
        return $this->publicSupporters($maker, null)->pluck('name');
    }

    /** Recognition allows a name. Linking that name requires separate profile discovery consent. */
    public function publicSupporters(Maker $maker, ?Identity $viewer): Collection
    {
        $community = app(MakerCommunity::class);
        $eligible = $community->people()->where('p.recognition', true)->whereNotNull('p.public_name')
            ->when($viewer, fn ($q) => $q->whereNotIn('p.identity_id', $community->blockedPeople($viewer)))
            ->whereNotIn('p.identity_id', Membership::select('identity_id')->where(['maker_id' => $maker->id, 'role' => 'owner', 'active' => true]));
        $since = now('UTC')->subDays(90);
        $posts = CommunityEntry::visible()->whereIn('identity_id', (clone $eligible)->select('p.identity_id'))
            ->where('published_at', '>=', $since)->where(fn ($q) => $q
            ->whereHas('parent', fn ($p) => $p->where('maker_id', $maker->id))
            ->orWhereIn('id', DB::table('marketplace_circle_posts')->where('recommended_maker_id', $maker->id)->select('entry_id')))
            ->selectRaw('identity_id, DATE(published_at) as day')->distinct()->toBase();
        $orders = Order::where('status', 'paid')->where(['test_mode' => false, 'review_required' => false])
            ->whereIn('identity_id', (clone $eligible)->select('p.identity_id'))->where('created_at', '>=', $since)
            ->whereHas('lines', fn ($q) => $q->where('maker_id', $maker->id)->whereColumn('quantity', '>', 'refunded_quantity')->where('unit_price_cents', '>', 0)
                ->whereRaw('unit_price_cents * quantity > discount_cents'))
            ->selectRaw('identity_id, DATE(created_at) as day')->distinct()->toBase();
        $credits = [];
        foreach ($posts->cursor() as $post) {
            $credits[$post->identity_id]['day:'.$post->day] = true;
        }
        foreach ($orders->cursor() as $order) {
            $credits[$order->identity_id]['week:'.Carbon::parse($order->day, 'UTC')->format('o-W')] = true;
        }
        $channelSales = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)
            ->where('group_key', 'shop:'.$maker->id)->whereIn('status', ['paid', 'partially_refunded'])
            ->whereIn('identity_id', (clone $eligible)->select('p.identity_id'))
            ->where('paid_at', '>=', $since)->whereNotNull('provider_order_gid')
            ->select(['identity_id', 'paid_at', 'provider_cart'])->cursor();
        foreach ($channelSales as $sale) {
            $receipt = $sale->provider_cart['receipt'] ?? [];
            if (($receipt['test'] ?? true) === false && isset($receipt['fee_cents']) && ($receipt['merchandise_cents'] ?? 0) > 0 && ($receipt['units'] ?? 0) > 0) {
                $credits[$sale->identity_id]['week:'.$sale->paid_at->utc()->format('o-W')] = true;
            }
        }
        $ids = collect($credits)->map(fn ($periods) => count($periods))->sortKeys()->sortDesc()->take(8)->keys();

        return $eligible->whereIn('p.identity_id', $ids)->get(['p.public_name', 'p.identity_id', 'p.discoverable'])
            ->filter(fn ($person) => filled($person->public_name))
            ->sortBy('public_name', SORT_NATURAL | SORT_FLAG_CASE)->values()
            ->map(fn ($person) => ['name' => $person->public_name, 'person' => $person->discoverable ? $person->identity_id : null]);
    }
}
