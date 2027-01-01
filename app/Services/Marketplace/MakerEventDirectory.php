<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class MakerEventDirectory
{
    public const ZONE = 'America/New_York';

    public function __construct(
        private MarketNotices $notices,
        private MakerMarketNotes $notes,
        private CommunityPhotography $photography,
    ) {}

    // The shop-specific beta catalog lives in encrypted storage, outside the public listings.
    private static function edition(Maker $maker)
    {
        return Operation::query()->where('kind', 'maker_directory_catalog')
            ->where('subject_id', $maker->id)->where('status', 'active')
            ->where('uuid', CoordinatorAccess::key('directory-catalog/'.$maker->id));
    }

    public static function inBeta(Maker $maker): bool
    {
        return $maker->status === 'approved' && self::edition($maker)->exists();
    }

    public static function teaser(Maker $maker): ?array
    {
        return $maker->status === 'approved' ? self::edition($maker)->first(['result'])?->result : null;
    }

    /** Stable editorial keys, independent of public market IDs. No calendar or roster writes. */
    private function catalog(Maker $maker): array
    {
        abort_unless($maker->status === 'approved', 404);
        $data = self::edition($maker)->firstOrFail(['payload'])->payload;
        $calendar = $this->read('southeast-2027-spring');
        $events = collect($this->read('southeast-2026-12')['events'])->merge($calendar['events'])
            ->keyBy('source_key')->filter(fn ($date) => $date['starts_at'] >= '2027-01-01')->sortBy('starts_at');
        $shows = [];
        foreach ($events as $key => $date) {
            $family = explode(':', $key, 2)[0];
            $guide = $calendar['vendor_guides'][$family] ?? [];
            $id = $family === 'commerce-vintage' ? $family.'-'.substr($date['starts_at'], 5, 2) : $family;
            $address = array_map('trim', explode(',', $date['address']));
            $town = preg_replace('/^Downtown /', '', $address[count($address) - 2]);
            $shows[$id] ??= ($data['guides'][$id] ?? []) + ($data['guides'][$family] ?? []) + [
                'name' => $date['name'], 'place' => $town.', '.substr(end($address), 0, 2),
                'fee' => $guide['cost'] ?? null, 'tip' => $guide['note'] ?? null,
                'deadline' => $guide['deadline'] ?? null, 'opens' => $guide['opens_at'] ?? null,
                'until' => $guide['review_until'] ?? null,
                'url' => $guide['url'] ?? $date['source_url'], 'checked' => $date['verified_on'],
            ];
            $shows[$id]['dates'][$key] = $date + ['guided' => (bool) $guide];
        }

        foreach ($data['shows'] as $id => $show) {
            $ranges = $show['dates'];
            $show['dates'] = [];
            foreach ($ranges as $range) {
                $days = explode('/', $range);
                $show['dates'][$id.':'.$days[0]] = ['starts_at' => $days[0], 'ends_at' => end($days)];
            }
            foreach ($show['estimates'] ?? [] as $range) {
                $days = explode('/', $range);
                // An organizer date always supersedes a projection for that day.
                $show['dates'][$id.':'.$days[0]] ??= [
                    'starts_at' => $days[0], 'ends_at' => end($days), 'estimate' => $show['dateBasis'],
                ];
            }
            ksort($show['dates']);
            $shows[$id] = $show;
        }

        return [$shows, $events, $data['checked'], $data['travel']];
    }

    private function read(string $file): array
    {
        return json_decode(file_get_contents(resource_path("data/marketplace/$file.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    public function contains(Maker $maker, string $show, string $day): bool
    {
        $dates = $this->catalog($maker)[0][$show]['dates'] ?? [];
        abort_unless($dates, 404);

        return collect($dates)->contains(fn ($date) => substr($date['starts_at'], 0, 10) === $day);
    }

    private function photo(string $id, array $show, array $row, string $key): array
    {
        $photo = config('marketplace_event_photos')[$key] ?? config('marketplace_venue_photos')[$row['address'] ?? ''] ?? null;
        if ($photo) {
            return $photo;
        }
        if ($id === 'art-greene') {
            return ['src' => '/images/marketplace/events/banner-elk-field.webp', 'alt' => 'Shoppers walking between market tents in Banner Elk', 'scope' => 'venue'];
        }
        if (in_array($id, ['trfm', 'tr-saturdays'], true)) {
            return ['src' => '/images/marketplace/tr/pavilion.webp', 'alt' => 'Travelers Rest Farmers Market pavilion', 'scope' => 'venue'];
        }
        $scene = match ($show['place']) {
            'Saluda, NC' => 'saluda', 'Banner Elk, NC' => 'banner-elk',
            'Anderson, SC' => 'anderson', 'Travelers Rest, SC' => 'travelers-rest',
            'Greenville, SC' => 'greenville', default => null,
        };
        if ($scene && ! in_array($id, ['greenville-home-garden', 'swamp-holiday', 'holly-jolly', 'woolly-worm'], true)) {
            return ['src' => '/images/marketplace/films/'.$scene.'.webp', 'alt' => 'A scene inspired by '.$show['place'], 'scope' => 'illustration'];
        }
        $craft = match (true) {
            in_array($id, ['holly-jolly', 'made-south-macon', 'swamp-holiday', 'pendleton-christmas', 'made-south-charleston', 'mill-holiday']) => 'holiday',
            in_array($id, ['flowertown', 'azalea-street-fair', 'dogwood-atlanta', 'cottontail-waynesville']) => 'flowers',
            in_array($id, ['woolly-worm', 'cotton-fall', 'made-south-columbus', 'calico-spring']) => 'handwoven',
            str_contains($id, 'made-south-') => $id === 'made-south-charlotte' ? 'houses' : 'candles',
            $id === 'apple-festival', str_contains($show['name'], 'Farmers') => 'vegetables',
            default => ['houses', 'art-prints', 'ceramics', 'flowers', 'handwoven', 'candles'][crc32($id) % 6],
        };

        return $this->photography->craft($craft) + ['scope' => 'illustration'];
    }

    /** Keep cancellations and organizer changes authoritative for imported calendar dates. */
    private function matches(Market $market, array $row): bool
    {
        return $market->status === 'published' && ! $market->superseded_by_market_id && ! $market->hasCancellationNotice
            && $market->source->source_url === $row['source_url'] && $market->name === $row['name']
            && $market->address === $row['address'] && $market->timezone === $row['timezone']
            && $market->starts_at->copy()->timezone($row['timezone'])->format('Y-m-d H:i') === $row['starts_at']
            && $market->ends_at->copy()->timezone($row['timezone'])->format('Y-m-d H:i') === $row['ends_at'];
    }

    public function entries(Maker $maker, Identity $viewer, array $applications, bool $showNotes = true): Collection
    {
        [$shows, $sources, $checked, $travel] = $this->catalog($maker);
        $now = CarbonImmutable::now(self::ZONE);
        $today = $now->toDateString();
        $markets = Market::whereHas('source', fn ($q) => $q->whereIn('source_key', $sources->keys()))
            ->withExists(['organizers as claimed' => fn ($q) => $q->where('status', 'approved')])->get();
        $this->notices->attach($markets);
        $imported = $markets->keyBy('source.source_key');
        $tips = $showNotes ? $this->notes->directoryTips($viewer, $markets) : [];
        $editorial = $showNotes && $this->notes->showHighlights($viewer);
        $entries = collect();

        foreach ($shows as $id => $show) {
            $dates = [];
            $deadline = $show['deadline'] ?? null;
            $pastDeadline = $deadline && $now->gte(str_contains($deadline, ':')
                ? CarbonImmutable::parse($deadline, self::ZONE) : CarbonImmutable::parse($deadline, self::ZONE)->addDay());
            // Keep the instant above for access. The planner and form display the last usable calendar day.
            if ($deadline && str_ends_with($deadline, ' 00:00')) {
                $show['deadline'] = CarbonImmutable::parse($deadline, self::ZONE)->subDay()->toDateString();
            }
            $hold = ($show['hold'] ?? false) || ($show['opens'] ?? '') > $today || ($show['until'] ?? '9999') < $today;
            $url = ShopImportWebsite::url($show['url'], true);
            if (! $editorial) {
                unset($show['review'], $show['verdict'], $show['voices'], $show['net']);
                if (($show['season'] ?? null) !== 'Organizer testimonials') {
                    unset($show['field'], $show['season']);
                }
            }
            foreach ($show['dates'] as $key => $row) {
                $market = $imported->get($key);
                if ($market && ! $this->matches($market, $row)) {
                    continue;
                }
                $start = substr($row['starts_at'], 0, 10);
                $end = substr($row['ends_at'], 0, 10);
                if ($showNotes && ! $dates) {
                    $trip = $travel[$show['place']] ?? [];
                    // A town center is useful for radius searches, but is never a verified event pin.
                    if (! array_key_exists('point', $show)) {
                        $show['point'] = isset($row['latitude'], $row['longitude'])
                            ? [$row['latitude'], $row['longitude']] : null;
                    }
                    $show['trip'] = $trip;
                    $show['address'] ??= $row['address'] ?? $show['place'];
                    $show['photo'] = $this->photo($id, $show, $row, $key);
                }
                $linked = $market ? ($applications[$market->id] ?? null) : null;
                $allowed = ! isset($row['estimate']) && ! $hold && ! $pastDeadline && $start > $today && $url && config('marketplace.applications');
                // A hosted call, existing decision or closed date cannot be converted into an external application.
                if ($linked && (! $linked['external'] || $linked['closed'] || $linked['official'])) {
                    $allowed = false;
                } elseif ($market && ! $linked && ($market->claimed || $row['guided'] || $market->source->verified_on !== $row['verified_on'])) {
                    $allowed = false;
                }
                $dates[] = [
                    'start' => $start, 'end' => $end,
                    'setup' => $show['setup'][$start] ?? null,
                    'tentative' => isset($row['estimate']) || ($show['tentative'] ?? false),
                    'estimate' => $row['estimate'] ?? null,
                    'tips' => $market ? ($tips[$market->id] ?? []) : [],
                    'apply' => $allowed ? route('marketplace.public.assistant.index', [
                        'id' => $maker->id, 'guide' => $id, 'day' => $start,
                    ]) : null,
                    'market' => $linked ? $market->id : null,
                ];
            }
            if (! $dates || ! $url) {
                continue;
            }
            $show['dates'] = $dates;
            $show['closed'] = (bool) $pastDeadline;
            $show['checked'] ??= $checked;
            if (isset($show['basis'])) {
                $show['checked'] = $checked;
            }
            $entries->put($id, $show);
        }

        return $entries;
    }

    /** Re-resolve the requested show and date. Never prefill from browser-supplied names, prices or destinations. */
    public function application(Maker $maker, Identity $viewer, array $applications, string $id, string $day): array
    {
        $show = $this->entries($maker, $viewer, $applications, false)->get($id);
        $date = collect($show['dates'] ?? [])->firstWhere('start', $day);
        abort_unless($date && $date['apply'], 404);

        return [
            'name' => $show['name'], 'url' => $show['url'], 'day' => $day,
            'deadline' => substr($show['deadline'] ?? '', 0, 10),
            'linked' => $applications[$date['market']] ?? null,
        ];
    }
}
