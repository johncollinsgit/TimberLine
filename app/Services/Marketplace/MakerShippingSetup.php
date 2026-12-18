<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use Illuminate\Validation\ValidationException;

final class MakerShippingSetup
{
    public static function forMaker(Maker $maker): array
    {
        $setup = $maker->private_details['delivery'] ?? [];

        return $setup + [
            'shipping' => false, 'pickup' => false, 'processing_days' => 2,
            'origin' => [], 'return' => [], 'packages' => [], 'items' => [], 'processing_days_by_listing' => [],
        ];
    }

    /** Only a saved setting counts. The wizard's suggested two days do not apply to legacy shops. */
    public static function prepDays(Listing $listing, ?Maker $maker = null): ?int
    {
        $maker ??= $listing->maker;
        if (! $maker || (int) $listing->maker_id !== $maker->id) {
            return null;
        }
        $setup = $maker->private_details['delivery'] ?? [];

        return $setup['processing_days_by_listing'][$listing->id] ?? $setup['processing_days'] ?? null;
    }

    public static function prepEstimate(Listing $listing): ?string
    {
        $days = self::prepDays($listing);
        if ($days === null) {
            return $listing->lead_time;
        }

        return $days ? $days.' business '.($days === 1 ? 'day' : 'days') : 'Same day';
    }

    public static function plannable(Listing $listing, array $setup): bool
    {
        return $listing->status === 'pending' && ! $listing->shopify_product_gid && ! $listing->stock_quantity
            && ! $listing->pickup_location_ids && ! isset($setup['items'][$listing->id]);
    }

    public static function plan(Listing $listing, array $setup): ?string
    {
        $plan = $setup['plans'][$listing->id] ?? null;

        return $plan && self::plannable($listing, $setup) && $plan['revision'] === $listing->revision ? $plan['method'] : null;
    }

    public static function revision(Maker $maker): string
    {
        return hash_hmac('sha256', json_encode([$maker->id, self::forMaker($maker), EventPickupPolicy::forMaker($maker)], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** Imported measurements are suggestions only. A maker must confirm each shipping option. */
    public static function suggestions(Maker $maker, Listing $listing): array
    {
        if ((int) $listing->maker_id !== $maker->id) {
            return [];
        }

        return $maker->private_details['import_measures'][$listing->id] ?? [];
    }

    public static function ounces(mixed $value, mixed $unit): ?float
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || $value <= 0 || ! is_string($unit)) {
            return null;
        }
        $oz = match (strtolower(trim($unit))) {
            'kg', 'kilogram', 'kilograms', 'kgm' => $value * 1000 / 28.349523125,
            'g', 'gram', 'grams', 'grm' => $value / 28.349523125,
            'lb', 'lbs', 'pound', 'pounds', 'lbr' => $value * 16,
            'oz', 'ounce', 'ounces', 'onz' => (float) $value,
            default => null,
        };

        return $oz && $oz <= 2400 ? ceil($oz * 1000) / 1000 : null;
    }

    public static function shopifyWeight(array $node): ?float
    {
        $item = $node['inventoryItem'] ?? [];
        if (($item['requiresShipping'] ?? true) === false) {
            return null;
        }
        $weight = $item['measurement']['weight'] ?? [];

        return self::ounces($weight['value'] ?? null, $weight['unit'] ?? null);
    }

    public static function checkPackage(MarketplaceCarrier $carrier, array $box, float $itemWeight = 0): void
    {
        if (! $carrier->acceptsSize($box)) {
            throw ValidationException::withMessages(['package' => 'USPS Ground Advantage allows up to 130 inches in length plus girth. Choose a smaller box.']);
        }
        if ($itemWeight + $box['weight'] > $carrier->maxWeightOunces()) {
            throw ValidationException::withMessages(['weight' => 'The package exceeds the '.$carrier->value.' limit of '.($carrier->maxWeightOunces() / 16).' lb. Use a different package or offer pickup.']);
        }
    }

    public static function checkFit(array $item, array $box, MarketplaceCarrier $carrier): void
    {
        $size = [$item['length'], $item['width'], $item['height']];
        $space = [$box['length'], $box['width'], $box['height']];
        sort($size);
        sort($space);
        foreach ($size as $index => $measurement) {
            if ($measurement > $space[$index]) {
                throw ValidationException::withMessages(['package' => 'This option is larger than its box. Check the measurements or choose another box.']);
            }
        }
        self::checkPackage($carrier, $box, $item['weight']);
    }
}
