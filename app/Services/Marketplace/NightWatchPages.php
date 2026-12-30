<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Fixed screens or public catalog paths. Never retain a query, a private path, a form value or a referrer. */
final class NightWatchPages
{
    public const CLICKS = ['link', 'button', 'search', 'join', 'plus', 'bag', 'checkout', 'media'];

    public static function page(Request $request): ?string
    {
        $slug = fn (string $key) => is_string($id = $request->route($key)) && preg_match('/^[a-z0-9][a-z0-9-]{0,95}$/D', $id) ? $id : '';
        $page = Str::after((string) $request->route()?->getName(), 'marketplace.public.');

        return match ($page) {
            'home' => 'Home',
            'shop' => 'Shop',
            'shop.category' => 'Collection / '.$slug('categorySlug'),
            'shop.good' => 'Product / '.$slug('makerSlug').' / '.$slug('productSlug'),
            'product' => 'Product / '.$slug('slug'),
            'markets' => 'Markets',
            'markets.show' => 'Market / '.$slug('slug'),
            'markets.shop' => 'Market shop / '.$slug('slug'),
            'makers' => 'Makers',
            'maker' => 'Maker / '.$slug('slug'),
            'stories', 'community.index' => 'Community',
            'watch' => 'Watch',
            'watch.show' => 'Video',
            'watch.clips' => 'Clips',
            'watch.live' => 'Live',
            'watch.clip-shop' => 'Video shop',
            'plus.entry' => 'Maker Plus',
            'plus.workspace' => 'Plus workspace',
            'maker.dashboard' => 'Maker dashboard',
            'maker.setup' => 'Shop launch',
            'maker.profile.edit' => 'Edit shop',
            'maker.stats' => 'Shop stats',
            'maker.videos', 'maker.videos.new', 'maker.videos.edit' => 'Maker studio',
            'maker.audience' => 'Shop audience',
            'organizer.dashboard' => 'Organizer dashboard',
            'join.path' => match ($request->route('path')) {
                'maker' => 'Maker signup', 'organizer' => 'Organizer signup', default => 'Shopper signup',
            },
            'join' => 'Join',
            'sell' => 'Shop setup',
            'cart' => 'Bag',
            'fees' => 'Selling fees',
            'our-story' => 'Our Story',
            'help' => 'Help',
            default => null,
        };
    }

    public static function endpoint(Request $request): ?string
    {
        if (! $request->isMethod('GET') || ! NightWatchTraffic::eligible($request) || ! ($page = self::page($request))) {
            return null;
        }

        return URL::temporarySignedRoute('marketplace.measure', now()->addHours(2)->startOfHour(), ['page' => $page], false);
    }

    public static function add(array $row, string $page, string $key): array
    {
        // Bound the daily encrypted record as the catalog grows.
        if (! isset($row['pages'][$page]) && count($row['pages'] ?? []) >= 250 && str_contains($page, ' / ')) {
            $page = 'Other catalog pages';
        }
        $row['pages'][$page][$key] = ($row['pages'][$page][$key] ?? 0) + 1;

        return $row;
    }
}
