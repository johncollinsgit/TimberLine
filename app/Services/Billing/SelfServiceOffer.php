<?php

namespace App\Services\Billing;

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use Illuminate\Support\Facades\Schema;

/** Resolve pricing from server-side provisioning. A link or session is never billing authority. */
final class SelfServiceOffer
{
    public static function forTenant(Tenant|int $tenant): array
    {
        if (! Schema::hasTable('tenant_access_profiles')) {
            return [];
        }
        $profile = TenantAccessProfile::withoutGlobalScopes()
            ->where('tenant_id', $tenant instanceof Tenant ? $tenant->id : $tenant)->first();
        $metadata = (array) $profile?->metadata;
        if (($metadata['self_service_registration'] ?? false) !== true) {
            return [];
        }
        $key = $metadata['self_service_offer'] ?? 'standard';

        return match ($key) {
            'store' => StorePricing::forProfile($profile),
            'standard' => (array) config('module_catalog.offers.standard', []),
            default => [],
        };
    }

    /** Versionless and v2 quotes predate Store and are permanently Standard. */
    public static function keyForQuote(array $quote): string
    {
        if (($quote['quote_hash_version'] ?? null) === 3) {
            return ($quote['offer_key'] ?? '') === 'store' ? 'store' : '';
        }

        return ! array_key_exists('offer_key', $quote) && in_array($quote['quote_hash_version'] ?? null, [null, 2], true)
            ? 'standard' : '';
    }
}
