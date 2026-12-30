<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketing\CustomerLocationDistance;
use Illuminate\Support\Str;

/** A small, explicitly public projection for the owner's offer, or anchors into their visible planner. */
final class MakerPlusPreview
{
    public function __construct(private MakerPlusPlanner $planner, private CustomerLocationDistance $distance) {}

    /**
     * Only the paid planner may supply external deadlines. Never return private filters, fees or notes.
     *
     * @return array{town:?string,radius:int,total:int,picks:list<array{id:int,name:string,city:string,slug:string,date:string,deadline:?string,category:?string}>}
     */
    public function nearby(Maker $maker, int $owner, ?array $planner): array
    {
        $preview = ['town' => null, 'radius' => MakerPlusPlanner::RADII[0], 'total' => 0, 'picks' => []];
        if (blank($maker->city)) {
            return $preview;
        }

        // Same regional Census place points as Night Watch. A town without a state must be unambiguous.
        $places = MarketplaceTowns::places();
        $preview['town'] = MarketplaceTowns::match($maker->city, $places);
        if ($preview['town'] === null) {
            return $preview;
        }
        $origin = $places[$preview['town']];
        $through = now('America/New_York')->addMonthsNoOverflow(4)->endOfDay();
        $details = $maker->private_details ?? [];
        $category = Str::lower(trim((string) ($details['application_details'][$owner]['category'] ?? $details['bring_category'] ?? '')));

        // The planner already excludes cancelled dates, superseded dates and unavailable calls.
        // Never query beyond the subscribed owner's current page or ignore their saved filters.
        $rows = $planner === null ? $this->planner->applicationDates($maker, $owner) : $planner['matches'];
        $nearby = [];
        foreach ($rows as $row) {
            if ($row['official'] || $row['stage'] || $row['closed']) {
                continue;
            }
            $market = $row['market'];
            if ($planner === null && ($market->starts_at->gt($through) || ($row['dates']['opens']['at'] ?? null)?->isFuture())) {
                continue;
            }
            $city = $this->venueCity($market);
            $pin = $market->source;
            $point = $pin?->latitude !== null && $pin->longitude !== null
                ? [$pin->latitude, $pin->longitude] : ($places[$city] ?? null);
            $miles = $this->distance->miles($origin, $point);
            if ($miles === null || $miles > $preview['radius']) {
                continue;
            }

            // Only an explicit, hosted category can be a public reason for a match. Never guess from a biography.
            $match = $planner === null && ! $row['external'] && $category !== ''
                ? collect($row['categories'])->first(fn ($option) => Str::lower($option) === $category) : null;
            // Hosted closing times are public. External guide deadlines are subscriber-only.
            $close = $planner === null && $row['external'] ? null : ($row['dates']['closes'] ?? null);
            $nearby[] = [
                'id' => $market->id, 'name' => $market->name, 'city' => $city, 'slug' => $market->slug,
                'date' => $market->starts_at->copy()->timezone($market->timezone)->format('D, M j'),
                'deadline' => $close ? $close['at']->format($close['allDay'] ? 'M j' : 'M j, g:i a T') : null,
                'category' => $match,
                'rank' => [$match === null, $close ? $close['at']->timestamp : PHP_INT_MAX, $miles, $market->starts_at->timestamp],
            ];
        }

        $markets = collect($nearby)->sortBy('rank')->unique(fn ($pick) => Str::lower(Str::squish($pick['name'])));
        $preview['total'] = $markets->count();
        $preview['picks'] = $markets->take(2)->values()->map(function ($pick, $index) use ($planner) {
            unset($pick['rank']);
            if ($planner === null && $index > 0) {
                $pick['deadline'] = null;
            }

            return $pick;
        })->all();

        return $preview;
    }

    private function venueCity(Market $market): string
    {
        if (! preg_match('/(?:^|,)\s*([^,]+),\s*(SC|NC|GA|South Carolina|North Carolina|Georgia)(?:\s+\d{5}(?:-\d{4})?)?(?:,\s*(?:USA|United States))?\s*$/iD', $market->address, $parts)) {
            return '';
        }
        $state = match (strtolower($parts[2])) {
            'south carolina' => 'SC', 'north carolina' => 'NC', 'georgia' => 'GA', default => strtoupper($parts[2]),
        };

        return Str::replaceStart('Downtown ', '', Str::title(Str::squish($parts[1]))).', '.$state;
    }
}
