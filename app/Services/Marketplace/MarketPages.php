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
        if ($market->ends_at->isFuture() || ! ($venue = $this->venue($market))) {
            return null;
        }

        $dates = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('starts_at', '>', now())
            ->whereHas('source', fn ($source) => $source->where('venue_slug', $venue))
            ->orderBy('starts_at')->orderBy('id')->get(['id', 'slug', 'starts_at', 'ends_at', 'timezone']);
        app(MarketNotices::class)->attach($dates);

        return $dates->first(fn (Market $date) => ! $date->hasCancellationNotice);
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

                return [
                    'id' => $maker->id, 'i' => $maker->id, 'name' => $maker->name, 'slug' => $maker->slug,
                    'photo' => Str::startsWith((string) $photo, ['/images/', '/makers/', 'https://']) ? $photo : null,
                    'sub' => $single ? EventBooths::label($maker->pivot?->booth) : ($maker->city ?: 'Local maker'),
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
