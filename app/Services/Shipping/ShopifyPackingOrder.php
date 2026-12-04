<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\CommerceExternalRecord;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Services\Commerce\CommerceImportService;
use App\Services\Shopify\ShopifyClient;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

/** Shopify purchased lines retain their own identity; production splits and substitutions stay separate. */
final class ShopifyPackingOrder
{
    public function read(Tenant $tenant, Order $order): array
    {
        $legacy = $order->tenant_id === null;
        abort_unless($legacy || (int) $order->tenant_id === (int) $tenant->id, 404);
        $id = (string) $order->shopify_order_id;
        $key = $order->shopify_store_key ?: ($order->shopify_store ?: match ($order->source) {
            'shopify_retail' => 'retail', 'shopify_wholesale' => 'wholesale', default => null,
        });
        $column = ! $order->shopify_store_key && str_ends_with((string) $key, '.myshopify.com') ? 'shop_domain' : 'store_key';
        $stores = ShopifyStore::forTenant($tenant)->where($column, $key)->limit(2)->get();
        $store = filled($key) && $stores->count() === 1 ? $stores->first() : null;
        $domain = strtolower((string) $store?->shop_domain);
        $identity = preg_match('/^[1-9][0-9]*$/D', $id) && preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $domain);
        $url = $identity ? 'https://'.$domain.'/admin/orders/'.$id : null;
        $payload = null;
        $live = false;
        $snapshotAt = null;
        if ($url) {
            try {
                if (filled($store->access_token)) {
                    $client = new ShopifyClient($domain, $store->access_token, config('services.shopify.api_version') ?: '2026-01');
                    $payload = $client->getOrderById($id, ['id', 'name', 'updated_at', 'created_at', 'cancelled_at',
                        'financial_status', 'fulfillment_status', 'line_items', 'fulfillments', 'shipping_lines']);
                    $live = $payload !== null;
                }
            } catch (ConnectionException|DecryptException) {
                // A read can be retried from the verified source order.
            }
            if (! $legacy && ! $live && app(CommerceImportService::class)->enabledFor($tenant)
                && app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'managed_website')) {
                $retained = CommerceExternalRecord::where('tenant_id', $tenant->id)->where('resource_type', 'orders')
                    ->whereIn('external_id', [$id, 'gid://shopify/Order/'.$id])->whereNull('archived_at')
                    ->whereHas('source', fn ($q) => $q->where('tenant_id', $tenant->id)->where('provider', 'shopify')
                        ->where('external_account_id', $domain))->latest('source_updated_at')->latest('id')->first();
                $snapshot = $retained?->snapshot;
                if ($snapshot && in_array((string) ($snapshot['id'] ?? ''), [$id, 'gid://shopify/Order/'.$id], true)) {
                    $payload = $snapshot;
                    $snapshotAt = $retained->source_updated_at?->toDateString() ?? $retained->imported_at?->toDateString();
                }
            }
        }

        // A tenant-less legacy row is a lookup hint only. No local metadata or planning lines may escape.
        abort_if($legacy && ! $live, 404);
        $lines = $this->lines($payload, $live);
        $planning = $legacy ? [] : $order->lines()->orderBy('id')->get()->map(fn ($line) => [
            'title' => $line->raw_title ?: ($line->scent_name ?: 'Production item'), 'variant' => $line->raw_variant ?: $line->size_code,
            'sku' => $line->sku, 'quantity' => (int) ($line->ordered_qty ?? $line->quantity), 'choices' => [],
        ])->all();
        $shipping = $this->shipping($url, $live ? $payload : null);
        $note = match (true) {
            $lines === null => 'Complete purchased lines are unavailable. Open the original Shopify order to check what to pack.',
            ! $live => 'Retained Shopify snapshot'.($snapshotAt ? ' from '.$snapshotAt : '').'. Confirm outstanding quantities in Shopify before packing.',
            default => 'Original Shopify lines. Remaining quantities come from the current order.',
        };
        $status = $live
            ? implode(' · ', array_filter([Str::headline((string) ($payload['financial_status'] ?? '')), filled($payload['cancelled_at'] ?? null) ? 'Cancelled' : $shipping['status']]))
            : 'Current Shopify status unavailable';

        $number = $live ? ($payload['name'] ?? null) : null;
        $date = is_string($payload['created_at'] ?? null) ? substr($payload['created_at'], 0, 10) : null;

        return ['source' => 'Shopify', 'number' => $number ?: ($legacy ? $id : ($order->shopify_name ?: ($order->order_number ?: 'Order'))),
            'status' => $status, 'date' => $date ?: ($legacy ? null : $order->ordered_at?->toDateString()), 'lines' => $lines ?? [], 'lines_note' => $note,
            'planning_lines' => $planning, 'source_shop' => $domain, 'source_url' => $url, 'shipping' => $shipping];
    }

    private function lines(?array $payload, bool $live): ?array
    {
        $lines = $payload['line_items'] ?? null;
        $connection = $payload['lineItems'] ?? null;
        if ($lines === null && is_array($connection) && data_get($connection, 'pageInfo.hasNextPage') === false
            && data_get($connection, 'pageInfo.hasPreviousPage') === false) {
            $lines = $connection['nodes'] ?? null;
            if ($lines === null && is_array($connection['edges'] ?? null)) {
                $lines = array_map(fn ($edge) => $edge['node'] ?? null, $connection['edges']);
            }
        }
        if (! is_array($lines) || ! array_is_list($lines)) {
            return null;
        }
        $rows = [];
        foreach ($lines as $line) {
            if (! is_array($line) || ! preg_match('~^(?:gid://shopify/LineItem/)?([1-9][0-9]*)$~D', (string) ($line['id'] ?? ''), $id) || isset($rows[$id[1]])
                || ! is_string($line['title'] ?? null) || trim($line['title']) === ''
                || ! is_int($line['quantity'] ?? null) || $line['quantity'] < 0) {
                return null;
            }
            $choices = [];
            $properties = $line['properties'] ?? $line['customAttributes'] ?? [];
            foreach (is_array($properties) ? $properties : [] as $key => $choice) {
                $name = is_array($choice) ? ($choice['name'] ?? $choice['key'] ?? null) : $key;
                $value = is_array($choice) ? ($choice['value'] ?? null) : $choice;
                if (is_string($name) && trim($name) !== '' && ! str_starts_with($name, '_') && is_scalar($value) && trim((string) $value) !== '') {
                    $choices[] = ['name' => $name, 'value' => (string) $value];
                }
            }
            $rows[$id[1]] = ['title' => $line['title'], 'variant' => $line['variant_title'] ?? $line['variantTitle'] ?? null, 'sku' => $line['sku'] ?? null,
                'source_product_id' => is_scalar($line['product_id'] ?? null) ? (string) $line['product_id'] : null,
                'source_variant_id' => is_scalar($line['variant_id'] ?? null) ? (string) $line['variant_id'] : null,
                'quantity' => $line['quantity'], 'remaining' => $live && is_int($line['fulfillable_quantity'] ?? null) ? $line['fulfillable_quantity'] : null,
                'requires_shipping' => $line['requires_shipping'] ?? $line['requiresShipping'] ?? null, 'choices' => $choices];
        }

        return array_values($rows);
    }

    private function shipping(?string $url, ?array $source): array
    {
        $services = collect($source['shipping_lines'] ?? [])->pluck('title')->filter()->implode(', ');
        $mode = match (true) {
            (bool) preg_match('/\b(freight|ltl)\b/i', $services) => 'freight',
            (bool) preg_match('/\b(pick[ -]?up|collect(?:ion)?)\b/i', $services) => 'pickup',
            (bool) preg_match('/\blocal delivery\b/i', $services) => 'local_delivery',
            (bool) preg_match('/\b(parcel|ground|usps|ups|fedex|mail|standard shipping)\b/i', $services) => 'parcel',
            default => 'unknown',
        };
        $state = $source === null ? 'Shipping status unavailable' : (filled($source['cancelled_at'] ?? null) ? 'Cancelled' :
            (array_key_exists('fulfillment_status', $source) ? Str::headline($source['fulfillment_status'] ?: 'unfulfilled') : 'Fulfillment status unavailable'));
        $tracking = collect($source['fulfillments'] ?? [])->reject(fn ($f) => in_array($f['status'] ?? '', ['cancelled', 'failure', 'error'], true))
            ->flatMap(fn ($f) => $f['tracking_numbers'] ?? array_filter([$f['tracking_number'] ?? null]))->unique()->implode(', ');
        $note = match ($mode) {
            'freight' => 'Use the freight booking and carrier paperwork recorded with the original order.',
            'pickup', 'local_delivery' => 'Open the original Shopify order for handoff instructions.',
            default => 'Open the original Shopify order. For a purchased label, choose Print label and confirm the printer and paper.',
        };
        if ($services !== '') {
            $note = $services.'. '.$note;
        }

        return ['mode' => $mode, 'status' => $state, 'tracking' => $tracking ?: null,
            'action' => $url ? ['label' => 'Open shipping in Shopify', 'url' => $url] : null, 'labels' => [],
            'note' => $note];
    }
}
