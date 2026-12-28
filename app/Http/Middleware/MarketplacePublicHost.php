<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\MarketplaceAccess;
use Closure;
use Illuminate\Http\Request;

class MarketplacePublicHost
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(app(MarketplaceAccess::class)->publicHost($request->getHost()), 404);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', $request->routeIs('marketplace.public.live.player') ? 'strict-origin-when-cross-origin' : 'same-origin');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if (config('marketplace_watch.measure') && $request->hasSession()) {
            rescue(fn () => app(\App\Services\Marketplace\SignupAttribution::class)->observe($request, $response));
            try {
                app(\App\Services\Marketplace\NightWatchTraffic::class)->observe($request, $response);
            } catch (\Throwable $error) {
                // A telemetry outage must never interrupt a shopping session.
                report($error);
            }
        }

        if (config('marketplace.return_study_members') && $request->hasSession()) {
            try {
                app(\App\Services\Marketplace\ReturnStudy::class)->observe($request, $response);
            } catch (\Throwable $error) {
                // Measurement cannot hold up a purchase, support request or public page.
                report($error);
            }
        }

        return $response;
    }
}
