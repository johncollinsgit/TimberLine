<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Connection;
use App\Models\Marketplace\EventPickupLine;

/** Reads an existing invoice from the original merchant. The shopper pays at the provider. */
class EventPickupShipping
{
    public function invoice(EventPickupLine $pickup, string $id, bool $allowClosed = false): array
    {
        $order = $pickup->line->order;
        $key = $pickup->private_details['shipping_key'];
        $provider = $order->provider ?? 'shopify';
        if ($provider === 'stripe') {
            abort_unless(preg_match('/^in_[a-zA-Z0-9]{1,100}$/D', $id), 422);
            $response = app(MarketplaceNativeCheckout::class)->client($order->checkout->snapshot['merchant'])
                ->get('https://api.stripe.com/v1/invoices/'.$id, ['expand' => ['payments']])->throw()->json();
            abort_unless(($response['id'] ?? null) === $id && ($response['metadata']['mm_pickup_reference'] ?? null) === $key
                && ($response['livemode'] ?? null) === ! $order->test_mode && ($response['currency'] ?? '') === 'usd'
                && ($response['collection_method'] ?? null) === 'send_invoice', 422, 'The shipping invoice does not match this pickup.');
            $email = $response['customer_email'] ?? '';
            $cents = (int) ($response['total'] ?? 0);
            $confirmed = collect(data_get($response, 'payments.data', []))->filter(fn ($payment) => ($payment['status'] ?? '') === 'paid'
                && ($payment['currency'] ?? '') === 'usd' && in_array(data_get($payment, 'payment.type'), ['charge', 'payment_intent'], true))->sum('amount_paid');
            $closed = ($response['status'] ?? '') === 'void' && ($response['amount_paid'] ?? -1) === 0;
            $paid = $confirmed === $cents && ($response['status'] ?? '') === 'paid' && ($response['amount_remaining'] ?? -1) === 0 && ($response['amount_paid'] ?? 0) === $cents;
            $open = ($response['status'] ?? '') === 'open';
            $url = $response['hosted_invoice_url'] ?? '';
            $allowed = parse_url($url, PHP_URL_HOST) === 'invoice.stripe.com';
        } elseif ($provider === 'paypal') {
            abort_unless(preg_match('/^INV2-[A-Z0-9-]{12,60}$/D', $id), 422);
            $paypal = app(MarketplacePayPal::class);
            $response = $paypal->client($order->checkout->snapshot['paypal'])->get($paypal->base().'/v2/invoicing/invoices/'.$id)->throw()->json();
            abort_unless(($response['id'] ?? null) === $id && ($response['detail']['reference'] ?? null) === $key
                && ($response['amount']['currency_code'] ?? '') === 'USD', 422, 'The shipping invoice does not match this pickup.');
            $email = data_get($response, 'primary_recipients.0.billing_info.email_address', '');
            $cents = MarketplaceShopify::cents($response['amount']['value']);
            $confirmed = collect(data_get($response, 'payments.transactions', []))->filter(fn ($payment) => ($payment['type'] ?? '') === 'PAYPAL'
                && filled($payment['payment_id'] ?? null) && data_get($payment, 'amount.currency_code') === 'USD')
                ->sum(fn ($payment) => MarketplaceShopify::cents($payment['amount']['value']));
            $closed = ($response['status'] ?? '') === 'CANCELLED' && MarketplaceShopify::cents(data_get($response, 'payments.paid_amount.value', '0')) === 0;
            $paid = $confirmed === $cents && ($response['status'] ?? '') === 'PAID' && data_get($response, 'payments.paid_amount.currency_code') === 'USD'
                && MarketplaceShopify::cents(data_get($response, 'payments.paid_amount.value', '0')) === $cents;
            $open = in_array($response['status'] ?? '', ['SENT', 'SCHEDULED', 'UNPAID'], true);
            $url = data_get($response, 'detail.metadata.recipient_view_url', '');
            $allowed = in_array(parse_url($url, PHP_URL_HOST), ['www.paypal.com', 'www.sandbox.paypal.com'], true);
        } else {
            abort_unless(in_array($provider, ['shopify', 'shop_pay'], true) && preg_match('/^[1-9][0-9]{0,18}$/D', $id), 422);
            $connection = Connection::whereNotNull('verified_at')->where('test_mode', $order->test_mode)->findOrFail($order->connection_id);
            $shopify = app(MarketplaceShopify::class);
            $invoice = $shopify->graph($connection, 'query PickupShippingInvoice($id: ID!) { draftOrder(id: $id) { id email invoiceUrl status customAttributes { key value } totalPriceSet { shopMoney { amount currencyCode } } order { id displayFinancialStatus cancelledAt transactions(first: 100) { kind status manualPaymentGateway test amountSet { shopMoney { currencyCode amount } } } totalReceivedSet { shopMoney { amount currencyCode } } } } }', ['id' => 'gid://shopify/DraftOrder/'.$id])['draftOrder'] ?? [];
            if (! $invoice && $allowClosed && data_get($pickup->private_details, 'invoice.id') === $id) {
                return ['id' => $id, 'cents' => $pickup->private_details['invoice']['cents'], 'paid' => false, 'closed' => true, 'url' => ''];
            }
            abort_unless(($invoice['id'] ?? '') === 'gid://shopify/DraftOrder/'.$id && data_get(collect($invoice['customAttributes'] ?? [])->firstWhere('key', 'mm_pickup_reference'), 'value') === $key
                && data_get($invoice, 'totalPriceSet.shopMoney.currencyCode') === 'USD', 422, 'The shipping invoice does not match this pickup.');
            $email = $invoice['email'] ?? '';
            $cents = MarketplaceShopify::cents(data_get($invoice, 'totalPriceSet.shopMoney.amount', '0'));
            $confirmed = collect(data_get($invoice, 'order.transactions', []))->filter(fn ($payment) => in_array($payment['kind'] ?? '', ['CAPTURE', 'SALE'], true)
                && ($payment['status'] ?? '') === 'SUCCESS' && ($payment['manualPaymentGateway'] ?? true) === false && ($payment['test'] ?? null) === $order->test_mode
                && data_get($payment, 'amountSet.shopMoney.currencyCode') === 'USD')->sum(fn ($payment) => MarketplaceShopify::cents($payment['amountSet']['shopMoney']['amount']));
            $closed = filled(data_get($invoice, 'order.cancelledAt')) && MarketplaceShopify::cents(data_get($invoice, 'order.totalReceivedSet.shopMoney.amount', '0')) === 0;
            $paid = $confirmed === $cents && data_get($invoice, 'order.displayFinancialStatus') === 'PAID' && data_get($invoice, 'order.totalReceivedSet.shopMoney.currencyCode') === 'USD'
                && MarketplaceShopify::cents(data_get($invoice, 'order.totalReceivedSet.shopMoney.amount', '0')) === $cents;
            $open = in_array($invoice['status'] ?? '', ['OPEN', 'INVOICE_SENT'], true);
            $url = $invoice['invoiceUrl'] ?? '';
            $allowed = $shopify->validCheckoutUrl($connection, $url);
        }
        abort_unless(($open || $paid || ($allowClosed && $closed)) && $cents > 0 && hash_equals((string) $order->email_hash, hash('sha256', strtolower(trim($email)))), 422, 'The payment provider could not verify this customer, amount, and invoice.');
        abort_unless($paid || ($allowClosed && $closed) || ($allowed && parse_url($url, PHP_URL_SCHEME) === 'https' && ! parse_url($url, PHP_URL_USER)), 422, 'No verified payment link is available.');

        return ['id' => $id, 'cents' => $cents, 'paid' => $paid, 'closed' => $closed, 'url' => $url];
    }
}
