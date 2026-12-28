<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class MakerDashboard
{
    private const DETAIL_LIMIT = 25;

    public function __construct(private MakerStats $stats, private ShopViews $views) {}

    /** The caller authorizes the selected shop. Include an equal preceding period in local calendar days. */
    public function report(Maker $maker, int $days, CarbonImmutable $asOf): array
    {
        abort_unless($maker->status === 'approved', 403);
        abort_unless($days >= 1 && $days <= 90, 422);
        $asOf = $asOf->setTimezone(config('marketplace.timezone'));
        $from = $asOf->startOfDay()->subDays($days - 1);
        $previous = $from->subDays($days);
        [$tracking, $sources] = $this->views->traffic($maker, $previous, $asOf);
        $metrics = ['sales', 'pickups', 'shipments', 'unconfirmed'];
        $series = [];
        for ($date = $previous; $date <= $asOf; $date = $date->addDay()) {
            $key = $date->toDateString();
            $traffic = $sources[$key] ?? [];
            $series[$key] = [
                'views' => $tracking && $date >= $tracking ? array_sum($traffic) : null,
                'sources' => $traffic,
                ...array_fill_keys($metrics, 0),
                'order_counts' => array_fill_keys($metrics, 0),
                'orders' => array_fill_keys($metrics, []),
            ];
        }

        $products = [];
        foreach ($this->stats->transactions($maker, $previous, $asOf) as $sale) {
            if ($sale['date'] >= $from) {
                foreach ($sale['items'] ?? [] as $line) {
                    $key = $line['id'] ?: $line['title'];
                    $products[$key] ??= ['id' => $line['id'], 'title' => $line['title'], 'units' => 0, 'net' => 0];
                    $products[$key]['units'] += $line['units'];
                    $products[$key]['net'] += $line['net'];
                }
            }
            $date = $sale['date']->toDateString();
            $this->add($series[$date], 'sales', $sale['id'], $sale['line_id'], $sale['label'], $sale['totals']['net_cents']);
            // A hosted receipt has no evidence of the method or time of handoff.
            if (($sale['fulfillment'] ?? null) === 'FULFILLED') {
                $this->add($series[$date], 'unconfirmed', null, null, $sale['label']);
            }
        }
        $this->fulfillment($maker, $previous, $asOf, $series);

        return ['from' => $from, 'as_of' => $asOf, 'previous_from' => $previous, 'tracking_from' => $tracking, 'days' => $series,
            'products' => collect($products)->sortByDesc('units')->take(10)->values()->all()];
    }

    private function add(array &$day, string $metric, ?int $id, ?int $line, string $label, ?int $net = null): void
    {
        $day[$metric] += $net ?? 1;
        if (++$day['order_counts'][$metric] <= self::DETAIL_LIMIT) {
            $day['orders'][$metric][] = [
                'id' => $id, 'line_id' => $line, 'label' => $label, 'hosted' => $id === null, 'net_cents' => $net,
            ];
        }
    }

    private function fulfillment(Maker $maker, CarbonImmutable $from, CarbonImmutable $asOf, array &$series): void
    {
        $window = [$from->utc(), $asOf->utc()];
        // Select candidates by handoff, even for old purchases. Include sibling lines outside the window
        // so an order split over several dates counts only on the last handoff for each method.
        $orders = Order::select('id', 'number', 'group_key', 'created_at')
            ->where('status', 'paid')->where('test_mode', false)->where('review_required', false)
            ->where('created_at', '<=', $window[1])
            ->whereHas('lines', fn ($lines) => $lines->where('maker_id', $maker->id)
                ->where(fn ($q) => $q->whereBetween('fulfilled_at', $window)
                    ->orWhereHas('eventPickup', fn ($event) => $event->whereBetween('collected_at', $window))
                    ->orWhere(fn ($missing) => $missing->whereNull('fulfilled_at')
                        ->whereBetween('marketplace_orders.created_at', $window)
                        ->where(fn ($reported) => $reported->where('fulfillment_status', 'fulfilled')
                            ->orWhereHas('eventPickup', fn ($event) => $event->whereIn('status', ['collected', 'shipped']))))))
            ->with(['lines' => fn ($lines) => $lines->where('maker_id', $maker->id)
                ->select('id', 'order_id', 'fulfillment_status', 'fulfilled_at', 'tracking_number', 'quantity', 'refunded_quantity')
                ->with('eventPickup:order_line_id,status,collected_at')])
            ->lazyByIdDesc(150);

        foreach ($orders as $order) {
            $complete = $pending = [];
            foreach ($order->lines as $line) {
                $event = $line->eventPickup;
                $method = match (true) {
                    $order->group_key === 'shipping', in_array($event?->status, EventPickupLine::PAID_SHIPPING_STATUSES, true) => 'shipments',
                    str_starts_with($order->group_key, 'pickup:') => 'pickups',
                    default => 'unconfirmed',
                };
                if ($line->fulfillment_status !== 'fulfilled' && ! $line->fulfilled_at && ! $event?->collected_at
                    && ! in_array($event?->status, ['collected', 'shipped'], true)) {
                    if (! $line->fullyRefunded()) {
                        $pending[$method] = true;
                    }

                    continue;
                }

                $at = $this->handoff($line, $method);
                if (! $at || $at < $order->created_at) {
                    // Missing time or method is never evidence of a pickup or shipment.
                    $pending[$method] = true;
                    $method = 'unconfirmed';
                    $at = $line->fulfilled_at ?? $event?->collected_at ?? $order->created_at;
                }
                if (! isset($complete[$method]) || $at > $complete[$method][0]) {
                    $complete[$method] = [$at, $line->id];
                }
            }

            foreach ($complete as $method => [$at, $lineId]) {
                if (($method !== 'unconfirmed' && isset($pending[$method])) || ! $at->betweenIncluded($from, $asOf)) {
                    continue;
                }
                $date = $at->toImmutable()->setTimezone($asOf->timezone)->toDateString();
                $this->add($series[$date], $method, $order->id, $lineId, $order->number);
            }
        }
    }

    private function handoff(OrderLine $line, string $method): ?CarbonInterface
    {
        if ($line->fulfillment_status !== 'fulfilled' || ! $line->fulfilled_at) {
            return null;
        }
        $event = $line->eventPickup;
        if ($method === 'shipments') {
            return filled($line->tracking_number) && (! $event || $event->status === 'shipped') ? $line->fulfilled_at : null;
        }
        if ($method !== 'pickups' || filled($line->tracking_number)) {
            return null;
        }

        return $event ? ($event->status === 'collected' ? $event->collected_at : null) : $line->fulfilled_at;
    }
}
