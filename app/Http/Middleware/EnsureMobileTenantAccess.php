<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileTenantAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active !== false, 401);

        $token = strtolower(trim((string) $request->route('tenant')));
        abort_if($token === '', 404);

        $matches = $user->tenants()
            ->wherePivot('membership_active', true)
            ->where(function ($query) use ($token): void {
                $query->where('tenants.slug', $token);
                if (ctype_digit($token)) {
                    $query->orWhere('tenants.id', (int) $token);
                }
            })
            ->limit(2)->get();

        abort_unless($matches->count() === 1, 404);
        $tenant = $matches->first();
        abort_if(app(\App\Services\Onboarding\SelfServiceTrialService::class)->unpaidTrialForTenant($tenant), 423, 'Your private trial is available in the web workspace.');

        $request->attributes->set('current_tenant', $tenant);
        $request->attributes->set('current_tenant_id', (int) $tenant->id);
        app(TenantContext::class)->set((int) $tenant->id);

        return $next($request);
    }
}
