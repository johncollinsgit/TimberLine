<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class OrderFeedback
{
    private const KIND = 'mm_order_feedback';

    public function __construct(private MarketplaceOrders $orders) {}

    /** The order page has already scoped this order to its buyer with Order::forBuyer. */
    public function forOrder(Order $order, Identity $buyer): Collection
    {
        $makers = $order->lines->groupBy('maker_id');
        $keys = $makers->keys()->mapWithKeys(fn ($makerId) => [$makerId => $this->key($order, $makerId)]);
        $saved = Operation::where('kind', self::KIND)->where('subject_id', $order->id)
            ->whereIn('uuid', $keys->values())->get()->keyBy('uuid');
        $eligible = $this->eligibleOrder($order);
        $ownShops = $buyer->memberships()->where('active', true)->pluck('maker_id');

        return $makers->map(function ($lines, $makerId) use ($keys, $saved, $eligible, $ownShops, $buyer) {
            $record = $saved->get($keys[$makerId]);
            if ($record && ! $this->belongsTo($record, $buyer, $makerId)) {
                return null;
            }

            $canAnswer = $eligible && ! $ownShops->contains($makerId) && $lines->contains($this->eligibleLine(...));
            if (! $record && ! $canAnswer) {
                return null;
            }

            return ['maker' => $lines->first()->maker?->name ?? 'Previous maker',
                'answer' => $record?->payload['answer'] ?? null, 'canAnswer' => $canAnswer];
        })->filter();
    }

    public function save(Identity $buyer, int $orderId, int $makerId, ?string $answer): void
    {
        DB::transaction(function () use ($buyer, $orderId, $makerId, $answer): void {
            $order = Order::forBuyer($buyer)->lockForUpdate()->findOrFail($orderId);
            $lines = $order->lines()->where('maker_id', $makerId)->lockForUpdate()->get();
            abort_if($lines->isEmpty(), 404);
            $key = $this->key($order, $makerId);
            $record = Operation::where('uuid', $key)->where('kind', self::KIND)
                ->where('subject_id', $order->id)->lockForUpdate()->first();
            abort_if($record && ! $this->belongsTo($record, $buyer, $makerId), 404);

            // The original buyer can still erase a response after a refund.
            if ($answer === null) {
                $record?->delete();

                return;
            }

            $lines->load(['maker', 'eventPickup' => fn ($query) => $query->lockForUpdate(),
                'returns' => fn ($query) => $query->lockForUpdate()]);
            abort_unless($this->eligibleOrder($order) && $lines->contains($this->eligibleLine(...))
                && ! $buyer->memberships()->where('active', true)->where('maker_id', $makerId)->exists(), 409,
                'This purchase is no longer eligible for feedback.');

            $record ??= new Operation(['uuid' => $key, 'kind' => self::KIND, 'subject_id' => $order->id, 'status' => 'saved']);
            $record->payload = ['identity_id' => $buyer->id, 'maker_id' => $makerId, 'answer' => $answer];
            $record->save();
        }, 3);
    }

    private function key(Order $order, int $makerId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-order-feedback:'.$order->id.':'.$makerId)->toString();
    }

    private function belongsTo(Operation $record, Identity $buyer, int $makerId): bool
    {
        $payload = $record->payload;

        return (int) ($payload['identity_id'] ?? 0) === $buyer->id && (int) ($payload['maker_id'] ?? 0) === $makerId;
    }

    private function eligibleOrder(Order $order): bool
    {
        return $order->status === 'paid' && $order->test_mode === false && $order->total_cents > 0
            && ! $order->review_required && empty($order->fulfillment_details['unallocated_refunds'])
            && ! $this->orders->financialReviewPending($order);
    }

    private function eligibleLine(OrderLine $line): bool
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
