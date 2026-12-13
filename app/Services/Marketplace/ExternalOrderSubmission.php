<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\PendingRequest;
use Ramsey\Uuid\Uuid;

class ExternalOrderSubmission
{
    private function quantities(array $lines, callable $key): array
    {
        return collect($lines)->groupBy($key)->map(fn ($items) => $items->sum('quantity'))->sortKeys()->all();
    }

    public function squarespace(PendingRequest $api, array $p, ?string $id): array
    {
        $money = fn (int $value) => ['currency' => 'USD', 'value' => MarketplaceShopify::decimal($value)];
        if ($id) {
            $response = $api->get('/1.0/commerce/orders/'.rawurlencode($id));
        } else {
            $response = $api->withHeaders(['Idempotency-Key' => $p['external']])->post('/1.0/commerce/orders', array_filter([
                'externalOrderReference' => $p['external'], 'channelName' => 'Markets & Makers', 'createdOn' => $p['created'], 'customerEmail' => $p['email'],
                'lineItems' => array_map(fn ($item) => ['lineItemType' => 'PHYSICAL_PRODUCT', 'variantId' => $item['variant'], 'quantity' => $item['quantity'], 'unitPricePaid' => $money($item['unit'])], $p['items']),
                'fulfillmentStatus' => 'PENDING', 'fulfillments' => [], 'inventoryBehavior' => 'DEDUCT', 'priceTaxInterpretation' => 'EXCLUSIVE',
                'subtotal' => $money($p['subtotal']), 'shippingTotal' => $money($p['shipping']), 'taxTotal' => $money($p['tax']), 'grandTotal' => $money($p['total']),
                'shippingAddress' => $p['address'], 'formSubmission' => $p['pickup'] ? [['label' => 'Market pickup', 'value' => $p['pickup']]] : null,
            ], fn ($v) => $v !== null));
        }
        abort_unless($response->successful(), 503, 'Squarespace did not confirm the order.');
        $data = $response->json();
        abort_unless(filled($data['id'] ?? null) && (! $id || $id === $data['id']) && ($data['externalOrderReference'] ?? '') === $p['external']
            && ($data['channelName'] ?? '') === 'Markets & Makers' && data_get($data, 'grandTotal.currency') === 'USD'
            && MarketplaceShopify::cents(data_get($data, 'grandTotal.value')) === $p['total']
            && $this->quantities($data['lineItems'] ?? [], fn ($row) => $row['variantId']) === $this->quantities($p['items'], fn ($row) => $row['variant']), 409, 'Verify the Squarespace receipt against this maker’s order.');

        return ['id' => $data['id'], 'paid' => ($data['paymentState'] ?? '') === 'PAID', 'fulfilled' => ($data['fulfillmentStatus'] ?? '') === 'FULFILLED',
            'tracking' => data_get($data, 'fulfillments.0.trackingNumber'), 'tracking_url' => $this->trackingUrl(data_get($data, 'fulfillments.0.trackingUrl'))];
    }

    public function wixReceiptId(PendingRequest $api, string $external): ?string
    {
        $read = $api->post('/ecom/v1/orders/search', ['search' => ['filter' => ['channelInfo.externalOrderId' => ['$eq' => $external]], 'cursorPaging' => ['limit' => 2]]]);
        $matches = $read->json('orders');
        abort_unless($read->successful() && is_array($matches) && count($matches) <= 1
            && (! $matches || data_get($matches, '0.channelInfo.externalOrderId') === $external), 409, 'Verify the unique Wix order reference.');

        return data_get($matches, '0.id');
    }

    public function wix(PendingRequest $api, array $p, ?string $id): array
    {
        $money = fn (int $cents) => ['amount' => MarketplaceShopify::decimal($cents)];
        if ($id) {
            $response = $api->get('/ecom/v1/orders/'.rawurlencode($id));
        } else {
            $address = $p['address'];
            $shipping = $address ? ['logistics' => ['shippingDestination' => ['address' => array_filter([
                'addressLine1' => $address['address1'], 'addressLine2' => $address['address2'] ?? null, 'city' => $address['city'] ?? null, 'country' => $address['countryCode'],
                'postalCode' => $address['postalCode'], 'subdivision' => $address['state'] ?? null]), 'contactDetails' => array_filter(['firstName' => $address['firstName'] ?? null, 'lastName' => $address['lastName'] ?? null])]]] : null;
            $response = $api->post('/ecom/v1/orders', ['order' => array_filter([
                'channelInfo' => ['type' => 'OTHER_PLATFORM', 'externalOrderId' => $p['external']], 'buyerInfo' => ['email' => $p['email']],
                'currency' => 'USD', 'currencyConversionDetails' => ['originalCurrency' => 'USD'],
                'lineItems' => array_map(fn ($item) => ['quantity' => $item['quantity'], 'productName' => ['original' => $item['title']], 'itemType' => ['preset' => 'PHYSICAL'],
                    'price' => $money($item['unit']), 'catalogReference' => ['appId' => ExternalOrderStores::WIX_STORES, 'catalogItemId' => $item['product'], 'options' => ['variantId' => $item['variant']]]], $p['items']),
                'priceSummary' => ['subtotal' => $money($p['subtotal']), 'shipping' => $money($p['shipping']), 'tax' => $money($p['tax']), 'total' => $money($p['total'])],
                'shippingInfo' => $shipping, 'buyerNote' => $p['pickup'] ? 'Market pickup at '.$p['pickup'].'. Confirm pickup in Markets & Makers.' : null,
            ], fn ($value) => $value !== null)]);
        }
        $order = $response->json('order', []);
        abort_unless($response->successful() && filled($order['id'] ?? null) && (! $id || $id === $order['id'])
            && data_get($order, 'channelInfo.externalOrderId') === $p['external'] && ($order['currency'] ?? '') === 'USD'
            && MarketplaceShopify::cents(data_get($order, 'priceSummary.total.amount')) === $p['total']
            && $this->quantities($order['lineItems'] ?? [], fn ($i) => data_get($i, 'catalogReference.catalogItemId').'/'.data_get($i, 'catalogReference.options.variantId'))
                === $this->quantities($p['items'], fn ($i) => $i['product'].'/'.$i['variant']), 409, 'Verify the Wix receipt against this maker’s order.');
        $paid = false;
        if ($id) {
            $paid = $this->wixPayment($api, $p, $order);
        }

        return ['id' => $order['id'], 'paid' => $paid, 'fulfilled' => ($order['fulfillmentStatus'] ?? '') === 'FULFILLED'];
    }

    private function wixPayment(PendingRequest $api, array $p, array $order): bool
    {
        $url = '/ecom/v1/payments/orders/'.rawurlencode($order['id']);
        $response = $api->get($url);
        abort_unless($response->successful(), 503);
        $payments = collect($response->json('orderTransactions.payments', []));
        $matches = $payments->filter(fn ($r) => data_get($r, 'regularPaymentDetails.providerTransactionId') === $p['external']);
        if ($matches->isNotEmpty()) {
            $payment = $matches->sole();
            abort_unless(MarketplaceShopify::cents(data_get($payment, 'amount.amount')) === $p['total'], 409);

            return ($order['paymentStatus'] ?? '') === 'PAID' && ($payment['status'] ?? '') === 'APPROVED';
        }
        abort_unless($payments->isEmpty() && ! in_array($order['paymentStatus'] ?? '', ['PAID', 'PARTIALLY_PAID', 'REFUNDED'], true), 409, 'An independent Wix payment needs review.');
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:wix-payment:'.$p['external'])->toString();
        $record = Operation::firstOrCreate(['uuid' => $key], ['kind' => 'wix_payment_record', 'subject_id' => Operation::where('uuid', $p['external'])->firstOrFail()->id,
            'status' => 'queued', 'payload' => ['external_id' => $order['id']]]);
        if (Operation::whereKey($record->id)->where('status', 'queued')->update(['status' => 'confirming'])) {
            $res = $api->post($url.'/add-payment', ['payments' => [['amount' => ['amount' => MarketplaceShopify::decimal($p['total'])], 'status' => 'APPROVED',
                'createdDate' => $p['created'], 'refundDisabled' => true, 'regularPaymentDetails' => ['providerTransactionId' => $p['external'],
                    'paymentMethodName' => ['buyerLanguageName' => 'Markets & Makers']]]]]);
            abort_unless($res->successful(), 503, 'Wix has not confirmed the external payment record.');
        }

        return false;
    }

    private function trackingUrl(?string $url): ?string
    {
        return $url && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : null;
    }
}
