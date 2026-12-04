<?php

namespace App\Services\Search\Providers;

use App\Models\Order;
use App\Models\User;
use App\Services\OperationsDisplay\DisplayAccess;
use App\Services\Search\Concerns\BuildsSearchResults;
use App\Services\Search\GlobalSearchProvider;
use Illuminate\Support\Facades\Schema;

class OrdersSearchProvider implements GlobalSearchProvider
{
    use BuildsSearchResults;

    public function search(string $query, array $context = []): array
    {
        $tenantId = is_numeric($context['tenant_id'] ?? null) ? (int) $context['tenant_id'] : null;
        if ($tenantId === null || ! Schema::hasTable('orders')) {
            return [];
        }

        $user = $context['user'] ?? null;
        if (! $user instanceof User) {
            return [];
        }

        $normalized = trim($query);
        $role = $context['tenant_role'] ?? $user->tenants()->whereKey($tenantId)->wherePivot('membership_active', true)->first()?->pivot->role;
        $packing = in_array($role, DisplayAccess::MANAGERS, true);
        $marketing = $user->canAccessMarketing() && in_array($role, ['marketing_manager', ...DisplayAccess::MANAGERS], true);
        if (! $packing && ! $marketing) {
            return [];
        }
        $destinations = [];
        if ($packing && ($normalized === '' || preg_match('/^(ship(ping)?|pack(ing)?|postage|labels?|orders?)(\s+(orders?|desk|queue|labels?))?$/iD', $normalized))) {
            $destinations[] = $this->result([
                'type' => 'navigation', 'subtype' => 'page', 'title' => 'Shipping orders',
                'subtitle' => 'Find an order to pack or print its label.', 'badge' => 'Shipping',
                'url' => route('shipping.orders', ['tenant' => $tenantId]), 'score' => 680, 'icon' => 'truck',
            ]);
        }
        if ($normalized === '') {
            return $destinations;
        }
        $number = preg_match('/^#?([0-9]+)$/D', $normalized, $match) ? $match[1] : null;
        $rows = Order::query()
            ->forTenantId($tenantId)
            ->select(['id', 'order_number', 'order_label', 'customer_name', 'shopify_name', 'status', 'total_price', 'source', 'shopify_order_id'])
            ->where(function ($builder) use ($normalized, $number): void {
                if ($number !== null) {
                    $builder->whereIn('order_number', [$number, '#'.$number])->orWhereIn('shopify_name', [$number, '#'.$number])
                        ->orWhere('shopify_order_id', $number);

                    return;
                }
                $like = '%'.$normalized.'%';
                $builder->where('order_number', 'like', $like)->orWhere('order_label', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)->orWhere('shopify_name', 'like', $like);
            })->orderByDesc('id')
            ->limit(5)
            ->get();

        return [...$destinations, ...$rows->map(function (Order $order) use ($normalized, $packing, $tenantId, $number): array {
            $title = trim((string) ($order->order_label ?: $order->shopify_name ?: $order->order_number ?: 'Order'));
            $subtitle = trim(implode(' • ', array_filter([
                $order->customer_name,
                ucfirst((string) $order->status),
                $order->total_price !== null ? '$'.number_format((float) $order->total_price, 2) : null,
            ])));

            return $this->result([
                'type' => 'order',
                'subtype' => 'record',
                'title' => $title,
                'subtitle' => $subtitle,
                'url' => $packing && $order->shopify_order_id && in_array($order->source, ['shopify', 'shopify_retail', 'shopify_wholesale'], true)
                    ? route('operations-orders.show', ['tenant' => $tenantId, 'source' => 'shopify', 'order' => $order->id])
                    : route($packing ? 'shipping.orders' : 'marketing.orders', ['tenant' => $tenantId, 'search' => $order->order_number ?: $order->order_label ?: $order->id]),
                'badge' => 'Order',
                'score' => $number !== null ? 720 : $this->matchScore($normalized, [$title, $order->customer_name, $order->order_number], 260),
                'icon' => 'shopping-bag',
                'meta' => [
                    'order_id' => (int) $order->id,
                ],
            ]);
        })->all()];
    }
}
