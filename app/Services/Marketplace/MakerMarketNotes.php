<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MakerMarketNotes
{
    public const OPTIONS = [
        'Setup' => ['easy' => 'Easy load-in', 'carry' => 'Long carry from parking', 'tight' => 'Tight setup window'],
        'Visitors' => ['early' => 'Busy morning', 'late' => 'Busy afternoon', 'steady' => 'Steady crowd', 'quiet' => 'Light foot traffic'],
        'Support' => ['staff' => 'Helpful volunteers', 'clear' => 'Clear instructions', 'confusing' => 'Hard to find my booth'],
    ];

    private const FORESTRY = 'modern-forestry-nmeiji';

    public function __construct(
        private MakerPlanStamps $stamps,
        private MarketNotices $notices,
        private MakerCommunity $community,
    ) {}

    /** A place, similar name, or shared organizer is never enough to carry feedback between editions. */
    private function groups(Collection $events): array
    {
        $dates = $events->mapWithKeys(fn (Market $date) => [CoordinatorAccess::key('date/'.$date->id) => $date->id]);
        $groups = [];
        foreach ($dates->keys()->chunk(400) as $keys) {
            $links = Operation::where('kind', CoordinatorAccess::DATE)->where('status', 'active')
                ->whereIn('uuid', $keys)->whereNotNull('subject_id')->pluck('subject_id', 'uuid');
            foreach ($links as $uuid => $series) {
                $groups[$dates[$uuid]] = 'series:'.$series;
            }
        }

        // Only the reviewed calendar can attach an editorial highlight to a new edition.
        $sources = [];
        foreach (['southeast-2026-12', 'southeast-2027-spring'] as $file) {
            $calendar = json_decode(file_get_contents(resource_path("data/marketplace/$file.json")), true, flags: JSON_THROW_ON_ERROR);
            foreach ($calendar['events'] as $row) {
                $sources[$row['source_key']] = $row;
            }
        }
        foreach ($events as $event) {
            $key = $event->source?->source_key;
            $reference = $sources[$key] ?? null;
            $family = explode(':', $key ?? '', 2)[0];
            if (in_array($family, ['anderson-soiree', 'frosty-farmer'], true)
                && $reference && $event->name === $reference['name'] && $event->address === $reference['address']
                && $event->timezone === $reference['timezone'] && $event->source->source_url === $reference['source_url']
                && $event->starts_at->copy()->timezone($event->timezone)->format('Y-m-d H:i') === $reference['starts_at']
                && $event->ends_at->copy()->timezone($event->timezone)->format('Y-m-d H:i') === $reference['ends_at']) {
                $groups[$event->id] = 'guide:'.$family;
            }
        }

        return $groups;
    }

    public function past(Maker $shop, Identity $owner): Builder
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '<=', now())->whereColumn('starts_at', '<', 'ends_at')
            ->whereHas('makers', fn ($q) => $q->where('marketplace_makers.id', $shop->id)
                ->where('marketplace_market_makers.status', 'approved'))
            ->whereDoesntHave('organizers', fn ($q) => $q->where('identity_id', $owner->id)->where('status', 'approved'))
            ->orderByDesc('starts_at');
    }

    public function edition(Market $date): string
    {
        return $this->stamps->date($date);
    }

    /** Free contributions never load another shop's response. */
    public function contributions(Maker $shop, Identity $owner): Collection
    {
        $past = $this->past($shop, $owner)->get();
        $this->notices->attach($past);
        $mine = DB::table('maker_market_notes')->where('maker_id', $shop->id)->get()->keyBy('market_id');

        return $past->reject->hasCancellationNotice->map(function ($event) use ($mine) {
            $note = $mine->get($event->id);
            $edition = $this->edition($event);

            return [
                'event' => $event, 'edition' => $edition,
                'selected' => $note && $note->edition === $edition ? json_decode($note->choices, true) : [],
            ];
        });
    }

    private function reports(Identity $viewer): Collection
    {
        return DB::table('maker_market_notes as n')
            ->join('marketplace_makers as shop', 'shop.id', '=', 'n.maker_id')
            ->join('marketplace_identities as author', 'author.id', '=', 'n.identity_id')
            ->join('marketplace_market_makers as booth', fn ($join) => $join->on('booth.market_id', '=', 'n.market_id')->on('booth.maker_id', '=', 'n.maker_id'))
            ->where('shop.status', 'approved')->where('author.active', true)->where('booth.status', 'approved')
            ->whereExists(fn ($q) => $q->from('marketplace_memberships as member')
                ->whereColumn('member.maker_id', 'n.maker_id')->whereColumn('member.identity_id', 'n.identity_id')
                ->where('member.active', true)->where('member.role', 'owner'))
            ->whereNotExists(fn ($q) => $q->from('marketplace_market_organizers as host')
                ->whereColumn('host.market_id', 'n.market_id')->whereColumn('host.identity_id', 'n.identity_id')->where('host.status', 'approved'))
            ->whereNotIn('n.maker_id', $this->community->blockedShops($viewer, true))
            ->orderByDesc('n.updated_at')->get(['n.market_id', 'n.edition', 'n.choices', 'shop.name', 'n.maker_id']);
    }

    /** Event cards get a link only. The private content is fetched when the owner opens it. */
    public function links(Identity $viewer, Collection $upcoming, bool $hasAccess): array
    {
        $groups = $this->groups($upcoming->reject->hasCancellationNotice);
        $available = [];
        if ($this->showHighlights($viewer)) {
            $available = ['guide:anderson-soiree', 'guide:frosty-farmer'];
        }
        if ($hasAccess && array_diff($groups, $available)) {
            $available = array_merge($available, $this->contributed($viewer)->pluck('group')->filter()->all());
        }

        return array_intersect($groups, $available);
    }

    public function showHighlights(Identity $viewer): bool
    {
        $shop = Maker::where('slug', self::FORESTRY)->first(['id', 'status']);

        return ! $shop || ($shop->status === 'approved' && ! $this->community->blockedShops($viewer)->where('maker_id', $shop->id)->exists());
    }

    /** Only the predefined choices may travel to an explicitly linked directory date. */
    public function directoryTips(Identity $viewer, Collection $events): array
    {
        $groups = $this->groups($events);
        if (! $groups) {
            return [];
        }
        $reports = $this->contributed($viewer, true)->whereNotNull('group')->groupBy('group');

        return array_map(function ($group) use ($reports) {
            // One vote per shop, using its latest report on the series.
            $shops = $reports->get($group, collect())->unique('reporter');
            $total = $shops->count();

            return $shops->pluck('tips')->flatten()->countBy()->sortDesc()
                ->map(fn ($count, $tip) => [
                    'label' => $tip,
                    'group' => $total >= 3 && $count * 2 > $total ? 'Most reporting vendors' : ($count > 1 ? 'Some vendors' : 'One vendor'),
                ])->values()->all();
        }, $groups);
    }

    public function library(Identity $viewer): Collection
    {
        $entries = $this->contributed($viewer);
        if ($this->showHighlights($viewer)) {
            $highlights = json_decode(file_get_contents(resource_path('data/marketplace/maker-highlights.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach ($highlights as $item) {
                $entries->push([
                    'event' => $item['event'], 'place' => $item['place'], 'month' => $item['month'],
                    'shop' => 'Modern Forestry', 'quote' => $item['quote'], 'tips' => [],
                    'group' => isset($item['series']) ? 'guide:'.$item['series'] : null,
                ]);
            }
        }

        return $entries->sortByDesc('month')->values();
    }

    private function contributed(Identity $viewer, bool $countShops = false): Collection
    {
        $entries = collect();
        $reports = $this->reports($viewer);
        if ($reports->isEmpty()) {
            return $entries;
        }
        $past = Market::whereIntegerInRaw('id', $reports->pluck('market_id')->unique())->where('status', 'published')
            ->whereNull('superseded_by_market_id')->where('ends_at', '<=', now())->get()->keyBy('id');
        if ($past->isNotEmpty()) {
            $this->notices->attach($past);
        }
        $groups = $this->groups($past);
        $labels = array_merge(...array_values(self::OPTIONS));
        foreach ($reports as $report) {
            $date = $past->get($report->market_id);
            if (! $date || $date->hasCancellationNotice || $this->edition($date) !== $report->edition) {
                continue;
            }
            $entries->push([
                'event' => $date->name, 'place' => $date->address,
                'month' => $date->starts_at->copy()->timezone($date->timezone)->format('Y-m'),
                ...($countShops ? ['reporter' => $report->maker_id] : ['shop' => $report->name, 'quote' => null]),
                'tips' => array_values(array_intersect_key($labels, array_flip(json_decode($report->choices, true)))),
                'group' => $groups[$date->id] ?? null,
            ]);
        }

        return $entries;
    }
}
