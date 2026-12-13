<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Operation;
use App\Services\Marketplace\ExternalOrderStores;
use App\Services\Marketplace\MakerStoreHandoff;
use Illuminate\Console\Command;
use Throwable;

class MarketplaceDeliverMakerOrders extends Command
{
    protected $signature = 'marketplace:deliver-maker-orders {--receipt= : A specific handoff UUID} {--remote-order= : Verify an existing provider order after a lost create response}';

    protected $description = 'Reconcile paid maker-store orders and confirmed fulfillment without charging customers';

    public function handle(MakerStoreHandoff $handoff): int
    {
        if ($this->option('remote-order') && ! $this->option('receipt')) {
            $this->error('Supply the original marketplace receipt UUID.');

            return self::INVALID;
        }
        $receipts = Operation::where('kind', ExternalOrderStores::DELIVERY)->whereIn('status', ['queued', 'confirming', 'delivered'])
            ->when($this->option('receipt'), fn ($q, $uuid) => $q->where('uuid', $uuid))->oldest('updated_at')->orderBy('id')->limit(30)->get();
        $failed = 0;
        foreach ($receipts as $receipt) {
            try {
                $handoff->reconcile($receipt, $this->option('remote-order'));
            } catch (Throwable) {
                $failed++;
                $this->warn('The provider has not confirmed handoff '.$receipt->uuid.'. Verify the original connection or remote receipt.');
            } finally {
                $receipt->touch();
            }
        }

        return $failed || ($this->option('receipt') && $receipts->isEmpty()) ? self::FAILURE : self::SUCCESS;
    }
}
