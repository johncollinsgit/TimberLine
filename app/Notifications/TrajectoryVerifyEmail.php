<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class TrajectoryVerifyEmail extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('trajectory.verify', now()->addMinutes((int) config('auth.verification.expire', 60)), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return (new MailMessage)
            ->subject('Verify your Trajectory email')
            ->line('Verify this email to open your private Trajectory plan.')
            ->action('Verify email', $url)
            ->line('If you did not request this, you can ignore this email.');
    }
}
