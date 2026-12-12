<?php

namespace App\Services\Marketplace;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;

/** Read structured product data from a single owner-supplied public page. No crawling or scripts. */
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
            str_contains($hint, 'myshopify.com'), str_contains($hint, 'cdn.shopify.com') => 'Shopify',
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
        $html = $this->read($url);
        $platform = $this->platform($url, $html);
        $label = parse_url($url, PHP_URL_HOST);
        $items = [];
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
                if (! $items) {
                    $this->products([
                        '@type' => 'Product', 'name' => $meta('og:title'), 'description' => $meta('og:description'), 'image' => $meta('og:image'),
                        'category' => $meta('product:category'),
                        'offers' => ['price' => $meta('product:price:amount'), 'priceCurrency' => $meta('product:price:currency')],
                    ], $label, $items, $profile);
                }
                $logo = $profile['logo'] ?? $meta('og:image');
                $logo = str_starts_with($logo, '//') ? 'https:'.$logo : (str_starts_with($logo, '/') ? 'https://'.$label.$logo : $logo);
                $profile = [
                    'name' => $this->plain(($profile['name'] ?? '') ?: ($meta('og:site_name') ?: $xpath->evaluate('string(//title)')), 160),
                    'story' => $this->plain(($profile['story'] ?? '') ?: ($meta('description') ?: $meta('og:description')), 1000),
                    'city' => $this->plain($profile['city'] ?? '', 100),
                    'category' => $this->plain(($profile['category'] ?? '') ?: ($meta('product:category') ?: (collect($items)->pluck('category')->reject(fn ($category) => $category === 'Locally made')->first() ?? '')), 80),
                    'logo' => self::url($logo, true),
                ];
            }
        }
        if (! $items && (! $intake || ! array_filter($profile))) {
            $message = $html === '' ? 'We couldn’t open that page.' : 'We couldn’t find products with USD prices on that page.';
            throw ValidationException::withMessages(['website' => $message.' Try a single product link or upload your '.$platform.' product CSV below.']);
        }

        return ['type' => 'website', 'url' => $url, 'label' => $label, 'platform' => $platform, 'profile' => $profile, 'items' => array_values($items)];
    }

    private function plain(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim(strip_tags(mb_scrub($value))), 0, $length) : '';
    }

    private function products(array $node, string $host, array &$items, array &$profile, string $collection = ''): void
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
        if (array_intersect(['CollectionPage', 'ItemList', 'ProductGroup'], $types)) {
            $collection = $this->plain($node['name'] ?? '', 80) ?: $collection;
        }
        if (in_array('Product', $types, true)) {
            $text = static fn ($value) => is_scalar($value) ? (string) $value : '';
            $image = $node['image'] ?? '';
            $image = is_array($image) ? ($image[0] ?? $image) : $image;
            $image = $text(is_array($image) ? ($image['url'] ?? null) : $image);
            if (str_starts_with($image, '//')) {
                $image = 'https:'.$image;
            } elseif (str_starts_with($image, '/')) {
                $image = 'https://'.$host.$image;
            }
            $offers = (array) ($node['offers'] ?? []);
            foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
                if (! is_array($offer) || ($offer['priceCurrency'] ?? '') !== 'USD') {
                    continue;
                }
                $item = $this->file->item($text($node['name'] ?? null), $text($offer['name'] ?? null), $text($offer['price'] ?? null),
                    $text($node['category'] ?? null) ?: $collection, $text($node['description'] ?? null), $image, $text($offer['sku'] ?? $node['sku'] ?? null));
                if ($item) {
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
                $this->products($child, $host, $items, $profile, $collection);
            }
        }
    }

    protected function read(string $url): string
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
        // Pin the checked address and refuse redirects, proxies and compressed bodies.
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:443:$ip"],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_USERAGENT => 'MarketsAndMakers/1.0 (owner requested product preview)',
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Encoding: identity'],
            CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 1500000) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl) && curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200
            && str_starts_with(strtolower((string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE)), 'text/html');

        return $ok ? $body : '';
    }
}
