<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use Illuminate\Support\Collection;

class CommunityPhotography
{
    public function __construct(private MakerProfile $profiles) {}

    public function maker(?Maker $maker): ?array
    {
        if (! $maker || $maker->status !== 'approved' || ! ($src = $this->profiles->coverImage($maker))) {
            return null;
        }

        $photos = $this->profiles->photos($maker);
        $alt = $photos ? reset($photos) : match ($src) {
            '/images/marketplace/modern-forestry/pouring-candles.webp' => 'Candle jars being hand-poured in the Modern Forestry studio',
            '/images/marketplace/channels/carolina-barrel-co-hrcgig-cover.webp' => 'Carolina Barrel Co. barrel furniture',
            default => $maker->name.' on Markets & Makers',
        };

        return ['src' => $src, 'alt' => $alt,
            'credit' => $maker->name, 'url' => route('marketplace.public.maker', $maker->slug)];
    }

    public function discover(): Collection
    {
        $makers = Maker::where('status', 'approved')->whereIn('slug', array_keys(config('marketplace_editorial_shop.makers', [])))
            ->orderBy('name')->get();

        return $makers->map(fn ($maker) => $this->maker($maker))->filter()->values();
    }

    public function craft(string $subject): array
    {
        [$alt, $credit, $source] = match ($subject) {
            'flowers' => ['Paper-wrapped flower bouquets in buckets', 'Carolin Wenske', 'https://www.pexels.com/photo/bouquets-of-flowers-in-buckets-20079575/'],
            'handwoven' => ['Handwoven baskets on a market table', 'Mukhtar Shuaib Mukhtar', 'https://www.pexels.com/photo/colorful-handwoven-baskets-display-on-market-stall-29681893/'],
            'holiday' => ['A holiday stall trimmed with ornaments and warm lights', 'Molnár Tamás Photography™', 'https://www.pexels.com/photo/festive-christmas-market-stall-in-budapest-35369486/'],
            'houses' => ['Painted ceramic houses at a craft stall', 'Natalia Sevruk', 'https://www.pexels.com/photo/colorful-ceramic-houses-at-outdoor-market-stall-41685632/'],
            'vegetables' => ['Market baskets filled with summer squash and peppers', 'Natalia S', 'https://www.pexels.com/photo/vibrant-farmers-market-with-fresh-vegetables-28991059/'],
            'ceramics' => ['Handmade ceramic mugs on a wooden display table', 'Mathias Reding', 'https://www.pexels.com/photo/artisanal-ceramic-mugs-on-wooden-table-in-amsterdam-31452624/'],
            'art-prints' => ['Hands at work on a colorful linocut print', 'sury Onaly', 'https://www.pexels.com/photo/hands-creating-vibrant-linocut-art-prints-outdoors-31092838/'],
            'candles' => ['A candle maker at work with glass jars', 'Yan Krukau', 'https://www.pexels.com/photo/person-making-candle-in-glass-cup-7234429/'],
        };

        return ['src' => asset('images/marketplace/categories/'.$subject.'.jpg'), 'alt' => $alt, 'credit' => $credit, 'url' => $source];
    }
}
