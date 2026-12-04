<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Tenant;
use App\Services\Shipping\RecordedPackingRates;
use App\Services\Shipping\ShopifyPackingOrder;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use JsonException;

final class RecordPackingRates extends Command
{
    protected $signature = 'shipping:record-packing-rates {tenant : Workspace slug} {order : Local order ID} {shop : Expected Shopify store domain} {external : Expected Shopify order ID}';

    protected $description = 'Attach a dated comparison from JSON on stdin to a verified Shopify order';

    public function handle(RecordedPackingRates $records, ShopifyPackingOrder $packing): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->firstOrFail();
        $order = Order::where('tenant_id', $tenant->id)->where('shopify_order_id', $this->argument('external'))->findOrFail($this->argument('order'));
        $domain = $packing->read($tenant, $order)['source_shop'];
        if (! $domain || $domain !== $this->argument('shop')) {
            $this->error('The source store does not match the requested order.');

            return self::INVALID;
        }
        try {
            $input = json_decode(stream_get_contents(STDIN, 65537), true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($input)) {
                throw new JsonException('Expected comparison object.');
            }
            $records->save($tenant, $order, $domain, $input);
        } catch (JsonException|ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }
        $this->info('Dated packing comparison saved.');

        return self::SUCCESS;
    }
}
