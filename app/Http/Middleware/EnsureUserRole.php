<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\HomeRedirect;
use Closure;
use Illuminate\Http\Request;

class EnsureUserRole
{
    /**
     * @param  array<int,string>  $roles
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if (! $this->userHasRequiredRole($request, $user, $roles)) {
            abort(403);
        }

        if ($user->getAttribute('is_active') === false) {
            abort(403);
        }

        return $next($request);
    }

    /**
     * @param  array<int,string>  $roles
     */
    protected function userHasRequiredRole(Request $request, User $user, array $roles): bool
    {
        $allowedRoles = $this->normalizeRoleList($roles);
        if ($allowedRoles === []) {
            return false;
        }

        $userRole = $this->canonicalizeTenantRole($this->normalizeRole($user->role ?? null));
        if ($userRole === null) {
            // Preserve legacy behavior where blank/null roles were treated as admin.
            $userRole = 'admin';
        }

        if ($userRole !== null && in_array($userRole, $allowedRoles, true)) {
            return true;
        }

        $tenantId = $this->resolveTenantIdForFallback($request, $user);
        if ($tenantId === null) {
            return false;
        }

        $membership = $user->tenants()
            ->whereKey($tenantId)
            ->wherePivot('membership_active', true)
            ->first();

        if (! $membership) {
            return false;
        }

        $tenantRole = $this->canonicalizeTenantRole($this->normalizeRole($membership->pivot->role ?? null));

        return $tenantRole !== null && in_array($tenantRole, $allowedRoles, true);
    }

    /**
     * @param  array<int,string>  $roles
     * @return array<int,string>
     */
    protected function normalizeRoleList(array $roles): array
    {
        $normalized = [];

        foreach ($roles as $role) {
            $value = $this->normalizeRole($role);
            if ($value !== null) {
                $normalized[] = $value;
            }
        }

        return array_values(array_unique($normalized));
    }

    protected function normalizeRole(mixed $value): ?string
    {
        $normalized = strtolower(trim((string) $value));

        return $normalized !== '' ? $normalized : null;
    }

    protected function canonicalizeTenantRole(?string $role): ?string
    {
        return match ($role) {
            'owner', 'tenant_owner' => 'admin',
            default => $role,
        };
    }

    protected function resolveTenantIdForFallback(Request $request, User $user): ?int
    {
        $tenantToken = $request->query('tenant');
        $requestedTenant = is_scalar($tenantToken) ? strtolower(trim((string) $tenantToken)) : '';
        if ($requestedTenant !== '') {
            if (ctype_digit($requestedTenant)) {
                $tenantId = (int) $requestedTenant;

                return $tenantId > 0 ? $tenantId : null;
            }

            // Tenant slugs are used by operator console switches. Keep this
            // fallback limited to platform operators; other roles retain the
            // existing role checks on the authenticated tenant routes.
            if (! HomeRedirect::isPlatformOperator($user)) {
                // Billing returns can still carry an existing Store slug.
                // A workspace owner may hold a different role elsewhere.
                if ($request->routeIs('self-service.purchase*')) {
                    return $user->tenants()->wherePivot('membership_active', true)->wherePivot('role', 'owner')
                        ->where('tenants.slug', $requestedTenant)->first()?->id;
                }

                return null;
            }

            $membership = $user->tenants()
                ->wherePivot('membership_active', true)
                ->where(function ($query) use ($requestedTenant): void {
                    $query->where('tenants.slug', $requestedTenant);
                    if (ctype_digit($requestedTenant)) {
                        $query->orWhere('tenants.id', (int) $requestedTenant);
                    }
                })
                ->first();

            return $membership ? (int) $membership->id : null;
        }

        $candidates = [
            $request->attributes->get('current_tenant_id'),
            $request->query('tenant_id'),
            $request->attributes->get('host_tenant_id'),
            $request->session()?->get('tenant_id'),
        ];

        foreach ($candidates as $candidate) {
            if (! is_numeric($candidate)) {
                continue;
            }

            $tenantId = (int) $candidate;
            if ($tenantId > 0) {
                return $tenantId;
            }
        }

        return null;
    }
}
