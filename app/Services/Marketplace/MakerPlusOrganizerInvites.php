<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MakerPlusOrganizerInvites
{
    private const ACTION = 'maker_plus.organizer_invite_requested';

    private function eligible(): Builder
    {
        return Market::query()
            ->join('marketplace_market_organizers as claim', 'claim.market_id', '=', 'marketplace_markets.id')
            ->join('marketplace_identities as organizer', 'organizer.id', '=', 'claim.identity_id')
            ->where('organizer.active', true)->where('claim.status', 'approved')
            ->where('marketplace_markets.status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now());
    }

    private function withRequests(): Builder
    {
        return $this->eligible()->leftJoin('marketplace_audits as interest', fn ($join) => $join
            ->on('interest.subject_id', '=', 'claim.market_id')->on('interest.identity_id', '=', 'claim.identity_id')
            ->where('interest.action', self::ACTION))
            ->select('marketplace_markets.id', 'marketplace_markets.name', 'starts_at', 'ends_at', 'timezone');
    }

    public function markets(Identity $identity): Collection
    {
        return $this->withRequests()->where('claim.identity_id', $identity->id)
            ->selectRaw('interest.id IS NOT NULL as requested')->withCasts(['requested' => 'boolean'])
            ->orderBy('starts_at')->orderBy('marketplace_markets.id')->get();
    }

    public function requests(): Builder
    {
        return $this->withRequests()->whereNotNull('interest.id')
            ->addSelect('organizer.email as requester', 'interest.created_at as requested_at')
            ->withCasts(['requested_at' => 'datetime'])->orderBy('interest.id');
    }

    public function requestInvitation(Identity $identity, int $marketId): void
    {
        DB::transaction(function () use ($identity, $marketId) {
            // Serialize repeat submissions on the live assignment. Market requests
            // never grant a trial or nominate a vendor on the organizer's behalf.
            $this->eligible()->where('claim.identity_id', $identity->id)->whereKey($marketId)
                ->lockForUpdate()->firstOrFail(['claim.id']);
            Audit::firstOrCreate(['action' => self::ACTION, 'subject_id' => $marketId, 'identity_id' => $identity->id]);
        });
    }
}
