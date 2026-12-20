<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Operation;
use App\Services\Marketplace\OrderUpdateEmails;
use Illuminate\Console\Command;

class DispatchMarketplaceOrderEmails extends Command
{
    protected $signature = 'marketplace:order-emails {--limit=50 : Maximum pending order emails to process}';

    protected $description = 'Send enabled Markets and Makers transactional order emails once';

    public function handle(OrderUpdateEmails $emails): int
    {
        if (! $emails->enabled()) {
            $this->info('Order emails are paused.');

            return self::SUCCESS;
        }
        $count = $emails->run((int) $this->option('limit'));
        $review = Operation::where('kind', OrderUpdateEmails::KIND)->whereIn('status', ['held', 'sending', 'unknown', 'suppressed'])->count();
        $this->info($count.' emails accepted. '.$review.' attempts require delivery review.');

        return $review ? self::FAILURE : self::SUCCESS;
    }
}
