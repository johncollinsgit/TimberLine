<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MakerStats;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAdvertising;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class MakerStatsController extends Controller
{
    public function show(Request $request, int $id, MarketplaceAccess $access, MakerStats $stats, MarketplaceAdvertising $advertising)
    {
        $maker = $access->maker($request, $id);
        $selection = $request->validate(['days' => 'sometimes|integer|in:7,30,90']);
        $days = (int) ($selection['days'] ?? 30);
        $report = $stats->report($maker, $days, CarbonImmutable::instance(now()));
        $ads = $advertising->summary($maker->id, $report['from']->utc(), $report['as_of']->utc());

        return response()->view('marketplace.maker-stats', compact('maker', 'days', 'report', 'ads'))
            ->header('Cache-Control', 'private, no-store');
    }
}
