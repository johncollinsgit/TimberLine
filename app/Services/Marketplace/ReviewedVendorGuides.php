<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use Carbon\CarbonImmutable;

/** Reviewed external forms belong to an exact, unclaimed calendar date. Never create an organizer or accept an application here. */
final class ReviewedVendorGuides
{
    private ?array $index = null;

    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $calendar = json_decode(file_get_contents(resource_path('data/marketplace/southeast-2027-spring.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->index = [];
        foreach ($calendar['events'] as $event) {
            $key = $event['source_key'];
            $guide = $calendar['vendor_guides'][explode(':', $key, 2)[0]] ?? null;
            if ($guide) {
                $this->index[$key] = [$event, $guide];
            }
        }

        return $this->index;
    }

    /** Keep eligibility, actual forms, closing notices and safety warnings public.
     * Reviewed deadline and price comparisons are part of the private planner. */
    public function listing(?array $action, bool $plus): ?array
    {
        if (! $action || $plus) {
            return $action;
        }
        if (! $action['closed'] && ($action['deadline_local'] || $action['opens_at'])) {
            $action['title'] = $action['opens_at'] ? 'Opening soon' : 'Vendor information';
            if ($action['opens_at']) {
                $action['note'] = 'Check the organizer’s dates for new and returning vendors.';
            }
        }
        $action['cost'] = null;
        unset($action['opens_at'], $action['deadline_local'], $action['categories']);

        return $action;
    }

    public function action(Market $market): ?array
    {
        if (! $market->exists || $market->status !== 'published' || $market->superseded_by_market_id
            || $market->hasCancellationNotice || ! $market->starts_at?->isFuture() || ! $market->source) {
            return null;
        }

        $entry = $this->index()[$market->source->source_key] ?? null;
        if (! $entry) {
            return null;
        }
        [$date, $guide] = $entry;
        $zone = $market->timezone;
        if ($market->source->source_url !== $date['source_url'] || $market->source->verified_on !== $date['verified_on']
            || $market->name !== $date['name'] || $market->address !== $date['address'] || $zone !== $date['timezone']
            || $market->starts_at->copy()->timezone($zone)->format('Y-m-d H:i') !== $date['starts_at']
            || $market->ends_at->copy()->timezone($zone)->format('Y-m-d H:i') !== $date['ends_at']
            || ($market->has_organizer ?? $market->organizers()->where('status', 'approved')->exists())) {
            return null;
        }

        $url = ShopImportWebsite::url(($guide['use_event_page'] ?? false) ? $date['source_url'] : ($guide['url'] ?? ''), true);
        $now = CarbonImmutable::now($zone);
        if (! $url || (isset($guide['review_until']) && $now->toDateString() > $guide['review_until'])) {
            return null;
        }

        $closed = false;
        $title = 'Vendor information';
        $label = $guide['label'] ?? 'Vendor details';
        $cost = $guide['cost'] ?? null;
        if (isset($guide['deadline'])) {
            $timed = str_contains($guide['deadline'], ':');
            $by = CarbonImmutable::parse($guide['deadline'], $zone);
            // Date-only listings must not close at the beginning of the advertised day.
            if ($now->gte($timed ? $by : $by->addDay())) {
                $closed = true;
                $title = 'Applications closed · '.$by->format('M j');
                $label = 'Vendor details';
                $cost = null;
            } else {
                $title = 'Apply by '.$by->format($timed ? 'M j, g:i a T' : 'M j');
            }
        }

        return [
            'title' => $title, 'note' => $guide['note'], 'cost' => $cost, 'external' => true, 'url' => $url, 'label' => $label,
            'categories' => $guide['categories'] ?? [], 'opens_at' => $guide['opens_at'] ?? null,
            'deadline_local' => $guide['deadline'] ?? null, 'closed' => $closed,
        ];
    }
}
