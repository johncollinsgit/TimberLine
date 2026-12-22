<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MarketplaceReviewSignIn
{
    public function __construct(private MarketplaceAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('marketplace.product_reviews') || $request->expectsJson() || $this->access->identity($request)) {
            return $next($request);
        }

        $view = $request->routeIs('marketplace.public.reviews.manage')
            ? 'myreview-'.$request->route('review')
            : 'review-'.$request->route('orderId').'-'.$request->route('lineId');
        abort_unless(MemberSession::shopperIntent(['return_to' => $view]), 404);

        return MemberSession::orderSignIn($view)->header('Referrer-Policy', 'no-referrer');
    }
}
