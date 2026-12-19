<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Only native pilot admissions. Never gate existing holds, captures or refunds here. */
final class MarketplacePilotAccess
{
    public function active(): bool
    {
        return config('marketplace.checkout_provider') === 'everbranch'
            && (config('marketplace.stripe_platform.live')
                || config('marketplace.stripe_platform.pilot_buyer_ids') !== null
                || config('marketplace.stripe_platform.pilot_maker_listings') !== null);
    }

    /** A malformed entry closes the entire list. Never coerce names, ranges, wildcards or partial IDs. */
    private function entries(string $key, int $parts): array
    {
        $value = config('marketplace.stripe_platform.'.$key);
        if (! is_string($value)) {
            return [];
        }
        $entries = array_map('trim', explode(',', $value));
        foreach ($entries as $entry) {
            $ids = explode(':', $entry);
            if (count($ids) !== $parts) {
                return [];
            }
            foreach ($ids as $id) {
                if ((int) $id < 1 || (string) (int) $id !== $id) {
                    return [];
                }
            }
        }

        return $entries;
    }

    public function configured(): bool
    {
        return config('marketplace.stripe_platform.enabled') && config('marketplace.stripe_platform.manual_cards')
            && $this->entries('pilot_buyer_ids', 1) && $this->entries('pilot_maker_listings', 2);
    }

    private function allows(?Identity $buyer, array $listings): bool
    {
        if (! $buyer || ! $listings || ! in_array((string) $buyer->id, $this->entries('pilot_buyer_ids', 1), true)) {
            return false;
        }
        $approved = $this->entries('pilot_maker_listings', 2);
        $recipients = [];
        foreach ($listings as $listing) {
            if (! $listing || $listing->status !== 'approved' || $listing->maker?->status !== 'approved'
                || ! in_array($listing->maker_id.':'.$listing->id, $approved, true)) {
                return false;
            }
            if (! isset($recipients[$listing->maker_id])) {
                $recipient = app(MakerStripeOnboarding::class)->destination($listing->maker_id);
                if (! $recipient || in_array($recipient, $recipients, true)) {
                    return false;
                }
                $recipients[$listing->maker_id] = $recipient;
            }
        }

        return true;
    }

    public function bagIssue(Request $request, string $group, array $listings): ?string
    {
        if (! $this->active()) {
            return null;
        }
        $buyer = app(MarketplaceAccess::class)->identity($request);
        if (! $buyer) {
            return 'Sign in with your invited account to check out.';
        }
        $cart = collect($request->session()->get('marketplace_cart', []))->whereStrict('group', $group);
        if ($cart->count() !== count($listings) || ! $this->allows($buyer, $listings)) {
            return 'Checkout is limited to invited shoppers and selected items.';
        }

        return null;
    }

    public function guardBag(Request $request, string $group, array $listings): void
    {
        if ($issue = $this->bagIssue($request, $group, $listings)) {
            throw ValidationException::withMessages(['checkout' => $issue])->redirectTo('/cart');
        }
    }

    public function guardRetry(Checkout $row): void
    {
        if (in_array($row->status, ['creating', 'ready', 'unknown', 'card_setup', 'card_ready'], true)
            && (($this->active() && ! isset($row->snapshot['pilot_factor_version'])) || ! $this->canOffer($row))) {
            throw ValidationException::withMessages(['checkout' => 'This checkout is no longer available. Review your bag.'])->redirectTo('/cart');
        }
    }

    /** Re-read current account, buyer and inventory ownership for a saved checkout. */
    public function canOffer(Checkout $row): bool
    {
        $snapshot = $row->snapshot;
        $merchant = $snapshot['merchant'] ?? [];
        if (! isset($snapshot['pilot_factor_version'])) {
            // Never resume an older unrestricted form as a pilot checkout.
            return ! ($merchant['stripe_platform'] ?? false) || ! (($merchant['livemode'] ?? true) || $this->active());
        }
        if (! $this->active() || ! ($merchant['stripe_platform'] ?? false)
            || $merchant['platform_fingerprint'] !== app(MarketplaceStripePlatform::class)->fingerprint()
            || $merchant['store_id'] !== app(MarketplaceAccess::class)->store()?->id
            || app(MarketplaceNativeCheckout::class)->blockers()) {
            return false;
        }
        $buyer = Identity::whereKey($row->identity_id)->where('active', true)->first();
        if (! $buyer || (int) IdentityFactor::find($buyer->id)?->version !== $snapshot['pilot_factor_version']) {
            return false;
        }
        $listings = Listing::with('maker')->whereKey(array_column($snapshot['lines'], 'listing_id'))->get()->keyBy('id');
        if (! $this->allows($buyer, $listings->all())) {
            return false;
        }
        $shipping = $row->group_key === 'shipping';
        $pickup = (int) ($snapshot['pickup']['id'] ?? 0);
        foreach ($snapshot['lines'] as $line) {
            $item = $listings->get($line['listing_id']);
            if (! $item || $item->maker_id !== $line['maker_id'] || $item->revision !== $line['revision']
                || ! app(MarketplaceRates::class)->accepted($item)
                || ! app(SellerLaunch::class)->allowed($item, $shipping ? 'shipping' : 'pickup', checkStock: false)) {
                return false;
            }
            if ($shipping ? ! $item->shipping : ($row->group_key !== 'pickup:'.$pickup
                || ! in_array($pickup, array_map('intval', $item->pickup_location_ids ?? []), true)
                || ! app(MarketplaceMarkets::class)->pickupAvailable($item->maker, $pickup))) {
                return false;
            }
        }

        return true;
    }

    /** A different account in this same browser must never inherit a previously approved card form. */
    public function endSession(Request $request): void
    {
        if (! $this->active() || ! $request->session()->has(['marketplace_identity', 'marketplace_cart_owner'])) {
            return;
        }
        DB::transaction(function () use ($request) {
            $rows = Checkout::where('session_hash', app(MarketplaceCheckout::class)->owner($request))
                ->where('identity_id', $request->session()->get('marketplace_identity'))
                ->where('provider', 'stripe')->where('status', 'card_ready')->lockForUpdate()->get();
            foreach ($rows as $row) {
                $cart = $row->provider_cart;
                if (isset($cart['pilot_approvals'])) {
                    unset($cart['pilot_approvals']);
                    $row->update(['provider_cart' => $cart]);
                }
            }
        });
    }

    /** Stripe may deliver a delayed callback. Judge the charge's creation time, not delivery time. */
    public function admitsCharge(Checkout $row, int $created): bool
    {
        if (! isset($row->snapshot['pilot_factor_version'])) {
            return $this->canOffer($row);
        }
        // Do not overwrite an earlier approval during a retry or cover the gap between two attempts.
        foreach ($row->provider_cart['pilot_approvals'] ?? [] as $approvedAt) {
            if (is_int($approvedAt) && $created >= $approvedAt - 5 && $created <= $approvedAt + 120) {
                return $this->canOffer($row);
            }
        }

        return false;
    }
}
