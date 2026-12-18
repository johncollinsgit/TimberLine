<?php

namespace App\Services\Billing;

use App\Models\TenantAccessProfile;
use App\Models\TenantBillingFulfillment;
use App\Models\TenantCommercialOverride;
use App\Services\Onboarding\SelfServiceTrialService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

final class StorePricing
{
    public static function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::create(2027, 2, 1, 0, 0, 0, 'America/New_York');
    }

    public static function introductory(): bool
    {
        return now()->lt(self::cutoff());
    }

    public static function current(): array
    {
        return self::introductory() ? self::original() : self::regular();
    }

    public static function regular(): array
    {
        return array_replace(self::original(), (array) config('module_catalog.store_regular_pricing'));
    }

    private static function original(): array
    {
        return (array) config('module_catalog.offers.store');
    }

    public static function forProfile(TenantAccessProfile $profile): array
    {
        $id = (int) $profile->tenant_id;
        $mapping = Schema::hasTable('tenant_commercial_overrides')
            ? TenantCommercialOverride::withoutGlobalScopes()->where('tenant_id', $id)->value('billing_mapping')
            : null;
        $intent = (array) data_get($mapping, 'self_service_purchase', []);
        if (self::matchesPurchase($id, $intent)) {
            return $intent['quote']['offer_version'] === self::original()['version'] ? self::original() : self::regular();
        }

        // The original clock is already verified against the workspace audit.
        // Expiry ends editing privileges, never the price promised at trial start.
        if (! self::introductory() && isset($profile->metadata['self_service_trial'])) {
            $trial = app(SelfServiceTrialService::class)->status($id);
            if ($trial['started_at'] && CarbonImmutable::parse($trial['started_at'])->lt(self::cutoff())) {
                return self::original();
            }
        }

        return self::current();
    }

    /** A valid old quote on its own is not an agreement for the current checkout. */
    public static function matchesPurchase(int $tenantId, array $intent): bool
    {
        $status = match ($intent['status'] ?? null) {
            'pending' => 'checkout_pending',
            'paid' => 'applied',
            'suspended' => 'suspended',
            default => null,
        };
        $quote = (array) ($intent['quote'] ?? []);
        $request = (array) ($intent['request'] ?? []);
        if (! $status || ! is_string($intent['id'] ?? null) || empty($intent['id']) || ! is_int($intent['fulfillment_id'] ?? null)
            || ($quote['tenant_id'] ?? null) !== $tenantId || ($quote['actor_id'] ?? null) !== ($intent['actor_id'] ?? null)
            || SelfServiceOffer::keyForQuote($quote) !== 'store' || ! SelfServiceStandardPurchaseService::validFrozenQuote($quote)
            || ($request['metadata[purchase_id]'] ?? null) !== $intent['id']
            || ($request['metadata[quote_hash]'] ?? null) !== $quote['quote_hash']
            || ($request['line_items[0][price_data][unit_amount]'] ?? null) !== $quote['monthly_cents']
            || ($request['line_items[0][price_data][currency]'] ?? null) !== $quote['currency']
            || ($request['line_items[0][price_data][recurring][interval]'] ?? null) !== 'month'
            || ($request['line_items[0][price_data][recurring][interval_count]'] ?? 1) !== 1
            || ($request['line_items[0][quantity]'] ?? null) !== 1) {
            return false;
        }
        foreach (array_keys($request) as $key) {
            if (str_starts_with((string) $key, 'line_items') && ! str_starts_with($key, 'line_items[0][')) {
                return false;
            }
        }

        return TenantBillingFulfillment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->whereKey($intent['fulfillment_id'])
            ->where('desired_plan_key', 'store')->where('provider', 'stripe')->where('status', $status)
            ->where('state_hash', hash('sha256', $intent['id']))->exists();
    }

    public static function matchesQuote(array $quote): bool
    {
        foreach ([self::original(), self::regular()] as $offer) {
            if (($quote['offer_version'] ?? null) === $offer['version']
                && ($quote['monthly_cents'] ?? null) === $offer['monthly_cents']
                && ($quote['setup_cents'] ?? null) === 0
                && ($quote['currency'] ?? null) === 'usd') {
                return true;
            }
        }

        return false;
    }

    public static function termsVersion(array $offer): string
    {
        return $offer['version'] === self::regular()['version']
            ? 'everbranch-'.$offer['version']
            : (string) config('self_service_purchase.store_terms_version');
    }
}
