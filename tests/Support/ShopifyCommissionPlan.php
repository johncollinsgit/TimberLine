<?php

namespace Tests\Support;

final class ShopifyCommissionPlan
{
    public static function forShop(string $domain, string $shop, string $app): array
    {
        return [
            'shop' => ['id' => $shop, 'myshopifyDomain' => $domain],
            'app' => ['id' => $app],
            'billingPeriod' => 'EVERY_30_DAYS',
            'trialEndsAt' => null,
            'currentBillingCycle' => ['startTime' => now()->subDay()->toISOString(), 'endTime' => now()->addDays(29)->toISOString()],
            'items' => [
                ['handle' => 'markets-makers', 'discount' => null, 'price' => ['__typename' => 'FlatRatePrice', 'currency' => 'USD', 'active' => true, 'amount' => '0.0']],
                ['handle' => 'markets_makers_commission_cent', 'discount' => null, 'price' => [
                    '__typename' => 'TieredPrice', 'currency' => 'USD', 'active' => true,
                    'tiers' => [['upTo' => null, 'amount' => '0', 'amountPerUnit' => '0.01']],
                ]],
            ],
        ];
    }
}
