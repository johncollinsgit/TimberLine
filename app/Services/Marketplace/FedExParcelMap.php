<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Order;
use App\Services\ManagedWebsite\WebsiteShippingPolicyService;
use Illuminate\Validation\ValidationException;

/** Read the checkout's existing carrier map. Shipping never updates a payment snapshot. */
final class FedExParcelMap
{
    public const PO_BOX = '/\b(?:P\.?\s*O\.?|Post\s+Office)\s*Box\b/i';

    public static function cents(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^(\d{1,5})(?:\.(\d{1,2})0*)?$/D', $value, $parts)) {
            return null;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function domestic(array $address, bool $allowPoBox = false): bool
    {
        return ($address['country'] ?? '') === 'US' && in_array($address['state'] ?? '', WebsiteShippingPolicyService::STATES, true)
            && filled($address['name'] ?? null) && filled($address['city'] ?? null) && filled($address['street1'] ?? null)
            && ($allowPoBox || ! preg_match(self::PO_BOX, $address['street1'].' '.($address['street2'] ?? '')))
            && preg_match('/^\d{5}(-\d{4})?$/D', $address['zip'] ?? '');
    }

    private static function requireMatch(bool $ok): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['shipping' => 'The shipping plan no longer matches this order. Review the final packages before shipping.']);
        }
    }

    /** A delivery group has one destination and speed but separate quantities and costs per maker. */
    public static function summarize(array $carrier): array
    {
        $parcels = $carrier['parcels'] ?? [];
        self::requireMatch(is_array($parcels) && count($parcels) >= 1 && count($parcels) <= 12
            && self::domestic($carrier['destination'] ?? [], allowPoBox: true) && filled($carrier['account'] ?? null));
        $items = $costs = $shipments = $origins = [];
        $speed = null;
        foreach ($parcels as $box) {
            $id = $box['maker_id'] ?? null;
            $shipment = $box['shipment_id'] ?? '';
            $transport = MarketplaceCarrier::tryFrom($box['carrier'] ?? 'FedEx');
            $kind = $transport?->speed($box['service'] ?? '');
            self::requireMatch(is_int($id) && $id > 0 && $kind && (! $speed || $kind === $speed)
                && preg_match('/^shp_[A-Za-z0-9]+$/D', $shipment) && ! isset($shipments[$shipment])
                && preg_match('/^rate_[A-Za-z0-9]+$/D', $box['rate_id'] ?? '')
                && is_int($box['cents'] ?? null) && $box['cents'] > 0
                && is_array($box['items'] ?? null) && $box['items'] !== []
                && self::domestic($box['origin'] ?? []) && self::domestic($box['return'] ?? [])
                && self::domestic($carrier['destination'], allowPoBox: $transport === MarketplaceCarrier::Usps)
                && filled($transport->frozenAccount($carrier, $box))
                && ($transport !== MarketplaceCarrier::Usps || preg_match('/^[a-f0-9]{64}$/D', $box['address_hash'] ?? ''))
                && MakerShippingSetup::validParcel($box['parcel'] ?? [], $transport, $box['service']));
            $speed = $kind;
            $shipments[$shipment] = $box;
            $addresses = [$box['origin'], $box['return'], $transport->value, $transport->frozenAccount($carrier, $box)];
            $origins[$id] ??= $addresses;
            self::requireMatch($origins[$id] === $addresses);
            $costs[$id] = ($costs[$id] ?? 0) + $box['cents'];
            foreach ($box['items'] as $listing => $count) {
                self::requireMatch(is_int($listing) && $listing > 0 && is_int($count) && $count > 0);
                $items[$id][$listing] = ($items[$id][$listing] ?? 0) + $count;
            }
        }

        return compact('speed', 'items', 'costs', 'shipments', 'origins');
    }

    /** Compare each retained shipment with the immutable plans saved by the card window. */
    private static function checkReduction(array $carrier, array $map, array $prior): void
    {
        $before = self::summarize($prior);
        self::requireMatch($carrier['account'] === $prior['account'] && $carrier['destination'] === $prior['destination']
            && $map['speed'] === $before['speed']);
        foreach ($map['items'] as $maker => $items) {
            self::requireMatch($map['origins'][$maker] === ($before['origins'][$maker] ?? null));
            foreach ($items as $listing => $count) {
                self::requireMatch($count <= ($before['items'][$maker][$listing] ?? 0));
            }
        }
        foreach ($map['shipments'] as $id => $box) {
            $maker = $box['maker_id'];
            $unchanged = $map['items'][$maker] == $before['items'][$maker];
            self::requireMatch($unchanged ? ($before['shipments'][$id] ?? null) === $box : ! isset($before['shipments'][$id]));
        }
    }

    public static function validateReduction(array $prior, array $carrier): void
    {
        self::checkReduction($carrier, self::summarize($carrier), $prior);
    }

    /** Compare original captured quantities here. Remaining quantities after refunds are checked per maker. */
    public static function captured(Order $order): bool
    {
        $checkout = $order->checkout;
        if (! $checkout || $checkout->status !== 'paid' || ! $checkout->paid_at || ! $checkout->provider_payment_ref || ! $order->shipping_allocated_at
            || $order->status !== 'paid' || $order->currency !== 'USD' || $order->group_key !== 'shipping'
            || $checkout->group_key !== 'shipping' || $checkout->provider !== $order->provider
            || ! in_array($order->provider, ['stripe', 'paypal'], true)
            || ($checkout->provider_order_gid && $checkout->provider_order_gid !== $order->provider_order_gid)) {
            return false;
        }

        $snapshot = $checkout->snapshot;
        if (! is_array($snapshot['lines'] ?? null) || ! is_array($snapshot['carrier'] ?? null) || ! is_array($snapshot['shipping_by_maker'] ?? null)) {
            return false;
        }
        try {
            $map = self::summarize($snapshot['carrier']);
            foreach ($checkout->provider_cart['changes'] ?? [] as $change) {
                if ($snapshot['manual_card'] ?? false) {
                    self::checkReduction($snapshot['carrier'], $map, $change['snapshot']['carrier'] ?? []);
                }
            }
        } catch (ValidationException) {
            return false;
        }
        if ($snapshot['manual_card'] ?? false) {
            $cart = $checkout->provider_cart;
            if (($snapshot['card_speed'] ?? null) !== $map['speed'] || $order->provider !== 'stripe'
                || ($cart['payment_intent_id'] ?? null) !== $checkout->provider_payment_ref
                || ($cart['quote']['total'] ?? null) !== $order->total_cents
                || ($cart['tax_record']['total'] ?? null) !== $order->total_cents
                || ($cart['tax_record']['tax'] ?? null) !== $order->tax_cents) {
                return false;
            }
        }
        $remaining = $map['items'];
        $original = [];
        foreach ($snapshot['lines'] ?? [] as $row) {
            if (! isset($row['maker_id'], $row['listing_id'], $row['quantity'])) {
                return false;
            }
            $maker = $row['maker_id'];
            $listing = $row['listing_id'];
            if (isset($original[$maker][$listing]) || ($remaining[$maker][$listing] ?? null) !== $row['quantity']) {
                return false;
            }
            $original[$maker][$listing] = $row['quantity'];
        }
        $allocated = [];
        foreach ($order->lines()->get() as $line) {
            if (($original[$line->maker_id][$line->listing_id] ?? null) !== $line->quantity
                || $line->refunded_quantity < 0 || $line->refunded_quantity > $line->quantity) {
                return false;
            }
            $allocated[$line->maker_id] = ($allocated[$line->maker_id] ?? 0) + $line->shipping_credit_cents;
            unset($remaining[$line->maker_id][$line->listing_id], $original[$line->maker_id][$line->listing_id]);
        }
        $credits = $snapshot['shipping_by_maker'];
        $subsidy = $snapshot['shipping_subsidy_cents'] ?? 0;
        ksort($credits);
        ksort($allocated);
        ksort($map['costs']);

        return ! array_filter($remaining) && ! array_filter($original) && $credits === $map['costs'] && $allocated === $credits
            && $subsidy === $order->shipping_subsidy_cents
            && ($snapshot['shipping_cents'] ?? null) === $order->shipping_cents
            && ($subsidy === 0 || ($order->shipping_cents === 0 && $subsidy > 0 && ! empty($snapshot['shipping_subsidy_actor'])))
            && array_sum($credits) === $order->shipping_cents + $subsidy;
    }
}
