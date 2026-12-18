<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class AuthenticatedTenantContextResolver
{
    public function __construct(
        protected TenantResolver $tenantResolver
    ) {}

    public function resolveForRequest(Request $request, User $user): ?Tenant
    {
        $memberships = $user->tenants()
            ->orderBy('tenants.name')
            ->get();

        if ($memberships->isEmpty()) {
            $hostTenant = $this->resolveHostTenant($request);
            if ($hostTenant && $this->canBootstrapHostTenantMembership($user)) {
                $bootstrapRole = $this->bootstrapTenantRole($user);

                $user->tenants()->syncWithoutDetaching([
                    (int) $hostTenant->id => ['role' => $bootstrapRole],
                ]);

                if ($request->hasSession()) {
                    $request->session()->put('tenant_id', (int) $hostTenant->id);
                }

                Log::info('auth.tenant_context.bootstrap_membership', [
                    'category' => 'auth.tenant_context',
                    'event' => 'bootstrap_membership',
                    'user_id' => (int) $user->id,
                    'tenant_id' => (int) $hostTenant->id,
                    'role' => $bootstrapRole,
                    'host' => strtolower(trim((string) $request->getHost())),
                ]);

                return $hostTenant;
            }

            return null;
        }

        // The browser shares a session across tabs and subdomains. Only an
        // explicit destination or a tenant-owned host may select a workspace
        // for a multi-business write. Never substitute a different membership.
        $multiple = $memberships->count() > 1;
        $request->attributes->set('multiple_workspaces', $multiple);
        $memberships = $memberships->filter(fn (Tenant $tenant) => (bool) $tenant->pivot->membership_active);
        $strategy = $request->attributes->get('host_tenant_context')?->strategy;
        $host = in_array($strategy, ['app_host_fallback', 'landlord_host'], true)
            ? null : $this->resolveHostTenant($request);
        $selected = null;
        if ($host) {
            $selected = $memberships->firstWhere('id', $host->id);
            if (! $selected) {
                return null;
            }
        }

        foreach ($this->destinations($request) as [$token, $idOnly]) {
            $target = $this->matchMembershipByToken($memberships, $token, $idOnly);
            // Record commands must keep the same not-found response as a
            // lookup for a resource outside the selected workspace.
            if ($selected && $request->isJson() && $request->json()->has('id')) {
                abort_unless($target?->is($selected), 404);
            }
            if (! $target) {
                return null;
            }
            abort_if($selected && ! $target->is($selected), 403, 'The selected businesses do not match. Go back and reopen the intended business.');

            $selected = $target;
        }

        if (! $selected && $multiple) {
            // Never replace a file or record response with HTML, or carry an
            // item ID across workspaces through the business picker.
            abort_if($request->routeIs('managed-website.*') && $request->route()->parameters() !== [], 404);
            abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 409, 'Choose a business and reopen this form before saving.');
            if ($request->routeIs('managed-website.*')) {
                $request->attributes->set('workspace_choices', $memberships);

                return null;
            }
            $selected = $memberships->firstWhere('id', $this->positiveInt($request->session()->get('tenant_id')));
        }

        $selected ??= $memberships->first();
        if ($selected && $request->hasSession()) {
            $request->session()->put('tenant_id', (int) $selected->id);
        }

        return $selected;
    }

    public function isStoreAccessibleToTenant(?string $storeKey, int $tenantId): bool
    {
        $normalized = $this->normalizeToken($storeKey);
        if ($normalized === null) {
            return true;
        }

        $storeTenantId = $this->tenantResolver->resolveTenantIdForStoreKey($normalized);
        if ($storeTenantId === null) {
            return true;
        }

        return $storeTenantId === $tenantId;
    }

    /** @return \Generator<int,array{mixed,bool}> */
    private function destinations(Request $request): \Generator
    {
        $body = $request->isJson() ? $request->json() : $request->request;
        foreach (['tenant' => 'X-Tenant', 'tenant_id' => 'X-Tenant-Id'] as $field => $header) {
            foreach ([$request->query->all(), $body->all()] as $input) {
                if (array_key_exists($field, $input)) {
                    yield [$input[$field], $field === 'tenant_id'];
                }
            }
            if ($request->headers->has($header)) {
                yield [$request->header($header), $field === 'tenant_id'];
            }
        }
    }

    /** @param Collection<int,Tenant> $memberships */
    private function matchMembershipByToken(Collection $memberships, mixed $token, bool $idOnly): ?Tenant
    {
        if (! is_string($token) && ! is_int($token)) {
            return null;
        }
        $value = $this->normalizeToken((string) $token);
        if ($value === null) {
            return null;
        }

        // A legacy numeric slug must not silently select a different ID.
        $matches = $memberships->filter(fn (Tenant $tenant): bool => (string) $tenant->id === $value
            || (! $idOnly && $this->normalizeToken($tenant->slug) === $value));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    protected function normalizeToken(mixed $value): ?string
    {
        $token = strtolower(trim((string) $value));

        return $token !== '' ? $token : null;
    }

    protected function positiveInt(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $cast = (int) $value;

        return $cast > 0 ? $cast : null;
    }

    protected function resolveHostTenant(Request $request): ?Tenant
    {
        if (! $this->bootstrapHostEligible($request)) {
            return null;
        }

        $hostTenant = $request->attributes->get('host_tenant');
        if ($hostTenant instanceof Tenant) {
            return $hostTenant;
        }

        $hostTenantId = $this->positiveInt($request->attributes->get('host_tenant_id'));
        if ($hostTenantId !== null) {
            return Tenant::query()->find($hostTenantId);
        }

        return null;
    }

    protected function bootstrapHostEligible(Request $request): bool
    {
        $host = strtolower(trim((string) $request->getHost()));

        return $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    protected function canBootstrapHostTenantMembership(User $user): bool
    {
        // Only genuine platform operators may be auto-joined to the flagship host
        // tenant. Everyone else with no workspace is routed to create their own.
        // NOTE: we deliberately do NOT trust the `admin`/`manager`/`marketing_manager`
        // roles here — `admin` is the users.role DB default, so a self-provisioned
        // account would otherwise be silently absorbed into the flagship tenant.
        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($role === 'platform_admin') {
            return true;
        }

        $operatorEmails = $this->landlordOperatorEmails();
        if ($operatorEmails === []) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, $operatorEmails, true);
    }

    protected function bootstrapTenantRole(User $user): string
    {
        return 'admin';
    }

    /**
     * @return array<int,string>
     */
    protected function landlordOperatorEmails(): array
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
