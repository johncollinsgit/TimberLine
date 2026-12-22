<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Markets;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/** A private venue preference, independent of event RSVPs and marketing consent. */
final class MarketFollows
{
    private const KIND = 'market_follow';

    private function key(Identity $member, string $venue): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/venue-follow/'.$member->id.'/'.$venue)->toString();
    }

    /** Resolve only known venue keys and standalone, claimed public dates. Never trust a submitted name or URL. */
    private function profiles(array $keys): array
    {
        $configured = config('marketplace_venues', []);
        $profiles = $dates = [];
        foreach ($keys as $key) {
            if (isset($configured[$key])) {
                $profiles[$key] = [
                    'name' => $configured[$key]['name'],
                    'url' => $key === TravelersRest::VENUE ? route('marketplace.public.tr') : route('marketplace.public.markets.venue', $key),
                ];
            } elseif (preg_match('/^market-([1-9][0-9]{0,18})$/D', $key, $matches) && filter_var($matches[1], FILTER_VALIDATE_INT)) {
                $dates[] = (int) $matches[1];
            }
        }
        if ($dates) {
            $markets = Market::whereKey($dates)->where('status', 'published')->whereNull('superseded_by_market_id')
                ->whereDoesntHave('source', fn ($q) => $q->whereIn('venue_slug', array_keys($configured)))
                ->whereHas('organizers', fn ($q) => $q->where('status', 'approved')
                    ->whereHas('identity', fn ($person) => $person->where('active', true)))
                ->get(['id', 'slug', 'name']);
            foreach ($markets as $market) {
                $profiles['market-'.$market->id] = ['name' => $market->name, 'url' => route('marketplace.public.markets.show', $market->slug)];
            }
        }

        return $profiles;
    }

    public function profile(string $venue): ?array
    {
        return $this->profiles([$venue])[$venue] ?? null;
    }

    public function links(Identity $member): array
    {
        $keys = [];
        foreach (Operation::where('kind', self::KIND)->where('subject_id', $member->id)->where('status', 'following')
            ->latest('id')->get(['payload', 'uuid']) as $record) {
            $key = $record->payload['venue'] ?? null;
            if (is_string($key) && $record->uuid === $this->key($member, $key)) {
                $keys[] = $key;
            }
        }
        $profiles = $this->profiles($keys);

        return array_filter(array_replace(array_fill_keys($keys, null), $profiles));
    }

    public function venues(Identity $member): array
    {
        return array_keys($this->links($member));
    }

    private function dateKey(Market $date): string
    {
        return app(MarketPages::class)->venue($date) ?? 'market-'.$date->id;
    }

    public function suggestions(Identity $member, string $place, bool $explicit): Collection
    {
        $part = fn (string $value) => Str::lower(Str::squish($value));
        [$city, $region] = array_pad(array_map($part, explode(',', $place, 2)), 2, '');
        if (mb_strlen($city) < 2) {
            return collect();
        }
        $blocked = app(MakerCommunity::class)->blockedPeople($member);
        $dates = new Markets;
        $notices = app(MarketNotices::class);
        app(PublicDiscovery::class)->matchingMarkets($explicit ? $place : $city)
            ->where(fn (Builder $query) => $query
                ->whereHas('source', fn ($source) => $source->whereIn('venue_slug', array_keys(config('marketplace_venues', []))))
                ->orWhereHas('organizers', fn ($organizer) => $organizer->where('status', 'approved')
                    ->whereNotIn('identity_id', $blocked)
                    ->whereHas('identity', fn ($identity) => $identity->where('active', true))))
            ->with('source')->orderBy('starts_at')->orderBy('id')
            ->chunk(30, function (Markets $batch) use ($dates, $notices, $explicit, $city, $region, $part): bool {
                if (! $explicit) {
                    // A saved town matches an address component, never part of another city or an event title.
                    $batch = $batch->filter(function (Market $date) use ($city, $region, $part): bool {
                        $parts = array_map($part, explode(',', (string) $date->address));
                        $cityIndex = array_search($city, $parts, true);

                        return $cityIndex !== false && ($region === '' ||
                            preg_replace('/\s+[0-9]{5}(?:-[0-9]{4})?$/D', '', $parts[$cityIndex + 1] ?? '') === $region);
                    });
                }
                if ($batch->isEmpty()) {
                    return true;
                }
                $notices->attach($batch);
                foreach ($batch as $date) {
                    $key = $this->dateKey($date);
                    if ($date->hasCancellationNotice || $dates->has($key)) {
                        continue;
                    }
                    $dates->put($key, $date);
                    if ($dates->count() === 2) {
                        return false;
                    }
                }

                return true;
            });
        if ($dates->isEmpty()) {
            return collect();
        }
        $covers = app(MarketCovers::class);
        $covers->attach($dates);
        $following = $this->venues($member);

        return $dates->map(function (Market $date, string $key) use ($following, $covers) {
            return [
                'date' => $date, 'key' => $key, 'name' => config('marketplace_venues')[$key]['name'] ?? $date->name,
                'following' => in_array($key, $following, true), 'cover' => $covers->display($date, 'card'),
            ];
        })->values();
    }

    public function confirmSuggestion(string $venue, int $id): void
    {
        $date = app(PublicDiscovery::class)->matchingMarkets('')->with('source')->find($id);
        abort_unless($date && $this->dateKey($date) === $venue, 410);
        app(MarketNotices::class)->attach($date->newCollection([$date]));
        abort_if($date->hasCancellationNotice, 410);
    }

    /** A venue follow applies to its public dates. An independent event follow applies to one date. */
    public function dates(Identity $member): Builder
    {
        $venues = $dates = [];
        $configured = config('marketplace_venues', []);
        foreach ($this->venues($member) as $key) {
            if (isset($configured[$key])) {
                $venues[] = $key;
            } else {
                $dates[] = (int) substr($key, strlen('market-'));
            }
        }

        return Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where(fn (Builder $query) => $query->whereKey($dates)
                ->orWhereHas('source', fn (Builder $source) => $source->whereIn('venue_slug', $venues)));
    }

    public function following(Identity $member, string $venue): bool
    {
        return Operation::where('kind', self::KIND)->where('subject_id', $member->id)
            ->where('uuid', $this->key($member, $venue))->where('status', 'following')->exists()
            && $this->profile($venue) !== null;
    }

    public function set(Identity $member, string $venue, bool $following): void
    {
        DB::transaction(function () use ($member, $venue, $following) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            abort_unless($this->profile($venue), 404);
            $match = ['kind' => self::KIND, 'subject_id' => $member->id, 'uuid' => $this->key($member, $venue)];
            if ($following) {
                Operation::firstOrCreate($match, ['status' => 'following', 'payload' => ['venue' => $venue]]);
            } else {
                Operation::where($match)->delete();
            }
        }, 3);
    }
}
