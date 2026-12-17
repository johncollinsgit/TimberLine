<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\PaymentEvent;
use App\Models\ShopifyPrivacyWebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ChannelPrivacy
{
    /** A keyed index permits refund matching without storing a readable Shopify order ID in the index. */
    public static function orderReferences(string $gid): array
    {
        $keys = [config('app.key'), ...config('app.previous_keys', [])];
        $references = array_map(static fn (string $key) => 'mm:'.hash_hmac('sha256', 'shopify-channel:'.$gid, $key), $keys);

        // A legacy checkout is upgraded on its next signed reconciliation.
        return [...$references, $gid];
    }

    /** Run daily, leaving one day's margin within the 30-day deadline. */
    public function prune(): void
    {
        $before = now()->subDays(29);
        PaymentEvent::where('provider', MarketplaceHostedShopify::PROVIDER)->where('status', 'processed')
            ->where('processed_at', '<=', $before)->delete();

        $abandoned = fn () => Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)
            ->whereIn('status', ['creating', 'ready', 'expired'])->whereNull('paid_at')->whereNull('provider_order_gid')
            ->whereNull('failure_code')->where('expires_at', '<=', $before)->whereDoesntHave('order');
        $abandoned()->select('id')->chunkById(100, function ($rows) use ($abandoned): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($abandoned, $row): void {
                    $checkout = $abandoned()->lockForUpdate()->find($row->id);
                    $domain = $checkout?->snapshot['domain'] ?? null;
                    if (! $domain || PaymentEvent::where('provider', MarketplaceHostedShopify::PROVIDER)->where('merchant_key', $domain)
                        ->where('status', '!=', 'processed')->exists()) {
                        return;
                    }
                    $checkout->delete();
                });
            }
        });

        // Human review is required for open cases and legal holds. Never silently close a request.
        $open = ShopifyPrivacyWebhookEvent::where('payload_summary->app', 'markets-and-makers')->where('action_required', true);
        if ($count = $open->count()) {
            Log::warning('Markets & Makers privacy requests need owner review.', [
                'open' => $count, 'due_within_five_days' => $open->where('created_at', '<=', now()->subDays(25))->count(),
            ]);
        }
    }
}
