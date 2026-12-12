<?php

namespace App\Console\Commands;

use App\Services\Marketplace\VendorNotices;
use Illuminate\Console\Command;

class MarketplaceVendorReminders extends Command
{
    protected $signature = 'marketplace:vendor-reminders';

    protected $description = 'Review expiring booth holds and send only organizer-enabled reminders.';

    public function handle(VendorNotices $notices): int
    {
        $notices->run();

        return self::SUCCESS;
    }
}
