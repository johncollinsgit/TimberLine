<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MarketplaceAccess;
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
        $entry = ProductReview::visibleTo($buyer)->where('identity_id', $buyer->id)->findOrFail($review);
        $line = OrderLine::whereHas('order', fn ($order) => $order->forBuyer($buyer)->where('identity_id', $buyer->id))
            ->where('maker_id', $entry->maker_id)->where('listing_id', $entry->listing_id)->findOrFail($entry->order_line_id);

        return redirect()->route('marketplace.public.reviews.show', [$line->order_id, $line->id])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $orderId, int $lineId)
    {
        $member = $this->member($request);
        $data = $this->reviews->form($member, $orderId, $lineId);
        $review = $data['entry']['review'] ?? null;
        $product = $review?->status === 'published' && ProductReview::visibleTo($member)->whereKey($review->id)->exists()
            ? $review->listing : null;
        $draft = $review ? null : $this->reviews->draft($member, $lineId);
        $restoreDraft = $request->session()->get('review_attempt') === [$member->id, $orderId, $lineId]
            && ! $request->session()->get('errors')?->has('draft_version');

        return response()->view('marketplace.reviews.form', $data + compact('product', 'draft', 'restoreDraft'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->member($request);
        try {
            $data = $request->validate(['rating' => 'required|integer|between:1,5', 'body' => 'required|string|max:1500',
                'draft_version' => 'nullable|uuid', 'public_review' => 'accepted'], ['public_review.accepted' => 'Confirm you want to share a public review.']);
            $this->reviews->submit($buyer, $orderId, $lineId, (int) $data['rating'], trim($data['body']), $data['draft_version'] ?? null);
        } catch (ValidationException $exception) {
            return $this->formError($request, $buyer, $orderId, $lineId, $exception);
        }

        return redirect()->route('marketplace.public.reviews.show', [$orderId, $lineId]);
    }

    public function saveDraft(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->member($request);
        try {
            $data = $request->validate([
                'draft_action' => 'required|in:save,discard', 'draft_version' => 'nullable|uuid',
                'rating' => 'exclude_unless:draft_action,save|nullable|integer|between:1,5',
                'body' => 'exclude_unless:draft_action,save|nullable|string|max:1500',
            ]);
            $this->reviews->saveDraft($buyer, $orderId, $lineId, $data);
        } catch (ValidationException $exception) {
            return $this->formError($request, $buyer, $orderId, $lineId, $exception);
        }

        return to_route('marketplace.public.reviews.show', [$orderId, $lineId]);
    }

    private function formError(Request $request, Identity $buyer, int $orderId, int $lineId, ValidationException $exception)
    {
        if ($request->expectsJson()) {
            throw $exception;
        }

        return to_route('marketplace.public.reviews.show', [$orderId, $lineId])
            ->withErrors($exception->errors())->withInput($request->only('rating', 'body'))
            ->with('review_attempt', [$buyer->id, $orderId, $lineId]);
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
