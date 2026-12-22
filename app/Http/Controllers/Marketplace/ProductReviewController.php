<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MemberSession;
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

    public function index(Request $request)
    {
        abort_unless(config('marketplace.product_reviews'), 404);
        $buyer = $this->access->identity($request);
        if (! $buyer) {
            return MemberSession::orderSignIn('reviews');
        }

        return response()->view('marketplace.reviews.history', ['reviews' => $this->reviews->history($buyer)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function manage(Request $request, int $review)
    {
        $buyer = $this->member($request);
        $line = $this->reviews->publishedLineForBuyer($buyer, $review);
        abort_unless($line, 404);

        return redirect()->route('marketplace.public.reviews.show', [$line->order_id, $line->id])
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
        $draft = $review ? null : $this->reviews->draft($member, $lineId);
        $correcting = $request->boolean('edit') && ($data['entry']['canRevise'] ?? false);
        $revision = $correcting ? ($review->latestDecision?->id ?? 0) : null;
        $restoreDraft = $request->session()->get('review_attempt') === [$member->id, $orderId, $lineId, $revision]
            && ! $request->session()->get('errors')?->has('draft_version');

        $notice = $request->session()->get('opened_product_review');
        $returnNotice = $notice && $notice['buyer'] === $member->id && $notice['review'] === $review?->id ? $notice : null;

        return response()->view('marketplace.reviews.form', $data + compact('product', 'draft', 'correcting', 'revision', 'restoreDraft', 'returnNotice'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $orderId, int $lineId)
    {
        $buyer = $this->member($request);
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

    private function formError(Request $request, Identity $buyer, int $orderId, int $lineId, ValidationException $exception, ?int $revision = null)
    {
        if ($request->expectsJson()) {
            throw $exception;
        }

        return to_route('marketplace.public.reviews.show', [$orderId, $lineId, 'edit' => $revision === null ? null : 1])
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
