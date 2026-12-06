<?php

namespace App\Support\Auth;

use App\Models\User;

class LandlordOperatorAccess
{
    public function allows(User $user): bool
    {
        if ($user->getAttribute('is_active') === false) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));

        // Interim guard: no dedicated landlord flag exists yet, so we use a
        // landlord-specific allowlist based on global user role.
        if (! in_array($role, $this->allowedRoles(), true)) {
            return false;
        }

        $allowedEmails = $this->allowedEmails();
        $email = strtolower(trim((string) ($user->email ?? '')));

        if ($allowedEmails !== []) {
            return in_array($email, $allowedEmails, true);
        }

        return $role === 'platform_admin' || ! $user->tenants()->exists();
    }

    /**
     * @return array<int,string>
     */
    protected function allowedRoles(): array
    {
        $configured = config('tenancy.landlord.operator_roles', ['admin']);
        if (! is_array($configured)) {
            return ['admin'];
        }

        $roles = [];

        foreach ($configured as $candidate) {
            $normalized = strtolower(trim((string) $candidate));
            if ($normalized !== '') {
                $roles[] = $normalized;
            }
        }

        $roles = array_values(array_unique($roles));

        return $roles === [] ? ['admin'] : $roles;
    }

    /**
     * @return array<int,string>
     */
    protected function allowedEmails(): array
    {
        $configured = config('tenancy.landlord.operator_emails', []);
        if (! is_array($configured)) {
            return [];
        }

        $emails = [];

        foreach ($configured as $candidate) {
            $normalized = strtolower(trim((string) $candidate));
            if ($normalized !== '') {
                $emails[] = $normalized;
            }
        }

        return array_values(array_unique($emails));
    }
}
