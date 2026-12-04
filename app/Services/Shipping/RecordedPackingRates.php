<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

final class RecordedPackingRates
{
    /** Associate an operator's dated comparison with a tenant-owned order and verified store. */
    private function path(Tenant $tenant, Order $order, string $domain): ?string
    {
        if (! $tenant->getKey() || (int) $order->tenant_id !== (int) $tenant->getKey()
            || ! in_array($order->source, ['shopify', 'shopify_retail', 'shopify_wholesale'], true)
            || ! preg_match('/^[1-9][0-9]*$/D', (string) $order->shopify_order_id)
            || ! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $domain)) {
            return null;
        }

        return 'packing-rate-records/'.$tenant->getKey().'/'.hash('sha256', $domain.'|'.$order->shopify_order_id).'.json';
    }

    public function save(Tenant $tenant, Order $order, string $domain, array $input): void
    {
        $path = $this->path($tenant, $order, $domain);
        abort_unless($path, 422, 'The Shopify order must belong to the named workspace.');
        $data = Validator::make($input, [
            'recorded_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'before_or_equal:now'],
            'parcel' => ['required', 'array:from_zip,to_zip,length,width,height,weight_lb,ship_date,delivery_type'],
            'parcel.from_zip' => ['required', 'string', 'regex:/^[0-9]{5}$/D'],
            'parcel.to_zip' => ['required', 'string', 'regex:/^[0-9]{5}$/D'],
            'parcel.length' => ['required', 'numeric', 'between:0.01,150'],
            'parcel.width' => ['required', 'numeric', 'between:0.01,150'],
            'parcel.height' => ['required', 'numeric', 'between:0.01,150'],
            'parcel.weight_lb' => ['required', 'numeric', 'between:0.001,150'],
            'parcel.ship_date' => ['required', 'date_format:Y-m-d'],
            'parcel.delivery_type' => ['required', 'in:residential,business,unspecified'],
            'rows' => ['required', 'list', 'array', 'min:1', 'max:120'],
            'rows.*' => ['required', 'array:provider,service,postage_cents,fees_cents,days,eta_date,account_label,account_scope'],
            'rows.*.provider' => ['required', 'in:easypost,shopify,pirate_ship'],
            'rows.*.service' => ['required', 'string', 'max:120'],
            'rows.*.postage_cents' => ['required', 'integer', 'between:0,9999999'],
            'rows.*.fees_cents' => ['nullable', 'integer', 'between:0,9999999'],
            'rows.*.days' => ['nullable', 'integer', 'between:0,365'],
            'rows.*.eta_date' => ['nullable', 'date_format:Y-m-d'],
            'rows.*.account_label' => ['nullable', 'string', 'max:100'],
            'rows.*.account_scope' => ['nullable', 'in:platform,workspace'],
        ])->validate();
        Storage::disk('team_private')->put($path, json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function overlay(array $board, Tenant $tenant, Order $order, string $domain): array
    {
        $path = $this->path($tenant, $order, $domain);
        if (! $path || $board['parcel'] !== null || ! Storage::disk('team_private')->exists($path)) {
            return $board;
        }
        $capture = Storage::disk('team_private')->json($path);
        if (! is_array($capture) || empty($capture['rows'])) {
            return $board;
        }
        $rows = [];
        foreach ($capture['rows'] as $row) {
            $row['total_cents'] = (int) $row['postage_cents'] + (int) ($row['fees_cents'] ?? 0);
            $rows[] = PackingRateGroups::describe($row);
            $board['sources'][$row['provider']] = 'ready';
        }
        usort($rows, fn ($a, $b) => [$a['total_cents'], $a['provider'], $a['service']] <=> [$b['total_cents'], $b['provider'], $b['service']]);

        return array_replace($board, ['recorded' => true, 'recorded_at' => $capture['recorded_at'],
            'parcel' => $capture['parcel'], 'rows' => $rows, 'service_groups' => PackingRateGroups::forRows($rows)]);
    }
}
