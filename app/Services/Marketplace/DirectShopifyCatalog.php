<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\Cache;

class DirectShopifyCatalog
{
    private const VARIANT = 'legacyResourceId title price availableForSale media(first:1) { nodes { ... on MediaImage { image { url } } } }';

    private const PRODUCT = 'id legacyResourceId title status publishedOnPublication(publicationId:$pub) featuredMedia { ... on MediaImage { image { url } } }';

    public const PAGE = 'query DirectChannelProducts($pub:ID!,$after:String) { shop { myshopifyDomain currencyCode } publication(id:$pub) { id products(first:12,after:$after) { nodes { '.self::PRODUCT.' variants(first:20) { nodes { '.self::VARIANT.' } pageInfo { hasNextPage endCursor } } } pageInfo { hasNextPage endCursor } } } }';

    public const OPTIONS = 'query DirectChannelOptions($pub:ID!,$id:ID!,$after:String!) { product(id:$id) { '.self::PRODUCT.' variants(first:100,after:$after) { nodes { '.self::VARIANT.' } pageInfo { hasNextPage endCursor } } } }';

    public const ONE = 'query DirectChannelVariant($pub:ID!,$id:ID!) { shop { myshopifyDomain currencyCode } productVariant(id:$id) { '.self::VARIANT.' product { '.self::PRODUCT.' } } }';

    public function __construct(private MarketplaceHostedShopify $api) {}

    public function sync(int $id): void
    {
        Cache::lock('mm-direct-catalog-'.$id, 300)->block(5, function () use ($id): void {
            $installation = Operation::where('kind', 'mm_direct_store_install')->where('status', 'connected')->find($id);
            if (! $installation) {
                return;
            }
            $domain = $installation->payload['domain'];
            $settings = $this->api->settings($domain);
            if (! ($settings['enabled'] ?? false) || ($settings['installation_id'] ?? null) !== $installation->id) {
                return;
            }
            $pub = $settings['publication_gid'];
            $cursor = null;
            $seen = [];
            do {
                $data = $this->api->graph($domain, $settings, self::PAGE, ['pub' => $pub, 'after' => $cursor]);
                abort_unless(data_get($data, 'shop.myshopifyDomain') === $domain && data_get($data, 'shop.currencyCode') === 'USD' && data_get($data, 'publication.id') === $pub, 503);
                $page = $data['publication']['products'];
                foreach ($page['nodes'] as $product) {
                    $productId = $product['id'];
                    while ($product && $product['status'] === 'ACTIVE' && $product['publishedOnPublication'] === true) {
                        foreach ($product['variants']['nodes'] as $variant) {
                            $this->save($installation, $domain, $product, $variant);
                            $seen[(string) $variant['legacyResourceId']] = true;
                        }
                        $after = $this->next($product['variants']);
                        if ($after === null) {
                            break;
                        }
                        $product = $this->api->graph($domain, $settings, self::OPTIONS, ['pub' => $pub, 'id' => $productId, 'after' => $after])['product'];
                    }
                }
                $cursor = $this->next($page);
            } while ($cursor !== null);
            // Withdraw missing variants only after Shopify returned the complete publication.
            ChannelVariant::where('channel_installation_id', $id)->where('visible', true)->select('id', 'variant_id')->chunkById(200, function ($rows) use ($seen): void {
                $removed = $rows->reject(fn ($row) => isset($seen[$row->variant_id]))->pluck('id');
                ChannelVariant::whereKey($removed)->update(['visible' => false, 'snapshot' => null, 'checked_at' => now()]);
            });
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
                $this->save($installation, $row->shop_domain, $v['product'], $v);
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

    private function save(Operation $install, string $domain, array $product, array $variant): void
    {
        $image = data_get($variant, 'media.nodes.0.image.url') ?? data_get($product, 'featuredMedia.image.url');
        if (parse_url((string) $image, PHP_URL_SCHEME) !== 'https' || ! in_array(parse_url((string) $image, PHP_URL_HOST), ['cdn.shopify.com', $domain], true)) {
            $image = null;
        }
        ChannelVariant::updateOrCreate(['channel_installation_id' => $install->id, 'variant_id' => (string) $variant['legacyResourceId']], [
            'shop_domain' => $domain, 'maker_id' => $install->subject_id, 'product_id' => (string) $product['legacyResourceId'],
            'title' => $product['title'], 'visible' => true, 'checked_at' => now(), 'snapshot' => [
                'option' => $variant['title'], 'price_cents' => MarketplaceShopify::cents($variant['price']),
                'available' => (bool) $variant['availableForSale'], 'photo' => $image, 'stock' => null, 'url' => null,
            ],
        ]);
    }
}
