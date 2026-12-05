<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProtectConnectedInvoiceResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (in_array($response->getStatusCode(), [404, 423], true)) {
            // This URL contains a customer's private invoice token. Never render a
            // generic application error page or its diagnostic stack for a denied lookup.
            $message = 'This private invoice is unavailable.';
            $response = $request->expectsJson()
                ? response()->json(['message' => $message], $response->getStatusCode())
                : response($message, $response->getStatusCode(), ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
