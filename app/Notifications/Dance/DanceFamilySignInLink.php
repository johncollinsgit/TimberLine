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
            ->greeting('Sign in to your family portal')
            ->line('Use this link to register dancers and see your family’s requests. It expires in 20 minutes and can be used once.')
            ->action('Open family sign-in', $this->url)
            ->line('If you did not request this link, you can ignore this email.')
            ->salutation('Tina Collins Dance & Sign');
    }
}
