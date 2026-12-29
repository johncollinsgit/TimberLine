<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class StudioStories
{
    public const RECAP_MAKER_LIMIT = 4;

    private const VIDEO_REFERENCE = '/^([1-9][0-9]{0,17}):([0-9]{1,9})$/D';

    public function organizer(Identity $identity, int $marketId): Market
    {
        abort_unless(MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $marketId)
            ->where('status', 'approved')->exists(), 403);

        $event = $this->publicMarkets()->findOrFail($marketId);
        app(MarketNotices::class)->attach($event->newCollection([$event]));

        return $event;
    }

    private function publicMarkets(): \Illuminate\Database\Eloquent\Builder
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id');
    }

    /** Batch story dates and active notices when rendering a feed. Writes always resolve their own date. */
    public function feedDates(iterable $posts): Collection
    {
        $ids = [];
        foreach ($posts as $post) {
            if (isset($post->story_context['event'])) {
                $ids[$post->story_context['event']] = true;
            }
        }
        if (! $ids) {
            return collect();
        }

        $dates = Market::whereKey(array_keys($ids))->get();
        app(MarketNotices::class)->attach($dates);

        return $dates->keyBy('id');
    }

    /** Select only public display fields from the confirmed roster. */
    public function vendors(Market $market, int|array|null $makerIds = null): Collection
    {
        if ($market->hasCancellationNotice) {
            return collect();
        }

        return $market->makers()->wherePivot('status', 'approved')->where('marketplace_makers.status', 'approved')
            ->when($makerIds !== null, fn ($q) => $q->whereIn('marketplace_makers.id', (array) $makerIds))
            ->orderBy('marketplace_makers.name')->get(['marketplace_makers.id', 'name', 'slug', 'marketplace_makers.image_url'])
            ->mapWithKeys(fn ($maker) => [$maker->id => [
                'name' => $maker->name, 'slug' => $maker->slug, 'photo' => $maker->avatarUrl(),
                'booth' => $this->booth($maker->pivot->booth),
            ]]);
    }

    private function booth(?string $number): ?string
    {
        $number = trim((string) $number);
        if ($number === '') {
            return null;
        }

        return preg_match('/^booth\b/i', $number) ? $number : 'Booth '.$number;
    }

    /** Use the shop's published inventory. A reviewed referral links only to its product page. */
    public function products(Maker $maker, ?string $only = null): Collection
    {
        return $this->productCards(collect([$maker]), $only === null ? null : collect([$only]))->get($maker->id, collect());
    }

    /** Resolve the same approved options for a whole page. A key is scoped to its own shop. */
    public function productCards(Collection $makers, ?Collection $keys): Collection
    {
        $items = $makers->mapWithKeys(fn ($maker) => [$maker->id => collect()]);
        $ids = $keys?->filter(fn ($key) => is_string($key) && preg_match('/^(marketplace|selection|editorial):[1-9][0-9]{0,17}$/D', $key))
            ->groupBy(fn ($key) => explode(':', $key)[0])->map(fn ($group) => $group->map(fn ($key) => (int) explode(':', $key)[1]));
        if ($ids === null || $ids->has('marketplace')) {
            $rows = Listing::publiclyVisible()->whereIn('maker_id', $items->keys())->inStock()
                ->when($ids !== null, fn ($q) => $q->whereKey($ids['marketplace']))
                ->orderBy('title')->get(['id', 'maker_id', 'slug', 'title', 'variant_label', 'images', 'price_cents']);
            foreach ($rows as $item) {
                $items[$item->maker_id]->put('marketplace:'.$item->id, [
                    'label' => implode(' · ', array_filter([$item->title, $item->variant_label])),
                    'slug' => $item->slug,
                    'url' => route('marketplace.public.product', $item->slug),
                    'photo' => is_string($item->images[0] ?? null) ? $item->images[0] : null,
                    'price' => '$'.number_format($item->price_cents / 100, 2),
                ]);
            }
        }
        if ($ids === null || $ids->has('selection')) {
            // A post points to the shared option, never to the cheapest sibling or a supplied URL.
            $rows = ChannelVariant::publiclyVisible()->whereIn('maker_id', $items->keys())
                ->when($ids !== null, fn ($q) => $q->whereKey($ids['selection']))
                ->orderBy('title')->orderBy('id')->get(['id', 'maker_id', 'title', 'snapshot']);
            foreach ($rows as $row) {
                $snapshot = $row->snapshot;
                $cents = $snapshot['price_cents'] ?? null;
                if (! ($snapshot['available'] ?? false) || ! is_int($cents) || $cents < 0 || blank($row->title)) {
                    continue;
                }
                $option = $snapshot['option'] ?? null;
                $items[$row->maker_id]->put('selection:'.$row->id, [
                    'label' => $row->title.(filled($option) && $option !== 'Default Title' ? ' · '.$option : ''),
                    'url' => route('marketplace.public.selected-catalog.visit', $row->id),
                    'photo' => $snapshot['photo'] ?? null,
                    'price' => '$'.number_format($cents / 100, 2),
                    'source' => 'Shopify',
                ]);
            }
        }
        foreach ($makers as $maker) {
            if ($ids !== null && ! $ids->has('editorial')) {
                break;
            }
            foreach (app(EditorialShopCatalog::class)->reviewedFor($maker) as $item) {
                $id = 'editorial:'.$item['preference_id'];
                if ($item['preference_id'] && $item['purchase_mode'] === 'checkout' && ($keys === null || $keys->containsStrict($id))) {
                    $items[$maker->id]->put($id, [
                        'label' => implode(' · ', array_filter([$item['title'], $item['variant_label'] ?? null])),
                        'slug' => $item['slug'],
                        'url' => route('marketplace.public.shop.good', [$maker->slug, $item['slug']]),
                        'photo' => $item['photo_url'] ?? null,
                        'price' => isset($item['price_cents'])
                            ? (($item['price_is_from'] ?? false) ? 'From ' : '').'$'.number_format($item['price_cents'] / 100, 2) : null,
                    ]);
                }
            }
        }

        return $items;
    }

    public function videos(Maker $maker, ?string $selected = null): Collection
    {
        $videos = MakerVideo::published()->where('maker_id', $maker->id)->where('source_type', '!=', MakerVideo::YOUTUBE)
            ->latest('publish_at')->latest('id')->limit(24)->get()
            ->filter(fn (MakerVideo $video) => $video->isPlayable())
            ->keyBy(fn (MakerVideo $video) => $video->id.':'.$video->revision);
        if ($selected && ! $videos->has($selected) && ($video = $this->video($maker, $selected))) {
            $videos->put($selected, $video);
        }

        return $videos;
    }

    private function video(Maker $maker, string $reference, ?Collection $feedVideos = null): ?MakerVideo
    {
        if (! preg_match(self::VIDEO_REFERENCE, $reference, $parts)) {
            return null;
        }
        $video = $feedVideos !== null ? $feedVideos->get((int) $parts[1]) : MakerVideo::published()->find((int) $parts[1]);

        return $video && $video->maker_id === $maker->id && $video->source_type !== MakerVideo::YOUTUBE
            && $video->revision === (int) $parts[2] && $video->isPlayable() ? $video : null;
    }

    public function makerStory(Request $request, Maker $maker): array
    {
        $input = $request->validate([
            'story_format' => 'required|in:update,journal',
            'heading' => 'required_if:story_format,journal|nullable|string|max:120',
            'product' => ['nullable', 'string', 'regex:/^(marketplace|editorial|selection):[1-9][0-9]{0,17}$/D'],
            'video_ref' => ['nullable', 'string', 'regex:'.self::VIDEO_REFERENCE],
            'market' => 'nullable|integer|min:1',
            'neighbor' => 'prohibited',
        ], ['video_ref.regex' => 'Choose a video from your shop.']);
        if (! empty($input['product']) && ! $this->products($maker, $input['product'])->has($input['product'])) {
            throw ValidationException::withMessages(['product' => 'That product is no longer available. Choose another or remove it.']);
        }
        if (! empty($input['video_ref']) && ! $this->video($maker, $input['video_ref'])) {
            throw ValidationException::withMessages(['video_ref' => 'That video is unavailable. Choose another or remove it.']);
        }

        return array_filter([
            'format' => $input['story_format'],
            'title' => $input['story_format'] === 'journal' ? $input['heading'] : null,
            'product' => $input['product'] ?? null,
            'video_ref' => $input['video_ref'] ?? null,
            'event' => $request->integer('market'),
        ], fn ($value) => $value !== null && $value !== 0);
    }

    public function marketStory(Request $request, Market $market): array
    {
        $input = $request->validate([
            'story_format' => 'required|in:introduction,recap,update',
            'vendor' => 'required_if:story_format,introduction|nullable|integer|min:1',
            'vendors' => 'prohibited_unless:story_format,recap|prohibits:vendor|array|list|max:'.self::RECAP_MAKER_LIMIT,
            'vendors.*' => 'required|integer|min:1|distinct',
            'product' => 'prohibited', 'market' => 'prohibited', 'video_ref' => 'prohibited',
        ], ['vendors.max' => 'Choose up to '.self::RECAP_MAKER_LIMIT.' featured makers.']);
        $kind = $input['story_format'];
        $ended = ! $market->ends_at->isFuture();
        if ($market->hasCancellationNotice && $ended) {
            throw ValidationException::withMessages(['story_format' => 'This market date was canceled.']);
        }
        if (($kind === 'recap') !== $ended) {
            throw ValidationException::withMessages(['story_format' => 'The market date changed. Open the date again to choose a post.']);
        }
        if ($kind === 'introduction' && $market->hasCancellationNotice) {
            throw ValidationException::withMessages(['story_format' => 'This market was canceled. Share a market update instead.']);
        }
        $vendor = $market->hasCancellationNotice ? 0 : $request->integer('vendor');
        $makers = array_map('intval', $input['vendors'] ?? []);
        if ($makers) {
            if ($this->vendors($market, $makers)->count() !== count($makers)) {
                throw ValidationException::withMessages(['vendors' => 'Choose confirmed makers for this market date.']);
            }
            // Continue to accept and replay the original single-maker recap payload.
            if (count($makers) === 1) {
                return ['format' => $kind, 'event' => $market->id, 'vendor' => $makers[0]];
            }
            sort($makers, SORT_NUMERIC);

            return ['format' => $kind, 'event' => $market->id, 'vendors' => $makers];
        }
        if ($vendor && ! $this->vendors($market, $vendor)->has($vendor)) {
            throw ValidationException::withMessages(['vendor' => 'Choose a confirmed maker for this market.']);
        }

        return array_filter(['format' => $kind, 'event' => $market->id, 'vendor' => $vendor]);
    }

    /** Only promote a public recap from a current organizer of this exact date. */
    public function recapId(Market $market, ?Identity $viewer): ?int
    {
        if ($market->status !== 'published' || $market->superseded_by_market_id || $market->ends_at->isFuture() || $market->hasCancellationNotice) {
            return null;
        }

        return CommunityEntry::visible()->whereNull('parent_id')->whereNull('reported_at')
            ->where('actor_kind', 'market')->where('market_id', $market->id)
            ->where('story_context->event', $market->id)->where('story_context->format', 'recap')
            ->whereIn('identity_id', MarketOrganizer::where('market_id', $market->id)->where('status', 'approved')->select('identity_id'))
            ->when($viewer, fn ($query) => $query->whereNotIn('identity_id', app(MakerCommunity::class)->blockedPeople($viewer)))
            ->latest('published_at')->latest('id')->value('id');
    }

    public function storyNotice(CommunityEntry $entry, array $links): ?array
    {
        $event = $links['event'] ?? [];
        $format = $entry->story_context['format'] ?? null;
        $lineupChanged = ($event['lineup_changed'] ?? false)
            || ($format === 'introduction' && ($event['ended'] ?? true) === false && ! isset($links['vendor']));

        return match (true) {
            $event['moved'] ?? false => [
                'title' => 'Market details changed',
                'caption' => isset($event['url']) ? 'Check the current listing for this market.' : 'The updated market listing is unavailable.',
            ],
            ($event['cancelled'] ?? false) && ($entry->actor_kind !== 'market' || $format !== 'update') => ['title' => 'Market canceled', 'caption' => 'This market date was canceled.'],
            $lineupChanged => ['title' => 'Lineup changed', 'caption' => 'This maker is no longer listed for this date.'],
            default => null,
        };
    }

    /** Resolve a post at submission, approval and display. Never embed a submitted URL or a stale booth. */
    public function links(CommunityEntry $entry, ?Collection $feedDates = null, ?Identity $viewer = null, ?array $feed = null): array
    {
        $story = $entry->story_context;
        $links = [];
        if (! $story || $entry->parent_id || $entry->video_id) {
            return $links;
        }
        if (($story['format'] ?? null) === 'welcome') {
            $card = MakerWelcome::card($entry, $viewer);

            return $card ? ['video' => $card] : [];
        }
        $shop = $entry->actor_kind === 'maker' ? $entry->maker : null;
        if ($shop?->status === 'approved' && isset($story['product'])) {
            $products = $feed === null ? $this->products($shop, $story['product']) : $feed['products']->get($shop->id);
            $product = $products?->get($story['product']);
            if ($product) {
                if ($entry->status === 'published' && str_starts_with($story['product'], 'selection:')) {
                    $product['url'] = route('marketplace.public.selected-catalog.visit', [
                        'selection' => (int) substr($story['product'], 10), 'story' => $entry->id,
                    ]);
                }
                $links['product'] = ['action' => 'View product', ...$product];
            } elseif ($entry->status === 'published' && str_starts_with($story['product'], 'selection:')) {
                $links['shop'] = [
                    'label' => 'Option unavailable', 'action' => 'Shop '.$shop->name,
                    'url' => route('marketplace.public.maker', ['slug' => $shop->slug, 'section' => 'products']).'#maker-goods',
                ];
            }
        }
        if ($shop?->status === 'approved' && isset($story['video_ref']) && ($video = $this->video($shop, $story['video_ref'], $feed['videos'] ?? null))) {
            $parameters = ['videoId' => $video->id, 'story_revision' => $video->revision];
            $links['video'] = [
                'label' => $video->title,
                'action' => $video->format === 'short' ? 'Watch clip' : 'Watch video',
                'video' => true,
                'photo' => Storage::disk('marketplace_video')->exists($video->render_path.'.jpg')
                    ? route('marketplace.public.watch.poster', $parameters) : null,
                'url' => route('marketplace.public.watch.show', $parameters),
            ];
        }
        if (! isset($story['event'])) {
            return $links;
        }
        $organizer = $entry->actor_kind === 'market' && $entry->market_id === $story['event'];
        if (! $organizer && ! $shop) {
            return $links;
        }
        $event = $feedDates !== null ? $feedDates->get($story['event']) : Market::find($story['event']);
        if (! $event) {
            return $links;
        }
        if ($event->superseded_by_market_id) {
            $replacement = $feed === null ? $this->publicMarkets()->find($event->superseded_by_market_id)
                : $feed['replacements']->get($event->superseded_by_market_id);
            $links['event'] = $replacement
                ? [...$this->eventLink($replacement), 'moved' => true, 'action' => 'View current date']
                : ['moved' => true];

            return $links;
        }
        if ($event->status === 'cancelled') {
            return $links + ['event' => ['cancelled' => true]];
        }
        if ($event->status !== 'published') {
            return $links;
        }
        $ended = ! $event->ends_at->isFuture();
        if ($feedDates === null) {
            app(MarketNotices::class)->attach($event->newCollection([$event]));
        }
        if ($event->hasCancellationNotice) {
            return $links + ['event' => $this->eventLink($event)];
        }
        $vendorId = $shop?->id ?? $story['vendor'] ?? null;
        $vendors = fn ($ids) => $feed === null ? $this->vendors($event, $ids)
            : $feed['vendors']->get($event->id, collect())->only((array) $ids);
        $vendor = $vendorId ? $vendors($vendorId)->get($vendorId) : null;
        if ($shop && ! $vendor) {
            return $ended ? $links : $links + ['event' => [...$this->eventLink($event), 'lineup_changed' => true]];
        }
        if (! $ended && $story['format'] === 'recap') {
            return $links;
        }
        if ($organizer) {
            $featured = isset($story['vendors']) && $story['format'] === 'recap'
                ? $vendors($story['vendors'])->mapWithKeys(fn ($shop, $id) => ['vendor:'.$id => $shop])
                : collect($vendor ? ['vendor' => $vendor] : []);
            foreach ($featured as $key => $maker) {
                $links[$key] = [
                    'action' => 'Visit maker', 'label' => $maker['name'], 'photo' => $maker['photo'],
                    'url' => route('marketplace.public.maker', $maker['slug']),
                ];
            }
        }

        return $links + ['event' => $this->eventLink($event, $vendor)];
    }

    private function eventLink(Market $event, ?array $vendor = null): array
    {
        $ended = ! $event->ends_at->isFuture();
        $appearance = EventBooths::appearanceLink($event, $vendor['slug'] ?? null, $vendor['booth'] ?? null);
        $booth = $appearance['booth'];

        return [
            'date' => $event->dateLabel(), 'market' => $event->name, 'ended' => $ended, 'booth' => $booth,
            'action' => $booth ? 'Find booth' : ($ended ? 'Past market' : 'Market details'),
            'label' => $event->name.' · '.$event->dateLabel(), 'url' => $appearance['url'], 'cancelled' => $event->hasCancellationNotice,
        ];
    }

    public function review(CommunityEntry $entry): array
    {
        $links = $this->links($entry);

        return [$links, $entry->status === 'pending' ? $this->issue($entry, $links) : null];
    }

    private function issue(CommunityEntry $entry, ?array $links = null): ?string
    {
        if (! $entry->story_context) {
            return null;
        }
        $links ??= $this->links($entry);
        if ($links['event']['moved'] ?? false) {
            return 'This market listing changed. Choose the current date.';
        }
        if ($links['event']['cancelled'] ?? false) {
            if ($entry->actor_kind !== 'market') {
                return 'This market was canceled. Change or remove the link.';
            }
            if ($links['event']['ended'] ?? false) {
                return 'This market date was canceled.';
            }
            if ($entry->story_context['format'] !== 'update') {
                return 'This market was canceled. Share a market update instead.';
            }
        }
        if ($links['event']['lineup_changed'] ?? false) {
            return 'This maker is no longer confirmed.';
        }
        if (isset($entry->story_context['product']) && ! isset($links['product'])) {
            return 'This product is unavailable. Change or remove the link.';
        }
        if (isset($entry->story_context['video_ref']) && ! isset($links['video'])) {
            return 'This video is unavailable. Change or remove the link.';
        }
        if (isset($entry->story_context['vendor']) && ! isset($links['vendor'])) {
            return 'This maker is no longer confirmed.';
        }
        if (collect($entry->story_context['vendors'] ?? [])->contains(fn ($id) => ! isset($links['vendor:'.$id]))) {
            return 'A featured maker is no longer confirmed. Check your recap.';
        }
        if (isset($entry->story_context['event']) && ! isset($links['event'])) {
            return 'This market link is unavailable.';
        }
        if (($links['event']['ended'] ?? false) && $entry->story_context['format'] !== 'recap') {
            return $entry->actor_kind === 'market' ? 'This market ended. Share a recap instead.' : 'This market ended. Change or remove the link.';
        }

        return null;
    }

    public function check(CommunityEntry $entry): void
    {
        if ($message = $this->issue($entry)) {
            abort(409, $message);
        }
    }

    private function pending(Identity $viewer, string $kind, int $id): \Illuminate\Database\Eloquent\Builder
    {
        return CommunityEntry::where('identity_id', $viewer->id)->where('status', 'pending')
            ->where('actor_kind', $kind)->where($kind === 'maker' ? 'maker_id' : 'market_id', $id)
            ->whereNotNull('story_context')->whereNull('parent_id')->whereNull('video_id');
    }

    public function editor(Request $request, Identity $viewer, string $kind, int $id): ?CommunityEntry
    {
        if (! $request->filled('revise')) {
            return null;
        }
        $request->validate(['revise' => 'integer|min:1', 'neighbor' => 'prohibited']);

        return $this->pending($viewer, $kind, $id)->with('photo')->findOrFail($request->integer('revise'));
    }

    /** The caller locks the active author. Serialize text and link changes with moderation and withdrawal. */
    public function revise(Identity $viewer, array $actor, array $data, array $story): CommunityEntry
    {
        $item = $this->pending($viewer, $actor['kind'], $actor['maker_id'] ?? $actor['market_id'])
            ->where('request_key', $data['request_key'])->lockForUpdate()->findOrFail($data['edit_entry']);
        $version = (int) $data['story_version'];
        $current = $item->story_context['version'] ?? 0;
        $next = [...$story, 'version' => $version + 1];
        $body = $data['body'] ?? null;
        if ($current === $version + 1 && $item->story_context == $next && $item->body === $body) {
            return $item;
        }
        abort_unless($current === $version, 409, 'This post changed. Reopen it from My posts.');
        if (blank($body) && ! $item->photo()->exists()) {
            throw ValidationException::withMessages(['body' => 'Write a message before saving.']);
        }
        $item->fill(['body' => $body, 'public_name' => $actor['name'], 'story_context' => $next]);
        $this->check($item);
        $item->report_reason = CommunityPublishing::reason($item, $item->photo?->alt, null);
        $item->save();

        return $item;
    }
}
