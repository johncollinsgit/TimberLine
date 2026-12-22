<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\ProductReview;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductReviews
{
    private const PER_PAGE = 5;

    public function __construct(private VerifiedPurchase $purchase, private MarketplaceNotifications $notifications) {}

    /** Called with an order already scoped by Order::forBuyer. A guest email match is insufficient. */
    public function forOrder(Order $order, Identity $buyer, bool $lock = false): Collection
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
        $eligiblePurchase = $this->purchase->eligibleRetainedOrder($order);

        return $lines->mapWithKeys(function ($line) use ($existing, $buyer, $items, $shops, $eligiblePurchase) {
            $review = $existing->get($line->id);
            if ($review && ((int) $review->identity_id !== $buyer->id || $review->status === 'withdrawn')) {
                return [];
            }
            $retained = $eligiblePurchase && ! $shops->contains($line->maker_id) && $this->purchase->eligibleLine($line);
            if (! $review && (! $retained || ! $items->has($line->listing_id)
                || (int) $items->get($line->listing_id) !== (int) $line->maker_id)) {
                return [];
            }

            // A stamp is derived once per retained line, regardless of quantity or rating.
            // Refunding the purchase can remove this private stamp, never the public text.
            return [$line->id => ['review' => $review, 'stamp' => $retained && $review?->status === 'published'
                && (int) $line->maker_id === (int) $review->maker_id && (int) $line->listing_id === (int) $review->listing_id]];
        });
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
            ->with(['maker', 'returns' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate()),
                'eventPickup' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate())])->get();
        abort_if($lines->isEmpty(), 404);
        $order->setRelation('lines', $lines);
        $line = $lines->first();
        $entry = $this->forOrder($order, $buyer, $lock)->get($lineId);

        return compact('order', 'line', 'entry');
    }

    public function submit(Identity $buyer, int $orderId, int $lineId, int $rating, string $body): void
    {
        DB::transaction(function () use ($buyer, $orderId, $lineId, $rating, $body): void {
            ['line' => $line, 'entry' => $entry] = $this->form($buyer, $orderId, $lineId, true);
            if (! $entry) {
                throw ValidationException::withMessages(['review' => 'This purchase is no longer eligible for a review.']);
            }
            if ($review = $entry['review']) {
                if ($review->rating !== $rating || $review->body !== $body) {
                    throw ValidationException::withMessages(['review' => 'You already submitted a review for this item.']);
                }

                return;
            }
            ProductReview::create([
                'order_line_id' => $lineId, 'identity_id' => $buyer->id, 'maker_id' => $line->maker_id,
                'listing_id' => $line->listing_id, 'rating' => $rating, 'body' => $body, 'status' => 'pending',
            ]);
        }, 3);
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

    public function moderate(int $operator, int $id, string $action, ?string $reason): void
    {
        DB::transaction(function () use ($operator, $id, $action, $reason): void {
            $review = ProductReview::lockForUpdate()->findOrFail($id);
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
