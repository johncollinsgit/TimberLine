<?php

namespace App\Services\Marketplace;

final class MarketplaceSharePreview
{
    /** Select only a public photo already used by the page. Never fetch or proxy it. */
    public static function image(string $origin, array $sources): ?string
    {
        $host = parse_url($origin, PHP_URL_HOST);
        foreach ($sources as $source) {
            if (! is_string($source) || strlen($source) > 2048) {
                continue;
            }
            $url = str_starts_with($source, '/') && ! str_starts_with($source, '//') ? $origin.$source : $source;
            $parts = parse_url($url);
            if (! filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
                || (isset($parts['query']) && ! preg_match('/\A(?:v|width|height)=\d{1,16}(?:&(?:v|width|height)=\d{1,16}){0,2}\z/', $parts['query']))) {
                continue;
            }

            $path = $parts['path'] ?? '';
            $publicPhoto = preg_match('~\A/makers/[a-z0-9-]+/photos/[0-9a-f-]{36}\z~i', $path);
            $raster = preg_match('~\.(?:jpe?g|png|webp|avif)\z~i', $path);
            if ($parts['host'] === $host) {
                if ($publicPhoto || ($raster && preg_match('~\A/(?:images/marketplace/|storage/marketplace/|event-covers/|watch/[0-9]+/poster\.jpg\z)~', $path))) {
                    return $url;
                }
            } elseif ($raster && preg_match('/\.[a-z][a-z0-9-]+\z/i', $parts['host'] ?? '')
                && ! preg_match('/\.(?:internal|local|localhost|test)\z/i', $parts['host'])) {
                return $url;
            }
        }

        return null;
    }
}
