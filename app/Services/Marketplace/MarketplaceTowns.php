<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Str;

/** Public place names and Census centers shared by the signup form and local market preview. */
final class MarketplaceTowns
{
    public static function places(): array
    {
        return json_decode(file_get_contents(resource_path('data/marketplace/night-watch-towns.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function match(string $town, array $places): ?string
    {
        $town = Str::lower(Str::squish(str_replace(',', ' ', $town)));
        if ($town === '') {
            return null;
        }
        $town = str_replace(['south carolina', 'north carolina', 'georgia'], ['sc', 'nc', 'ga'], $town);
        $town = in_array($town, ['tr', 'tr sc'], true) ? 'travelers rest sc' : $town;
        $matches = array_filter($places, static fn ($key) => in_array($town, [
            Str::lower(Str::before($key, ',')), Str::lower(str_replace(',', '', $key)),
        ], true), ARRAY_FILTER_USE_KEY);

        // A city like Saluda exists in two states. Keep the town open for the maker to specify.
        return count($matches) === 1 ? array_key_first($matches) : null;
    }
}
