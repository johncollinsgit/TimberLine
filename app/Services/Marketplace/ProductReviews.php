<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\ProductReview;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class ProductReviews
{
    private const PER_PAGE = 5;

    private const DRAFT = 'mm_product_review_draft';

    public function __construct(private VerifiedPurchase $purchase, private MarketplaceNotifications $notifications) {}

    /** Called with an order already scoped by Order::forBuyer. A guest email match is insufficient. */
    public function forOrder(Order $order, Identity $buyer, bool $lock = false, bool $withDrafts = false): Collection
    {
        if (! config('marketplace.product_reviews') || (int) $order->identity_id !== $buyer->id) {
            return collect();
        }

        $lines = $order->lines;
        $existing = ProductReview::whereIn('order_line_id', $lines->modelKeys())
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('order_line_id');
        $shops = $buyer->memberships()->when($lock, fn ($q) => $q->lockForUpdate())->pluck('maker_id');
        $items = Listing::publiclyVisible()->whereIn('id', $lines->pluck('listing_id'))
            ->when($lock, fn ($q) => $q->lockForUpdate())->pluck('maker_id', 'id');
        $paid = $this->purchase->eligibleRetainedOrder($order);
        $drafts = $withDrafts ? Operation::where('kind', self::DRAFT)->where('status', 'draft')
            ->whereIn('uuid', $lines->map(fn ($line) => $this->draftKey($buyer, $line->id)))
            ->pluck('subject_id')->flip() : collect();

        return $lines->mapWithKeys(function ($line) use ($existing, $buyer, $items, $shops, $paid, $drafts) {
            $review = $existing->get($line->id);
            if ($review && ((int) $review->identity_id !== $buyer->id || $review->status === 'withdrawn')) {
                return [];
            }
            $retained = $paid && ! $shops->contains($line->maker_id) && $this->purchase->eligibleLine($line);
            $eligible = $retained && $items->has($line->listing_id) && (int) $items->get($line->listing_id) === (int) $line->maker_id;
            $draft = $drafts->has($line->id);
            if (! $review && ! $eligible && ! $draft) {
                return [];
            }

            return [$line->id => [
                'review' => $review,
                'draft' => $draft,
                'eligible' => $eligible,
                'stamp' => $retained && $this->earnedStamp($line, $review),
                'canRevise' => $this->matchesItem($line, $review) && $this->canRevise($line, $review, $shops, $items),
            ]];
        });
    }

    private function matchesItem(OrderLine $line, ?ProductReview $review): bool
    {
        return $review && (int) $line->maker_id === (int) $review->maker_id
            && (int) $line->listing_id === (int) $review->listing_id;
    }

    private function earnedStamp(OrderLine $line, ?ProductReview $review): bool
    {
        // One private stamp per retained line, regardless of quantity or rating.
        return $review?->status === 'published' && $this->matchesItem($line, $review);
    }

    private function canRevise(OrderLine $line, ProductReview $review, Collection $shops, Collection $items): bool
    {
        return in_array($review->status, ['hidden', 'rejected'], true)
            && ! $shops->contains($line->maker_id) && (int) $items->get($line->listing_id) === (int) $line->maker_id;
    }

    public function history(Identity $buyer): Paginator
    {
        $owned = fn ($orders) => $orders->forBuyer($buyer)->where('identity_id', $buyer->id)->where('test_mode', false);
        $reviews = ProductReview::where('identity_id', $buyer->id)->where('status', '!=', 'withdrawn')
            ->whereHas('line', fn ($line) => $line->whereHas('order', $owned)
                ->whereColumn('marketplace_order_lines.maker_id', 'marketplace_product_reviews.maker_id')
                ->whereColumn('marketplace_order_lines.listing_id', 'marketplace_product_reviews.listing_id'))
            ->with(['line.order' => $owned, 'line.order.checkout', 'line.maker', 'line.returns', 'line.eventPickup'])
            ->latest('id')->simplePaginate(12);

        $shops = $buyer->memberships()->pluck('maker_id');
        $items = Listing::publiclyVisible()->whereIn('id', $reviews->getCollection()->pluck('listing_id'))->pluck('maker_id', 'id');
        $paidOrders = [];
        $reviews->through(function (ProductReview $review) use ($shops, $items, &$paidOrders) {
            $line = $review->line;
            $order = $line?->order;
            if (! $order) {
                return null;
            }

            $stamp = $this->earnedStamp($line, $review) && ! $shops->contains($line->maker_id)
                && ($paidOrders[$order->id] ??= $this->purchase->eligibleRetainedOrder($order))
                && $this->purchase->eligibleLine($line);

            $canRevise = $this->canRevise($line, $review, $shops, $items);

            return compact('order', 'line', 'review', 'stamp', 'canRevise');
        });
        $reviews->setCollection($reviews->getCollection()->filter());

        return $reviews;
    }

    public function publishedAuthorLine(Identity $buyer, int $review): ?OrderLine
    {
        $entry = ProductReview::visibleTo($buyer)->where('identity_id', $buyer->id)->find($review);
        if (! $entry) {
            return null;
        }

        return OrderLine::whereHas('order', fn ($order) => $order->forBuyer($buyer)->where('identity_id', $buyer->id))
            ->where('maker_id', $entry->maker_id)->where('listing_id', $entry->listing_id)->find($entry->order_line_id);
    }

    public function form(Identity $buyer, int $orderId, int $lineId, bool $lock = false): array
    {
        $order = Order::forBuyer($buyer)->where('identity_id', $buyer->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($orderId);
        $lines = $order->lines()->whereKey($lineId)->when($lock, fn ($q) => $q->lockForUpdate())
            ->when(! $lock, fn ($q) => $q->with('maker'))
            ->with(['returns' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate()),
                'eventPickup' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate())])->get();
        abort_if($lines->isEmpty(), 404);
        $order->setRelation('lines', $lines);
        $line = $lines->first();
        $entry = $this->forOrder($order, $buyer, $lock)->get($lineId);

        return compact('order', 'line', 'entry');
    }

    private function draftKey(Identity $buyer, int $lineId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/review-drafts/'.$buyer->id.'/'.$lineId)->toString();
    }

    private function drafts(Identity $buyer, int $lineId): Builder
    {
        return Operation::withAttributes([
            'uuid' => $this->draftKey($buyer, $lineId),
            'kind' => self::DRAFT, 'subject_id' => $lineId, 'status' => 'draft',
        ]);
    }

    public function draft(Identity $buyer, int $lineId): ?array
    {
        return $this->drafts($buyer, $lineId)->first()?->payload;
    }

    private function requireDraftVersion(?Operation $draft, ?string $version): void
    {
        if (($draft?->payload['version'] ?? null) !== $version) {
            throw ValidationException::withMessages(['draft_version' => 'Your saved draft changed. Review the current version before continuing.']);
        }
    }

    public function saveDraft(Identity $buyer, int $orderId, int $lineId, array $data): void
    {
        DB::transaction(function () use ($buyer, $orderId, $lineId, $data): void {
            ['entry' => $entry] = $this->form($buyer, $orderId, $lineId, true);
            $drafts = $this->drafts($buyer, $lineId);
            $draft = $drafts->lockForUpdate()->first();
            if ($data['draft_action'] === 'discard') {
                if ($draft) {
                    $this->requireDraftVersion($draft, $data['draft_version'] ?? null);
                    $draft->delete();
                }

                return;
            }
            if (! $entry || $entry['review']) {
                throw ValidationException::withMessages(['review' => 'This purchase is no longer eligible for a new review.']);
            }
            $rating = isset($data['rating']) ? (int) $data['rating'] : null;
            $body = trim($data['body'] ?? '');
            if ($rating === null && $body === '') {
                throw ValidationException::withMessages(['body' => 'Choose a rating or write a few words to save a draft.']);
            }
            if ($draft && $draft->payload['rating'] === $rating && $draft->payload['body'] === $body) {
                return;
            }
            $this->requireDraftVersion($draft, $data['draft_version'] ?? null);
            $payload = ['rating' => $rating, 'body' => $body, 'version' => (string) Str::uuid()];
            ($draft ?? $drafts->newModelInstance())->fill(['payload' => $payload])->save();
        }, 3);
    }

    public function submit(Identity $buyer, int $orderId, int $lineId, int $rating, string $body, ?int $revision = null, ?string $draftVersion = null): void
    {
        DB::transaction(function () use ($buyer, $orderId, $lineId, $rating, $body, $revision, $draftVersion): void {
            ['line' => $line, 'entry' => $entry] = $this->form($buyer, $orderId, $lineId, true);
            if (! $entry) {
                throw ValidationException::withMessages(['review' => 'This purchase is no longer eligible for a review.']);
            }
            if ($revision !== null) {
                $this->revise($entry, $buyer, $revision, $rating, $body);

                return;
            }
            if ($review = $entry['review']) {
                if ($review->rating !== $rating || $review->body !== $body) {
                    throw ValidationException::withMessages(['review' => 'You already submitted a review for this item.']);
                }

                return;
            }
            $draft = $this->drafts($buyer, $lineId)->lockForUpdate()->first();
            $this->requireDraftVersion($draft, $draftVersion);
            ProductReview::create([
                'order_line_id' => $lineId, 'identity_id' => $buyer->id, 'maker_id' => $line->maker_id,
                'listing_id' => $line->listing_id, 'rating' => $rating, 'body' => $body, 'status' => 'pending',
            ]);
            $draft?->delete();
        }, 3);
    }

    private function revise(array $entry, Identity $buyer, int $revision, int $rating, string $body): void
    {
        $review = $entry['review'];
        $decision = $review?->latestDecision;
        if ($decision?->action === 'product_review.revise' && $decision->details['previous'] === $revision
            && $review->rating === $rating && $review->body === $body) {
            return;
        }
        if (! $entry['canRevise'] || ($decision?->id ?? 0) !== $revision) {
            throw ValidationException::withMessages(['review' => 'The review has changed. Open your review again.']);
        }

        $review->update(['rating' => $rating, 'body' => $body, 'status' => 'pending', 'reason' => null, 'published_at' => null]);
        $this->notifications->productReviewDecision($review);
        Audit::create(['identity_id' => $buyer->id, 'action' => 'product_review.revise',
            'subject_id' => $review->id, 'details' => ['previous' => $revision]]);
    }

    public function withdraw(Identity $buyer, int $orderId, int $lineId): void
    {
        DB::transaction(function () use ($buyer, $orderId, $lineId): void {
            $order = Order::forBuyer($buyer)->where('identity_id', $buyer->id)->lockForUpdate()->findOrFail($orderId);
            $order->lines()->whereKey($lineId)->firstOrFail();
            $review = ProductReview::where('order_line_id', $lineId)->where('identity_id', $buyer->id)
                ->lockForUpdate()->firstOrFail();
            $review->update(['status' => 'withdrawn', 'body' => null, 'rating' => null, 'reason' => null]);
            $review->reports()->whereNull('resolved_at')->update(['resolved_at' => now()]);
            $this->notifications->productReviewDecision($review);
        }, 3);
    }

    /** @return array{productReviews: ?Paginator, productReviewSummary: ?array{average: float, count: int, ratings: array<int, int>}, productReviewRating: ?int} */
    public function forProduct(?Listing $listing, ?Identity $viewer): array
    {
        $empty = ['productReviews' => null, 'productReviewSummary' => null, 'productReviewRating' => null];
        if (! config('marketplace.product_reviews') || ! $listing) {
            return $empty;
        }

        $reviews = ProductReview::visibleTo($viewer)->where('listing_id', $listing->id)
            ->where('maker_id', $listing->maker_id)->whereBetween('rating', [1, 5]);
        $ratings = (clone $reviews)->select('rating')->selectRaw('count(*) as total')->groupBy('rating')
            ->pluck('total', 'rating')->map(fn ($total) => (int) $total);
        $count = $ratings->sum();
        if ($count === 0) {
            return $empty;
        }

        $average = $ratings->map(fn ($total, $stars) => $total * $stars)->sum() / $count;
        $filter = request()->query('review_rating');
        $rating = in_array($filter, ['1', '2', '3', '4', '5'], true) ? (int) $filter : null;
        $page = null;
        // Resolve the position against this viewer's feed, including ties and blocks.
        $focus = request()->integer('review');
        if ($viewer && $focus > 0) {
            $target = (clone $reviews)->where('identity_id', $viewer->id)->find($focus);
            if ($target) {
                $ahead = (clone $reviews)->where(fn ($q) => $q->where('published_at', '>', $target->published_at)
                    ->orWhere(fn ($tie) => $tie->where('published_at', $target->published_at)->where('id', '>', $target->id)))->count();
                $page = intdiv($ahead, self::PER_PAGE) + 1;
                $rating = null;
            }
        }

        $items = $reviews->when($rating, fn ($query) => $query->where('rating', $rating))
            ->select(['id', 'rating', 'body', 'published_at'])
            ->selectRaw('case when identity_id = ? then 1 else 0 end as own_review', [$viewer?->id])
            ->latest('published_at')->latest('id')
            ->simplePaginate(self::PER_PAGE, ['*'], 'reviews', $page)
            ->appends(request()->except(['review', 'reviews', 'review_rating']) + ['review_rating' => $rating])
            ->fragment('product-reviews');

        return [
            'productReviews' => $items,
            'productReviewSummary' => ['average' => $average, 'count' => $count, 'ratings' => $ratings->all()],
            'productReviewRating' => $rating,
        ];
    }

    public function report(Identity $viewer, int $id, string $reason): void
    {
        DB::transaction(function () use ($viewer, $id, $reason): void {
            $review = ProductReview::visibleTo($viewer)->where('identity_id', '!=', $viewer->id)->lockForUpdate()->findOrFail($id);
            $review->reports()->firstOrCreate(['identity_id' => $viewer->id], ['reason' => $reason, 'created_at' => now()]);
        }, 3);
    }

    public function moderate(int $operator, int $id, string $action, ?string $reason, int $revision): void
    {
        DB::transaction(function () use ($operator, $id, $action, $reason, $revision): void {
            $review = ProductReview::lockForUpdate()->findOrFail($id);
            abort_unless(($review->latestDecision?->id ?? 0) === $revision, 409, 'This review has changed. Reopen it before deciding.');
            $decision = match ($action) {
                'publish' => 'published', 'reject' => 'rejected', 'hide' => 'hidden', 'dismiss' => 'published',
            };
            $pending = in_array($action, ['publish', 'reject'], true);
            abort_unless($review->status === ($pending ? 'pending' : 'published'), 409);
            $reports = $review->reports()->whereNull('resolved_at');
            abort_if($action === 'dismiss' && ! $reports->exists(), 409);
            if ($action === 'publish') {
                abort_unless($review->author?->active && $review->listing?->maker_id === $review->maker_id
                    && ! $review->author->memberships()->where('maker_id', $review->maker_id)->exists(), 409);
            }
            $review->update([
                'status' => $decision, 'reason' => $reason,
                'published_at' => $action === 'publish' ? now() : $review->published_at,
            ]);
            $reports->update(['resolved_at' => now()]);
            Audit::create(['actor_user_id' => $operator, 'action' => 'product_review.'.$action,
                'subject_id' => $id, 'details' => ['reason' => $reason]]);
            if ($action !== 'dismiss') {
                $this->notifications->productReviewDecision($review);
            }
        }, 3);
    }
}
