<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\Statement;
use App\Services\Billing\TenantPaymentsReadinessService;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Everbranch is the merchant platform and inventory/order source of truth. */
class MarketplaceNativeCheckout
{
    public const RESERVE_UNVERIFIED = 'Verify settled funds for the refund reserve before opening checkout.';

    public function blockers(bool $beforeLaunch = false, ?string $quotedPilotScope = null): array
    {
        $settings = app(MarketplaceAccess::class)->settings();
        $store = app(MarketplaceAccess::class)->store();
        $platform = app(MarketplaceStripePlatform::class);
        $pilot = app(MarketplacePilotAccess::class);
        $reasons = [];
        if (! config('marketplace.enabled') || ! config('marketplace.checkout_enabled') || (! $beforeLaunch && ! $settings->checkout_enabled)) {
            $reasons[] = 'Checkout is not enabled for the launch yet.';
        }
        if (! $store) {
            $reasons[] = 'Prepare the dedicated Markets and Makers merchant workspace in Everbranch.';
        }
        $cash = app(MarketplaceCashControl::class);
        if ($cash->required()) {
            if (! $cash->configured()) {
                $reasons[] = 'Verify the dedicated marketplace funds account and card checkout.';
            } elseif ($beforeLaunch && ! $settings->checkout_enabled && $cash->status()['state'] !== 'protected') {
                $reasons[] = self::RESERVE_UNVERIFIED;
            }
        }
        if ($store) {
            // The live card pilot uses the marketplace's own Stripe event destination.
            $dedicatedPilot = $pilot->active() && $platform->live() && $platform->enabled();
            $ready = app(TenantPaymentsReadinessService::class)->readinessFor($store->tenant,
                requireVerifiedDirectWebhooks: ! $dedicatedPilot);
            $reasons = [...$reasons, ...$ready['blockers']];
            if ($ready['account']?->routingMode() !== 'direct') {
                $reasons[] = 'Markets and Makers needs its own direct merchant payment account.';
            }
        }
        $review = MarketplacePilotReview::current();
        if ($quotedPilotScope !== null && $review?->scope !== $quotedPilotScope) {
            $reasons[] = 'The pilot changed after this checkout was prepared.';
        }
        $checks = $review ? ['merchant_setup', 'tax', 'policies'] : ['merchant_setup', 'shipping', 'tax', 'guest_checkout', 'policies'];
        foreach ($checks as $key) {
            if (empty($settings->readiness[$key])) {
                $reasons[] = $key === 'merchant_setup' ? 'Complete merchant setup.' : 'Complete '.str_replace('_', ' ', $key).' setup.';
            }
        }
        if ($review) {
            $reasons = [...$reasons, ...$review->blockers($settings->readiness ?? [])];
        }
        if (! $settings->shipping_policy || ! $settings->return_policy || ! $settings->privacy_policy || ! filter_var($settings->support_email, FILTER_VALIDATE_EMAIL)) {
            $reasons[] = 'Publish shipping, returns, privacy, and support information.';
        }
        if ($pilot->active() && ! $pilot->configured()) {
            $reasons[] = 'Approve pilot buyers, listings and payout recipients, then enable manual card checkout.';
        }
        if ($pilot->active() && ! MarketplaceCardWindow::hasPublishableKey($platform->live())) {
            $reasons[] = 'Set the marketplace publishable key for the selected Stripe mode.';
        }
        if (config('marketplace.stripe_platform.enabled')) {
            if (! $platform->enabled() || ! $platform->webhookSecret()) {
                $reasons[] = 'Verify the dedicated marketplace account and payment callbacks.';
            }
            $cap = app(MarketplacePilotCap::class);
            if ($cap->applies(['stripe_platform' => true, 'livemode' => $platform->live()])
                && (! $cap->limit() || ! config('marketplace.stripe_platform.manual_cards'))) {
                $reasons[] = 'Set a valid marketplace pilot limit and enable manual card checkout.';
            }
        } elseif (! config('marketplace.stripe_webhook_secret')) {
            $reasons[] = 'Configure signed Markets and Makers payment callbacks.';
        }
        if (app(WebsiteStripeService::class)->live() && ! config('marketplace.stripe_live_verified')) {
            $reasons[] = 'Verify live Stripe payment callbacks before launch.';
        }
        if (config('marketplace.stripe_platform.enabled')) {
            if (! $platform->paymentVerified()) {
                $reasons[] = 'Verify a signed test payment on the marketplace platform before opening checkout.';
            }
        } elseif (app(WebsiteStripeService::class)->live() && $store) {
            $merchant = $store->tenant->paymentAccount()->first()?->provider_account_id;
            $legacyTest = $merchant && ($settings->readiness['stripe_test_store_id'] ?? null) === $store->id
                && ($settings->readiness['stripe_test_account_id'] ?? '') === $merchant;
            $verification = app(MarketplaceStripeSandbox::class)->verified($store);
            $binding = $verification?->payload['binding'] ?? [];
            $mapped = ! empty($binding['live_account_id']);
            $marketplaceTest = $binding['own_account'] ?? false;
            if (! $legacyTest && (! $mapped || $marketplaceTest)) {
                $reasons[] = $mapped && $marketplaceTest
                    ? 'Marketplace test passed. Direct checkout is selected and needs a separate test.'
                    : 'Reconcile a signed test payment for this dedicated merchant store first.';
            }
        }

        return array_unique($reasons);
    }

    private function merchant(string $provider): array
    {
        $store = app(MarketplaceAccess::class)->store();
        abort_unless($store, 423, 'The merchant store is not configured.');
        $account = $store->tenant->paymentAccount()->first();
        abort_unless($account?->isReady() && $account->routingMode() === 'direct', 423, 'Complete this store’s own payment account setup.');
        if ($provider === 'stripe' && config('marketplace.stripe_platform.enabled')) {
            $platform = app(MarketplaceStripePlatform::class);
            abort_unless($platform->enabled() && $platform->accountId() === $account->provider_account_id, 423);

            return [
                'stripe_platform' => true, 'store_id' => $store->id, 'tenant_id' => $store->tenant_id,
                'account_id' => $platform->accountId(), 'platform_fingerprint' => $platform->fingerprint(),
                'livemode' => $platform->live(), 'api_version' => WebsiteStripeService::API_VERSION,
            ];
        }

        return ['store_id' => $store->id, 'tenant_id' => $store->tenant_id, 'account_id' => $account->provider_account_id, 'platform_fingerprint' => app(WebsiteStripeService::class)->accountFingerprint(), 'livemode' => app(WebsiteStripeService::class)->live(), 'api_version' => WebsiteStripeService::API_VERSION];
    }

    public function client(array $merchant)
    {
        if (($merchant['stripe_platform'] ?? false) === true) {
            return app(MarketplaceStripePlatform::class)->forOrder($merchant);
        }
        abort_unless(hash_equals((string) ($merchant['platform_fingerprint'] ?? ''), app(WebsiteStripeService::class)->accountFingerprint()) && (bool) $merchant['livemode'] === app(WebsiteStripeService::class)->live() && preg_match('/^acct_[A-Za-z0-9]+$/D', (string) $merchant['account_id']), 423, 'Restore the original authorized payment environment before reconciliation.');
        $key = (string) config('services.stripe.secret');
        abort_unless(str_starts_with($key, 'sk_test_') || str_starts_with($key, 'sk_live_'), 423);

        return Http::asForm()->withBasicAuth($key, '')->withoutRedirecting()->acceptJson()->timeout(20)->connectTimeout(8)->withHeaders(['Stripe-Account' => $merchant['account_id'], 'Stripe-Version' => $merchant['api_version']]);
    }

    private function flatShipping(Listing $listing, array $settings): int
    {
        return $listing->shipping_fee_cents ?? (int) ($settings['shipping_per_maker_cents'] ?? 600);
    }

    /** Show the same per-unit rounding and per-maker shipping as checkout. Carrier quotes replace flat rates. */
    public function bagPrices(array $group, array $settings, bool $rated): array
    {
        $discount = 0;
        $lineSavings = [];
        $makerSavings = [];
        $shipping = [];
        $ships = $group['key'] === 'shipping';
        foreach ($group['lines'] as $entry) {
            $item = $entry['listing'];
            if (! empty($settings['maker_sale_bps'])
                && ($sale = MakerSale::quote($item, app(MarketplaceRates::class)->resolve($item), $settings))) {
                $saved = $sale['maker_sale']['discount_unit_cents'] * $entry['quantity'];
                $makerSavings[$item->id] = $saved;
            } else {
                $saved = MarketplaceRates::percentage($item->price_cents, (int) ($settings['promotion_bps'] ?? 0)) * $entry['quantity'];
            }
            if ($saved && isset($entry['key'])) {
                $lineSavings[$entry['key']] = $saved;
            }
            $discount += $saved;
            if ($ships && ! $rated && empty($settings['free_shipping_promotion'])) {
                $shipping[$item->maker_id] = max($shipping[$item->maker_id] ?? 0, $this->flatShipping($item, $settings));
            }
        }

        return ['discount' => $discount, 'shipping' => $rated && $ships ? null : array_sum($shipping)]
            + ($lineSavings ? ['line_savings' => $lineSavings] : [])
            + ($makerSavings ? ['maker_savings' => $makerSavings] : []);
    }

    public function prepare(Request $request, string $group, string $uuid, string $provider = 'stripe'): Checkout
    {
        if ($this->blockers()) {
            throw ValidationException::withMessages(['checkout' => 'Checkout is being prepared. Please try again when the marketplace opens.']);
        }
        abort_unless(Str::isUuid($uuid), 422);
        $cart = app(MarketplaceCheckout::class);
        $groups = $cart->groups($request);
        abort_unless(isset($groups[$group]) && count($groups[$group]['lines']) <= 90, 422, 'This checkout group is empty or too large.');
        $pilot = app(MarketplacePilotAccess::class);
        abort_if($pilot->active() && $provider !== 'stripe', 423);
        $pilot->guardBag($request, $group, array_column($groups[$group]['lines'], 'listing'));
        $owner = $cart->owner($request);
        try {
            app(MarketplaceCashControl::class)->assertSale($provider);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['checkout' => 'Checkout is temporarily paused. Your bag is saved.']);
        }
        $merchant = $this->merchant($provider);
        $reserve = function () use ($request, $groups, $group, $uuid, $owner, $merchant, $provider, $pilot): Checkout {
            app(MarketplaceAccess::class)->settings();
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $rates = app(MarketplaceRates::class);
            $lines = [];
            $lockedListings = [];
            $shippingByMaker = [];
            $carrier = null;
            $shippingEntries = [];
            $fedex = app(MarketplaceFedEx::class);
            $rated = $group === 'shipping' && $fedex->required();
            abort_if($rated && $provider !== 'stripe', 422, 'Choose card checkout for a FedEx shipment.');
            $settings = app(MarketplaceAccess::class)->settings();
            // The delivery choice or operator review may have changed since the bag was rendered.
            if ($review = MarketplacePilotReview::current()) {
                abort_if($review->blockers($settings->readiness ?? []) || ($review->pickupGroup && $review->pickupGroup !== $group),
                    422, 'Checkout access changed. Review your bag.');
            }
            $promotion = (int) ($settings->readiness['promotion_bps'] ?? 0);
            abort_unless($promotion >= 0 && $promotion <= 10000, 422);
            $existing = Checkout::where('uuid', $uuid)->first();
            $viewer = app(MarketplaceAccess::class)->identity($request);
            abort_if($existing?->identity_id && $existing->identity_id !== $viewer?->id, 404);
            // A lost response can put the same submit on the other side of the event cutoff.
            // Rebuild its original fingerprint. Only a matching, still-open card can resume.
            $reserved = $existing && $existing->session_hash === $owner && $existing->group_key === $group
                && $provider === 'stripe' && str_starts_with($group, 'pickup:') && $existing->expires_at->isFuture()
                && in_array($existing->status, ['card_setup', 'card_ready'], true) && ($existing->snapshot['manual_card'] ?? false)
                    ? array_column($existing->snapshot['lines'], 'pickup_terms', 'cart_key') : [];
            foreach ($groups[$group]['lines'] as $entry) {
                $listing = Listing::query()->with('maker')->lockForUpdate()->findOrFail($entry['listing']->id);
                $lockedListings[] = $listing;
                $rate = $rates->resolve($listing);
                abort_unless($listing->status === 'approved' && $listing->maker->status === 'approved' && $rates->accepted($listing, $rate), 422, 'An item is awaiting approval or the maker’s current rate agreement.');
                abort_unless($group === 'shipping' ? $listing->shipping : in_array((int) substr($group, 7), array_map('intval', $listing->pickup_location_ids ?? []), true), 422, 'This delivery option is no longer available.');
                if ($group !== 'shipping') {
                    abort_unless(app(MarketplaceMarkets::class)->pickupAvailable($listing->maker, (int) substr($group, 7), $listing->id), 422, 'The maker is not available for this market pickup.');
                }
                // The existing reservation can contain the last unit on an idempotent retry.
                // New attempts still reserve each unit under the listing lock below.
                app(SellerLaunch::class)->guard($listing, $group, checkStock: false);
                if ($terms = $reserved[$entry['key']] ?? null) {
                    abort_unless($viewer && $terms['agreed_by'] === $viewer->id && $terms['agreement'] === ($entry['agreement'] ?? null)
                        && (int) $terms['ask_id'] === (int) ($entry['ask_id'] ?? 0), 409, 'This request has different pickup terms.');
                    unset($terms['booth_at_selection']);
                    $policy = ['pickup_terms' => $terms];
                } else {
                    $policy = app(EventPickupOffers::class)->termsFor($listing, $group, $entry['quantity'], $viewer, $entry);
                }
                $amounts = $rates->checkoutAmounts($listing, $rate);
                // Recheck the exact shop, rate and receipt under the existing checkout locks.
                $amounts = (MakerSale::quote($listing, $rate, $settings->readiness ?? []) ?? []) + $amounts;
                $discount = MarketplaceRates::percentage($amounts['price_cents'], $promotion);
                abort_unless($amounts['price_cents'] - $discount >= 50, 422, 'The discounted item must be at least $0.50.');
                $destination = app(ExternalOrderStores::class)->destination($listing, $entry['quantity'], $merchant['livemode']);
                $lines[] = [...$destination, ...$policy, ...array_intersect_key($entry, ['video_tag_id' => true]), 'cart_key' => $entry['key'], 'listing_id' => $listing->id, 'maker_id' => $listing->maker_id, 'title' => $listing->title, 'lead_time' => MakerShippingSetup::prepEstimate($listing), 'quantity' => $entry['quantity'], 'images' => $listing->images, ...$amounts, 'discount_unit_cents' => $discount, 'net_unit_cents' => $amounts['price_cents'] - $discount, 'revision' => $listing->revision, 'location_gid' => app(MarketplaceStock::class)->location($listing, $group)];
                if ($rated) {
                    $shippingEntries[] = ['listing' => $listing, 'quantity' => $entry['quantity']];
                } elseif ($group === 'shipping') {
                    $shippingByMaker[$listing->maker_id] = max($shippingByMaker[$listing->maker_id] ?? 0, $this->flatShipping($listing, $settings->readiness));
                }
            }
            $pilot->guardBag($request, $group, $lockedListings);
            if ($rated) {
                $carrier = $fedex->selected($request, $shippingEntries, $uuid);
                foreach ($carrier['parcels'] as $parcel) {
                    $id = $parcel['maker_id'];
                    $shippingByMaker[$id] = ($shippingByMaker[$id] ?? 0) + $parcel['cents'];
                }
            }
            $lines = $rates->allocateOrderFees($lines);
            $freeShipping = $group === 'shipping' && ! empty($settings->readiness['free_shipping_promotion']);
            $shippingActor = null;
            $shippingSubsidy = 0;
            if ($freeShipping) {
                $credit = (int) ($settings->readiness['free_shipping_credit_per_maker_cents'] ?? 0);
                $shippingActor = $settings->readiness['free_shipping_approved_by'] ?? null;
                abort_unless($credit > 0 && $shippingActor, 422, 'Free shipping requires an explicitly approved marketplace-funded maker credit.');
                if ($rated) {
                    abort_if(max($shippingByMaker) > $credit, 422, 'Shipping exceeds the approved free shipping allowance.');
                } else {
                    $shippingByMaker = array_fill_keys(array_keys($shippingByMaker), $credit);
                }
                $shippingSubsidy = array_sum($shippingByMaker);
            }
            foreach (collect($lines)->groupBy('maker_id') as $makerLines) {
                abort_if($makerLines->pluck('external_store.connection')->unique()->count() > 1, 422, 'Purchase items sent to different stores from this maker separately.');
            }
            $shippingCollected = $freeShipping ? 0 : array_sum($shippingByMaker);
            $fingerprint = hash('sha256', json_encode([$lines, $shippingByMaker, $shippingCollected, $shippingActor, $merchant, $provider, ...($carrier ? [$carrier] : [])]));
            if ($existing) {
                $pilot->guardRetry($existing);
                abort_unless($existing->session_hash === $owner && ($existing->snapshot['fingerprint'] ?? '') === $fingerprint, 409, 'This request has different checkout terms.');

                if (in_array($existing->status, ['expired', 'cancelled'], true)) {
                    $fedex->retireQuote($request, $existing);
                    throw ValidationException::withMessages(['checkout' => 'That checkout closed. Review your bag and check delivery again.']);
                }

                return $existing;
            }
            $pending = Checkout::where('session_hash', $owner)->where('group_key', $group)->whereIn('provider', ['stripe', 'shop_pay', 'paypal'])->whereIn('status', ['creating', 'sending', 'ready', 'unknown', ...MarketplaceCardWindow::OPEN, 'wallet_ready', 'wallet_session', 'wallet_submitting', 'wallet_submitted', 'wallet_unknown', 'paypal_ready', 'paypal_creating', 'paypal_approval', 'paypal_capture_sending', 'paypal_capture_unknown'])->latest('id')->first();
            if ($pending) {
                abort_if($pending->identity_id && $pending->identity_id !== app(MarketplaceAccess::class)->identity($request)?->id, 404);
                $pilot->guardRetry($pending);
                if (in_array($pending->status, ['sending', 'unknown'], true) && ($pending->snapshot['fingerprint'] ?? '') !== $fingerprint) {
                    throw ValidationException::withMessages(['checkout' => 'We are checking your previous payment link. Return to your bag shortly. Contact support if it stays on hold.']);
                }
                abort_unless(($pending->snapshot['fingerprint'] ?? '') === $fingerprint, 409, 'Your earlier checkout is still open. Complete it or wait for its confirmed expiry before starting changed terms.');

                return $pending;
            }
            $discount = collect($lines)->sum(fn ($l) => $l['discount_unit_cents'] * $l['quantity']);
            $margin = collect($lines)->sum(fn ($l) => MarketplaceRates::promotionMargin($l));
            $subsidy = (int) ($settings->readiness['promotion_subsidy_limit_cents'] ?? 0);
            abort_unless($discount + $shippingSubsidy <= $margin + $subsidy, 422, 'The promotion exceeds the operator’s approved marketplace subsidy.');
            $shared = app(MarketplaceStock::class)->sharedCheckout($lines, $group, $provider, $merchant);
            $manual = ($merchant['stripe_platform'] ?? false) && config('marketplace.stripe_platform.manual_cards')
                && ($rated || $group !== 'shipping');
            $squarespace = SquarespaceVariant::whereIn('listing_id', array_column($lines, 'listing_id'))->pluck('id', 'listing_id')->all();
            abort_if(($shared || $squarespace) && ! $manual, 423, 'Choose card checkout to reserve these items.');
            // Receipt metadata belongs only on a new checkout. Keep retries of existing carts unchanged.
            $items = collect($lockedListings)->keyBy('id');
            // Booth directions can change without changing the buyer's agreement or retry fingerprint.
            foreach ($lines as $index => $line) {
                $item = $items->get($line['listing_id']);
                $lines[$index]['receipt_option'] = $item->receiptOption();
                if ($group === 'shipping' && ($estimate = MakerShippingSetup::shippingEstimate($item))) {
                    $lines[$index]['shipping_estimate'] = $estimate;
                }
                if (isset($line['pickup_terms'])) {
                    abort_if($manual && $merchant['livemode'] && ! config('marketplace.stripe_platform.event_cards'), 423, 'Card checkout for this event is not open yet.');
                    $lines[$index]['pickup_terms']['booth_at_selection'] = app(EventBooths::class)->current($line['pickup_terms']['market_id'], $line['maker_id']);
                }
            }
            $checkout = Checkout::create(['uuid' => $uuid, 'session_hash' => $owner, 'identity_id' => app(MarketplaceAccess::class)->identity($request)?->id, 'provider' => $provider, 'connection_id' => null, 'group_key' => $group, 'status' => 'creating', 'expires_at' => now()->addMinutes($manual ? MarketplaceCardWindow::PAY_MINUTES : 45), 'snapshot' => ['fingerprint' => $fingerprint, ...($shared ? ['shopify_stock' => true] : []), ...($carrier ? ['carrier' => $carrier] : []), 'merchant' => $merchant, 'lines' => $lines, 'shipping_by_maker' => $shippingByMaker, 'shipping_cents' => $shippingCollected, 'shipping_subsidy_cents' => $shippingSubsidy, 'shipping_subsidy_actor' => $shippingActor, 'subsidy_limit_cents' => $subsidy, 'nonce' => Str::random(40)]]);
            if ($group !== 'shipping') {
                $pickup = \App\Models\Marketplace\PickupLocation::findOrFail((int) substr($group, 7));
                abort_unless($pickup->hasValidTaxAddress(), 422, 'This pickup location needs an updated tax address. Please contact support.');
                $checkout->forceFill(['snapshot' => [...$checkout->snapshot, 'pickup' => ['id' => $pickup->id, 'name' => $pickup->name, 'address' => $pickup->address, 'instructions' => $pickup->instructions, 'tax_address' => $pickup->tax_address]]])->save();
            }
            if ($manual) {
                $checkout->update(['status' => 'card_setup', 'snapshot' => [...$checkout->snapshot, 'manual_card' => true,
                    ...($squarespace ? ['squarespace_stock' => $squarespace] : []),
                    ...($review ? ['pilot_factor_version' => (int) $request->session()->get('marketplace_factor_version', 0),
                        'pilot_review_scope' => $review->scope] : []),
                    'card_speed' => $request->input('speed'), 'shipping_allowance' => $freeShipping ? $credit : 0]]);
            } elseif ($pilot->active() || app(MarketplacePilotCap::class)->applies($merchant)) {
                // Hosted Checkout calculates tax after redirect. There is no fixed gross amount to reserve.
                throw ValidationException::withMessages(['checkout' => 'This delivery or pickup option isn’t available for card checkout yet.'])->redirectTo('/cart');
            }
            app(EventPickupOffers::class)->bindApprovals($checkout);
            foreach ($lines as $line) {
                app(MarketplaceStock::class)->reserve($checkout, Listing::findOrFail($line['listing_id']), $line['quantity'], $group);
            }

            return $checkout;
        };

        // Translate contention before leaving the reservation so even a nested savepoint rolls back.
        // Never retry here or handle errors from any subsequent payment request.
        return DB::transaction(function () use ($reserve): Checkout {
            try {
                return $reserve();
            } catch (\PDOException $error) {
                if (! (new ConcurrencyErrorDetector)->causedByConcurrencyError($error->getPrevious() ?? $error)) {
                    throw $error;
                }

                throw ValidationException::withMessages(['checkout' => 'Stock is changing. Review your bag and try again.'])->redirectTo('/cart');
            }
        });
    }

    public function begin(Request $request, string $group, string $uuid): Checkout
    {
        $method = $request->input('payment_method', 'card');
        abort_unless(in_array($method, ['card', 'shop_pay', 'paypal'], true), 422);
        if ($method === 'paypal') {
            abort_unless(app(MarketplacePayPal::class)->ready(), 423, 'PayPal is not ready for this merchant.');

            return app(MarketplacePayPal::class)->begin($this->prepare($request, $group, $uuid, 'paypal'), $request);
        }
        if ($method === 'shop_pay') {
            abort_unless(app(MarketplaceWallet::class)->ready(), 423, 'Shop Pay is not ready for this merchant yet.');

            return app(MarketplaceWallet::class)->begin($this->prepare($request, $group, $uuid, 'shop_pay'), $request);
        }
        $checkout = $this->prepare($request, $group, $uuid);
        if ($checkout->snapshot['manual_card'] ?? false) {
            try {
                return app(MarketplaceCardWindow::class)->begin($checkout);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable) {
                throw ValidationException::withMessages(['checkout' => 'We’re checking this card session. Return to your bag before starting another payment.'])->redirectTo('/cart');
            }
        }
        if ($checkout->status === 'unknown' && $checkout->provider_session_ref) {
            throw ValidationException::withMessages(['checkout' => 'Your payment link is under review. Check your orders before trying again.']);
        }
        if ($checkout->status === 'ready') {
            return $checkout;
        }
        abort_unless(in_array($checkout->status, ['creating', 'unknown'], true) && $checkout->expires_at->isFuture(), 409, 'Reconcile the earlier checkout before another attempt.');
        $checkout = DB::transaction(function () use ($checkout, $request): Checkout {
            $locked = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);
            abort_unless(in_array($locked->status, ['creating', 'unknown'], true) && ! $locked->provider_session_ref && $locked->expires_at->isFuture(), 409, 'Checkout is already being prepared.');
            if ($locked->status === 'creating' && app(MarketplacePilotCap::class)->applies($locked->snapshot['merchant'])) {
                $this->cancelUnsent($locked);

                return null;
            }
            if (! $locked->provider_cart) {
                $locked->provider_cart = ['request' => $this->payload($locked, $request)];
            }
            // Commit this phase before external calls. A crash here cannot leave a
            // payable link, and a delayed worker must reacquire the lock before sending.
            if ($locked->status === 'creating') {
                $locked->provider_cart = [...$locked->provider_cart, 'before_session' => true];
            }
            $locked->provider_cart = [...$locked->provider_cart, 'attempt_id' => (string) Str::uuid()];
            $locked->status = 'sending';
            $locked->save();

            return $locked;
        });
        if (! $checkout) {
            throw ValidationException::withMessages(['checkout' => 'Review your bag and start a new card payment.'])->redirectTo('/cart');
        }
        $firstSend = ! empty($checkout->provider_cart['before_session']);
        $requestStarted = false;
        $validationRejected = false;
        $taxSetup = false;
        try {
            $cart = $checkout->provider_cart;
            $delivery = $checkout->snapshot['carrier']['destination'] ?? null;
            if (($checkout->group_key !== 'shipping' || $delivery) && empty($checkout->provider_cart['customer_id'])) {
                $pickup = $checkout->snapshot['pickup'] ?? null;
                $customerPayload = array_filter(['email' => $checkout->provider_cart['request']['customer_email'] ?? null, 'shipping' => $delivery ? app(MarketplaceFedEx::class)->stripeAddress($delivery) : ['name' => $pickup['name'], 'address' => $pickup['tax_address']], 'metadata' => ['marketplace_checkout' => $checkout->uuid]]);
                $customer = $this->client($checkout->snapshot['merchant'])->withHeaders(['Idempotency-Key' => 'marketplace-pickup-customer-'.$checkout->uuid])->post('https://api.stripe.com/v1/customers', $customerPayload);
                abort_unless($customer->successful() && preg_match('/^cus_[A-Za-z0-9]+$/D', (string) $customer->json('id')), 502, 'The tax location could not be confirmed.');
                $payload = $checkout->provider_cart['request'];
                unset($payload['customer_creation'],$payload['customer_email']);
                $payload['customer'] = $customer->json('id');
                $cart = [...$cart, 'request' => $payload, 'customer_id' => $customer->json('id')];
            }

            $client = $this->client($checkout->snapshot['merchant'])->withHeaders(['Idempotency-Key' => 'marketplace-checkout-'.$checkout->uuid]);
            $checkout = DB::transaction(function () use ($checkout, $cart) {
                $locked = Checkout::lockForUpdate()->findOrFail($checkout->id);
                abort_unless($locked->status === 'sending' && ! $locked->provider_session_ref && $locked->expires_at->isFuture()
                    && ($locked->provider_cart['attempt_id'] ?? null) === $cart['attempt_id'], 409);
                unset($cart['before_session']);
                $locked->update(['provider_cart' => $cart]);

                return $locked;
            });
            $requestStarted = true;
            $response = $client->post('https://api.stripe.com/v1/checkout/sessions', $checkout->provider_cart['request']);
            // A malformed or missing response, conflict, 5xx or retry can still mask an open session.
            // Stripe can reject automatic tax before a Session exists, without error.param.
            // Never release an uncertain earlier attempt based on a later rejection.
            $taxSetup = in_array($response->json('error.message_code'), [
                'automatic_tax_no_merchant_location', 'all_line_items_missing_product_tax_code',
            ], true);
            $validationRejected = $response->status() === 400 && $response->json('error.type') === 'invalid_request_error'
                && ($taxSetup || filled($response->json('error.param'))) && ! $response->json('id');
            abort_unless($response->successful(), 502, 'Payment checkout could not be confirmed.');
            $session = $response->json();
            abort_unless(preg_match('/^cs_(test_|live_)?[A-Za-z0-9]+$/D', $session['id'] ?? '') && parse_url($session['url'] ?? '', PHP_URL_SCHEME) === 'https' && parse_url($session['url'], PHP_URL_HOST) === 'checkout.stripe.com', 502);
            $checkout = $this->attachSession($checkout, $session);
        } catch (Throwable $error) {
            $released = DB::transaction(function () use ($checkout, $firstSend, $requestStarted, $validationRejected, $taxSetup) {
                $locked = Checkout::lockForUpdate()->findOrFail($checkout->id);
                if ($locked->status !== 'sending' || $locked->provider_session_ref
                    || ($locked->provider_cart['attempt_id'] ?? null) !== $checkout->provider_cart['attempt_id']) {
                    return false;
                }
                if ($firstSend && ((! $requestStarted && ! empty($locked->provider_cart['before_session'])) || $validationRejected)) {
                    $this->cancelUnsent($locked, $taxSetup ? 'stripe_tax_setup' : 'no_checkout_session');

                    return true;
                }
                $locked->update(['status' => 'unknown', 'failure_code' => 'checkout_not_confirmed']);

                return false;
            });
            if ($released) {
                app(MarketplaceFedEx::class)->retireQuote($request, $checkout);
                if ($taxSetup) {
                    throw ValidationException::withMessages(['checkout' => 'Checkout is temporarily unavailable. Your bag is saved and you haven’t been charged.']);
                }
                throw ValidationException::withMessages(['checkout' => 'No payment link was created. Review your bag and try again.']);
            }
            throw ValidationException::withMessages(['checkout' => 'We are checking your payment link. Return to your bag shortly. Your items are still reserved.']);
        }

        abort_unless($checkout->status === 'ready', 409, 'Check your order before trying again.');

        return $checkout;
    }

    /** Called only while holding the checkout lock, before any possible session or on first-request validation failure. */
    private function cancelUnsent(Checkout $checkout, string $reason = 'no_checkout_session'): void
    {
        app(MarketplaceStock::class)->settle($checkout, false);
        $checkout->update(['status' => 'cancelled', 'failure_code' => $reason]);
    }

    private function attachSession(Checkout $checkout, array $session): Checkout
    {
        return DB::transaction(function () use ($checkout, $session) {
            $locked = Checkout::lockForUpdate()->findOrFail($checkout->id);
            abort_unless(in_array($locked->status, ['sending', 'unknown'], true)
                && (! $locked->provider_session_ref || $locked->provider_session_ref === $session['id']), 409);
            $url = $session['url'] ?? null;
            if ($locked->snapshot['merchant']['stripe_platform'] ?? false) {
                $live = $locked->snapshot['merchant']['livemode'];
                abort_unless(($session['livemode'] ?? null) === $live
                    && str_starts_with($session['id'], $live ? 'cs_live_' : 'cs_test_')
                    && ($session['currency'] ?? null) === 'usd'
                    && ($session['client_reference_id'] ?? null) === $locked->uuid
                    && data_get($session, 'metadata.marketplace_checkout') === $locked->uuid
                    && data_get($session, 'metadata.marketplace_nonce') === $locked->snapshot['nonce']
                    && in_array($session['status'] ?? null, ['open', 'complete', 'expired'], true)
                    && ($session['status'] !== 'open' || (is_string($url) && basename((string) parse_url($url, PHP_URL_PATH)) === $session['id'])),
                    409, 'Verify the original checkout before continuing.');
            }
            $open = ($session['status'] ?? 'open') === 'open' && $locked->expires_at->isFuture()
                && is_string($url) && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_HOST) === 'checkout.stripe.com';
            $locked->update(['status' => $open ? 'ready' : 'unknown', 'failure_code' => null,
                'provider_session_ref' => $session['id'], 'provider_cart' => [...$locked->provider_cart, 'id' => $session['id'], 'url' => $open ? $url : null]]);

            return $locked;
        });
    }

    /** Read-only at Stripe. A missing list result can never prove that payment was impossible. */
    public function recoverMissingSessions(int $limit): void
    {
        $until = now()->subMinutes(2);
        $waiting = Checkout::where('provider', 'stripe')->whereNull('provider_session_ref')
            ->whereIn('status', ['creating', 'sending', 'unknown'])->where('updated_at', '<=', $until)
            ->oldest('updated_at')->orderBy('id')->limit(max(1, min(10, $limit)))->get();
        foreach ($waiting as $attempt) {
            try {
                $checkout = DB::transaction(function () use ($attempt, $until) {
                    $locked = Checkout::lockForUpdate()->findOrFail($attempt->id);
                    if ($locked->updated_at->gt($until) || $locked->provider_session_ref || ! in_array($locked->status, ['creating', 'sending', 'unknown'], true)) {
                        return null;
                    }
                    if ($locked->status === 'creating' || ! empty($locked->provider_cart['before_session'])) {
                        $this->cancelUnsent($locked);

                        return null;
                    }
                    $locked->update(['status' => 'unknown', 'failure_code' => 'stripe_session_review', 'updated_at' => now()]);

                    return $locked;
                });
                if (! $checkout) {
                    continue;
                }
                $cart = $checkout->provider_cart;
                $customer = $cart['customer_id'] ?? '';
                if (! preg_match('/^cus_[A-Za-z0-9]+$/D', $customer) || ($cart['request']['customer'] ?? null) !== $customer) {
                    continue;
                }
                $merchant = $checkout->snapshot['merchant'];
                $response = $this->client($merchant)->get('https://api.stripe.com/v1/checkout/sessions', ['customer' => $customer, 'limit' => 100]);
                if (! $response->successful() || $response->json('has_more') !== false || ! is_array($response->json('data'))) {
                    continue;
                }
                $matches = collect($response->json('data'))->filter(fn ($row) => data_get($row, 'metadata.marketplace_checkout') === $checkout->uuid
                    && data_get($row, 'metadata.marketplace_nonce') === $checkout->snapshot['nonce']
                    && ($row['customer'] ?? null) === $customer && ($row['livemode'] ?? null) === $merchant['livemode']
                    && in_array($row['status'] ?? null, ['open', 'complete', 'expired'], true)
                    && ($row['currency'] ?? null) === 'usd' && ($row['client_reference_id'] ?? null) === $checkout->uuid
                    && preg_match('/^cs_(test_|live_)?[a-zA-Z0-9]+$/D', $row['id'] ?? ''));
                if ($matches->count() === 1) {
                    $this->attachSession($checkout, $matches->first());
                }
            } catch (Throwable) {
                // Leave the hold and its reference available to HQ. Never log the address or payment payload.
                \Illuminate\Support\Facades\Log::warning('Marketplace checkout recovery needs review.', ['checkout_id' => $attempt->id]);
            }
        }
    }

    public function canResume(Checkout $checkout): bool
    {
        if ($checkout->status !== 'ready' || ! $checkout->expires_at?->isFuture() || app(MarketplacePilotAccess::class)->active()) {
            return false;
        }
        $url = $checkout->provider_cart['url'] ?? null;

        return is_string($url) && parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_HOST) === 'checkout.stripe.com'
            && ($checkout->snapshot['merchant'] ?? null) === $this->merchant('stripe');
    }

    public function closeSession(Checkout $checkout): void
    {
        $id = $checkout->provider_cart['id'] ?? '';
        abort_unless($checkout->provider === 'stripe' && $checkout->status === 'ready'
            && $id === $checkout->provider_session_ref && preg_match('/^cs_(test_|live_)?[a-zA-Z0-9]+$/D', $id), 409);

        try {
            $this->client($checkout->snapshot['merchant'])
                ->withHeaders(['Idempotency-Key' => 'marketplace-close-'.$checkout->uuid])
                ->post('https://api.stripe.com/v1/checkout/sessions/'.$id.'/expire');
        } catch (\Illuminate\Http\Client\ConnectionException) {
            // A lost response may mean Stripe already closed the session.
        }

        // A payment may have won the race. Only the original provider read can release or commit stock.
        try {
            $this->reconcile($checkout);
        } catch (\Illuminate\Http\Client\ConnectionException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            throw ValidationException::withMessages(['checkout' => 'We couldn’t confirm the payment status. Check again shortly.'])->redirectTo('/cart');
        }
    }

    private function payload(Checkout $checkout, Request $request): array
    {
        $base = $request->getSchemeAndHttpHost();
        $meta = ['marketplace_checkout' => $checkout->uuid, 'marketplace_store' => (string) $checkout->snapshot['merchant']['store_id'], 'marketplace_nonce' => $checkout->snapshot['nonce']];
        $payload = [
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            // Stripe expects the literal form value "true". PHP encodes a boolean as "1".
            'automatic_tax' => ['enabled' => 'true'],
            'billing_address_collection' => 'auto',
            'customer_creation' => 'always',
            'expires_at' => $checkout->expires_at->timestamp,
            'success_url' => $base.'/checkout/'.$checkout->uuid,
            'cancel_url' => $base.'/cart',
            'client_reference_id' => $checkout->uuid,
            'metadata' => $meta,
            'payment_intent_data' => ['metadata' => $meta],
            'line_items' => array_map(fn ($line) => [
                'quantity' => $line['quantity'],
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => $line['net_unit_cents'],
                    'tax_behavior' => 'exclusive',
                    'product_data' => array_filter([
                        'name' => $line['title'],
                        'metadata' => ['marketplace_listing_id' => (string) $line['listing_id']],
                        'images' => array_values(array_filter($line['images'] ?? [], fn ($image) => str_starts_with($image, 'https://'))),
                    ]),
                ],
            ], $checkout->snapshot['lines']),
        ];
        if ($checkout->group_key === 'shipping') {
            if (isset($checkout->snapshot['carrier'])) {
                $payload['custom_text']['submit']['message'] = 'FedEx delivery to the address confirmed in your bag. Return to your bag to change the address.';
            } else {
                $payload['shipping_address_collection'] = ['allowed_countries' => ['US']];
            }
            $payload['shipping_options'] = [['shipping_rate_data' => ['type' => 'fixed_amount', 'display_name' => 'Shipping from your makers', 'tax_behavior' => 'exclusive', 'fixed_amount' => ['amount' => $checkout->snapshot['shipping_cents'], 'currency' => 'usd']]]];
        } else {
            $payload['custom_text']['submit']['message'] = 'Pickup at your selected market location. Your order page will show instructions and a pickup code.';
        }
        if (config('marketplace.stripe_platform.manual_cards') && ($checkout->snapshot['merchant']['stripe_platform'] ?? false)) {
            $payload['custom_text']['submit']['message'] = trim(($payload['custom_text']['submit']['message'] ?? '').' Payment is collected immediately for this checkout.');
        }
        if ($identity = app(MarketplaceAccess::class)->identity($request)) {
            $payload['customer_email'] = $identity->email;
        }

        return $payload;
    }

    public function reconcile(Checkout $checkout, ?string $disputeId = null, ?int $authorizedAt = null): ?Order
    {
        if ($checkout->snapshot['manual_card'] ?? false) {
            $payment = app(MarketplaceCardWindow::class)->sync($checkout, $authorizedAt);
            if (! $payment) {
                return null;
            }

            return $this->recordPaid($checkout->fresh(), ...[...$payment, $disputeId]);
        }
        abort_unless($checkout->provider === 'stripe' && ! empty($checkout->provider_cart['id']), 422);
        $merchant = $checkout->snapshot['merchant'];
        $response = $this->client($merchant)->get('https://api.stripe.com/v1/checkout/sessions/'.$checkout->provider_cart['id'], ['expand' => ['payment_intent.latest_charge.balance_transaction', 'customer']]);
        abort_unless($response->successful(), 502, 'The original payment provider could not be read.');
        $session = $response->json();
        abort_unless(($session['id'] ?? '') === $checkout->provider_cart['id'] && ($session['metadata']['marketplace_checkout'] ?? '') === $checkout->uuid && ($session['metadata']['marketplace_nonce'] ?? '') === $checkout->snapshot['nonce'] && ($session['livemode'] ?? null) === $merchant['livemode'] && ($session['currency'] ?? '') === 'usd', 422, 'The original merchant payment does not match.');
        if (($session['status'] ?? '') === 'expired' && ($session['payment_status'] ?? '') === 'unpaid') {
            DB::transaction(function () use ($checkout): void {
                $locked = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);
                if ($locked->status !== 'paid') {
                    app(MarketplaceStock::class)->settle($locked, false);
                    $locked->forceFill(['status' => 'expired'])->save();
                }
            });

            return null;
        }
        $pi = $session['payment_intent'] ?? [];
        if (($session['payment_status'] ?? '') !== 'paid' || ! is_array($pi) || ($pi['status'] ?? '') !== 'succeeded') {
            return null;
        }
        abort_unless(is_string($pi['id'] ?? null) && $pi['id'] !== '', 422, 'The payment reference is missing.');
        abort_unless(data_get($session, 'automatic_tax.status') === 'complete', 422, 'Payment tax calculation needs reconciliation.');
        if ($checkout->group_key !== 'shipping') {
            foreach ($checkout->snapshot['pickup']['tax_address'] as $key => $value) {
                abort_unless(data_get($session, 'customer.shipping.address.'.$key) === $value, 422, 'The paid pickup tax location changed.');
            }
        }
        $items = $this->client($merchant)->get('https://api.stripe.com/v1/checkout/sessions/'.$session['id'].'/line_items', ['limit' => 100, 'expand' => ['data.price.product']]);
        abort_unless($items->successful() && ! $items->json('has_more'), 422);
        $net = collect($checkout->snapshot['lines'])->sum(fn ($l) => $l['net_unit_cents'] * $l['quantity']);
        $tax = (int) ($session['total_details']['amount_tax'] ?? -1);
        $shipping = (int) ($session['total_details']['amount_shipping'] ?? -1);
        $shippingTax = data_get($session, 'shipping_cost.amount_tax', 0);
        abort_unless($tax >= 0 && $shipping === $checkout->snapshot['shipping_cents'] && $session['amount_subtotal'] === $net && $session['amount_total'] === $net + $shipping + $tax && ($pi['amount_received'] ?? -1) === $session['amount_total'] && ($pi['currency'] ?? '') === 'usd', 422, 'Reconcile the original payment, tax, and shipping totals.');
        $mapped = [];
        $expected = collect($checkout->snapshot['lines'])->keyBy('listing_id');
        foreach ($items->json('data') as $item) {
            $key = (int) data_get($item, 'price.product.metadata.marketplace_listing_id');
            $line = $expected->get($key);
            abort_unless($line && ! isset($mapped[$key]) && $item['quantity'] === $line['quantity'] && data_get($item, 'price.unit_amount') === $line['net_unit_cents'], 422, 'The paid products do not match the frozen cart.');
            $subtotal = $line['net_unit_cents'] * $line['quantity'];
            $itemTotal = $item['amount_total'] ?? null;
            abort_unless(is_int($itemTotal) && $itemTotal >= $subtotal && ($item['amount_subtotal'] ?? $subtotal) === $subtotal
                && ($item['amount_discount'] ?? 0) === 0 && ($item['amount_tax'] ?? ($itemTotal - $subtotal)) === $itemTotal - $subtotal, 422, 'Reconcile the original paid line amounts before settling this order.');
            $mapped[$key] = $item;
        }
        abort_unless(count($mapped) === $expected->count() && is_int($shippingTax) && $shippingTax >= 0
            && ($shipping > 0 || $shippingTax === 0) && array_sum(array_column($mapped, 'amount_total')) + $shipping + $shippingTax === $session['amount_total'],
            422, 'The refundable line and shipping amounts must match the confirmed payment.');
        $email = app(EventPickupOffers::class)->buyerEmail($checkout, strtolower(trim($session['customer_details']['email'] ?? '')));
        $address = data_get($session, 'collected_information.shipping_details', data_get($session, 'shipping_details'));
        if ($destination = $checkout->snapshot['carrier']['destination'] ?? null) {
            $expectedShipping = app(MarketplaceFedEx::class)->stripeAddress($destination);
            $saved = data_get($session, 'customer.shipping');
            abort_unless(data_get($session, 'customer.id') === $checkout->provider_cart['customer_id'], 422);
            foreach (array_filter([$saved, $address]) as $actual) {
                foreach (['line1', 'line2', 'city', 'state', 'country', 'postal_code'] as $field) {
                    abort_unless((string) data_get($actual, 'address.'.$field) === (string) ($expectedShipping['address'][$field] ?? ''), 422, 'The paid address and the shipping quote do not match.');
                }
            }
            abort_unless($saved, 422, 'Confirm the original delivery address before fulfillment.');
            $address = $expectedShipping;
        }
        if ($checkout->group_key === 'shipping') {
            abort_unless(data_get($address, 'address.country') === 'US', 422);
        }
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL), 422);

        return $this->recordPaid($checkout, $pi, $session['id'], $mapped, $email, $address, $session['customer_details']['name'] ?? '', $tax, $shippingTax, $disputeId);
    }

    private function recordPaid(Checkout $checkout, array $pi, string $reference, array $mapped, string $email, ?array $address, string $buyerName, int $tax, int $shippingTax, ?string $disputeId): Order
    {
        $merchant = $checkout->snapshot['merchant'];
        $gross = collect($checkout->snapshot['lines'])->sum(fn ($l) => $l['price_cents'] * $l['quantity']);
        $net = collect($checkout->snapshot['lines'])->sum(fn ($l) => $l['net_unit_cents'] * $l['quantity']);
        $shipping = $checkout->snapshot['shipping_cents'];
        abort_unless($pi['amount_received'] === $net + $shipping + $tax, 409);
        $order = DB::transaction(function () use ($checkout, $reference, $shippingTax, $pi, $gross, $net, $tax, $shipping, $mapped, $email, $address, $merchant, $buyerName, $disputeId): Order {
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $checkout = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);
            abort_if(in_array($checkout->status, ['expired', 'cancelled'], true), 409, 'A late payment needs operator stock review.');
            abort_if(($checkout->provider_session_ref && $checkout->provider_session_ref !== $reference)
                || ($checkout->provider_payment_ref && $checkout->provider_payment_ref !== $pi['id']),
                409, 'Reconcile the original checkout and charge before updating this order.');
            if ($checkout->status === 'paid') {
                $original = $checkout->provider_cart;
                abort_unless(($original['payment_intent_id'] ?? null) === $pi['id']
                    && ($original['shipping_tax_cents'] ?? null) === $shippingTax
                    && collect($mapped)->every(fn ($item, $key) => ($original['settled_lines'][$key]['id'] ?? null) === $item['id']
                        && ($original['settled_lines'][$key]['amount_total'] ?? null) === $item['amount_total']),
                    409, 'The original item or shipping tax allocation changed. Reconcile the payment before continuing.');
            }
            $order = Order::firstOrCreate(['checkout_id' => $checkout->id], ['provider' => 'stripe', 'connection_id' => null, 'provider_order_gid' => $reference, 'number' => 'MM-'.str_pad((string) $checkout->id, 5, '0', STR_PAD_LEFT), 'identity_id' => $checkout->identity_id, 'customer' => ['email' => $email, 'shipping_address' => ['name' => $address['name'] ?? $buyerName, 'address1' => data_get($address, 'address.line1'), 'address2' => data_get($address, 'address.line2'), 'city' => data_get($address, 'address.city'), 'provinceCode' => data_get($address, 'address.state'), 'zip' => data_get($address, 'address.postal_code'), 'countryCodeV2' => data_get($address, 'address.country')]], 'email_hash' => hash('sha256', $email), 'group_key' => $checkout->group_key, 'merchandise_cents' => $gross, 'discount_cents' => $gross - $net, 'shipping_cents' => $shipping, 'tax_cents' => $tax, 'total_cents' => $pi['amount_received'], 'test_mode' => ! $merchant['livemode'], 'status' => 'paid']);
            foreach ($checkout->snapshot['lines'] as $snapshot) {
                $line = OrderLine::firstOrCreate(['order_id' => $order->id, 'provider_line_gid' => $mapped[$snapshot['listing_id']]['id']], ['video_tag_id' => $snapshot['video_tag_id'] ?? null, 'maker_id' => $snapshot['maker_id'], 'listing_id' => $snapshot['listing_id'], 'title' => $snapshot['title'], 'quantity' => $snapshot['quantity'], 'unit_price_cents' => $snapshot['price_cents'], 'maker_unit_cents' => $snapshot['maker_cents'], 'maker_total_cents' => $snapshot['maker_total_cents'] ?? null, 'rate_id' => $snapshot['rate_id'], 'discount_cents' => $snapshot['discount_unit_cents'] * $snapshot['quantity']]);
                app(EventPickupSettlement::class)->register($line, $snapshot);
                LedgerEntry::firstOrCreate(['source_key' => 'sale:'.$line->id], ['maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'kind' => 'merchandise', 'amount_cents' => $line->makerTotalCents()]);
            }
            $checkout->forceFill(['status' => 'paid', 'failure_code' => null, 'paid_at' => $checkout->paid_at ?? now(), 'provider_order_gid' => $reference, 'provider_payment_ref' => $pi['id'], 'provider_cart' => [...$checkout->provider_cart, 'payment_intent_id' => $pi['id'], 'settled_lines' => $mapped, 'shipping_tax_cents' => (int) $shippingTax]])->save();
            app(MarketplaceStock::class)->settle($checkout, true);
            if (! $order->shipping_allocated_at) {
                $credits = [];
                if ($parcels = $checkout->snapshot['carrier']['parcels'] ?? []) {
                    $purchased = $order->lines()->get()->keyBy('listing_id');
                    foreach ($parcels as $parcel) {
                        $remaining = $parcel['cents'];
                        $units = array_sum($parcel['items']);
                        foreach ($parcel['items'] as $listingId => $quantity) {
                            $line = $purchased->get($listingId);
                            abort_unless($line && (int) $line->maker_id === (int) $parcel['maker_id'], 422);
                            $share = intdiv($remaining * $quantity, $units);
                            $credits[$line->id] = ($credits[$line->id] ?? 0) + $share;
                            $remaining -= $share;
                            $units -= $quantity;
                        }
                    }
                } else {
                    foreach ($checkout->snapshot['shipping_by_maker'] as $maker => $amount) {
                        $line = $order->lines()->where('maker_id', $maker)->firstOrFail();
                        $credits[$line->id] = $amount;
                    }
                }
                app(MarketplaceOrders::class)->allocateShipping($order, $credits, $checkout->snapshot['shipping_subsidy_cents'] ?? 0, $checkout->snapshot['shipping_subsidy_actor'] ?? null);
            }
            $cost = data_get($pi, 'latest_charge.balance_transaction.fee');
            if (is_int($cost)) {
                $order->forceFill(['processing_cost_cents' => $cost])->save();
            }
            if ($order->wasRecentlyCreated && data_get($pi, 'latest_charge.disputed') !== true && $disputeId === null) {
                app(OrderUpdateEmails::class)->paid($order);
            }

            return $order;
        });
        $disputed = data_get($pi, 'latest_charge.disputed') === true;
        if ($disputed || $disputeId !== null || isset($order->fulfillment_details['stripe_disputes'])) {
            app(MarketplaceCardDisputes::class)->refresh($order, $disputeId, $disputed);
        }
        app(MarketplaceMarkets::class)->reviewPaidPickup($order->fresh());
        $this->reconcileRefunds($order);

        return $order->fresh();
    }

    public function fulfill(OrderLine $line, string $action, array $data, string $uuid): void
    {
        abort_unless(Str::isUuid($uuid), 422);
        if ($line->order->provider === 'paypal') {
            app(MarketplacePayPal::class)->reconcile($line->order->checkout);
        } else {
            $this->reconcile($line->order->checkout);
        }
        DB::transaction(function () use ($line, $action, $data, $uuid): void {
            $line = OrderLine::query()->lockForUpdate()->findOrFail($line->id);
            $order = $line->order;
            abort_unless(! $order->review_required && $line->quantity > $line->refunded_quantity, 422);
            $pickup = $order->group_key !== 'shipping' && $line->eventPickup?->status !== 'shipping_paid';
            abort_unless(in_array($action, $pickup ? ['ready', 'collected'] : ['shipped'], true), 422);
            if ($line->fulfilled_at) {
                return;
            }
            if ($action === 'collected') {
                app(MarketplaceFulfillment::class)->beginVerifiedCollection($line, $data, $uuid);
            }
            if ($action === 'shipped') {
                app(MarketplaceLabels::class)->assertShippable($line, $data);
                abort_unless(! empty($data['tracking_number']), 422, 'Provide shipment tracking.');
            }
            $line->forceFill(['fulfillment_status' => $action === 'ready' ? 'ready' : 'fulfilled', 'fulfilled_at' => $action === 'ready' ? null : now(), 'tracking_number' => $data['tracking_number'] ?? null, 'tracking_url' => $data['tracking_url'] ?? null])->save();
            Audit::create(['action' => 'native.fulfillment.'.$action, 'subject_id' => $line->id, 'details' => ['request' => $uuid]]);
            if ($pickup) {
                app(MarketplaceNotifications::class)->pickupMilestone($line, $action);
            }
            app(MarketplaceOrders::class)->releaseEarnings($order);
            app(OrderUpdateEmails::class)->fulfillment($line, $action);
        });
    }

    public function refundPreview(OrderLine $line, int $quantity, int $shipping): array
    {
        abort_unless($quantity > 0 || ($quantity === 0 && $shipping > 0 && $line->order->canRefundShippingOnly()), 422, 'Choose an item or refundable shipping.');
        $checkout = $line->order->checkout;
        $paid = $line->order->provider === 'paypal'
            ? app(MarketplacePayPal::class)->reconcile($checkout)
            : $this->reconcile($checkout);
        abort_unless($paid?->id === $line->order_id, 409, 'Verify the original payment before refunding it.');

        return $this->refundAmounts($line, $quantity, $shipping);
    }

    public function refundAmounts(OrderLine $line, int $quantity, int $shipping, ?int $shippingBalance = null): array
    {
        $line = $line->fresh();
        $order = $line->order;
        $checkout = $order->checkout;
        abort_unless($quantity >= 0 && $quantity <= $line->quantity - $line->refunded_quantity && $shipping >= 0 && $shipping <= $order->shipping_cents, 422);
        $remaining = $order->remainingShippingCents();
        abort_if($shippingBalance !== null && $shippingBalance !== $remaining, 409, 'The shipping balance changed. Review a new preview.');
        $alreadyShipping = $order->shipping_cents - $remaining;
        abort_unless($alreadyShipping >= 0 && $shipping <= $remaining, 422, 'Shipping was already refunded.');
        if ($quantity === 0) {
            abort_unless($shipping > 0 && $order->canRefundShippingOnly(), 422, 'Choose a refundable shipping amount.');
            abort_if(app(MarketplaceOrders::class)->providerWorkPending($order), 409, 'Reconcile the previous refund first.');
            $this->verifyShippingPayment($order);
        }
        $settled = $checkout->provider_cart['settled_lines'][$line->listing_id];
        $itemAmount = intdiv($settled['amount_total'] * ($line->refunded_quantity + $quantity), $line->quantity) - intdiv($settled['amount_total'] * $line->refunded_quantity, $line->quantity);
        $shippingTax = $order->shippingRefundTaxCents($shipping);

        return ['line_id' => $line->id, 'quantity' => $quantity, 'shipping_cents' => $shipping,
            'remaining_shipping_cents' => $remaining, 'shipping_tax_cents' => $shippingTax,
            'amount_cents' => $itemAmount + $shipping + $shippingTax, 'suggested' => [], 'lines' => []];
    }

    private function verifyShippingPayment(Order $order): void
    {
        $checkout = $order->checkout;
        $tax = $checkout->provider_cart['shipping_tax_cents'] ?? null;
        $settled = $checkout->provider_cart['settled_lines'] ?? [];
        abort_unless($checkout->provider === $order->provider && $checkout->status === 'paid' && $checkout->group_key === 'shipping'
            && ($checkout->snapshot['shipping_cents'] ?? null) === $order->shipping_cents
            && is_int($tax) && $tax >= 0 && $tax <= $order->tax_cents
            && count($settled) === $order->lines()->count()
            && array_sum(array_column($settled, 'amount_total')) + $order->shipping_cents + $tax === $order->total_cents,
            409, 'Reconcile the original shipping and tax before issuing a shipping refund.');
    }

    public function refund(OrderLine $line, int $quantity, int $shipping, int $expected, string $uuid, ?int $actor, ?int $shippingBalance = null): void
    {
        abort_unless(Str::isUuid($uuid), 422);
        $checkout = $line->order->checkout;
        if ($old = Operation::where('uuid', $uuid)->first()) {
            abort_unless($old->kind === 'native_refund' && $old->subject_id === $line->id && ($old->payload['expected_cents'] ?? null) === $expected && ($old->payload['quantity'] ?? null) === $quantity && ($old->payload['shipping_cents'] ?? null) === $shipping, 409);
            // A lost response can be recovered by reading the original intent, never by resending the refund.
            $this->reconcileRefunds($line->order);
            $old->refresh();
            abort_unless($old->status === 'completed' && ($old->result['status'] ?? '') === 'succeeded'
                && ! app(MarketplaceOrders::class)->providerWorkPending($line->order->fresh()),
                409, 'This refund needs reconciliation before another request.');

            return;
        }
        $preview = $this->refundPreview($line, $quantity, $shipping);
        abort_unless($expected > 0 && $expected === $preview['amount_cents'], 409, 'Review the updated refund amount.');
        $operation = DB::transaction(function () use ($line, $checkout, $quantity, $shipping, $expected, $uuid, $actor, $shippingBalance): Operation {
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $line = OrderLine::query()->lockForUpdate()->findOrFail($line->id);
            abort_if(Operation::where('uuid', $uuid)->exists() || app(MarketplaceOrders::class)->providerWorkPending($line->order), 409, 'Reconcile the earlier refund first.');
            $allocation = $this->refundAmounts($line, $quantity, $shipping, $shippingBalance);
            abort_unless($allocation['amount_cents'] === $expected, 409, 'Review the changed refund allocation before confirming.');

            return Operation::create(['uuid' => $uuid, 'connection_id' => null, 'kind' => 'native_refund', 'subject_id' => $line->id, 'status' => 'sending', 'actor_user_id' => $actor, 'payload' => ['merchant' => $checkout->snapshot['merchant'], 'quantity' => $quantity, 'shipping_cents' => $shipping, 'shipping_tax_cents' => $allocation['shipping_tax_cents'], 'expected_cents' => $expected, 'payment_intent' => $checkout->provider_cart['payment_intent_id']]]);
        });
        try {
            $response = $this->client($operation->payload['merchant'])->withHeaders(['Idempotency-Key' => 'marketplace-refund-'.$uuid])->post('https://api.stripe.com/v1/refunds', ['payment_intent' => $operation->payload['payment_intent'], 'amount' => $expected, 'metadata' => ['marketplace_refund' => $uuid, 'marketplace_checkout' => $checkout->uuid]]);
            abort_unless($response->successful(), 502, 'The provider did not confirm the refund.');
            $operation->forceFill(['status' => 'completed', 'result' => $response->json()])->save();
        } catch (Throwable) {
            $operation->forceFill(['status' => 'unknown'])->save();
            throw ValidationException::withMessages(['refund' => 'The refund outcome needs reconciliation. Do not issue a replacement refund.']);
        }
        $this->reconcileRefunds($line->order);
    }

    public function reconcileRefunds(Order $order, bool $beforeTransfer = false): void
    {
        $checkout = $order->checkout;
        $response = $this->client($checkout->snapshot['merchant'])->get('https://api.stripe.com/v1/refunds', ['payment_intent' => $checkout->provider_cart['payment_intent_id'], 'limit' => 100]);
        abort_unless($response->successful() && $response->json('has_more') === false && is_array($response->json('data')), 422, 'Refund history needs review.');
        DB::transaction(function () use ($order, $response, $checkout, $beforeTransfer): void {
            DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            foreach ($response->json('data') as $refund) {
                if ($beforeTransfer) {
                    abort_unless(in_array($refund['status'] ?? null, ['succeeded', 'failed', 'canceled'], true)
                        && ($refund['payment_intent'] ?? null) === $checkout->provider_cart['payment_intent_id'],
                        409, 'Resolve this payment’s outstanding refunds before paying the maker.');
                }
                $operation = Operation::where('uuid', data_get($refund, 'metadata.marketplace_refund', ''))->where('kind', 'native_refund')->first();
                if (! $operation || $operation->payload['payment_intent'] !== $checkout->provider_cart['payment_intent_id']) {
                    if (($refund['status'] ?? '') === 'succeeded') {
                        $order->forceFill(['review_required' => true, 'review_reason' => 'An external merchant refund needs line and supplier allocation.', 'fulfillment_details' => [...($order->fulfillment_details ?? []), 'unallocated_refunds' => [...($order->fulfillment_details['unallocated_refunds'] ?? []), $refund['id'] => ['amount_cents' => $refund['amount']]]]])->save();
                    }

                    continue;
                }
                abort_unless($refund['amount'] === $operation->payload['expected_cents'] && $refund['currency'] === 'usd' && $refund['payment_intent'] === $operation->payload['payment_intent']
                    && ($refund['metadata']['marketplace_checkout'] ?? null) === $checkout->uuid && is_string($refund['id'] ?? null) && $refund['id'] !== '', 422);
                abort_if(isset($operation->result['id']) && $operation->result['id'] !== $refund['id'], 409, 'Multiple refunds share one operation and require merchant review.');
                $operation->forceFill(['status' => 'completed', 'result' => $refund])->save();
                if ($refund['status'] !== 'succeeded') {
                    continue;
                }
                $line = $order->lines()->findOrFail($operation->subject_id);
                if ($operation->payload['quantity'] === 0) {
                    app(MarketplaceOrders::class)->recordShippingOnlyRefund($order, $operation);

                    continue;
                }
                $key = 'native-refund:'.$refund['id'].':'.$line->id;
                if (LedgerEntry::where('source_key', $key)->exists()) {
                    continue;
                }
                $quantity = $operation->payload['quantity'];
                abort_unless($line->refunded_quantity + $quantity <= $line->quantity, 422);
                $eligible = LedgerEntry::where('source_key', 'sale:'.$line->id)->whereNotNull('eligible_at')->exists();
                $debit = LedgerEntry::create(['source_key' => $key, 'maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'kind' => 'refund', 'amount_cents' => -$line->makerRefundCents($quantity), 'eligible_at' => ! $order->test_mode && $eligible ? now() : null]);
                app(MarketplaceRefundRecovery::class)->record($line, $debit, $refund['id'], $operation);
                $line->increment('refunded_quantity', $quantity);
                if ($operation->payload['shipping_cents'] > 0) {
                    $order->forceFill(['shipping_refunds' => [...($order->shipping_refunds ?? []), $refund['id'] => ['amount_cents' => $operation->payload['shipping_cents'], 'status' => 'review']]])->save();
                }
                $statements = LedgerEntry::whereIn('order_line_id', $order->lines()->pluck('id'))->whereNotNull('statement_id')->pluck('statement_id');
                Statement::whereIn('id', $statements)->where('status', 'approved')->update(['status' => 'review', 'approved_by' => null, 'approved_at' => null]);
                app(OrderUpdateEmails::class)->refund($order, $operation);
            }
            app(MarketplaceOrders::class)->releaseEarnings($order->fresh());
        });
        if ($checkout->snapshot['manual_card'] ?? false) {
            foreach ($response->json('data') as $refund) {
                if (($refund['status'] ?? '') !== 'succeeded') {
                    continue;
                }
                $operation = Operation::where('kind', 'native_refund')->where('uuid', data_get($refund, 'metadata.marketplace_refund', ''))->first();
                if ($operation && ($operation->result['id'] ?? null) === $refund['id']
                    && $operation->payload['payment_intent'] === $checkout->provider_payment_ref) {
                    app(MarketplaceCardPricing::class)->reverse($order, $operation);
                }
            }
            if ($response->json('data')) {
                DB::transaction(function () use ($order) {
                    DB::table('marketplace_settings')->where('id', 1)->lockForUpdate()->first();
                    app(MarketplaceOrders::class)->releaseEarnings(Order::lockForUpdate()->findOrFail($order->id));
                });
            }
        }
    }
}
