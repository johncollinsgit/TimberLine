<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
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

    public function venues(Identity $member): array
    {
        $venues = array_keys(config('marketplace_venues', []));
        $keys = collect($venues)->mapWithKeys(fn ($venue) => [$this->key($member, $venue) => $venue]);

        return Operation::where('kind', self::KIND)->where('subject_id', $member->id)
            ->whereIn('uuid', $keys->keys())->latest('id')->pluck('uuid')->map(fn ($key) => $keys[$key])->all();
    }

    public function following(Identity $member, string $venue): bool
    {
        return in_array($venue, $this->venues($member), true);
    }

    public function set(Identity $member, string $venue, bool $following): void
    {
        abort_unless(isset(config('marketplace_venues')[$venue]), 404);
        DB::transaction(function () use ($member, $venue, $following) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $match = ['kind' => self::KIND, 'subject_id' => $member->id, 'uuid' => $this->key($member, $venue)];
            if ($following) {
                Operation::firstOrCreate($match, ['status' => 'following', 'payload' => ['venue' => $venue]]);
            } else {
                Operation::where($match)->delete();
            }
        }, 3);
    }
}
