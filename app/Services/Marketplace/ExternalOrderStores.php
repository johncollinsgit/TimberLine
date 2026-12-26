<?php

namespace App\Services\Marketplace;

use App\Models\IntegrationConnection;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class ExternalOrderStores
{
    public const BINDING = 'external_fulfillment_binding';

    public const DELIVERY = 'external_paid_order';

    public const WIX_STORES = '1380b703-ce81-ff05-f115-39571d94dfcd';

    public function key(Listing $listing): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:external-listing:'.$listing->maker_id.':'.$listing->id)->toString();
    }

    public function verifiedConnections(Maker $maker)
    {
        return IntegrationConnection::forTenantId($maker->tenant_id)->whereIn('provider', ['wix', 'squarespace'])
            ->where('status', IntegrationConnection::STATUS_CONNECTED)->get()->filter(fn ($connection) => $this->qualification($connection) !== null);
    }

    private function qualification(IntegrationConnection $connection): ?array
    {
        $data = config('marketplace.external_order_connections', [])[$connection->id] ?? [];

        return ($data['provider'] ?? null) === $connection->provider && ($data['account'] ?? null) === $connection->external_account_id
            && in_array($data['mode'] ?? null, ['test', 'live'], true) && filled($data['verification_receipt'] ?? null) ? $data : null;
    }

    private function token(IntegrationConnection $connection): string
    {
        if (! $connection->isExpired()) {
            return $connection->access_token;
        }

        return DB::transaction(function () use ($connection): string {
            $current = IntegrationConnection::forTenantId($connection->tenant_id)->where('external_account_id', $connection->external_account_id)
                ->where('provider', $connection->provider)->where('status', IntegrationConnection::STATUS_CONNECTED)->lockForUpdate()->findOrFail($connection->id);
            if (! $current->isExpired()) {
                return $current->access_token;
            }
            abort_unless($current->oauth_client_id && $current->oauth_client_secret, 423, 'Reconnect the original maker store.');
            $request = Http::withoutRedirecting()->acceptJson()->withUserAgent('Markets and Makers order fulfillment')->connectTimeout(4)->timeout(10);
            if ($current->provider === 'wix') {
                $response = $request->post('https://www.wixapis.com/oauth2/token', ['grant_type' => 'client_credentials', 'client_id' => $current->oauth_client_id,
                    'client_secret' => $current->oauth_client_secret, 'instance_id' => $current->external_account_secret]);
            } else {
                abort_unless(filled($current->refresh_token), 423, 'Reconnect Squarespace to renew this grant.');
                $response = $request->withBasicAuth($current->oauth_client_id, $current->oauth_client_secret)->asForm()->post('https://login.squarespace.com/api/1/login/oauth/provider/tokens',
                    ['grant_type' => 'refresh_token', 'refresh_token' => $current->refresh_token]);
            }
            abort_unless($response->successful() && filled($response->json('access_token')) && (int) $response->json('expires_in') > 0, 423, 'The maker store needs a renewed grant.');
            $current->update(['access_token' => $response->json('access_token'), 'refresh_token' => $response->json('refresh_token') ?? $current->refresh_token,
                'expires_at' => now()->addSeconds((int) $response->json('expires_in'))]);

            return $current->access_token;
        });
    }

    public function authorize(array $binding): PendingRequest
    {
        $connection = IntegrationConnection::forTenantId($binding['tenant'])->where('provider', $binding['provider'])->where('external_account_id', $binding['account'])
            ->where('status', IntegrationConnection::STATUS_CONNECTED)->findOrFail($binding['connection']);
        $qa = $this->qualification($connection);
        abort_unless($qa && $qa['mode'] === $binding['mode'] && $connection->access_token, 423, 'Reconnect the original maker store to resume order delivery.');
        $token = $this->token($connection);
        $request = Http::withoutRedirecting()->acceptJson()->connectTimeout(4)->timeout(10)->withUserAgent('Markets and Makers order fulfillment');
        if ($connection->provider === 'wix') {
            $request = $request->baseUrl('https://www.wixapis.com')->withHeaders(['Authorization' => $token]);
            $site = $request->get('/apps/v1/instance');
            $grants = $qa['order_permissions'] ?? [];
            abort_unless($site->successful() && $site->json('instance.instanceId') === $connection->external_account_secret && is_array($grants) && count($grants) > 0
                && ! array_diff($grants, $site->json('instance.permissions', [])), 423, 'Verify Wix Manage Orders and catalog access for this site.');
        } else {
            $request = $request->baseUrl('https://api.squarespace.com')->withToken($token);
            $site = $request->get('/1.0/authorization/website');
            abort_unless($site->successful() && ($site->json('id') ?? $site->json('websiteId')) === $connection->external_account_secret
                && in_array('website.orders', $connection->scopes ?? [], true), 423, 'Verify Squarespace order write access for this site.');
        }

        return $request;
    }

    public function bind(Maker $maker, Listing $listing, int $connectionId, string $product, string $variant, int $owner): void
    {
        abort_unless($maker->tenant_id && (int) $listing->maker_id === $maker->id && $listing->status === 'approved', 422);
        abort_if(SquarespaceStock::binding($listing), 422, 'Squarespace already manages stock for this item.');
        $connection = $this->verifiedConnections($maker)->firstWhere('id', $connectionId);
        abort_unless($connection, 423, 'A verified fulfillment connection is required.');
        $binding = ['listing' => $listing->id, 'maker' => $maker->id, 'tenant' => $maker->tenant_id, 'connection' => $connection->id, 'provider' => $connection->provider,
            'account' => $connection->external_account_id, 'product' => $product, 'variant' => $variant, 'mode' => $this->qualification($connection)['mode'],
            'identity' => $owner, 'consented_at' => now()->toISOString()];
        $this->verifyVariant($binding, $listing->price_cents, 1);
        Operation::updateOrCreate(['uuid' => $this->key($listing)], ['kind' => self::BINDING, 'subject_id' => $maker->id, 'status' => 'active', 'payload' => $binding]);
    }

    public function available(Listing $listing, int $quantity = 1): bool
    {
        try {
            $this->destination($listing, $quantity, null);

            return true;
        } catch (\Illuminate\Http\Client\ConnectionException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException|\Illuminate\Validation\ValidationException) {
            return false;
        }
    }

    public function destination(Listing $listing, int $quantity, ?bool $live): array
    {
        $record = Operation::where('uuid', $this->key($listing))->where('kind', self::BINDING)->first();
        if (! $record) {
            return [];
        }
        abort_if(SquarespaceStock::binding($listing), 423, 'Review the inventory source before sending orders to another store.');
        $binding = $record->payload;
        abort_unless($record->status === 'active' && $binding['maker'] === $listing->maker_id && $binding['tenant'] === $listing->maker->tenant_id
            && ($live === null || ($binding['mode'] === 'live') === $live) && (! app()->environment('production') || $binding['mode'] === 'live'), 423, 'This maker is reconnecting order fulfillment.');
        $this->verifyVariant($binding, $listing->price_cents, $quantity);

        return ['external_store' => $binding];
    }

    private function verifyVariant(array $binding, int $price, int $quantity): void
    {
        $api = $this->authorize($binding);
        $product = rawurlencode($binding['product']);
        $variant = $binding['variant'];
        if ($binding['provider'] === 'wix') {
            $response = $api->get('/stores/v3/products/'.$product, ['fields' => 'CURRENCY']);
            $item = $response->json('product', []);
            $row = collect(data_get($item, 'variantsInfo.variants', []))->firstWhere('id', $variant);
            abort_unless($response->successful() && ($item['id'] ?? '') === $binding['product'] && ($item['visible'] ?? false) && ($item['productType'] ?? '') === 'PHYSICAL'
                && ($row['visible'] ?? false) && data_get($row, 'inventoryStatus.inStock') === true && ($item['currency'] ?? '') === 'USD'
                && MarketplaceShopify::cents(data_get($row, 'price.actualPrice.amount')) === $price, 409, 'The Wix variant price or availability changed.');
            $inventory = $api->post('/stores/v3/inventory-items/search', ['search' => ['filter' => ['productId' => $binding['product'], 'variantId' => $variant]]]);
            abort_unless($inventory->successful() && collect($inventory->json('inventoryItems'))->contains(fn ($i) => ($i['variantId'] ?? '') === $variant
                && ($i['productId'] ?? '') === $binding['product'] && (($i['trackQuantity'] ?? null) === false && ($i['inStock'] ?? false)
                    || ($i['quantity'] ?? -1) >= $quantity)), 409, 'Wix could not confirm the available quantity.');

            return;
        }
        $response = $api->get('/v2/commerce/products/'.$product);
        $item = collect($response->json('products', []))->firstWhere('id', $binding['product']);
        $row = collect($item['variants'] ?? [])->firstWhere('id', $variant);
        $charged = ! empty($row['pricing']['onSale']) ? ($row['pricing']['salePrice'] ?? []) : ($row['pricing']['basePrice'] ?? []);
        abort_unless($response->successful() && ($item['id'] ?? '') === $binding['product'] && ($item['isVisible'] ?? false) && ($item['type'] ?? '') === 'PHYSICAL'
            && ($charged['currency'] ?? '') === 'USD' && MarketplaceShopify::cents($charged['value']) === $price
            && (data_get($row, 'stock.unlimited') === true || data_get($row, 'stock.quantity', -1) >= $quantity), 409, 'The Squarespace variant price or availability changed.');
    }
}
