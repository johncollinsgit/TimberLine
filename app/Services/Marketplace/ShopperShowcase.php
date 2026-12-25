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
        return CommunityEntry::visible()->where('published_at', '<=', now())
            ->where('identity_id', $id)->where('actor_kind', 'customer')
            ->whereNull('parent_id')->whereNull('maker_id')->whereNull('market_id')
            ->whereNotIn('id', DB::table('marketplace_circle_posts')->select('entry_id'));
    }

    public static function choices(?object $person): array
    {
        return json_decode($person?->showcase ?? '{}', true) ?: [];
    }

    /** Only return live assignments. The saved choice is a membership key, never a claim or business name. */
    public static function affiliations(int $target, ?array $selected = null): Collection
    {
        if ($selected === []) {
            return collect();
        }

        $makers = Membership::where(['identity_id' => $target, 'active' => true, 'role' => 'owner'])
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))
            ->with(['maker' => fn ($q) => $q->where('status', 'approved')->select('id', 'slug', 'name')])
            ->get(['id', 'maker_id'])->filter(fn ($membership) => $membership->maker)
            ->mapWithKeys(fn ($membership) => ['maker:'.$membership->id => [
                'role' => 'Maker', 'name' => $membership->maker->name,
                'url' => route('marketplace.public.maker', $membership->maker->slug),
            ]]);
        $published = fn ($q) => $q->where('status', 'published')->whereNull('superseded_by_market_id');
        $organizers = MarketOrganizer::where(['identity_id' => $target, 'status' => 'approved'])
            ->whereHas('market', $published)
            ->with(['market' => fn ($q) => $published($q)->select('id', 'slug', 'name', 'starts_at', 'timezone')])
            ->get(['id', 'market_id'])->filter(fn ($assignment) => $assignment->market)
            ->sortByDesc('market.starts_at')->mapWithKeys(fn ($assignment) => ['market:'.$assignment->id => [
                'role' => 'Organizer team',
                'name' => $assignment->market->name.' · '.$assignment->market->starts_at->timezone($assignment->market->timezone)->format('M j, Y'),
                'url' => route('marketplace.public.markets.show', $assignment->market->slug),
            ]]);
        $verified = $makers->union($organizers);

        return $selected === null ? $verified : $verified->only($selected);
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

    public static function timeline(int $target, object $person, ?Identity $viewer): array
    {
        $choices = self::choices($person);
        $affiliations = self::affiliations($target, $choices['affiliations'] ?? []);
        $stories = self::eligible($target)->whereIntegerInRaw('id', self::postIds($person))->forFeed($viewer)
            ->orderByRaw('case when id = ? then 0 else 1 end', [$person->spotlight_id ?? 0])
            ->latest('published_at')->latest('id')->simplePaginate(12)->withQueryString()->fragment('posts');
        $photos = self::eligible($target)->whereIntegerInRaw('id', self::postIds($person))
            ->forParticipant($viewer)->has('photo')->with('photo')->latest('published_at')->latest('id')
            ->simplePaginate(24, ['id'], 'photos_page')->withQueryString()->fragment('photos');
        $find = $stories->getCollection()->contains('id', $person->spotlight_id) ? self::product($person) : null;
        $town = $choices['town'] ?? null;

        return compact('stories', 'photos', 'town', 'find', 'affiliations');
    }
}
