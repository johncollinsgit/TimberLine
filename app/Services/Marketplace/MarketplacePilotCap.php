<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Operation;

/** Cap gross buyer exposure on the dedicated platform, independently of maker transfers. */
class MarketplacePilotCap
{
    public function applies(array $merchant): bool
    {
        return ($merchant['stripe_platform'] ?? false) === true
            && (($merchant['livemode'] ?? true) || config('marketplace.stripe_platform.pilot_gross_cap_cents') !== null);
    }

    public function limit(): ?int
    {
        $value = config('marketplace.stripe_platform.pilot_gross_cap_cents');

        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,4}$/D', (string) $value)
            && (int) $value <= 40000 ? (int) $value : null;
    }

    /** Called under the settings lock, before persisting the first quote or sending an intent. */
    public function admits(Checkout $candidate, int $gross): bool
    {
        $remaining = $this->limit();
        if ($remaining === null || $gross < 1 || $gross > $remaining) {
            return false;
        }
        $remaining -= $gross;
        $live = $candidate->snapshot['merchant']['livemode'];
        // Use current reads even when the caller has an older transaction snapshot.
        // An order replaces its authorization. A partial cancellation alone never frees a hold.
        $checkouts = Checkout::where('provider', 'stripe')->whereKeyNot($candidate->id)
            ->whereNotIn('status', ['cancelled', 'expired'])
            ->with(['order' => fn ($query) => $query->lockForUpdate()])
            ->lockForUpdate()->lazyById(100);
        foreach ($checkouts as $checkout) {
            $merchant = $checkout->snapshot['merchant'] ?? [];
            if (! ($merchant['stripe_platform'] ?? false) || ($merchant['livemode'] ?? $live) !== $live) {
                continue;
            }
            $order = $checkout->order;
            if ($order) {
                if ($order->test_mode === $live || $order->provider !== 'stripe' || $order->currency !== 'USD') {
                    return false;
                }
                if ($this->fullyRefunded($checkout)) {
                    continue;
                }
                $amount = $order->total_cents;
            } elseif ($checkout->status === 'card_setup' && ! $checkout->provider_cart
                && ! $checkout->provider_session_ref && ! $checkout->provider_payment_ref) {
                // Tax calculation is still in flight. That checkout must pass this same gate first.
                continue;
            } else {
                $amount = $checkout->provider_cart['authorized_cents'] ?? null;
            }
            // This includes lost responses, expired local timers and unpriced hosted sessions.
            if (! is_int($amount) || $amount < 1 || $amount > $remaining) {
                return false;
            }
            $remaining -= $amount;
        }

        return true;
    }

    private function fullyRefunded(Checkout $checkout): bool
    {
        $order = $checkout->order;
        $manual = $checkout->snapshot['manual_card'] ?? false;
        $reversals = $checkout->provider_cart['tax_reversals'] ?? [];
        if ($order->review_required || ! $checkout->provider_payment_ref || ($manual && ! $reversals)) {
            return false;
        }
        $refunds = Operation::where('kind', 'native_refund')->where('status', 'completed')
            ->whereIn('subject_id', $order->lines()->select('id'))->lockForUpdate()->get();
        $amounts = [];
        foreach ($refunds as $operation) {
            $refund = $operation->result;
            if (($refund['status'] ?? null) !== 'succeeded') {
                continue;
            }
            $id = $refund['id'] ?? '';
            if (! preg_match('/^re_[a-zA-Z0-9]+$/D', $id) || isset($amounts[$id])
                || ($refund['payment_intent'] ?? null) !== $checkout->provider_payment_ref
                || ($refund['currency'] ?? null) !== 'usd' || ! is_int($refund['amount'] ?? null) || $refund['amount'] <= 0
                || $refund['amount'] !== ($operation->payload['expected_cents'] ?? null)
                || ($refund['metadata']['marketplace_checkout'] ?? null) !== $checkout->uuid
                || ($refund['metadata']['marketplace_refund'] ?? null) !== $operation->uuid
                || ($manual && empty($reversals[$operation->uuid]))) {
                return false;
            }
            $amounts[$id] = $refund['amount'];
        }

        return $order->total_cents > 0 && array_sum($amounts) === $order->total_cents;
    }
}
