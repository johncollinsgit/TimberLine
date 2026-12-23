<?php

namespace App\Services\Marketplace;

final class MarketplaceInvitations
{
    /** The public cards and share sheet must always point at the same four clean URLs. */
    public static function cards(): array
    {
        if (MarketplaceBrand::basket() && ! MarketplaceBrand::tent()) {
            return [];
        }

        $cards = [
            'community' => ['Community', 'Join our community', 'Meet makers, share your finds and cheer on small businesses in your neighborhood.', 'Good people. Handmade things.'],
            'shopper' => ['Shopper', 'Shop handmade goods', 'Discover handmade goods and follow the people behind them.', 'Your favorite market, every day.'],
            'maker' => ['Maker', 'Start your maker page', 'Share your craft, grow your following and find your next market.', 'Keep selling between market days.'],
            'organizer' => ['Organizer', 'Organize a market', 'Discover makers, manage applications and grow attendance.', 'Bring your market to life online.'],
        ];
        $origin = rtrim(route('marketplace.public.home'), '/');
        foreach ($cards as $key => [$label, $title, $description, $headline]) {
            $url = $origin.'/join'.($key === 'community' ? '' : '/'.$key);
            $image = $origin.'/images/marketplace/tent/invitations/'.$key.'.jpg';
            $cards[$key] = compact('label', 'title', 'description', 'headline', 'url', 'image');
        }

        return $cards;
    }
}
