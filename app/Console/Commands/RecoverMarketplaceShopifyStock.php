<?php

namespace App\Console\Commands;

use App\Services\Marketplace\ShopifyStudioReservations;
use Illuminate\Console\Command;

final class RecoverMarketplaceShopifyStock extends Command
{
    protected $signature = 'marketplace:recover-shopify-stock';

    protected $description = 'Reconcile interrupted studio stock adjustments and return canceled units even while new sales are paused';

    public function handle(ShopifyStudioReservations $reservations): int
    {
        if ($reservations->recover()) {
            $this->error('Shopify stock needs reconciliation. Review the original adjustments before changing inventory.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
