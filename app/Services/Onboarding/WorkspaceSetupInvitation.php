<?php

namespace App\Services\Onboarding;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\WorkspaceSettingsService;
use Illuminate\Support\Facades\DB;

final class WorkspaceSetupInvitation
{
    public function answered(Tenant $tenant, User $user): bool
    {
        return $this->hasSavedChoice($tenant, $user) && $this->isMember($tenant, $user);
    }

    public function pending(Tenant $tenant, User $user): bool
    {
        return ! $this->hasSavedChoice($tenant, $user) && $this->isMember($tenant, $user);
    }

    public function respond(Tenant $tenant, User $actor, string $choice): void
    {
        DB::transaction(function () use ($tenant, $actor, $choice): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            app(WorkspaceSettingsService::class)->authorize($tenant, $user);
            $answers = (array) $user->onboarding_guide_answers;
            data_set($answers, 'workspace_guidance.'.$tenant->id.'.invitation', $choice);
            $user->update(['onboarding_guide_answers' => $answers]);
        });
    }

    private function hasSavedChoice(Tenant $tenant, User $user): bool
    {
        $guidance = (array) data_get($user->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id, []);

        return ! empty($guidance['hidden']) || in_array($guidance['invitation'] ?? null, ['start', 'skip'], true);
    }

    private function isMember(Tenant $tenant, User $user): bool
    {
        return $user->is_active && $user->hasVerifiedEmail()
            && $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->exists();
    }
}
