<?php

namespace App\Mail;

use App\Services\Marketplace\MakerWelcome;
use App\Services\Marketplace\MarketplaceMailBrand;
use App\Services\Marketplace\OrganizerInvites;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use InvalidArgumentException;

/** General signup only. Never grants membership or claims an existing listing. */
final class MarketplaceSignupInvitation extends Mailable
{
    public function __construct(private readonly string $role)
    {
        if (! in_array($role, ['maker', 'organizer'], true)) {
            throw new InvalidArgumentException('Choose a maker or organizer invitation.');
        }
    }

    public function envelope(): Envelope
    {
        $brand = MarketplaceMailBrand::name();
        $support = config('marketplace-mail.order_reply_to');

        return new Envelope(
            from: new Address(config('marketplace-mail.signin_from_address') ?: config('mail.from.address'), $brand),
            replyTo: $support ? [new Address($support, $brand)] : [],
            subject: ($this->role === 'maker' ? 'Start your maker page on ' : 'Set up your market on ').$brand,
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
        $maker = $this->role === 'maker';
        $site = 'https://'.config('marketplace.host');
        $welcome = MakerWelcome::clip();

        return new Content(
            view: 'emails.marketplace-signup-invitation',
            text: 'emails.marketplace-signup-invitation-text',
            with: [
                'eyebrow' => $maker ? 'MAKER INVITATION' : 'ORGANIZER INVITATION',
                'title' => $maker ? 'Meet shoppers between Saturdays' : 'Bring your market together',
                'intro' => $maker
                    ? 'Add a product photo or import from Shopify. After approval, shoppers can find your work and see where you’ll be next.'
                    : 'Claim your market or add a new date. After approval, invite makers, review applications and assign booths in one place.',
                'action' => $maker ? 'Start my maker page' : 'Set up my market',
                'joinUrl' => $site.route('marketplace.public.join.path', [
                    'path' => $this->role, 'via' => $maker ? 'invite' : OrganizerInvites::LINK['via'],
                ], false),
                'welcomeUrl' => $welcome ? MakerWelcome::link($welcome) : null,
                'helpUrl' => $site.route('marketplace.public.help', [], false),
            ],
        );
    }
}
