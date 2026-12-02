<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class WatershedMail extends Mailable
{
    private const PLACEMENT_NOTICE = 'After the first two weeks of classes, we’ll contact you if your child’s teachers determine that a different class would be a better fit.';

    public function __construct(
        public string $heading,
        public string $messageText,
        public ?string $code = null,
        public ?string $link = null,
        private bool $includePlacementNotice = false,
    ) {}

    public function build(): self
    {
        return $this->from((string) config('mail.from.address'), 'The Watershed')
            ->subject($this->heading)
            ->view('emails.watershed.message')
            ->text('emails.watershed.message-text')
            ->with([
                'link' => $this->link ?? config('watershed.origin').'/register',
                'placementNotice' => $this->includePlacementNotice ? self::PLACEMENT_NOTICE : null,
            ]);
    }
}
