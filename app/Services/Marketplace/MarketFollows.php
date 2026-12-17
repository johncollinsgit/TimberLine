<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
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
