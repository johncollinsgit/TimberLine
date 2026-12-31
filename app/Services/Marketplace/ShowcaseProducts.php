<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\StaveRise\Showroom;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

// Public maker-controlled links and display pieces. Neither is a stock or checkout signal.
final class ShowcaseProducts
{
    public function items(?Identity $viewer, string $term = ''): Collection
    {
        $shops = collect(config('marketplace-makers', []))->filter(fn ($entry) => isset($entry['clips']))->keys()->push(Showroom::MAKER_SLUG);
        $makers = Maker::where('status', 'approved')->whereIn('slug', $shops)
            ->when($viewer, fn ($q) => $q->whereNotIn('id', app(MakerCommunity::class)->blockedShops($viewer)))
            ->latest('approved_at')->get();
        $result = collect();
        foreach ($makers as $maker) {
            $display = $maker->slug === Showroom::MAKER_SLUG;
            $entries = $display ? $this->pieces() : MakerFeatures::products($maker, null);
            foreach ($entries as $key => $entry) {
                if (! empty($entry['native'])) {
                    continue;
                }
                $category = $entry['category'] ?? config('marketplace-makers.'.$maker->slug.'.collection', 'Locally made');
                $title = $entry['product'];
                $photo = $entry['photo'] ?? null;
                if (! $photo || ($term !== '' && ! Str::contains(implode(' ', [$title, $maker->name, $maker->city, $category, $entry['size'] ?? '']), $term, ignoreCase: true))) {
                    continue;
                }
                $previewPrice = isset($entry['catalog']['price_cents']) ? '$'.number_format($entry['catalog']['price_cents'] / 100, 2).' · ' : '';
                $result->push(['kind' => 'showcase', 'maker' => $maker->slug, 'key' => $maker->id.'|display-'.$key,
                    'approved_at' => $maker->approved_at, 'fresh' => false,
                    'item' => ['title' => $title, 'photo' => $photo, 'url' => $entry['url'], 'category' => $category, 'city' => $maker->city,
                        'caption' => $display ? 'View in showroom' : $previewPrice.'Preview only',
                        'name' => $maker->name, 'avatar' => $maker->avatarUrl() ?? ($display ? null : MakerFeatures::artwork($maker, 'logo.webp'))]]);
            }
        }

        return $result;
    }

    private function pieces(): array
    {
        $pieces = [];
        $photos = config('marketplace-makers.'.Showroom::MAKER_SLUG.'.gallery', []);
        foreach (array_values(Showroom::pieces()) as $i => $piece) {
            $pieces[$piece['slug']] = ['product' => $piece['name'], 'category' => 'Furniture',
                'photo' => $photos[$i]['src'] ?? null, 'url' => route('marketplace.public.shop.stave-rise').'#'.$piece['slug']];
        }

        return $pieces;
    }
}
