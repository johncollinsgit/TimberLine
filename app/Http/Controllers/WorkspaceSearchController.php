<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Navigation\WorkspaceConsoleUrl;
use App\Support\Auth\LandlordOperatorAccess;
use App\Support\Tenancy\HostTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceSearchController
{
    public function __invoke(
        Request $request,
        HostTenantContext $context,
        LandlordOperatorAccess $operators,
        WorkspaceConsoleUrl $urls,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($operators->allows($user), 403);

        // Serve the lookup on the same origin as the authorized console.
        if (! $context->isLandlord()) {
            abort_unless($context->resolved() && $context->strategy !== 'managed_website_custom_domain', 404);
            abort_unless($user->tenants()->whereKey($context->tenant->id)->wherePivot('membership_active', true)->exists(), 403);
            abort_if($urls->usesPublicSubdomain($context->tenant), 404);
        }

        $term = trim($request->validate(['q' => ['required', 'string', 'max:120']])['q']);
        $matches = Tenant::query()->select(['id', 'name', 'slug'])
            ->matchingWorkspace($term)->orderBy('name')->orderBy('id')->limit(5)
            ->withConsoleAccessFor($user)
            ->with(['setupStatus:id,tenant_id,landlord_review_status', 'managedSite:id,tenant_id,status,public_enabled,subdomain'])
            ->get()->map(fn (Tenant $tenant): array => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'manage' => $urls->manage($tenant),
                'console' => $tenant->has_console_access ? $urls->forTenant($tenant) : null,
            ]);

        return response()->json(['matches' => $matches])->header('Cache-Control', 'private, no-store');
    }
}
