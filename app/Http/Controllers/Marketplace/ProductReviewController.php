<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\ProductReviews;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductReviewController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private ProductReviews $reviews) {}

    private function member(Request $request): Identity
    {
        abort_unless(config('marketplace.product_reviews'), 404);
        $member = $this->access->identity($request);
        abort_unless($member, 403);

        return $member;
    }

    public function manage(Request $request, int $review)
    {
        $buyer = $this->member($request);
        $entry = ProductReview::visibleTo($buyer)->ownedByBuyer($buyer)->with('orderLine:id,order_id')->findOrFail($review);

        return redirect()->route('marketplace.public.reviews.show', [$entry->orderLine->order_id, $entry->order_line_id])
            ->header('Cache-Control', 'private, no-store');
    }

    public function openAlert(Request $request, MarketplaceNotifications $notifications, string $key)
    {
        $buyer = $this->member($request);
        $page = $request->validate(['page' => 'nullable|integer|min:1|max:10000'])['page'] ?? 1;
        $notice = $notifications->inbox($buyer)->where('kind', 'product_review')->where('event_key', $key);
        $review = ProductReview::ownedByBuyer($buyer)->whereIn('status', ['published', 'rejected', 'hidden'])
            ->with('orderLine:id,order_id')->find((clone $notice)->value('subject_id') ?? 0);
        if (! $review) {
            return redirect()->route('marketplace.public.account.notifications', [], 303)
                ->with('status', 'This review alert is no longer available.');
        }

        $notice->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('marketplace.public.reviews.show', [$review->orderLine->order_id, $review->order_line_id], 303)
            ->with('opened_product_review', ['buyer' => $buyer->id, 'review' => $review->id, 'page' => $page, 'key' => $key])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $orderId, int $lineId)
    {
        $member = $this->member($request);
        $data = $this->reviews->form($member, $orderId, $lineId);
        $review = $data['entry']['review'] ?? null;
        $product = $review?->status === 'published' && ProductReview::visibleTo($member)->whereKey($review->id)->exists()
            ? $review->listing : null;

        $notice = $request->session()->get('opened_product_review');
        $returnNotice = $notice && $notice['buyer'] === $member->id && $notice['review'] === $review?->id ? $notice : null;

        return response()->view('marketplace.reviews.form', $data + [
            'product' => $product, 'returnNotice' => $returnNotice,
            'restoreDraft' => $request->session()->get('review_attempt') === [$member->id, $orderId, $lineId],
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->member($request);
        try {
            $data = $request->validate(['rating' => 'required|integer|between:1,5', 'body' => 'required|string|max:1500',
                'public_review' => 'accepted'], ['public_review.accepted' => 'Confirm you want to share a public review.']);
            $this->reviews->submit($buyer, $orderId, $lineId, (int) $data['rating'], trim($data['body']));
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors($exception->errors())->withInput($request->only('rating', 'body'))
                ->with('review_attempt', [$buyer->id, $orderId, $lineId]);
        }

        return redirect()->route('marketplace.public.reviews.show', [$orderId, $lineId]);
    }

    public function withdraw(Request $request, int $orderId, int $lineId)
    {
        $this->reviews->withdraw($this->member($request), $orderId, $lineId);

        return redirect()->route('marketplace.public.account.order', $orderId)->with('status', 'Review removed.');
    }

    public function report(Request $request, int $review)
    {
        $member = $this->member($request);
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(ProductReview::REASONS))]]);
        $this->reviews->report($member, $review, $data['reason']);

        return back()->with('status', 'Report sent for review.');
    }

    public function decide(Request $request, int $review)
    {
        abort_unless(config('marketplace.product_reviews'), 404);
        $data = $request->validate(['action' => 'required|in:publish,hide,reject,dismiss',
            'reason' => ['exclude_unless:action,reject,hide', 'required', Rule::in(array_keys(ProductReview::REASONS))]]);
        $this->reviews->moderate($request->user()->id, $review, $data['action'], $data['reason'] ?? null);

        return back()->with('status', 'Review decision saved.');
    }
}
