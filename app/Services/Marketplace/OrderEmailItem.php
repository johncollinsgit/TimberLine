<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Store;

/** Merchandise on an already authorized order. Never reconstruct a purchase from today's catalog. */
final class OrderEmailItem
{
    public static function snapshot(Order $order, ?Store $store, OrderLine $line, ?int $refundQuantity = null): array
    {
        if (! $order->id || $order->id !== $line->order_id || $line->quantity < 1
            || $line->refunded_quantity < 0 || $line->refunded_quantity > $line->quantity
            || ($refundQuantity !== null && ($refundQuantity < 0 || $refundQuantity > $line->refunded_quantity))) {
            return [];
        }

        $quantity = $refundQuantity ?? ($line->quantity - $line->refunded_quantity);
        $shipping = $refundQuantity === 0;
        $net = $line->unit_price_cents * $line->quantity - $line->discount_cents;
        $unit = $total = null;
        if ($quantity > 0 && is_int($net) && $net >= 0) {
            // Legacy orders may have a discount that doesn't split evenly into per-unit cents.
            $unit = $net % $line->quantity === 0 ? intdiv($net, $line->quantity) : null;
            $total = match (true) {
                $refundQuantity === null => $line->netMerchandiseCents(),
                $quantity === $line->quantity => $net,
                $unit !== null => $unit * $quantity,
                default => null,
            };
        }

        return [
            'id' => (int) $line->id, 'title' => $shipping ? 'Shipping refund' : $line->title,
            'maker' => $line->maker?->name, 'quantity' => $quantity, 'refunded' => $line->refunded_quantity,
            'unit_price_cents' => $unit, 'line_total_cents' => $total,
            'image_url' => $shipping ? null : self::photo($order, $store, $line),
        ];
    }

    private static function photo(Order $order, ?Store $store, OrderLine $line): ?string
    {
        $snapshot = $order->checkout?->snapshot;
        if (! $store || ! $line->maker || ! $line->listing_id
            || ($snapshot['merchant']['store_id'] ?? null) !== $store->id
            || ($snapshot['merchant']['tenant_id'] ?? null) !== $store->tenant_id) {
            return null;
        }
        $items = collect($snapshot['lines'] ?? [])->whereStrict('maker_id', $line->maker_id)
            ->whereStrict('listing_id', $line->listing_id);
        $images = $items->count() === 1 ? ($items->first()['images'] ?? []) : [];
        foreach (is_array($images) ? $images : [] as $source) {
            if ($url = self::publicPhoto($store, $line->maker, $source)) {
                return $url;
            }
        }

        return null;
    }

    /** Only static, public product photos. Never include signed links, personal parameters or arbitrary remote hosts. */
    public static function publicPhoto(?Store $store, Maker $maker, mixed $source): ?string
    {
        if (! $store?->verified_at || ! filter_var($store->host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! $maker->id || $maker->status !== 'approved' || ! is_string($source) || strlen($source) > 2048) {
            return null;
        }
        $url = str_starts_with($source, '/') ? 'https://'.$store->host.$source : $source;
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (! filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['port']) || isset($parts['fragment'])
            || ! preg_match('~\A/(?:[a-z0-9_-][a-z0-9._-]*/)*[a-z0-9_-][a-z0-9._-]*\.(?:jpe?g|png|webp|avif)\z~i', $path)
            || (isset($parts['query']) && ! preg_match('~\A(?:v|width|height)=\d{1,16}(?:&(?:v|width|height)=\d{1,16}){0,2}\z~', $parts['query']))) {
            return null;
        }

        $host = $parts['host'] ?? '';
        $shop = config('marketplace_editorial_shop.makers', [])[$maker->slug] ?? null;
        $allowed = match ($host) {
            $store->host => str_starts_with($path, '/storage/marketplace/'.$maker->id.'/') || str_starts_with($path, '/images/marketplace/'),
            'cdn.shopify.com' => str_starts_with($path, '/s/files/'),
            $shop => str_starts_with($path, '/cdn/shop/files/') || str_starts_with($path, '/cdn/shop/products/'),
            default => false,
        };

        return $allowed ? $url : null;
    }
}
