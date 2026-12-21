<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceCardPricing
{
    public const PICKUP_TAX_ERROR = 'We couldn’t confirm tax for this pickup location. Try again later or contact support.';

    public function __construct(private MarketplaceFedEx $carrier, private MarketplaceStripePlatform $platform) {}

    public function delivery(array $snapshot): ?array
    {
        return isset($snapshot['carrier']) ? $this->carrier->stripeAddress($snapshot['carrier']['destination']) : null;
    }

    /** Never accept buyer prices, shipping choices, quantities to add or new listing identifiers. */
    public function reduced(array $snapshot, array $remove): array
    {
        $affected = $kept = [];
        foreach ($snapshot['lines'] as $line) {
            $id = $line['listing_id'];
            $count = $remove[$id] ?? 0;
            abort_unless(is_int($count) && $count >= 0 && $count <= $line['quantity'], 422);
            unset($remove[$id]);
            if ($count) {
                $affected[$line['maker_id']] = true;
                $line['quantity'] -= $count;
            }
            if ($line['quantity']) {
                $kept[] = $line;
            }
        }
        abort_unless($affected && ! $remove, 422);
        if (! $kept) {
            return [];
        }
        $snapshot['lines'] = app(MarketplaceRates::class)->allocateOrderFees($kept);
        if (isset($snapshot['carrier'])) {
            $quote = $snapshot['carrier'];
            abort_unless($quote['account'] === $this->carrier->account() && $this->carrier->configured(), 409);
            $parcels = array_values(array_filter($quote['parcels'], fn ($parcel) => ! isset($affected[$parcel['maker_id']])));
            $entries = [];
            foreach ($kept as $line) {
                if (isset($affected[$line['maker_id']])) {
                    $listing = Listing::with('maker')->findOrFail($line['listing_id']);
                    abort_unless($listing->maker_id === $line['maker_id'] && $listing->revision === $line['revision'], 409);
                    $entries[] = ['listing' => $listing, 'quantity' => $line['quantity']];
                }
            }
            if ($entries) {
                $choices = $this->carrier->rate($this->carrier->pack($entries), $quote['destination']);
                $new = $choices[$snapshot['card_speed']] ?? [];
                abort_unless($new, 409);
                $parcels = [...$parcels, ...$new];
            }
            FedExParcelMap::validateReduction($quote, [...$quote, 'parcels' => $parcels]);
            $byMaker = collect($parcels)->groupBy('maker_id')->map(fn ($group) => $group->sum('cents'))->all();
            abort_unless($byMaker && count($byMaker) === count(array_unique(array_column($kept, 'maker_id'))), 409);
            $free = $snapshot['shipping_allowance'] > 0;
            abort_if($free && max($byMaker) > $snapshot['shipping_allowance'], 409);
            $snapshot['carrier']['parcels'] = $parcels;
            $snapshot['shipping_by_maker'] = $byMaker;
            $snapshot['shipping_cents'] = $free ? 0 : array_sum($byMaker);
            $snapshot['shipping_subsidy_cents'] = $free ? array_sum($byMaker) : 0;
        }
        $discount = collect($kept)->sum(fn ($line) => $line['discount_unit_cents'] * $line['quantity']);
        $margin = collect($snapshot['lines'])->sum(fn ($line) => MarketplaceRates::promotionMargin($line));
        abort_if($discount + $snapshot['shipping_subsidy_cents'] > $margin + $snapshot['subsidy_limit_cents'], 409);

        return $snapshot;
    }

    public function quote(array $snapshot, string $key): array
    {
        $delivery = $this->delivery($snapshot);
        $address = $delivery['address'] ?? $snapshot['pickup']['tax_address'] ?? null;
        if (! $delivery && ! PickupLocation::validTaxAddress($address)) {
            throw ValidationException::withMessages(['pickup_tax' => self::PICKUP_TAX_ERROR]);
        }
        abort_unless(($address['country'] ?? null) === 'US', 422);
        $lines = array_map(fn ($line) => [
            'amount' => $line['quantity'] * $line['net_unit_cents'], 'quantity' => $line['quantity'],
            'reference' => (string) $line['listing_id'], 'tax_behavior' => 'exclusive',
        ], $snapshot['lines']);
        $payload = ['currency' => 'usd', 'line_items' => array_values($lines), 'expand' => ['line_items'],
            'customer_details' => ['address_source' => 'shipping', 'address' => $address]];
        if ($snapshot['shipping_cents']) {
            $payload['shipping_cost'] = ['amount' => $snapshot['shipping_cents'], 'tax_behavior' => 'exclusive'];
        }
        $response = $this->platform->forOrder($snapshot['merchant'])->withHeaders(['Idempotency-Key' => 'mm-tax-'.$key])
            ->post('https://api.stripe.com/v1/tax/calculations', $payload);
        if (! $response->successful()) {
            if (! $delivery) {
                throw ValidationException::withMessages(['pickup_tax' => self::PICKUP_TAX_ERROR]);
            }
            throw ValidationException::withMessages(['checkout' => 'We couldn’t confirm the tax. Please review your delivery details.']);
        }
        $tax = $response->json();
        abort_unless(preg_match('/^taxcalc_[a-zA-Z0-9]+$/D', $tax['id'] ?? '') && $tax['expires_at'] > now()->addHour()->timestamp, 409);
        $allocation = $this->allocation($tax, $snapshot, 'calculations');
        abort_unless($allocation['total'] === $tax['amount_total'], 409);

        return [...$allocation, 'id' => $tax['id'], 'expires' => $tax['expires_at']];
    }

    private function allocation(array $tax, array $snapshot, string $type): array
    {
        abort_unless(($tax['currency'] ?? null) === 'usd' && ($tax['livemode'] ?? null) === $snapshot['merchant']['livemode']
            && ($tax['shipping_cost']['amount'] ?? 0) === $snapshot['shipping_cents'], 409);
        $items = $tax['line_items'];
        if ($items['has_more']) {
            $response = $this->platform->forOrder($snapshot['merchant'])
                ->get('https://api.stripe.com/v1/tax/'.$type.'/'.$tax['id'].'/line_items', ['limit' => 100]);
            abort_unless($response->successful(), 502);
            $items = $response->json();
        }
        $expected = array_column($snapshot['lines'], null, 'listing_id');
        abort_unless($items['has_more'] === false && count($items['data']) === count($expected), 409);
        $mapped = [];
        $seen = [];
        foreach ($items['data'] as $item) {
            $id = $item['reference'];
            $line = $expected[$id] ?? null;
            abort_unless(preg_match('/^tax_li_[a-zA-Z0-9]+$/D', $item['id'] ?? '') && ! isset($seen[$item['id']]), 409);
            $seen[$item['id']] = true;
            abort_unless($line && ! isset($mapped[$id]) && $item['quantity'] === $line['quantity']
                && $item['amount'] === $line['net_unit_cents'] * $line['quantity']
                && $item['tax_behavior'] === 'exclusive' && is_int($item['amount_tax']) && $item['amount_tax'] >= 0, 409);
            $mapped[$id] = ['id' => $item['id'], 'quantity' => $item['quantity'], 'amount_subtotal' => $item['amount'],
                'amount_tax' => $item['amount_tax'], 'amount_total' => $item['amount'] + $item['amount_tax']];
        }
        $shippingTax = $tax['shipping_cost']['amount_tax'] ?? 0;
        abort_unless(is_int($shippingTax) && $shippingTax >= 0 && ($snapshot['shipping_cents'] || ! $shippingTax), 409);

        return ['lines' => $mapped, 'shipping_tax' => $shippingTax, 'tax' => array_sum(array_column($mapped, 'amount_tax')) + $shippingTax,
            'total' => array_sum(array_column($mapped, 'amount_total')) + $snapshot['shipping_cents'] + $shippingTax];
    }

    /** One transaction for the final retained items. No automatic tax hook is enabled on this intent. */
    public function record(Checkout $checkout): array
    {
        if ($transaction = $checkout->provider_cart['tax_record'] ?? null) {
            return $transaction;
        }
        $quote = $checkout->provider_cart['quote'];
        $response = $this->platform->forOrder($checkout->snapshot['merchant'])->withHeaders(['Idempotency-Key' => 'mm-post-tax-'.$checkout->uuid])
            ->post('https://api.stripe.com/v1/tax/transactions/create_from_calculation', [
                'reference' => $checkout->uuid, 'calculation' => $quote['id'], 'expand' => ['line_items'],
            ]);
        abort_unless($response->successful() && $response->json('reference') === $checkout->uuid && $response->json('type') === 'transaction'
            && preg_match('/^tax_[A-Za-z0-9]+$/D', $response->json('id') ?? ''), 502);
        $allocation = $this->allocation($response->json(), $checkout->snapshot, 'transactions');
        abort_unless($quote['total'] === $allocation['total'] && $quote['shipping_tax'] === $allocation['shipping_tax']
            && collect($allocation['lines'])->every(fn ($item, $id) => $item['amount_tax'] === $quote['lines'][$id]['amount_tax']), 409);
        $record = [...$allocation, 'id' => $response->json('id')];
        DB::transaction(function () use ($checkout, $record) {
            $locked = Checkout::lockForUpdate()->findOrFail($checkout->id);
            abort_unless(($locked->provider_cart['tax_record']['id'] ?? $record['id']) === $record['id'], 409);
            $locked->update(['provider_cart' => [...$locked->provider_cart, 'tax_record' => $record]]);
        });

        return $record;
    }

    public function reverse(Order $order, Operation $refund): void
    {
        // A retry can reuse an order loaded before its tax reversal was recorded.
        $checkout = $order->checkout()->useWritePdo()->firstOrFail();
        $cart = $checkout->provider_cart;
        if (isset($cart['tax_reversals'][$refund->uuid])) {
            return;
        }
        $line = $order->lines()->findOrFail($refund->subject_id);
        $data = $refund->payload;
        $payload = ['mode' => 'partial', 'expand' => ['line_items'], 'original_transaction' => $cart['tax_record']['id'], 'reference' => $refund->uuid];
        if ($data['quantity']) {
            $item = collect($checkout->snapshot['lines'])->firstWhere('listing_id', $line->listing_id);
            abort_unless($item, 409);
            $amount = $data['quantity'] * $item['net_unit_cents'];
            $payload['line_items'] = [['amount' => -$amount, 'amount_tax' => -($data['expected_cents'] - $amount - $data['shipping_cents'] - $data['shipping_tax_cents']),
                'reference' => $refund->uuid, 'original_line_item' => $line->provider_line_gid]];
        }
        if ($data['shipping_cents']) {
            $payload['shipping_cost'] = ['amount' => -$data['shipping_cents'], 'amount_tax' => -$data['shipping_tax_cents']];
        }
        $response = $this->platform->forOrder($checkout->snapshot['merchant'])->withHeaders(['Idempotency-Key' => 'mm-undo-tax-'.$refund->uuid])
            ->post('https://api.stripe.com/v1/tax/transactions/create_reversal', $payload);
        abort_unless($response->successful() && $response->json('reference') === $refund->uuid && $response->json('type') === 'reversal'
            && $response->json('livemode') === $checkout->snapshot['merchant']['livemode']
            && $response->json('reversal.original_transaction') === $payload['original_transaction']
            && preg_match('/^tax_[a-zA-Z0-9]+$/D', $response->json('id') ?? '') && $response->json('currency') === 'usd'
            && $response->json('line_items.has_more') === false
            && count($response->json('line_items.data')) === count($payload['line_items'] ?? []), 502);
        if ($data['quantity']) {
            $original = $payload['line_items'][0];
            abort_unless($response->json('line_items.data.0.reversal.original_line_item') === $original['original_line_item']
                && $response->json('line_items.data.0.amount') === $original['amount']
                && $response->json('line_items.data.0.amount_tax') === $original['amount_tax'], 409);
        }
        abort_unless(($response->json('shipping_cost.amount') ?? 0) === -$data['shipping_cents']
            && ($response->json('shipping_cost.amount_tax') ?? 0) === -$data['shipping_tax_cents'], 409);
        DB::transaction(function () use ($checkout, $refund, $response) {
            $locked = Checkout::lockForUpdate()->findOrFail($checkout->id);
            $cart = $locked->provider_cart;
            $cart['tax_reversals'][$refund->uuid] = $response->json('id');
            $locked->update(['provider_cart' => $cart]);
        });
    }
}
