<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LocalAd;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceAdvertising
{
    public const LOCAL_DESTINATIONS = ['maker_feed' => 'Public Maker Feed', 'home' => 'Markets & Makers home page', 'shop' => 'Featured maker in Shop'];

    public const PLACEMENTS = ['maker_feed' => 'Maker Feed spotlight', 'home' => 'Home page spotlight', 'shop' => 'Featured maker in Shop', 'market' => 'Market week', 'mondays' => 'Market Mondays', 'region' => 'Monthly regional sponsorship'];

    public static function monthlyProductAvailable(Listing $listing, bool $forDisplay = false): bool
    {
        $maker = $listing->maker;
        if (! $maker) {
            return false;
        }
        if (ShopifyLocationStock::pilotListingId($maker) !== $listing->id) {
            return Listing::whereKey($listing->id)->inStock()->exists();
        }

        $available = fn (): bool => array_sum(app(ShopifyLocationStock::class)->studioLevels($listing) ?? []) > 0;

        // Keep Shopify out of the feed's hot path. Payments and renewals always check fresh stock.
        return $forDisplay ? Cache::remember('marketplace.ad-stock:'.$listing->id.':'.$listing->revision.':'.$listing->price_cents,
            now()->addSeconds(20), $available) : $available();
    }

    public static function prices(?array $policy = null): array
    {
        $policy ??= PilotPolicy::current();

        return ['maker_feed' => $policy['boost_cents'], 'home' => $policy['boost_cents'], 'shop' => $policy['boost_cents'], 'mondays' => $policy['monday_cents'], 'market' => $policy['week_cents'], 'region' => $policy['sponsor_cents']];
    }

    /** Practice only. A reported invoice and an issued credit must be checked separately. */
    public static function rehearse(array $input, array $policy): array
    {
        $placement = $input['placement'];
        $price = self::prices($policy)[$placement];
        $goal = (int) $input['promised'];
        $delivered = (int) $input['delivered'];
        $elapsed = (int) $input['elapsed'];
        $length = (int) $input['duration'];
        $target = intdiv($goal * $elapsed + $length - 1, $length);
        $shortfall = max(0, $goal - $delivered);
        // One final rounding on the total shortfall. Never manufacture an issued credit.
        $credit = $elapsed === $length ? intdiv($price * $shortfall + intdiv($goal, 2), $goal) : null;

        return [
            'placement' => $placement, 'promised' => $goal, 'elapsed' => $elapsed, 'duration' => $length,
            'name' => self::PLACEMENTS[$placement], 'price' => $price, 'delivered' => $delivered,
            'behind' => max(0, $target - $delivered), 'target' => $target, 'credit' => $credit,
            'net' => $credit === null ? null : $price - $credit,
        ];
    }

    /** Call with the campaign locked. The same date corrects a row instead of spending twice. */
    public static function dailyValues(object $campaign, array $input, ?object $prior): array
    {
        $values = [];
        foreach (['impressions', 'clicks', 'spend_cents', 'attributed_sales_cents'] as $key) {
            $values[$key] = isset($input[$key]) ? (int) $input[$key] : $prior?->$key;
        }
        if (isset($input['spend_cents'])) {
            $already = (int) DB::table('marketplace_ad_reports')->where('request_id', $campaign->id)
                ->where('report_date', '!=', $input['report_date'])->sum('spend_cents');
            $limit = LocalAd::whereKey($campaign->id)->exists() ? 0 : $campaign->budget_cents;
            if ($already + $values['spend_cents'] > $limit) {
                throw ValidationException::withMessages(['spend_cents' => 'The revised spend exceeds this campaign’s $'.number_format($limit / 100, 2).' limit. Check the invoice and credits.']);
            }
        }

        return $values;
    }

    public static function balances($ids)
    {
        return DB::table('marketplace_ad_reports')->whereIn('request_id', $ids)->groupBy('request_id')
            ->selectRaw('request_id, count(*) as days, count(spend_cents) as verified_days, sum(spend_cents) as cents')
            ->get()->keyBy('request_id');
    }

    public static function clickThroughRate(?int $clicks, ?int $impressions): ?float
    {
        if ($clicks === null || $impressions === null || $impressions <= 0 || $clicks < 0) {
            return null;
        }

        return round($clicks * 100 / $impressions, 2);
    }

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

        // Both totals must cover the same reported days. Never mix in browser pilot counts.
        $summary['ctr'] = self::clickThroughRate($summary['clicks'], $summary['impressions']);

        return $summary;
    }
}
