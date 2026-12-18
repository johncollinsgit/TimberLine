<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\ManagedWebsite\WebsiteInboxReplyAddress;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class SendGridWebsiteInboxWebhookController extends Controller
{
    private const CLIENT = 'everbranch-website-replies';

    private const SCOPE = 'website_inbox:receive';

    private const LIFETIME = 300;

    public function token(Request $request): JsonResponse
    {
        $secret = $this->secret($request);
        $name = $request->getUser() ?? $request->request->get('client_id');
        $password = $request->getPassword() ?? $request->request->get('client_secret');
        if ($name !== self::CLIENT || ! is_string($password) || ! hash_equals($secret, $password)) {
            return $this->response(['error' => 'invalid_client'], 401);
        }
        if ($request->request->get('grant_type') !== 'client_credentials') {
            return $this->response(['error' => 'unsupported_grant_type'], 400);
        }
        if (! in_array($request->request->get('scope'), [null, '', self::SCOPE], true)) {
            return $this->response(['error' => 'invalid_scope'], 400);
        }

        $token = Crypt::encryptString(json_encode([
            'scope' => self::SCOPE,
            'expiry' => now()->timestamp + self::LIFETIME,
            'client' => hash('sha256', $secret),
        ], JSON_THROW_ON_ERROR));

        return $this->response(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => self::LIFETIME]);
    }

    public function receive(Request $request, WebsiteInboxReplyAddress $replies): JsonResponse
    {
        $secret = $this->secret($request);
        $token = (string) $request->bearerToken();
        if ($token === '' || strlen($token) > 2048) {
            return $this->response(['error' => 'invalid_token'], 401);
        }
        try {
            $claims = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return $this->response(['error' => 'invalid_token'], 401);
        }
        if (($claims['scope'] ?? null) !== self::SCOPE || ! is_int($claims['expiry'] ?? null) || $claims['expiry'] <= now()->timestamp
            || ! is_string($claims['client'] ?? null) || ! hash_equals(hash('sha256', $secret), $claims['client'])) {
            return $this->response(['error' => 'invalid_token'], 401);
        }
        abort_if((int) $request->header('content-length', 0) > 262_144, 413);

        return $this->response(['accepted' => $replies->receive($request->request->all())]);
    }

    private function secret(Request $request): string
    {
        $secret = (string) config('managed_website.inbox_reply_oauth_secret');
        abort_unless($request->getHost() === app(TenantHostBuilder::class)->canonicalLandlordHost()
            && $request->isSecure() && strlen($secret) >= 32
            && filled(config('managed_website.inbox_reply_domain')) && config('managed_website.inbox_reply_tenant_ids') !== [], 404);

        return $secret;
    }

    private function response(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
