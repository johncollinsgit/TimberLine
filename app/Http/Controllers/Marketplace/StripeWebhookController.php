<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\PaymentEvent;
use App\Services\Marketplace\MakerPlusBillingEvents;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\MarketplaceStripeSandbox;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function receive(Request $request)
    {
        $raw = $request->getContent();
        $secret = (string) config('marketplace.stripe_webhook_secret');
        $parts = [];
        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $piece) {
            $pair = explode('=', $piece, 2);
            if (count($pair) === 2) {
                $parts[$pair[0]][] = $pair[1];
            }
        }
        $time = $parts['t'][0] ?? '';
        abort_unless(strlen($raw) <= 2000000 && ctype_digit($time) && abs(time() - (int) $time) <= 300, 401);
        $signed = function (string $key) use ($time, $raw, $parts): bool {
            if ($key === '') {
                return false;
            }
            $expected = hash_hmac('sha256', $time.'.'.$raw, $key);

            return collect($parts['v1'] ?? [])->contains(fn ($signature) => hash_equals($expected, $signature));
        };
        $sandboxSecret = (string) config('marketplace.stripe_sandbox.webhook_secret');
        $isSandbox = str_starts_with($sandboxSecret, 'whsec_') && $sandboxSecret !== $secret && $signed($sandboxSecret);
        $platform = app(MarketplaceStripePlatform::class);
        $isPlatform = $signed((string) $platform->webhookSecret());
        abort_unless($isSandbox || $isPlatform || $signed($secret), 401);
        $payload = json_decode($raw, true, 128);
        abort_unless(is_array($payload) && preg_match('/^evt_[A-Za-z0-9]+$/D', $payload['id'] ?? ''), 400);
        // Events on the merchant's own account omit "account". Only its dedicated
        // signed endpoint may supply that identity, never a browser or connected event.
        if ($isPlatform) {
            abort_if(array_key_exists('account', $payload) || ($payload['livemode'] ?? null) !== $platform->live(), 400);
            $payload['account'] = $platform->accountId();
        }
        if ($isSandbox && config('marketplace.stripe_sandbox.own_account')) {
            abort_if(array_key_exists('account', $payload) || ($payload['livemode'] ?? null) !== false, 400);
            $payload['account'] = config('marketplace.stripe_sandbox.account_id');
        }
        abort_unless(preg_match('/^acct_[A-Za-z0-9]+$/D', $payload['account'] ?? ''), 400);
        if ($isSandbox) {
            abort_unless(strtolower($request->getHost()) === strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)), 404);
            app(MarketplaceStripeSandbox::class)->receive($payload);

            return response()->json(['received' => true]);
        }
        $metadata = $payload['data']['object']['metadata'] ?? [];
        if (isset($metadata['marketplace_sandbox_check'])) {
            // A sandbox can deliver the operator's check to both signed destinations.
            // Only the operator endpoint above may verify it or change readiness.
            abort_unless($isPlatform && ! $platform->live()
                && ($payload['data']['object']['livemode'] ?? null) === false
                && is_string($metadata['marketplace_sandbox_check'])
                && \Illuminate\Support\Str::isUuid($metadata['marketplace_sandbox_check'])
                && ! isset($metadata['marketplace_checkout'])
                && in_array($payload['type'] ?? null, ['checkout.session.completed', 'checkout.session.expired',
                    'payment_intent.succeeded', 'payment_intent.canceled'], true), 422);

            return response()->json(['received' => true]);
        }
        if ($isPlatform && ($payload['type'] ?? '') === 'transfer.reversed') {
            app(\App\Services\Marketplace\MarketplaceRefundRecovery::class)->syncTransfer($payload['data']['object']['id'] ?? '');

            return response()->json(['received' => true]);
        }
        $checkout = $this->checkoutFor($payload);
        if (! $checkout && $isPlatform && ($billing = app(MakerPlusBillingEvents::class)->receive($payload, $raw))) {
            return response()->json(['received' => true], $billing->status === 'processed' ? 200 : 503);
        }
        if (! $checkout && $isPlatform && app(\App\Services\Marketplace\MonthlyAdPilot::class)->event($payload)) {
            return response()->json(['received' => true]);
        }
        if (! $checkout || $isPlatform !== ($checkout->snapshot['merchant']['stripe_platform'] ?? false)
            || ! is_bool($payload['livemode'] ?? null) || $payload['account'] !== ($checkout->snapshot['merchant']['account_id'] ?? null)
            || ($payload['livemode'] ?? null) !== ($checkout->snapshot['merchant']['livemode'] ?? null)) {
            // A Connect destination receives events from the entire platform.
            return response()->json(['received' => true]);
        }
        $event = PaymentEvent::firstOrCreate(['provider' => 'stripe', 'merchant_key' => $payload['account'], 'event_id' => $payload['id']], ['payload_hash' => hash('sha256', $raw), 'payload' => $payload]);
        abort_unless(hash_equals($event->payload_hash, hash('sha256', $raw)), 409);
        $this->process($event, $checkout);

        return response()->json(['received' => true], $event->fresh()->status === 'failed' ? 202 : 200);
    }

    private function checkoutFor(array $payload): ?Checkout
    {
        $object = $payload['data']['object'] ?? [];
        $uuid = data_get($object, 'metadata.marketplace_checkout');
        $query = Checkout::where('provider', 'stripe');
        if (is_string($uuid) && $uuid !== '') {
            return $query->where('uuid', $uuid)->first();
        }
        $payment = $object['payment_intent'] ?? $object['id'] ?? null;

        return is_string($payment) && $payment !== '' ? $query->where('provider_payment_ref', $payment)->first() : null;
    }

    public function process(PaymentEvent $event, ?Checkout $checkout = null): void
    {
        if ($event->provider === MakerPlusBillingEvents::PROVIDER) {
            app(MakerPlusBillingEvents::class)->process($event);

            return;
        }
        if ($event->status === 'processed') {
            return;
        }
        try {
            $payload = $event->payload;
            $object = $payload['data']['object'] ?? [];
            $checkout ??= $this->checkoutFor($payload);
            if ($checkout) {
                abort_unless($payload['account'] === $checkout->snapshot['merchant']['account_id'] && (bool) $payload['livemode'] === (bool) $checkout->snapshot['merchant']['livemode'], 422);
                if ($checkout->snapshot['manual_card'] ?? false) {
                    abort_if(str_starts_with($payload['type'], 'checkout.session.'), 422);
                    if (str_starts_with($payload['type'], 'payment_intent.')) {
                        abort_unless(($object['metadata']['marketplace_nonce'] ?? '') === $checkout->snapshot['nonce']
                            && $object['id'] === $checkout->provider_payment_ref, 422);
                    }
                }
                if (str_starts_with($payload['type'], 'checkout.session.')) {
                    abort_unless(($object['metadata']['marketplace_nonce'] ?? '') === $checkout->snapshot['nonce'], 422);
                    if (! $checkout->provider_session_ref) {
                        $checkout->forceFill(['provider_session_ref' => $object['id'], 'provider_cart' => [...($checkout->provider_cart ?? []), 'id' => $object['id']]])->save();
                    }
                    abort_unless($checkout->provider_session_ref === $object['id'], 422);
                }
                $disputeId = str_starts_with($payload['type'], 'charge.dispute.') ? $object['id'] : null;
                $authorizedAt = $payload['type'] === 'payment_intent.amount_capturable_updated'
                    && ($object['status'] ?? '') === 'requires_capture' && is_int($payload['created'] ?? null) ? $payload['created'] : null;
                $order = app(MarketplaceNativeCheckout::class)->reconcile($checkout->fresh(), $disputeId, $authorizedAt);
                if ($order && $order->test_mode && ! ($checkout->snapshot['merchant']['stripe_platform'] ?? false)
                    && ! $order->review_required && $payload['type'] === 'checkout.session.completed' && $payload['livemode'] === false) {
                    $settings = app(\App\Services\Marketplace\MarketplaceAccess::class)->settings();
                    $settings->forceFill(['readiness' => [...($settings->readiness ?? []), 'stripe_test_account_id' => $checkout->snapshot['merchant']['account_id'], 'stripe_test_store_id' => $checkout->snapshot['merchant']['store_id'], 'stripe_test_order_id' => $order->id]])->save();
                }
            }
            $event->forceFill(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null])->save();
        } catch (\Throwable) {
            $event->forceFill(['status' => 'failed', 'failure_code' => 'native_reconciliation_required'])->save();
        }
    }
}
