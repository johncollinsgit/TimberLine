<?php

namespace App\Services\Shipping;

use App\Models\Tenant;
use App\Models\WebsiteCatalogSourceMapping;

final class ModernForestryVessel
{
    private const SHOP = 'modernforestry.myshopify.com';

    private const VARIANT = '16oz Cotton Wick';

    public function reference(Tenant $tenant): ?array
    {
        if ($tenant->slug !== 'modern-forestry') {
            return null;
        }

        return [
            'name' => '16 oz candle jar',
            'supplier' => 'Fillmore Container',
            'item' => 'A16-08C~CASE12',
            'product_url' => 'https://www.fillmorecontainer.com/a16-08c-case12ct-12-oz.html',
            'glass' => '3.07 in outside diameter × 5.29 in high',
            'finished' => 'Approximately 3 in at the widest point × 5.5 in high',
            'case' => '12.5 × 9.75 × 6 in (length × width × height)',
            'purchase_source' => 'Supplier confirmation 735149 · November 18, 2026',
            'finished_source' => 'Modern Forestry shipping team · October 28, 2026',
        ];
    }

    public function applyToOrder(Tenant $tenant, array $order, ?int $nativeSiteId = null): array
    {
        $order['vessel_spec'] = $this->reference($tenant);
        if (! $order['vessel_spec']) {
            return $order;
        }
        $localIds = $nativeSiteId
            ? $this->nativeVariantIds($tenant, $nativeSiteId, array_column($order['lines'], 'native_variant_id'))
            : [];
        $reviewed = config('modern_forestry_vessels.cotton_16oz');

        foreach ($order['lines'] as $index => $line) {
            if (($line['requires_shipping'] ?? null) !== true || ($line['variant'] ?? null) !== self::VARIANT) {
                continue;
            }
            $variant = (string) ($line['source_variant_id'] ?? '');
            $product = (string) ($line['source_product_id'] ?? '');
            $sourceMatch = ($order['source_shop'] ?? null) === self::SHOP
                && isset($reviewed[$variant]) && $reviewed[$variant] === $product;
            if ($sourceMatch || in_array((int) ($line['native_variant_id'] ?? 0), $localIds, true)) {
                $order['lines'][$index]['vessel_match'] = true;
            }
        }

        return $order;
    }

    /** @return list<int> */
    public function nativeVariantIds(Tenant $tenant, int $siteId, array $ids): array
    {
        if ($tenant->slug !== 'modern-forestry' || $ids === []) {
            return [];
        }
        $gids = array_map(fn ($id) => 'gid://shopify/ProductVariant/'.$id, array_keys(config('modern_forestry_vessels.cotton_16oz')));

        return WebsiteCatalogSourceMapping::query()->forTenantId($tenant->id)
            ->where('website_catalog_source_mappings.tenant_site_id', $siteId)
            ->where('provider', 'shopify')->where('source_shop', self::SHOP)->where('source_type', 'variant')
            ->whereIn('source_gid', $gids)->whereIn('website_product_variant_id', $ids)
            ->join('website_product_variants as v', 'v.id', '=', 'website_catalog_source_mappings.website_product_variant_id')
            ->join('website_products as p', 'p.id', '=', 'v.website_product_id')
            ->where('v.tenant_id', $tenant->id)->where('p.tenant_id', $tenant->id)->where('p.tenant_site_id', $siteId)
            ->where('p.product_type', 'physical')->where('v.title', self::VARIANT)
            ->pluck('v.id')->map(fn ($id) => (int) $id)->all();
    }
}
