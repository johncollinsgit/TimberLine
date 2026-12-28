<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class MarketplaceMonthlyAdReport extends Mailable
{
    public function __construct(public array $report, public string $url) {}

    public function build(): self
    {
        return $this->subject('Your monthly advertising report')
            ->view('emails.marketplace-monthly-ad-report')
            ->text('emails.marketplace-monthly-ad-report-text');
    }
}
