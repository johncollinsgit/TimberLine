<?php

namespace App\Mail;

use App\Services\Marketplace\MarketplaceMailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class MarketplaceSignInMail extends Mailable
{
    public function __construct(public readonly string $signInUrl, public readonly bool $passwordSetup = false) {}

    public function envelope(): Envelope
    {
        $marketplaceAddress = config('marketplace-mail.signin_from_address');

        return new Envelope(
            from: new Address($marketplaceAddress ?: config('mail.from.address'), MarketplaceMailBrand::name()),
            replyTo: $marketplaceAddress ? [new Address($marketplaceAddress, MarketplaceMailBrand::name())] : [],
            subject: $this->passwordSetup ? 'Set your '.MarketplaceMailBrand::name().' password' : 'Your '.MarketplaceMailBrand::name().' sign-in link',
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['X-SMTPAPI' => json_encode(['filters' => [
            'clicktrack' => ['settings' => ['enable' => 0, 'enable_text' => false]],
            'opentrack' => ['settings' => ['enable' => 0]],
        ]], JSON_THROW_ON_ERROR)]);
    }

    public function content(): Content
    {
        return new Content(view: MarketplaceMailBrand::preview() ? 'emails.basket-sign-in' : 'emails.marketplace-sign-in', text: 'emails.marketplace-sign-in-text');
    }
}
