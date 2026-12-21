<?php

namespace App\Services\Marketplace;

final class MarketplaceMailBrand
{
    public static function preview(): bool
    {
        return app()->environment('local', 'testing') && config('marketplace.basket_design_preview') === true;
    }

    public static function name(): string
    {
        return self::preview() ? 'Maker & Basket' : 'Markets & Makers';
    }
}
