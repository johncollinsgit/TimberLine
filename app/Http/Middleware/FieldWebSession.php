<?php

namespace App\Http\Middleware;

use App\Support\Auth\CollinsField;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the installed web app's revocable mobile token out of JavaScript storage. */
class FieldWebSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $collins = CollinsField::requested($request);
        if (! $collins && $request->header('X-Everbranch-Field-Web') !== '1') {
            return $next($request);
        }
        if ($collins) {
            abort_unless($request->is('api/mobile/v1/auth/*', 'api/mobile/v1/account/preferences', 'api/mobile/v1/workspaces',
                'api/mobile/v1/workspaces/'.CollinsField::SLUG.'/*'), 404);
        }
        $cookieName = $collins ? CollinsField::COOKIE : 'everbranch_field_session';
        $origin = $request->header('Origin');
        abort_if($origin !== null && rtrim($origin, '/') !== $request->getSchemeAndHttpHost(), 403);
        abort_if($request->header('Sec-Fetch-Site') === 'cross-site', 403);
        if ($cookie = $request->cookie($cookieName)) {
            try {
                $request->headers->set('Authorization', 'Bearer '.Crypt::decryptString($cookie));
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                // Invalid/expired browser state is handled by normal Sanctum authentication.
            }
        }
        $response = $next($request);
        if ($response instanceof \Illuminate\Http\JsonResponse && $response->isSuccessful()) {
            $data = $response->getData(true);
            if (isset($data['access_token']) && is_string($data['access_token'])) {
                $response->headers->setCookie(Cookie::create($cookieName)
                    ->withValue(Crypt::encryptString($data['access_token']))->withPath('/api/mobile/v1')
                    ->withExpires(now()->addDays(30))->withSecure(true)->withHttpOnly(true)->withSameSite('strict'));
                $data['access_token'] = 'field-cookie-session';
                $response->setData($data);
            }
        }
        if ($request->is('api/mobile/v1/auth/logout')) {
            $response->headers->setCookie(Cookie::create($cookieName)->withValue('')->withPath('/api/mobile/v1')
                ->withExpires(1)->withSecure(true)->withHttpOnly(true)->withSameSite('strict'));
        }

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
