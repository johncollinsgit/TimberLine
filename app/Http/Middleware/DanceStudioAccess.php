<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DanceStudioAccess
{
    public const HOST = 'danceandsigncamp.theeverbranch.com';

    public static function studioHost(Request $request): bool
    {
        $tenant = $request->attributes->get('host_tenant');

        return strtolower($request->getHost()) === self::HOST && $tenant instanceof Tenant
            && (int) $tenant->id === 23 && $tenant->slug === 'danceandsigncamp';
    }

    public static function listedFamily(Tenant $tenant, User $user): bool
    {
        return DB::table('dance_family_access')->where('tenant_id', $tenant->id)
            ->where('email', strtolower(trim($user->email)))->exists();
    }

    public function handle(Request $request, Closure $next, string $level = 'family'): Response
    {
        abort_unless(self::studioHost($request), 404);
        if (! $request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost(), 403);
            abort_if(in_array($request->headers->get('Sec-Fetch-Site'), ['same-site', 'cross-site'], true), 403);
        }
        $user = $request->user();
        if (! $user instanceof User) {
            if ($request->expectsJson() || $request->is('dance/api/*')) {
                return response()->json(['error' => 'Sign in to continue.'], 401);
            }

            return redirect()->guest('/login');
        }
        abort_unless($user->is_active && $user->hasVerifiedEmail(), 403);
        $tenant = $request->attributes->get('host_tenant');
        $member = $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->first();
        abort_unless($member || self::listedFamily($tenant, $user), 403);
        $isStaff = in_array($member?->pivot?->role, ['owner', 'tenant_owner', 'admin', 'manager'], true);
        abort_if($level === 'staff' && ! $isStaff, 403);
        $request->attributes->set('dance_staff', $isStaff);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
