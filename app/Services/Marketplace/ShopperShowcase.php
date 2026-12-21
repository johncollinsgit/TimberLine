<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class ShopperShowcase
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('marketplace.basket_design_preview') === true;
    }

    public static function eligible(int $id): Builder
    {
        return CommunityEntry::visible()->where('published_at', '<=', now())
            ->where('identity_id', $id)->where('actor_kind', 'customer')
            ->whereNull('parent_id')->whereNull('maker_id')->whereNull('market_id')
            ->whereNotIn('id', \Illuminate\Support\Facades\DB::table('marketplace_circle_posts')->select('entry_id'));
    }

    public static function choices(?object $person): array
    {
        return json_decode($person?->showcase ?? '{}', true) ?: [];
    }

    public static function selection(Identity $member, array $data): string
    {
        $ids = array_values(array_map('intval', $data['profile_posts'] ?? []));
        if (count($ids) !== self::eligible($member->id)->whereKey($ids)->count()) {
            throw ValidationException::withMessages(['profile_posts' => 'Choose only your own published posts.']);
        }

        $url = $data['pinned_product'] ?? null;
        $listing = null;
        if ($url) {
            $path = parse_url($url, PHP_URL_PATH);
            if (isset($data['spotlight_id']) && is_string($path) && preg_match('~^/products/([a-zA-Z0-9_-]+)/?$~D', $path, $parts)
                && parse_url($url, PHP_URL_HOST) === request()->getHost()) {
                $listing = Listing::publiclyVisible()->where('stock_quantity', '>', 0)->where('slug', $parts[1])->first();
            }
            if (! $listing) {
                throw ValidationException::withMessages(['pinned_product' => 'Select a pinned post and paste an in-stock product link from this site.']);
            }
        }

        return json_encode(['town' => $data['public_town'] ?? null, 'posts' => $ids,
            'pin' => (int) ($data['spotlight_id'] ?? 0), 'listing' => $listing?->id], JSON_THROW_ON_ERROR);
    }

    public static function product(?object $person): ?Listing
    {
        $choices = self::choices($person);
        if (empty($choices['listing']) || (int) $person->spotlight_id !== ($choices['pin'] ?? null)) {
            return null;
        }

        return Listing::publiclyVisible()->where('stock_quantity', '>', 0)->with('maker')->find($choices['listing']);
    }

    public static function timeline(int $target, object $person, ?Identity $viewer): array
    {
        $choices = self::choices($person);
        $ids = array_values(array_filter([$person->spotlight_id, ...($choices['posts'] ?? [])]));
        $stories = self::eligible($target)->whereKey($ids)->forFeed($viewer)
            ->orderByRaw('case when id = ? then 0 else 1 end', [$person->spotlight_id ?? 0])
            ->latest('published_at')->latest('id')->get();
        $photos = $stories->filter(fn ($post) => $post->photo !== null);
        $find = $stories->contains('id', $person->spotlight_id) ? self::product($person) : null;
        $town = $choices['town'] ?? null;

        return compact('stories', 'photos', 'town', 'find');
    }
}
