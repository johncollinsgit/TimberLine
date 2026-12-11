<?php

namespace App\Jobs;

use App\Services\Marketplace\MarketChangeAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifySavedMarketChange implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $marketId) {}

    public function handle(MarketChangeAlerts $alerts): void
    {
        $alerts->run($this->marketId);
    }
}
