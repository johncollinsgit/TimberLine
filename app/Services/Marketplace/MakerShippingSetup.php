<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use Illuminate\Validation\ValidationException;

final class MakerShippingSetup
{
    /** Keep existing launch signatures stable. Exclude the suggestion when editing saved settings. */
    public static function forMaker(Maker $maker, bool $suggestPrepDays = true): array
    {
        $setup = $maker->private_details['delivery'] ?? [];

        return $setup + [
            'shipping' => false, 'pickup' => false, ...($suggestPrepDays ? ['processing_days' => 2] : []),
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

    /** Only a measured native option with dedicated shipping stock is ready for a rate rehearsal. */
    public static function nextStep(Maker $maker, array $setup, iterable $listings): array
    {
        $carrier = MarketplaceCarrier::forMaker($maker);
        if (! FedExParcelMap::domestic($setup['origin']) || ($setup['return'] && ! FedExParcelMap::domestic($setup['return']))) {
            return ['origin', 'Confirm shipping address'];
        }
        if (! $setup['packages']) {
            return ['boxes', 'Measure your first box'];
        }
        if (! collect($setup['packages'])->contains(fn ($box) => self::validParcel($box, $carrier))) {
            return ['boxes', 'Check box dimensions'];
        }

        $measured = null;
        foreach ($listings as $listing) {
            if ($listing->maker_id !== $maker->id || ! $listing->shipping || $listing->shopify_product_gid || $listing->status !== 'approved') {
                continue;
            }
            $item = $setup['items'][$listing->id] ?? null;
            $box = $setup['packages'][$item['package'] ?? ''] ?? null;
            if (! $box || ! self::validParcel($box, $carrier)) {
                continue;
            }
            $measured ??= $listing->id;
            if ($listing->levels->contains(fn ($level) => $level->shopify_location_gid === 'eb:shipping:'.$maker->id && $level->quantity > 0)) {
                return ['launch', 'Review rates in Shop setup'];
            }
        }

        return $measured ? ['items&listing='.$measured, 'Set aside shipping stock'] : ['items', 'Choose products to ship'];
    }

    public static function validParcel(array $parcel, MarketplaceCarrier $carrier = MarketplaceCarrier::FedEx, ?string $service = null): bool
    {
        foreach (['length', 'width', 'height', 'weight'] as $field) {
            if (! is_numeric($parcel[$field] ?? null) || ! is_finite((float) $parcel[$field]) || $parcel[$field] <= 0) {
                return false;
            }
        }
        // Use whole inches for the carrier limit and retain the measured dimensions for the rate.
        $sides = array_map('ceil', [$parcel['length'], $parcel['width'], $parcel['height']]);

        return $parcel['weight'] <= $carrier->maxOunces() && max($sides) <= $carrier->maxLength()
            && 2 * array_sum($sides) - max($sides) <= $carrier->maxGirth($service);
    }

    public static function checkFit(array $item, array $box, MarketplaceCarrier $carrier = MarketplaceCarrier::FedEx): void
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
        if ($carrier->maxOunces() < $item['weight'] + $box['weight']) {
            throw ValidationException::withMessages(['weight' => 'The packed item exceeds '.($carrier->maxOunces() / 16).' lb. Use a different package or offer pickup.']);
        }
    }
}
