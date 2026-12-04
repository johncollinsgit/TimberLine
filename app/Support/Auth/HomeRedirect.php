<?php

namespace App\Support\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Community\CommunityAccess;
use App\Services\Onboarding\TenantOnboardingCompletionService;
use App\Services\Tenancy\TenantModuleAccessResolver;

class HomeRedirect
{
    public static function pathFor(?User $user, ?Tenant $tenant = null): string
    {
        if (! $user) {
            return route('login', absolute: false);
        }

        $activeTenants = $tenant ? null : $user->tenants()->wherePivot('membership_active', true)->get();
        $soccerTenant = $tenant ?? ($activeTenants?->count() === 1 ? $activeTenants->first() : null);
        $soccerAccess = app(\App\Services\Soccer\SoccerAccess::class);
        if ($soccerTenant && app(CommunityAccess::class)->allows($soccerTenant, $user, 'watershed')) {
            return route('watershed.fellowship', ['tenant' => $soccerTenant->slug], absolute: false);
        }

        if ($soccerTenant && $soccerAccess->enabled($soccerTenant) && ($soccerAccess->admin($soccerTenant, $user) || $soccerAccess->coach($soccerTenant, $user))) {
            return route('soccer.workspace', ['tenant' => $soccerTenant->slug], absolute: false);
        }

        if (self::isPlatformOperator($user)) {
            return route('landlord.dashboard', absolute: false);
        }

        if (! $user->tenants()->exists()) {
            return route('workspace.first-login', absolute: false);
        }

        if ($tenant instanceof Tenant && $user->is_active && $user->hasVerifiedEmail()
            && data_get($tenant->accessProfile?->metadata, 'self_service_registration') === true
            && $user->tenants()->where('tenants.id', $tenant->id)->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists()
            && ! app(\App\Services\Billing\SelfServicePurchaseEligibility::class)->paidForTenant($tenant)) {
            if (app(\App\Services\Onboarding\SelfServiceTrialService::class)->retainedForTenant($tenant)) {
                return route('workspace.guide', ['tenant' => $tenant->slug], absolute: false);
            }

            return route('self-service.purchase', ['tenant' => $tenant->slug], absolute: false);
        }

        if ($tenant instanceof Tenant && self::tenantSetupIsIncomplete($tenant)) {
            if (self::needsPersonalSetupLanding($user, $tenant)) {
                return route('workspace-settings.index', ['tenant' => $tenant->slug], absolute: false);
            }
            if (app(\App\Services\Onboarding\WorkspaceSetupInvitation::class)->answered($tenant, $user)) {
                return route('dashboard', ['tenant' => $tenant->slug], absolute: false);
            }

            return route('app.start', absolute: false);
        }

        if ($tenant instanceof Tenant && self::isCustomerPortalUser($user)) {
            if ($tenant->clientProjects()->exists()) {
                return route('client.projects.index', absolute: false);
            }

            if (self::isProductionCustomerUser($user)) {
                return route('app.start', absolute: false);
            }
        }

        $requestedVia = strtolower(trim((string) ($user->requested_via ?? '')));
        if (! $tenant instanceof Tenant && self::isProductionCustomerUser($user)) {
            return route('app.start', absolute: false);
        }

        $role = (string) ($user->role ?? '');

        if ($role === 'pouring') {
            return route('pouring.index', absolute: false);
        }

        if ($role === 'member') {
            $activeTenants = $user->tenants()
                ->wherePivot('membership_active', true)
                ->orderBy('tenants.name')
                ->get();
            $moduleAccess = app(TenantModuleAccessResolver::class);
            $preferredTenant = $tenant instanceof Tenant
                ? $activeTenants->firstWhere('id', $tenant->id)
                : null;
            $workTenant = $preferredTenant ?? $activeTenants->first(
                fn (Tenant $candidate): bool => $moduleAccess->canAccess((int) $candidate->id, 'field_service')
            );

            if ($workTenant instanceof Tenant && $moduleAccess->canAccess((int) $workTenant->id, 'field_service')) {
                return route('field-service.index', ['tenant' => $workTenant->slug], absolute: false);
            }

            $helpTenant = $preferredTenant ?? $activeTenants->first();

            return $helpTenant instanceof Tenant
                ? route('account-help.index', ['tenant' => $helpTenant->slug], absolute: false)
                : route('profile.edit', absolute: false);
        }

        if ($role === 'marketing_manager') {
            return route('marketing.overview', absolute: false);
        }

        return route('dashboard', absolute: false);
    }

    /** Staff status and dashboard routes use a restricted global or membership role. */
    public static function needsPersonalSetupLanding(User $user, Tenant $tenant): bool
    {
        if ($user->isAdmin() || $user->isManager() || $user->isMarketingManager()) {
            return false;
        }

        return ! $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)
            ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'])->exists();
    }

    public static function isPlatformOperator(User $user): bool
    {
        $role = strtolower(trim((string) ($user->role ?? '')));

        return $role === 'platform_admin';
    }

    protected static function tenantSetupIsIncomplete(Tenant $tenant): bool
    {
        return app(TenantOnboardingCompletionService::class)->isIncomplete($tenant);
    }

    protected static function isCustomerPortalUser(User $user): bool
    {
        $requestedVia = strtolower(trim((string) ($user->requested_via ?? '')));

        return $requestedVia !== '' && str_starts_with($requestedVia, 'customer_');
    }

    protected static function isProductionCustomerUser(User $user): bool
    {
        $requestedVia = strtolower(trim((string) ($user->requested_via ?? '')));

        return $requestedVia === 'customer_production';
    }
}
