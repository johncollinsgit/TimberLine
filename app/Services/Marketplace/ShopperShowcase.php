<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ShopperShowcase
{
    public static function enabled(): bool
    {
        return MarketplaceBrand::basket();
    }

    public static function eligible(int $id): Builder
    {
        return self::shareable($id, collect());
    }

    /** Include business posts only for the member's explicitly displayed, current assignments. */
    public static function shareable(int $target, Collection $affiliations): Builder
    {
        return CommunityEntry::visible()->where('published_at', '<=', now())
            ->where('identity_id', $target)->whereNull('parent_id')
            ->whereNotIn('id', DB::table('marketplace_circle_posts')->select('entry_id'))
            ->where(function (Builder $query) use ($target, $affiliations) {
                $query->where(fn ($personal) => $personal->where('actor_kind', 'customer')->whereNull('maker_id')->whereNull('market_id'));
                if ($affiliations->isNotEmpty()) {
                    ProfileBusinessPosts::includeShared($query, $target, $affiliations);
                }
            });
    }

    public static function choices(?object $person): array
    {
        return json_decode($person?->showcase ?? '{}', true) ?: [];
    }

    /** Only return live assignments. The saved choice is a membership key, never a claim or business name. */
    public static function affiliations(int $target, ?array $selected = null, ?Identity $viewer = null): Collection
    {
        if ($selected === []) {
            return collect();
        }

        $verified = self::verifiedRoles([$target], $viewer)->get($target, collect());

        return $selected === null ? $verified : $verified->only($selected);
    }

    /** Group verified assignments by person, retaining the original membership keys. */
    public static function verifiedRoles(array $ids, ?Identity $viewer): Collection
    {
        $makers = Membership::whereIn('identity_id', $ids)->where(['active' => true, 'role' => 'owner'])
            ->whereHas('identity', fn ($q) => $q->where('active', true))
            ->when($viewer, fn ($q) => $q->whereNotIn('maker_id', app(MakerCommunity::class)->blockedShops($viewer)))
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))
            ->with(['maker' => fn ($q) => $q->where('status', 'approved')->select('id', 'slug', 'name')])
            ->get(['id', 'identity_id', 'maker_id'])->filter(fn ($membership) => $membership->maker)
            ->mapWithKeys(fn ($membership) => ['maker:'.$membership->id => [
                'identity_id' => $membership->identity_id, 'maker_id' => $membership->maker->id, 'market_id' => null,
                'role' => 'Maker', 'name' => $membership->maker->name,
                'url' => route('marketplace.public.maker', $membership->maker->slug),
            ]]);
        $published = fn ($q) => $q->where('status', 'published')->whereNull('superseded_by_market_id');
        $organizers = MarketOrganizer::whereIn('identity_id', $ids)->where(['status' => 'approved'])
            ->whereHas('identity', fn ($q) => $q->where('active', true))
            ->whereHas('market', $published)
            ->with(['market' => fn ($q) => $published($q)->select('id', 'slug', 'name', 'starts_at', 'timezone')])
            ->get(['id', 'identity_id', 'market_id'])->filter(fn ($assignment) => $assignment->market)
            ->sortByDesc('market.starts_at')->mapWithKeys(fn ($assignment) => ['market:'.$assignment->id => [
                'identity_id' => $assignment->identity_id, 'maker_id' => null, 'market_id' => $assignment->market->id,
                'role' => 'Organizer team',
                'name' => $assignment->market->name.' · '.$assignment->market->starts_at->timezone($assignment->market->timezone)->format('M j, Y'),
                'url' => route('marketplace.public.markets.show', $assignment->market->slug),
            ]]);

        return $makers->union($organizers)->groupBy('identity_id', preserveKeys: true)
            ->map(fn ($roles) => $roles->map(fn ($role) => array_diff_key($role, ['identity_id' => true])));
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

        $affiliations = array_values($data['affiliations'] ?? []);
        if (count($affiliations) !== self::affiliations($member->id, $affiliations)->count()) {
            throw ValidationException::withMessages(['affiliations' => 'Choose only your currently verified roles.']);
        }

        return json_encode(['affiliations' => $affiliations, 'town' => $data['public_town'] ?? null, 'posts' => $ids,
            'share_following' => ! empty($data['discoverable']) && ! empty($data['share_following']),
            'pin' => (int) ($data['spotlight_id'] ?? 0), 'listing' => $listing?->id], JSON_THROW_ON_ERROR);
    }

    public static function product(?object $person, ?Identity $viewer = null): ?Listing
    {
        $choices = self::choices($person);
        if (empty($choices['listing']) || (int) $person->spotlight_id !== ($choices['pin'] ?? null)) {
            return null;
        }

        return Listing::publiclyVisible()->where('stock_quantity', '>', 0)
            ->when($viewer, fn ($q) => $q->whereNotIn('maker_id', app(MakerCommunity::class)->blockedShops($viewer)))
            ->with('maker')->find($choices['listing']);
    }

    public static function postIds(object $person): array
    {
        $choices = self::choices($person);

        return array_unique(array_filter([$person->spotlight_id, ...($choices['posts'] ?? []), ...($choices['timeline'] ?? [])]));
    }

    /** Called only for new personal submissions, after the identity lock and before moderation. */
    public static function includeNewPost(CommunityEntry $post): void
    {
        $profile = DB::table('marketplace_social_people')->where('identity_id', $post->identity_id)
            ->where('discoverable', true)->lockForUpdate()->first();
        // Never associate a pseudonymous Community post with a named profile.
        if ($profile && $profile->public_name === $post->public_name) {
            self::setPost($profile, $post->id, true);
        }
    }

    /** Profile changes never update the Community post or its moderation state. Caller holds the profile lock. */
    public static function setPost(object $profile, int $post, bool $show): void
    {
        $choices = self::choices($profile);
        $values = ['profile_revision' => $profile->profile_revision + 1];
        if ($show) {
            $choices['timeline'][] = $post;
        } else {
            foreach (['timeline', 'posts'] as $group) {
                $choices[$group] = array_values(array_diff($choices[$group] ?? [], [$post]));
            }
            if ((int) $profile->spotlight_id === $post) {
                $values['spotlight_id'] = null;
                unset($choices['pin'], $choices['listing']);
            }
        }
        $values['showcase'] = json_encode($choices, JSON_THROW_ON_ERROR);
        DB::table('marketplace_social_people')->where('identity_id', $profile->identity_id)->update($values);
    }

    public static function timeline(Identity $member, object $person, ?Identity $viewer): array
    {
        $choices = self::choices($person);
        $selected = $choices['affiliations'] ?? [];
        $available = self::affiliations($member->id, $viewer?->id === $member->id ? null : $selected, $viewer);
        $hasEligibleRoles = $available->isNotEmpty();
        $affiliations = $available->only($selected);
        $posts = self::shareable($member->id, $affiliations)->whereIntegerInRaw('id', self::postIds($person));
        $stories = (clone $posts)->forFeed($viewer)
            ->orderByRaw('case when id = ? then 0 else 1 end', [$person->spotlight_id ?? 0])
            ->latest('published_at')->latest('id')->simplePaginate(12)->withQueryString()->fragment('posts');
        $photos = $posts->forParticipant($viewer)->has('photo')->with('photo')->latest('published_at')->latest('id')
            ->simplePaginate(24, ['id'], 'photos_page')->withQueryString()->fragment('photos');
        $find = $stories->getCollection()->contains('id', $person->spotlight_id) ? self::product($person, $viewer) : null;
        $town = $choices['town'] ?? null;
        $shareFollowing = ($choices['share_following'] ?? false) === true;

        return compact('stories', 'photos', 'town', 'find', 'affiliations', 'hasEligibleRoles', 'shareFollowing')
            + app(ShopperProfileSections::class)->forMember($member, $viewer, $affiliations, $shareFollowing, is_array($choices['public_follow_ids'] ?? null) ? $choices['public_follow_ids'] : []);
    }
}
