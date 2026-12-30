<?php

namespace App\Services\Marketplace;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Compare new shops through each period's cutoff, using only the receipts validated by NightWatchRevenue. */
final class NightWatchMakerGrowth
{
    public function __construct(private readonly MarketplaceStripePlatform $platform) {}

    public function measure(NightWatchWindow $window): array
    {
        return [
            'current' => $this->cohort($window, $window->from->utc(), $window->to->utc()),
            'previous' => $this->cohort($window, $window->priorFrom->utc(), $window->priorTo->utc()),
        ];
    }

    private function cohort(NightWatchWindow $window, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // A saved draft or imported listing is useful progress, even before publication.
        // Both lookups use maker_id indexes and produce at most one value per new shop.
        $shops = DB::table('marketplace_makers as m')
            ->whereBetween('m.created_at', [$from, $to])
            ->whereIntegerNotInRaw('m.id', config('marketplace_watch.test_maker_ids', []))
            ->select(['m.id', 'm.created_at'])
            ->selectSub(DB::table('marketplace_listings as l')->selectRaw('min(l.created_at)')
                ->whereColumn('l.maker_id', 'm.id')->whereColumn('l.created_at', '>=', 'm.created_at')
                ->where('l.created_at', '<=', $to), 'product_at');
        if ($this->platform->live() && filled($this->platform->accountId())) {
            // The attempt time is immutable. Resuming or retrying a session cannot add a second shop.
            $shops->selectSub(DB::table(MakerPlusBilling::TABLE.' as s')->selectRaw('min(s.created_at)')
                ->whereColumn('s.maker_id', 'm.id')->whereColumn('s.created_at', '>=', 'm.created_at')
                ->where('s.created_at', '<=', $to)->where('s.livemode', true)
                ->where('s.account_id', $this->platform->accountId())
                ->where('s.platform_fingerprint', $this->platform->fingerprint())
                ->whereRaw("substr(s.session_id, 1, 8) = 'cs_live_'"), 'checkout_at');
        }

        $sales = $window->makerSaleTimes();
        $count = $paid = $checkouts = $converted = 0;
        $products = $firstSales = [];
        foreach ($shops->cursor() as $shop) {
            $count++;
            $start = CarbonImmutable::parse($shop->created_at, 'UTC')->timestamp;
            if ($shop->product_at) {
                $products[] = CarbonImmutable::parse($shop->product_at, 'UTC')->timestamp - $start;
            }
            $eligible = array_filter($sales[$shop->id] ?? [], fn ($at) => $at >= $start && $at <= $to->timestamp);
            if ($eligible) {
                $firstSales[] = min($eligible) - $start;
            }

            $started = isset($shop->checkout_at);
            $checkouts += (int) $started;
            $subscribed = false;
            foreach ($window->paidPlusTimes($shop->id) as $term) {
                if ($term['paid'] < $start || $term['paid'] > $to->timestamp) {
                    continue;
                }
                $subscribed = true;
                if ($started && $term['checkout'] !== null && $term['checkout'] >= $start && $term['checkout'] <= $term['paid']) {
                    $converted++;
                    break;
                }
            }
            $paid += (int) $subscribed;
        }

        return [
            'shops' => $count,
            'first_product' => count($products), 'median_product_seconds' => collect($products)->median(),
            'plus_checkouts' => $checkouts, 'plus_checkout_paid' => $converted, 'plus_paid' => $paid,
            'first_sale' => count($firstSales), 'median_sale_seconds' => collect($firstSales)->median(),
        ];
    }
}
