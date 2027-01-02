<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Read-only program listings. Never add these rows to a date's participants or shopping catalog. */
final class PastMarketMakers
{
    // Reviewed directory references, not a fuzzy business-name join. No third-party links.
    private const DIRECTORY_IDS = [
        'Modern Forestry' => 64, 'Stoneman’s Bee Farm' => 40,
        'Lukens Land & Cattle' => 52, 'Halo Dips' => 72,
        'Allgood Elderberry Co.' => 94, 'Greens to Glow' => 32,
        'One Happy Greenhouse' => 46, 'Palmetto Lifescapes Photography' => 10,
        'Salome’s Philippine Cuisine' => 19, 'South Carolina Ostrich' => 35,
        'The Seasoning Bar 864' => 5, 'Mama K’s Homemade' => 128,
    ];

    public function __construct(private TravelersRest $directory, private MarketNotices $notices) {}

    public function build(?Market $event, ?string $venue): array
    {
        $today = now($event?->timezone ?: 'America/New_York')->toDateString();
        $tr = $venue === TravelersRest::VENUE;
        $program = $tr ? TravelersRest::VENUE : ($this->isFrosty($event) ? 'frosty-farmer' : null);
        $rows = [];
        if ($program) {
            $directory = $this->directory->roster()->keyBy('i');
            $programs = File::json(resource_path('data/marketplace/past-booth-listings.json'));
            $booths = [];
            foreach ($programs[$program] as $day => $listings) {
                if ($day < $today) {
                    foreach ($listings as $number => $name) {
                        $booths[$name][$day][] = (string) $number;
                    }
                }
            }
            foreach ($booths as $name => $days) {
                $ref = self::DIRECTORY_IDS[$name] ?? null;
                if ($ref !== null) {
                    // A withdrawn directory listing must not be resurrected by a booth list.
                    if ($entry = $directory->get($ref)) {
                        $rows['maker-'.$entry['id']] = $this->listing($entry, $days);
                    }
                } else {
                    $rows['listing-'.Str::slug($name)] = ['name' => $name, 'days' => $days];
                }
            }
            if ($tr) {
                foreach ($directory as $entry) {
                    $key = 'maker-'.$entry['id'];
                    $days = $rows[$key]['days'] ?? [];
                    foreach ($entry['dates'] ?? [] as $day) {
                        if (is_string($day) && preg_match('/^2026-\d{2}-\d{2}$/D', $day) && $day < $today) {
                            $days[$day] ??= [];
                        }
                    }
                    if ($days || ($today > '2026-12-31' && empty($entry['dates']))) {
                        $rows[$key] = $this->listing($entry, $days);
                    }
                }
            }
        }

        // Only explicit series membership relates independent dates. A building or similar name isn't enough.
        if ($event && ($series = CoordinatorAccess::date($event->id)) && $series->subject_id && $series->status === 'active') {
            $ids = Operation::where('kind', CoordinatorAccess::DATE)->where('status', 'active')
                ->where('subject_id', $series->subject_id)->get(['payload'])->pluck('payload.market')->filter();
            $dates = Market::whereIn('id', $ids)->whereKeyNot($event->id)->where('status', 'published')
                ->whereNull('superseded_by_market_id')->where('ends_at', '<', now())
                ->with(['source', 'makers' => fn ($query) => $query->where('marketplace_makers.status', 'approved')
                    ->where('marketplace_market_makers.status', 'approved')])
                ->latest('ends_at')->limit(100)->get();
            $this->notices->attach($dates, includePastCancellations: true);
            foreach ($dates as $date) {
                if ($date->hasCancellationNotice) {
                    continue;
                }
                $day = $date->starts_at->copy()->tz($date->timezone)->toDateString();
                foreach ($date->makers as $maker) {
                    $key = 'maker-'.$maker->id;
                    $rows[$key] ??= ['name' => $maker->name, 'slug' => $maker->slug, 'days' => []];
                    $rows[$key]['days'][$day] ??= [];
                }
            }
        }

        $dates = [];
        foreach ($rows as &$row) {
            krsort($row['days']);
            foreach ($row['days'] as $day => $numbers) {
                $dates[$day] ??= CarbonImmutable::parse($day)->format('M j, Y');
            }
        }
        unset($row);
        krsort($dates);
        // Preserve the curated order within each group, with visual clues first.
        $rows = collect($rows)->sortByDesc(fn ($row) => ! empty($row['photo']))->all();

        $selected = $event?->ends_at->isPast()
            ? $event->starts_at->copy()->tz($event->timezone)->toDateString() : null;

        return [
            'rows' => $rows, 'dates' => $dates, 'place' => $tr ? 'Travelers Rest Farmers Market' : null,
            'selected' => isset($dates[$selected]) ? $selected : null,
        ];
    }

    private function isFrosty(?Market $event): bool
    {
        $source = $event?->source;
        if (! $source || ! in_array(parse_url((string) $source->source_url, PHP_URL_HOST), ['www.frostyfarmer.com', 'frostyfarmer.com'], true)) {
            return false;
        }

        return str_starts_with($source->source_key, 'frosty-farmer:')
            || (str_starts_with($source->source_key, 'asana:') && $event->name === 'Frosty Farmer');
    }

    private function listing(array $entry, array $days): array
    {
        $photo = $entry['photo'] ?? '';

        return [
            'name' => $entry['name'], 'days' => $days,
            'photo' => preg_match('~^/images/marketplace/tr/[a-z0-9-]+\.webp$~D', (string) $photo) ? $photo : null,
            'sub' => $entry['sub'] ?? null, 'detail' => $entry['detail'] ?? null,
            'slug' => $entry['approved'] ? $entry['slug'] : null,
            'claim' => $entry['unclaimed'] ? $entry['id'] : null,
        ];
    }
}
