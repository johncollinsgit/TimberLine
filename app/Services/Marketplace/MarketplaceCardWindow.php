<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarketplaceCardWindow
{
    public const PAY_MINUTES = 15;

    public const CANCEL_MINUTES = 30;

    public const OPEN = ['card_setup', 'card_ready', 'card_held', 'card_pricing', 'card_cancel', 'card_capture'];

    private const INTENTS = 'https://api.stripe.com/v1/payment_intents';

    public function __construct(private MarketplaceStripePlatform $platform, private MarketplaceCardPricing $prices, private MarketplaceStock $stock) {}

    public static function hasPublishableKey(bool $live): bool
    {
        $key = (string) config('marketplace.stripe_platform.publishable_key');

        return (bool) preg_match($live ? '/^pk_live_\S+$/D' : '/^pk_test_\S+$/D', $key);
    }

    public static function paymentChoice(Checkout $checkout, mixed $choice): ?string
    {
        return $choice === 'one-time' && isset($checkout->provider_cart['stripe_customer']) ? 'one-time' : null;
    }

    private function locked(Checkout $checkout): Checkout
    {
        $row = Checkout::lockForUpdate()->findOrFail($checkout->id);
        abort_unless($row->provider === 'stripe' && ($row->snapshot['manual_card'] ?? false) && ($row->snapshot['merchant']['stripe_platform'] ?? false), 409);

        return $row;
    }

    public static function checking(Checkout $row): bool
    {
        return $row->status === 'card_ready' && (isset($row->provider_cart['confirmation_check'])
            || $row->failure_code === 'card_reconciliation_required');
    }

    /** Persist uncertainty before the provider read, including a timeout or interrupted request. */
    public function startConfirmationCheck(Checkout $checkout): void
    {
        DB::transaction(function () use ($checkout) {
            $row = $this->locked($checkout);
            if ($row->status === 'card_ready') {
                $row->update(['provider_cart' => [...$row->provider_cart, 'confirmation_check' => (string) Str::uuid()]]);
            }
        });
    }

    public function begin(Checkout $checkout): Checkout
    {
        if ($checkout->status !== 'card_setup') {
            return $checkout;
        }
        $snapshot = $checkout->snapshot;
        if ($snapshot['shopify_stock'] ?? false) {
            // External inventory must be confirmed outside the checkout transaction, before Stripe.
            $this->stock->confirmReservations($checkout);
        }
        $merchant = $snapshot['merchant'];
        try {
            abort_unless(self::hasPublishableKey($merchant['livemode']), 423);
            $quote = $checkout->provider_cart['quote'] ?? $this->prices->quote($snapshot, $checkout->uuid);
            if (($merchant['stripe_platform'] ?? false) && $merchant['livemode'] && ! isset($checkout->provider_cart['quote'])) {
                app(MarketplaceTransferFunds::class)->assertPilotFunded($merchant);
            }
        } catch (Throwable $error) {
            DB::transaction(function () use ($checkout) {
                $locked = $this->locked($checkout);
                if ($locked->status === 'card_setup' && ! isset($locked->provider_cart['quote'])) {
                    $this->release($locked);
                }
            });
            $message = $error instanceof ValidationException && isset($snapshot['pickup'], $error->errors()['pickup_tax'])
                ? MarketplaceCardPricing::PICKUP_TAX_ERROR.' Your card hasn’t been charged.'
                : 'We couldn’t verify the total. Your card hasn’t been charged. Review your bag and try again.';
            throw ValidationException::withMessages(['checkout' => $message])->redirectTo('/cart');
        }
        $customer = ! isset($checkout->provider_cart['quote']) && config('marketplace.stripe_platform.saved_cards')
            ? app(MarketplaceSavedCards::class)->prepare($checkout) : null;
        $checkout = DB::transaction(function () use ($checkout, $quote, $customer) {
            $cap = app(MarketplacePilotCap::class);
            $limited = $cap->applies($checkout->snapshot['merchant']);
            if ($limited) {
                // Match order recording's lock order. Never hold this lock across provider calls.
                Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            }
            $locked = $this->locked($checkout);
            abort_unless($locked->status === 'card_setup' && $locked->expires_at->isFuture(), 409);
            if (! isset($locked->provider_cart['quote'])) {
                if (! app(MarketplacePilotAccess::class)->canOffer($locked) || ($limited && ! $cap->admits($locked, $quote['total']))) {
                    // Commit the stock release before returning the buyer to the bag.
                    $this->release($locked);

                    return null;
                }
                $locked->update(['provider_cart' => ['quote' => $quote, 'authorized_cents' => $quote['total'],
                    ...($customer ? ['stripe_customer' => $customer] : []),
                    'revision' => 0, 'url' => '/checkout/'.$locked->uuid]]);
            }

            return $locked;
        });

        if (! $checkout) {
            throw ValidationException::withMessages(['checkout' => 'We can’t take this order right now. Your card hasn’t been charged. Please try again later.'])->redirectTo('/cart');
        }

        return $this->create($checkout);
    }

    /** Replay only the same immutable request, within Stripe's idempotency retention. */
    private function create(Checkout $checkout): Checkout
    {
        abort_unless($checkout->created_at->gt(now()->subHours(22)), 409);
        $merchant = $checkout->snapshot['merchant'];
        $payload = ['amount' => $checkout->provider_cart['authorized_cents'], 'currency' => 'usd',
            'payment_method_types' => ['card'], 'capture_method' => 'manual',
            'metadata' => ['marketplace_checkout' => $checkout->uuid, 'marketplace_nonce' => $checkout->snapshot['nonce'],
                'marketplace_store' => (string) $merchant['store_id']]];
        if (isset($checkout->provider_cart['stripe_customer'])) {
            $payload['customer'] = $checkout->provider_cart['stripe_customer'];
        }
        if ($address = $this->prices->delivery($checkout->snapshot)) {
            $payload['shipping'] = $address;
        }
        $response = $this->platform->forOrder($merchant)->withHeaders(['Idempotency-Key' => 'mm-card-'.$checkout->uuid])->post(self::INTENTS, $payload);
        if ($response->status() === 400 && $response->json('error.type') === 'invalid_request_error'
            && filled($response->json('error.param')) && ! $response->json('error.payment_intent') && ! $response->json('id')) {
            DB::transaction(function () use ($checkout) {
                $locked = $this->locked($checkout);
                if ($locked->status === 'card_setup' && ! $locked->provider_payment_ref) {
                    $this->release($locked);
                }
            });
            throw ValidationException::withMessages(['checkout' => 'We couldn’t start a payment. Please check your bag.'])->redirectTo('/cart');
        }
        abort_unless($response->successful(), 502);
        $intent = $response->json();
        $this->verify($checkout, $intent);
        abort_unless(str_starts_with($intent['client_secret'] ?? '', $intent['id'].'_secret_'), 409);

        return DB::transaction(function () use ($checkout, $intent) {
            $locked = $this->locked($checkout);
            if ($locked->status === 'card_setup') {
                $locked->update(['status' => 'card_ready', 'provider_session_ref' => $intent['id'], 'provider_payment_ref' => $intent['id'],
                    'provider_cart' => [...$locked->provider_cart, 'id' => $intent['id'], 'client_secret' => $intent['client_secret']]]);
            }
            abort_unless($locked->provider_payment_ref === $intent['id'], 409);

            return $locked;
        });
    }

    private function verify(Checkout $row, array $intent): void
    {
        $merchant = $row->snapshot['merchant'];
        abort_unless(preg_match('/^pi_[a-zA-Z0-9]+$/D', $intent['id'] ?? '')
            && (! $row->provider_payment_ref || $intent['id'] === $row->provider_payment_ref)
            && (! isset($row->provider_cart['stripe_customer']) || ($intent['customer'] ?? null) === $row->provider_cart['stripe_customer'])
            && ($intent['metadata']['marketplace_checkout'] ?? '') === $row->uuid
            && ($intent['metadata']['marketplace_nonce'] ?? '') === $row->snapshot['nonce']
            && ($intent['metadata']['marketplace_store'] ?? '') === (string) $merchant['store_id']
            && ($intent['livemode'] ?? null) === $merchant['livemode'] && ($intent['currency'] ?? '') === 'usd'
            && empty($intent['transfer_data']) && empty($intent['on_behalf_of']) && empty($intent['application_fee_amount'])
            && ($intent['capture_method'] ?? '') === 'manual' && ($intent['amount'] ?? null) === $row->provider_cart['authorized_cents'], 409);
    }

    private function release(Checkout $row): void
    {
        $cart = $row->provider_cart ?? [];
        unset($cart['client_secret'], $cart['preview'], $cart['pilot_approvals'], $cart['confirmation_check']);
        $this->stock->settle($row, false);
        $row->update(['status' => 'cancelled', 'provider_cart' => $cart, 'failure_code' => null]);
    }

    public function canChange(Checkout $row): bool
    {
        return $row->status === 'card_held' && now()->timestamp < $row->provider_cart['cancel_until'];
    }

    /** Claim the action before the network call. A late callback cannot overwrite a buyer's choice. */
    public function cancel(Checkout $checkout, int $revision): void
    {
        if ($checkout->status === 'card_ready') {
            app(MarketplaceNativeCheckout::class)->reconcile($checkout);
        }
        $row = DB::transaction(function () use ($checkout, $revision) {
            $row = $this->locked($checkout);
            if (in_array($row->status, ['card_cancel', 'cancelled'], true)) {
                return $row;
            }
            abort_unless(($row->status === 'card_ready' || $this->canChange($row)) && $row->provider_cart['revision'] === $revision, 409);
            $row->update(['status' => 'card_cancel']);

            return $row;
        });
        if ($row->status === 'card_cancel') {
            $this->sync($row);
        }
    }

    public function preview(Checkout $checkout, int $revision, array $remove): void
    {
        abort_unless($this->canChange($checkout) && $checkout->provider_cart['revision'] === $revision, 409);
        $quantities = array_column($checkout->snapshot['lines'], 'quantity', 'listing_id');
        foreach ($remove as $id => $quantity) {
            abort_unless(is_int($quantity) && $quantity >= 0 && $quantity <= ($quantities[$id] ?? -1), 422);
        }
        if (! array_sum($remove) || array_sum($remove) === array_sum($quantities)) {
            throw ValidationException::withMessages(['checkout' => 'Use Cancel entire order to remove every item.']);
        }
        $id = (string) Str::uuid();
        DB::transaction(function () use ($checkout, $revision, $id) {
            $row = $this->locked($checkout);
            abort_unless($this->canChange($row) && $row->provider_cart['revision'] === $revision, 409);
            $row->update(['status' => 'card_pricing', 'provider_cart' => [...$row->provider_cart, 'pricing_id' => $id, 'pricing_started' => now()->timestamp]]);
        });
        try {
            $snapshot = $this->prices->reduced($checkout->snapshot, $remove);
            $quote = $this->prices->quote($snapshot, $id);
            abort_unless($quote['total'] <= $checkout->provider_cart['quote']['total'], 409);
            DB::transaction(function () use ($checkout, $snapshot, $quote, $id, $remove) {
                $row = $this->locked($checkout);
                abort_unless($row->status === 'card_pricing' && $row->provider_cart['pricing_id'] === $id
                    && now()->timestamp < $row->provider_cart['cancel_until'], 409);
                $row->update(['status' => 'card_held', 'provider_cart' => [...$row->provider_cart, 'preview' => compact('id', 'snapshot', 'quote', 'remove')]]);
            });
        } catch (Throwable) {
            $row = DB::transaction(function () use ($checkout, $id) {
                $row = $this->locked($checkout);
                if ($row->status === 'card_pricing' && $row->provider_cart['pricing_id'] === $id) {
                    $row->update(['status' => 'card_cancel']);
                }

                return $row;
            });
            if ($row->status === 'card_cancel') {
                $this->sync($row);
            }
            throw ValidationException::withMessages(['checkout' => 'We couldn’t confirm the revised total, so we requested cancellation. Review your bag before placing a new order.']);
        }
    }

    public function discard(Checkout $checkout, string $id): void
    {
        DB::transaction(function () use ($checkout, $id) {
            $row = $this->locked($checkout);
            $cart = $row->provider_cart;
            abort_unless($this->canChange($row) && ($cart['preview']['id'] ?? null) === $id, 409);
            unset($cart['preview']);
            $row->update(['provider_cart' => $cart]);
        });
    }

    public function confirm(Checkout $checkout, string $id): void
    {
        DB::transaction(function () use ($checkout, $id) {
            $row = $this->locked($checkout);
            $cart = $row->provider_cart;
            if (isset($cart['changes'][$id])) {
                return;
            }
            $preview = $cart['preview'] ?? null;
            abort_unless($this->canChange($row) && $preview && $preview['id'] === $id, 409);
            $this->stock->reduce($row, $preview['snapshot']['lines']);
            $cart['changes'][$id] = ['at' => now()->timestamp, 'snapshot' => $row->snapshot, 'quote' => $cart['quote']];
            $cart['revision']++;
            $cart['quote'] = $preview['quote'];
            unset($cart['preview']);
            $row->update(['snapshot' => $preview['snapshot'], 'provider_cart' => $cart]);
        });
    }

    /** Recheck the accepted reservation, not today's product page or the deadline for new shoppers. */
    private function pickupHonored(Checkout $checkout): bool
    {
        if (! str_starts_with($checkout->group_key, 'pickup:')) {
            return true;
        }
        $snapshot = $checkout->snapshot;
        $lines = collect($snapshot['lines']);
        $locationId = (int) substr($checkout->group_key, 7);
        $market = Market::where('pickup_location_id', $locationId)->lockForUpdate()->first();
        if (! $market) {
            // Ordinary store pickup does not have an event contract.
            return $lines->every(fn ($line) => ! isset($line['pickup_terms']));
        }
        $location = PickupLocation::where('active', true)->lockForUpdate()->find($locationId);
        $frozen = $snapshot['pickup'] ?? [];
        if (! $location || ($frozen['id'] ?? null) !== $locationId || ($frozen['address'] ?? null) !== $location->address
            || ($frozen['tax_address'] ?? null) != $location->tax_address || ! $market->ends_at->isFuture()
            || app(MarketNotices::class)->cancelled($market)) {
            return false;
        }
        $roster = DB::table('marketplace_market_makers')->where('market_id', $market->id)
            ->where('status', 'approved')->whereIn('maker_id', $lines->pluck('maker_id'))->lockForUpdate()->pluck('maker_id');
        $disruptions = app(PickupDisruptions::class);
        foreach ($lines as $line) {
            $terms = $line['pickup_terms'] ?? [];
            if (! $checkout->identity_id || ($terms['agreed_by'] ?? null) !== $checkout->identity_id
                || ($terms['market_id'] ?? null) !== $market->id || ! $roster->contains($line['maker_id'])) {
                return false;
            }
            // These fields are attached after EventPickupOffers::agreement. Version one omitted the default policy.
            $signed = array_diff_key($terms, array_flip(['agreement', 'agreed_by', 'ask_id', 'booth_at_selection']));
            if (($signed['policy'] ?? null) === EventPickupPolicy::DEFAULTS) {
                unset($signed['policy']);
            }
            if (! hash_equals(hash('sha256', json_encode($signed, JSON_THROW_ON_ERROR)), (string) ($terms['agreement'] ?? ''))
                || ! $disruptions->honors($market, $terms)) {
                return false;
            }
        }

        return true;
    }

    public function sync(Checkout $checkout, ?int $authorizedAt = null): ?array
    {
        $row = $checkout->fresh();
        if ($row->status === 'cancelled') {
            return null;
        }
        if ($row->status === 'card_setup') {
            if (! isset($row->provider_cart['quote'])) {
                DB::transaction(function () use ($row) {
                    $locked = $this->locked($row);
                    if ($locked->status === 'card_setup' && ! isset($locked->provider_cart['quote']) && ! $locked->expires_at->isFuture()) {
                        $this->release($locked);
                    }
                });

                return null;
            }
            $row = $this->create($row);
        }
        $url = self::INTENTS.'/'.$row->provider_payment_ref;
        $client = $this->platform->forOrder($row->snapshot['merchant']);
        $response = $client->get($url, ['expand' => ['latest_charge.balance_transaction']]);
        abort_unless($response->successful(), 502);
        $intent = $response->json();
        $this->verify($row, $intent);
        $row = DB::transaction(function () use ($row, $intent, $authorizedAt) {
            $current = $this->locked($row);
            if ($current->status === 'paid' || $current->status === 'cancelled') {
                return $current;
            }
            if ($intent['status'] === 'canceled') {
                $this->release($current);

                return $current;
            }
            if ($current->status === 'card_ready') {
                $cart = $current->provider_cart;
                if ($intent['status'] === 'processing' && ! self::checking($current)) {
                    $current->update(['provider_cart' => [...$cart, 'confirmation_check' => (string) Str::uuid()]]);
                } elseif ($intent['status'] === 'requires_payment_method' && self::checking($row)
                    && ($cart['confirmation_check'] ?? null) === ($row->provider_cart['confirmation_check'] ?? null)) {
                    // A slower, earlier read must never reopen a newer payment attempt.
                    unset($cart['confirmation_check']);
                    $current->update(['provider_cart' => $cart, 'failure_code' => null]);
                }
            }
            if ($current->status === 'card_pricing' && now()->timestamp >= min($current->provider_cart['pricing_started'] + 180, $current->provider_cart['cancel_until'])) {
                $current->update(['status' => 'card_cancel']);
            }
            if ($current->status === 'card_capture' && $intent['status'] === 'requires_capture'
                && now()->timestamp >= min($current->provider_cart['capture_before'], $current->provider_cart['quote']['expires'])) {
                $current->update(['status' => 'card_cancel']);
            }
            if ($intent['status'] === 'requires_capture' && $current->status === 'card_ready') {
                $charge = $intent['latest_charge'];
                $authorized = $charge['created'] ?? null;
                $before = data_get($charge, 'payment_method_details.card.capture_before');
                abort_unless(($charge['payment_intent'] ?? '') === $intent['id'] && ($charge['currency'] ?? '') === 'usd'
                    && ($charge['amount'] ?? null) === $intent['amount'] && $intent['amount_capturable'] === $intent['amount'] && is_int($authorized)
                    && $authorized >= $current->created_at->timestamp - 60 && $authorized <= now()->timestamp + 60, 409);
                if (! app(MarketplacePilotAccess::class)->admitsCharge($current, $authorized)) {
                    $current->update(['status' => 'card_cancel']);

                    return $current;
                }
                // A 3DS challenge can outlive charge creation. Prefer the signed, matched capturable event.
                if ($authorizedAt !== null && $authorizedAt >= $authorized && $authorizedAt <= now()->timestamp + 60) {
                    $authorized = $authorizedAt;
                } elseif (data_get($charge, 'payment_method_details.card.three_d_secure.result') === 'authenticated') {
                    $authorized = now()->timestamp;
                }
                $email = $current->identity_id
                    ? Identity::where('active', true)->whereKey($current->identity_id)->value('email')
                    : data_get($charge, 'billing_details.email');
                $email = strtolower(trim((string) $email));
                if (! is_int($before) || $before <= $authorized + (self::CANCEL_MINUTES + 5) * 60 || $authorized >= $current->expires_at->timestamp
                    || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $current->update(['status' => 'card_cancel']);

                    return $current;
                }
                $cart = $current->provider_cart;
                unset($cart['client_secret'], $cart['pilot_approvals'], $cart['confirmation_check']);
                $until = $authorized + self::CANCEL_MINUTES * 60;
                $current->update(['status' => 'card_held', 'failure_code' => null, 'expires_at' => now()->setTimestamp($until),
                    'provider_cart' => [...$cart, 'charge_id' => $charge['id'], 'email' => $email, 'authorized_at' => $authorized,
                        'cancel_until' => $until, 'capture_before' => $before]]);
            }
            if ($current->status === 'card_held' && ! $this->canChange($current) && $intent['status'] === 'requires_capture') {
                $cart = $current->provider_cart;
                abort_unless($cart['charge_id'] === $intent['latest_charge']['id'] && $intent['amount_capturable'] === $cart['authorized_cents'], 409);
                $safe = now()->timestamp < min($cart['capture_before'], $cart['quote']['expires']) - 60;
                unset($cart['preview']);
                $current->update(['status' => $safe ? 'card_capture' : 'card_cancel', 'provider_cart' => $cart]);
            } elseif ($current->status === 'card_ready'
                && in_array($intent['status'], ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)
                && (! $current->expires_at->isFuture() || ! app(MarketplacePilotAccess::class)->canOffer($current))) {
                $current->update(['status' => 'card_cancel']);
            }

            // Applies to the first capture and every retry. Already captured payments retain normal reconciliation.
            if ($current->status === 'card_capture' && $intent['status'] === 'requires_capture') {
                abort_unless($current->provider_cart['charge_id'] === $intent['latest_charge']['id']
                    && $current->provider_cart['authorized_cents'] === $intent['amount_capturable'], 409);
                if (! $this->pickupHonored($current)) {
                    $current->update(['status' => 'card_cancel']);
                }
            }

            return $current;
        }, 3);
        if ($row->status === 'cancelled') {
            return null;
        }
        if ($intent['status'] !== 'succeeded' && in_array($row->status, ['card_cancel', 'card_capture'], true)) {
            $capture = $row->status === 'card_capture';
            if ($capture) {
                abort_unless($intent['status'] === 'requires_capture' && $intent['amount_capturable'] === $row->provider_cart['authorized_cents']
                    && $intent['latest_charge']['id'] === $row->provider_cart['charge_id']
                    && now()->timestamp < min($row->provider_cart['capture_before'], $row->provider_cart['quote']['expires']), 409);
            }
            $action = $capture ? 'capture' : 'cancel';
            $response = $client->withHeaders(['Idempotency-Key' => 'mm-'.$action.'-'.$row->uuid])
                ->post($url.'/'.$action, $capture ? ['amount_to_capture' => $row->provider_cart['quote']['total'],
                    'expand' => ['latest_charge.balance_transaction']] : []);
            abort_unless($response->successful(), 502);
            $intent = $response->json();
            $this->verify($row, $intent);
            if (! $capture && $intent['status'] === 'canceled') {
                DB::transaction(function () use ($row) {
                    $locked = $this->locked($row);
                    if ($locked->status === 'card_cancel') {
                        $this->release($locked);
                    }
                });

                return null;
            }
        }
        if ($intent['status'] !== 'succeeded') {
            return null;
        }
        $cart = $row->provider_cart;
        abort_unless(in_array($row->status, ['card_capture', 'paid'], true)
            && $intent['amount_received'] === $cart['quote']['total'] && $intent['latest_charge']['id'] === $cart['charge_id']
            && $intent['latest_charge']['payment_intent'] === $intent['id'] && $intent['latest_charge']['currency'] === 'usd'
            && $intent['latest_charge']['captured'] === true && $intent['latest_charge']['amount_captured'] === $cart['quote']['total'], 409);
        $record = $this->prices->record($row);

        return [$intent, $intent['id'], $record['lines'], $cart['email'], $this->prices->delivery($row->snapshot),
            data_get($intent, 'latest_charge.billing_details.name') ?? '', $record['tax'], $record['shipping_tax']];
    }
}
