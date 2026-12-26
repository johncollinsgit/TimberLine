<?php

namespace App\Console\Commands;

use App\Models\Marketplace\SquarespaceStore;
use App\Services\Marketplace\SquarespaceConnection;
use App\Services\Marketplace\SquarespaceStock;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SyncMarketplaceSquarespace extends Command
{
    protected $signature = 'marketplace:sync-squarespace {--recover-only : Retry interrupted stock operations without scanning catalogs}';

    protected $description = 'Recover Squarespace stock changes and refresh counts for linked products';

    public function handle(SquarespaceConnection $connection, SquarespaceStock $stock): int
    {
        if (! $connection->ready()) {
            $this->info('Squarespace sync is off.');

            return self::SUCCESS;
        }

        // Recovery also runs when checkout is closed. A paused storefront may still owe units back.
        $issues = $stock->recover();
        if (! $this->option('recover-only')) {
            foreach (SquarespaceStore::where('status', 'connected')->lazyById(50) as $store) {
                try {
                    // Keep the offline grant valid even before the maker picks their first product.
                    if (! $store->refresh_token_expires_at?->gt(now()->addDay())) {
                        $connection->api($store);
                    }
                    $stock->refresh($store);
                } catch (ConnectionException|HttpExceptionInterface|ValidationException $e) {
                    $this->warn('Check Squarespace connection #'.$store->id.'.');
                    $issues++;
                }
            }
        }
        if ($issues > 0) {
            $this->error("Squarespace stock issues requiring attention: {$issues}");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
