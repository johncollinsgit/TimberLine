<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use Carbon\CarbonImmutable;

/** Calendar days in the marketplace's time zone. Both periods stop at the same local time. */
final class NightWatchWindow
{
    private const CHANNEL_KEYS = [
        'pickup_orders', 'pickup_items', 'pickup_sales_cents',
        'shipping_orders', 'shipping_items', 'shipping_sales_cents',
        'unknown_orders', 'unknown_items', 'unknown_sales_cents',
    ];

    private const KEYS = [
        ...self::CHANNEL_KEYS,
        'items', 'active_makers', 'active_markets',
        'pickup_active_makers', 'pickup_active_markets', 'shipping_active_makers', 'shipping_active_markets',
        'unknown_active_makers', 'unknown_active_markets',
        'members', 'makers', 'approvals', 'first_sales', 'markets', 'applications', 'saves',
        'posts', 'comments', 'circles', 'messages', 'likes', 'orders', 'pickups', 'subscriptions',
        'captured_cents', 'sales_cents', 'tax_cents', 'shipping_cents', 'refunds_cents', 'maker_cents',
        'organizer_cents', 'commission_cents', 'plus_cents', 'plus_tax_cents', 'hosted_cents',
        'revenue_cents', 'held', 'missing_fees',
        'gross_sales_cents', 'cost_cents', 'processing_cost_cents', 'shipping_cost_cents', 'missing_costs',
    ];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly CarbonImmutable $priorFrom;

    public readonly CarbonImmutable $priorTo;

    private array $previous;

    private array $series = [];

    private array $comparison = [];

    private array $active = [];

    private array $sellers = [];

    private array $makerSales = [];

    private array $paidPlus = [];

    private readonly array $testMakers;

    public function __construct(public readonly int $days, CarbonImmutable $asOf)
    {
        $this->testMakers = array_fill_keys(config('marketplace_watch.test_maker_ids', []), true);
        $this->to = $asOf->setTimezone(config('marketplace.timezone', 'America/New_York'));
        $this->from = $this->to->startOfDay()->subDays($days - 1);
        $this->priorFrom = $this->from->subDays($days);
        $this->priorTo = $this->to->subDays($days);
        $this->previous = array_fill_keys(self::KEYS, 0);
        for ($date = $this->from; $date <= $this->to; $date = $date->addDay()) {
            $this->series[$date->toDateString()] = $this->previous;
            $this->comparison[$date->subDays($days)->toDateString()] = $this->previous;
        }
    }

    public function dates(): array
    {
        return array_keys($this->series);
    }

    public function bounds(): array
    {
        return [$this->priorFrom->utc(), $this->to->utc()];
    }

    private function includes(CarbonImmutable $at): bool
    {
        return ($at >= $this->priorFrom && $at <= $this->priorTo) || ($at >= $this->from && $at <= $this->to);
    }

    /** Returns a date only for current-period map activity. */
    public function add(CarbonImmutable $at, array $values): ?string
    {
        if (! $this->includes($at)) {
            return null;
        }

        $date = $at->setTimezone($this->to->timezone)->toDateString();
        foreach ($values as $key => $amount) {
            if ($at < $this->from) {
                $this->previous[$key] += $amount;
                $this->comparison[$date][$key] += $amount;
            } else {
                $this->series[$date][$key] += $amount;
            }
        }

        return $at >= $this->from ? $date : null;
    }

    /** Internal only. One timestamp per verified order per shop, even for multiple variants. */
    public function makerSaleTimes(): array
    {
        return $this->makerSales;
    }

    public function recordPaidPlus(int $makerId, CarbonImmutable $at, ?CarbonImmutable $checkout): void
    {
        if ($this->includes($at) && ! isset($this->testMakers[$makerId])) {
            $this->paidPlus[$makerId][] = ['paid' => $at->timestamp, 'checkout' => $checkout?->timestamp];
        }
    }

    /** Like the sale times, these do not go into the browser payload. */
    public function paidPlusTimes(int $makerId): array
    {
        return $this->paidPlus[$makerId] ?? [];
    }

    /** Each paid order contributes once per channel. A split order's cents still add up to one receipt. */
    public function recordSale(CarbonImmutable $at, iterable $lines, ?string $group): void
    {
        if (! $this->includes($at)) {
            return;
        }
        $date = $at->setTimezone($this->to->timezone)->toDateString();
        $period = $at < $this->from ? 'previous' : 'current';
        $counts = [];
        $seen = [];
        $paidMakers = [];
        foreach ($lines as $line) {
            $units = $line->quantity - $line->refunded_quantity;
            if ($units <= 0 || ($net = $line->netMerchandiseCents()) <= 0) {
                continue;
            }
            if ($line->maker_id && ! isset($this->testMakers[$line->maker_id])) {
                $paidMakers[$line->maker_id] = true;
            }
            $pickup = $line->eventPickup;
            $method = match (true) {
                in_array($pickup?->status, EventPickupLine::PAID_SHIPPING_STATUSES, true) => 'shipping',
                $pickup !== null => 'pickup',
                $group === 'shipping' => 'shipping',
                preg_match('/^pickup:[1-9][0-9]*$/D', (string) $group) === 1 => 'pickup',
                default => 'unknown',
            };
            $counts['items'] = ($counts['items'] ?? 0) + $units;
            $counts[$method.'_orders'] = 1;
            $counts[$method.'_sales_cents'] = ($counts[$method.'_sales_cents'] ?? 0) + $net;
            $counts[$method.'_items'] = ($counts[$method.'_items'] ?? 0) + $units;
            $groups = ['makers' => [$line->maker_id, $line->maker?->name]];
            if ($pickup && ($pickup->terms['market_id'] ?? null) === $pickup->market_id) {
                $name = $pickup->terms['market'] ?? null;
                $groups['markets'] = [$pickup->market_id, is_string($name) ? $name : $pickup->market?->name];
            }
            foreach ($groups as $type => [$id, $name]) {
                if (! $id) {
                    continue;
                }
                foreach (['', $method.'_'] as $prefix) {
                    $key = $prefix.'active_'.$type;
                    $this->active[$period][$key][$id] = true;
                    $this->active[$date][$key][$id] = true;
                    if ($period !== 'current') {
                        continue;
                    }
                    $this->sellers[$type][$id] ??= ['id' => $id, 'name' => $name ?: ($type === 'makers' ? 'Former shop' : 'Former market')]
                        + array_fill_keys(['orders', 'items', 'sales_cents', ...self::CHANNEL_KEYS], 0);
                    if (! isset($seen[$type][$id][$prefix])) {
                        $this->sellers[$type][$id][$prefix.'orders']++;
                        $seen[$type][$id][$prefix] = true;
                    }
                    $this->sellers[$type][$id][$prefix.'items'] += $units;
                    $this->sellers[$type][$id][$prefix.'sales_cents'] += $net;
                }
            }
        }
        foreach (array_keys($paidMakers) as $makerId) {
            $this->makerSales[$makerId][] = $at->timestamp;
        }
        $this->add($at, $counts);
    }

    private function withActive(array $values, string $scope): array
    {
        return array_map('count', $this->active[$scope] ?? []) + $values;
    }

    private function sellers(string $type): array
    {
        $rows = array_values($this->sellers[$type] ?? []);
        usort($rows, fn ($a, $b) => ($b['sales_cents'] <=> $a['sales_cents']) ?: ($a['id'] <=> $b['id']));

        return $rows;
    }

    public function values(): array
    {
        $current = array_fill_keys(self::KEYS, 0);
        $series = [];
        foreach ($this->series as $date => $values) {
            foreach ($values as $key => $value) {
                $current[$key] += $value;
            }
            $series[] = ['date' => $date, ...$this->withActive($values, $date)];
        }

        return [
            'generated_at' => $this->to->toIso8601String(), 'days' => $this->days,
            'from' => $this->from->toDateString(), 'to' => $this->to->toDateString(),
            'comparison' => array_map(fn ($date, $values) => ['date' => $date, ...$this->withActive($values, $date)], array_keys($this->comparison), array_values($this->comparison)),
            'selling_makers' => $this->sellers('makers'), 'selling_markets' => $this->sellers('markets'),
            'current' => $this->withActive($current, 'current'), 'previous' => $this->withActive($this->previous, 'previous'), 'series' => $series,
        ];
    }
}
