<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\ShopifyStore;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class EvergroveChannelInstallation
{
    public const SHOP = 'query MarketplaceChannelShop { shop { id myshopifyDomain } currentAppInstallation { id app { apiKey } } }';

    public function enabled(): bool
    {
        return filled(config('evergrove_channel.client_id')) && filled(config('evergrove_channel.client_secret'));
    }

    public function pilotStore(string $domain): ShopifyStore
    {
        abort_unless($this->enabled() && $domain === config('marketplace.shopify_channel_pilot.shop')
            && preg_match('/^[a-z0-9][a-z0-9-]{0,62}\.myshopify\.com$/D', $domain), 403);
        $maker = Maker::where('status', 'approved')->whereNotNull('tenant_id')->findOrFail(config('marketplace.shopify_channel_pilot.maker_id'));

        return ShopifyStore::forTenantId($maker->tenant_id)->where('shop_domain', $domain)
            ->where('store_key', 'retail')->where('store_role', 'retail')->whereNotNull('installed_at')->firstOrFail();
    }

    public function signedShop(string $token): string
    {
        abort_unless($this->enabled() && $token !== '' && strlen($token) <= 12000, 401);
        try {
            $claims = JWT::decode($token, new Key(config('evergrove_channel.client_secret'), 'HS256'));
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException $e) {
            abort(401);
        }
        abort_unless(is_string($claims->dest ?? null) && preg_match('~^https://([a-z0-9][a-z0-9-]{0,62}\.myshopify\.com)$~D', $claims->dest, $match)
            && ($claims->aud ?? null) === config('evergrove_channel.client_id') && ($claims->iss ?? null) === $claims->dest.'/admin'
            && ctype_digit((string) ($claims->sub ?? '')) && isset($claims->nbf, $claims->iat, $claims->exp)
            && (int) $claims->iat <= now()->timestamp + 5 && (int) $claims->iat >= now()->timestamp - 120
            && (int) $claims->exp > now()->timestamp && (int) $claims->exp <= (int) $claims->iat + 120, 401);

        return $match[1];
    }

    private function key(string $domain): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'evergrove-market-channel:'.config('evergrove_channel.client_id').':'.$domain)->toString();
    }

    private function exchange(ShopifyStore $store, array $grant): array
    {
        $response = Http::withoutRedirecting()->asForm()->acceptJson()->connectTimeout(3)->timeout(10)
            ->post('https://'.$store->shop_domain.'/admin/oauth/access_token', ['client_id' => config('evergrove_channel.client_id'),
                'client_secret' => config('evergrove_channel.client_secret'), ...$grant]);
        $data = $response->json();
        $scopes = explode(',', (string) ($data['scope'] ?? ''));
        abort_unless($response->successful() && filled($data['access_token'] ?? null) && filled($data['refresh_token'] ?? null)
            && ($data['expires_in'] ?? 0) > 0 && ($data['refresh_token_expires_in'] ?? 0) > 0
            && in_array('write_orders', $scopes, true) && (in_array('read_products', $scopes, true) || in_array('write_products', $scopes, true)),
            423, 'Open the dedicated channel in Shopify and reconnect its installation.');
        $now = now()->timestamp;

        return ['access_token' => $data['access_token'], 'refresh_token' => $data['refresh_token'], 'expires_at' => $now + (int) $data['expires_in'],
            'refresh_expires_at' => $now + (int) $data['refresh_token_expires_in']];
    }

    public function connect(string $sessionToken): void
    {
        $store = $this->pilotStore($this->signedShop($sessionToken));
        DB::transaction(function () use ($store, $sessionToken): void {
            $row = Operation::firstOrCreate(['uuid' => $this->key($store->shop_domain)], ['subject_id' => $store->id, 'kind' => 'evergrove_channel_install', 'connection_id' => null, 'status' => 'prepared', 'payload' => []]);
            $row = Operation::where('kind', 'evergrove_channel_install')->where('subject_id', $store->id)->lockForUpdate()->findOrFail($row->id);
            if ($row->status === 'connected' && $row->payload['expires_at'] > now()->timestamp + 60) {
                abort_unless($row->payload['tenant_id'] === $store->tenant_id, 403);
                if ($this->shopId($store->shop_domain, $row->payload['access_token']) === $row->payload['shop_id']) {
                    return;
                }
            }
            $tokens = $this->exchange($store, ['grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange', 'subject_token' => $sessionToken,
                'subject_token_type' => 'urn:ietf:params:oauth:token-type:id_token', 'requested_token_type' => 'urn:shopify:params:oauth:token-type:offline-access-token', 'expiring' => 1]);
            $shopId = $this->shopId($store->shop_domain, $tokens['access_token']);
            abort_unless($shopId, 423, 'Shopify could not confirm this installation.');
            $row->update(['status' => 'connected', 'payload' => [...$tokens, 'installed_at' => now()->timestamp,
                'tenant_id' => $store->tenant_id, 'maker_id' => (int) config('marketplace.shopify_channel_pilot.maker_id'), 'shop_id' => $shopId]]);
        });
    }

    private function shopId(string $domain, string $token): ?string
    {
        $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(3)->timeout(10)
            ->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post('https://'.$domain.'/admin/api/'.config('marketplace.api_version').'/graphql.json', ['query' => self::SHOP]);
        if (in_array($response->status(), [401, 403], true)) {
            return null;
        }
        $shop = $response->json('data.shop');
        $installation = $response->json('data.currentAppInstallation');
        abort_unless($response->successful() && ! $response->json('errors'), 502, 'Shopify could not verify the channel installation.');
        abort_unless(($shop['myshopifyDomain'] ?? null) === $domain && preg_match('~^gid://shopify/Shop/([1-9][0-9]*)$~D', (string) ($shop['id'] ?? ''), $match)
            && data_get($installation, 'app.apiKey') === config('evergrove_channel.client_id') && filled($installation['id'] ?? null), 423, 'Shopify could not confirm this installation.');

        return $match[1];
    }

    public function token(ShopifyStore $store): string
    {
        $expected = $this->pilotStore($store->shop_domain);
        abort_unless($store->id === $expected->id && $store->tenant_id === $expected->tenant_id, 403);

        return DB::transaction(function () use ($store): string {
            $row = Operation::where('uuid', $this->key($store->shop_domain))->where('kind', 'evergrove_channel_install')->where('subject_id', $store->id)->lockForUpdate()->first();
            abort_unless($row?->status === 'connected', 423, 'Install and connect the Evergrove Markets & Makers channel in Shopify.');
            $tokens = $row->payload;
            abort_unless($tokens['tenant_id'] === $store->tenant_id && $tokens['maker_id'] === (int) config('marketplace.shopify_channel_pilot.maker_id'), 403);
            if ($tokens['expires_at'] <= now()->timestamp + 60) {
                abort_unless($tokens['refresh_expires_at'] > now()->timestamp, 423, 'Open the channel in Shopify to renew the installation.');
                $next = $this->exchange($store, ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']]);
                $row->update(['payload' => $tokens = [...$tokens, ...$next]]);
            }

            return $tokens['access_token'];
        });
    }

    public function revoke(string $domain, string $shopId, int $triggeredAt, bool $redact): void
    {
        DB::transaction(function () use ($domain, $shopId, $triggeredAt, $redact): void {
            $row = Operation::where('uuid', $this->key($domain))->where('kind', 'evergrove_channel_install')->lockForUpdate()->first();
            if (! $row || $row->payload['shop_id'] !== $shopId || $row->payload['installed_at'] > $triggeredAt) {
                return;
            }
            // Timestamp and topic headers are outside the signed body. A replay from a prior installation must not clear a newer valid grant.
            if ($row->status === 'connected' && $row->payload['expires_at'] > now()->timestamp) {
                abort_if($this->shopId($domain, $row->payload['access_token']) === $shopId, 409, 'Shopify still reports an active channel installation.');
            }
            if (! $redact) {
                $row->update(['status' => 'revoked', 'payload' => array_intersect_key($row->payload, array_flip(['shop_id', 'installed_at', 'maker_id']))]);

                return;
            }
            $operations = Operation::where('subject_id', $row->payload['maker_id'])->whereIn('kind', ['shopify_channel_import', 'shopify_channel_pilot'])->lockForUpdate()->get();
            foreach ($operations as $operation) {
                if (($operation->payload['shop'] ?? null) !== $domain) {
                    continue;
                }
                if ($operation->kind === 'shopify_channel_pilot') {
                    // Keep only the opaque idempotency key so reinstalling cannot issue a second private test order.
                    $operation->update(['subject_id' => 0, 'kind' => 'redacted_pilot_receipt', 'status' => 'redacted', 'payload' => [], 'result' => null]);
                } else {
                    $operation->delete();
                }
            }
            $row->delete();
        });
    }
}
