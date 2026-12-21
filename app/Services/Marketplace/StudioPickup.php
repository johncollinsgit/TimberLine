<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use Carbon\CarbonImmutable;

/** Reviewed studio information is independent of inventory and permission to offer pickup. */
final class StudioPickup
{
    private function profiles(): array
    {
        return (array) (Setting::find(1)?->readiness['studio_pickups'] ?? []);
    }

    public function deliveryLocation(Maker $maker, ?int $listingId = null): ?PickupLocation
    {
        $profile = $this->profiles()[$maker->id] ?? [];
        $id = $profile['pickup_id'] ?? null;
        $item = $profile['listing_id'] ?? null;
        if (! is_int($id) || ! is_int($item) || ($listingId !== null && $listingId !== $item)
            || ! $this->permits($maker, $id, $item) || Market::where('pickup_location_id', $id)->exists()
            || ! $maker->listings()->whereKey($item)->whereJsonContains('pickup_location_ids', $id)->exists()) {
            return null;
        }

        return PickupLocation::where('active', true)->where('address', $profile['address'] ?? null)->find($id);
    }

    public function permits(Maker $maker, int $location, ?int $listingId = null): bool
    {
        $reviewedListing = null;
        foreach ($this->profiles() as $id => $profile) {
            if ((int) ($profile['pickup_id'] ?? 0) !== $location) {
                continue;
            }
            if ((int) $id !== $maker->id || ! $this->matches($maker, $profile)
                || ($listingId !== null && ($profile['listing_id'] ?? null) !== $listingId)) {
                return false;
            }
            $reviewedListing = $profile['listing_id'] ?? null;
        }

        // Losing or reassigning the profile must not turn a staged studio into a shared pickup.
        $cache = request()->attributes;
        if (! $cache->has(StudioPickupDraft::ACTION)) {
            $cache->set(StudioPickupDraft::ACTION, Audit::where('action', StudioPickupDraft::ACTION)
                ->get(['subject_id', 'details'])->pluck('details', 'subject_id'));
        }
        $stage = $cache->get(StudioPickupDraft::ACTION)->get($location);

        return ! $stage || ($stage['maker'] === $maker->id && $stage['tenant'] === (int) $maker->tenant_id && $stage['listing'] === $reviewedListing);
    }

    public function matchesStock(Maker $maker, int $listingId, string $location, string $variant): bool
    {
        $profile = $this->profiles()[$maker->id] ?? null;
        if (! is_array($profile) || ((int) ($profile['listing_id'] ?? 0) !== $listingId
            && ($profile['variant_gid'] ?? null) !== $variant)) {
            return true;
        }

        return $this->matches($maker, $profile)
            && ($profile['listing_id'] ?? null) === $listingId
            && ($profile['location_gid'] ?? null) === $location
            && ($profile['variant_gid'] ?? null) === $variant;
    }

    public function stockPickup(Maker $maker, int $listingId, array $binding): ?int
    {
        $profile = $this->profiles()[$maker->id] ?? [];
        if (! $this->matches($maker, $profile) || ($profile['listing_id'] ?? null) !== $listingId
            || ($profile['location_gid'] ?? null) !== $binding['location']
            || ($profile['variant_gid'] ?? null) !== 'gid://shopify/ProductVariant/'.$binding['variant']) {
            return null;
        }

        return $profile['pickup_id'] ?? null;
    }

    private function matches(Maker $maker, array $profile): bool
    {
        return $maker->status === 'approved' && $maker->tenant_id
            && ($profile['tenant_id'] ?? null) === (int) $maker->tenant_id
            && ($profile['maker_slug'] ?? null) === $maker->slug;
    }

    public function forProduct(Maker $maker, array $item): ?array
    {
        if (($item['stock_status'] ?? null) !== 'available' || ($item['maker_slug'] ?? null) !== $maker->slug) {
            return null;
        }
        $profile = $this->profiles()[$maker->id] ?? null;
        if (! is_array($profile) || ! $this->matches($maker, $profile)
            || ! isset($profile['product_slug'], $profile['variant_gid'], $profile['address'], $profile['google_maps'])
            || $profile['product_slug'] !== ($item['slug'] ?? null)
            || ! preg_match('/^variant=([0-9]+)$/D', parse_url($item['product_url'] ?? '', PHP_URL_QUERY) ?: '', $variant)
            || $profile['variant_gid'] !== 'gid://shopify/ProductVariant/'.$variant[1]
            || ! filter_var($profile['google_maps'], FILTER_VALIDATE_URL)
            || ! str_starts_with($profile['google_maps'], 'https://www.google.com/maps/place/')
            || ! in_array($profile['time_zone'] ?? '', timezone_identifiers_list(), true)) {
            return null;
        }

        $today = CarbonImmutable::today($profile['time_zone']);
        $review = $profile['reviewed_on'] ?? '';
        // Holiday information and old observations must never turn into a collection promise.
        $recent = is_string($review) && $review >= $today->subDays(29)->toDateString() && $review <= $today->toDateString();
        $closed = collect($profile['closed_dates'] ?? [])->filter(fn ($d) => is_string($d)
            && $d >= $today->toDateString() && $d <= $today->addDays(7)->toDateString()
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $d, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]))->sort()->first();

        return [
            'address' => $profile['address'], 'maps' => $profile['google_maps'],
            'hours' => $recent ? ($profile['regular_hours'] ?? null) : null,
            'closure' => $closed ? CarbonImmutable::parse($closed, $profile['time_zone'])->format('M j') : null,
        ];
    }
}
