<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\MakerVideoTag;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;

class MakerStats
{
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

        $totals = [
            'orders' => 0, 'units' => 0, 'refunded_units' => 0,
            'gross_cents' => 0, 'discount_cents' => 0, 'refund_cents' => 0, 'net_cents' => 0,
            'video_orders' => 0, 'video_sales_cents' => 0,
        ];
        $periods = ['current' => $totals, 'previous' => $totals];
        $lines = OrderLine::query()->join('marketplace_orders as orders', 'orders.id', '=', 'marketplace_order_lines.order_id')
            ->where('marketplace_order_lines.maker_id', $maker->id)->where('orders.status', 'paid')
            ->where('orders.test_mode', false)->where('orders.review_required', false)
            ->whereBetween('orders.created_at', [$previousStart->utc(), $asOf->utc()])
            ->select('order_id', 'quantity', 'refunded_quantity', 'unit_price_cents', 'marketplace_order_lines.discount_cents', 'video_tag_id', 'orders.created_at as ordered_at')
            ->orderBy('order_id')->cursor();
        $lastOrder = $lastVideoOrder = null;
        foreach ($lines as $line) {
            $date = CarbonImmutable::parse($line->ordered_at, 'UTC')->setTimezone($asOf->timezone)->startOfDay();
            $period = $date < $start ? 'previous' : 'current';
            $gross = $line->unit_price_cents * $line->quantity;
            $net = $line->netMerchandiseCents();
            $periods[$period]['orders'] += (int) ($lastOrder !== $line->order_id);
            $lastOrder = $line->order_id;
            $periods[$period]['units'] += $line->quantity;
            $periods[$period]['refunded_units'] += $line->refunded_quantity;
            $periods[$period]['gross_cents'] += $gross;
            $periods[$period]['discount_cents'] += $line->discount_cents;
            $periods[$period]['refund_cents'] += $gross - $line->discount_cents - $net;
            $periods[$period]['net_cents'] += $net;
            if ($line->video_tag_id && $line->quantity > $line->refunded_quantity) {
                $periods[$period]['video_orders'] += (int) ($lastVideoOrder !== $line->order_id);
                $periods[$period]['video_sales_cents'] += $net;
                $lastVideoOrder = $line->order_id;
            }
            if ($compare && $period === 'current') {
                $offset = (int) $start->diffInDays($date);
                $bucket = $start->addDays($offset - $offset % $bucketDays);
                $trend[$bucket->toDateString()]['net_cents'] += $net;
            }
        }

        $sales = \App\Models\Marketplace\Operation::where('kind', MarketplaceHostedShopify::FEE)->where('subject_id', $maker->id)
            ->whereIn('status', ['receivable', 'reversed'])->whereBetween('created_at', [$previousStart->utc(), $asOf->utc()])
            ->select('result', 'created_at')->cursor();
        foreach ($sales as $sale) {
            $receipt = $sale->result;
            if ($receipt['test'] || ! isset($receipt['original_units'])) {
                continue;
            }
            $date = $sale->created_at->toImmutable()->setTimezone($asOf->timezone)->startOfDay();
            $period = $date < $start ? 'previous' : 'current';
            $periods[$period]['orders']++;
            $periods[$period]['units'] += $receipt['original_units'];
            $periods[$period]['refunded_units'] += $receipt['original_units'] - $receipt['units'];
            $periods[$period]['gross_cents'] += $receipt['gross_merchandise_cents'];
            $periods[$period]['discount_cents'] += $receipt['gross_merchandise_cents'] - $receipt['original_merchandise_cents'];
            $periods[$period]['refund_cents'] += $receipt['original_merchandise_cents'] - $receipt['merchandise_cents'];
            $periods[$period]['net_cents'] += $receipt['merchandise_cents'];
            if (($receipt['video_tag_id'] ?? null) && $receipt['units'] > 0) {
                $periods[$period]['video_orders']++;
                $periods[$period]['video_sales_cents'] += $receipt['merchandise_cents'];
            }
            if ($compare && $period === 'current') {
                $offset = (int) $start->diffInDays($date);
                $trend[$start->addDays($offset - $offset % $bucketDays)->toDateString()]['net_cents'] += $receipt['merchandise_cents'];
            }
        }

        if (! $compare) {
            return ['current' => $periods['current'], 'from' => $start, 'as_of' => $asOf];
        }

        return [...$periods, 'from' => $start, 'as_of' => $asOf, 'previous_from' => $previousStart, 'trend' => $trend];
    }
}
