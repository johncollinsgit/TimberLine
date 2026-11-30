<?php

namespace App\Services\Community;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Soccer\SoccerAccess;

class CommunityAccess
{
    public function __construct(private SoccerAccess $soccer) {}

    public function programs(Tenant $tenant, User $user): array
    {
        if (! $this->soccer->enabled($tenant) || ! $this->soccer->admin($tenant, $user)) {
            return [];
        }

        $programs = ['soccer'];
        if (config('watershed.enabled') && in_array(strtolower($user->email), config('watershed.leaders'), true)) {
            $programs[] = 'watershed';
        }

        return $programs;
    }

    public function allows(Tenant $tenant, User $user, string $program): bool
    {
        return in_array($program, $this->programs($tenant, $user), true);
    }
}
