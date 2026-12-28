<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Services\Marketing\CustomerLocationDistance;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

final class MakerPlusPlanner
{
    public const RADII = [25, 50, 100, 200, 500];

    public const STAGES = ['saved' => 'Saved', 'applied' => 'Applied', 'approved' => 'Approved', 'paid' => 'Paid'];

    public function __construct(
        private MakerEventFinder $finder,
        private MakerPlanStamps $stamps,
        private CustomerLocationDistance $distance,
    ) {}

    /** Only the signed-in owner gets this projection. Do not attach it to a public finder row. */
    public function workspace(Maker $maker): array
    {
        $owner = (int) request()->session()->get('marketplace_identity');
        $details = $maker->private_details ?? [];
        $plan = $details['plus_planner'][$owner] ?? [];
        $filters = $plan['filters'] ?? [];
        $center = $this->distance->point($filters['zip'] ?? null);
        $category = $filters['category'] ?? null;
        $interests = $maker->listings()->publiclyVisible()->distinct()->pluck('category')
            ->push($details['bring_category'] ?? null, $details['application_details'][$owner]['category'] ?? null)
            ->filter()->map(fn ($label) => mb_strtolower(trim($label)))->all();

        $rows = $this->finder->upcoming($maker)['events']->map(function ($event) use ($maker, $owner, $plan, $center, $interests) {
            $row = $this->opportunity($maker, $owner, $event, $plan['items'] ?? []);
            if (! $row) {
                return null;
            }
            $row['cover'] = $event['cover'];
            $row['series'] = $event['series'];
            $pin = $event['market']->source;
            $row['miles'] = $this->distance->miles($center, [$pin?->latitude, $pin?->longitude]);
            $row['relevant'] = (bool) array_intersect($interests, array_map('mb_strtolower', $row['categories']));

            return $row;
        })->filter();

        $categories = $rows->pluck('categories')->flatten()->push($category)->filter()->uniqueStrict()->sort(SORT_NATURAL | SORT_FLAG_CASE);
        [$tracking, $matches] = $rows->partition(fn ($row) => $row['stage'] || $row['official']);
        $tracking = $tracking->sortBy(fn ($row) => [$row['urgent'] ?? PHP_INT_MAX, $row['market']->starts_at->timestamp]);
        $matches = $matches->filter(fn ($row) => (! $category || in_array($category, $row['categories'], true))
            && (empty($filters['radius']) || ($row['miles'] !== null && $row['miles'] <= $filters['radius'])))
            ->sortBy(fn ($row) => [$row['urgent'] ?? PHP_INT_MAX, ! $row['relevant'], $row['miles'] ?? INF,
                $row['next'] ?? PHP_INT_MAX, $row['market']->starts_at->timestamp]);
        // Keep the next date of each series in view before repeated dates with the same deadline.
        $seen = [];
        $matches = $matches->map(function ($row) use (&$seen) {
            $row['repeat'] = $row['series'] ? ($seen[$row['series']] ?? 0) : 0;
            if ($row['series']) {
                $seen[$row['series']] = $row['repeat'] + 1;
            }

            return $row;
        })->sortBy(fn ($row) => [$row['urgent'] ?? PHP_INT_MAX, $row['repeat']]);
        $page = min(max(1, request()->integer('opportunities')), max(1, (int) ceil($matches->count() / 6)));
        $matches = new LengthAwarePaginator($matches->forPage($page, 6), $matches->count(), 6, $page, [
            'path' => route('marketplace.public.plus.workspace', $maker->id), 'pageName' => 'opportunities', 'fragment' => 'matches',
        ]);

        return compact('filters', 'categories', 'tracking', 'matches') + [
            'revision' => $this->stamps->stamp('plus-filters', [$maker->id, $owner, $filters]),
        ];
    }

    public function preferences(Maker $maker, int $owner, array $data): void
    {
        $plan = $maker->private_details['plus_planner'][$owner] ?? [];
        $revision = $this->stamps->stamp('plus-filters', [$maker->id, $owner, $plan['filters'] ?? []]);
        $this->check($revision, $data['revision']);
        if (isset($data['zip']) && ! $this->distance->point($data['zip'])) {
            throw ValidationException::withMessages(['zip' => 'Choose a US ZIP code with a mapped area.']);
        }
        $plan['filters'] = array_intersect_key($data, array_flip(['zip', 'radius', 'category']));
        $this->store($maker, $owner, $plan);
    }

    public function track(Maker $maker, int $owner, int $market, array $data): void
    {
        $plan = $maker->private_details['plus_planner'][$owner] ?? [];
        $row = $this->find($maker, $owner, $market);
        $this->check($row['revision'], $data['revision']);
        abort_if($row['official'], 409);
        $stage = $data['stage'];
        if ($stage === 'remove') {
            unset($plan['items'][$market]);
        } else {
            abort_if(! $row['external'] && $stage !== 'saved', 422);
            if (count($plan['items'] ?? []) >= 365 && ! isset($plan['items'][$market])) {
                // Stale or canceled dates can no longer be removed from the page. Do not count them against the owner.
                $visible = $this->workspace($maker)['tracking']->whereNotNull('stage')->pluck('market.id')->all();
                $plan['items'] = array_intersect_key($plan['items'], array_flip($visible));
                if (count($plan['items']) >= 365) {
                    throw ValidationException::withMessages(['stage' => 'Remove a date before adding another to your tracker.']);
                }
            }
            $plan['items'][$market] = ['stamp' => $row['stamp'], 'stage' => $stage];
        }
        $this->store($maker, $owner, $plan);
    }

    private function store(Maker $maker, int $owner, array $plan): void
    {
        $details = $maker->private_details ?? [];
        $details['plus_planner'][$owner] = $plan;
        $maker->update(['private_details' => $details]);
    }

    private function check(string $expected, string $revision): void
    {
        if (! hash_equals($expected, $revision)) {
            throw ValidationException::withMessages(['revision' => 'This market or your tracker changed. Review the latest details and try again.']);
        }
    }

    /** Include repeat dates even when hidden by discovery filters. */
    public function applicationDates(Maker $maker, int $owner): iterable
    {
        $items = $maker->private_details['plus_planner'][$owner]['items'] ?? [];
        foreach ($this->finder->upcoming($maker)['events'] as $event) {
            if ($row = $this->opportunity($maker, $owner, $event, $items)) {
                yield $row;
            }
        }
    }

    public function find(Maker $maker, int $owner, int $market): array
    {
        $event = $this->finder->upcoming($maker, $market)['events']->first();
        abort_unless($event && $event['market']->id === $market, 404);

        return $this->opportunity($maker, $owner, $event, $maker->private_details['plus_planner'][$owner]['items'] ?? []) ?? abort(404);
    }

    private function opportunity(Maker $maker, int $owner, array $event, array $items): ?array
    {
        $market = $event['market'];
        if ($event['cancelled'] || ! $market->starts_at->isFuture() || $market->ends_at->lte($market->starts_at)
            || (! $event['call'] && ! $event['guide'] && ! $event['mine'])) {
            return null;
        }

        $call = $event['call'];
        $guide = $event['guide'];
        $hosted = $call?->mode === 'hosted';
        $outside = $call?->mode === 'external' ? MarketApplicationLinks::externalUrl($call) : null;
        $external = $outside || $guide;
        $closed = $hosted ? ! $call->accepting($market) : ($guide['closed'] ?? false);

        // A vendor account, organizer decision or hosted submission always takes precedence.
        $vendor = $event['vendor'];
        $application = $event['application'];
        $participation = $event['participation']?->status;
        $onRoster = $vendor || in_array($participation, ['applied', 'approved', 'invited'], true);
        $official = match (true) {
            (bool) $vendor => $vendor->rosterStatus().($vendor->fee_cents !== null ? ' · '.$vendor->paymentStatus() : ''),
            $onRoster => ucfirst($participation),
            $application !== 'withdrawn' => MakerApplication::STATES[$application] ?? null,
            default => null,
        };

        $stamp = $this->stamps->stamp('plus-date', [
            $this->stamps->date($market), $call?->mode, $call?->owner_id, $outside, $guide['url'] ?? null,
        ]);
        $item = $items[$market->id] ?? null;
        $stage = ! $official && ($item['stamp'] ?? null) === $stamp ? $item['stage'] : null;
        if (! $official && ((! $hosted && ! $external) || ($closed && ! $stage))) {
            return null;
        }
        $revision = $this->stamps->stamp('plus-item', [$maker->id, $owner, $stamp, $stage, $official, $call?->revision, $guide, $closed]);

        // External calls retain a previous hosted form privately. Never reuse those categories, fees or deadlines.
        $categories = $hosted ? $call->categories() : ($guide['categories'] ?? []);
        $pending = ! $official || ($hosted && ! $onRoster && in_array($application, ['draft', 'revision'], true));
        $cost = null;
        if ($vendor?->fee_cents !== null) {
            $cost = '$'.number_format($vendor->fee_cents / 100, 2);
        } elseif ($pending && ! $closed) {
            $cost = $hosted ? ($call->details['fee'] ?? null) : ($guide['cost'] ?? null);
        }
        $note = $guide['note'] ?? null;
        $url = $outside ?? $guide['url'] ?? route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]);
        $label = $guide['label'] ?? ($outside ? 'Organizer site' : 'Apply');
        if ($onRoster) {
            $url = route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']).'#market-'.$market->id;
            $label = 'View booth';
            $external = false;
        } elseif ($official) {
            $label = 'View application';
            $external = false;
        }

        $dates = [];
        if (! $closed && $pending && (! $stage || $stage === 'saved')) {
            $dates = $this->dates($market, [
                'opens' => $guide['opens_at'] ?? null,
                'closes' => $hosted ? $call->closes_at?->toImmutable()->setTimezone($market->timezone) : ($guide['deadline_local'] ?? null),
            ]);
        }
        $next = collect($dates)->min(fn ($date) => $date['at']->timestamp);
        $urgent = collect($dates)->whereNotNull('urgent')->min(fn ($date) => $date['at']->timestamp);

        return compact('market', 'categories', 'cost', 'note', 'label', 'url', 'external', 'closed', 'stage', 'official',
            'dates', 'next', 'urgent', 'revision', 'stamp');
    }

    private function dates(Market $market, array $limits): array
    {
        $now = CarbonImmutable::now($market->timezone);
        $dates = [];
        foreach (array_filter($limits) as $kind => $limit) {
            $allDay = is_string($limit) && ! str_contains($limit, ':');
            $at = is_string($limit) ? CarbonImmutable::parse($limit, $market->timezone) : $limit;
            if ($at->gte($market->starts_at) || ($allDay ? $at->endOfDay() : $at)->lte($now)) {
                continue;
            }
            $days = (int) $now->startOfDay()->diffInDays($at->startOfDay());
            $urgent = match (true) {
                ! $allDay && $at->lte($now->addHour()) => 'Within the hour',
                ! $allDay && $at->lte($now->addHours(48)) => 'In '.ceil($now->diffInHours($at)).' hours',
                $days === 0 => 'Today',
                $days === 1 => 'Tomorrow',
                $at->lte($now->addDays(7)) => 'In '.$days.' days',
                default => null,
            };
            $dates[$kind] = compact('at', 'allDay', 'urgent');
        }

        return $dates;
    }
}
