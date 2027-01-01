<?php

namespace App\Services\Marketplace;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;

/** Read an owner-supplied page and its supported same-host public catalog. Never run storefront scripts. */
class ShopImportWebsite
{
    public function __construct(private ShopImportFile $file) {}

    public static function url(string $input, bool $image = false): ?string
    {
        $url = trim($input);
        if ($url === '' || strlen($url) > 1800 || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return null;
        }
        if (! $image) {
            $url = 'https://'.preg_replace('#^https?://#i', '', $url);
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || ! preg_match('/\.[a-z]{2,63}$/D', $host) || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || preg_match('/\.(?:localhost|internal|local|lan|home|invalid|onion|arpa)$/D', $host)) {
            return null;
        }

        // Never forward signed store links, query parameters or fragments to shop pages.
        return $image ? $url : 'https://'.$host.($parts['path'] ?? '');
    }

    public static function address(string $input): string
    {
        return self::url($input) ?? throw ValidationException::withMessages(['website' => 'Enter a public shop address like yourshop.com or a product page.']);
    }

    public function platform(string $url, string $html = ''): string
    {
        $hint = strtolower(parse_url($url, PHP_URL_HOST).' '.substr($html, 0, 300000));

        return match (true) {
            str_contains($hint, 'theeverbranch.com') => 'Everbranch',
            str_contains($hint, 'myshopify.com'), str_contains($hint, 'cdn.shopify.com'), str_contains($hint, 'shopify.currency') => 'Shopify',
            str_contains($hint, 'wixsite.com'), str_contains($hint, 'wixstatic.com') => 'Wix',
            str_contains($hint, 'squarespace.com'), str_contains($hint, 'squarespace-cdn.com') => 'Squarespace',
            str_contains($hint, 'woocommerce') => 'WooCommerce',
            str_contains($hint, 'square.site'), str_contains($hint, 'squarecdn.com') => 'Square',
            str_contains($hint, 'etsy.com') => 'Etsy',
            default => 'Website',
        };
    }

    public function preview(string $input, bool $intake = false): array
    {
        $url = self::address($input);
        $deadline = microtime(true) + 9;
        [$url, $html] = $this->storefront($url);
        $scope = 'page';
        $partial = false;
        $platform = $this->platform($url, $html);
        $label = parse_url($url, PHP_URL_HOST);
        $items = [];
        $galleries = [];
        $profile = [];
        if ($html !== '') {
            $doc = new DOMDocument;
            if (@$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
                $xpath = new DOMXPath($doc);
                $meta = static fn (string $property) => $xpath->evaluate('string(//meta[@property="'.$property.'" or @name="'.$property.'"]/@content)');
                foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
                    $node = json_decode($script->textContent, true, 24);
                    if (is_array($node)) {
                        $this->products($node, $label, $items, $profile);
                    }
                }
                $hasShopifyData = $platform === 'Shopify' && $xpath->query('//script[@type="application/json" and @data-product-json]')->length;
                if ($hasShopifyData) {
                    // A summary offer may duplicate the product at its starting price.
                    [$variants, $products] = $this->shopifyItems($xpath, $html, $label);
                    $items = $variants + array_filter($items, fn ($item) => ! isset($products[mb_strtolower($item['title'])]));
                    if (count($items) > ShopImportFile::LIMIT) {
                        $this->file->tooMany();
                    }
                }
                if (! $items && ! $hasShopifyData) {
                    $this->products([
                        '@type' => 'Product', 'name' => $meta('og:title'), 'description' => $meta('og:description'), 'image' => $meta('og:image'),
                        'category' => $meta('product:category'),
                        'offers' => ['price' => $meta('product:price:amount'), 'priceCurrency' => $meta('product:price:currency')],
                    ], $label, $items, $profile);
                }
                $path = rtrim(parse_url($url, PHP_URL_PATH) ?? '', '/');
                if ($platform === 'Squarespace') {
                    $path = SquarespaceWebsiteCatalog::path($path, $xpath, $label);
                    $remaining = (int) (($deadline - microtime(true)) * 1000);
                    if ($path !== null && $remaining >= 200) {
                        $body = $this->readCatalog("https://{$label}{$path}?format=json", $remaining);
                        $catalog = (new SquarespaceWebsiteCatalog($this->file))->parse($body, $path);
                        if ($catalog !== null) {
                            // A public price meta tag alone cannot represent a scent, size or sale.
                            [$items, $galleries, $scope, $partial] = $catalog;
                        } else {
                            $partial = true;
                        }
                    }
                }
                // An unpriced line sheet can point to the same shop's public USD catalog.
                // Never expand a product or collection link into the entire store.
                $lineSheet = $platform === 'Shopify' && ! $items && preg_match('#^/pages/(?:wholesale-)?line-?sheet$#iD', $path);
                if ($platform === 'Shopify' && ($lineSheet || $path === '' || preg_match('#^/collections/[\w-]{1,180}$#D', $path))) {
                    // A featured product is not the whole shop. Keep full shop and collection requests distinct.
                    [$catalog, $partial] = $this->catalog($label, $lineSheet ? '' : $path, $this->currency($xpath, $html), $deadline);
                    if ($catalog || ! $partial) {
                        $items = $catalog;
                        $scope = $lineSheet || $path === '' ? 'shop' : 'collection';
                    }
                }
                $logo = $profile['logo'] ?? $meta('og:image');
                $logo = str_starts_with($logo, '//') ? 'https:'.$logo : (str_starts_with($logo, '/') ? 'https://'.$label.$logo : $logo);
                $name = ($profile['name'] ?? '') ?: ($meta('og:site_name') ?: $xpath->evaluate('string(//title)'));
                $profile = [
                    'name' => $this->plain(is_string($name) ? html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '', 160),
                    'story' => $this->plain(($profile['story'] ?? '') ?: ($meta('description') ?: $meta('og:description')), 1000),
                    'city' => $this->plain($profile['city'] ?? '', 100),
                    'category' => $this->plain(($profile['category'] ?? '') ?: ($meta('product:category') ?: (collect($items)->pluck('category')->reject(fn ($category) => $category === 'Locally made')->first() ?? '')), 80),
                    'logo' => self::url($logo, true),
                ];
            }
        }
        if (! $items && (! $intake || ! array_filter($profile))) {
            $message = $html === '' ? 'We couldn’t open that page.' : 'We couldn’t find products with USD prices on that page.';
            $next = $intake ? ' Try a product page or enter your details by hand. You can upload a CSV after applying.'
                : ' Try a public product link or add the item by hand.';
            throw ValidationException::withMessages(['website' => $message.$next]);
        }

        return ['type' => 'website', 'url' => $url, 'label' => $label, 'platform' => $platform, 'profile' => $profile, 'items' => array_values($items), 'scope' => $scope, 'partial' => $partial]
            + ($galleries ? ['galleries' => $galleries] : []);
    }

    private function plain(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim(strip_tags(mb_scrub($value))), 0, $length) : '';
    }

    private function currency(DOMXPath $xpath, string $html): string
    {
        $payment = json_decode($xpath->evaluate('string(//script[@id="apple-pay-shop-capabilities"])'), true);
        $paypal = $xpath->evaluate('string(//meta[@id="in-context-paypal-metadata"]/@data-currency)');
        preg_match('/\bShopify\.currency\s*=\s*(\{[^{}]{1,250}\})/', $html, $matches);
        $settings = json_decode($matches[1] ?? '', true);
        $currency = $settings['active'] ?? $payment['currencyCode'] ?? $paypal;

        return is_string($currency) ? $currency : '';
    }

    /** Only request the supplied storefront's matching catalog, with fixed pagination and a total time budget. */
    private function catalog(string $host, string $path, string $currency, float $deadline): array
    {
        $items = [];
        if ($currency !== 'USD') {
            return [[], true];
        }
        $partial = false;
        for ($page = 1; $page <= 4; $page++) {
            $remaining = (int) (($deadline - microtime(true)) * 1000);
            if ($remaining < 200) {
                break;
            }
            $body = $this->readCatalog("https://{$host}{$path}/products.json?limit=60&page={$page}", $remaining);
            $data = json_decode($body, true, 24, JSON_BIGINT_AS_STRING);
            if (! is_array($data['products'] ?? null) || ! array_is_list($data['products']) ||
                count($data['products']) > 60 || ($data['currency'] ?? 'USD') !== 'USD') {
                break;
            }
            $before = count($items);
            foreach ($data['products'] as $product) {
                if (! is_array($product) || ! is_string($product['title'] ?? null) || ! is_array($product['variants'] ?? null)
                    || ! isset($product['id']) || (array_key_exists('published_at', $product) && ! $product['published_at'])) {
                    $partial = true;

                    continue;
                }
                $variants = [];
                if (($product['currency'] ?? $product['currencyCode'] ?? $currency) !== 'USD') {
                    $partial = true;

                    continue;
                }
                if (count($product['variants']) > ShopImportFile::LIMIT - count($items)) {
                    return [$items, true];
                }
                $this->variants($product, $currency, $host, $variants, true);
                $partial = $partial || count($variants) !== count($product['variants']) || ! $variants;
                $items += $variants;
            }
            if (count($data['products']) < 60) {
                return [$items, $partial];
            }
            if ($before === count($items) || count($items) >= ShopImportFile::LIMIT) {
                break;
            }
        }

        return [$items, true];
    }

    private function shopifyItems(DOMXPath $xpath, string $html, string $host): array
    {
        $currency = $this->currency($xpath, $html);
        $items = [];
        $products = [];
        foreach ($xpath->query('//script[@type="application/json" and @data-product-json]') as $script) {
            $data = json_decode($script->textContent, true, 24);
            $product = $data['product'] ?? $data;
            if (! is_array($product) || ! is_array($product['variants'] ?? null) || ! is_string($product['title'] ?? null)) {
                continue;
            }
            $title = $this->plain(html_entity_decode($product['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 160);
            $products[mb_strtolower($title)] = true;
            $unit = $product['currency'] ?? $product['currencyCode'] ?? $data['currency'] ?? $data['currencyCode'] ?? $currency;
            $this->variants($product, $unit, $host, $items, false);
        }

        return [$items, $products];
    }

    private function variants(array $product, mixed $unit, string $host, array &$items, bool $feed): void
    {
        $photo = $product['featured_image'] ?? $product['images'][0] ?? null;
        foreach ($product['variants'] as $variant) {
            if (! is_array($variant) || ($variant['currency'] ?? $variant['currencyCode'] ?? $unit) !== 'USD') {
                continue;
            }
            $price = $variant['price'] ?? null;
            if ($feed) {
                // The public list returns decimal dollars. Embedded product JSON returns integer cents.
                if (! is_string($price) || ! preg_match('/^\d{1,5}\.\d{2}$/D', $price)) {
                    continue;
                }
            } elseif ((is_int($price) || is_string($price)) && preg_match('/^[1-9]\d{0,6}$/D', (string) $price)) {
                $price = number_format((int) $price / 100, 2, '.', '');
            } else {
                continue;
            }
            $option = $this->plain($variant['public_title'] ?? $variant['title'] ?? '', 160);
            if ($option === '' && is_array($variant['options'] ?? null)) {
                $option = implode(' · ', array_filter($variant['options'], 'is_string'));
            }
            if ($option === '' && count($product['variants']) > 1) {
                continue;
            }
            $item = $this->file->item($product['title'], $option, $price,
                $this->plain($product['type'] ?? $product['product_type'] ?? '', 80), $this->plain($product['description'] ?? $product['body_html'] ?? '', 10000),
                $this->image($variant['featured_image'] ?? $photo, $host), $this->plain($variant['sku'] ?? '', 160));
            if ($item) {
                $item = ShopImportFile::identify($item, $product['id'] ?? null, $variant['id'] ?? null);
                $item['reference'] = ShopImportFile::reference($product['id'] ?? null, $variant['id'] ?? null,
                    $variant['sku'] ?? null, $feed ? null : ($variant['inventory_quantity'] ?? null));
                if (($variant['requires_shipping'] ?? true) !== false) {
                    // Embedded Shopify product JSON uses grams for weight. Do not infer it from a title.
                    $item['weight_oz'] = MakerShippingSetup::ounces($variant['grams'] ?? $variant['weight'] ?? null, isset($variant['grams']) ? 'g' : ($variant['weight_unit'] ?? 'g'));
                }
                $items[$item['key']] = $item;
                if (count($items) > ShopImportFile::LIMIT) {
                    $this->file->tooMany();
                }
            }
        }
    }

    private function image(mixed $image, string $host): string
    {
        $image = is_array($image) ? ($image[0] ?? $image) : $image;
        $image = is_array($image) ? ($image['url'] ?? $image['src'] ?? '') : $image;
        if (! is_string($image)) {
            return '';
        }
        if (str_starts_with($image, '//')) {
            return 'https:'.$image;
        }

        return str_starts_with($image, '/') ? 'https://'.$host.$image : $image;
    }

    private function variantLabel(array $variant, string $title): string
    {
        // ProductGroup pages usually describe the option on the variant,
        // while the nested offer contains only the price and currency.
        $labels = [];
        foreach (['size', 'scent', 'color', 'material', 'pattern'] as $field) {
            $value = $variant[$field] ?? '';
            if (is_scalar($value)) {
                $labels[] = $this->plain((string) $value, 80);
            }
        }
        $extra = (array) ($variant['additionalProperty'] ?? []);
        foreach (array_is_list($extra) ? $extra : [$extra] as $property) {
            if (! is_array($property) || ! in_array(strtolower($this->plain($property['name'] ?? '', 40)), ['scent', 'fragrance', 'size', 'color', 'finish', 'style'], true)) {
                continue;
            }
            $labels[] = $this->plain($property['value'] ?? '', 80);
        }
        $options = implode(' · ', array_unique(array_filter($labels, 'strlen')));
        if ($options !== '') {
            return $options;
        }
        $name = $this->plain($variant['name'] ?? '', 160);

        return str_starts_with($name, $title) ? ltrim(substr($name, strlen($title)), ' -/:|') : $name;
    }

    private function products(array $node, string $host, array &$items, array &$profile, string $collection = '', array $group = []): void
    {
        $types = array_filter((array) ($node['@type'] ?? []), 'is_string');
        if (array_intersect(['Organization', 'LocalBusiness', 'Store', 'OnlineStore', 'Brand', 'ArtGallery'], $types)) {
            $profile = array_filter([
                'name' => $this->plain($node['name'] ?? '', 160),
                'story' => $this->plain($node['description'] ?? '', 1000),
                'city' => $this->plain(data_get($node, 'address.addressLocality'), 100),
                'category' => $this->plain($node['category'] ?? '', 80),
                'logo' => $this->plain(data_get($node, 'logo.url') ?? ($node['logo'] ?? ''), 1800),
            ]) + $profile;
        }
        $isGroup = in_array('ProductGroup', $types, true) && isset($node['hasVariant']);
        if (array_intersect(['CollectionPage', 'ItemList'], $types)) {
            $collection = $this->plain($node['name'] ?? '', 80) ?: $collection;
        }
        if (! $isGroup && in_array('Product', $types, true)) {
            $text = static fn ($value) => is_scalar($value) ? (string) $value : '';
            $title = $text($group['name'] ?? null) ?: $text($node['name'] ?? null);
            $variant = $group ? $this->variantLabel($node, $title) : '';
            $image = $this->image($node['image'] ?? $group['image'] ?? null, $host);
            $offers = (array) ($node['offers'] ?? []);
            foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
                if (! is_array($offer) || ($offer['priceCurrency'] ?? '') !== 'USD') {
                    continue;
                }
                $option = $text($offer['name'] ?? null);
                $item = $this->file->item($title, $option && $option !== 'Default Title' ? $option : $variant, $text($offer['price'] ?? null),
                    $text($node['category'] ?? $group['category'] ?? null) ?: $collection, $text($node['description'] ?? $group['description'] ?? null),
                    $image, $text($offer['sku'] ?? $node['sku'] ?? null));
                if ($item) {
                    if (is_array($node['weight'] ?? null)) {
                        $weight = $node['weight'];
                        $item['weight_oz'] = MakerShippingSetup::ounces($weight['value'] ?? null, $weight['unitCode'] ?? $weight['unitText'] ?? null);
                    }
                    if ($collection !== '') {
                        $item['collections'] = array_values(array_unique([$collection, $item['category'], ...($items[$item['key']]['collections'] ?? [])]));
                    }
                    $items[$item['key']] = $item;
                    if (count($items) > ShopImportFile::LIMIT) {
                        $this->file->tooMany();
                    }
                }
            }
        }
        foreach ($node as $key => $child) {
            if (is_array($child) && (is_int($key) || in_array($key, ['@graph', 'mainEntity', 'hasVariant', 'itemListElement', 'item'], true))) {
                $parent = $isGroup && $key === 'hasVariant' ? $node : (is_int($key) ? $group : []);
                $this->products($child, $host, $items, $profile, $collection, $parent);
            }
        }
    }

    /** Only the shop page may canonicalize www or a trailing slash. Never widen a product or collection. */
    private function storefront(string $url): array
    {
        $deadline = microtime(true) + 6;
        $host = parse_url($url, PHP_URL_HOST);
        $alternate = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host;
        $path = rtrim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        $seen = [];

        while (count($seen) < 3 && ! isset($seen[$url])) {
            $remaining = (int) ceil(($deadline - microtime(true)) * 1000);
            if ($remaining <= 0) {
                break;
            }
            $seen[$url] = true;
            $redirect = null;
            $html = $this->read($url, $remaining, $redirect);
            if ($redirect === null) {
                return [$url, $html];
            }

            // cURL resolves relative Location headers without requesting the destination.
            // Check the scheme before url() can upgrade a manually entered HTTP address.
            $next = str_starts_with(strtolower($redirect), 'https://') ? self::url($redirect) : null;
            if (! $next || ! in_array(parse_url($next, PHP_URL_HOST), [$host, $alternate], true)
                || ! in_array(parse_url($next, PHP_URL_PATH) ?? '', [$path, $path.'/'], true)) {
                break;
            }
            $url = $next;
        }

        return [$url, ''];
    }

    protected function read(string $url, int $milliseconds, ?string &$redirect): string
    {
        return $this->fetch($url, 'text/html', $milliseconds, $redirect);
    }

    protected function readCatalog(string $url, int $milliseconds): string
    {
        return $this->fetch($url, 'application/json', min(4000, $milliseconds));
    }

    /** A single public blank form, requested explicitly. Never send query strings or cookies. */
    public function blankApplication(string $url): string
    {
        if (self::url($url) !== $url || str_contains($url, '?') || str_contains($url, '#')) {
            return '';
        }

        return $this->fetch($url, 'text/html, application/pdf', 6000);
    }

    private function fetch(string $url, string $mime, int $milliseconds, ?string &$redirect = null): string
    {
        if (! function_exists('curl_init') || app()->runningUnitTests()) {
            return '';
        }
        $host = parse_url($url, PHP_URL_HOST);
        $ip = (gethostbynamel($host) ?: [])[0] ?? null;
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            return '';
        }
        $body = '';
        $curl = curl_init($url);
        // Each hop pins a newly checked address. Never let cURL follow a redirect itself.
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:443:$ip"],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_USERAGENT => 'MarketsAndMakers/1.0 (owner requested preview)',
            CURLOPT_HTTPHEADER => ["Accept: {$mime}", 'Accept-Encoding: identity'],
            CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 1500000) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        if (! curl_exec($curl)) {
            return '';
        }
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($mime === 'text/html' && in_array($status, [301, 302, 303, 307, 308], true)) {
            $redirect = curl_getinfo($curl, CURLINFO_REDIRECT_URL) ?: null;
        }
        $ok = $status === 200
            && in_array(strtolower(trim(explode(';', (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE))[0])), explode(', ', $mime), true);

        return $ok ? $body : '';
    }
}
