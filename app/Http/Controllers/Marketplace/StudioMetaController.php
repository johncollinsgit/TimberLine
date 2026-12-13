<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\CommunityLogin;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class StudioMetaController
{
    private const DESKTOP_CALLBACK = 'http://127.0.0.1:47837/studio-callback';

    private const HEADERS = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    private function rejected(int $status = 400): Response
    {
        return response()->json(['error' => $status === 503 ? 'Studio sign-in is unavailable.' : 'Sign-in expired or was declined.'], $status, self::HEADERS);
    }

    private function callbackUrl(): string
    {
        return 'https://'.config('marketplace.host').'/studio-auth/meta/callback';
    }

    private function secret(): string
    {
        return (string) config('marketplace.studio_meta.secret');
    }

    public function start(Request $request): Response
    {
        $state = $request->query('state');
        $proof = $request->query('code_challenge');
        if (! is_string($state) || ! preg_match('/\A[A-Za-z0-9_-]{32,100}\z/', $state)
            || ! is_string($proof) || ! preg_match('/\A[A-Za-z0-9_-]{43}\z/', $proof) || $request->query('code_challenge_method') !== 'S256') {
            return $this->rejected();
        }
        $client = config('marketplace.studio_meta.id');
        $config = config('marketplace.studio_meta.login_config');
        if (! $client || ! $config || $this->secret() === '') {
            return $this->rejected(503);
        }
        $nonce = Str::random(64);
        // The browser completing Meta consent must have started this flow.
        $request->session()->put('studio_meta_nonce', $nonce);
        Cache::put('studio-meta-state:'.$nonce, ['state' => $state, 'proof' => $proof], now()->addMinutes(5));

        return redirect()->away('https://www.facebook.com/v27.0/dialog/oauth?'.http_build_query([
            'client_id' => $client, 'config_id' => $config, 'redirect_uri' => $this->callbackUrl(),
            'response_type' => 'code', 'state' => $nonce,
        ]), 302, self::HEADERS);
    }

    public function callback(Request $request): Response
    {
        $nonce = $request->query('state');
        if (is_string($nonce) && $nonce !== '' && $request->session()->get('marketplace_oauth.provider') === 'facebook'
            && hash_equals((string) $request->session()->get('state'), $nonce)) {
            return CommunityLogin::forward($request, 'facebook');
        }

        if (! is_string($nonce) || strlen($nonce) !== 64 || ! hash_equals((string) $request->session()->get('studio_meta_nonce'), $nonce)) {
            return $this->rejected();
        }
        $key = 'studio-meta-state:'.$nonce;
        $state = Cache::lock($key.':lock', 10)->get(fn () => Cache::pull($key));
        if (! is_array($state)) {
            return $this->rejected();
        }
        $request->session()->forget('studio_meta_nonce');
        $code = $request->query('code');
        $params = ['state' => $state['state']];
        if (is_string($code) && $code !== '' && strlen($code) <= 8192 && ! $request->has('error')) {
            $ticket = Str::random(64);
            Cache::put('studio-meta-ticket:'.$ticket, ['proof' => $state['proof'], 'code' => Crypt::encryptString($code)], now()->addMinute());
            $params['code'] = $ticket;
        } else {
            $params['error'] = 'denied';
        }

        return redirect()->away(self::DESKTOP_CALLBACK.'?'.http_build_query($params), 302, self::HEADERS);
    }

    public function redeem(Request $request): Response
    {
        $ticket = $request->post('code');
        $verifier = $request->post('verifier');
        if (! is_string($ticket) || ! preg_match('/\A[A-Za-z0-9]{64}\z/', $ticket)
            || ! is_string($verifier) || ! preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier)) {
            return $this->rejected();
        }
        $key = 'studio-meta-ticket:'.$ticket;
        $proof = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $encrypted = Cache::lock($key.':lock', 10)->get(function () use ($key, $proof) {
            $entry = Cache::get($key);
            if (! is_array($entry) || ! hash_equals($entry['proof'], $proof)) {
                return null;
            }
            Cache::forget($key);

            return $entry['code'];
        });
        if (! is_string($encrypted)) {
            return $this->rejected();
        }
        $url = 'https://graph.facebook.com/v27.0/oauth/access_token';
        $app = ['client_id' => config('marketplace.studio_meta.id'), 'client_secret' => $this->secret()];
        try {
            $http = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(12);
            $short = $http->post($url, $app + ['code' => Crypt::decryptString($encrypted), 'redirect_uri' => $this->callbackUrl()]);
            if (! $short->successful() || ! is_string($short->json('access_token')) || $short->json('access_token') === '') {
                return $this->rejected();
            }
            $long = $http->post($url, $app + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $short->json('access_token')]);
            if (! $long->successful() || ! is_string($long->json('access_token')) || $long->json('access_token') === '') {
                return $this->rejected();
            }

            return response()->json(array_intersect_key($long->json(), array_flip(['access_token', 'token_type', 'expires_in'])), 200, self::HEADERS);
        } catch (ConnectionException) {
            return $this->rejected(503);
        }
    }
}
