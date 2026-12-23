<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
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

    public function index(Request $request)
    {
        $buyer = $this->viewer($request);
        if (! $buyer && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('reviews');
        }

        abort_unless($buyer, 403);

        return response()->view('marketplace.reviews.history', ['reviews' => $this->reviews->history($buyer)])
            ->header('Cache-Control', 'private, no-store');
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
            return MemberSession::orderSignIn('review-'.$orderId.'-'.$lineId.($request->boolean('edit') ? '-edit' : ''));
        }
        abort_unless($member, 403);
        $data = $this->reviews->form($member, $orderId, $lineId);
        $review = $data['entry']['review'] ?? null;
        $product = $review?->status === 'published' && ProductReview::visibleTo($member)->whereKey($review->id)->exists()
            ? $review->listing : null;
        $notice = $request->session()->pull('opened_review_notice');
        $returnNotice = $review && ($notice['buyer'] ?? null) === $member->id && ($notice['review'] ?? null) === $review->id
            && app(MarketplaceNotifications::class)->alerts($member)
                ->where('kind', MarketplaceNotifications::PRODUCT_REVIEW_DECISION)
                ->where('event_key', $notice['key'])->where('subject_id', $review->id)->exists()
            ? $notice : null;
        $canRevise = $data['entry']['canRevise'] ?? false;
        $correcting = $canRevise && $request->boolean('edit');
        $revision = $canRevise ? ($review->latestDecision?->id ?? 0) : null;

        return response()->view('marketplace.reviews.form', $data + [
            'product' => $product,
            'draft' => $review ? null : $this->reviews->draft($member, $lineId),
            'supportReference' => $support->reference($member, $orderId, $lineId),
            'returnNotice' => $returnNotice,
            'correcting' => $correcting,
            'revision' => $revision,
            'draftKey' => hash_hmac('sha256', 'product-review:'.$member->id.':'.$orderId.':'.$lineId, config('app.key')),
            'restoreDraft' => $request->session()->get('review_attempt') === [$member->id, $orderId, $lineId, $correcting ? $revision : null]
                && ! $request->session()->get('errors')?->has('draft_version'),
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $orderId, int $lineId)
    {
        $correcting = $request->has('revision');
        $buyer = $this->viewer($request);
        if (! $buyer && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('review-'.$orderId.'-'.$lineId.($correcting ? '-edit' : ''), 303);
        }
        abort_unless($buyer, 403);
        try {
            $data = $request->validate(['rating' => 'required|integer|between:1,5', 'body' => 'required|string|max:1500',
                'revision' => 'sometimes|required|integer|min:0', 'draft_version' => 'nullable|uuid', 'public_review' => 'accepted'],
                ['public_review.accepted' => 'Confirm you want to share a public review.']);
            $this->reviews->submit($buyer, $orderId, $lineId, (int) $data['rating'], trim($data['body']),
                $request->has('revision') ? (int) $data['revision'] : null, $data['draft_version'] ?? null);
        } catch (ValidationException $exception) {
            $revision = $request->has('revision') ? $request->integer('revision', -1) : null;

            return $this->formError($request, $buyer, $orderId, $lineId, $exception, $revision);
        }

        return redirect()->route('marketplace.public.reviews.show', [$orderId, $lineId]);
    }

    public function saveDraft(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->viewer($request);
        if (! $buyer && ! $request->expectsJson()) {
            return MemberSession::orderSignIn('review-'.$orderId.'-'.$lineId, 303);
        }
        abort_unless($buyer, 403);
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

    private function formError(Request $request, Identity $buyer, int $orderId, int $lineId, ValidationException $exception, ?int $revision = null)
    {
        if ($request->expectsJson()) {
            throw $exception;
        }

        return to_route('marketplace.public.reviews.show', [$orderId, $lineId, 'edit' => $revision === null ? null : 1], 303)
            ->withErrors($exception->errors())->withInput($request->only('rating', 'body'))
            ->with('review_attempt', [$buyer->id, $orderId, $lineId, $revision]);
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
        $data = $request->validate(['action' => 'required|in:publish,hide,reject,dismiss', 'revision' => 'required|integer|min:0',
            'reason' => ['exclude_unless:action,reject,hide', 'required', Rule::in(array_keys(ProductReview::REASONS))]]);
        $this->reviews->moderate($request->user()->id, $review, $data['action'], $data['reason'] ?? null, (int) $data['revision']);

        return back()->with('status', 'Review decision saved.');
    }
}
