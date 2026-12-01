<?php

namespace App\Mail;

use App\Models\ModernForestryFundraiserInvoicePackage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ModernForestryFundraiserDraftReviewMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public ModernForestryFundraiserInvoicePackage $package,
        public string $draftUrl
    ) {}

    public function build(): self
    {
        return $this->subject('Review QuickBooks draft '.$this->package->package_reference)
            ->view('emails.fundraiser-draft-review');
    }
}
