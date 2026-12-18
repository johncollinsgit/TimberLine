<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Order;
use App\Services\ManagedWebsite\WebsiteLabelDocumentService;
use App\Services\ManagedWebsite\WebsiteShippingPlanService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FedExLabelEvidence
{
    public function __construct(private WebsiteShippingPlanService $addresses) {}

    private function check(bool $condition): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['shipping' => 'The original shipment could not be verified. Refresh its status or contact support before shipping.']);
        }
    }

    private function amount(mixed $value, int $expected): void
    {
        if ($expected <= 0 || FedExParcelMap::cents($value) !== $expected) {
            throw ValidationException::withMessages(['shipping_rate' => 'The carrier returned a different postage amount. Do not ship or buy another label. Contact support to review the original shipment.']);
        }
    }

    /** Only the frozen, paid shipment may be purchased, refunded, or recovered. */
    public function shipment(Order $order, array $box, string $action = 'refresh'): array
    {
        $carrier = $order->checkout->snapshot['carrier'];
        $transport = MarketplaceCarrier::forBox($box);
        $this->check($transport->frozenAccount($carrier, $box) === $transport->account()
            && ($transport !== MarketplaceCarrier::Usps || $order->test_mode === str_starts_with((string) $transport->config('key'), 'EZTK'))
            && preg_match('/^shp_[A-Za-z0-9]+$/D', $box['shipment_id'])
            && preg_match('/^rate_[A-Za-z0-9]+$/D', $box['rate_id']));
        $path = 'shipments/'.$box['shipment_id'];
        try {
            $client = $transport->client();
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
        $destination = $carrier['destination'];
        if ($transport === MarketplaceCarrier::Usps) {
            $address = $shipment['to_address'] ?? [];
            $this->check(isset($address['id'], $box['address_hash']) && hash_equals($box['address_hash'], hash('sha256', $address['id'])));
            // USPS may complete ZIP+4 at purchase for the same verified address and unit.
            if (isset($shipment['postage_label']['id']) && $this->addresses->verifiedPostalCompletion($address, [
                'preflight_address_hash' => $box['address_hash'],
                'destination_fingerprint' => $this->addresses->addressFingerprint($destination),
            ])) {
                $destination = $address;
            }
        }
        foreach (['to_address' => $destination, 'from_address' => $box['origin'], 'return_address' => $box['return'] ?? $box['origin']] as $key => $address) {
            foreach (['name', 'street1', 'street2', 'city', 'state', 'country', 'zip'] as $field) {
                $this->check(strcasecmp(trim($shipment[$key][$field] ?? ''), trim($address[$field] ?? '')) === 0);
            }
        }
        foreach (['weight', 'length', 'width', 'height'] as $field) {
            $this->check(($box['parcel'][$field] ?? 0) > 0 && (float) ($shipment['parcel'][$field] ?? 0) === (float) $box['parcel'][$field]);
        }
        $rate = $shipment['selected_rate'] ?? collect($shipment['rates'] ?? [])->firstWhere('id', $box['rate_id']);
        $this->check(($rate['id'] ?? '') === $box['rate_id'] && $transport->matches($rate['carrier'] ?? null)
            && ($rate['shipment_id'] ?? $shipment['id']) === $shipment['id']
            && ($rate['mode'] ?? $shipment['mode']) === $shipment['mode']
            && ($rate['carrier_account_id'] ?? '') === $transport->config('account')
            && ($rate['currency'] ?? '') === 'USD' && ($rate['service'] ?? '') === $box['service']);
        $cost = $box['cents'];
        $this->amount($rate['rate'] ?? null, $cost);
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
        if ($transport === MarketplaceCarrier::Usps || $rate['carrier'] === 'FedExDefault' || $fees->isNotEmpty()) {
            $fee = $fees->first();
            $this->check($fees->count() === 1 && ($fee['charged'] ?? null) === true
                && ($fee['refunded'] ?? null) === ($refund === 'refunded'));
            $this->amount($fee['amount'] ?? null, $cost);
        }
        $tracker = $shipment['tracker'] ?? null;
        if ($tracker) {
            $this->check(preg_match('/^trk_[a-zA-Z0-9_]+$/D', $tracker['id'] ?? '')
                && $transport->matches($tracker['carrier'] ?? $transport->value)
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
