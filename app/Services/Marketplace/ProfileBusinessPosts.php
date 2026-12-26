<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProfileBusinessPosts
{
    /** The caller scopes to selected post IDs, published originals, and this person's identity. */
    public static function includeShared(Builder $query, int $target, Collection $affiliations): void
    {
        $shops = $affiliations->pluck('maker_id')->filter();
        if ($shops->isNotEmpty()) {
            $query->orWhere(fn (Builder $posts) => $posts->where('identity_id', $target)
                ->where('actor_kind', 'maker')->whereNull('market_id')->whereIn('maker_id', $shops));
        }
    }

    public static function visibleRoles(int $identity, object $profile): Collection
    {
        return ShopperShowcase::affiliations($identity, ShopperShowcase::choices($profile)['affiliations'] ?? []);
    }

    public static function shops(int $identity): Collection
    {
        if (! ShopperShowcase::enabled()) {
            return collect();
        }
        $profile = DB::table('marketplace_social_people')->where('identity_id', $identity)
            ->where('discoverable', true)->first(['showcase']);

        return $profile ? self::visibleRoles($identity, $profile)->pluck('maker_id')->filter() : collect();
    }

    /** Called only on creation under the author's identity lock. Never clone the post or skip review. */
    public static function select(CommunityEntry $post, int $shop): void
    {
        $profile = DB::table('marketplace_social_people')->where('identity_id', $post->identity_id)
            ->where('discoverable', true)->lockForUpdate()->first();
        if (! $profile || $post->actor_kind !== 'maker' || $post->maker_id !== $shop
            || ! self::visibleRoles($post->identity_id, $profile)->containsStrict('maker_id', $shop)) {
            throw ValidationException::withMessages(['share_shop' => 'Link this shop to your public profile first, or turn off sharing.']);
        }
        ShopperShowcase::setPost($profile, $post->id, true);
    }
}
