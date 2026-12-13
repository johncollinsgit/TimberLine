<?php

namespace App\Services\Marketplace;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommunityLogin
{
    public static function config(string $provider): array
    {
        if ($provider === 'google') {
            $shared = config('services.google');
            if (! config('marketplace.google.direct')) {
                return $shared;
            }

            // A partial override must never mix credentials from two OAuth clients.
            $id = config('marketplace.google.client_id');
            $secret = config('marketplace.google.client_secret');
            $dedicated = filled($id) || filled($secret);

            return [
                'client_id' => $dedicated ? $id : $shared['client_id'],
                'client_secret' => $dedicated ? $secret : $shared['client_secret'],
                'redirect' => route('marketplace.public.oauth.callback', ['provider' => 'google']),
            ];
        }

        return [
            'client_id' => config('marketplace.studio_meta.id'), 'client_secret' => config('marketplace.studio_meta.secret'),
            'redirect' => route('marketplace.public.studio.meta.callback'),
        ];
    }

    public static function available(string $provider): bool
    {
        $config = self::config($provider);

        return filled($config['client_id']) && filled($config['client_secret']) && filled($config['redirect']);
    }

    public static function forward(Request $request, string $provider): RedirectResponse
    {
        abort_unless(config('marketplace.enabled') && filled(config('marketplace.host')), 404);
        $query = $request->validate(['state' => 'required|string|max:160', 'code' => 'nullable|string|max:8192', 'error' => 'nullable|string|max:256']);

        // Only the originating marketplace browser can redeem the state and Google PKCE verifier.
        return redirect()->route('marketplace.public.oauth.callback', ['provider' => $provider, ...$query])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
