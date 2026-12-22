<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\OrderSupportReceipt;
use App\Services\Marketplace\ProductReviews;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductReviewController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private ProductReviews $reviews) {}

    private function viewer(Request $request): ?Identity
    {
        abort_unless(config('marketplace.product_reviews'), 404);

        return $this->access->identity($request);
    }

    private function member(Request $request): Identity
    {
        $member = $this->viewer($request);
        abort_unless($member, 403);

        return $member;
    }

    public function manage(Request $request, int $review)
    {
        $buyer = $this->viewer($request);
        if (! $buyer && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('reviewed-'.$review);
        }
        abort_unless($buyer, 403);
        $line = $this->reviews->publishedAuthorLine($buyer, $review);
        abort_unless($line, 404);

        return redirect()->route('marketplace.public.reviews.show', [$line->order_id, $line->id])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $orderId, int $lineId, OrderSupportReceipt $support)
    {
        $member = $this->viewer($request);
        if (! $member && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('review-'.$orderId.'-'.$lineId);
        }
        abort_unless($member, 403);
        $data = $this->reviews->form($member, $orderId, $lineId);
        $review = $data['entry']['review'] ?? null;
        $product = $review?->status === 'published' && ProductReview::visibleTo($member)->whereKey($review->id)->exists()
            ? $review->listing : null;

        return response()->view('marketplace.reviews.form', $data + [
            'product' => $product,
            'supportReference' => $support->reference($member, $orderId, $lineId),
            'draftKey' => hash_hmac('sha256', 'product-review:'.$member->id.':'.$orderId.':'.$lineId, config('app.key')),
            'restoreDraft' => $request->session()->get('review_attempt') === [$member->id, $orderId, $lineId],
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->viewer($request);
        if (! $buyer && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('review-'.$orderId.'-'.$lineId, 303);
        }
        abort_unless($buyer, 403);
        try {
            $data = $request->validate(['rating' => 'required|integer|between:1,5', 'body' => 'required|string|max:1500',
                'public_review' => 'accepted'], ['public_review.accepted' => 'Confirm you want to share a public review.']);
            $this->reviews->submit($buyer, $orderId, $lineId, (int) $data['rating'], trim($data['body']));
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return redirect()->route('marketplace.public.reviews.show', [$orderId, $lineId], 303)
                ->withErrors($exception->errors())->withInput($request->only('rating', 'body'))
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
