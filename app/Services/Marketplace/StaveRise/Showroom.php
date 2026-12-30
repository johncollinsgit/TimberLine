<?php

namespace App\Services\Marketplace\StaveRise;

use App\Models\Marketplace\Maker;

final class Showroom
{
    public const MAKER_SLUG = 'stave-and-rise';

    public const WOOD = ['natural' => 'Natural wood · Black bands', 'walnut' => 'Dark walnut · Antique bands', 'burnt' => 'Burnt wood · Black bands'];

    public static function visible(): bool
    {
        return Maker::where('slug', self::MAKER_SLUG)->where('status', 'approved')->exists();
    }

    public static function pieces(): array
    {
        $options = ['standard' => 'Standard'];
        $rows = [
            'lift-barrel' => ['Cocktail Bar', 'Two oak shelves lift into reach for serving. Lower the bottles beneath the round top when the evening winds down.', self::WOOD],
            'wine-display-lift-barrel' => ['Wine Display', 'Bottles rest on their sides in wooden cradles. Raise the rack to choose a bottle, then tuck it inside the barrel.', self::WOOD],
            'lift-arcade-barrel' => ['Lift Arcade', 'A vertical screen rises above the barrel. The joystick and buttons sit just in front of the player.', self::WOOD],
            'dartboard-lift-barrel' => ['Dartboard', 'Raise the cabinet and open the wood doors to reveal the board. Close it up after the last throw.', self::WOOD],
            'barrel-cocktail-arcade-table' => ['Two-Sided Cocktail Arcade', 'Sit opposite one another at a barrel table with controls on both sides and a fitted glass top.', $options],
            'convertible-lift-barrel-bar' => ['Convertible Lift Barrel Bar', 'Open the side door to the bottle cabinet or raise the serving shelf above the barrel.', $options],
        ];
        $products = [];
        foreach ($rows as $slug => [$name, $description, $finishes]) {
            $products[$slug] = compact('slug', 'name', 'description', 'finishes') + ['variants' => []];
        }

        return $products;
    }
}
