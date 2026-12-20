<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\ShopifyStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ShopifySelectedCatalog
{
    public const FIELDS = 'legacyResourceId title selectedOptions { name value } sku price availableForSale sellableOnlineQuantity inventoryPolicy inventoryItem { legacyResourceId tracked requiresShipping measurement { weight { value unit } } } media(first: 1) { nodes { ... on MediaImage { image { url } } } } product { legacyResourceId title productType description(truncateAt: 2000) status onlineStoreUrl featuredMedia { ... on MediaImage { image { url } } } }';

    public function store(Maker $maker): ShopifyStore
    {
        abort_unless($maker->status === 'approved' && $maker->tenant_id, 403);
        $stores = ShopifyStore::forTenantId($maker->tenant_id)->where('store_role', 'retail')
            ->whereNotNull('installed_at')->whereNotNull('access_token')->limit(2)->get();
        abort_unless($stores->count() === 1, 409, 'Connect one retail Shopify store to this maker’s Everbranch workspace.');

        return $stores->first();
    }

    private function transport(ShopifyStore $store, string $query, array $variables): array
    {
        $domain = app(MakerVideoShopify::class)->shopDomain($store->shop_domain);
        $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(3)->timeout(7)
            ->withHeaders(['X-Shopify-Access-Token' => $store->access_token])
            ->post('https://'.$domain.'/admin/api/'.config('marketplace.api_version').'/graphql.json', ['query' => $query, 'variables' => $variables]);
        $data = $response->json('data');
        abort_unless($response->successful() && empty($response->json('errors')) && is_array($data), 503, 'Shopify could not verify the source catalog.');

        return $data;
    }

    private function request(ShopifyStore $store, string $query, array $variables): array
    {
        $data = $this->transport($store, $query, $variables);
        abort_unless(data_get($data, 'shop.myshopifyDomain') === $store->shop_domain, 503, 'Shopify returned a different source store.');
        abort_unless(data_get($data, 'shop.currencyCode') === 'USD', 422, 'Selected products currently support USD retail stores.');

        return $data;
    }

    /** Use the tenant's existing read grant. This is independent of the checkout channel. */
    public function locationStock(ShopifyStore $store, string $variant, string $location): array
    {
        $query = <<<'GRAPHQL'
query MarketplaceLocationStock($variant: ID!, $location: ID!) {
  shop { id myshopifyDomain currencyCode plan { partnerDevelopment } }
  currentAppInstallation { id accessScopes { handle } }
  productVariant(id: $variant) {
    id price availableForSale inventoryPolicy sellableOnlineQuantity
    product { id status onlineStoreUrl }
    inventoryItem {
      id tracked requiresShipping
      inventoryLevel(locationId: $location) {
        location { id isActive fulfillsOnlineOrders }
        quantities(names: ["available"]) { name quantity }
      }
    }
  }
}
GRAPHQL;

        return $this->request($store, $query, compact('variant', 'location'));
    }

    /** Replay the exact persisted adjustment, including its original comparison and key. */
    public function adjustLocation(ShopifyStore $store, array $variables): array
    {
        abort_if(DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0), 409);
        $query = <<<'GRAPHQL'
mutation MarketplaceStudioStock($input: InventoryAdjustQuantitiesInput!, $key: String!) {
  inventoryAdjustQuantities(input: $input) @idempotent(key: $key) {
    inventoryAdjustmentGroup {
      referenceDocumentUri
      changes { name delta quantityAfterChange item { id } location { id } }
    }
    userErrors { code }
  }
}
GRAPHQL;

        return $this->transport($store, $query, $variables)['inventoryAdjustQuantities'] ?? [];
    }

    private const BROWSE = <<<'GRAPHQL'
query SelectedCatalogBrowse($after: String, $groupsAfter: String, $groups: Boolean!, $id: ID!, $group: Boolean!) {
  shop { myshopifyDomain currencyCode }
  collections(first: 80, after: $groupsAfter, sortKey: TITLE) @include(if: $groups) {
    nodes { legacyResourceId title productsCount { count } image { url(transform: { maxWidth: 144, maxHeight: 144 }) } products(first: 1) { nodes { featuredMedia { ... on MediaImage { image { url(transform: { maxWidth: 144, maxHeight: 144 }) } } } } } }
    pageInfo { hasNextPage endCursor }
  }
  collection(id: $id) @include(if: $group) {
    legacyResourceId title products(first: 24, after: $after) { ...CatalogPage }
  }
  products(first: 24, after: $after, query: "published_status:published") @skip(if: $group) { ...CatalogPage }
}
fragment CatalogPage on ProductConnection {
  edges {
    cursor
    node {
      id legacyResourceId title status onlineStoreUrl variantsCount { count }
      featuredMedia { ... on MediaImage { image { url(transform: { maxWidth: 320, maxHeight: 320 }) } } }
      variants(first: 20) { nodes { legacyResourceId title price availableForSale } pageInfo { hasNextPage endCursor } }
    }
  }
  pageInfo { hasNextPage endCursor }
}
GRAPHQL;

    private const MORE_GROUPS = <<<'GRAPHQL'
query SelectedCatalogCollections($after: String!) {
 shop { myshopifyDomain currencyCode }
 collections(first: 80, after: $after, sortKey: TITLE) { nodes { legacyResourceId title productsCount { count } image { url(transform: { maxWidth: 144, maxHeight: 144 }) } products(first: 1) { nodes { featuredMedia { ... on MediaImage { image { url(transform: { maxWidth: 144, maxHeight: 144 }) } } } } } } pageInfo { hasNextPage endCursor } }
}
GRAPHQL;

    private const MORE_OPTIONS = <<<'GRAPHQL'
query SelectedCatalogOptions($product: ID!, $after: String!) {
  shop { myshopifyDomain currencyCode }
  product(id: $product) {
    id status onlineStoreUrl
    variants(first: 100, after: $after) { nodes { legacyResourceId title price availableForSale } pageInfo { hasNextPage endCursor } }
  }
}
GRAPHQL;

    public const COLLECTION_LIMIT = 800;

    private function collections(ShopifyStore $store, array $page): array
    {
        $groups = $seen = [];
        while ($page) {
            foreach ($page['nodes'] as $row) {
                $id = (string) $row['legacyResourceId'];
                $photo = collect([data_get($row, 'image.url'), data_get($row, 'products.nodes.0.featuredMedia.image.url')])
                    ->first(fn ($url) => is_string($url) && str_starts_with($url, 'https://cdn.shopify.com/'));
                $groups[$id] = [
                    'legacyResourceId' => $id, 'title' => $row['title'], 'productsCount' => $row['productsCount'] ?? null,
                    'photo' => $photo,
                ];
            }
            if (! $page['pageInfo']['hasNextPage']) {
                break;
            }
            $after = $page['pageInfo']['endCursor'];
            abort_if(! $after || isset($seen[$after]), 503);
            $seen[$after] = true;
            $page = $this->request($store, self::MORE_GROUPS, compact('after'))['collections'];
        }

        return array_values($groups);
    }

    private function options(ShopifyStore $store, array $product): array
    {
        $page = $product['variants'];
        $seen = $options = [];
        do {
            foreach ($page['nodes'] as $variant) {
                $options[(string) $variant['legacyResourceId']] = $variant;
            }
            if (! $page['pageInfo']['hasNextPage']) {
                break;
            }
            $after = $page['pageInfo']['endCursor'];
            abort_if(! $after || isset($seen[$after]) || count($options) >= self::COLLECTION_LIMIT, 503);
            $seen[$after] = true;
            $more = $this->request($store, self::MORE_OPTIONS, ['product' => $product['id'], 'after' => $after])['product'];
            abort_unless($more && $more['id'] === $product['id'] && $more['status'] === 'ACTIVE' && $more['onlineStoreUrl'], 409);
            $page = $more['variants'];
        } while (true);
        abort_unless(count($options) === $product['variantsCount']['count'], 409, 'Options changed in Shopify. Reload the collection.');

        return $options;
    }

    /** Page by product so a card never silently includes just the first page of sizes. */
    public function browse(ShopifyStore $store, ?string $cursor, ?string $collection = null, bool $withGroups = true): array
    {
        $variants = collect();
        $groups = $oversize = [];
        $title = null;
        $next = $cursor;
        $seen = [];
        for ($page = 0; $page < ($collection ? 12 : 1); $page++) {
            $data = $this->request($store, self::BROWSE, [
                'after' => $next, 'groups' => $withGroups && $page === 0, 'groupsAfter' => null,
                'group' => $collection !== null, 'id' => 'gid://shopify/Collection/'.($collection ?? '0'),
            ]);
            if ($page === 0 && $withGroups) {
                $groups = $this->collections($store, $data['collections'] ?? []);
            }
            if ($collection) {
                abort_unless((string) data_get($data, 'collection.legacyResourceId') === $collection, 404, 'Choose another collection.');
                $title = $data['collection']['title'];
            }
            $rows = $collection ? $data['collection']['products'] : $data['products'];
            foreach ($rows['edges'] as $edge) {
                $product = $edge['node'];
                if ($product['status'] === 'ACTIVE' && ! empty($product['onlineStoreUrl'])) {
                    $count = $product['variantsCount']['count'];
                    if ($count > self::COLLECTION_LIMIT) {
                        $oversize[] = $product['title'];
                    } elseif ($variants->count() + $count > self::COLLECTION_LIMIT) {
                        break 2;
                    } else {
                        $parent = \Illuminate\Support\Arr::except($product, ['variants']);
                        foreach ($this->options($store, $product) as $key => $variant) {
                            $variants->put($key, [...$variant, 'legacyResourceId' => (string) $key, 'product' => $parent]);
                        }
                    }
                }
                $next = $edge['cursor'];
            }
            $next = $rows['pageInfo']['hasNextPage'] ? $rows['pageInfo']['endCursor'] : null;
            if (! $next) {
                break;
            }
            abort_if(isset($seen[$next]), 503);
            $seen[$next] = true;
        }

        return compact('variants', 'groups', 'next', 'title', 'oversize');
    }

    public function reviewToken(Maker $maker, ShopifyStore $store, string $collection, array $ids): string
    {
        return \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
            'marketplace.catalog.v1', $maker->id, $store->id, $store->shop_domain, $collection, now()->addHour()->timestamp, array_map('strval', $ids),
        ], JSON_THROW_ON_ERROR));
    }

    /** A variant appearing in two selected collections is written once. */
    private function batches(Maker $maker, ShopifyStore $store, array $ids, array $tokens): array
    {
        $remaining = array_fill_keys($ids, true);
        $batches = [];
        foreach ($tokens as $token) {
            try {
                $review = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
                if (($review[0] ?? '') !== 'marketplace.catalog.v1') {
                    break;
                }
                [, $owner, $source, $domain, $group, $until, $seen] = $review;
                if ($maker->id !== $owner || $store->id !== $source || $store->shop_domain !== $domain || $until <= now()->timestamp) {
                    break;
                }
                foreach ($seen as $variant) {
                    if (isset($remaining[$variant])) {
                        $batches[$group][] = $variant;
                        unset($remaining[$variant]);
                    }
                }
            } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) {
                break;
            }
        }
        if ($remaining) {
            throw \Illuminate\Validation\ValidationException::withMessages(['variants' => 'Refresh the collections and review your choices again. Nothing was shared.']);
        }

        return $batches;
    }

    public const TOPICS = ['PRODUCTS_UPDATE', 'PRODUCTS_DELETE', 'INVENTORY_LEVELS_UPDATE', 'INVENTORY_LEVELS_CONNECT', 'INVENTORY_LEVELS_DISCONNECT'];

    public const HOOKS = 'query SelectedCatalogHooks($uri: String!, $topics: [WebhookSubscriptionTopic!]!) { shop { myshopifyDomain currencyCode } webhookSubscriptions(first: 100, topics: $topics, uri: $uri) { nodes { uri topic } pageInfo { hasNextPage } } }';

    public const ADD_HOOK = 'mutation SelectedCatalogAddHook($topic: WebhookSubscriptionTopic!, $hook: WebhookSubscriptionInput!) { webhookSubscriptionCreate(topic: $topic, webhookSubscription: $hook) { webhookSubscription { uri topic } userErrors { field message } } }';

    public function enableUpdates(Maker $maker): void
    {
        DB::transaction(function () use ($maker): void {
            $store = $this->store($maker);
            $store = ShopifyStore::forTenantId($maker->tenant_id)->lockForUpdate()->findOrFail($store->id);
            abort_unless(ChannelVariant::where('maker_id', $maker->id)->where('shopify_store_id', $store->id)->where('shop_domain', $store->shop_domain)->exists(), 409, 'Select a variant first.');
            abort_unless(filled(config('services.shopify.stores.'.$store->store_key.'.client_secret')), 409, 'This store needs a configured webhook signing secret.');
            $uri = rtrim((string) config('app.url'), '/').route('marketplace.selected-catalog.webhook', [], false);
            abort_unless(str_starts_with($uri, 'https://'), 409, 'Configure the HTTPS webhook origin.');
            $existing = $this->request($store, self::HOOKS, ['uri' => $uri, 'topics' => self::TOPICS])['webhookSubscriptions'];
            abort_unless($existing['pageInfo']['hasNextPage'] === false, 409, 'Review existing store subscriptions.');
            $topics = collect($existing['nodes'])->where('uri', $uri)->pluck('topic')->all();
            foreach (array_diff(self::TOPICS, $topics) as $topic) {
                $fields = [str_starts_with($topic, 'PRODUCTS_') ? 'id' : 'inventory_item_id'];
                if (str_ends_with($topic, '_UPDATE')) {
                    $fields[] = 'updated_at';
                }
                $result = $this->transport($store, self::ADD_HOOK, ['topic' => $topic, 'hook' => ['uri' => $uri, 'format' => 'JSON', 'includeFields' => $fields]]);
                $hook = data_get($result, 'webhookSubscriptionCreate.webhookSubscription');
                abort_unless(empty(data_get($result, 'webhookSubscriptionCreate.userErrors')) && ($hook['topic'] ?? null) === $topic && ($hook['uri'] ?? null) === $uri,
                    409, 'Shopify has not confirmed all subscriptions. Recheck the connection to resume.');
            }
        });
    }

    private function variant(ShopifyStore $store, string $id): ?array
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', $id), 422);
        $query = 'query SelectedCatalogVariant($id: ID!) { shop { myshopifyDomain currencyCode primaryDomain { host } } productVariant(id: $id) { '.self::FIELDS.StorePhotos::DETAIL.' } }';
        $data = $this->request($store, $query, ['id' => 'gid://shopify/ProductVariant/'.$id]);
        abort_unless(array_key_exists('productVariant', $data), 503);

        return $this->snapshot($store, $id, $data['productVariant'], $data['shop']);
    }

    private function snapshot(ShopifyStore $store, string $id, ?array $node, array $shop): ?array
    {
        if ($node === null || $node['product']['status'] !== 'ACTIVE' || ! $node['product']['onlineStoreUrl']) {
            return null;
        }
        $product = $node['product'];
        $item = $node['inventoryItem'];
        abort_unless((string) $node['legacyResourceId'] === $id && preg_match('/^[1-9][0-9]{0,19}$/D', (string) $item['legacyResourceId'])
            && preg_match('/^[1-9][0-9]{0,19}$/D', (string) $product['legacyResourceId']), 503);
        $url = parse_url($product['onlineStoreUrl']);
        $hosts = [$store->shop_domain, data_get($shop, 'primaryDomain.host')];
        if (($url['scheme'] ?? null) !== 'https' || ! in_array($url['host'] ?? '', $hosts, true)
            || ! preg_match('~^/(?:[a-zA-Z-]{2,10}/)?products/[a-zA-Z0-9%_-]+$~D', $url['path'] ?? '')) {
            return null;
        }
        $quantity = $item['tracked'] && is_int($node['sellableOnlineQuantity']) ? max(0, $node['sellableOnlineQuantity']) : null;
        $available = $node['availableForSale'] && (! $item['tracked'] || $node['inventoryPolicy'] === 'CONTINUE' || ($quantity ?? 0) > 0);

        return ['product_id' => (string) $product['legacyResourceId'], 'inventory_item_id' => (string) $item['legacyResourceId'],
            'title' => $product['title'], 'visible' => true, 'snapshot' => ['weight_oz' => MakerShippingSetup::shopifyWeight($node), 'physical' => $item['requiresShipping'] ?? null,
                'option' => $node['title'], 'options' => $node['selectedOptions'] ?? [],
                'category' => $product['productType'] ?? null, 'description' => $product['description'] ?? null,
                ...StorePhotos::snapshot($node, $product, $hosts),
                'price_cents' => MarketplaceShopify::cents($node['price']), 'available' => (bool) $available,
                'seller_reference' => ChannelVariant::sealedReference($node),
                'url' => 'https://'.$url['host'].$url['path'].'?variant='.$id]];
    }

    public function shareChecked(Maker $maker, string $domain, array $ids, array $reviews = [], ?string $expected = null): void
    {
        $store = $this->store($maker);
        abort_unless($store->shop_domain === $domain && count($ids) > 0 && count($ids) <= ($reviews ? self::COLLECTION_LIMIT : 24), 409);
        $batches = $reviews ? $this->batches($maker, $store, $ids, $reviews) : ['catalog' => $ids];
        if ($expected && ! isset($batches[$expected])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['variants' => 'Review this collection again.']);
        }
        $query = 'query SelectedCatalogChoices($ids: [ID!]!, $collection: ID!, $group: Boolean!) { shop { myshopifyDomain currencyCode primaryDomain { host } } nodes(ids: $ids) { ... on ProductVariant { '.self::FIELDS.' product { inCollection(id: $collection) @include(if: $group) } } } }';
        $items = [];
        // Recheck the exact options. A change in any batch cancels the whole selection.
        foreach ($batches as $group => $options) {
            $collection = $group === 'catalog' ? null : (string) $group;
            foreach (array_chunk($options, 40) as $batch) {
                $data = $this->request($store, $query, [
                    'ids' => array_map(fn ($id) => 'gid://shopify/ProductVariant/'.$id, $batch),
                    'collection' => 'gid://shopify/Collection/'.($collection ?? '0'), 'group' => $collection !== null,
                ]);
                abort_unless(count($data['nodes'] ?? []) === count($batch), 503);
                foreach ($batch as $index => $id) {
                    $item = $this->snapshot($store, $id, $data['nodes'][$index], $data['shop']);
                    if (! $item || ($collection && data_get($data['nodes'][$index], 'product.inCollection') !== true)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['variants' => 'A product changed in Shopify. Refresh and choose again. Nothing was shared.']);
                    }
                    $items[$id] = $item;
                }
            }
        }

        DB::transaction(function () use ($items, $maker, $store, $domain) {
            $current = Maker::whereStatus('approved')->where('tenant_id', $store->tenant_id)->lockForUpdate()->findOrFail($maker->id);
            ShopifyStore::forTenantId($current->tenant_id)->where('store_role', 'retail')->where('shop_domain', $domain)
                ->whereNotNull('installed_at')->whereNotNull('access_token')->lockForUpdate()->findOrFail($store->id);
            foreach ($items as $id => $snapshot) {
                $row = ChannelVariant::lockForUpdate()->firstOrNew(['shopify_store_id' => $store->id, 'variant_id' => (string) $id]);
                if ($row->exists) {
                    abort_unless((int) $row->maker_id === $current->id && $row->shop_domain === $domain, 409);

                    continue;
                }
                $row->fill([...$snapshot, 'maker_id' => $current->id, 'shop_domain' => $domain, 'checked_at' => now()])->save();
            }
        }, 3);
    }

    public function select(Maker $maker, string $id): ChannelVariant
    {
        return DB::transaction(function () use ($maker, $id): ChannelVariant {
            $store = $this->store($maker);
            $store = ShopifyStore::forTenantId($maker->tenant_id)->lockForUpdate()->findOrFail($store->id);
            $row = ChannelVariant::lockForUpdate()->firstOrNew(['shopify_store_id' => $store->id, 'variant_id' => $id]);
            abort_if($row->exists && ((int) $row->maker_id !== $maker->id || $row->shop_domain !== $store->shop_domain), 409);
            $snapshot = $this->variant($store, $id);
            abort_unless($snapshot, 422, 'Choose a published variant from this retail store.');
            $row->fill([...$snapshot, 'maker_id' => $maker->id, 'shop_domain' => $store->shop_domain, 'checked_at' => now()])->save();

            return $row;
        });
    }

    public function refresh(int $id): void
    {
        $selection = ChannelVariant::find($id);
        if ($selection?->channel_installation_id) {
            app(DirectShopifyCatalog::class)->refresh($selection);

            return;
        }
        // Serialize provider reads for this selection. An older webhook cannot overwrite a newer read.
        DB::transaction(function () use ($id): void {
            $row = ChannelVariant::with(['maker', 'shop'])->lockForUpdate()->find($id);
            if (! $row) {
                return;
            }
            $store = $row->shop;
            $snapshot = null;
            if ($row->maker?->status === 'approved' && $store && $store->tenant_id === $row->maker->tenant_id
                && $store->shop_domain === $row->shop_domain && $store->installed_at && $store->store_role === 'retail' && filled($store->access_token)) {
                $snapshot = $this->variant($store, $row->variant_id);
            }
            $row->fill([...($snapshot ?? ['visible' => false, 'title' => null, 'snapshot' => null]), 'checked_at' => now()])->save();
        });
    }
}
