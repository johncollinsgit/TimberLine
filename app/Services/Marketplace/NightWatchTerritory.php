<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupOffer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One instance per snapshot. No customer, booth or visitor coordinates enter the result. */
final class NightWatchTerritory
{
    private array $towns;

    private array $areas = [];

    private array $eligible = [];

    private array $buyers = [];

    private int $upcoming = 0;

    private array $upcomingMakers = [];

    public function __construct(private readonly NightWatchWindow $window)
    {
        // 2024 US Census Gazetteer place points, restricted to the regional viewport.
        // Ambiguous town/state pairs are excluded. A moved venue pin cannot rewrite history.
        $this->towns = [];
        foreach (json_decode(file_get_contents(resource_path('data/marketplace/night-watch-towns.json')), true, flags: JSON_THROW_ON_ERROR) as $place => $point) {
            [$name, $state] = explode(', ', $place);
            $this->towns[Str::lower($place)] = ['name' => $name, 'state' => $state, 'lat' => $point[0], 'lng' => $point[1]];
        }
    }

    private function key(?string $address): ?string
    {
        if (! preg_match('/(?:^|,)\s*([^,]+),\s*(SC|NC|GA|South Carolina|North Carolina|Georgia)(?:\s+\d{5}(?:-\d{4})?)?(?:,\s*(?:USA|United States))?\s*$/iD', (string) $address, $parts)) {
            return null;
        }
        $state = match (strtolower($parts[2])) {
            'south carolina' => 'sc', 'north carolina' => 'nc', 'georgia' => 'ga', default => strtolower($parts[2]),
        };
        $town = Str::lower(Str::squish($parts[1]));
        $key = Str::replaceStart('downtown ', '', $town).', '.$state;

        return isset($this->towns[$key]) ? $key : null;
    }

    public function markets(): void
    {
        $dates = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', $this->window->to->utc())
            ->where('starts_at', '<=', $this->window->to->addDays(30)->utc())
            ->with('source')->orderBy('starts_at')->get(['id', 'name', 'slug', 'address', 'ends_at', 'starts_at', 'timezone']);
        app(MarketNotices::class)->attach($dates);
        $byMarket = [];
        foreach ($dates as $date) {
            if ($date->hasCancellationNotice) {
                continue;
            }
            $this->upcoming++;
            $byMarket[$date->id] = $this->key($date->address);
            if ($key = $byMarket[$date->id]) {
                if (count($this->areas[$key]['dates'] ?? []) < 4) {
                    $this->areas[$key]['dates'][] = ['name' => $date->name, 'slug' => $date->slug,
                        'date' => $date->starts_at->copy()->timezone($date->timezone)->format('M j')];
                }
                $this->areas[$key]['markets'] = ($this->areas[$key]['markets'] ?? 0) + 1;
            }
        }

        // A listing is not evidence of a shop at a date. Verify the roster, program and deadline.
        $eligibility = app(EventPickupOffers::class);
        $offers = PickupOffer::where('active', true)->whereIntegerInRaw('market_id', array_keys($byMarket))
            ->whereExists(fn ($q) => $q->from('marketplace_market_makers as mm')->where('mm.status', 'approved')
                ->whereColumn('mm.market_id', 'marketplace_pickup_offers.market_id')
                ->whereColumn('mm.maker_id', 'marketplace_pickup_offers.maker_id'))
            ->with('market', 'program.organizer.identity', 'maker', 'listing')->lazyById(150);
        foreach ($offers as $offer) {
            $key = $byMarket[$offer->market_id] ?? 'outside';
            if (! isset($this->eligible[$key][$offer->maker_id]) && $eligibility->eligible($offer)) {
                $this->eligible[$key][$offer->maker_id] = true;
                $this->upcomingMakers[$offer->maker_id] = true;
            }
        }

        $saves = DB::table('marketplace_saved_events as s')->join('marketplace_markets as m', 's.market_id', '=', 'm.id')
            ->where('m.status', 'published')->whereNull('m.superseded_by_market_id')
            ->whereBetween('s.saved_at', $this->window->bounds())->select('m.address', 's.saved_at')->cursor();
        foreach ($saves as $save) {
            $day = $this->window->add(CarbonImmutable::parse($save->saved_at, 'UTC'), ['saves' => 1]);
            if ($day && ($key = $this->key($save->address))) {
                $this->areas[$key]['saves'][$day] = ($this->areas[$key]['saves'][$day] ?? 0) + 1;
            }
        }
    }

    public function credit(?EventPickupLine $pickup, string $buyer, string $day, int $cents): void
    {
        if ($cents <= 0 || $buyer === '' || $pickup?->status !== 'collected' || ! $pickup->collected_at
            || ($pickup->terms['market_id'] ?? null) !== $pickup->market_id
            || ! ($key = $this->key($pickup->terms['address'] ?? null))) {
            return;
        }
        $details = $pickup->private_details ?? [];
        foreach (['alternative_at', 'accepted_at', 'cancelled_at', 'change_at', 'changed_event'] as $field) {
            if (isset($details[$field])) {
                return;
            }
        }
        $this->buyers[$key][$day][$buyer] = true;
        $this->areas[$key]['commission'][$day] = ($this->areas[$key]['commission'][$day] ?? 0) + $cents;
    }

    public function results(int $revenue): array
    {
        $areas = [];
        foreach ($this->areas as $key => $data) {
            $series = [];
            foreach ($this->window->dates() as $date) {
                // Apply the threshold to each replay frame. A hidden day stays hidden in totals.
                $cents = count($this->buyers[$key][$date] ?? []) >= 3 ? $data['commission'][$date] : 0;
                $series[] = ['date' => $date, 'commission_cents' => $cents, 'saves' => $data['saves'][$date] ?? 0];
            }
            $commission = array_sum(array_column($series, 'commission_cents'));
            if (! $commission && empty($data['markets']) && empty($data['saves'])) {
                continue;
            }
            $areas[] = [...$this->towns[$key], 'dates' => $data['dates'] ?? [], 'markets' => $data['markets'] ?? 0, 'makers' => count($this->eligible[$key] ?? []),
                'saves' => array_sum($data['saves'] ?? []), 'commission_cents' => $commission, 'series' => $series];
        }
        usort($areas, fn ($a, $b) => [$b['commission_cents'], $b['saves'], $b['markets'], $a['name'], $a['state']]
            <=> [$a['commission_cents'], $a['saves'], $a['markets'], $b['name'], $b['state']]);

        return ['upcoming' => $this->upcoming, 'upcoming_makers' => count($this->upcomingMakers), 'areas' => $areas, 'unmapped_cents' => $revenue - array_sum(array_column($areas, 'commission_cents'))];
    }
}
