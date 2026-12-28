<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\MakerVideoTag;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;

class MakerStats
{
    private const TOTALS = [
        'orders' => 0, 'units' => 0, 'refunded_units' => 0,
        'gross_cents' => 0, 'discount_cents' => 0, 'refund_cents' => 0, 'net_cents' => 0,
        'video_orders' => 0, 'video_sales_cents' => 0,
    ];

    public function report(Maker $maker, int $days, CarbonImmutable $asOf): array
    {
        $sales = $this->sales($maker, $days, $asOf, compare: true);
        $videos = MakerVideo::where('maker_id', $maker->id);
        $plays = (int) (clone $videos)->sum('views');
        $clicks = (int) MakerVideoTag::whereIn('video_id', $videos->select('id'))->sum('clicks');

        return [...$sales, 'video_plays' => $plays, 'video_clicks' => $clicks];
    }

    /** Use the same refund and hosted-sale accounting without comparisons or lifetime video reads. */
    public function weeklySummary(Maker $maker, CarbonImmutable $asOf): array
    {
        return $this->sales($maker, 7, $asOf, compare: false);
    }

    private function sales(Maker $maker, int $days, CarbonImmutable $asOf, bool $compare): array
    {
        $asOf = $asOf->setTimezone(config('marketplace.timezone'));
        $start = $asOf->startOfDay()->subDays($days - 1);
        $previousStart = $compare ? $start->subDays($days) : $start;
        $bucketDays = $days === 90 ? 7 : 1;
        $trend = [];
        for ($day = $start; $compare && $day <= $asOf; $day = $day->addDays($bucketDays)) {
            $trend[$day->toDateString()] = [
                'from' => $day, 'through' => $day->addDays($bucketDays - 1)->min($asOf),
                'net_cents' => 0,
            ];
        }

        $periods = ['current' => self::TOTALS, 'previous' => self::TOTALS];
        foreach ($this->transactions($maker, $previousStart, $asOf) as $sale) {
            $date = $sale['date'];
            $period = $date < $start ? 'previous' : 'current';
            foreach ($sale['totals'] as $key => $amount) {
                $periods[$period][$key] += $amount;
            }
            if ($compare && $period === 'current') {
                $offset = (int) $start->diffInDays($date);
                $bucket = $start->addDays($offset - $offset % $bucketDays);
                $trend[$bucket->toDateString()]['net_cents'] += $sale['totals']['net_cents'];
            }
        }

        if (! $compare) {
            return ['current' => $periods['current'], 'from' => $start, 'as_of' => $asOf];
        }

        return [...$periods, 'from' => $start, 'as_of' => $asOf, 'previous_from' => $previousStart, 'trend' => $trend];
    }

    /** One transaction per maker and order. Both reports attribute refunds to the sale day. */
    public function transactions(Maker $maker, CarbonImmutable $from, CarbonImmutable $asOf): \Generator
    {
        $lines = OrderLine::query()->join('marketplace_orders as orders', 'orders.id', '=', 'marketplace_order_lines.order_id')
            ->where('marketplace_order_lines.maker_id', $maker->id)->where('orders.status', 'paid')
            ->where('orders.test_mode', false)->where('orders.review_required', false)
            ->whereBetween('orders.created_at', [$from->utc(), $asOf->utc()])
            ->select('marketplace_order_lines.id', 'order_id', 'orders.number', 'listing_id', 'marketplace_order_lines.title', 'quantity', 'refunded_quantity',
                'unit_price_cents', 'marketplace_order_lines.discount_cents', 'video_tag_id', 'orders.created_at as ordered_at')
            ->orderByDesc('order_id')->orderBy('marketplace_order_lines.id')->cursor();
        $transaction = null;
        foreach ($lines as $line) {
            if (($transaction['id'] ?? null) !== $line->order_id) {
                if ($transaction !== null) {
                    yield $transaction;
                }
                $transaction = [
                    'id' => $line->order_id, 'line_id' => $line->id, 'label' => $line->number,
                    'date' => CarbonImmutable::parse($line->ordered_at, 'UTC')->setTimezone($asOf->timezone)->startOfDay(),
                    'totals' => self::TOTALS,
                ];
                $transaction['totals']['orders'] = 1;
            }
            $gross = $line->unit_price_cents * $line->quantity;
            $net = $line->netMerchandiseCents();
            if ($line->quantity > $line->refunded_quantity) {
                $transaction['items'][] = ['id' => $line->listing_id, 'title' => $line->title, 'units' => $line->quantity - $line->refunded_quantity, 'net' => $net];
            }
            $transaction['totals']['units'] += $line->quantity;
            $transaction['totals']['refunded_units'] += $line->refunded_quantity;
            $transaction['totals']['gross_cents'] += $gross;
            $transaction['totals']['discount_cents'] += $line->discount_cents;
            $transaction['totals']['refund_cents'] += $gross - $line->discount_cents - $net;
            $transaction['totals']['net_cents'] += $net;
            if ($line->video_tag_id && $line->quantity > $line->refunded_quantity) {
                $transaction['totals']['video_orders'] = 1;
                $transaction['totals']['video_sales_cents'] += $net;
            }
        }
        if ($transaction !== null) {
            yield $transaction;
        }

        $sales = Operation::where('kind', MarketplaceHostedShopify::FEE)->where('subject_id', $maker->id)
            ->whereIn('status', ['receivable', 'reversed'])->whereBetween('created_at', [$from->utc(), $asOf->utc()])
            ->select('result', 'created_at')->orderByDesc('id')->cursor();
        foreach ($sales as $sale) {
            $receipt = $sale->result;
            if ($receipt['test'] || ! isset($receipt['original_units'])) {
                continue;
            }
            $video = ($receipt['video_tag_id'] ?? null) && $receipt['units'] > 0;
            yield [
                'id' => null, 'line_id' => null, 'label' => 'Shopify '.($receipt['number'] ?? 'order'),
                'date' => $sale->created_at->toImmutable()->setTimezone($asOf->timezone)->startOfDay(),
                'fulfillment' => $receipt['fulfillment'] ?? null,
                'totals' => [
                    'orders' => 1, 'units' => $receipt['original_units'],
                    'refunded_units' => $receipt['original_units'] - $receipt['units'],
                    'gross_cents' => $receipt['gross_merchandise_cents'],
                    'discount_cents' => $receipt['gross_merchandise_cents'] - $receipt['original_merchandise_cents'],
                    'refund_cents' => $receipt['original_merchandise_cents'] - $receipt['merchandise_cents'],
                    'net_cents' => $receipt['merchandise_cents'],
                    'video_orders' => (int) $video, 'video_sales_cents' => $video ? $receipt['merchandise_cents'] : 0,
                ],
            ];
        }
    }
}
