<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Checkout;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCardWindow;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceCheckoutResume;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplacePilotAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CardWindowController extends Controller
{
    private function owned(Request $request, string $uuid, bool $allowSignInPrompt = false): Checkout
    {
        $row = Checkout::where('uuid', $uuid)->where('session_hash', app(MarketplaceCheckout::class)->owner($request))
            ->where('provider', 'stripe')->firstOrFail();
        abort_unless($row->snapshot['manual_card'] ?? false, 404);
        if ($row->identity_id) {
            $viewer = app(MarketplaceAccess::class)->identity($request);
            if ($allowSignInPrompt && ! $viewer && app(MarketplaceCheckoutResume::class)->canResume($row)) {
                abort(401);
            }
            abort_unless($row->identity_id === $viewer?->id, 404);
        }

        return $row;
    }

    public function checkAccess(Request $request, string $uuid, MarketplacePilotAccess $pilot): JsonResponse
    {
        DB::transaction(function () use ($request, $uuid, $pilot) {
            $row = $this->owned($request, $uuid, allowSignInPrompt: true);
            $locked = Checkout::lockForUpdate()->findOrFail($row->id);
            abort_unless($locked->status === 'card_ready' && ! MarketplaceCardWindow::checking($locked) && $locked->expires_at->isFuture()
                && $pilot->canOffer($locked), 409);
            if (! isset($locked->snapshot['pilot_factor_version'])) {
                abort_unless($locked->identity_id, 409);

                return;
            }
            $cart = $locked->provider_cart;
            $timestamp = now()->timestamp;
            $cart['pilot_approvals'][$timestamp] = $timestamp;
            $locked->update(['provider_cart' => $cart]);
        });

        return response()->json(['approved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Request $request, string $uuid, MarketplaceNativeCheckout $payments, MarketplaceCardWindow $window): RedirectResponse
    {
        $row = $this->owned($request, $uuid);
        $next = redirect()->route('marketplace.public.checkout.status', [
            'uuid' => $uuid, 'payment' => MarketplaceCardWindow::paymentChoice($row, $request->query('payment')),
        ]);
        if (in_array($row->status, MarketplaceCardWindow::OPEN, true)) {
            try {
                if ($row->status === 'card_ready') {
                    $window->startConfirmationCheck($row);
                }
                $payments->reconcile($row);
            } catch (Throwable) {
                return $next->withErrors(['checkout' => 'Payment status unavailable. Try again shortly.']);
            }
        }

        return $next;
    }

    public function cancel(Request $request, string $uuid, MarketplaceCardWindow $window): RedirectResponse
    {
        $row = $this->owned($request, $uuid);
        $data = $request->validate(['action' => 'required|in:all,preview,confirm,discard', 'revision' => 'required|integer|min:0',
            'remove' => 'required_if:action,preview|array|max:90', 'remove.*' => 'integer|min:0|max:99',
            'change' => 'required_if:action,confirm,discard|uuid']);
        $revision = (int) $data['revision'];
        $next = redirect()->route('marketplace.public.checkout.status', $uuid);
        if ($data['action'] === 'all') {
            try {
                $window->cancel($row, $revision);
            } catch (Throwable) {
                return $next->withErrors(['checkout' => 'Check your payment status to confirm whether cancellation completed.']);
            }
        } elseif ($data['action'] === 'discard') {
            $window->discard($row, $data['change']);
        } elseif ($data['action'] === 'confirm') {
            $window->confirm($row, $data['change']);

            return $next->with('status', 'Items canceled. We’ll charge the updated total.');
        } else {
            $remove = array_map('intval', $data['remove']);
            if (! array_sum($remove)) {
                throw ValidationException::withMessages(['remove' => 'Choose how many items to cancel.']);
            }
            try {
                $window->preview($row, $revision, $remove);
            } catch (ValidationException $exception) {
                return $next->withErrors($exception->errors());
            } catch (Throwable) {
                return $next->withErrors(['checkout' => 'We couldn’t confirm this change. Check the current total. You can still cancel the whole order during the countdown.']);
            }
        }

        return $next;
    }
}
