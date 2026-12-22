<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class MakerQuality
{
    public const APPEAL = 'mm_maker_appeal';

    public const REASONS = [
        'orders' => 'Orders or shopper count',
        'ready' => 'Pickup timing',
        'replies' => 'Helpful replies',
    ];

    public function __construct(private VerifiedPurchase $purchases) {}

    /** Private baseline only. Never used to order search results or award a badge. */
    public function snapshot(Maker $maker): array
    {
        $end = CarbonImmutable::now('UTC');
        $window = [$end->subDays(90), $end];
        $team = Membership::where('maker_id', $maker->id)->pluck('identity_id');
        $orders = $timed = $onTime = 0;
        $shipped = $carrierScanned = 0;
        $buyers = [];
        $query = Order::where('status', 'paid')->where('test_mode', false)
            ->whereNotNull('identity_id')->whereNotIn('identity_id', $team)
            ->whereHas('lines', fn ($q) => $q->where('maker_id', $maker->id)->whereBetween('fulfilled_at', $window))
            ->with(['lines' => fn ($q) => $q->where('maker_id', $maker->id)->with(['eventPickup', 'returns'])]);

        foreach ($query->lazyById(100)->chunk(100) as $chunk) {
            $batch = $chunk->collect();
            $identities = Identity::whereIn('id', $batch->pluck('identity_id'))->where('active', true)->get()->keyBy('id');
            $ready = $this->readyTimes($batch->flatMap(fn ($order) => $order->lines->pluck('id')));
            foreach ($batch as $order) {
                $buyer = $identities->get($order->identity_id);
                if (! $buyer || $order->email_hash !== hash('sha256', $buyer->email) || ! $this->purchases->eligibleOrder($order)) {
                    continue;
                }
                $lines = $order->lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
                if ($lines->isEmpty() || ! $lines->every(fn ($line) => $this->purchases->eligibleLine($line->setRelation('maker', $maker)))
                    || $lines->max('fulfilled_at')->lt($window[0])) {
                    continue;
                }
                $orders++;
                $buyers[$buyer->id] = true;
                if ($order->group_key === 'shipping') {
                    $shipped++;
                    $tracking = $order->fulfillment_details['fedex_tracking'] ?? [];
                    if ($lines->every(function ($line) use ($tracking) {
                        $packages = collect($tracking[$line->id] ?? []);

                        return $packages->isNotEmpty() && $packages->every(fn ($package) => ! empty($package['first_carrier_scan_at']));
                    })) {
                        $carrierScanned++;
                    }
                }
                $result = $this->orderTiming($lines, $ready);
                if ($result !== null) {
                    $timed++;
                    $onTime += (int) $result;
                }
            }
        }

        $shoppers = count($buyers);
        $weeks = $this->helpfulWeeks($maker, $window, $team);
        $meets = $orders >= 10 && $shoppers >= 5 && $weeks >= 3 && $timed === $orders && 100 * $onTime >= 95 * $timed;

        return compact('orders', 'shoppers', 'weeks', 'timed', 'onTime', 'meets', 'shipped', 'carrierScanned');
    }

    public function orderTiming(Collection $lines, ?Collection $ready = null): ?bool
    {
        if ($lines->isEmpty()) {
            return null;
        }
        $ready ??= $this->readyTimes($lines->pluck('id'));
        $results = $lines->map(fn ($line) => $this->onTime($line, $ready->get($line->id)));

        return $results->containsStrict(null) ? null : ! $results->containsStrict(false);
    }

    private function readyTimes(Collection $ids): Collection
    {
        $ready = Audit::where('action', 'native.fulfillment.ready')->whereIn('subject_id', $ids)
            ->groupBy('subject_id')->selectRaw('subject_id, MIN(created_at) as ready_at')->pluck('ready_at', 'subject_id');
        $shopify = Operation::where('kind', 'pickup_ready')->where('status', 'completed')->whereIn('subject_id', $ids)
            ->groupBy('subject_id')->selectRaw('subject_id, MIN(updated_at) as ready_at')->pluck('ready_at', 'subject_id');

        return $ready->union($shopify);
    }

    private function onTime(OrderLine $line, ?string $ready): ?bool
    {
        $pickup = $line->eventPickup;
        $start = $pickup?->terms['starts_at'] ?? null;
        if (! $ready || ! is_string($start) || $pickup->status !== 'collected' || isset($pickup->private_details['alternative_terms'])
            || ! CarbonImmutable::canBeCreatedFromFormat($start, DATE_ATOM)) {
            return null;
        }
        $stamp = CarbonImmutable::parse($ready, 'UTC');

        return $stamp->gt($line->fulfilled_at) ? null : $stamp->lte(CarbonImmutable::parse($start));
    }

    private function helpfulWeeks(Maker $maker, array $window, Collection $team): int
    {
        $weeks = [];
        foreach ([CommunityEntry::visible(), VideoComments::visible()] as $query) {
            $replies = $query->where('actor_kind', 'maker')->where('maker_id', $maker->id)
                ->whereNotNull('parent_id')->whereNull('reported_at')->whereBetween('published_at', $window)
                ->whereHas('likes', fn ($likes) => $likes->whereExists(fn ($parents) => $parents
                    ->selectRaw('1')->from('marketplace_community_entries as original')
                    ->whereColumn('original.id', 'marketplace_community_entries.parent_id')
                    ->whereColumn('original.identity_id', 'marketplace_community_likes.identity_id')))
                ->with('parent:id,identity_id,reported_at')->lazyById(100);
            foreach ($replies as $reply) {
                $parent = $reply->parent;
                if (! $parent || $parent->reported_at || $team->contains($parent->identity_id)
                    || $reply->identity_id === $parent->identity_id
                    || VideoComments::blocked($reply->identity_id, $parent->identity_id)) {
                    continue;
                }
                $weeks[$reply->published_at->toImmutable()->utc()->format('o-W')] = true;
            }
        }

        return count($weeks);
    }
}
