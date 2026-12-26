<?php

namespace App\Services\Marketplace;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MakerPlusAccess
{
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
