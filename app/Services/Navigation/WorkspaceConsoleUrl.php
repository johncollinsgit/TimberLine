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

        $site = $tenant->managedSite;
        if ($site !== null && $site->status === 'published' && $site->public_enabled && (string) $site->subdomain === $slug) {
            return $this->hosts->canonicalLandlordUrlForPath($path) ?? $path;
        }

        return $this->hosts->urlForHostPath($this->hosts->hostForSlug($slug), $path) ?? $path;
    }
}
