<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Identity;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MakerPlusBillingController
{
    public function __construct(private MarketplaceAccess $access, private MakerPlusBilling $billing) {}

    private function member(Request $request): Identity
    {
        $member = $this->access->identity($request);
        abort_unless($member && ! $request->attributes->has('studio_maker'), 403);

        return $member;
    }

    public function checkout(Request $request, int $id): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate(['billing_consent' => 'accepted', 'billing_offer' => 'required|string|max:40']);
        try {
            $url = $this->billing->checkout($id, $member->id, $data['billing_offer']);
        } catch (ConnectionException|HttpExceptionInterface $error) {
            return $this->feedback($request, $id, $error);
        }

        return $url ? redirect()->away($url, 303) : to_route('marketplace.public.plus.workspace', $id)
            ->with('status', 'That checkout is closed. Check your current Maker Plus status before trying again.');
    }

    public function portal(Request $request, int $id): RedirectResponse
    {
        try {
            return redirect()->away($this->billing->portal($id, $this->member($request)->id), 303);
        } catch (ConnectionException|HttpExceptionInterface $error) {
            return $this->feedback($request, $id, $error);
        }
    }

    private function feedback(Request $request, int $id, ConnectionException|HttpExceptionInterface $error): RedirectResponse
    {
        $code = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 503;
        if ($request->expectsJson() && $error instanceof HttpExceptionInterface) {
            throw $error;
        }
        $message = match ($code) {
            409 => 'Check your subscription below. If checkout is pending, wait for confirmation before trying again.',
            422, 423 => 'We couldn’t verify the billing setup for this shop. Contact support before trying again.',
            503 => $request->routeIs('marketplace.public.plus.portal')
                ? 'Stripe is temporarily unavailable. Try Manage billing again or contact support for help canceling.'
                : 'Stripe is temporarily unavailable. Return here to resume the same checkout.',
            default => throw $error,
        };

        return to_route('marketplace.public.plus.workspace', $id)->with('status', $message);
    }
}
