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
use Illuminate\Support\LazyCollection;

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
        $window = $this->window();
        $team = Membership::where('maker_id', $maker->id)->pluck('identity_id');
        $orders = $timed = $onTime = 0;
        $shipped = $carrierScanned = 0;
        $buyers = [];
        foreach ($this->qualifyingOrders($maker, $window, $team)->chunk(100) as $batch) {
            $ready = $this->readyTimes($batch->flatMap(fn ($row) => $row['lines']->pluck('id'))->collect());
            foreach ($batch as $row) {
                $orders++;
                ['order' => $order, 'lines' => $lines] = $row;
                $buyers[$row['order']->identity_id] = true;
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

    public function timingRecords(Maker $maker, ?string $number = null, ?int $orderId = null): Collection
    {
        $team = Membership::where('maker_id', $maker->id)->pluck('identity_id');
        $rows = $this->qualifyingOrders($maker, $this->window(), $team, $number, $orderId)->take(8)->collect();
        $ready = $this->readyTimes($rows->flatMap(fn ($row) => $row['lines']->pluck('id')));

        return $rows->map(function (array $row) use ($ready): array {
            $order = $row['order'];
            $timing = $this->orderTiming($row['lines'], $ready);

            return [
                'id' => $order->id,
                'number' => $order->number,
                'fulfilled' => $row['lines']->max('fulfilled_at')->toIso8601String(),
                'result' => match ($timing) {
                    true => 'On time',
                    false => 'Late',
                    null => 'Timing unavailable',
                },
                'lines' => $row['lines']->map(function (OrderLine $line) use ($order, $ready): array {
                    $evidence = $this->lineTiming($line, $ready->get($line->id));
                    if ($evidence['state'] === 'outside_market') {
                        $evidence['state'] = match (true) {
                            $line->eventPickup?->status === 'shipped', $order->group_key === 'shipping' => 'shipping',
                            str_starts_with($order->group_key, 'pickup:') => 'store_pickup',
                            default => 'outside_market',
                        };
                    }
                    $zone = $line->eventPickup?->terms['timezone'] ?? null;
                    if (is_string($zone) && in_array($zone, timezone_identifiers_list(), true)) {
                        $evidence['timezone'] = $zone;
                    }

                    return ['title' => $line->title, ...$evidence];
                })->values()->all(),
            ];
        })->values();
    }

    private function window(): array
    {
        $end = CarbonImmutable::now('UTC');

        return [$end->subDays(90), $end];
    }

    private function qualifyingOrders(Maker $maker, array $window, Collection $team, ?string $number = null, ?int $orderId = null): LazyCollection
    {
        $query = Order::where('status', 'paid')->where('test_mode', false)
            ->whereNotNull('identity_id')->whereNotIn('identity_id', $team)
            ->when($number !== null, fn ($q) => $q->where('number', $number))
            ->when($orderId !== null, fn ($q) => $q->whereKey($orderId))
            ->whereHas('lines', fn ($q) => $q->where('maker_id', $maker->id)->whereBetween('fulfilled_at', $window))
            ->with(['lines' => fn ($q) => $q->where('maker_id', $maker->id)->with(['eventPickup', 'returns'])]);

        return $query->lazyByIdDesc(100)->chunk(100)->flatMap(function ($chunk) use ($maker, $window) {
            $batch = $chunk->collect();
            $identities = Identity::whereIn('id', $batch->pluck('identity_id'))->where('active', true)->get()->keyBy('id');

            return $batch->map(function (Order $order) use ($identities, $maker, $window) {
                $buyer = $identities->get($order->identity_id);
                if (! $buyer || $order->email_hash !== hash('sha256', $buyer->email) || ! $this->purchases->eligibleOrder($order)) {
                    return null;
                }
                $lines = $order->lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
                if ($lines->isEmpty() || ! $lines->every(fn ($line) => $this->purchases->eligibleLine($line->setRelation('maker', $maker)))
                    || $lines->max('fulfilled_at')->lt($window[0])) {
                    return null;
                }

                return compact('order', 'lines');
            })->filter()->values();
        })->values();
    }

    public function orderTiming(Collection $lines, ?Collection $ready = null): ?bool
    {
        if ($lines->isEmpty()) {
            return null;
        }
        $ready ??= $this->readyTimes($lines->pluck('id'));
        $results = $lines->map(fn ($line) => match ($this->lineTiming($line, $ready->get($line->id))['state']) {
            'on_time' => true,
            'late' => false,
            default => null,
        });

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

    private function lineTiming(OrderLine $line, ?string $ready): array
    {
        $pickup = $line->eventPickup;
        if ($pickup?->status !== 'collected') {
            return ['state' => 'outside_market'];
        }
        if (isset($pickup->private_details['alternative_terms'])) {
            return ['state' => 'changed_pickup'];
        }
        $start = $pickup->terms['starts_at'] ?? null;
        if (! is_string($start) || ! CarbonImmutable::canBeCreatedFromFormat($start, DATE_ATOM)) {
            return ['state' => 'missing_opening'];
        }
        if (! $ready) {
            return ['state' => 'missing_ready', 'opening' => $start];
        }

        $stamp = CarbonImmutable::parse($ready, 'UTC');
        $state = $stamp->gt($line->fulfilled_at) ? 'ready_after_fulfillment' : ($stamp->lte(CarbonImmutable::parse($start)) ? 'on_time' : 'late');

        return ['state' => $state, 'opening' => $start, 'ready' => $stamp->toIso8601String()];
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
