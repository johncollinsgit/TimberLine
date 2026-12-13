<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait OpensWebsiteSection
{
    /** Only workspace list pages can offer setup. Record lookups and writes stay strict. */
    private function websiteSection(Request $request, string $label): TenantSite|RedirectResponse
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);

        $site = TenantSite::query()->forTenant($tenant)->first();
        if ($site) {
            return $site;
        }

        abort_if($request->expectsJson(), 404);
        $message = app(ManagedWebsiteService::class)->editorEnabledFor($tenant)
            ? "Choose Start website setup and save a private draft to open {$label}."
            : "Website setup is unavailable. Ask the workspace owner about access before opening {$label}.";

        return redirect()->route('managed-website.index', ['tenant' => $tenant->id])->with('status', $message);
    }
}
