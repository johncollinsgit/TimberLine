<?php

namespace App\Notifications\Dance;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

class DanceStudioRegistrationUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public readonly int $count, public readonly bool $cancelled = false)
    {
        $this->afterCommit();
    }

    public static function notifyStudio(int $count, bool $cancelled = false): void
    {
        foreach (config('dance.studio_notification_emails') as $email) {
            Notifications::route('mail', $email)->notify(new self($count, $cancelled));
        }
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $summary = $this->cancelled
            ? 'A family cancelled a class request.'
            : 'A family submitted '.$this->count.' '.($this->count === 1 ? 'class request.' : 'class requests.');

        return (new MailMessage)
            ->subject('Tina Collins Dance & Sign · Registration update')
            ->greeting($summary)
            ->line('Sign in to your studio roster to see the class and family details.')
            ->action('Open studio roster', route('dance.studio'))
            ->salutation('Tina Collins Dance & Sign');
    }
}
