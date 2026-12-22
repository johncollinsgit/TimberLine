<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class MakerShippingSetup
{
    public const SHIPPING_ZONES = [
        'America/New_York' => 'Eastern',
        'America/Chicago' => 'Central',
        'America/Denver' => 'Mountain',
        'America/Phoenix' => 'Arizona',
        'America/Los_Angeles' => 'Pacific',
        'America/Anchorage' => 'Alaska',
        'America/Adak' => 'Aleutian Islands',
        'Pacific/Honolulu' => 'Hawaii',
        'America/Puerto_Rico' => 'Atlantic',
    ];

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

    public static function shippingEstimate(Listing $listing): ?array
    {
        $zone = $listing->maker?->private_details['delivery']['shipping_timezone'] ?? null;
        $days = self::prepDays($listing);
        if (! is_string($zone) || ! isset(self::SHIPPING_ZONES[$zone]) || $days === null || $days < 0 || $days > 90) {
            return null;
        }

        return ['version' => 1, 'weekdays' => $days, 'timezone' => $zone];
    }

    /** Read only the checkout’s original settings and confirmed payment timestamp. */
    public static function shipBy(?Checkout $checkout, ?array $line): ?CarbonImmutable
    {
        $estimate = $line['shipping_estimate'] ?? null;
        if ($checkout?->group_key !== 'shipping' || ! $checkout->paid_at || ! is_array($estimate)
            || ($estimate['version'] ?? null) !== 1) {
            return null;
        }
        $days = $estimate['weekdays'] ?? null;
        $zone = $estimate['timezone'] ?? null;
        if (! is_int($days) || $days < 0 || $days > 90 || ! is_string($zone) || ! isset(self::SHIPPING_ZONES[$zone])) {
            return null;
        }
        $start = $checkout->paid_at->toImmutable()->timezone($zone);

        return $start->addWeekdays($days === 0 && $start->isWeekend() ? 1 : $days)->endOfDay();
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

    public static function checkFit(array $item, array $box): void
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
        if ($item['weight'] + $box['weight'] > 2400) {
            throw ValidationException::withMessages(['weight' => 'The packed item exceeds 150 lb. Use a different package or offer pickup.']);
        }
    }
}
