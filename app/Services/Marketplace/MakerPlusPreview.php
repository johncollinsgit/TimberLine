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

    /** @return list<array{id:int,name:string,city:string,date:string,deadline:?string}> */
    public function nearby(Maker $maker, int $owner, ?array $planner): array
    {
        if (blank($maker->city)) {
            return [];
        }

        // Same regional Census place points as Night Watch. A town without a state must be unambiguous.
        $places = json_decode(file_get_contents(resource_path('data/marketplace/night-watch-towns.json')), true, flags: JSON_THROW_ON_ERROR);
        $town = Str::lower(Str::squish(str_replace(',', ' ', $maker->city)));
        $town = str_replace(['south carolina', 'north carolina', 'georgia'], ['sc', 'nc', 'ga'], $town);
        $town = $town === 'tr' ? 'travelers rest sc' : $town;
        $origins = array_filter($places, static fn ($key) => in_array($town, [
            Str::lower(Str::before($key, ',')), Str::lower(str_replace(',', '', $key)),
        ], true), ARRAY_FILTER_USE_KEY);
        if (count($origins) !== 1) {
            return [];
        }
        $origin = reset($origins);

        // The planner already excludes cancelled dates, superseded dates and unavailable calls.
        // Never query beyond the subscribed owner's current page or ignore their saved filters.
        $rows = $planner === null ? $this->planner->applicationDates($maker, $owner) : $planner['matches'];
        $nearby = [];
        foreach ($rows as $row) {
            if ($row['official'] || $row['stage'] || $row['closed']) {
                continue;
            }
            $market = $row['market'];
            $city = $this->venueCity($market);
            $pin = $market->source;
            $point = $pin?->latitude !== null && $pin->longitude !== null
                ? [$pin->latitude, $pin->longitude] : ($places[$city] ?? null);
            $miles = $this->distance->miles($origin, $point);
            if ($miles === null || $miles > MakerPlusPlanner::RADII[0]) {
                continue;
            }

            // Hosted closing times are public. External guide deadlines are subscriber-only.
            $close = $planner === null && $row['external'] ? null : ($row['dates']['closes'] ?? null);
            $nearby[] = [
                'id' => $market->id, 'name' => $market->name, 'city' => $city,
                'date' => $market->starts_at->copy()->timezone($market->timezone)->format('D, M j'),
                'deadline' => $close ? $close['at']->format($close['allDay'] ? 'M j' : 'M j, g:i a T') : null,
                'rank' => [$close ? $close['at']->timestamp : PHP_INT_MAX, $miles, $market->starts_at->timestamp],
            ];
        }

        $picks = collect($nearby)->sortBy('rank')->unique('name')->take(2)->values();

        return $picks->map(function ($pick, $index) use ($planner) {
            unset($pick['rank']);
            if ($planner === null && $index > 0) {
                $pick['deadline'] = null;
            }

            return $pick;
        })->all();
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
