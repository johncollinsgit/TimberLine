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
    public function __invoke(Request $request, int $id, MarketplaceAccess $access, ShopAgain $again)
    {
        abort_unless(config('marketplace.shop_again'), 404);
        $buyer = $access->identity($request);
        if (! $buyer) {
            abort_unless(($request->isMethod('GET') || $request->isMethod('POST')) && ! $request->expectsJson(), 403);

            return MemberSession::orderSignIn('again-'.$id)->setStatusCode($request->isMethod('POST') ? 303 : 302);
        }
        $order = Order::forBuyer($buyer)->where('identity_id', $buyer->id)
            ->with('checkout', 'lines.maker', 'lines.eventPickup', 'lines.returns')->findOrFail($id);
        if (! $again->available($order, $buyer)) {
            return redirect()->route('marketplace.public.account.order', $order->id)
                ->with('status', 'These items are no longer available to order again.');
        }
        $reviewKey = 'marketplace_repeat_review.'.$buyer->id.'.'.$order->id;
        $draftOwner = ShopAgain::draftOwner($buyer);
        $draftKey = $draftOwner.':'.$order->id;
        if ($request->isMethod('GET')) {
            return response()->view('marketplace.shop-again', $again->page($request, $order, $buyer)
                + ['attempt' => (string) Str::uuid(), 'review' => $request->session()->pull($reviewKey),
                    'draftOwner' => $draftOwner, 'draftKey' => $draftKey, 'sessionExpired' => $request->boolean('session_expired')])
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
        $seen = $request->session()->get('marketplace_repeat_additions', []);
        $key = $buyer->id.':'.$id.':'.$data['attempt'];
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
            $review = collect($data['items'])->intersectByKeys($page['items'])
                ->filter(fn ($row) => ! empty($row['include']))
                ->map(fn ($row) => ['quantity' => $row['quantity'] ?? '', 'group' => $row['group'] ?? null])->all();

            return to_route('marketplace.public.account.shop-again', $id)
                ->withErrors($error->errors(), 'repeat')->with($reviewKey, $review);
        }
        $request->session()->put('marketplace_repeat_additions', array_slice([...$seen, $key], -40));

        return to_route('marketplace.public.cart')->with('status', 'Added to your bag.')->with('repeat_finished', $draftKey);
    }
}
