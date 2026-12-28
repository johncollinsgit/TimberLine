<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MakerDashboard;
use App\Services\Marketplace\MakerStats;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAdvertising;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class MakerStatsController extends Controller
{
    public function dashboard(Request $request, int $id, MarketplaceAccess $access, MakerDashboard $dashboard)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $access->maker($request, $id);
        $input = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $now = CarbonImmutable::now(config('marketplace.timezone'));
        $from = CarbonImmutable::parse($input['from'], $now->timezone)->startOfDay();
        $to = CarbonImmutable::parse($input['to'], $now->timezone)->startOfDay();
        abort_if($to > $now || $from < $to->subDays(89) || $from->year < 2000, 422);
        $report = $dashboard->report($maker, 1 + (int) $from->diffInDays($to), $to->endOfDay()->min($now));

        return response()->json(['tracking' => $report['tracking_from']?->toDateString(), 'days' => $report['days'], 'products' => $report['products']], 200, ['Cache-Control' => 'private, no-store']);
    }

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
