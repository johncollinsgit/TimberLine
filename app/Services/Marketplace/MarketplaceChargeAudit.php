<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;

/** Match the pilot's captured orders to Stripe, independently of fee estimates and webhook delivery. */
final class MarketplaceChargeAudit
{
    public function inspect(PendingRequest $client, array $report): array
    {
        $fees = $pending = 0;
        $seen = $waiting = $matched = [];
        $deadline = now()->addMinutes(3);
        foreach (array_chunk($report['rows'], 50) as $batch) {
            $sales = Checkout::whereKey(array_column($batch, 'checkout_id'))->get()->keyBy('id');
            foreach ($batch as $row) {
                abort_if(now()->gte($deadline), 409);
                $sale = $sales->get($row['checkout_id']);
                $id = $sale?->provider_payment_ref;
                abort_unless(preg_match('/^pi_[A-Za-z0-9]+$/D', (string) $id), 409);
                $response = $client->get(MarketplaceSupplierTransfers::API.'payment_intents/'.$id, [
                    'expand' => ['latest_charge.balance_transaction'],
                ]);
                abort_unless($response->successful(), 409);
                $tx = $this->verify($sale, $row, $response->json(), $report['live']);
                abort_if(isset($seen[$tx['id']]), 409);
                $seen[$tx['id']] = true;
                $fees += $tx['fee'];
                if ($row['processing_cost_cents'] === null) {
                    $matched[$row['order_id']] = $tx['fee'];
                }
                if ($tx['status'] === 'pending') {
                    // A pending credit backs only its own order. Never spend it on a different maker.
                    $pending += min($row['protected_cents'], max(0, $tx['net'] - $row['refunded_cents']));
                    $waiting[] = $row['order_id'];
                }
            }
        }

        return ['fees' => $fees, 'pending' => $pending, 'waiting' => $waiting, 'matched' => $matched];
    }

    /** Backfill verified charge fees that were still pending when the webhook arrived. */
    public function recordFees(array $report, array $matched): array
    {
        if (! $matched) {
            return $report;
        }

        return DB::transaction(function () use ($report, $matched) {
            foreach ($report['rows'] as $index => $row) {
                if (! isset($matched[$row['order_id']])) {
                    continue;
                }
                $fee = $matched[$row['order_id']];
                $updated = Order::whereKey($row['order_id'])->where('checkout_id', $row['checkout_id'])
                    ->where('test_mode', ! $report['live'])->where('provider', 'stripe')
                    ->where('status', 'paid')->where('total_cents', $row['captured_cents'])
                    ->whereNull('processing_cost_cents')->update(['processing_cost_cents' => $fee]);
                abort_unless($updated === 1, 409);
                $report['rows'][$index]['processing_cost_cents'] = $fee;
            }

            return $report;
        });
    }

    private function verify(Checkout $sale, array $row, array $intent, bool $live): array
    {
        $charge = $intent['latest_charge'] ?? [];
        $tx = $charge['balance_transaction'] ?? [];
        $gross = $row['captured_cents'];
        $cart = $sale->provider_cart;
        $meta = $intent['metadata'] ?? [];
        abort_unless(($intent['object'] ?? '') === 'payment_intent' && ($intent['id'] ?? null) === $sale->provider_payment_ref
            && ($intent['livemode'] ?? null) === $live && ($intent['status'] ?? '') === 'succeeded'
            && ($intent['currency'] ?? '') === 'usd' && ($intent['amount_received'] ?? null) === $gross
            && ($meta['marketplace_checkout'] ?? '') === $sale->uuid
            && ($meta['marketplace_store'] ?? '') === (string) $sale->snapshot['merchant']['store_id']
            && filled($sale->snapshot['nonce'] ?? null) && ($meta['marketplace_nonce'] ?? '') === $sale->snapshot['nonce']
            && ($charge['object'] ?? '') === 'charge' && preg_match('/^ch_[A-Za-z0-9]+$/D', $charge['id'] ?? '')
            && (! isset($cart['charge_id']) || $cart['charge_id'] === $charge['id'])
            && ($charge['payment_intent'] ?? null) === $intent['id'] && ($charge['livemode'] ?? null) === $live
            && ($charge['currency'] ?? '') === 'usd' && ($charge['amount_captured'] ?? null) === $gross
            && ($charge['amount_refunded'] ?? null) === $row['refunded_cents']
            && ($charge['captured'] ?? null) === true && ($charge['paid'] ?? null) === true
            && ($charge['disputed'] ?? null) === false, 409);
        abort_unless(($tx['object'] ?? '') === 'balance_transaction' && preg_match('/^txn_[A-Za-z0-9]+$/D', $tx['id'] ?? '')
            && ($tx['type'] ?? '') === 'charge' && ($tx['source'] ?? '') === $charge['id']
            && ($tx['currency'] ?? '') === 'usd' && ($tx['amount'] ?? null) === $gross
            && in_array($tx['status'] ?? '', ['available', 'pending'], true)
            && is_int($tx['fee'] ?? null) && $tx['fee'] >= 0 && ($tx['net'] ?? null) === $gross - $tx['fee']
            && ($row['processing_cost_cents'] === null || $row['processing_cost_cents'] === $tx['fee']), 409);

        return $tx;
    }
}
