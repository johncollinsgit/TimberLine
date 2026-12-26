<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\SquarespaceStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request as OutboundRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SquarespaceConnection
{
    public const SESSION = 'mm_squarespace_oauth';

    private const OAUTH = 'https://login.squarespace.com/api/1/login/oauth/provider';

    private const SCOPES = ['website.products.read', 'website.inventory'];

    private const RECONNECT = 'Reconnect your original Squarespace site to resume inventory updates.';

    public function ready(): bool
    {
        return config('marketplace.squarespace.enabled') === true
            && filled(config('marketplace.squarespace.client_id'))
            && filled(config('marketplace.squarespace.client_secret'))
            && rtrim((string) config('services.squarespace.api_base'), '/') === 'https://api.squarespace.com';
    }

    private function callback(): string
    {
        return 'https://'.config('marketplace.host').route('marketplace.public.squarespace.callback', [], false);
    }

    public function start(Request $request, int $id, int $owner): RedirectResponse
    {
        abort_unless($this->ready(), 404);
        $state = Str::random(48);
        $request->session()->put(self::SESSION, [
            'maker' => $id, 'owner' => $owner, 'state' => hash('sha256', $state),
            'session' => hash('sha256', $request->session()->getId()), 'until' => now()->addMinutes(10)->timestamp,
            'revision' => (int) SquarespaceStore::where('maker_id', $id)->value('revision'),
        ]);

        $url = self::OAUTH.'/authorize?'.http_build_query([
            'client_id' => config('marketplace.squarespace.client_id'),
            'scope' => implode(',', self::SCOPES),
            'access_type' => 'offline',
            'redirect_uri' => $this->callback(),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away($url)->header('Referrer-Policy', 'no-referrer');
    }

    public function exchange(#[\SensitiveParameter] string $code): array
    {
        $tokens = $this->tokens(['grant_type' => 'authorization_code', 'redirect_uri' => $this->callback(), 'code' => $code]);
        abort_unless($tokens, 423, self::RECONNECT);

        try {
            $site = $this->client($tokens['access_token'])->get('/1.0/authorization/website');
        } catch (ConnectionException) {
            abort(503);
        }
        $id = $site->json('id');
        abort_unless($site->ok() && is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $id), 503);
        $title = $site->json('title');

        return [
            'website_id' => $id,
            'name' => is_string($title) && filled($title) ? Str::substr(trim($title), 0, 255) : 'Squarespace',
            ...$tokens,
        ];
    }

    public function api(SquarespaceStore $store): PendingRequest
    {
        abort_unless($this->ready(), 423, 'Squarespace inventory updates are paused.');
        // A refresh token is single-use. Lock and reload even if another worker already rotated it.
        $current = DB::transaction(function () use ($store) {
            $current = SquarespaceStore::where('maker_id', $store->maker_id)->where('website_id', $store->website_id)
                ->where('revision', $store->revision)->where('status', 'connected')->lockForUpdate()->find($store->id);
            abort_unless($current, 423, self::RECONNECT);
            if ($current->access_token_expires_at?->gt(now()->addMinute()) && filled($current->access_token)
                && $current->refresh_token_expires_at?->gt(now()->addDay()) && filled($current->refresh_token)) {
                return $current;
            }

            if ($current->refresh_token_expires_at?->isFuture() && filled($current->refresh_token)) {
                $tokens = $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $current->refresh_token]);
                if ($tokens) {
                    $current->update($tokens);

                    return $current;
                }
            }
            $current->clearGrant('reauth_required');

            return null;
        });
        abort_unless($current, 423, self::RECONNECT);

        return $this->client($current->access_token)
            ->beforeSending(function () use ($current) {
                // A prepared adjustment can outlive the grant while waiting for a checkout lock.
                abort_unless($this->ready() && $current->access_token_expires_at->isFuture()
                    && SquarespaceStore::whereKey($current->id)->where('revision', $current->revision)
                        ->where('status', 'connected')->exists(), 423, self::RECONNECT);
            })
            ->afterResponse(function (Response $response) use ($current) {
                if ($response->unauthorized()) {
                    // A late 401 for an earlier token must never erase a renewed grant.
                    DB::transaction(function () use ($current) {
                        SquarespaceStore::where('revision', $current->revision)
                            ->where('access_token', $current->getRawOriginal('access_token'))
                            ->lockForUpdate()->find($current->id)?->clearGrant('reauth_required');
                    });
                }
            });
    }

    private function request(): PendingRequest
    {
        return Http::withoutRedirecting()->acceptJson()->withUserAgent('Markets and Makers / 1.0')->connectTimeout(4)->timeout(12);
    }

    private function client(#[\SensitiveParameter] string $token): PendingRequest
    {
        $base = rtrim((string) config('services.squarespace.api_base'), '/');

        return $this->request()->baseUrl($base)->withToken($token)
            ->beforeSending(function (OutboundRequest $request) use ($base) {
                // Laravel accepts absolute URLs even after baseUrl(). Never forward a grant to another origin.
                abort_unless(str_starts_with($request->url(), $base.'/'), 403);
                $path = parse_url($request->url(), PHP_URL_PATH);
                $allowed = match ($request->method()) {
                    'GET' => $path === '/1.0/authorization/website'
                        || preg_match('~^/(?:v2/commerce/products|1\.0/commerce/inventory)(?:/[a-zA-Z0-9_-]+)?$~D', $path),
                    'POST' => $path === '/1.0/commerce/inventory/adjustments',
                    default => false,
                };
                abort_unless($allowed, 403);
            });
    }

    private function tokens(#[\SensitiveParameter] array $grant): ?array
    {
        abort_unless($this->ready(), 423, self::RECONNECT);
        try {
            $response = $this->request()->asForm()
                ->withBasicAuth(config('marketplace.squarespace.client_id'), config('marketplace.squarespace.client_secret'))
                ->post(self::OAUTH.'/tokens', $grant);
        } catch (ConnectionException) {
            abort(503, 'Squarespace could not be reached. Please try again.');
        }
        if (in_array($response->status(), [400, 401, 403], true)) {
            return null;
        }
        abort_unless($response->ok(), 503, 'Squarespace could not be reached. Please try again.');
        $data = $response->json();
        if (! is_array($data) || ! is_string($data['token_type'] ?? 'bearer')
            || strtolower($data['token_type'] ?? 'bearer') !== 'bearer') {
            return null;
        }
        // Squarespace normally omits scope. If returned, accept only the two requested permissions.
        if (array_key_exists('scope', $data)) {
            $scopes = is_string($data['scope']) ? preg_split('/[,\s]+/', trim($data['scope'])) : [];
            if (array_diff(self::SCOPES, $scopes) || array_diff($scopes, self::SCOPES)) {
                return null;
            }
        }
        $tokens = [];
        foreach (['access_token', 'refresh_token'] as $key) {
            $token = $data[$key] ?? null;
            $expiry = $data[$key.'_expires_at'] ?? null;
            // The provider sends absolute Unix seconds, often as a decimal string.
            if (! is_string($token) || ! preg_match('/^[\x21-\x7e]{1,16384}$/D', $token)
                || ! is_numeric($expiry) || (int) $expiry <= now()->timestamp + 10 || (int) $expiry > 253402300799) {
                return null;
            }
            $tokens[$key] = $token;
            $tokens[$key.'_expires_at'] = now()->setTimestamp((int) $expiry);
        }

        return $tokens;
    }
}
