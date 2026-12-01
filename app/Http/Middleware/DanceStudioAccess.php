<?php

namespace App\Http\Middleware;

use App\Models\DanceFamily;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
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

    public function handle(Request $request, Closure $next, string $level = 'family'): Response
    {
        abort_unless(self::studioHost($request), 404);
        if (! $request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost(), 403);
            abort_if(in_array($request->headers->get('Sec-Fetch-Site'), ['same-site', 'cross-site'], true), 403);
        }

        $tenant = $request->attributes->get('host_tenant');
        $user = $request->user();
        $verified = $user instanceof User && $user->is_active && $user->hasVerifiedEmail();
        $staff = $verified && $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)
            ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager'])->exists();
        $request->attributes->set('dance_staff', $staff);

        if ($level === 'staff') {
            if (! $user && ! $request->session()->has('dance.family_id')) {
                return $this->signIn($request, '/login');
            }
            abort_unless($staff, 403);
        } elseif ($level === 'family') {
            if ($user) {
                abort_unless($verified, 403);
                $family = DanceFamily::verifiedEmail($tenant, $user->email);
            } else {
                $family = null;
                if ($request->session()->get('dance.expires_at', 0) > now()->timestamp) {
                    $family = DanceFamily::query()->where('tenant_id', $tenant->id)
                        ->whereKey($request->session()->get('dance.family_id'))->first();
                }
                if (! $family) {
                    $request->session()->forget('dance');

                    return $this->signIn($request, '/family/sign-in');
                }
            }
            $request->attributes->set('dance_family', $family);
        }

        $response = $next($request);
        if ($level !== 'public' || $user || $request->session()->has('dance.family_id') || $request->is('family/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    private function signIn(Request $request, string $path): Response
    {
        if ($request->expectsJson() || $request->is('dance/api/*')) {
            return response()->json(['error' => 'Sign in to continue.'], 401);
        }

        return redirect()->guest($path);
    }
}
