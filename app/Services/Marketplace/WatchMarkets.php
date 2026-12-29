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
    public static function references(Collection $videos): Collection
    {
        $pattern = self::pattern();

        return $videos->mapWithKeys(static function ($video) use ($pattern) {
            preg_match_all($pattern, (string) $video->description, $matches);

            $tag = $video->studio_options['market_id'] ?? null;

            return [$video->id => collect($matches[1])->when($tag, fn ($links) => $links->prepend((int) $tag))->uniqueStrict()->take(4)];
        });
    }

    public static function forVideos(Collection $videos): Collection
    {
        $slugs = self::references($videos);
        if ($slugs->flatten()->isEmpty()) {
            return $slugs;
        }
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where(fn ($q) => $q->whereIn('slug', $slugs->flatten()->filter(fn ($v) => is_string($v))->unique())->orWhereIn('id', $slugs->flatten()->filter(fn ($v) => is_int($v))->unique()))->get(['id', 'slug', 'name']);

        app(MarketNotices::class)->attach($markets);

        return $slugs->map(fn ($links) => $links->map(fn ($slug) => $markets->firstWhere(is_int($slug) ? 'id' : 'slug', '===', $slug))
            ->filter()->unique('id')->values()->map(fn ($market) => [
                'label' => $market->hasCancellationNotice ? $market->name.' · Canceled' : $market->name,
                'href' => route('marketplace.public.markets.show', $market->slug),
            ]));
    }
}
