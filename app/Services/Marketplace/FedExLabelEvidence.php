<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Order;
use App\Services\ManagedWebsite\WebsiteLabelDocumentService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FedExLabelEvidence
{
    public function __construct(private MarketplaceFedEx $fedex) {}

    private function check(bool $condition): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['shipping' => 'The original FedEx shipment could not be verified. Refresh its status or contact support before shipping.']);
        }
    }

    /** Only the frozen, paid shipment may be purchased, refunded, or recovered. */
    public function shipment(Order $order, array $box, string $action = 'refresh'): array
    {
        $carrier = $order->checkout->snapshot['carrier'];
        $this->check($carrier['account'] === $this->fedex->account()
            && preg_match('/^shp_[A-Za-z0-9]+$/D', $box['shipment_id'])
            && preg_match('/^rate_[A-Za-z0-9]+$/D', $box['rate_id']));
        $path = 'shipments/'.$box['shipment_id'];
        try {
            $client = $this->fedex->client();
            $response = match ($action) {
                'buy' => $client->post($path.'/buy', ['rate' => ['id' => $box['rate_id']]]),
                'void' => $client->post($path.'/refund'),
                default => $client->get($path),
            };
        } catch (ConnectionException) {
            $this->check(false);
        }
        $shipment = $response->json();
        $this->check($response->successful() && ($shipment['id'] ?? '') === $box['shipment_id']
            && ($shipment['mode'] ?? '') === ($order->test_mode ? 'test' : 'production'));
        foreach (['to_address' => $carrier['destination'], 'from_address' => $box['origin'], 'return_address' => $box['return'] ?? $box['origin']] as $key => $address) {
            foreach (['name', 'street1', 'street2', 'city', 'state', 'country', 'zip'] as $field) {
                $this->check(strcasecmp(trim($shipment[$key][$field] ?? ''), trim($address[$field] ?? '')) === 0);
            }
        }
        foreach (['weight', 'length', 'width', 'height'] as $field) {
            $this->check(($box['parcel'][$field] ?? 0) > 0 && (float) ($shipment['parcel'][$field] ?? 0) === (float) $box['parcel'][$field]);
        }
        $rate = $shipment['selected_rate'] ?? collect($shipment['rates'] ?? [])->firstWhere('id', $box['rate_id']);
        $this->check(($rate['id'] ?? '') === $box['rate_id'] && ($rate['carrier'] ?? '') === 'FedEx'
            && ($rate['shipment_id'] ?? $shipment['id']) === $shipment['id']
            && ($rate['mode'] ?? $shipment['mode']) === $shipment['mode']
            && ($rate['carrier_account_id'] ?? '') === config('marketplace.fedex.account')
            && ($rate['currency'] ?? '') === 'USD' && ($rate['service'] ?? '') === $box['service']
            && preg_match('/^(\d{1,5})(?:\.(\d{1,2}))?$/D', $rate['rate'] ?? '', $parts));
        $cost = 100 * (int) $parts[1] + (int) str_pad($parts[2] ?? '', 2, '0');
        $this->check($cost > 0 && $cost === $box['cents']);
        if ($action === 'preflight' || $action === 'unused') {
            $this->check(empty($shipment['selected_rate']) && empty($shipment['postage_label']) && empty($shipment['tracking_code'])
                && empty($shipment['refund_status']) && empty($shipment['tracker']));

            return [];
        }
        $label = $shipment['postage_label'] ?? [];
        $this->check(! empty($shipment['selected_rate']) && preg_match('/^pl_[a-zA-Z0-9_]+$/D', $label['id'] ?? '')
            && preg_match('/^[A-Za-z0-9]{5,60}$/D', $shipment['tracking_code'] ?? ''));
        $refund = $shipment['refund_status'] ?? null;
        $this->check(in_array($refund, [null, 'submitted', 'refunded', 'rejected', 'not_applicable'], true));

        // Carrier-billed FedEx rates have no EasyPost postage fee. Where EasyPost
        // collects postage, verify the charged fee independently of the selected rate.
        $fees = collect($shipment['fees'] ?? [])->whereStrict('type', 'PostageFee');
        if ($fees->isNotEmpty()) {
            $fee = $fees->first();
            $this->check($fees->count() === 1 && ($fee['charged'] ?? null) === true
                && preg_match('/^(\d{1,5})(?:\.(\d{1,2})0*)?$/D', $fee['amount'] ?? '', $amount)
                && (int) $amount[1] * 100 + (int) str_pad($amount[2] ?? '', 2, '0') === $cost
                && ($fee['refunded'] ?? null) === ($refund === 'refunded'));
        }
        $tracker = $shipment['tracker'] ?? null;
        if ($tracker) {
            $this->check(preg_match('/^trk_[a-zA-Z0-9_]+$/D', $tracker['id'] ?? '')
                && ($tracker['tracking_code'] ?? null) === $shipment['tracking_code']
                && ($tracker['shipment_id'] ?? $shipment['id']) === $shipment['id']
                && ($tracker['mode'] ?? $shipment['mode']) === $shipment['mode']);
        }

        $status = $tracker['status'] ?? $shipment['status'] ?? 'unknown';
        $this->check(in_array($status, ['unknown', 'pre_transit', 'in_transit', 'out_for_delivery', 'delivered', 'available_for_pickup', 'return_to_sender', 'failure', 'cancelled', 'error'], true));

        return ['label' => $label['id'], 'cents' => $cost, 'tracking' => $shipment['tracking_code'], 'tracker' => $tracker['id'] ?? null,
            'url' => $label['label_pdf_url'] ?? $label['label_url'] ?? null,
            'refund' => $refund, 'status' => $status];
    }

    /** Fetch the document without ever sending EasyPost credentials to the file server. */
    public function document(?string $url): string
    {
        $parts = parse_url((string) $url);
        $this->check(($parts['scheme'] ?? '') === 'https' && in_array($parts['host'] ?? '', WebsiteLabelDocumentService::FILE_HOSTS, true)
            && ! array_intersect(['user', 'pass', 'port', 'fragment'], array_keys($parts))
            && str_starts_with($parts['path'] ?? '', '/files/postage_label/'));
        try {
            $response = Http::accept('application/pdf')->withoutRedirecting()->connectTimeout(4)->timeout(15)
                ->withOptions(['progress' => function ($total, $bytes) {
                    $this->check(max($total, $bytes) <= 5000000);
                }])->get($url);
        } catch (ConnectionException) {
            $this->check(false);
        }
        $this->check($response->successful() && strlen($response->body()) <= 5000000 && str_starts_with($response->body(), '%PDF-'));

        return $response->body();
    }
}
