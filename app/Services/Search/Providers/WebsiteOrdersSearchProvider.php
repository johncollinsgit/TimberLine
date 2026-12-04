<?php

namespace App\Services\Search\Providers;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\WebsiteShippingAccessService;
use App\Services\Search\Concerns\BuildsSearchResults;
use App\Services\Search\GlobalSearchProvider;

class WebsiteOrdersSearchProvider implements GlobalSearchProvider
{
    use BuildsSearchResults;

    public function __construct(private readonly WebsiteShippingAccessService $access) {}

    public function search(string $query, array $context = []): array
    {
        $user = $context['user'] ?? null;
        $number = ltrim(trim($query), '#');
        if (! $user instanceof User || ! preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/iD', $number)) {
            return [];
        }
        $tenant = Tenant::query()->find($context['tenant_id'] ?? null);
        if (! $tenant || ! $this->access->canManage($tenant, $user)) {
            return [];
        }
        $rows = WebsiteOrder::query()->forTenant($tenant)->withoutPosSimulation()
            ->join('tenant_sites as site', fn ($join) => $join->on('site.id', '=', 'website_orders.tenant_site_id')
                ->on('site.tenant_id', '=', 'website_orders.tenant_id'))
            ->whereHas('lines', fn ($line) => $line->where('tenant_id', $tenant->id)->where('product_type', 'physical'))
            ->where(function ($orders) use ($number) {
                $orders->whereIn('website_orders.number', array_unique([$number, '#'.$number, strtoupper($number)]));
                if (ctype_digit($number) && strlen($number) < 19) {
                    $orders->orWhere('website_orders.id', $number);
                }
            })
            ->limit(5)->get(['website_orders.id', 'website_orders.number', 'website_orders.fulfillment_status']);

        return $rows->map(fn (WebsiteOrder $order) => $this->result([
            'type' => 'order', 'subtype' => 'record', 'title' => $order->number, 'badge' => 'Website order',
            'subtitle' => 'Native Website · '.str($order->fulfillment_status ?: 'order')->headline(),
            'url' => route('operations-orders.show', ['source' => 'native', 'order' => $order->id, 'tenant' => $tenant->id]),
            'score' => 720, 'icon' => 'shopping-bag', 'meta' => ['order_id' => $order->id, 'source' => 'native'],
        ]))->all();
    }
}
