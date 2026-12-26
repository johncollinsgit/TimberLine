<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ShopperProfileSections
{
    public function __construct(
        private MakerCommunity $social,
        private MarketNotices $notices,
        private MarketCovers $covers,
        private MakerPlusAccess $plus,
    ) {}

    /** Only approved assignments selected for this profile can contribute shops or dates. */
    public function forMember(Identity $member, ?Identity $viewer, Collection $affiliations, bool $shareFollowing, array $publicFollowIds): array
    {
        $owner = $viewer?->id === $member->id;
        $profileShops = $this->shops($affiliations->pluck('maker_id')->filter());
        $plusShops = $profileShops->isEmpty() ? [] : array_fill_keys($this->plus->activeIds($profileShops->pluck('id')->all()), true);
        $viewerFollowingIds = $viewer && $profileShops->isNotEmpty()
            ? DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)
                ->whereIn('maker_id', $profileShops->pluck('id'))->pluck('maker_id')
            : collect();
        $profileMarkets = $this->markets($profileShops, $affiliations->pluck('market_id')->filter());

        // The existing two-sided friendship consent covers mutual friends only.
        $friendsPage = $owner ? $this->friends($member) : null;
        $followingPage = $owner || $shareFollowing ? $this->following($member, $viewer, $owner, $publicFollowIds) : null;
        $profileFriends = $friendsPage?->getCollection() ?? collect();
        $profileFollowing = $followingPage?->getCollection() ?? collect();

        return compact('profileShops', 'plusShops', 'viewerFollowingIds', 'profileMarkets', 'friendsPage', 'followingPage', 'profileFriends', 'profileFollowing');
    }

    private function shops(Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        return Maker::where('status', 'approved')->whereKey($ids)
            ->with(['listings' => fn ($query) => $query->publiclyVisible()->where('stock_quantity', '>', 0)
                ->select('id', 'maker_id', 'slug', 'title', 'images', 'price_cents')->latest('id')->limit(4)])
            ->orderBy('name')->orderBy('id')->get(['id', 'slug', 'name', 'city', 'story', 'image_url', 'status']);
    }

    private function markets(Collection $shops, Collection $organized): Collection
    {
        if ($shops->isEmpty() && $organized->isEmpty()) {
            return collect();
        }

        // A public roster place is separate from a shopper's private plans or a maker's application.
        $makers = $shops->keyBy('id');
        $roster = DB::table('marketplace_market_makers')->where('status', 'approved')
            ->whereIn('maker_id', $makers->keys())->select('market_id', 'maker_id', 'booth');
        $appearances = collect();
        Market::query()->leftJoinSub($roster, 'place', 'place.market_id', '=', 'marketplace_markets.id')
            ->where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->where(fn ($query) => $query->whereIn('id', $organized)->orWhereNotNull('place.maker_id'))
            ->select('id', 'slug', 'name', 'starts_at', 'ends_at', 'timezone', 'address', 'image_url', 'cover_photo', 'place.maker_id', 'place.booth')
            ->orderBy('starts_at')->orderBy('id')->orderBy('place.maker_id')
            ->chunk(24, function ($dates) use ($appearances, $organized, $makers) {
                $this->notices->attach($dates);
                $dates = $dates->reject->hasCancellationNotice;
                $this->covers->attach($dates);
                foreach ($dates as $date) {
                    $shop = $makers->get($date->maker_id);
                    $photo = $this->covers->display($date, 'card');
                    $appearances->push(EventBooths::appearanceLink($date, $shop?->slug, $date->booth) + [
                        'photo' => $photo['src'], 'photoAlt' => $photo['alt'] ?? '',
                        'name' => $date->name, 'date' => $date->dateLabel(), 'location' => $date->address,
                        'startsAt' => $date->starts_at->timezone($date->timezone),
                        'maker' => $shop?->name, 'organizer' => $organized->contains($date->id),
                    ]);
                }

                return $appearances->count() < 24;
            });

        return $appearances->take(24);
    }

    private function friends(Identity $member): LengthAwarePaginator
    {
        $accepted = DB::table('marketplace_friendships')->where('actor_kind', 'person')
            ->where('accepted', true)->where('low_blocked', false)->where('high_blocked', false)
            ->where(fn ($q) => $q->where('low_id', $member->id)->orWhere('high_id', $member->id))
            ->selectRaw('case when low_id = ? then high_id else low_id end', [$member->id]);

        return $this->social->discoverablePeople(null)->whereIn('p.identity_id', $accepted)
            ->orderBy('p.public_name')->orderBy('p.identity_id')
            ->paginate(24, ['p.identity_id as id', 'p.public_name as name', 'p.public_portrait as portrait'], 'friends_page')
            ->withQueryString()->fragment('friends');
    }

    private function following(Identity $member, ?Identity $viewer, bool $owner, array $publicFollowIds): LengthAwarePaginator
    {
        // Message bylines and the maker's follower list have separate consent.
        $follows = DB::table('marketplace_maker_follows')->where('identity_id', $member->id)
            ->when(! $owner, fn ($query) => $query->whereIntegerInRaw('maker_id', MakerFollows::publicIds($publicFollowIds)))
            ->select('maker_id');

        return Maker::where('status', 'approved')->whereIn('id', $follows)
            ->whereNotIn('id', $this->social->blockedShops($member))
            ->when($viewer && ! $owner, fn ($query) => $query->whereNotIn('id', $this->social->blockedShops($viewer)))
            ->orderBy('name')->orderBy('id')->paginate(24, ['id', 'slug', 'name', 'city', 'image_url'], 'following_page')
            ->withQueryString()->fragment('following');
    }
}
