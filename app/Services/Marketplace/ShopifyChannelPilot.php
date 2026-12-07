<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Order;
use App\Models\ShopifyStore;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class ShopifyChannelPilot
{
    public const CATALOG = <<<'GRAPHQL'
query MarketplacePilotCatalog($id: ID!) {
  shop { myshopifyDomain currencyCode }
  productVariant(id: $id) { id sku title price product { title status updatedAt } }
}
GRAPHQL;

    public const GRANT = <<<'GRAPHQL'
query MarketplacePilotGrant {
  shop { myshopifyDomain }
  currentAppInstallation { accessScopes { handle } }
  orderAttributionDefinitions(first: 100) { nodes { handle displayName } pageInfo { hasNextPage } }
}
GRAPHQL;

    public const ORDER_FIELDS = 'id name test cancelledAt sourceIdentifier displayFinancialStatus displayFulfillmentStatus attribution { handle } totalPriceSet { shopMoney { amount currencyCode } } lineItems(first: 2) { nodes { quantity variant { id } } pageInfo { hasNextPage } }';

    public static function configured(Maker $maker): bool
    {
        return $maker->status === 'approved' && $maker->tenant_id
            && (int) $maker->id === (int) config('marketplace.shopify_channel_pilot.maker_id')
            && filled(config('marketplace.shopify_channel_pilot.shop'))
            && filled(config('marketplace.shopify_channel_pilot.sku'))
            && preg_match('/^[1-9][0-9]{0,18}$/D', (string) config('marketplace.shopify_channel_pilot.variant_id'));
    }

    public function store(Maker $maker): ShopifyStore
    {
        abort_unless(self::configured($maker), 404);
        $shop = (string) config('marketplace.shopify_channel_pilot.shop');
        abort_unless(preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $shop), 422);

        return ShopifyStore::query()->forTenantId($maker->tenant_id)->where('shop_domain', $shop)
            ->where('store_key', 'retail')->where('store_role', 'retail')->whereNotNull('installed_at')->firstOrFail();
    }

    private function reference(Maker $maker, ShopifyStore $store): string
    {
        // One handoff per authorized maker and retail installation, even if the variant selection changes.
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:private-shopify-pilot:'.$maker->id.':'.$store->id.':'.$store->shop_domain)->toString();
    }

    public function receipt(Maker $maker, ShopifyStore $store): ?Operation
    {
        return Operation::where('uuid', $this->reference($maker, $store))->where('kind', 'shopify_channel_pilot')
            ->where('subject_id', $maker->id)->first();
    }

    public function catalog(ShopifyStore $store): array
    {
        $id = 'gid://shopify/ProductVariant/'.config('marketplace.shopify_channel_pilot.variant_id');
        $data = $this->request($store, self::CATALOG, ['id' => $id], false);
        $variant = $data['productVariant'] ?? null;
        abort_unless(($variant['id'] ?? null) === $id && ($variant['sku'] ?? null) === config('marketplace.shopify_channel_pilot.sku')
            && data_get($data, 'shop.currencyCode') === 'USD' && data_get($variant, 'product.status') === 'DRAFT', 409, 'The selected private draft SKU is no longer available for this pilot.');

        return ['id' => $id, 'sku' => $variant['sku'], 'title' => $variant['product']['title'], 'variant' => $variant['title'],
            'price_cents' => MarketplaceShopify::cents((string) $variant['price']), 'updated_at' => $variant['product']['updatedAt']];
    }

    public function imported(Maker $maker, ShopifyStore $store): ?Operation
    {
        return Operation::where('uuid', Uuid::uuid5(Uuid::NAMESPACE_URL, $this->reference($maker, $store).':catalog:'.config('marketplace.shopify_channel_pilot.variant_id'))->toString())
            ->where('kind', 'shopify_channel_import')->where('subject_id', $maker->id)->first();
    }

    public function import(Maker $maker, ShopifyStore $store, int $identityId): void
    {
        $variant = $this->catalog($store);
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, $this->reference($maker, $store).':catalog:'.config('marketplace.shopify_channel_pilot.variant_id'));
        Operation::firstOrCreate(['uuid' => $key->toString()], ['kind' => 'shopify_channel_import', 'subject_id' => $maker->id, 'connection_id' => null,
            'status' => 'completed', 'payload' => ['shop' => $store->shop_domain, 'identity_id' => $identityId, 'variant' => $variant]]);
    }

    private function request(ShopifyStore $store, string $query, array $variables, bool $channel): array
    {
        $token = $channel ? config('marketplace.shopify_channel_pilot.channel_token') : $store->access_token;
        abort_unless(filled($token), 423, 'The Shopify installation for this operation is not connected.');
        $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(3)->timeout(12)
            ->withHeaders(['X-Shopify-Access-Token' => $token])->post('https://'.$store->shop_domain.'/admin/api/'.config('marketplace.api_version').'/graphql.json',
                ['query' => $query, 'variables' => $variables ?: (object) []]);
        $data = $response->json('data');
        abort_unless($response->successful() && ! $response->json('errors') && is_array($data)
            && data_get($data, 'shop.myshopifyDomain') === $store->shop_domain, 502, 'Shopify could not verify the requested retail-store operation.');

        return $data;
    }

    private function grant(ShopifyStore $store): string
    {
        $handle = config('marketplace.shopify_channel_pilot.attribution');
        $data = $this->request($store, self::GRANT, [], true);
        $scopes = collect(data_get($data, 'currentAppInstallation.accessScopes', []))->pluck('handle');
        $approved = collect(data_get($data, 'orderAttributionDefinitions.nodes', []))->firstWhere('handle', $handle);
        abort_unless(is_string($handle) && $handle !== '' && ($approved['displayName'] ?? null) === 'Markets & Makers'
            && $scopes->contains('write_orders') && ($scopes->contains('read_products') || $scopes->contains('write_products')),
            423, 'Connect the approved Markets & Makers sales channel with order and product permissions.');

        return $handle;
    }

    public function handoff(Maker $maker, int $identityId): Operation
    {
        $store = $this->store($maker);
        $reference = $this->reference($maker, $store);
        $operation = $this->receipt($maker, $store);
        if ($operation?->status === 'completed') {
            return $operation;
        }
        if (! $operation) {
            abort_unless($this->imported($maker, $store), 409, 'Import the approved private SKU first.');
            abort_unless(config('marketplace.shopify_channel_pilot.order_enabled'), 423, 'Pilot order creation is disabled.');
        }
        $handle = $this->grant($store);
        if (! $operation) {
            $variant = $this->catalog($store);
            abort_unless($variant['price_cents'] === 0, 422, 'The selected private SKU must have a zero price.');
            $operation = Operation::firstOrCreate(['uuid' => $reference], ['kind' => 'shopify_channel_pilot', 'subject_id' => $maker->id,
                'connection_id' => null, 'status' => 'prepared', 'payload' => ['maker_id' => $maker->id, 'tenant_id' => $maker->tenant_id, 'store_id' => $store->id,
                    'shop' => $store->shop_domain, 'identity_id' => $identityId, 'variant' => $variant, 'handle' => $handle]]);
        }
        $terms = $operation->payload;
        abort_unless($operation->kind === 'shopify_channel_pilot' && $operation->subject_id == $maker->id && $terms['shop'] === $store->shop_domain
            && $terms['store_id'] === $store->id && $terms['tenant_id'] === $maker->tenant_id && $terms['handle'] === $handle, 409);
        $lookup = 'query MarketplacePilotRecover($query: String!) { shop { myshopifyDomain } orders(first: 2, query: $query) { nodes { '.self::ORDER_FIELDS.' } pageInfo { hasNextPage } } }';
        $result = $this->request($store, $lookup, ['query' => 'source_identifier:'.$reference], true);
        $matches = data_get($result, 'orders.nodes');
        abort_unless(is_array($matches) && count($matches) <= 1 && data_get($result, 'orders.pageInfo.hasNextPage') === false, 409, 'The original Shopify order needs review.');
        if ($matches === []) {
            abort_unless(config('marketplace.shopify_channel_pilot.order_enabled') && $operation->status === 'prepared', 409, 'Waiting for the original Shopify result. Refresh to reconcile it.');
            $latest = $this->catalog($store);
            abort_unless($latest['id'] === $terms['variant']['id'] && $latest['price_cents'] === 0, 409, 'The selected private SKU changed.');
            abort_unless(Operation::whereKey($operation->id)->where('status', 'prepared')->update(['status' => 'sending']) === 1, 409);
            // A lost response remains in sending. Recovery only reads the provider; no blind create retry.
            $order = ['test' => true, 'currency' => 'USD', 'financialStatus' => 'PAID', 'sourceIdentifier' => $reference, 'sourceName' => $handle,
                'tags' => ['markets-and-makers-private-pilot'], 'note' => 'Private $0 test. Do not fulfill.',
                'lineItems' => [['variantId' => $latest['id'], 'quantity' => 1, 'priceSet' => ['shopMoney' => ['amount' => '0.00', 'currencyCode' => 'USD']]]]];
            $mutation = 'mutation MarketplacePilotCreate($order: OrderCreateOrderInput!, $options: OrderCreateOptionsInput!) { orderCreate(order: $order, options: $options) { order { '.self::ORDER_FIELDS.' } userErrors { field message } } }';
            // A mutation cannot contain the shop query field. The recovery read verifies shop and result.
            $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(3)->timeout(12)
                ->withHeaders(['X-Shopify-Access-Token' => config('marketplace.shopify_channel_pilot.channel_token')])
                ->post('https://'.$store->shop_domain.'/admin/api/'.config('marketplace.api_version').'/graphql.json', ['query' => $mutation,
                    'variables' => ['order' => $order, 'options' => ['inventoryBehaviour' => 'BYPASS', 'sendReceipt' => false, 'sendFulfillmentReceipt' => false]]]);
            abort_unless($response->successful() && ! $response->json('errors') && ! $response->json('data.orderCreate.userErrors') && is_array($response->json('data.orderCreate.order')),
                409, 'Shopify has not confirmed the pilot order. Reconcile the original request.');
            $matches = [$response->json('data.orderCreate.order')];
        }
        $order = $matches[0];
        $items = data_get($order, 'lineItems.nodes');
        abort_unless(preg_match('~^gid://shopify/Order/[1-9][0-9]*$~D', $order['id'] ?? '') && $order['sourceIdentifier'] === $reference
            && ($order['test'] ?? null) === true && empty($order['cancelledAt']) && $order['displayFinancialStatus'] === 'PAID' && $order['displayFulfillmentStatus'] === 'UNFULFILLED'
            && data_get($order, 'attribution.handle') === $handle && data_get($order, 'totalPriceSet.shopMoney.currencyCode') === 'USD'
            && preg_match('/^0(?:\.0+)?$/D', (string) data_get($order, 'totalPriceSet.shopMoney.amount')) && data_get($order, 'lineItems.pageInfo.hasNextPage') === false
            && is_array($items) && count($items) === 1 && $items[0]['quantity'] === 1 && data_get($items[0], 'variant.id') === $terms['variant']['id'], 409, 'The Shopify order differs from the approved test.');
        $operation->update(['status' => 'completed', 'result' => ['order_gid' => $order['id'], 'name' => $order['name']]]);

        return $operation;
    }

    public function shippingImported(Maker $maker, ShopifyStore $store, ?Operation $operation): bool
    {
        return $operation?->status === 'completed' && Order::query()->forTenantId($maker->tenant_id)
            ->where('shopify_store', $store->store_key)->where('shopify_order_id', str_replace('gid://shopify/Order/', '', $operation->result['order_gid']))->exists();
    }
}
