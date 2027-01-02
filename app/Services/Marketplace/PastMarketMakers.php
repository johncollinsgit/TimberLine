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
        $ranges = [];
        $editionName = null;
        if (! $program && $event?->source) {
            foreach ($this->editions($event->source->source_key) as [$date, $edition]) {
                $rows = $this->editionRows($edition, $this->directory->roster()->keyBy('i'));
                $ranges[$edition['from']] = $this->editionLabel($date);
                $editionName = $date->name;
            }
        }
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
                $dates[$day] ??= $ranges[$day] ?? CarbonImmutable::parse($day)->format('M j, Y');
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
            'edition' => count($dates) === 1 ? $editionName : null,
            'selected' => isset($dates[$selected]) ? $selected : null,
        ];
    }

    /** A single published edition can also be featured on an explicitly reviewed return date. */
    private function editions(?string $source = null): array
    {
        $editions = collect(File::json(resource_path('data/marketplace/past-event-listings.json')))
            ->filter(fn ($edition) => $source === null || $edition['event'] === $source
                || in_array($source, $edition['related'] ?? [], true))
            ->keyBy('event');
        if ($editions->isEmpty()) {
            return [];
        }

        $events = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '<', now())->with('source')
            ->whereHas('source', fn ($q) => $q->whereIn('source_key', $editions->keys()))
            ->latest('starts_at')->get();
        $this->notices->attach($events, includePastCancellations: true);
        $available = [];
        foreach ($events as $event) {
            $edition = $editions->get($event->source->source_key);
            if (! $event->hasCancellationNotice && $edition
                && $event->starts_at->tz($event->timezone)->toDateString() === $edition['from']
                && $event->ends_at->tz($event->timezone)->toDateString() === $edition['through']) {
                $available[] = [$event, $edition];
            }
        }

        return $available;
    }

    private function editionLabel(Market $date): string
    {
        $start = $date->starts_at->tz($date->timezone);

        return $start->isSameDay($date->ends_at->tz($date->timezone)) ? $start->format('M j, Y') : $date->dateLabel();
    }

    private function editionRows(array $edition, $directory): array
    {
        $rows = [];
        $days = [$edition['from'] => []];
        foreach ($edition['listings'] as $category => $names) {
            foreach ($names as $name) {
                $ref = self::DIRECTORY_IDS[$name] ?? null;
                if ($ref !== null) {
                    if ($entry = $directory->get($ref)) {
                        $rows['maker-'.$entry['id']] = $this->listing($entry, $days);
                    }
                } else {
                    $rows['listing-'.Str::slug($name)] = [
                        'name' => $name, 'days' => $days, 'sub' => $category === 'Other' ? null : $category,
                    ];
                }
            }
        }
        uasort($rows, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /** Only the fields needed to search and open an on-site listing reach the index. */
    public function archive(): array
    {
        $directory = $this->directory->roster()->keyBy('i');
        $groups = [];
        $add = function (Market $event, string $name, string $when, array $rows) use (&$groups) {
            if (! $rows) {
                return;
            }
            $url = route('marketplace.public.markets.show', $event->slug);
            $makers = [];
            foreach ($rows as $key => $row) {
                $makers[] = [$key, $row['name'], $row['sub'] ?? '', $row['detail'] ?? ''];
            }
            $groups[] = compact('name', 'when', 'url', 'makers') + ['address' => $event->address];
        };
        foreach ($this->editions() as [$event, $edition]) {
            $add($event, $event->name, $this->editionLabel($event), $this->editionRows($edition, $directory));
        }

        // These two existing profiles cover multiple 2026 dates, including winter markets.
        $series = Market::where('status', 'published')->whereNull('superseded_by_market_id')->with('source')
            ->whereHas('source', fn ($q) => $q->whereIn('source_key', ['trfm:winter-2027-january', 'frosty-farmer:2027-01-02']))
            ->orderBy('starts_at')->get();
        $this->notices->attach($series, includePastCancellations: true);
        foreach ($series as $event) {
            $tr = $event->source->venue_slug === TravelersRest::VENUE;
            if (! $event->hasCancellationNotice && ($tr || $this->isFrosty($event))) {
                $history = $this->build($event, $event->source->venue_slug);
                $add($event, $history['place'] ?: $event->name, '2026 season', $history['rows']);
            }
        }

        return $groups;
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
