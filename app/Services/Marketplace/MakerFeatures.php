<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Storage;

/** Staff-produced features are independent of the owner's Studio posts and checkout listings. */
final class MakerFeatures
{
    public static function available(Maker $maker): array
    {
        $clips = config('marketplace-makers.'.$maker->slug.'.clips');
        if (! $clips || $maker->status !== 'approved' || ! MakerVideo::invited($maker->id)
            || ! preg_match('/^[a-z0-9-]+$/D', $maker->slug)) {
            return [];
        }
        $folder = self::folder($maker);
        $disk = Storage::disk('marketplace_video');
        if (! $disk->exists($folder.'/edition.json')) {
            return [];
        }
        $edition = json_decode($disk->get($folder.'/edition.json'), true);
        if (($edition['maker'] ?? null) !== $maker->id || ($edition['slug'] ?? null) !== $maker->slug
            || ($edition['clips'] ?? []) !== array_keys($clips)) {
            return [];
        }

        return $clips + config('marketplace-makers.'.$maker->slug.'.products', []);
    }

    public static function folder(Maker $maker): string
    {
        return 'editorial/'.$maker->id.'/'.$maker->slug;
    }

    public static function visible(Maker $maker, ?Identity $viewer): array
    {
        $clips = self::available($maker);
        if (! $clips || ($viewer && app(MakerCommunity::class)->blockedShops($viewer)->where('maker_id', $maker->id)->exists())) {
            return [];
        }

        return array_diff_key($clips, $maker->private_details['hidden_features'] ?? []);
    }

    public static function artwork(Maker $maker, string $name): string
    {
        return route('marketplace.public.maker.feature.asset', [$maker->slug, $name]);
    }
}
