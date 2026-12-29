<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\ProductReview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One private save beside a public, current destination. No cart or RSVP writes. */
final class StoryFinds
{
    public function __construct(private StudioStories $stories, private MakerVideoCatalog $catalog) {}

    public function attach(Collection $cards, ?Identity $viewer): Collection
    {
        if ($cards->isEmpty()) {
            return $cards;
        }
        $makers = $cards->pluck('maker')->filter()->keyBy('id');
        $entries = $cards->where('kind', 'community')->pluck('record');
        $videos = $cards->where('kind', 'video')->pluck('record')->keyBy('id');
        $references = $entries->where('actor_kind', 'maker')->pluck('story_context.video_ref')
            ->filter()->map(fn ($ref) => (int) $ref)->diff($videos->keys());
        if ($references->isNotEmpty()) {
            $videos = $videos->union(MakerVideo::published()->withoutBlockedShops($viewer)
                ->whereKey($references)->whereIn('maker_id', $makers->keys())->get()->keyBy('id'));
        }
        $tags = $this->catalog->storyKeys($videos);
        $keys = $entries->where('actor_kind', 'maker')->pluck('story_context.product')
            ->concat($tags->flatten())->concat($cards->where('kind', 'listing')->map(fn ($post) => 'marketplace:'.$post['record']->id))
            ->filter()->unique();
        $products = $this->stories->productCards($makers, $keys);
        $events = $videos->isEmpty() ? collect() : WatchMarkets::references($videos);
        [$dates, $vendors, $replacements] = $this->markets($cards, $events, $viewer);
        $feed = compact('products', 'videos', 'vendors', 'replacements');

        $posts = $cards->map(function (array $post) use ($feed, $viewer, $dates, $vendors, $events, $products, $tags) {
            ['kind' => $kind, 'maker' => $maker, 'record' => $record] = $post;
            $storyLinks = $kind === 'community' && $record->story_context
                ? $this->stories->links($record, $dates, $viewer, $feed) : [];
            $action = null;
            if ($kind === 'community' && $record->actor_kind === 'customer') {
                // Personal posts, including the founder's welcome, never become shop placements.
                return $post + compact('storyLinks', 'action');
            }
            if (isset($storyLinks['product'])) {
                $action = $this->product($maker, $record->story_context['product'], $storyLinks['product']);
            } elseif (isset($storyLinks['event'])) {
                $event = $storyLinks['event'];
                if (! $this->stories->storyNotice($record, $storyLinks) && ! ($event['cancelled'] ?? false) && ! ($event['ended'] ?? true)) {
                    $action = $this->date($record->story_context['event'], $event);
                }
            } elseif ($kind === 'listing') {
                $key = 'marketplace:'.$record->id;
                if ($product = $products[$maker->id]->get($key)) {
                    $action = $this->product($maker, $key, $product) + ['listing' => true];
                }
            } elseif ($kind === 'video' || isset($storyLinks['video'])) {
                $videoId = $kind === 'video' ? $record->id : (int) $record->story_context['video_ref'];
                foreach ($tags->get($videoId, []) as $key) {
                    $product = $products[$maker->id]->get($key);
                    if (isset($product['price']) && filled($product['photo'])) {
                        $action = $this->product($maker, $key, $product);
                        break;
                    }
                }
                $action ??= $this->appearance($dates, $vendors, $maker, $events[$videoId]);
            } elseif ($kind === 'maker') {
                $action = $this->appearance($dates, $vendors, $maker);
            } elseif ($record->actor_kind === 'market' && ! $record->story_context) {
                $action = $this->appearance($dates->only([$record->market_id]), $vendors, null);
            }

            return $post + compact('storyLinks', 'action');
        });

        return $this->preferences($posts, $viewer);
    }

    /** The roster, updated listings and venue cancellation notices are resolved once per page. */
    private function markets(Collection $cards, Collection $events, ?Identity $viewer): array
    {
        $entries = $cards->where('kind', 'community')->pluck('record');
        $ids = $entries->pluck('story_context.event')->concat($entries->pluck('market_id'))->filter()
            ->concat($events->flatten()->filter(fn ($ref) => is_int($ref)));
        $slugs = $events->flatten()->filter(fn ($ref) => is_string($ref));
        $profiles = $cards->where('kind', 'maker')->pluck('maker.id');
        if ($profiles->isNotEmpty()) {
            // Only a profile gets an untagged appearance. Never promote a paid placement into a story.
            $upcoming = app(MakerPlus::class)->appearances()->whereIn('maker.id', $profiles)->reorder()
                ->select('event.id as market_id')
                ->selectRaw('row_number() over (partition by maker.id order by event.starts_at, event.id) as position_in_shop');
            $ids = $ids->concat(DB::query()->fromSub($upcoming, 'appearances')->where('position_in_shop', '<=', 4)->pluck('market_id'));
        }
        if ($ids->isEmpty() && $slugs->isEmpty()) {
            return [collect(), collect(), collect()];
        }
        $dates = Market::whereKey($ids->unique())->orWhereIn('slug', $slugs)
            ->orderBy('starts_at')->orderBy('id')->get();
        app(MarketNotices::class)->attach($dates);
        $moved = $dates->pluck('superseded_by_market_id')->filter();
        $replacements = $moved->isEmpty() ? collect() : Market::whereKey($moved)->where('status', 'published')
            ->whereNull('superseded_by_market_id')->get()->keyBy('id');
        $shops = $cards->pluck('maker.id')->concat($entries->pluck('story_context.vendor'))
            ->concat($entries->pluck('story_context.vendors')->flatten())->filter()->unique();
        $vendors = $shops->isEmpty() ? collect() : Maker::join('marketplace_market_makers as roster', 'roster.maker_id', '=', 'marketplace_makers.id')
            ->whereIn('roster.market_id', $dates->modelKeys())->whereIn('roster.maker_id', $shops)
            ->where('marketplace_makers.status', 'approved')->where('roster.status', 'approved')
            ->when($viewer, fn ($q) => $q->whereNotIn('roster.maker_id', app(MakerCommunity::class)->blockedShops($viewer)))
            ->orderBy('marketplace_makers.name')->get(['marketplace_makers.id', 'name', 'slug', 'image_url', 'roster.market_id', 'roster.booth'])
            ->groupBy('market_id')->map(fn ($group) => $group->mapWithKeys(fn ($shop) => [$shop->id => [
                'name' => $shop->name, 'slug' => $shop->slug, 'photo' => $shop->avatarUrl(), 'booth' => $shop->booth,
            ]]));

        return [$dates->keyBy('id'), $vendors, $replacements];
    }

    private function appearance(Collection $dates, Collection $vendors, ?Maker $maker, ?Collection $links = null): ?array
    {
        foreach ($dates as $date) {
            if ($date->status !== 'published' || $date->superseded_by_market_id || $date->hasCancellationNotice || ! $date->ends_at->isFuture()) {
                continue;
            }
            if ($links !== null && ! $links->containsStrict($date->id) && ! $links->containsStrict($date->slug)) {
                continue;
            }
            $vendor = $maker ? ($vendors[$date->id][$maker->id] ?? null) : null;
            if ($maker && ! $vendor) {
                continue;
            }

            return $this->date($date->id, [
                'market' => $date->name, 'date' => $date->dateLabel(),
                ...EventBooths::appearanceLink($date, $maker?->slug, $vendor['booth'] ?? null),
            ]);
        }

        return null;
    }

    private function date(int $id, array $event): array
    {
        return $event + [
            'kind' => 'date', 'id' => $id, 'save' => route('marketplace.public.market-life.save', $id),
            'login' => route('marketplace.public.account', ['role' => 'customer', 'market' => $id]),
        ];
    }

    private function product(Maker $maker, string $key, array $product): array
    {
        [$source, $id] = explode(':', $key);
        [$kind, $save, $return] = match ($source) {
            'marketplace' => ['saved', route('marketplace.public.product.preference', [$product['slug'], 'saved']), ['return_item' => $id]],
            'selection' => ['selection', route('marketplace.public.selected-catalog.save', $id), ['return_store' => $id]],
            'editorial' => ['referral', route('marketplace.public.shop.referral.save', [$maker->slug, $product['slug']]), null],
        };

        return $product + [
            'kind' => $kind, 'id' => (int) $id, 'save' => $save,
            'login' => $return ? route('marketplace.public.account', ['role' => 'customer'] + $return) : null,
        ];
    }

    private function preferences(Collection $posts, ?Identity $viewer): Collection
    {
        $actions = $posts->pluck('action')->filter();
        if ($actions->isEmpty()) {
            return $posts;
        }
        $dates = $actions->where('kind', 'date')->pluck('id');
        $items = $actions->where('kind', '!=', 'date')->pluck('id');
        $saved = $viewer && $dates->isNotEmpty() ? DB::table('marketplace_saved_events')->where('identity_id', $viewer->id)
            ->whereIn('market_id', $dates)->pluck('market_id')->map(fn ($id) => 'date:'.$id) : collect();
        if ($viewer && $items->isNotEmpty()) {
            $saved = $saved->concat(DB::table('marketplace_product_preferences')->where('identity_id', $viewer->id)
                ->whereIn('listing_id', $items)->get(['listing_id', 'kind'])->map(fn ($item) => $item->kind.':'.$item->listing_id));
            if ($actions->contains('kind', 'selection')) {
                $saved = $saved->concat(app(CustomerFavorites::class)->savedTagSelections($viewer)->map(fn ($id) => 'selection:'.$id));
            }
        }
        $listings = $actions->where('kind', 'saved')->pluck('id');
        $reviews = config('marketplace.product_reviews') && $listings->isNotEmpty()
            ? ProductReview::visibleTo($viewer)->whereIn('listing_id', $listings)->whereBetween('rating', [1, 5])
                ->whereDoesntHave('reports', fn ($q) => $q->whereNull('resolved_at'))
                ->groupBy('listing_id')->selectRaw('listing_id, count(*) as total, avg(rating) as stars')->get()->keyBy('listing_id')
            : collect();

        return $posts->map(function ($post) use ($saved, $reviews) {
            if ($action = $post['action']) {
                $post['action']['saved'] = $saved->containsStrict($action['kind'].':'.$action['id']);
                $post['action']['reviews'] = $action['kind'] === 'saved' ? $reviews->get($action['id']) : null;
            }

            return $post;
        });
    }
}
