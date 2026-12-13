<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\MakerWorkspaces;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberMakerShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only an authorized owner dashboard counts as a visit, never a preview or failed request.
        $identityId = $request->session()->get('marketplace_identity');
        if ($identityId && $request->isMethod('GET') && $response->isOk() && ! $request->attributes->has('studio_maker')
            && ! $request->prefetch()) {
            app(MakerWorkspaces::class)->remember($identityId, (int) $request->route('id'));
        }

        return $response;
    }
}
