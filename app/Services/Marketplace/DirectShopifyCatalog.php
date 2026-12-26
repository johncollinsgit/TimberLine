<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DirectShopifyCatalog
{
    public const MEASUREMENTS = ' sku sellableOnlineQuantity inventoryItem { tracked requiresShipping measurement { weight { value unit } } }';

    private const VARIANT = 'legacyResourceId title selectedOptions { name value } price availableForSale'.self::MEASUREMENTS.' media(first:1) { nodes { ... on MediaImage { image { url } } } }';

    private const PRODUCT = 'id legacyResourceId updatedAt title productType collections(first:10) { nodes { id title image { url(transform: { maxWidth: 144, maxHeight: 144 }) } } pageInfo { hasNextPage endCursor } } description(truncateAt: 2000) status publishedOnPublication(publicationId:$pub) featuredMedia { ... on MediaImage { image { url } } }';

    public const PAGE = 'query DirectChannelProducts($pub:ID!,$after:String) { shop { myshopifyDomain currencyCode } currentAppInstallation { app { id } accessScopes { handle } } publication(id:$pub) { id products(first:6,after:$after) { nodes { '.self::PRODUCT.' variants(first:20) { nodes { '.self::VARIANT.' } pageInfo { hasNextPage endCursor } } } pageInfo { hasNextPage endCursor } } } }';

    public const COLLECTIONS = 'query DirectChannelCollections($id:ID!,$after:String!) { product(id:$id) { id collections(first:100,after:$after) { nodes { id title image { url(transform: { maxWidth: 144, maxHeight: 144 }) } } pageInfo { hasNextPage endCursor } } } }';

    public const OPTIONS = 'query DirectChannelOptions($pub:ID!,$id:ID!,$after:String!) { product(id:$id) { '.self::PRODUCT.' variants(first:100,after:$after) { nodes { '.self::VARIANT.' } pageInfo { hasNextPage endCursor } } } }';

    public const ONE = 'query DirectChannelVariant($pub:ID!,$id:ID!) { shop { myshopifyDomain currencyCode } productVariant(id:$id) { '.self::VARIANT.StorePhotos::DETAIL.' product { '.self::PRODUCT.' } } }';

    public function __construct(private MarketplaceHostedShopify $api) {}

    public function sync(int $id): void
    {
        Cache::lock('mm-direct-catalog-'.$id, 300)->block(5, function () use ($id): void {
            $installation = Operation::where('kind', 'mm_direct_store_install')->whereIn('status', ['preview', 'connected'])->find($id);
            if (! $installation) {
                return;
            }
            $domain = $installation->payload['domain'];
            $private = $installation->status === 'preview';
            $settings = $private ? app(EvergroveChannelInstallation::class)->previewSettings($installation) : $this->api->settings($domain);
            if (! ($settings['enabled'] ?? false) || ($settings['installation_id'] ?? null) !== $installation->id) {
                return;
            }
            $pub = $settings['publication_gid'];
            $cursor = null;
            $seen = [];
            $feedback = null;
            do {
                $data = $this->api->graph($domain, $settings, self::PAGE, ['pub' => $pub, 'after' => $cursor]);
                abort_unless(data_get($data, 'shop.myshopifyDomain') === $domain && data_get($data, 'shop.currencyCode') === 'USD' && data_get($data, 'publication.id') === $pub, 503);
                if (! $private && $cursor === null) {
                    $feedback = ShopifyProductFeedback::forPublication($installation, $settings, $data['currentAppInstallation'] ?? []);
                }
                $page = $data['publication']['products'];
                foreach ($page['nodes'] as $product) {
                    $visited = [];
                    $productId = $product['id'];
                    $version = $product['updatedAt'] ?? null;
                    $available = $badPrice = false;
                    $memberships = null;
                    while ($product && $product['status'] === 'ACTIVE' && $product['publishedOnPublication'] === true) {
                        $memberships ??= $this->memberships($domain, $settings, $product);
                        foreach ($product['variants']['nodes'] as $variant) {
                            try {
                                $this->save($installation, $domain, $product, $variant, $memberships);
                            } catch (ValidationException $e) {
                                if (! $feedback || ! isset($e->errors()['money'])) {
                                    throw $e;
                                }
                                // A malformed price must not keep a stale option for sale or block other products.
                                $badPrice = true;

                                continue;
                            }
                            $available = $available || $variant['availableForSale'];
                            $seen[(string) $variant['legacyResourceId']] = true;
                        }
                        $after = $this->next($product['variants']);
                        if ($after === null) {
                            $feedback?->assess($productId, $version, $available, $badPrice);
                            break;
                        }
                        abort_if(isset($visited[$after]), 503);
                        $visited[$after] = true;
                        $product = $this->api->graph($domain, $settings, self::OPTIONS, ['pub' => $pub, 'id' => $productId, 'after' => $after])['product'];
                        abort_if($product && $product['id'] !== $productId, 503);
                        abort_if($feedback && $product && ($product['updatedAt'] ?? null) !== $version, 503);
                    }
                }
                $cursor = $this->next($page);
            } while ($cursor !== null);
            // Withdraw missing variants only after Shopify returned the complete publication.
            ChannelVariant::where('channel_installation_id', $id)->whereNotNull('snapshot')->select('id', 'variant_id')->chunkById(200, function ($rows) use ($seen): void {
                $removed = $rows->reject(fn ($row) => isset($seen[$row->variant_id]))->pluck('id');
                ChannelVariant::whereKey($removed)->update(['visible' => false, 'snapshot' => null, 'checked_at' => now()]);
            });
            if ($private && ($installation->payload['catalog_pending'] ?? false)) {
                DB::transaction(function () use ($installation) {
                    $row = Operation::where('status', 'preview')->lockForUpdate()->find($installation->id);
                    if ($row && HostedShopPay::binding($installation) === HostedShopPay::binding($row)) {
                        $row->update(['payload' => [...$row->payload, 'catalog_pending' => false]]);
                    }
                });
            }
            $feedback?->publish($this->api);
        });
    }

    public function refresh(ChannelVariant $row): void
    {
        Cache::lock('mm-direct-catalog-'.$row->channel_installation_id, 300)->block(5, function () use ($row): void {
            $settings = $this->api->settings($row->shop_domain);
            $installation = Operation::where('kind', 'mm_direct_store_install')->where('status', 'connected')->where('subject_id', $row->maker_id)->find($row->channel_installation_id);
            if (! $installation || ! ($settings['enabled'] ?? false) || $settings['installation_id'] !== $installation->id) {
                return;
            }
            $data = $this->api->graph($row->shop_domain, $settings, self::ONE, ['pub' => $settings['publication_gid'], 'id' => 'gid://shopify/ProductVariant/'.$row->variant_id]);
            abort_unless(data_get($data, 'shop.myshopifyDomain') === $row->shop_domain && data_get($data, 'shop.currencyCode') === 'USD' && array_key_exists('productVariant', $data), 503);
            $v = $data['productVariant'];
            if ($v && $v['product']['status'] === 'ACTIVE' && $v['product']['publishedOnPublication'] === true) {
                abort_unless((string) $v['legacyResourceId'] === $row->variant_id, 503);
                $this->save($installation, $row->shop_domain, $v['product'], $v, $this->memberships($row->shop_domain, $settings, $v['product']));
            } else {
                $row->update(['visible' => false, 'snapshot' => null, 'checked_at' => now()]);
            }
        });
    }

    private function next(array $page): ?string
    {
        if ($page['pageInfo']['hasNextPage'] === false) {
            return null;
        }
        $cursor = $page['pageInfo']['endCursor'];
        abort_unless(is_string($cursor) && $cursor !== '', 503);

        return $cursor;
    }

    private function memberships(string $domain, array $settings, array $product): array
    {
        $groups = $covers = [];
        $page = $product['collections'] ?? null;
        $seen = [];
        while ($page) {
            foreach ($page['nodes'] as $collection) {
                $title = trim($collection['title']);
                if ($title !== '' && preg_match('~^gid://shopify/Collection/([1-9][0-9]*)$~D', $collection['id'], $match)) {
                    $key = 'shopify-'.$match[1];
                    $groups[$key] = $title;
                    $url = data_get($collection, 'image.url');
                    if (is_string($url) && str_starts_with($url, 'https://cdn.shopify.com/')) {
                        $covers[$key] = $url;
                    }
                }
            }
            if (! ($page['pageInfo']['hasNextPage'] ?? false)) {
                break;
            }
            $after = $this->next($page);
            abort_if(isset($seen[$after]), 503);
            $seen[$after] = true;
            $next = $this->api->graph($domain, $settings, self::COLLECTIONS, ['id' => $product['id'], 'after' => $after])['product'];
            abort_unless(($next['id'] ?? null) === $product['id'] && isset($next['collections']['nodes']), 503);
            $page = $next['collections'];
        }
        ksort($groups);

        return compact('groups', 'covers');
    }

    private function save(Operation $install, string $domain, array $product, array $variant, array $memberships): void
    {
        DB::transaction(function () use ($install, $domain, $variant, $product, $memberships) {
            // Re-read consent after the provider request. Late responses must respect withdrawal and new exclusions.
            $current = Operation::where('kind', 'mm_direct_store_install')->where('subject_id', $install->subject_id)
                ->where('status', $install->status)->lockForUpdate()->find($install->id);
            if (! $current || $current->payload['domain'] !== $domain || $current->payload['publication_gid'] !== $install->payload['publication_gid']
                || ($current->status === 'preview' && ! EvergroveChannelInstallation::previewAllowed($current))
                || ($current->payload['installed_at'] ?? null) !== ($install->payload['installed_at'] ?? null)) {
                return;
            }
            $id = (string) $variant['legacyResourceId'];
            $row = ChannelVariant::firstOrNew(['channel_installation_id' => $install->id, 'variant_id' => $id]);
            $scope = $current->payload['catalog_scope'] ?? null;
            // Preserve previously shared options from older installs, never auto-publish a new one.
            $visible = $scope === null ? ($row->visible && (int) $row->maker_id === (int) $current->subject_id)
                : ($scope['future'] ? ! in_array($id, $scope['exclude'], true) : in_array($id, $scope['include'], true));
            $row->fill([
                'shop_domain' => $domain, 'maker_id' => $install->subject_id, 'product_id' => (string) $product['legacyResourceId'],
                'title' => $product['title'], 'visible' => $current->status === 'connected' && $visible, 'checked_at' => now(), 'snapshot' => [
                    'option' => $variant['title'], 'options' => $variant['selectedOptions'] ?? [],
                    'description' => $product['description'] ?? null, 'category' => $product['productType'] ?? null,
                    'price_cents' => MarketplaceShopify::cents($variant['price']),
                    'weight_oz' => MakerShippingSetup::shopifyWeight($variant), 'physical' => $variant['inventoryItem']['requiresShipping'] ?? null,
                    'available' => (bool) $variant['availableForSale'], 'url' => null,
                    ...StorePhotos::snapshot($variant, $product, [$domain]),
                    'seller_reference' => ChannelVariant::sealedReference($variant, $memberships['groups'], $memberships['covers']),
                ],
            ])->save();
        });
    }

    public function connections(Maker $maker, ?int $ownerId = null)
    {
        $stores = Operation::where('kind', 'mm_direct_store_install')->where('subject_id', $maker->id);
        if ($ownerId === null) {
            return $stores->where('status', 'connected');
        }
        // The consenting owner is stored only in the encrypted installation payload.
        $previews = (clone $stores)->where('status', 'preview')->get()
            ->filter(fn ($row) => ($row->payload['owner_id'] ?? null) === $ownerId
                && EvergroveChannelInstallation::previewAllowed($row))->modelKeys();

        return $stores->where(fn ($q) => $q->where('status', 'connected')
            ->orWhere(fn ($private) => $private->where('status', 'preview')->whereKey($previews)));
    }

    private function rows(Operation $install)
    {
        return ChannelVariant::where('channel_installation_id', $install->id)->whereNull('shopify_store_id')
            ->where('maker_id', $install->subject_id)->where('shop_domain', $install->payload['domain']);
    }

    public function preview(Operation $install): array
    {
        if ($install->status === 'preview') {
            $current = $install->fresh();
            abort_unless($current && HostedShopPay::binding($current) === HostedShopPay::binding($install)
                && EvergroveChannelInstallation::previewAllowed($current), 403);
            if ($current->payload['catalog_pending'] ?? false) {
                return ['type' => 'shopify', 'install_id' => $current->id, 'label' => $current->payload['domain'],
                    'installed_at' => $current->payload['installed_at'], 'items' => []];
            }
        }
        $rows = $this->rows($install)->whereNotNull('snapshot')->where('checked_at', '>=', now()->subHour())
            ->orderBy('product_id')->orderBy('variant_id')->limit(ShopImportFile::LIMIT + 1)->get();
        if ($rows->count() > ShopImportFile::LIMIT) {
            app(ShopImportFile::class)->tooMany();
        }
        $maker = $rows->first()?->maker;
        $counts = $install->status === 'connected' && $maker && MarketplaceHostedShopify::shopPayDomain($maker->slug) === $install->payload['domain']
            ? app(ShopifyLocationStock::class)->quantities($maker, $rows->pluck('variant_id')) : [];
        $items = $rows->map(fn ($row) => [
            'key' => (string) $row->variant_id, 'product' => (string) $row->product_id, 'title' => $row->title,
            'option' => $row->snapshot['option'], 'price' => $row->snapshot['price_cents'],
            'photo' => $row->snapshot['photo'] ?? null, 'category' => ($row->snapshot['category'] ?? null) ?: 'Shopify',
            'options' => $row->snapshot['options'] ?? [], 'available' => ($row->snapshot['available'] ?? false)
                && (! array_key_exists($row->variant_id, $counts) || $counts[$row->variant_id] > 0),
            'weight_oz' => $row->snapshot['weight_oz'] ?? null,
            'quantity' => array_key_exists($row->variant_id, $counts) ? $counts[$row->variant_id] : ($row->sourceReference($maker)['quantity'] ?? null),
            'checked_at' => $row->checked_at->toIso8601String(),
            ...$row->privateCollectionData(),
        ])->all();

        return ['type' => 'shopify', 'label' => $install->payload['domain'], 'install_id' => $install->id,
            'installed_at' => $install->payload['installed_at'] ?? null, 'items' => $items];
    }

    public function selection(Operation $install): array
    {
        if ($install->status === 'preview') {
            return ['include' => [], 'exclude' => [], 'future' => false];
        }

        return $install->payload['catalog_scope'] ?? [
            'include' => $this->rows($install)->where('visible', true)->pluck('variant_id')->map(fn ($id) => (string) $id)->all(),
            'exclude' => [], 'future' => false,
        ];
    }

    /** Caller has locked the installation. No provider request is needed to unshare. */
    public function share(Operation $install, array $scope, ?int $ownerId = null): void
    {
        if ($scope['include'] || $scope['future']) {
            abort_unless(Maker::whereKey($install->subject_id)->where('status', 'approved')->exists(), 403);
        }
        if ($install->status === 'preview') {
            abort_unless($ownerId && $scope['include'], 403);
            $fresh = $this->rows($install)->whereNotNull('snapshot')->where('checked_at', '>=', now()->subHour())
                ->whereIn('variant_id', $scope['include'])->count();
            abort_unless($fresh === count($scope['include']), 409, 'Refresh Shopify to review the current selection.');
            app(EvergroveChannelInstallation::class)->publishPreview($install, $ownerId);
        }
        abort_unless($install->status === 'connected', 409);
        $install->update(['payload' => [...$install->payload, 'catalog_scope' => $scope]]);
        $this->rows($install)->update(['visible' => false]);
        $this->rows($install)->whereNotNull('snapshot')->where('checked_at', '>=', now()->subHour())
            ->whereIn('variant_id', $scope['include'])->update(['visible' => true]);
    }
}
