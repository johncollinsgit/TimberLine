<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class MarketplaceCheckoutResume
{
    private const SESSION = 'marketplace_checkout_returns';

    public function __construct(private MarketplaceAccess $access, private MarketplaceCheckout $checkout) {}

    public function canResume(Checkout $attempt): bool
    {
        $store = $this->access->store();

        return $attempt->identity_id && $attempt->provider === 'stripe'
            && ($attempt->snapshot['manual_card'] ?? false) && $store
            && $store->id === (int) ($attempt->snapshot['merchant']['store_id'] ?? 0);
    }

    public function start(Request $request, Checkout $attempt, ?string $paymentChoice): RedirectResponse
    {
        $expires = now()->addMinutes(10)->timestamp;
        $handoffs = array_filter($request->session()->get(self::SESSION, []), fn ($value) => $value['expires'] > now()->timestamp);
        $handle = bin2hex(random_bytes(12));
        $request->session()->put(self::SESSION, array_slice($handoffs, -7, null, true) + [
            $handle => ['checkout' => $attempt->uuid, 'expires' => $expires, 'payment' => $paymentChoice],
        ]);

        return MemberSession::orderSignIn('checkout-'.$handle)->header('Referrer-Policy', 'no-referrer');
    }

    public function finish(Request $request, Identity $buyer, string $handle): RedirectResponse
    {
        $pending = $request->session()->pull(self::SESSION.'.'.$handle);
        if (($pending['expires'] ?? 0) > now()->timestamp && $request->session()->has('marketplace_cart_owner')) {
            $attempt = Checkout::where('uuid', $pending['checkout'])->where('identity_id', $buyer->id)
                ->where('session_hash', $this->checkout->owner($request))->first();
            if ($attempt && $this->canResume($attempt)) {
                // Reconcile an open attempt before showing a fresh payment form in this session.
                return to_route('marketplace.public.checkout.status', [
                    'uuid' => $attempt->uuid,
                    'payment' => MarketplaceCardWindow::paymentChoice($attempt, $pending['payment'] ?? null),
                    'returned' => $attempt->status === 'card_ready' ? 1 : null,
                ]);
            }
        }

        return to_route('marketplace.public.cart')->with('status', 'This checkout is no longer available. Review your bag to continue.');
    }
}
