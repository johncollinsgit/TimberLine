<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use Illuminate\Support\Facades\DB;

final class HomeCommunity
{
    public function __construct(
        private MakerCommunity $social,
        private MakerCircles $circles,
        private MarketFollows $markets,
        private CommunityAuthors $authors,
    ) {}

    public function forMember(Identity $viewer): array
    {
        $actors = $this->social->actors($viewer);
        $personal = $actors->has('person:'.$viewer->id);
        $seats = DB::table('marketplace_circle_members')->where(['actor_kind' => 'person', 'actor_id' => $viewer->id]);
        $readable = $this->circles->readable($viewer)
            ->whereNotIn('id', (clone $seats)->where('status', 'removed')->select('circle_id'))
            ->where(fn ($q) => $q->whereNull('founder_maker_id')
                ->orWhereNotIn('founder_maker_id', $this->social->blockedShops($viewer)));
        $joined = (clone $readable)->whereIn('id', $this->circles->seatsFor($actors, $viewer)->where('status', 'member')->select('circle_id'));

        $friends = DB::table('marketplace_friendships')->where('actor_kind', 'person')->where('accepted', true)
            ->where('low_blocked', false)->where('high_blocked', false)
            ->where(fn ($q) => $q->where('low_id', $viewer->id)->orWhere('high_id', $viewer->id))
            ->selectRaw('case when low_id = ? then high_id else low_id end', [$viewer->id]);
        $follows = DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)->select('maker_id');
        $dates = $this->markets->dates($viewer)->select('id');
        $circlePosts = DB::table('marketplace_circle_posts')->select('entry_id');

        // Only the person's current public byline can identify a friend. Private
        // Circle members can choose a name without publishing their profile.
        $publicByline = $this->social->discoverablePeople($viewer)
            ->whereColumn('p.public_name', 'marketplace_community_entries.public_name')->select('p.identity_id');
        $privatePosts = (clone $circlePosts)->whereIn('circle_id', (clone $joined)->where('visibility', 'private')->select('id'));
        $posts = CommunityEntry::forFeed($viewer)->whereNull('parent_id')->whereNull('reported_at')
            ->where('published_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('maker_id')->orWhereNotIn('maker_id', $this->social->blockedShops($viewer)))
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('actor_kind', 'maker')->whereNotNull('maker_id'))
                ->orWhere(fn ($q) => $q->where('actor_kind', 'market')->whereHas('market', fn ($q) => $q->whereNull('superseded_by_market_id')))
                ->orWhere(fn ($q) => $q->where('actor_kind', 'customer')->where(fn ($q) => $q
                    ->whereIn('identity_id', $publicByline)->orWhereIn('id', $privatePosts))))
            ->addSelect(['home_circle_id' => DB::table('marketplace_circle_posts')
                ->whereColumn('entry_id', 'marketplace_community_entries.id')->select('circle_id')])
            ->latest('published_at')->latest('id')->limit(4);

        $connected = fn ($q) => $q
            ->where(fn ($q) => $q->where('actor_kind', 'maker')->whereIn('maker_id', $follows))
            ->orWhere(fn ($q) => $q->where('actor_kind', 'market')->whereIn('market_id', $dates))
            ->when(config('marketplace.customer_posts'), fn ($q) => $q
                ->orWhere(fn ($q) => $q->where('actor_kind', 'customer')
                    ->where(fn ($authors) => $authors->whereIn('identity_id', $friends)
                        ->orWhereExists(app(CommunityPeople::class)->followedAuthors($viewer)))));
        $entries = (clone $posts)->where(fn ($q) => $q
            ->whereIn('id', (clone $circlePosts)->whereIn('circle_id', (clone $joined)->select('id')))
            ->orWhere(fn ($q) => $q->whereNotIn('id', clone $circlePosts)->where($connected)))->get();

        // With no recent connections, suggest public local activity only.
        if ($entries->isEmpty()) {
            $entries = $posts->where(fn ($q) => $q
                ->whereIn('id', (clone $circlePosts)->whereIn('circle_id', (clone $readable)->where('visibility', 'public')->select('id')))
                ->orWhere(fn ($q) => $q->whereNotIn('id', $circlePosts)->whereIn('actor_kind', ['maker', 'market'])))->get();
        }

        // Drop a Circle card if access was revoked while its byline was loading.
        $entries = $entries->filter(fn ($entry) => ! $entry->home_circle_id || $entry->relationLoaded('circleContext'));
        $circleIds = $entries->pluck('home_circle_id')->filter();

        return [
            'entries' => $entries,
            'seats' => $seats->whereIn('circle_id', $circleIds)->pluck('status', 'circle_id'),
            'personal' => $personal,
            'joined' => $joined->orderBy('name')->limit(4)->get(['id', 'name', 'visibility']),
            'authors' => $this->authors->postChoices($viewer),
        ];
    }
}
