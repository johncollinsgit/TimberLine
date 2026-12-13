<?php

namespace App\Jobs;

use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\VendorNotices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverVendorNotice implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $noticeId) {}

    public function handle(VendorNotices $notices, MarketplaceAlertTransport $transport): void
    {
        $notices->deliver($this->noticeId, $transport);
    }
}
