<?php

namespace App\Http\Middleware;

use App\Support\Auth\TrajectoryApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExcludeTrajectoryAppHost
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(TrajectoryApp::onHost($request), 404);

        return $next($request);
    }
}
