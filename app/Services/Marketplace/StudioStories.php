<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class StudioStories
{
    public function organizer(Identity $identity, int $marketId): Market
    {
        abort_unless(MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $marketId)
            ->where('status', 'approved')->exists(), 403);

        $market = $this->publicMarkets()->findOrFail($marketId);
        app(MarketNotices::class)->attach($market->newCollection([$market]));

        return $market;
    }

    private function publicMarkets(): \Illuminate\Database\Eloquent\Builder
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id');
    }

    /** Batch public dates and active notices when rendering a feed. Writes always resolve their own date. */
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

        $dates = $this->publicMarkets()->whereKey(array_keys($ids))->get();
        app(MarketNotices::class)->attach($dates);

        return $dates->keyBy('id');
    }

    /** Select only public display fields from the confirmed roster. */
    public function vendors(Market $market, ?int $makerId = null): Collection
    {
        if ($market->hasCancellationNotice) {
            return collect();
        }

        return $market->makers()->wherePivot('status', 'approved')->where('marketplace_makers.status', 'approved')
            ->when($makerId !== null, fn ($q) => $q->where('marketplace_makers.id', $makerId))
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
        $items = collect();
        if ($only === null || str_starts_with($only, 'marketplace:')) {
            $items = Listing::publiclyVisible()->where('maker_id', $maker->id)->where('stock_quantity', '>', 0)
                ->when($only !== null, fn ($q) => $q->whereKey((int) substr($only, 12)))
                ->orderBy('title')->get(['id', 'slug', 'title', 'variant_label'])
                ->mapWithKeys(fn ($item) => ['marketplace:'.$item->id => [
                    'label' => implode(' · ', array_filter([$item->title, $item->variant_label])),
                    'url' => route('marketplace.public.product', $item->slug),
                ]]);
        }
        if ($only === null || str_starts_with($only, 'editorial:')) {
            foreach (app(EditorialShopCatalog::class)->reviewedFor($maker) as $item) {
                $id = 'editorial:'.$item['preference_id'];
                if ($item['preference_id'] && $item['purchase_mode'] === 'checkout' && ($only === null || $only === $id)) {
                    $items->put($id, [
                        'label' => implode(' · ', array_filter([$item['title'], $item['variant_label'] ?? null])),
                        'url' => route('marketplace.public.shop.good', [$maker->slug, $item['slug']]),
                    ]);
                }
            }
        }

        return $items;
    }

    public function makerStory(Request $request, Maker $maker): array
    {
        $input = $request->validate([
            'story_format' => 'required|in:update,journal',
            'heading' => 'required_if:story_format,journal|nullable|string|max:120',
            'product' => ['nullable', 'string', 'regex:/^(marketplace|editorial):[1-9][0-9]{0,17}$/D'],
            'market' => 'nullable|integer|min:1',
            'neighbor' => 'prohibited',
        ]);
        if (! empty($input['product']) && ! $this->products($maker, $input['product'])->has($input['product'])) {
            throw ValidationException::withMessages(['product' => 'That product is no longer available. Choose another or remove it.']);
        }

        return array_filter([
            'format' => $input['story_format'],
            'title' => $input['story_format'] === 'journal' ? $input['heading'] : null,
            'product' => $input['product'] ?? null,
            'event' => $request->integer('market'),
        ], fn ($value) => $value !== null && $value !== 0);
    }

    public function marketStory(Request $request, Market $market): array
    {
        $input = $request->validate([
            'story_format' => 'required|in:introduction,recap,update',
            'vendor' => 'required_if:story_format,introduction|nullable|integer|min:1',
            'product' => 'prohibited', 'market' => 'prohibited',
        ]);
        $kind = $input['story_format'];
        $ended = ! $market->ends_at->isFuture();
        if (($kind === 'recap') !== $ended) {
            throw ValidationException::withMessages(['story_format' => 'The market date changed. Open the date again to choose a post.']);
        }
        $vendor = $request->integer('vendor');
        if ($market->hasCancellationNotice && $vendor) {
            throw ValidationException::withMessages(['vendor' => 'This date was cancelled. Share an update instead.']);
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

    public function lineupNotice(CommunityEntry $entry, array $links): ?string
    {
        if ($links['event']['cancelled'] ?? false) {
            return 'Market cancelled';
        }
        if (($entry->story_context['format'] ?? null) === 'introduction'
            && ($links['event']['ended'] ?? true) === false && ! isset($links['vendor'])) {
            return 'This maker is no longer listed for this date.';
        }

        return null;
    }

    /** Resolve a post at submission, approval and display. Never embed a submitted URL or a stale booth. */
    public function links(CommunityEntry $entry, ?Collection $feedDates = null): array
    {
        $story = $entry->story_context;
        $links = [];
        if (! $story || $entry->parent_id || $entry->video_id) {
            return $links;
        }
        $shop = $entry->actor_kind === 'maker' ? $entry->maker : null;
        if ($shop?->status === 'approved' && isset($story['product'])) {
            $product = $this->products($shop, $story['product'])->get($story['product']);
            if ($product) {
                $links['product'] = ['action' => 'View product', ...$product];
            }
        }
        if (! isset($story['event'])) {
            return $links;
        }
        $organizer = $entry->actor_kind === 'market' && $entry->market_id === $story['event'];
        if (! $organizer && ! $shop) {
            return $links;
        }
        $event = $feedDates !== null ? $feedDates->get($story['event']) : $this->publicMarkets()->find($story['event']);
        if (! $event) {
            return $links;
        }
        if ($feedDates === null) {
            app(MarketNotices::class)->attach($event->newCollection([$event]));
        }
        $vendorId = $shop?->id ?? $story['vendor'] ?? null;
        $vendor = $vendorId ? $this->vendors($event, $vendorId)->get($vendorId) : null;
        if ($shop && ! $vendor && ! $event->hasCancellationNotice) {
            return $links;
        }
        $ended = ! $event->ends_at->isFuture();
        if (! $ended && $story['format'] === 'recap') {
            return $links;
        }
        if ($organizer && $vendor) {
            $links['vendor'] = [
                'action' => 'Visit maker', 'label' => $vendor['name'], 'photo' => $vendor['photo'],
                'url' => route('marketplace.public.maker', $vendor['slug']),
            ];
        }
        $links['event'] = [
            'cancelled' => $event->hasCancellationNotice,
            'date' => $event->dateLabel(), 'market' => $event->name, 'ended' => $ended, 'action' => $ended ? 'Past market' : 'Market details',
            'label' => implode(' · ', array_filter([$event->name, $event->dateLabel(), $ended ? null : ($vendor['booth'] ?? null)])),
            'url' => route('marketplace.public.markets.show', $event->slug),
        ];

        return $links;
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
        if (isset($entry->story_context['product']) && ! isset($links['product'])) {
            return 'This product is unavailable. Change or remove the link.';
        }
        if ($links['event']['cancelled'] ?? false) {
            if ($entry->actor_kind === 'maker') {
                return 'This date was cancelled. Change or remove the market link.';
            }
            if (isset($entry->story_context['vendor']) || $entry->story_context['format'] !== 'update') {
                return 'This date was cancelled. Share an update instead.';
            }
        }
        if (isset($entry->story_context['vendor']) && ! isset($links['vendor'])) {
            return 'This maker is no longer confirmed.';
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
        $item->save();

        return $item;
    }
}
