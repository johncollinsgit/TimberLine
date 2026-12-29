<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MarketplaceFeed
{
    private const PAGE_SIZE = 8;

    private const DISCOVERY_PAGES = 8;

    private const DISCOVERY_DAYS = 14;

    private const FIRST_INVITE = 12;

    private const INVITE_INTERVAL = 24;

    /** Restore an ordinary feed URL. The cursor supplies position, never visibility. */
    public function returnPosition(array $query): array
    {
        $following = ($query['feed'] ?? null) === 'following';
        $position = $following ? ['feed' => 'following'] : [];
        $page = filter_var($query['posts'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 2, 'max_range' => intdiv(PHP_INT_MAX, self::PAGE_SIZE)],
        ]);
        $cursor = $following ? ($query['after'] ?? null) : null;
        if ($cursor !== null) {
            try {
                $this->followingCursor($cursor);
            } catch (NotFoundHttpException) {
                return $position;
            }
        }
        if ($page !== false) {
            $position['posts'] = $page;
        }
        if ($cursor !== null) {
            $position['after'] = $cursor;
        }

        return $position;
    }

    /** Resolve the first-visit feature from active public records. No demo prices, IDs or dates. */
    public function welcome(): ?array
    {
        $profiles = collect(config('marketplace-makers', []))->filter(fn ($profile) => isset($profile['welcome']));
        $maker = Maker::where('status', 'approved')->whereIn('slug', $profiles->keys())->orderBy('id')->first();
        if (! $maker) {
            return null;
        }

        $profile = $profiles[$maker->slug];
        $film = MakerVideo::published()->where('maker_id', $maker->id)
            ->where('title', $profile['welcome']['film'])->latest('publish_at')->first();
        if ($film && ! $film->isPlayable()) {
            $film = null;
        }
        $good = app(EditorialShopCatalog::class)->reviewedFor($maker)->first(fn ($item) => filled($item['photo_url']) && isset($item['price_cents']) && ($item['purchase_mode'] ?? '') !== 'quote');

        $bounds = config('marketplace.discovery_bounds');
        $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())
            ->whereHas('source', fn ($source) => $source->whereBetween('latitude', [$bounds['south'], $bounds['north']])
                ->whereBetween('longitude', [$bounds['west'], $bounds['east']]))
            ->with('source')->orderBy('starts_at')->orderBy('id')->first();
        if ($market) {
            app(MarketCovers::class)->attach($market->newCollection([$market]));
        }

        return compact('maker', 'profile', 'film', 'good', 'market');
    }

    // Count real posts, not the intro or our own invitations. Never replace
    // a maker's slot, or tack a promotion onto the end of the feed.
    public function invitation(LengthAwarePaginator $posts, ?Identity $viewer, bool $following): ?array
    {
        if ($following || $posts->isEmpty()) {
            return null;
        }

        $slot = max(0, (int) ceil(($posts->firstItem() - self::FIRST_INVITE) / self::INVITE_INTERVAL));
        $position = self::FIRST_INVITE + $slot * self::INVITE_INTERVAL;
        if ($position > $posts->lastItem() || $position >= $posts->total()) {
            return null;
        }
        if ($viewer && Membership::where('identity_id', $viewer->id)->where('active', true)->exists()) {
            return null;
        }

        $art = [
            ['pottery-workbench', 'Help people find your work after market day.'],
            ['welcome/market', 'Let shoppers know where to find your booth.'],
            ['welcome/maker', 'Show your neighbors what you make.'],
            ['welcome/makers-meadow', 'Share your next market date.'],
        ];
        $after = $position - $posts->firstItem() + 1;
        [$image, $caption] = $art[($slot + intdiv(now()->timestamp, 86400)) % count($art)];

        return compact('after', 'slot', 'image', 'caption');
    }

    public function sidebarMakers(?Identity $viewer, bool $following = false): Collection
    {
        return Maker::query()->where('status', 'approved')
            ->when($viewer, fn ($q) => $q->whereNotIn('id', app(MakerCommunity::class)->blockedShops($viewer)))
            ->when($following, fn ($q) => $q->whereIn('id', DB::table('marketplace_maker_follows')
                ->where('identity_id', $viewer?->id ?? 0)->select('maker_id')))
            ->orderBy('name')->orderBy('id')->limit(4)->get();
    }

    public function suggestionTown(Identity $viewer): string
    {
        return trim((string) DB::table('marketplace_customer_profiles')->where('identity_id', $viewer->id)->value('town'));
    }

    public function firstFollows(Identity $viewer, string $term, ?string $town = null): Collection
    {
        // Rank by the member's town without placing it in a link or returning it to the browser.
        $town = $term === '' ? ($town ?? $this->suggestionTown($viewer)) : '';
        $new = $this->newLocalMaker($viewer, $town);
        $selection = $this->suggestibleMakers($viewer, $term)->when($new, fn ($q) => $q->whereKeyNot($new->id))
            ->when($town !== '', fn ($q) => $q->orderByRaw('case when lower(city) = lower(?) then 0 else 1 end', [$town]))
            ->orderByDesc('approved_at')->orderByDesc('id')->limit($new ? 3 : 4)->get();
        if ($new) {
            $new->setAttribute('new_nearby', true);
            $selection->prepend($new);
        }

        if ($term !== '' && $selection->isNotEmpty()) {
            $matches = DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)
                ->whereIn('maker_id', $selection->modelKeys())->pluck('maker_id')->flip();
            $selection->each(fn ($maker) => $maker->setAttribute('already_followed', $matches->has($maker->id)));
        }

        return $selection;
    }

    public function newLocalMaker(Identity $viewer, string $town): ?Maker
    {
        if ($town === '') {
            return null;
        }

        // Both discovery surfaces offer the same rotating spot, independent of ads and reviews.
        $today = CarbonImmutable::now('UTC');
        $local = $this->suggestibleMakers($viewer, '')->whereRaw('lower(city) = lower(?)', [$town])
            ->recentlyOpened();
        $count = $local->count();

        return $count ? $local->orderBy('id')->offset((intdiv($today->timestamp, 86400) + $viewer->id) % $count)->first() : null;
    }

    private function suggestibleMakers(Identity $viewer, string $term): EloquentBuilder
    {
        return app(PublicDiscovery::class)->matchingMakers($term)
            ->when($term === '', fn ($query) => $query->whereNotIn('id', DB::table('marketplace_maker_follows')
                ->where('identity_id', $viewer->id)->select('maker_id')))
            ->whereNotIn('id', app(MakerCommunity::class)->blockedShops($viewer, excludeOwn: true));
    }

    public function page(?Identity $identity, bool $following): array
    {
        $makers = Maker::where('status', 'approved');
        $listings = Listing::publiclyVisible();
        $videos = MakerVideo::published();
        $profiles = (clone $makers)->selectRaw("'maker' as kind, id, id as maker_id, coalesce(approved_at, created_at, '1970-01-01 00:00:00') as posted_at, null as market_id, null as person_id");
        $goods = (clone $listings)->selectRaw("'listing' as kind, id, maker_id, coalesce(created_at, '1970-01-01 00:00:00') as posted_at, null as market_id, null as person_id");
        $films = (clone $videos)->selectRaw("'video' as kind, id, maker_id, publish_at as posted_at, null as market_id, null as person_id");
        $community = CommunityEntry::published()->whereNull('parent_id')->where('published_at', '<=', now())
            // Circle conversations stay inside their circle, even for a member.
            ->whereNotIn('id', DB::table('marketplace_circle_posts')->select('entry_id'))
            ->where(fn ($q) => $q->where(fn ($maker) => $maker->where('actor_kind', 'maker')->whereNotNull('maker_id'))
                ->orWhere(fn ($market) => $market->where('actor_kind', 'market')->whereNotNull('market_id'))
                ->when(config('marketplace.customer_posts'), fn ($q) => $q->orWhere('actor_kind', 'customer')));
        if ($identity) {
            $community->whereNotIn('identity_id', app(MakerCommunity::class)->blockedPeople($identity));
        }
        if ($following) {
            $followed = DB::table('marketplace_maker_follows')->select('maker_id')->where('identity_id', $identity?->id ?? 0);
            $profiles->whereIn('id', clone $followed);
            $goods->whereIn('maker_id', clone $followed);
            $films->whereIn('maker_id', clone $followed);
            $community->where(function ($authors) use ($identity, $followed): void {
                $authors->where(fn ($makers) => $makers->where('actor_kind', 'maker')->whereIn('maker_id', $followed));
                if ($identity) {
                    if (config('marketplace.customer_posts')) {
                        $authors->orWhere(fn ($people) => $people->where('actor_kind', 'customer')
                            ->whereNull('reported_at')
                            ->whereExists(app(CommunityPeople::class)->followedAuthors($identity)));
                    }
                    $authors->orWhere(fn ($markets) => $markets->where('actor_kind', 'market')
                        ->whereIn('market_id', app(MarketFollows::class)->dates($identity)->select('id')));
                }
            });
        }
        // Prefer the founder's own public discussion to its standalone clip.
        // Resolve the edition against the same audience before counting or paging.
        if (! $following && config('marketplace.customer_posts') && ($clip = MakerWelcome::clip(null, $identity))) {
            $shared = (clone $community)->where('actor_kind', 'customer')->whereNull('maker_id')->whereNull('market_id')
                ->where('story_context->format', 'welcome')->where('story_context->video_ref', $clip->id.':'.$clip->revision)
                ->whereIn('identity_id', Membership::where('maker_id', $clip->maker_id)
                    ->where('role', 'owner')->where('active', true)->select('identity_id'))->exists();
            if ($shared) {
                $films->where(fn ($q) => $q->whereKeyNot($clip->id)->orWhere('revision', '!=', $clip->revision));
            }
        }
        $updates = $community->selectRaw("'community' as kind, id, maker_id, published_at as posted_at, market_id, case when actor_kind = 'customer' then identity_id end as person_id");
        $query = DB::query()->fromSub($profiles->unionAll($goods)->unionAll($films)->unionAll($updates), 'posts');
        if ($identity) {
            $query->where(fn ($q) => $q->whereNull('maker_id')
                ->orWhereNotIn('maker_id', app(MakerCommunity::class)->blockedShops($identity)));
        }
        $query->orderByDesc('posted_at')->orderBy('kind')->orderByDesc('id');
        [$posts, $feedPage, $feedCursor, $nextPage, $previousPage] = $this->pageLinks($query, $following, $identity);
        $groups = $posts->getCollection()->groupBy('kind');
        $records = [];
        foreach (['maker' => $makers, 'listing' => $listings->with('maker'), 'video' => $videos->with('maker')] as $kind => $source) {
            $records[$kind] = $source->whereKey($groups->get($kind, collect())->pluck('id'))->get()->keyBy('id');
        }
        $records['community'] = CommunityEntry::forFeed($identity)->whereKey($groups->get('community', collect())->pluck('id'))->get()->keyBy('id');
        $cards = $posts->getCollection()->map(function ($row) use ($records) {
            $record = $records[$row->kind]->get($row->id);
            if (! $record) {
                return null;
            }

            return ['kind' => $row->kind, 'record' => $record, 'maker' => $row->kind === 'maker' ? $record : $record->maker];
        })->filter()->values();
        $posts->setCollection(MarketplaceBrand::basket() ? app(StoryFinds::class)->attach($cards, $identity) : $cards);

        return compact('posts', 'feedPage', 'feedCursor', 'nextPage', 'previousPage');
    }

    private function pageLinks(Builder $query, bool $following, ?Identity $viewer): array
    {
        $number = LengthAwarePaginator::resolveCurrentPage('posts');
        abort_if($number > intdiv(PHP_INT_MAX, self::PAGE_SIZE), 404);
        $encoded = $following ? request()->query('after') : null;
        // Existing numbered links continue to work. New requests advance from the last delivered ordered row.
        if (! $following || ($number > 1 && $encoded === null)) {
            $page = $this->paginate($query, $following, $number, $viewer)->withQueryString()->fragment('feed');

            return [$page, $number, null, $page->nextPageUrl(), $page->previousPageUrl()];
        }

        $cursor = $encoded === null ? null : $this->followingCursor($encoded);
        $page = $query->cursorPaginate(self::PAGE_SIZE, ['*'], 'after', $cursor);
        $link = static fn (?Cursor $position, int $pageNumber) => $position
            ? LengthAwarePaginator::resolveCurrentPath().'?'.http_build_query([
                'feed' => 'following', 'posts' => $pageNumber, 'after' => $position->encode(),
            ]).'#feed' : null;

        return [$page, $number, $encoded, $link($page->nextCursor(), $number + 1), $link($page->previousCursor(), max(1, $number - 1))];
    }

    private function followingCursor(mixed $value): Cursor
    {
        abort_unless(is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,250}$/D', $value), 404);
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        $parts = $decoded === false ? null : json_decode($decoded, true);
        abort_unless(is_array($parts) && is_bool($parts['_pointsToNextItems'] ?? null)
            && in_array($parts['kind'] ?? null, ['maker', 'listing', 'video', 'community'], true)
            && filter_var($parts['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            && is_string($parts['posted_at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $parts['posted_at']), 404);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts['posted_at']);
        abort_unless($date && $date->format('Y-m-d H:i:s') === $parts['posted_at'], 404);

        return new Cursor(['posted_at' => $parts['posted_at'], 'kind' => $parts['kind'], 'id' => (int) $parts['id']], $parts['_pointsToNextItems']);
    }

    private function paginate(Builder $query, bool $following, int $number, ?Identity $viewer): LengthAwarePaginator
    {
        if ($following || $number > self::DISCOVERY_PAGES) {
            return $query->paginate(self::PAGE_SIZE, ['*'], 'posts', $number);
        }

        // Compute the same bounded order before slicing every affected page.
        // Only recent posts move. Older work stays in chronological order.
        $limit = self::PAGE_SIZE * self::DISCOVERY_PAGES;
        $rows = (clone $query)->limit($limit)->get();
        $total = $rows->count() < $limit ? $rows->count() : $query->getCountForPagination();
        $ordered = collect();
        if ($newest = $rows->first()?->posted_at) {
            // Anchor freshness to the newest post so time alone can't shift page boundaries.
            $since = CarbonImmutable::parse($newest)->subDays(self::DISCOVERY_DAYS)->toDateTimeString();
            $recent = $rows->takeWhile(fn ($row) => $row->posted_at >= $since);
            $author = static fn ($row) => $row->maker_id ? 'maker:'.$row->maker_id
                : ($row->market_id ? 'market:'.$row->market_id : 'person:'.$row->person_id);
            $opening = $this->neighbors($recent, $viewer)->union($recent);
            while ($opening->isNotEmpty() && $ordered->count() < self::PAGE_SIZE) {
                $round = $opening->unique($author)->take(self::PAGE_SIZE - $ordered->count());
                $ordered = $ordered->union($round);
                $opening = $recent->except($ordered->keys());
            }
            // Break longer runs, including across page boundaries. Never discard
            // posts when only one author is left in the discovery window.
            $rest = $recent->except($ordered->keys());
            while ($rest->isNotEmpty()) {
                $key = $rest->keys()->first();
                $last = $author($rest[$key]);
                if ($ordered->take(-2)->every(fn ($row) => $author($row) === $last)) {
                    $key = $rest->search(fn ($row) => $author($row) !== $last);
                    if ($key === false) {
                        break;
                    }
                }
                $ordered->put($key, $rest->pull($key));
            }
        }

        // Original row offsets are unique across all kinds, even when their IDs overlap.
        $items = $ordered->union($rows)->values()->forPage($number, self::PAGE_SIZE);

        return new LengthAwarePaginator($items, $total, self::PAGE_SIZE, $number, [
            'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'posts',
        ]);
    }

    /** Keep the latest story first, then make room for a public friend post,
     * a maker in the viewer's town and a market update when available. */
    private function neighbors(Collection $recent, ?Identity $viewer): Collection
    {
        $first = $recent->take(1);
        if ($viewer && $recent->pluck('person_id')->filter()->isNotEmpty()) {
            $friends = app(MakerCommunity::class)->edges('person', $viewer->id, $recent->pluck('person_id')->filter()->all())
                ->where('accepted', true)->keys();
            $first = $first->union($recent->whereIn('person_id', $friends)->take(1));
        }
        if ($viewer && ($town = $this->suggestionTown($viewer)) !== '') {
            $local = Maker::whereKey($recent->pluck('maker_id')->filter())->whereRaw('lower(city) = lower(?)', [$town])->pluck('id');
            $first = $first->union($recent->whereIn('maker_id', $local)->take(1));
        }

        return $first->union($recent->whereNotNull('market_id')->take(1));
    }
}
