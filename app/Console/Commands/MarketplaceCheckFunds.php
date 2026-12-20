<?php

namespace App\Console\Commands;

use App\Services\Marketplace\MarketplaceCashControl;
use Illuminate\Console\Command;

class MarketplaceCheckFunds extends Command
{
    protected $signature = 'marketplace:check-funds';

    protected $description = 'Verify Stripe cash, refund coverage and maker liabilities without moving money';

    public function handle(MarketplaceCashControl $control): int
    {
        $result = $control->refresh();
        $this->line($result['message']);

        return $result['state'] === 'protected' ? self::SUCCESS : self::FAILURE;
    }
}
