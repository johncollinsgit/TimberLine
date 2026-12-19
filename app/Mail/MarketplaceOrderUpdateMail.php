<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class MarketplaceOrderUpdateMail extends Mailable
{
    public function __construct(public readonly string $deliveryId, public readonly array $receipt, public readonly ?string $providerReference = null) {}

    public function heading(): string
    {
        return match ($this->receipt['kind']) {
            'paid' => $this->receipt['maker'] ? 'New order to prepare' : 'Order confirmed',
            'refunded' => 'Refund confirmed',
            'ready' => 'Ready for pickup',
            'collected' => 'Pickup collected',
            'shipped' => 'Your order is on its way',
            'delivered' => 'Package delivered',
        };
    }

    public function summary(): string
    {
        return match ($this->receipt['kind']) {
            'paid' => $this->receipt['maker'] ? 'Payment is confirmed. Prepare your items below.' : 'Payment is confirmed. Your makers will prepare your order.',
            'refunded' => $this->receipt['maker'] ? 'A refund was confirmed. Review your items before packing.' : 'Your refund was confirmed. Your bank determines when it appears in your account.',
            'ready' => 'Open your order for the pickup time, place and private collection code.',
            'collected' => 'Your maker marked this pickup collected.',
            'shipped' => 'Your maker confirmed handoff. Open your order for tracking.',
            'delivered' => 'The carrier marked this package delivered. Open your order for details.',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->receipt['from'], 'Markets & Makers'),
            replyTo: [new Address($this->receipt['reply_to'], 'Markets & Makers')],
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
        return new Content(view: 'emails.marketplace-order-update', text: 'emails.marketplace-order-update-text',
            with: ['heading' => $this->heading(), 'summary' => $this->summary()]);
    }
}
