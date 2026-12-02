<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Str;

class PublicBudVisitorMail extends Mailable
{
    public function __construct(public string $actionUrl, public array $highlights = [], public ?string $nextStep = null) {}

    public static function summary(array $payload): self
    {
        $highlights = [];
        $question = null;
        foreach ($payload['transcript'] as $message) {
            if ($message['role'] === 'user') {
                $question = $message['text'];
            } elseif ($question !== null) {
                $highlights[mb_strtolower($question)] = [
                    'question' => Str::limit($question, 150),
                    'answer' => Str::limit($message['text'], 330),
                ];
                $question = null;
            }
        }

        return new self(
            url('/'),
            array_values(array_slice($highlights, -4)),
            isset($payload['bud_follow_up']) ? Str::limit($payload['bud_follow_up'], 220) : null,
        );
    }

    public function build(): self
    {
        return $this->subject($this->highlights === [] ? 'Confirm your email for Everbranch Bud' : 'Your conversation recap from Everbranch')
            ->view('emails.public-bud-visitor');
    }
}
