<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;

final class OrderEmailPayment
{
    /** Keep standard order emails on Stripe. Only a reconciled native pickup may use a different payment record. */
    public static function matches(Order $order, Store $store, string $kind, string $expected): bool
    {
        $checkout = $order->checkout;
        if (! $checkout || $order->provider !== $expected || $checkout->provider !== $expected) {
            return false;
        }
        if ($expected === 'stripe') {
            return true;
        }
        if ($kind !== 'pickup_reminder' || ! $order->identity_id || $order->identity_id !== $checkout->identity_id
            || ! str_starts_with((string) $order->group_key, 'pickup:') || $checkout->group_key !== $order->group_key
            || ! filled($order->provider_order_gid) || ! filled($checkout->provider_payment_ref)) {
            return false;
        }

        if ($expected === 'paypal') {
            $context = $checkout->snapshot['paypal'] ?? [];

            return ($context['environment'] ?? '') === 'live' && ($context['store_id'] ?? null) === $store->id
                && ($context['tenant_id'] ?? null) === $store->tenant_id && filled($context['merchant_id'] ?? null)
                && $context['merchant_id'] === config('marketplace.paypal_live_merchant_id')
                && $checkout->provider_session_ref === $order->provider_order_gid;
        }

        return $expected === 'shop_pay' && $checkout->provider_payment_ref === $order->provider_order_gid
            && $checkout->provider_order_gid === $order->provider_order_gid && $order->connection_id
            && $checkout->connection_id === $order->connection_id
            && ($store->settings['wallet_connection_id'] ?? null) === $order->connection_id
            && $checkout->connection?->verified_at && ! $checkout->connection->test_mode
            && $checkout->connection->publication_gid === 'wallet';
    }
}
