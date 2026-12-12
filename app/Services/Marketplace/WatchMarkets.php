<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use Illuminate\Support\Collection;

final class WatchMarkets
{
    private static function pattern(): string
    {
        $host = preg_quote(parse_url(route('marketplace.public.markets'), PHP_URL_HOST), '~');

        return '~^\h*(?:https?://'.$host.')?/markets/([a-z0-9-]{1,160})/?(?:[?#]\S*)?\h*(?:\R|$)~im';
    }

    public static function description(?string $description, Collection $links): string
    {
        $linked = $links->pluck('href');

        return trim(preg_replace_callback(self::pattern(), fn ($m) => $linked->containsStrict(route('marketplace.public.markets.show', $m[1])) ? '' : $m[0], (string) $description));
    }

    /**
     * Only feature explicitly linked events. A maker appearing at a market does
     * not mean that market is in every video they upload.
     */
    public static function forVideos(Collection $videos): Collection
    {
        $pattern = self::pattern();
        $slugs = $videos->mapWithKeys(static function ($video) use ($pattern) {
            preg_match_all($pattern, (string) $video->description, $matches);

            return [$video->id => collect($matches[1])->unique()->take(4)];
        });
        if ($slugs->flatten()->isEmpty()) {
            return $slugs;
        }
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereIn('slug', $slugs->flatten()->unique())->get(['slug', 'name'])->keyBy('slug');

        return $slugs->map(fn ($links) => $links->map(fn ($slug) => $markets->get($slug))
            ->filter()->values()->map(fn ($market) => [
                'label' => $market->name,
                'href' => route('marketplace.public.markets.show', $market->slug),
            ]));
    }
}
