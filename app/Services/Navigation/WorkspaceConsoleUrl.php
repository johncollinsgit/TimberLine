<?php

namespace App\Services\Navigation;

use App\Models\Tenant;
use App\Support\Tenancy\TenantHostBuilder;

class WorkspaceConsoleUrl
{
    public function __construct(private readonly TenantHostBuilder $hosts) {}

    public function forTenant(Tenant $tenant): string
    {
        $tenant->loadMissing(['setupStatus', 'managedSite']);
        $reviewed = $tenant->setupStatus === null || $tenant->setupStatus->landlord_review_status === 'reviewed';
        $slug = trim((string) $tenant->slug);
        $path = route($reviewed ? 'dashboard' : 'app.start', $slug !== '' ? ['tenant' => $slug] : [], absolute: false);

        return $this->destination($tenant, $path);
    }

    public function open(Tenant $tenant, ?string $section = null): string
    {
        $tenant->loadMissing('managedSite');
        $path = route('workspace.open', ['tenant_id' => $tenant->id, 'section' => $section], absolute: false);

        return $this->destination($tenant, $path);
    }

    private function destination(Tenant $tenant, string $path): string
    {
        if ($this->usesPublicSubdomain($tenant)) {
            return $this->hosts->canonicalLandlordUrlForPath($path) ?? $path;
        }

        return $this->hosts->urlForHostPath($this->hosts->hostForSlug((string) $tenant->slug), $path) ?? $path;
    }

    public function usesPublicSubdomain(Tenant $tenant): bool
    {
        $site = $tenant->managedSite;

        return $site !== null && $site->status === 'published' && $site->public_enabled && (string) $site->subdomain === $tenant->slug;
    }

    public function manage(Tenant $tenant): string
    {
        $path = route('landlord.tenants.show', ['tenant' => $tenant->id, 'tab' => 'overview'], absolute: false);

        return $this->hosts->canonicalLandlordUrlForPath($path) ?? $path;
    }
}
