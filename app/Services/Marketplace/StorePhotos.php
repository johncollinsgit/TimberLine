<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use Illuminate\Support\Collection;

final class StorePhotos
{
    // Keep bulk sync small. Only the individual read needs additional media.
    public const DETAIL = ' optionPhotos: media(first: 8) { nodes { ... on MediaImage { image { url } } } } product { hasOnlyDefaultVariant media(first: 12) { nodes { ... on MediaImage { image { url } } } } }';

    public static function snapshot(array $variant, array $product, array $hosts): array
    {
        $urls = [
            data_get($variant, 'media.nodes.0.image.url'),
            ...data_get($variant, 'optionPhotos.nodes.*.image.url', []),
            data_get($product, 'featuredMedia.image.url'),
        ];
        // A general gallery can contain pictures of options the maker did not share.
        if ($product['hasOnlyDefaultVariant'] ?? false) {
            array_push($urls, ...data_get($product, 'media.nodes.*.image.url', []));
        }
        $photos = [];
        foreach ($urls as $url) {
            if (! is_string($url) || str_contains($url, '\\') || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') === 'https' && in_array($parts['host'] ?? '', ['cdn.shopify.com', ...$hosts], true)
                && ! isset($parts['port']) && ! isset($parts['user']) && ! isset($parts['pass'])) {
                $photos[$url] = $url;
            }
        }

        return ['photo' => $photos ? reset($photos) : null, 'photos' => array_values($photos)];
    }

    /** The caller supplies only publicly shared options from this maker, installation and product. */
    public static function gallery(ChannelVariant $selected, Collection $options): array
    {
        $gallery = [];
        $add = static function ($url, ?string $option = null) use (&$gallery, $selected) {
            if (! is_string($url) || blank($url) || isset($gallery[$url])) {
                return;
            }
            $label = $option === 'Default Title' ? null : $option;
            $gallery[$url] = ['src' => $url, 'option' => $label,
                'alt' => $selected->title.($label ? ' · '.$label : '').(count($gallery) ? ', photo '.(count($gallery) + 1) : '')];
        };
        $add($selected->snapshot['photo'] ?? null, $selected->snapshot['option'] ?? null);
        foreach ($selected->snapshot['photos'] ?? [] as $url) {
            $add($url);
        }
        foreach ($options as $option) {
            $add($option->snapshot['photo'] ?? null, $option->snapshot['option'] ?? null);
        }

        return array_values($gallery);
    }
}
