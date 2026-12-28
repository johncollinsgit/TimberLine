<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketDraft;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApplicationTracker
{
    public function __construct(private MakerPlusPlanner $planner) {}

    public function dates(Maker $maker, int $owner): array
    {
        $opportunities = $this->planner->applicationDates($maker, $owner);
        $bookings = Market::where('status', 'published')->where('ends_at', '>', now())
            ->where(fn ($q) => $q->whereHas('makers', fn ($m) => $m->where('marketplace_makers.id', $maker->id)->where('marketplace_market_makers.status', 'approved'))
                ->orWhereIn('id', VendorAccount::where('maker_id', $maker->id)->where('status', 'confirmed')->select('market_id')))
            ->get();
        $dates = [];
        foreach ($opportunities as $row) {
            $market = $row['market'];
            $row['label'] = $market->name.' · '.$market->starts_at->timezone($market->timezone)->format('M j, Y');
            $row['conflict'] = $bookings->first(fn ($date) => $date->id !== $market->id && $date->starts_at < $market->ends_at && $date->ends_at > $market->starts_at)?->name;
            $dates[$market->id] = $row;
        }

        return $dates;
    }

    public function snapshot(array $choices, array $ids): array
    {
        $dates = [];
        foreach ($ids as $id) {
            $row = $choices[$id] ?? null;
            if (! $row || ! $row['external'] || $row['closed'] || $row['official']) {
                throw ValidationException::withMessages(['dates' => 'This date changed. Reopen the market before linking it.']);
            }
            $dates[$id] = ['label' => $row['label'], 'stamp' => $row['stamp'], 'url' => $row['url'],
                'cost' => $row['cost'], 'deadline' => ($row['dates']['closes']['at'] ?? null)?->toDateString()];
        }

        return $dates;
    }

    public function relink(array $choices, array $ids, array $prior): array
    {
        // Only remove dates the maker was actually able to uncheck. Keep past dates and official decisions.
        $locked = array_filter($prior, static fn ($id) => ! isset($choices[$id]) || ! $choices[$id]['external']
            || $choices[$id]['closed'] || $choices[$id]['official'], ARRAY_FILTER_USE_KEY);
        if (count($locked) + count($ids) > 40) {
            throw ValidationException::withMessages(['dates' => 'Keep up to 40 dates on one application.']);
        }

        return $locked + $this->snapshot($choices, $ids);
    }

    /** Called with shop and draft locked. A private report can never transition an organizer record. */
    public function submit(MarketDraft $draft, Maker $maker, bool $undo): void
    {
        $data = $draft->details;
        $owner = $draft->identity_id;
        $private = $maker->private_details ?? [];
        $items = $private['plus_planner'][$owner]['items'] ?? [];
        $choices = ! $undo && $data['dates'] ? $this->dates($maker, $owner) : [];
        foreach ($data['dates'] as $id => $date) {
            if ($undo) {
                if (($items[$id]['draft'] ?? null) === $draft->id) {
                    if (isset($data['before'][$id])) {
                        $items[$id] = $data['before'][$id];
                    } else {
                        unset($items[$id]);
                    }
                }

                continue;
            }
            $current = $choices[$id] ?? null;
            if (! $current || $current['official'] || $current['closed']) {
                continue;
            }
            if (! $current['external'] || $current['stamp'] !== $date['stamp'] || $current['cost'] !== $date['cost']
                || ($current['dates']['closes']['at'] ?? null)?->toDateString() !== $date['deadline']) {
                throw ValidationException::withMessages(['dates' => 'The organizer changed this date. Review the listing and reconnect the date.']);
            }
            if (! in_array($current['stage'], [null, 'saved'], true)) {
                continue;
            }
            if (count($items) >= 365 && ! isset($items[$id])) {
                throw ValidationException::withMessages(['dates' => 'Remove an old date from your tracker to make room.']);
            }
            $data['before'][$id] = $items[$id] ?? null;
            $items[$id] = ['stage' => 'applied', 'stamp' => $date['stamp'], 'draft' => $draft->id];
        }
        if ($data['dates']) {
            $private['plus_planner'][$owner]['items'] = $items;
            $maker->update(['private_details' => $private]);
        }
        if ($undo) {
            unset($data['before']);
        }
        $draft->details = $data;
        $draft->submitted_at = $undo ? null : now();
    }

    public function upcoming(Maker $maker, int $owner): ?array
    {
        if (! config('marketplace.applications') || ! app(MakerPlusAccess::class)->active($maker->id)) {
            return null;
        }
        $today = now(config('marketplace.timezone'))->toDateString();

        return MarketDraft::forOwner($maker->id, $owner)->whereNull('submitted_at')->lazyById(15)->map(function ($draft) use ($maker, $today) {
            $details = $draft->details;
            $due = $details['deadline'] ?? collect($details['dates'])->pluck('deadline')->filter()->min();
            if (! $due || $due < $today) {
                return null;
            }

            return ['due' => $due, 'name' => Str::limit($details['name'], 64),
                'url' => route('marketplace.public.assistant.show', [$maker->id, $draft->id])];
        })->filter()->sortBy('due')->first();
    }
}
