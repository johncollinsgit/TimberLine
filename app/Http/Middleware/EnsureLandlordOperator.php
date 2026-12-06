<?php

namespace App\Http\Middleware;

use App\Support\Auth\LandlordOperatorAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLandlordOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403);
        }

        if (! (bool) $request->attributes->get('is_landlord_mode', false)) {
            abort(404);
        }

        abort_unless(app(LandlordOperatorAccess::class)->allows($user), 403);

        return $next($request);
    }
}
