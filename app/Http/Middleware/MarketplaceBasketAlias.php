<?php

namespace App\Http\Middleware;

use App\Models\Marketplace\Store;
use App\Models\TenantSiteDomain;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceBrand;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/** Only unauthenticated discovery links are eligible for alternate-domain forwarding. */
final class MarketplaceBasketAlias
{
    private const HEADERS = [
        'Cache-Control' => 'no-store, private',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (config('marketplace.basket_alias_verified') !== true) {
            return $next($request);
        }

        $profile = MarketplaceBrand::profile();
        $primary = $profile['primary'];
        $alternate = $profile['alternate'];
        if ($request->getHost() !== $alternate) {
            return $next($request);
        }

        // Match the original path exactly. Never forward a query, signed link, platform callback or request body.
        $path = $request->getRequestUri();
        if (! $request->isSecure()
            || ! in_array(strtolower((string) $request->header('host')), [$alternate, $alternate.':443'], true)
            || $request->attributes->get('managed_website_relay')
            || ! in_array($request->getRealMethod(), ['GET', 'HEAD'], true)
            || $request->headers->has('Authorization')
            || ! $this->discoveryPath($path)
            || $request->getContent() !== ''
            || ! config('marketplace.enabled')
            || config('marketplace.host') !== $primary
            || Route::getRoutes()->getByName('marketplace.public.home')?->getDomain() !== $primary
            || ! app(MarketplaceAccess::class)->store()
            || Store::where('host', $alternate)->exists()
            || TenantSiteDomain::where('hostname', $alternate)->exists()) {
            return new Response('', 404, self::HEADERS);
        }

        // An explicit empty fragment prevents the browser inheriting a fragment from the source URL.
        return new Response('', 302, self::HEADERS + ['Location' => 'https://'.$primary.$path.'#']);
    }

    private function discoveryPath(string $path): bool
    {
        if (in_array($path, ['/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/watch/clips', '/sell', '/seller-fees',
            '/join', '/join/shopper', '/join/maker', '/join/organizer', '/invite', '/invite/market'], true)) {
            return true;
        }

        $slug = '[a-z0-9][a-z0-9-]{0,149}';

        return preg_match("~\\A/(?:(?:makers|markets|products|shop/category)/$slug|shop/goods/$slug/$slug|watch/[1-9][0-9]{0,17})\\z~", $path) === 1;
    }
}
