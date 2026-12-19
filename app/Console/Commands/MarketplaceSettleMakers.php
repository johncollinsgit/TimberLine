<?php

namespace App\Console\Commands;

use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use Illuminate\Console\Command;

class MarketplaceSettleMakers extends Command
{
    protected $signature = 'marketplace:settle-makers';

    protected $description = 'Transfer eligible weekly earnings to enrolled Markets & Makers sellers';

    public function handle(MarketplaceMakerSettlements $settlements): int
    {
        if (! $settlements->enabled()) {
            $this->info('Automatic maker transfers are off.');

            return self::SUCCESS;
        }
        $transferred = 0;
        $failed = 0;
        $unpaid = LedgerEntry::whereNull('statement_id')->whereNotNull('eligible_at')->select('maker_id');
        foreach (Maker::where('status', 'approved')->whereIn('id', $unpaid)->lazyById() as $maker) {
            try {
                if ($settlements->settle($maker->id)) {
                    $transferred++;
                }
            } catch (\Throwable) {
                $failed++;
                $this->error("Maker {$maker->id} needs transfer review. Check the original operation before paying.");
            }
        }
        $this->line("Transfers confirmed: {$transferred}. Review required: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
