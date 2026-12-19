<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Checkout;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class MarketplaceProcessCards extends Command
{
    protected $signature = 'marketplace:process-cards';

    protected $description = 'Recover marketplace card holds, voids and captures, even while new checkouts are paused';

    public function handle(MarketplaceNativeCheckout $payments): int
    {
        $failed = false;
        foreach (Checkout::where('provider', 'stripe')->where(function ($query) {
            $query->whereIn('status', ['card_cancel', 'card_capture', 'card_pricing'])
                ->orWhere(fn ($q) => $q->where('status', 'card_held')->where('expires_at', '<=', now()))
                ->orWhere(fn ($q) => $q->whereIn('status', ['card_setup', 'card_ready'])->where('updated_at', '<=', now()->subMinute()));
        })->lazyById(100) as $row) {
            try {
                $payments->reconcile($row);
            } catch (Throwable $error) {
                $failed = true;
                Checkout::whereKey($row->id)->whereNotIn('status', ['paid', 'cancelled'])->update(['failure_code' => 'card_reconciliation_required']);
                Log::warning('Marketplace card requires reconciliation', ['checkout' => $row->uuid, 'error' => $error::class]);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
