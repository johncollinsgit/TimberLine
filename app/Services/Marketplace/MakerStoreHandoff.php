<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class MakerStoreHandoff
{
    public function register(Checkout $checkout): void
    {
        foreach (collect($checkout->snapshot['lines'] ?? [])->filter(fn ($line) => isset($line['external_store']))->groupBy('maker_id') as $maker => $lines) {
            abort_if($lines->contains(fn ($line) => isset($checkout->snapshot['squarespace_stock'][$line['listing_id']])), 409);
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:paid-delivery:'.$checkout->uuid.':'.$maker)->toString();
            Operation::firstOrCreate(['uuid' => $uuid], ['kind' => ExternalOrderStores::DELIVERY, 'subject_id' => $checkout->id, 'status' => 'queued',
                'payload' => ['binding' => $lines->first()['external_store'], 'maker_id' => (int) $maker]]);
        }
    }

    private function purchase(Order $order, Operation $receipt): array
    {
        $snapshot = $order->checkout->snapshot;
        $binding = $receipt->payload['binding'];
        $all = collect($snapshot['lines']);
        $maker = (int) $receipt->payload['maker_id'];
        $lines = $all->where('maker_id', $maker);
        $shipping = $snapshot['shipping_cents'] ? (int) ($snapshot['shipping_by_maker'][$maker] ?? 0) : 0;
        $lineTax = 0;
        $items = [];
        foreach ($lines as $line) {
            $store = $line['external_store'] ?? [];
            abort_unless(($store['connection'] ?? null) === $binding['connection'] && $store['account'] === $binding['account'], 409, 'Mixed sources need a maker review.');
            $items[] = ['product' => $store['product'], 'variant' => $store['variant'], 'title' => $line['title'], 'quantity' => $line['quantity'], 'unit' => $line['net_unit_cents']];
            if ($order->tax_cents && $all->pluck('maker_id')->unique()->count() > 1) {
                $amount = $order->checkout->provider_cart['settled_lines'][$line['listing_id']]['amount_total'] ?? null;
                abort_unless(is_int($amount) && $amount >= $line['net_unit_cents'] * $line['quantity'], 409, 'Verify the per-maker tax allocation.');
                $lineTax += $amount - $line['net_unit_cents'] * $line['quantity'];
            }
        }
        $tax = (int) $order->tax_cents;
        if ($all->pluck('maker_id')->unique()->count() > 1) {
            $shippingTax = (int) ($order->checkout->provider_cart['shipping_tax_cents'] ?? 0);
            $prefix = 0;
            foreach ($snapshot['shipping_by_maker'] as $id => $amount) {
                if ((int) $id === $maker) {
                    break;
                }
                $prefix += $amount;
            }
            $tax = $lineTax + ($order->shipping_cents ? intdiv(($prefix + $shipping) * $shippingTax, $order->shipping_cents) - intdiv($prefix * $shippingTax, $order->shipping_cents) : 0);
        }
        $subtotal = collect($items)->sum(fn ($item) => $item['quantity'] * $item['unit']);
        $address = $order->customer['shipping_address'] ?? [];
        $location = $order->group_key === 'shipping' ? null : $order->pickupDetails()['name'];
        $delivery = array_filter(['firstName' => $address['firstName'] ?? null, 'lastName' => $address['lastName'] ?? $address['name'] ?? null,
            'address1' => $address['address1'] ?? $address['line1'] ?? null, 'address2' => $address['address2'] ?? $address['line2'] ?? null,
            'city' => $address['city'] ?? null, 'state' => $address['provinceCode'] ?? $address['state'] ?? null, 'postalCode' => $address['zip'] ?? $address['postal_code'] ?? null,
            'countryCode' => $address['countryCodeV2'] ?? $address['country'] ?? null]);
        abort_unless($location || (! empty($delivery['address1']) && ! empty($delivery['postalCode']) && ! empty($delivery['countryCode'])), 409, 'Verify the destination address.');

        return ['external' => $receipt->uuid, 'created' => $order->checkout->paid_at->toISOString(), 'items' => $items, 'email' => $order->customer['email'],
            'pickup' => $location, 'address' => $location ? null : $delivery, 'subtotal' => $subtotal, 'tax' => $tax, 'shipping' => $shipping,
            'total' => $subtotal + $shipping + $tax, 'test' => $order->test_mode, 'payment' => $order->checkout->provider_payment_ref];
    }

    public function reconcile(Operation $receipt, ?string $remoteId = null): void
    {
        abort_unless($receipt->kind === ExternalOrderStores::DELIVERY, 422);
        $binding = $receipt->payload['binding'];
        $order = Order::with('checkout')->where('checkout_id', $receipt->subject_id)->firstOrFail();
        $lines = $order->lines()->where('maker_id', $receipt->payload['maker_id']);
        if ($order->review_required) {
            return;
        }
        if ($order->status !== 'paid' || (clone $lines)->where('refunded_quantity', '>', 0)->exists()) {
            $receipt->update(['status' => 'review']);

            return;
        }
        abort_unless(($binding['mode'] === 'test') === $order->test_mode, 409);
        $api = app(ExternalOrderStores::class)->authorize($binding);
        $purchase = $this->purchase($order, $receipt);
        $adapter = app(ExternalOrderSubmission::class);
        $id = $receipt->result['remote_id'] ?? $remoteId;
        if (! $id && $binding['provider'] === 'wix') {
            $id = $adapter->wixReceiptId($api, $purchase['external']);
        }
        if ($id) {
            abort_unless(preg_match('/^[A-Za-z0-9-]{1,100}$/D', $id), 422);
        }
        // Persist a claim before the non-idempotent Wix create. A lost acknowledgement requires an exact remote receipt.
        if (! $id && ! Operation::whereKey($receipt->id)->where('status', 'queued')->update(['status' => 'confirming'])) {
            if ($binding['provider'] === 'wix' || $receipt->fresh()->status !== 'confirming') {
                return;
            }
            // Squarespace guarantees idempotency for a limited period. Never reissue a stale create.
            if ($receipt->created_at->lt(now()->subHour())) {
                return;
            }
        }
        $remote = $binding['provider'] === 'wix' ? $adapter->wix($api, $purchase, $id) : $adapter->squarespace($api, $purchase, $id);
        DB::transaction(function () use ($receipt, $remote, $order, $lines): void {
            $locked = Operation::lockForUpdate()->findOrFail($receipt->id);
            abort_if(isset($locked->result['remote_id']) && $locked->result['remote_id'] !== $remote['id'], 409);
            $locked->update(['status' => $remote['paid'] ? ($remote['fulfilled'] ? 'fulfilled' : 'delivered') : 'confirming', 'result' => ['remote_id' => $remote['id']]]);
            if ($remote['paid'] && $remote['fulfilled'] && $order->group_key === 'shipping') {
                $lines->whereNull('fulfilled_at')->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now(),
                    'tracking_number' => $remote['tracking'] ?? null, 'tracking_url' => $remote['tracking_url'] ?? null]);
            }
        });
    }
}
