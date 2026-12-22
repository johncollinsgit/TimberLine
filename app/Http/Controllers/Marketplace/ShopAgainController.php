<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Order;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\ShopAgain;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ShopAgainController extends Controller
{
    private const REVIEWS = 'marketplace_repeat_reviews';

    public function __invoke(Request $request, int $id, MarketplaceAccess $access, ShopAgain $again)
    {
        abort_unless(config('marketplace.shop_again'), 404);
        $buyer = $access->identity($request);
        if (! $buyer) {
            abort_unless(($request->isMethod('GET') || $request->isMethod('POST')) && ! $request->expectsJson(), 403);

            $expired = $request->isMethod('POST') || $request->boolean('session_expired');

            return MemberSession::orderSignIn(($expired ? 'again-session-' : 'again-').$id)
                ->setStatusCode($request->isMethod('POST') ? 303 : 302);
        }
        $order = Order::forBuyer($buyer)->where('identity_id', $buyer->id)
            ->with('checkout', 'lines.maker', 'lines.eventPickup', 'lines.returns')->findOrFail($id);
        if (! $again->available($order, $buyer)) {
            return redirect()->route('marketplace.public.account.order', $order->id)
                ->with('status', 'These items are no longer available to order again.');
        }
        $session = $request->session();
        $reviewId = $request->query('review');
        $reviewId = is_string($reviewId) && Str::isUuid($reviewId) ? $reviewId : null;
        $reviewScope = $buyer->id.':'.$order->id.':';
        $draftOwner = ShopAgain::draftOwner($buyer);
        $draftKey = $draftOwner.':'.$order->id;
        $reviews = array_filter($session->get(self::REVIEWS, []), fn (array $review) => $review['expires'] > now()->timestamp);
        $savedReview = $reviewId !== null ? ($reviews[$reviewScope.$reviewId] ?? null) : null;
        if ($request->isMethod('GET')) {
            return response()->view('marketplace.shop-again', $again->page($request, $order, $buyer)
                + ['attempt' => (string) Str::uuid(), 'reviewId' => $savedReview ? $reviewId : null,
                    'draftOwner' => $draftOwner, 'draftKey' => $reviewId === null ? $draftKey : $draftKey.':'.$reviewId,
                    'submittedDraftKey' => $draftKey.':submitted', 'sessionExpired' => $request->boolean('session_expired'),
                    'review' => $reviewId === null ? null : ($savedReview['items'] ?? []),
                    'reviewNotice' => $reviewId === null ? null : ($savedReview['notice'] ?? 'This review expired. Choose what you’d like to add.')])
                ->header('Cache-Control', 'private, no-store');
        }

        $data = $request->validate([
            'attempt' => 'required|uuid',
            'items' => 'required|array|min:1|max:90',
            'items.*' => 'array:include,quantity,group,offers,accepted',
            'items.*.include' => 'sometimes|accepted',
            'items.*.quantity' => 'nullable|integer|min:1|max:99',
            'items.*.group' => 'nullable|string|max:80',
            'items.*.offers' => 'sometimes|array',
            'items.*.offers.*' => 'required|string|size:64',
            'items.*.accepted' => 'sometimes|array',
            'items.*.accepted.*' => 'accepted',
        ]);
        $seen = $session->get('marketplace_repeat_additions', []);
        $key = $reviewScope.$data['attempt'];
        if (in_array($key, $seen, true)) {
            return to_route('marketplace.public.cart')->with('repeat_finished', $draftKey);
        }
        $page = $again->page($request, $order, $buyer);
        try {
            $again->add($request, $page['items'], $data['items']);
        } catch (ValidationException $error) {
            if ($request->expectsJson() || $error->redirectTo) {
                throw $error;
            }
            // Only carry the shopper's intent. Every offer and acceptance must be fresh.
            $selection = collect($data['items'])->intersectByKeys($page['items'])
                ->filter(fn ($row) => ! empty($row['include']))
                ->map(fn ($row) => ['quantity' => $row['quantity'] ?? '', 'group' => $row['group'] ?? null])->all();
            if ($savedReview) {
                unset($reviews[$reviewScope.$reviewId]);
            }
            $nextReview = (string) Str::uuid();
            $reviews[$reviewScope.$nextReview] = ['items' => $selection, 'notice' => collect($error->errors())->flatten()->first(),
                'expires' => now()->addMinutes(30)->timestamp];
            $session->put(self::REVIEWS, array_slice($reviews, -8, preserve_keys: true));

            return to_route('marketplace.public.account.shop-again', ['id' => $id, 'review' => $nextReview]);
        }
        if ($savedReview) {
            unset($reviews[$reviewScope.$reviewId]);
            $session->put(self::REVIEWS, $reviews);
        }
        $session->put('marketplace_repeat_additions', array_slice([...$seen, $key], -40));

        return to_route('marketplace.public.cart')->with('status', 'Added to your bag.')->with('repeat_finished', $draftKey);
    }
}
