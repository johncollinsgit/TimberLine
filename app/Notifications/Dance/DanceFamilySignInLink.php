<?php

namespace App\Notifications\Dance;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DanceFamilySignInLink extends Notification
{
    public function __construct(public readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Tina Collins Dance & Sign family sign-in link')
            ->view(['emails.dance.sign-in', 'emails.dance.sign-in-text'], ['url' => $this->url]);
    }
}
