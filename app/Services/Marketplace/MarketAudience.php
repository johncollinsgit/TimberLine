<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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
