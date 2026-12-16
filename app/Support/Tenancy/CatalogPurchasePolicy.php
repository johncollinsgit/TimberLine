<?php

namespace App\Support\Tenancy;

/** Commercial availability is separate from approved pricing and existing access. */
class CatalogPurchasePolicy
{
    /** A packaged plan cannot be charged again through overlapping legacy products. */
    public static function conflictsWithOffer(array $offer, string $moduleKey = '', string $addonKey = ''): bool
    {
        if ($offer === []) {
            return false;
        }
        $modules = $addonKey === '' ? [] : (array) config('module_catalog.addons.'.strtolower(trim($addonKey)).'.modules', []);

        return ($offer['key'] ?? null) === 'store'
            || array_intersect([$moduleKey, ...$modules], $offer['included_module_keys'] ?? []) !== [];
    }

    public static function addonEnabled(string $addonKey): bool
    {
        $definition = config('module_catalog.addons.'.strtolower(trim($addonKey)));

        return is_array($definition) && (bool) ($definition['purchase_enabled'] ?? true);
    }

    public static function moduleEnabled(string $moduleKey): bool
    {
        foreach ((array) config('module_catalog.addons', []) as $key => $definition) {
            if (is_array($definition) && in_array($moduleKey, (array) ($definition['modules'] ?? []), true)
                && ! self::addonEnabled((string) $key)) {
                return false;
            }
        }

        return true;
    }
}
