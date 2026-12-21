<?php

namespace App\Services\Marketplace;

final class MarketplaceBrand
{
    public static function live(): bool
    {
        return app()->environment('production')
            && config('marketplace.enabled')
            && config('marketplace.host') === 'marketsandmakers.com'
            && config('marketplace.basket_brand_live') === true;
    }

    public static function basket(): bool
    {
        return self::live() || (app()->environment('local', 'testing') && config('marketplace.basket_design_preview') === true);
    }

    public static function name(): string
    {
        return self::basket() ? 'Maker & Basket' : 'Markets & Makers';
    }
}
