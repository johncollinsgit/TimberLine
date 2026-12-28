<?php

namespace App\Services\Marketplace;

use App\Models\User;

final class NightWatchAccess
{
    public function __construct(private MarketplaceAccess $access) {}

    public function allows(?User $user): bool
    {
        $owner = (int) config('marketplace_watch.owner_id');

        return $owner > 0 && (int) $user?->getAuthIdentifier() === $owner
            && $this->access->canConfirmOrganizer($user);
    }
}
