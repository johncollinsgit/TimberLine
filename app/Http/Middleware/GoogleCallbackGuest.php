<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\CommunityGoogleProvider;
use App\Services\Marketplace\CommunityLogin;
use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GoogleCallbackGuest extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $state = $request->query('state');
        if (is_string($state) && str_starts_with($state, CommunityGoogleProvider::STATE_PREFIX)) {
            // Return to the originating marketplace browser before considering a staff session.
            return CommunityLogin::forward($request, 'google');
        }

        return parent::handle($request, $next, ...$guards);
    }
}
