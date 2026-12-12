<?php

namespace App\Console\Commands;

use App\Services\Marketplace\MarketMondays;
use App\Services\Marketplace\MarketplaceEventAlerts;
use Illuminate\Console\Command;

class SendMarketMondays extends Command
{
    protected $signature = 'marketplace:market-mondays';

    protected $description = 'Deliver the local Monday roundup to opted-in members when enabled';

    public function handle(MarketMondays $mondays, MarketplaceEventAlerts $alerts): int
    {
        $mondays->deliver($alerts);

        return self::SUCCESS;
    }
}
