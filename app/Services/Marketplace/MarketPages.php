<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class MarketPages
{
    public const VISIT_LABELS = ['parking' => 'Parking', 'access' => 'Accessibility', 'restrooms' => 'Restrooms', 'pets' => 'Pet policy'];

    public function __construct(private MarketBranding $branding) {}

    public function venueBrand(string $slug): array
    {
        $tr = $slug === TravelersRest::VENUE;

        $brand = $this->branding->get('venue:'.$slug, $tr ? '#272c57' : '#14392e', $tr ? '/images/marketplace/tr/logo.jpg' : null);
        $brand['visit'] = array_replace(config('marketplace_venues.'.$slug.'.visit', []), $brand['visit']);

        return $brand;
    }

    public function venue(Market $market): ?string
    {
        $slug = $market->source?->venue_slug;

        return isset(config('marketplace_venues')[$slug]) ? $slug : null;
    }

    public function nextDate(Market $market): ?Market
    {
        if ($market->ends_at->isFuture()) {
            return null;
        }

        $upcoming = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('starts_at', '>', now());
        if ($venue = $this->venue($market)) {
            $upcoming->whereHas('source', fn ($source) => $source->where('venue_slug', $venue));
        } else {
            if (blank($market->name) || blank($market->address)) {
                return null;
            }
            // Match independent dates by event name, address and an approved organizer.
            $organizers = $market->organizers()->where('status', 'approved')
                ->whereHas('identity', fn ($identity) => $identity->where('active', true))
                ->select('identity_id')->getQuery();
            $upcoming->where('name', $market->name)->where('address', $market->address)
                ->whereHas('organizers', fn ($query) => $query->where('status', 'approved')->whereIn('identity_id', $organizers));
        }

        $dates = $upcoming->orderBy('starts_at')->orderBy('id')->get(['id', 'slug', 'starts_at', 'ends_at', 'timezone']);
        app(MarketNotices::class)->attach($dates);

        return $dates->first(fn (Market $date) => ! $date->hasCancellationNotice);
    }

    /** Sibling public dates from the same named calendar, never a venue-only guess. */
    public function otherDates(Market $market): Collection
    {
        $source = $market->source;
        if (! $source?->external() || ! $market->ends_at->isFuture() || blank($market->address)) {
            return collect();
        }
        $host = parse_url((string) $source->source_url, PHP_URL_HOST);
        if (! $host) {
            return collect();
        }
        $dates = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('name', $market->name)->where('address', $market->address)
            ->whereKeyNot($market->id)->where('starts_at', '>', now())
            ->whereHas('source', fn ($q) => $q->where('venue_slug', $source->venue_slug))
            ->with('source')->orderBy('starts_at')->limit(30)->get();
        app(MarketNotices::class)->attach($dates);

        return $dates->filter(fn (Market $date) => ! $date->hasCancellationNotice
            && $date->source?->external() && parse_url((string) $date->source->source_url, PHP_URL_HOST) === $host)
            ->take(4);
    }

    public function dateBrand(Market $market): array
    {
        $venue = $this->venue($market);
        $parent = $venue ? $this->venueBrand($venue) : null;
        $date = $this->branding->get('market:'.$market->id, $parent['color'] ?? '#14392e', $parent['logo'] ?? null);
        $date['fallback_banners'] = $parent['banners'] ?? [];
        $date['fallback_visit'] = $parent['visit'] ?? [];
        $date['inherited'] = $parent['custom'] ?? false;
        if (! $date['about'] && $parent) {
            $date['about'] = $parent['about'];
        }

        return $date;
    }

    /** Only publicly approved market participation is loaded by the caller. */
    public function makers(Collection $dates, bool $single, ?int $focusedMakerId = null): Collection
    {
        return $dates->flatMap(fn ($event) => $event->makers)->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(function ($maker) use ($single, $focusedMakerId) {
                $photo = $maker->avatarUrl();
                $booth = $single ? EventBooths::label($maker->pivot?->booth) : null;

                return [
                    'id' => $maker->id, 'i' => $maker->id, 'name' => $maker->name, 'slug' => $maker->slug,
                    'photo' => Str::startsWith((string) $photo, ['/images/', '/makers/', 'https://']) ? $photo : null,
                    'sub' => $booth ?? ($maker->city ?: 'Local maker'),
                    'booth' => $booth === 'Booth pending' ? null : $booth,
                    'focused' => $focusedMakerId === $maker->id,
                    'detail' => Str::limit((string) $maker->story, 420),
                    'cat' => $maker->city ?? '', 'url' => null, 'approved' => true, 'unclaimed' => false,
                    'dates' => [],
                ];
            })->sortByDesc('focused')->values();
    }

    public function cover(?Market $market, string $address): array
    {
        if ($market) {
            return app(MarketCovers::class)->display($market, 'hero');
        }

        return config('marketplace_venue_photos')[$address]
            ?? ['src' => '/images/marketplace/welcome/market.webp', 'alt' => '', 'scope' => 'artwork'];
    }
}
