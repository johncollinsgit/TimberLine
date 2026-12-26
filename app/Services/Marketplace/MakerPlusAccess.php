<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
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

    public function start(Identity $owner, int $id, int $days, int $price): bool
    {
        return DB::transaction(function () use ($owner, $id, $days, $price) {
            $shop = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            abort_unless(Identity::where('active', true)->lockForUpdate()->find($owner->id)
                && $shop->memberships()->where('identity_id', $owner->id)->where('role', 'owner')
                    ->where('active', true)->lockForUpdate()->first(), 403);
            if (DB::table('maker_plus_trials')->where('maker_id', $id)->exists() || $this->active($id)) {
                return false;
            }
            $policy = PilotPolicy::current();
            if ($policy['trial_days'] !== $days || $policy['plus_cents'] !== $price) {
                throw \Illuminate\Validation\ValidationException::withMessages(['offer' => 'The offer changed. Review the new price before starting.']);
            }

            $now = now();
            DB::table('maker_plus_trials')->insert([
                'maker_id' => $id, 'started_at' => $now, 'ends_at' => $now->copy()->addDays($days),
            ]);
            Audit::create(['identity_id' => $owner->id, 'action' => 'maker_plus.trial_started', 'subject_id' => $id,
                'details' => ['source' => 'owner', 'days' => $days, 'charge' => 0, 'offered_cents' => $price, 'policy' => $policy['version']]]);

            return true;
        }, 3);
    }
}
