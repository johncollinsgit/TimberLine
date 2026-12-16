<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use Illuminate\Support\Collection;

class MarketApplicationLinks
{
    public function __construct(private MarketApplications $applications) {}

    /** Only expose the public application options for dates on this guide. */
    public function forDates(Collection $dates): Collection
    {
        $upcoming = $dates->filter(fn (Market $date) => $date->exists && $date->status === 'published'
            && ! $date->superseded_by_market_id && $date->starts_at?->isFuture());
        if ($upcoming->isEmpty()) {
            return collect();
        }

        $calls = $this->applications->availableCalls($upcoming->pluck('id'));

        return $upcoming->toBase()->map(function (Market $date) use ($calls) {
            $call = $calls->get($date->id);
            $external = $call?->mode === 'external' ? self::externalUrl($call) : null;
            $state = match ($call?->mode) {
                'hosted' => $call->accepting($date) ? 'open' : 'closed',
                'invite' => 'invite',
                'external' => $external ? 'external' : null,
                default => null,
            };

            return $state ? compact('date', 'call', 'external', 'state') : null;
        })->filter()->values();
    }

    public static function externalUrl(MarketCall $call): ?string
    {
        $url = $call->details['url'] ?? null;

        return is_string($url) ? ShopImportWebsite::url($url, true) : null;
    }
}
