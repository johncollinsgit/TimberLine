<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Marketplace\ShopifyLocationStock;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MarketplaceShopifyStock extends Command
{
    protected $signature = 'marketplace:shopify-stock {maker : Approved maker slug} {listing : Pending native listing slug}
        {location : Shopify location number} {--owner= : Verified workspace manager user ID}
        {--bind : Save the verified inventory source without opening sales}
        {--release : Retire the archived Shopify offer before a separate native opening count}';

    protected $description = 'Check a Shopify location against a reviewed marketplace option (read-only by default)';

    public function handle(ShopifyLocationStock $stock): int
    {
        if (! ctype_digit((string) $this->option('owner')) || ($this->option('bind') && $this->option('release'))) {
            $this->error('Supply a workspace manager ID and choose at most one action.');

            return self::INVALID;
        }
        try {
            $result = $stock->review(User::findOrFail($this->option('owner')), $this->argument('maker'), $this->argument('listing'),
                $this->argument('location'), $this->option('bind') ? 'bind' : ($this->option('release') ? 'release' : 'preview'));
        } catch (ModelNotFoundException|ConnectionException|ValidationException|HttpExceptionInterface $e) {
            $this->error($e instanceof HttpExceptionInterface && $e->getMessage() ? $e->getMessage() : 'Could not verify owner, draft or live stock. Nothing changed.');

            return self::FAILURE;
        }
        $source = $result['binding'];
        $this->info("{$result['status']} | {$source['domain']} | product {$source['product']} | variant {$source['variant']} | inventory item {$source['inventory']} | {$source['location']} | available {$result['quantity']}");
        $this->line('No inventory moved. Checkout and seller approvals are unchanged.');

        return self::SUCCESS;
    }
}
