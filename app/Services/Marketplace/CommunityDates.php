<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class CommunityDates
{
    private const KIND = 'market_friend_rsvp';

    // Separate, revocable permission for this exact date. Organizer consent is never reused.
    private static function key(int $person, int $date): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/friend-rsvp/'.$person.'/'.$date)->toString();
    }

    public static function share(int $person, int $date, bool $on): void
    {
        $key = ['kind' => self::KIND, 'subject_id' => $person, 'uuid' => self::key($person, $date)];
        if (! $on) {
            Operation::where($key)->delete();

            return;
        }

        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now())->findOrFail($date);
        Operation::updateOrCreate($key, ['status' => 'shared', 'payload' => ['market_id' => $date, 'starts' => $market->starts_at->timestamp]]);
    }

    public static function withdrawAll(int $person): void
    {
        Operation::where('kind', self::KIND)->where('subject_id', $person)->delete();
    }

    public static function shares(int $person, Collection $plans): Collection
    {
        if ($plans->isEmpty()) {
            return collect();
        }

        return Operation::where('kind', self::KIND)->where('subject_id', $person)->where('status', 'shared')
            ->whereIn('uuid', $plans->keys()->map(fn ($id) => self::key($person, $id)))
            ->get(['payload'])->mapWithKeys(fn ($row) => [$row->payload['market_id'] => $row->payload['starts']]);
    }

    private function friends(?Identity $viewer, Collection $dates): Collection
    {
        if (! $viewer || $dates->isEmpty() || ! config('marketplace.market_reminders')) {
            return collect();
        }

        $friends = DB::table('marketplace_friendships')->where('actor_kind', 'person')
            ->where('accepted', true)->where('low_blocked', false)->where('high_blocked', false)
            ->where(fn ($q) => $q->where('low_id', $viewer->id)->orWhere('high_id', $viewer->id))
            ->selectRaw('case when low_id = ? then high_id else low_id end', [$viewer->id]);
        $people = app(MakerCommunity::class)->discoverablePeople($viewer)
            ->join('marketplace_market_rsvps as plans', 'p.identity_id', '=', 'plans.identity_id')
            ->whereIn('plans.market_id', $dates->pluck('id'))->whereIn('p.identity_id', $friends)
            ->orderBy('p.public_name')->orderBy('p.identity_id')->limit(200)
            ->get(['p.identity_id', 'p.public_name', 'plans.market_id'])
            ->keyBy(fn ($p) => self::key($p->identity_id, $p->market_id));
        if ($people->isEmpty()) {
            return collect();
        }

        $shares = Operation::where('kind', self::KIND)->where('status', 'shared')->whereIn('uuid', $people->keys())
            ->get(['uuid', 'payload', 'subject_id'])->keyBy('uuid');
        $starts = $dates->keyBy('id');

        return $people->filter(function ($person, $key) use ($shares, $starts) {
            $share = $shares->get($key);

            return $share && (int) $share->subject_id === (int) $person->identity_id
                && $share->payload['starts'] === $starts[$person->market_id]->starts_at->timestamp
                && MarketReminders::shareableName($person->public_name) !== null;
        })->groupBy('market_id');
    }

    public function upcoming(?Identity $viewer): Collection
    {
        $query = app(PublicDiscovery::class)->matchingMarkets('');
        if ($viewer) {
            $query->whereDoesntHave('organizers', fn ($organizers) => $organizers->where('status', 'approved')
                ->whereIn('identity_id', app(MakerCommunity::class)->blockedPeople($viewer)));
        }

        $dates = $query->with('source')->orderBy('starts_at')->orderBy('id')->limit(12)->get();
        app(MarketNotices::class)->attach($dates);
        $dates = $dates->reject(fn (Market $date) => $date->hasCancellationNotice)
            ->unique(fn (Market $date) => $date->source?->venue_slug ?: $date->name.'|'.$date->address)
            ->take(2)->values();
        $covers = app(MarketCovers::class);
        $covers->attach($dates);

        $friends = $this->friends($viewer, $dates);

        return $dates->map(fn (Market $date) => [
            'friends' => $friends->get($date->id, collect())->take(2),
            'market' => $date, 'cover' => $covers->display($date, 'card'),
        ]);
    }
}
