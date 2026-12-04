<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteFreightService;
use App\Services\ManagedWebsite\WebsiteLabelDocumentService;
use App\Services\ManagedWebsite\WebsiteShipmentPresenter;
use App\Services\ManagedWebsite\WebsiteShippingInstructionsService;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class NativePackingOrder
{
    public function read(Tenant $tenant, User $viewer, WebsiteOrder $order): array
    {
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $order->assertNotPosSimulation();
        TenantSite::forTenant($tenant)->findOrFail($order->tenant_site_id);
        $order->load(['lines' => fn ($q) => $q->where('tenant_id', $tenant->id)->orderBy('id'),
            'shipments' => fn ($q) => $q->where('tenant_id', $tenant->id)->orderByDesc('id')]);
        $url = route('managed-website.orders.show', ['order' => $order->id, 'tenant' => $tenant->slug]);
        $lines = $order->lines->map(fn ($line) => [
            'native_variant_id' => $line->website_product_variant_id,
            'title' => $line->title, 'variant' => data_get($line->snapshot, 'variant_title'), 'sku' => data_get($line->snapshot, 'sku'),
            'quantity' => $line->quantity, 'remaining' => null, 'requires_shipping' => $line->product_type === 'physical', 'choices' => [],
        ])->all();
        $shipping = $this->shipping($tenant, $viewer, $order, $url);

        return ['source' => 'Everbranch', 'number' => $order->number, 'status' => implode(' · ', array_filter([
            Str::headline((string) $order->payment_status), Str::headline((string) $order->fulfillment_status),
        ])), 'date' => $order->created_at?->toDateString(), 'lines' => $lines, 'lines_note' => 'Quantities on the original Everbranch order.',
            'planning_lines' => [], 'source_url' => $url, 'shipping' => $shipping];
    }

    private function shipping(Tenant $tenant, User $viewer, WebsiteOrder $order, string $url): array
    {
        $instructions = app(WebsiteShippingInstructionsService::class)->forOrder($order);
        $freight = (array) data_get($order->service_request, 'freight', []);
        $mode = $order->fulfillment_method;
        $service = implode(' ', array_filter([
            data_get($order->shipping_rate_snapshot, 'provider'), data_get($order->shipping_rate_snapshot, 'carrier'),
            data_get($order->shipping_rate_snapshot, 'service'), data_get($order->shipping_rate_snapshot, 'shipping_mode'),
        ]));
        if ($freight || preg_match('/\b(freight|ltl|goship)\b/i', $service) || ($instructions['heading'] ?? '') === 'Prepare freight pickup') {
            $action = null;
            try {
                app(WebsiteFreightService::class)->authorize($order, $viewer);
                $action = ['label' => 'Open freight and documents', 'url' => route('managed-website.orders.freight', ['order' => $order->id, 'tenant' => $tenant->slug])];
            } catch (HttpExceptionInterface $e) {
                if (! in_array($e->getStatusCode(), [403, 404, 422, 423], true)) {
                    throw $e;
                }
            }

            return ['mode' => 'freight', 'status' => $action ? Str::headline((string) (data_get($freight, 'api_attempt.provider_status') ?: data_get($freight, 'api_attempt.state', 'Freight planning'))) : 'Freight',
                'tracking' => $action ? data_get($freight, 'api_attempt.tracking.pro_number') : null, 'action' => $action, 'labels' => [],
                'note' => $action ? 'Open the freight record for booking evidence and carrier-issued documents.' : 'A workspace freight manager can open the booking and carrier documents.'];
        }
        if ($mode !== 'ship' || ! $order->lines->contains('product_type', 'physical')) {
            return ['mode' => in_array($mode, ['local_delivery', 'pickup'], true) ? $mode : 'unknown',
                'status' => Str::headline((string) ($mode ?: 'Fulfillment method unavailable')), 'tracking' => null, 'action' => null,
                'labels' => [], 'note' => 'Review fulfillment on the original order.'];
        }

        $labels = [];
        foreach ($order->shipments as $shipment) {
            if ($order->cancelled_at || $shipment->voided_at || data_get($shipment->parcel, '_native.refund_state')) {
                continue;
            }
            $params = ['shipment' => $shipment->id, 'tenant' => $tenant->slug];
            try {
                // The canonical verifier checks the original document hash and the active purchase.
                app(WebsiteLabelDocumentService::class)->bytes($shipment, 'thermal_4x6');
                $urlLabel = route('managed-website.labels.download', [...$params, 'layout' => 'thermal_4x6', 'orientation' => 'portrait', 'inline' => 1]);
                $text = 'Open original 4 × 6 label';
            } catch (HttpExceptionInterface $e) {
                if ($e->getStatusCode() === 422) {
                    continue;
                }
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }
                $urlLabel = route('managed-website.labels.show', $params);
                $text = 'Prepare original label';
            }
            $labels[] = ['label' => $text.($shipment->tracking_number ? ' · '.$shipment->tracking_number : ''), 'url' => $urlLabel];
        }
        $shipment = $order->shipments->first();
        $presented = $shipment ? app(WebsiteShipmentPresenter::class)->present($shipment) : [];
        $enabled = app(WebsiteCommerceShippingService::class)->rolloutEnabledFor($tenant);
        $status = $instructions['heading'] ?? ($presented['status'] ?? 'Shipping status unavailable');
        $action = ['label' => $labels ? 'Open shipment' : ($shipment ? 'Review existing shipment' : 'Review shipping options'), 'url' => $url];

        return ['mode' => 'parcel', 'status' => $status, 'tracking' => $presented['tracking_number'] ?? null, 'action' => $action,
            'labels' => $labels, 'note' => $labels ? 'Print the carrier’s existing label for this shipment.'
                : ($shipment ? 'Check the saved shipment in the original order before requesting postage.' :
                    ($enabled ? 'Review the parcel, service and cost in the order before buying postage.' : 'Native postage is paused for this workspace.'))];
    }
}
