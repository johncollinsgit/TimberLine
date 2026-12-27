<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** The private board and messages require confirmed vendor access, not just a place on the public map. */
final class MarketAudience
{
    public static function confirmed(): Builder
    {
        return VendorAccount::where('status', 'confirmed')->whereNotNull('maker_id')
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'));
    }

    public static function owners(Identity $identity): Builder
    {
        return $identity->memberships()->where('role', 'owner')->where('active', true)->select('maker_id')->getQuery();
    }

    public static function readKey(int $marketId, string $channel, int $identityId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:read:'.$marketId.':'.$channel.':'.$identityId)->toString();
    }

    /** One destination per date, starting in the most recent unread channel for this organizer. */
    public static function unreadChannels(Identity $identity, Collection $dateIds): Collection
    {
        $allowed = MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')
            ->whereIn('market_id', $dateIds)->select('market_id');
        $seats = self::confirmed()->whereIn('market_id', $allowed)->pluck('market_id', 'id');
        $latest = Operation::whereIn('subject_id', $allowed)->where('status', '!=', 'hidden')
            ->where('kind', 'like', 'mm_room_%')->groupBy('subject_id', 'kind')
            ->selectRaw('subject_id, kind, max(id) as last_id')->orderByDesc('last_id')->get();
        $channels = collect();
        foreach ($latest as $row) {
            if (! str_starts_with($row->kind, 'mm_room_')) {
                continue;
            }
            $channel = substr($row->kind, strlen('mm_room_'));
            if (! in_array($channel, ['team', 'vendors'], true)
                && ! (preg_match('/^shop_([1-9][0-9]*)$/D', $channel, $match) && $seats->get($match[1]) === $row->subject_id)) {
                continue;
            }
            $key = self::readKey($row->subject_id, $channel, $identity->id);
            $channels[$key] = ['date' => $row->subject_id, 'channel' => $channel, 'latest' => $row->last_id];
        }
        $seen = $channels->keys()->chunk(500)->flatMap(fn ($keys) => Operation::where('kind', 'mm_read')
            ->whereIn('uuid', $keys)->get(['uuid', 'payload'])->keyBy('uuid'));

        return $channels->filter(fn ($room, $key) => $room['latest'] > ($seen->get($key)?->payload['last'] ?? 0))
            ->groupBy('date')->map(fn ($rooms) => $rooms->first()['channel']);
    }

    public static function vendors(int $date): Builder
    {
        return Membership::where('role', 'owner')->where('active', true)
            ->whereIn('maker_id', self::grants()->where('market_id', $date)->select('maker_id'));
    }

    public static function team(int $date): Builder
    {
        return MarketOrganizer::where('market_id', $date)->where('status', 'approved');
    }

    private static function grants(): \Illuminate\Database\Query\Builder
    {
        // Hosted confirmations can precede the vendor desk. Never bypass a revoked or pending desk grant.
        $applications = DB::table('marketplace_maker_applications as application')
            ->join('marketplace_market_makers as roster', fn ($join) => $join->on('roster.maker_id', '=', 'application.maker_id')
                ->on('roster.market_id', '=', 'application.market_id'))
            ->join('marketplace_makers as shop', 'shop.id', '=', 'application.maker_id')
            ->where('application.status', 'confirmed')->whereNotNull('application.confirmed_at')
            ->where('roster.status', 'approved')->where('shop.status', 'approved')
            ->whereNotExists(fn ($query) => $query->from('marketplace_vendor_accounts as seat')
                ->whereColumn('seat.maker_id', 'application.maker_id')->whereColumn('seat.market_id', 'application.market_id'))
            ->select('application.market_id', 'application.maker_id');

        return DB::query()->fromSub(self::confirmed()->select('market_id', 'maker_id')->union($applications), 'confirmed_shops');
    }

    public static function vendorDates(Identity $identity): \Illuminate\Database\Query\Builder
    {
        return self::grants()->whereIn('maker_id', self::owners($identity))->select('market_id');
    }
}
