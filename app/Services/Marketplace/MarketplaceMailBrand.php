<?php

namespace App\Services\Marketplace;

final class MarketplaceMailBrand
{
    public static function preview(): bool
    {
        return MarketplaceBrand::basket();
    }

    public static function name(): string
    {
        return MarketplaceBrand::name();
    }
}
