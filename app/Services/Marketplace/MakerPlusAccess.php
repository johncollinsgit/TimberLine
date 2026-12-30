<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MakerPlusAccess
{
    public static function verifiedSession(Request $request): bool
    {
        $member = app(MarketplaceAccess::class)->identity($request);

        return $member && CommunityPublishing::verified($request, $member);
    }

    /** A completed member sign-in may open private tools before shop approval. */
    public static function workspaceStatuses(Request $request, Identity $member): array
    {
        return CommunityPublishing::verified($request, $member) ? ['approved', 'pending'] : ['approved'];
    }

    /** Private owner tools only. A pending shop cannot use legacy trials or public Plus badges. */
    public function planningActive(Maker $shop): bool
    {
        if ($shop->status === 'pending') {
            return app(MakerPlusBilling::class)->paid()->where('maker_id', $shop->id)->exists();
        }

        return $this->active($shop->id);
    }

    /** The payer never substitutes for the currently authorized shop owner. */
    public function eligible(): Builder
    {
        $trials = DB::table('maker_plus_trials')->select('maker_id')
            ->where('started_at', '<=', now())->where('ends_at', '>', now());

        return DB::table('marketplace_makers')->select('id')->where('status', 'approved')
            ->where(fn (Builder $q) => $q->whereIn('id', $trials)->orWhereIn('id', app(MakerPlusBilling::class)->paid()));
    }

    public function active(int $makerId): bool
    {
        return $this->eligible()->where('id', $makerId)->exists();
    }

    /** @return list<int> */
    public function activeIds(array $ids): array
    {
        return $ids ? $this->eligible()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }
}
