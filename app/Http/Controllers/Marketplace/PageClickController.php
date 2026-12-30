<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\NightWatchPages;
use App\Services\Marketplace\NightWatchTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PageClickController
{
    public function __invoke(Request $request, MarketplaceAccess $access, NightWatchTraffic $traffic)
    {
        abort_unless($access->publicHost($request->getHost()), 404);
        abort_unless($request->header('Origin') === $request->getSchemeAndHttpHost() && $request->isJson(), 403);
        $page = $request->query('page');
        $event = $request->json('event');
        $kind = $request->json('kind');
        abort_unless(is_string($page) && $page !== '' && strlen($page) <= 225 && is_string($event)
            && Str::isUuid($event) && in_array($kind, NightWatchPages::CLICKS, true), 422);
        if (config('marketplace_watch.measure') && NightWatchTraffic::browser($request)) {
            rescue(function () use ($event, $kind, $page, $traffic) {
                if (Cache::add('mm:tap:'.$event, 1, 7200)) {
                    $traffic->click($page, $kind);
                }
            });
        }

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
