<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Rerank only this page's public, playable films. No playback history leaves the device. */
final class WatchDiscovery
{
    private array $followed = [];

    private array $likedMakers = [];

    public function __construct(?Identity $viewer, Collection $candidates, private readonly array $reactions)
    {
        if (! $viewer) {
            return;
        }
        $this->followed = DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)
            ->whereIn('maker_id', $candidates->pluck('maker_id')->unique())->pluck('maker_id')->flip()->all();
        // VideoEngagement already checked the edition, viewer, and like, without exposing anyone else's preferences.
        foreach ($candidates as $film) {
            if ($this->reactions[$film->id]['liked'] ?? false) {
                $this->likedMakers[$film->maker_id] = true;
            }
        }
    }

    public function personalized(): bool
    {
        return $this->followed || $this->likedMakers;
    }

    public function rank(Collection $shelf): Collection
    {
        // Stable ties keep publication order. Offer another film by a favorite
        // maker before replaying the one the member has already liked.
        $rounds = [];

        return $shelf->sortBy(fn (MakerVideo $film) => (int) ($this->reactions[$film->id]['liked'] ?? false))
            ->sortBy(function (MakerVideo $film) use (&$rounds) {
                $maker = $film->maker_id;
                $rounds[$maker] = ($rounds[$maker] ?? 0) + 1;
                $priority = match (true) {
                    isset($this->followed[$maker]) => 0,
                    isset($this->likedMakers[$maker]) => 1,
                    default => 2,
                };

                return [$rounds[$maker], $priority];
            })->values();
    }
}
