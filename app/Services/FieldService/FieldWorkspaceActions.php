<?php

namespace App\Services\FieldService;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantFinancialAccess;

/** Shared secondary shortcuts after the caller has established Field access. */
class FieldWorkspaceActions
{
    public function __construct(
        private readonly FieldServiceAccessService $field,
        private readonly TenantFinancialAccess $administration,
    ) {}

    public function forTenant(Tenant $tenant, User $user): array
    {
        if (! $user->is_active || ! $this->field->canManageJobs($user, $tenant)) {
            return [];
        }

        $actions = [[
            'label' => 'Add materials',
            'description' => 'Track parts, supplies, and job costs.',
            'href' => route('field-service.resources', ['tenant' => $tenant->slug]).'#inventory',
            'tone' => 'neutral',
        ]];
        if ($user->isAdmin() && $this->administration->allows($user, $tenant)) {
            $actions[] = [
                'label' => 'Invite your team',
                'description' => 'Add the people who need access.',
                'href' => route('admin.users', ['tenant' => $tenant->slug]),
                'tone' => 'neutral',
            ];
        }

        return $actions;
    }
}
