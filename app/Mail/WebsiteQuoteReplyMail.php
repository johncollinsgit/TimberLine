<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class WebsiteQuoteReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $subjectLine, public readonly string $reply, private readonly ?string $messageId = null, private readonly ?string $inReplyTo = null) {}

    public function headers(): Headers
    {
        return new Headers(messageId: $this->messageId, text: $this->inReplyTo ? ['In-Reply-To' => $this->inReplyTo] : []);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.website-quote-reply', text: 'emails.website-quote-reply-text');
    }
}
