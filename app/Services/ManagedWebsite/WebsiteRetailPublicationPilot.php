<?php

namespace App\Services\ManagedWebsite;

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Services\Tenancy\TenantModuleAccessResolver;

/** One approved comped site can use the general retail publication checklist. */
final class WebsiteRetailPublicationPilot
{
    public const THEME = 'starter-apparel';

    public function targets(Tenant $tenant): bool
    {
        return (int) $tenant->id > 0
            && (string) config('managed_website.retail_publication_pilot_tenant_id', '') === (string) $tenant->id;
    }

    public function allows(Tenant $tenant, ?TenantSite $site = null): bool
    {
        $id = (int) $tenant->id;
        if (! $this->targets($tenant) || ! config('managed_website.commerce_operations_enabled')
            || ! in_array($id, (array) config('managed_website.commerce_operations_tenant_ids'), true)
            || ! in_array($id, (array) config('managed_website.editor_tenant_ids'), true)
            || app(ManagedWebsiteSelfServicePolicy::class)->registered($tenant)
            || ! app(ManagedWebsiteService::class)->editorEnabledFor($tenant)
            || ! app(TenantModuleAccessResolver::class)->canAccess($id, 'managed_website')) {
            return false;
        }

        if ($site && ($site->tenant_id !== $id || $site->subdomain !== $tenant->slug
            || filled(data_get($site->settings, 'connected_renderer'))
            || data_get($site->settings, 'domain_choice') === 'everbranch_subdomain'
            || $site->siteVersions()->where('tenant_id', $id)
                ->whereKey(array_filter([$site->draft_site_version_id, $site->published_site_version_id]))
                ->where('settings->domain_choice', 'everbranch_subdomain')->exists())) {
            return false;
        }

        return TenantModuleEntitlement::query()->forTenant($tenant)
            ->where('module_key', 'managed_website')
            ->where('availability_status', 'available')
            ->where('enabled_status', 'enabled')
            ->where('billing_status', 'add_on_comped')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->exists();
    }
}
