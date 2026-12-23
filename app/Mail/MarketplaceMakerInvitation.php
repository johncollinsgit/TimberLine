<?php

namespace App\Mail;

use App\Services\Marketplace\MakerWelcome;
use App\Services\Marketplace\MarketplaceMailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

final class MarketplaceMakerInvitation extends Mailable
{
    public function __construct(public readonly string $business, public readonly string $claimUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('marketplace-mail.signin_from_address') ?: config('mail.from.address'), MarketplaceMailBrand::name()),
            subject: 'Your invitation to join '.MarketplaceMailBrand::name());
    }

    public function headers(): Headers
    {
        return new Headers(text: ['X-SMTPAPI' => json_encode(['filters' => ['clicktrack' => ['settings' => ['enable' => 0, 'enable_text' => false]], 'opentrack' => ['settings' => ['enable' => 0]]]], JSON_THROW_ON_ERROR)]);
    }

    public function content(): Content
    {
        $welcome = MakerWelcome::clip();

        return new Content(
            view: MarketplaceMailBrand::preview() ? 'emails.basket-maker-invitation' : 'emails.marketplace-maker-invitation',
            text: 'emails.marketplace-maker-invitation-text',
            with: ['welcomeUrl' => $welcome ? MakerWelcome::link($welcome) : null],
        );
    }
}
