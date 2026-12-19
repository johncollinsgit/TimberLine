<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceMakerSettlements;
use App\Services\Marketplace\MarketplacePayoutReconciliation;
use App\Services\Marketplace\MarketplaceStripePlatform;
use Illuminate\Console\Command;

class MarketplaceReconcileMakerPayouts extends Command
{
    protected $signature = 'marketplace:reconcile-maker-payouts';

    protected $description = 'Check existing maker transfers and bank deposits without sending money';

    public function handle(MarketplaceStripePlatform $platform, MarketplacePayoutReconciliation $reconciliation): int
    {
        if (! $platform->enabled()) {
            return self::SUCCESS;
        }
        $failed = 0;
        try {
            app(MakerStripeOnboarding::class)->refreshPending();
        } catch (\Throwable) {
            $this->error('Unable to refresh all pending maker accounts.');
            $failed++;
        }
        // A late bank return can follow an initially successful automatic payout.
        $attempts = Operation::where('kind', MarketplaceMakerSettlements::KIND)
            ->where(fn ($query) => $query->whereIn('status', ['sending', 'transferred', 'failed'])
                ->orWhere(fn ($paid) => $paid->where('status', 'deposited')->where('updated_at', '>=', now()->subDays(14))));
        foreach ($attempts->lazyById() as $attempt) {
            try {
                $reconciliation->reconcile($attempt);
                if ($attempt->fresh()->status === 'failed') {
                    $failed++;
                    $this->error("Bank payout failed for statement {$attempt->subject_id}. Review the connected account.");
                }
            } catch (\Throwable) {
                $failed++;
                $this->error("Check the original Stripe transfer for statement {$attempt->subject_id}.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
