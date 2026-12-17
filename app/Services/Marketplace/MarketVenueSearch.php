<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Str;

final class MarketVenueSearch
{
    /** Match public venue names even when each event has a separate seasonal title. */
    public static function matchingSlugs(string $term): array
    {
        $needle = self::normalise($term);
        if (mb_strlen($needle) < 2) {
            return [];
        }

        $matches = [];
        foreach (config('marketplace_venues', []) as $slug => $venue) {
            foreach ([$venue['name'], $venue['place'], ...($venue['aliases'] ?? [])] as $name) {
                if (str_contains(self::normalise($name), $needle)) {
                    $matches[] = $slug;
                    break;
                }
            }
        }

        return $matches;
    }

    private static function normalise(string $term): string
    {
        return Str::of($term)->lower()->replace(['’', "'"], '')->replace('travellers', 'travelers')
            ->replaceMatches('/[^\pL\pN]+/u', ' ')->squish()->toString();
    }
}
