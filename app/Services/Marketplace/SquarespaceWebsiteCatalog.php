<?php

namespace App\Services\Marketplace;

use DOMXPath;

/** A snapshot of the public storefront. This never connects a store or sets inventory. */
final class SquarespaceWebsiteCatalog
{
    public function __construct(private ShopImportFile $file) {}

    /** Keep original URLs for drafts, but avoid serving multi-megapixel images in the picker. */
    public static function thumbnail(string $url, bool $small = false): string
    {
        if (str_starts_with($url, 'https://images.squarespace-cdn.com/content/') && strpbrk($url, '?#') === false) {
            return $url.($small ? '?format=100w' : '?format=500w');
        }

        return $url;
    }

    public static function path(string $path, DOMXPath $xpath, string $host): ?string
    {
        if ($path !== '') {
            // Stay on the requested product, collection or category.
            return preg_match('#^/[\w-]{1,160}(?:/[\w-]{1,160}){0,4}$#D', $path) ? $path : null;
        }

        // At the root only, look for a known store path in navigation. Never use
        // a link as a request URL, follow pagination URLs or forward parameters.
        $paths = ['/shop', '/store', '/products', '/shop-online', '/online-store'];
        foreach ($xpath->query('//a[@href]/@href') as $link) {
            $href = rtrim(trim($link->value), '/');
            foreach ($paths as $candidate) {
                if ($href === $candidate || $href === 'https://'.$host.$candidate) {
                    return $candidate;
                }
            }
        }

        return '/';
    }

    public function parse(string $body, string $path): ?array
    {
        $data = json_decode($body, true, 32, JSON_BIGINT_AS_STRING);
        $store = $data['collection'] ?? null;
        if (($store['typeName'] ?? null) !== 'products') {
            return null;
        }
        if (($store['enabled'] ?? false) !== true) {
            return [[], [], 'page', true];
        }

        $categories = [];
        $filter = null;
        foreach ((array) ($data['nestedCategories']['categories'] ?? []) as $category) {
            if (is_string($category['id'] ?? null) && is_string($category['displayName'] ?? null)) {
                $categories[$category['id']] = mb_substr(trim(strip_tags($category['displayName'])), 0, 80);
                if (($category['fullUrl'] ?? null) === $path && ($category['active'] ?? false) === true) {
                    $filter = $category['id'];
                }
            }
        }

        if (isset($data['item'])) {
            if (($data['item']['fullUrl'] ?? null) !== $path) {
                return [[], [], 'page', true];
            }
            $products = [$data['item']];
            $scope = 'page';
        } else {
            if (($store['fullUrl'] ?? null) !== $path && $filter === null) {
                return [[], [], 'page', true];
            }
            $products = $data['items'] ?? [];
            $scope = $filter === null ? 'shop' : 'collection';
        }
        $partial = $scope !== 'page' && (! empty($data['pagination']['nextPage']) || ! empty($data['pagination']['nextPageUrl']));
        $items = $galleries = [];
        foreach ((array) $products as $product) {
            $content = $product['structuredContent'] ?? null;
            $variants = $content['variants'] ?? null;
            if (($content['_type'] ?? null) !== 'StoreItem' || ($product['workflowState'] ?? null) !== 1
                || ($product['unsaved'] ?? false) || ! is_string($product['id'] ?? null) || empty($product['id'])
                || ! is_string($product['title'] ?? null) || ! is_array($variants) || ! array_is_list($variants) || ! $variants) {
                $partial = true;

                continue;
            }
            $ids = array_filter((array) ($product['categoryIds'] ?? []), 'is_string');
            if ($filter !== null && ! in_array($filter, $ids, true)) {
                continue;
            }
            $labels = array_values(array_filter(array_intersect_key($categories, array_flip($ids))));
            $description = $product['excerpt'] ?? $product['body'] ?? '';
            $description = is_string($description) ? preg_replace('~</p>|<br\s*/?>~i', "\n", $description) : '';
            $media = [];
            foreach ([$product, ...(array) ($product['items'] ?? [])] as $image) {
                if (is_string($image['id'] ?? null) && ($url = $this->image($image['assetUrl'] ?? null))) {
                    $media[$image['id']] = $url;
                }
            }
            $gallery = array_values(array_unique($media));
            if (count($gallery) > 32) {
                $partial = true;
                $gallery = array_slice($gallery, 0, 32);
            }
            foreach ($variants as $variant) {
                $id = $variant['id'] ?? null;
                $money = ! empty($variant['onSale']) ? ($variant['salePriceMoney'] ?? null) : ($variant['priceMoney'] ?? null);
                if (! is_string($id) || $id === '' || ($money['currency'] ?? null) !== 'USD' || ! is_string($money['value'] ?? null)) {
                    $partial = true;

                    continue;
                }
                $values = array_column((array) ($variant['optionValues'] ?? []), 'value');
                $values = $values ?: (array) ($variant['attributes'] ?? []);
                $labelsOnly = array_filter($values, fn ($v) => is_string($v) && trim($v) !== '');
                $option = implode(' · ', $labelsOnly);
                if ((count($variants) > 1 && $option === '') || count($values) !== count($labelsOnly)) {
                    $partial = true;

                    continue;
                }
                $main = $this->image($variant['mainImage']['assetUrl'] ?? null);
                $imageId = $variant['mainImageId'] ?? null;
                $photo = $main ?? (is_string($imageId) ? ($media[$imageId] ?? null) : null) ?? $gallery[0] ?? '';
                $sku = is_string($variant['sku'] ?? null) ? $variant['sku'] : '';
                $item = $this->file->item($product['title'], $option, $money['value'], $labels[0] ?? '', $description, $photo, $sku);
                if (! $item) {
                    $partial = true;

                    continue;
                }
                $item = ShopImportFile::identify($item, $product['id'], $id);
                $quantity = ($variant['unlimited'] ?? null) === false ? ($variant['qtyInStock'] ?? null) : null;
                $item['reference'] = ShopImportFile::reference($product['id'], $id, $sku, $quantity);
                $item['collections'] = $labels;
                $items[$item['key']] = $item;
                $galleries[$item['product']] = $gallery;
                if (count($items) > ShopImportFile::LIMIT) {
                    $this->file->tooMany();
                }
            }
        }

        return [$items, $galleries, $scope, $partial];
    }

    private function image(mixed $url): ?string
    {
        if (! is_string($url) || ! ShopImportWebsite::url($url, true)) {
            return null;
        }

        // Without a filename the static asset path returns a gray placeholder
        // with HTTP 200. Prefer the first real photo in the product gallery.
        if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/')) {
            return null;
        }

        return in_array(parse_url($url, PHP_URL_HOST), ['images.squarespace-cdn.com', 'static1.squarespace.com'], true)
            ? $url : null;
    }
}
