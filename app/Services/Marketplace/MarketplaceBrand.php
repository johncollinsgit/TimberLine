<?php

namespace App\Services\Marketplace;

use InvalidArgumentException;

final class MarketplaceBrand
{
    private const PROFILES = [
        'markets' => ['name' => 'Markets & Makers', 'primary' => 'marketsandmakers.com', 'alternate' => 'makerandbasket.com', 'art' => 'tent'],
        'basket' => ['name' => 'Maker & Basket', 'primary' => 'makerandbasket.com', 'alternate' => 'marketsandmakers.com', 'art' => 'basket'],
    ];

    public static function profile(): array
    {
        $key = config('marketplace.profile');

        // Blank preserves the transitional Basket identity on the original host for rollback.
        if ($key === null || $key === '') {
            return array_replace(self::PROFILES['basket'], [
                'primary' => self::PROFILES['markets']['primary'],
                'alternate' => self::PROFILES['markets']['alternate'],
            ]);
        }

        return self::PROFILES[$key] ?? throw new InvalidArgumentException('Unknown marketplace profile.');
    }

    public static function live(): bool
    {
        return app()->environment('production')
            && config('marketplace.enabled')
            && config('marketplace.host') === self::profile()['primary']
            && config('marketplace.basket_brand_live') === true;
    }

    /** Existing design and feature gate, independent of the selected artwork. */
    public static function basket(): bool
    {
        return self::live() || (app()->environment('local', 'testing') && config('marketplace.basket_design_preview') === true);
    }

    public static function name(): string
    {
        return self::basket() ? self::profile()['name'] : 'Markets & Makers';
    }

    public static function spoken(): string
    {
        return str_replace('&', 'and', self::name());
    }

    public static function tent(): bool
    {
        return self::basket() && self::profile()['art'] === 'tent';
    }

    public static function directory(): string
    {
        return self::basket() ? self::profile()['art'].'/' : '';
    }

    public static function mark(): string
    {
        return self::tent() ? '/images/marketplace/tent/mark.svg' : '/images/marketplace/basket/basket.svg';
    }

    public static function art(string $file): string
    {
        return '/images/marketplace/'.self::directory().$file;
    }
}
