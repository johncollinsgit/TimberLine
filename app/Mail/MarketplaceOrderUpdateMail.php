<?php

namespace App\Mail;

use App\Services\Marketplace\MarketCloseout;
use App\Services\Marketplace\MarketplaceMailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

class MarketplaceOrderUpdateMail extends Mailable
{
    public function __construct(public readonly string $deliveryId, public readonly array $receipt, public readonly ?string $providerReference = null) {}

    public function heading(): string
    {
        return match ($this->receipt['kind']) {
            'paid' => match ($this->receipt['delivery'] ?? null) {
                'pickup' => $this->receipt['maker'] ? 'New order for pickup' : 'Pickup order confirmed',
                'shipping' => $this->receipt['maker'] ? 'New order to ship' : 'Shipping order confirmed',
                default => $this->receipt['maker'] ? 'New order to prepare' : 'Order confirmed',
            },
            'refunded' => 'Refund confirmed',
            'ready' => 'Ready for pickup',
            'pickup_reminder' => 'Market pickup reminder',
            'booth' => 'Pickup booth update',
            'collected' => 'Pickup collected',
            'shipped' => 'Your order is on its way',
            'delivered' => 'Package delivered',
        };
    }

    public function summary(): string
    {
        return match ($this->receipt['kind']) {
            'paid' => $this->receipt['maker'] ? 'Payment received. Check the order before packing.' : match ($this->receipt['delivery'] ?? null) {
                'pickup' => isset($this->receipt['pickup_place']['when'])
                    ? 'Check your order for the latest booth details.'
                    : 'Wait for your ready notice before you go.',
                'shipping' => 'Track your package once it ships.',
                default => 'Thank you for supporting local makers.',
            },
            'refunded' => $this->receipt['maker'] ? 'Check the refund before packing this order.' : 'Your bank determines when the refund appears.',
            'pickup_reminder' => $this->receipt['pickup']['name'].' · '.$this->receipt['pickup']['when'].' · '.$this->receipt['pickup']['address'],
            'ready' => isset($this->receipt['pickup_place']) ? 'Open your order for the pickup code.' : 'Open your order for the location, time and pickup code.',
            'booth' => 'The organizer updated your maker’s booth. Check your order for current directions.',
            'collected' => 'Your maker marked this pickup collected.',
            'shipped' => 'Your maker handed the package to the carrier. Open your order for tracking.',
            'delivered' => 'The carrier marked this package as delivered.',
        };
    }

    /** Format only the frozen, recipient-scoped snapshot. Older deliveries have no price or photo. */
    public static function itemDetails(array $item): array
    {
        $quantity = $item['quantity'] ?? null;
        $product = $quantity === null || $quantity > 0;
        $unit = $item['unit_price_cents'] ?? null;
        $total = $item['line_total_cents'] ?? null;
        $photo = $item['image_url'] ?? null;
        $hasPhoto = $product && is_string($photo) && str_starts_with($photo, 'https://')
            && filter_var($photo, FILTER_VALIDATE_URL) && parse_url($photo, PHP_URL_USER) === null;
        $url = $item['url'] ?? null;
        $hasLink = $product && is_string($url) && str_starts_with($url, 'https://')
            && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_HOST) === config('marketplace.host')
            && parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PORT) === null
            && parse_url($url, PHP_URL_QUERY) === null && parse_url($url, PHP_URL_FRAGMENT) === null
            && preg_match('~\A/(?:products|shop/goods/[\w-]+)/[\w-]+\z~', parse_url($url, PHP_URL_PATH) ?? '');
        $unitLabel = $product && is_int($unit) && ($quantity > 1 || $total === null)
            ? (($item['price_is_from'] ?? false) ? 'From ' : '').MarketCloseout::money($unit)
            : null;

        return [
            'title' => Str::squish($item['title'] ?? '') ?: 'Order item',
            'maker' => Str::squish($item['maker'] ?? ''),
            'image' => $hasPhoto ? $photo : null,
            'url' => $hasLink ? $url : null,
            'quantity' => $quantity,
            'unit' => $unitLabel,
            'total' => $quantity > 0 && is_int($total) ? MarketCloseout::money($total) : null,
        ];
    }

    /** Show only charges supported by the buyer's original receipt. */
    private function charges(): array
    {
        $breakdown = $this->receipt['breakdown'] ?? null;
        if ($this->receipt['kind'] !== 'paid' || $this->receipt['maker'] || ! is_array($breakdown)) {
            return [];
        }
        $subtotal = $breakdown['subtotal_cents'] ?? null;
        $shipping = $breakdown['shipping_cents'] ?? null;
        $tax = $breakdown['tax_cents'] ?? null;
        if (! is_int($subtotal) || ! is_int($shipping) || ! is_int($tax)
            || min($subtotal, $shipping, $tax) < 0
            || $subtotal + $shipping + $tax !== ($this->receipt['amount_cents'] ?? null)) {
            return [];
        }

        return array_map(MarketCloseout::money(...), array_filter(['Shipping' => $shipping, 'Sales tax' => $tax]));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->receipt['from'], MarketplaceMailBrand::name()),
            replyTo: [new Address($this->receipt['reply_to'], MarketplaceMailBrand::name())],
            subject: $this->heading().' · '.$this->receipt['number'],
        );
    }

    public function headers(): Headers
    {
        return new Headers(messageId: $this->deliveryId.'@'.$this->receipt['host'], text: [
            'X-SMTPAPI' => json_encode([
                'unique_args' => [\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::ARGUMENT => $this->providerReference ?? $this->deliveryId],
                'filters' => ['clicktrack' => ['settings' => ['enable' => 0, 'enable_text' => false]],
                    'opentrack' => ['settings' => ['enable' => 0]]],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public function content(): Content
    {
        $maker = (bool) $this->receipt['maker'];
        $amount = $this->receipt['amount_cents'] ?? null;

        return new Content(view: MarketplaceMailBrand::preview() ? 'emails.basket-order-update' : 'emails.marketplace-order-update', text: 'emails.marketplace-order-update-text',
            with: [
                'heading' => $this->heading(),
                'summary' => $this->summary(),
                'action' => $maker ? 'Open Maker orders' : match ($this->receipt['kind']) {
                    'booth', 'pickup_reminder' => 'View pickup directions',
                    'paid' => ($this->receipt['delivery'] ?? null) === 'pickup' ? 'View pickup details' : 'View your order',
                    default => 'View your order',
                },
                'charges' => $this->charges(),
                'amountLabel' => $this->receipt['kind'] === 'refunded' ? 'Refund' : 'Total paid',
                'amount' => ! $maker && is_int($amount) ? MarketCloseout::money($amount).' '.$this->receipt['currency'] : null,
            ]);
    }
}
