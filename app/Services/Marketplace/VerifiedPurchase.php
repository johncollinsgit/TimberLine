<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;

final class VerifiedPurchase
{
    public function __construct(private MarketplaceOrders $orders) {}

    public function eligibleOrder(Order $order): bool
    {
        return $order->status === 'paid' && $this->verifiedPayment($order);
    }

    public function eligibleRetainedOrder(Order $order): bool
    {
        return in_array($order->status, ['paid', 'partially_refunded'], true) && $this->verifiedPayment($order);
    }

    private function verifiedPayment(Order $order): bool
    {
        return $order->test_mode === false && $order->total_cents > 0
            && ! $order->review_required && empty($order->fulfillment_details['unallocated_refunds'])
            && ! $this->orders->financialReviewPending($order);
    }

    public function eligibleLine(OrderLine $line): bool
    {
        if (! $line->maker || $line->fulfillment_status !== 'fulfilled' || ! $line->fulfilled_at?->lte(now())
            || $line->refunded_quantity >= $line->quantity || $line->netMerchandiseCents() <= 0
            || $line->returns->contains(fn ($case) => $case->status !== 'declined' && ! $case->refundConfirmed())) {
            return false;
        }

        $pickup = $line->eventPickup;

        return ! $pickup || (! $pickup->refund_key && ($pickup->status === 'shipped'
            || ($pickup->status === 'collected' && $pickup->collected_at?->lte(now()))));
    }
}
