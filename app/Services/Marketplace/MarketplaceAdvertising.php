<?php

namespace App\Services\Marketplace;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MarketplaceAdvertising
{
    public const PLACEMENTS = ['maker_feed' => 'Maker Feed spotlight', 'shop' => 'Shop category feature', 'market' => 'Market-day feature', 'mondays' => 'Market Mondays ($25–$75)'];

    public function summary(int $makerId, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $campaigns = DB::table('marketplace_ad_requests')->where('maker_id', $makerId);
        $zone = config('marketplace.timezone', 'America/New_York');
        $totals = DB::table('marketplace_ad_reports')->whereIn('request_id', (clone $campaigns)->select('id'))
            ->whereBetween('report_date', [$from->setTimezone($zone)->toDateString(), $until->setTimezone($zone)->toDateString()])
            ->selectRaw('count(*) as rows_reported');
        $fields = ['impressions', 'clicks', 'spend_cents', 'attributed_sales_cents'];
        foreach ($fields as $field) {
            $totals->selectRaw("case when count($field) = count(*) then sum($field) end as $field");
        }
        $row = $totals->first();
        $summary = ['campaigns' => $campaigns->where('created_at', '<=', $until)->count(), 'reported_days' => (int) $row->rows_reported];
        foreach ($fields as $field) {
            $summary[$field] = $row->$field === null ? null : (int) $row->$field;
        }

        return $summary;
    }
}
