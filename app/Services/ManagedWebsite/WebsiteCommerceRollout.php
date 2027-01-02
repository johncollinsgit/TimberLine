<?php

namespace App\Services\ManagedWebsite;

use App\Models\Tenant;

/** The checkout switch stays authoritative even during a one-workspace pilot. */
final class WebsiteCommerceRollout
{
    public static function restricted(): bool
    {
        return config('managed_website.commerce_pilot_tenant_id') !== 'all';
    }

    public static function generalRelease(): bool
    {
        return (bool) config('managed_website.commerce_enabled', false)
            && ! self::restricted();
    }

    public static function storefront(Tenant $tenant): bool
    {
        if (self::generalRelease()) {
            return true;
        }

        $pilot = config('managed_website.commerce_pilot_tenant_id');

        return (bool) config('managed_website.commerce_enabled', false)
            && is_string($pilot) && preg_match('/^[1-9][0-9]*$/D', $pilot)
            && $pilot === (string) $tenant->id
            && (bool) config('managed_website.commerce_operations_enabled')
            && in_array((int) $tenant->id, (array) config('managed_website.commerce_operations_tenant_ids', []), true);
    }
}
