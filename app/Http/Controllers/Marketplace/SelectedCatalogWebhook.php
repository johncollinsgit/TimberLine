<?php

namespace App\Http\Controllers\Marketplace;

use App\Jobs\RefreshMarketplaceChannelVariant;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Operation;
use App\Models\ShopifyStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class SelectedCatalogWebhook
{
    public function __invoke(Request $request)
    {
        $raw = $request->getContent();
        abort_if(strlen($raw) > 4000000, 413);
        $domain = (string) $request->header('X-Shopify-Shop-Domain');
        $store = ShopifyStore::where('shop_domain', $domain)->where('store_role', 'retail')
            ->whereNotNull('tenant_id')->whereNotNull('installed_at')->firstOrFail();
        $secret = config('services.shopify.stores.'.$store->store_key.'.client_secret');
        abort_unless(is_string($secret) && $secret !== '' && hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), (string) $request->header('X-Shopify-Hmac-Sha256')), 401);
        $eventId = (string) $request->header('X-Shopify-Event-Id', $request->header('X-Shopify-Webhook-Id'));
        $topic = (string) $request->header('X-Shopify-Topic');
        $inventory = in_array($topic, ['inventory_levels/update', 'inventory_levels/connect', 'inventory_levels/disconnect'], true);
        abort_unless(Str::isUuid($eventId) && ($inventory || in_array($topic, ['products/update', 'products/delete'], true)), 400);
        $payload = json_decode($raw, true, 128, JSON_BIGINT_AS_STRING);
        $resource = (string) ($payload[$inventory ? 'inventory_item_id' : 'id'] ?? '');
        abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', $resource), 400);
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:shopify:catalog:'.$store->id.':'.$topic.':'.$eventId)->toString();
        $hash = hash('sha256', $raw);
        DB::transaction(function () use ($store, $domain, $inventory, $resource, $key, $hash, $topic): void {
            $rows = ChannelVariant::where('shopify_store_id', $store->id)->where('shop_domain', $domain)
                ->where($inventory ? 'inventory_item_id' : 'product_id', $resource);
            $event = Operation::where('uuid', $key)->first();
            if (! $event && ! $rows->exists()) {
                return;
            }
            $event ??= Operation::firstOrCreate(['uuid' => $key], ['kind' => 'selected_catalog_event', 'subject_id' => $store->id,
                'status' => 'pending', 'payload' => ['hash' => $hash, 'topic' => $topic]]);
            $event = Operation::lockForUpdate()->findOrFail($event->id);
            abort_unless($event->kind === 'selected_catalog_event' && $event->payload['hash'] === $hash, 409);
            if ($event->status === 'completed') {
                return;
            }
            // Provider events only invalidate. The worker always reads current Shopify data for this exact variant.
            $ids = $rows->pluck('id');
            $rows->update(['checked_at' => null]);
            $event->update(['status' => 'completed']);
            DB::afterCommit(function () use ($ids): void {
                foreach ($ids as $id) {
                    RefreshMarketplaceChannelVariant::dispatch($id);
                }
            });
        });

        return response()->noContent();
    }
}
