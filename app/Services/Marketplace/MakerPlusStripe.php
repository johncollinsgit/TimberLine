<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;

/** Maker Plus checkout and receipt verification on the dedicated Stripe platform. */
final class MakerPlusStripe
{
    public function __construct(private MarketplaceStripePlatform $platform) {}

    private function client(object $row): PendingRequest
    {
        return $this->platform->forOrder([
            'account_id' => $row->account_id, 'livemode' => (bool) $row->livemode,
            'api_version' => $row->api_version, 'platform_fingerprint' => $row->platform_fingerprint,
        ])->baseUrl('https://api.stripe.com/v1');
    }

    private function read(Response $response): array
    {
        abort_unless($response->successful() && is_array($response->json()), 503, 'Stripe billing is temporarily unavailable.');

        return $response->json();
    }

    private function price(object $row, array $price, int $base): bool
    {
        $product = $price['product'] ?? [];

        return ($price['id'] ?? null) === $row->price_id
            && ($price['livemode'] ?? null) === (bool) $row->livemode
            && ($product['id'] ?? null) === $row->product_id && ($product['livemode'] ?? null) === (bool) $row->livemode
            && ($product['tax_code'] ?? null) === MakerPlusBilling::TAX_CODE
            && ($price['billing_scheme'] ?? null) === 'per_unit' && empty($price['transform_quantity']) && empty($price['custom_unit_amount'])
            && ($price['currency'] ?? null) === 'usd' && ($price['unit_amount'] ?? null) === $base
            && ($price['type'] ?? null) === 'recurring' && ($price['unit_amount_decimal'] ?? null) === (string) $base
            && ($price['tax_behavior'] ?? null) === 'exclusive'
            && ($price['recurring']['interval'] ?? null) === 'month'
            && ($price['recurring']['interval_count'] ?? null) === 1
            && ($price['recurring']['usage_type'] ?? null) === 'licensed'
            && empty($price['recurring']['trial_period_days']);
    }

    private function portalConfig(PendingRequest $client, object $row): string
    {
        $id = (string) config('maker_plus_billing.portal');
        abort_unless(preg_match('/^bpc_[a-zA-Z0-9]+$/D', $id), 423);
        $portal = $this->read($client->get('billing_portal/configurations/'.$id));
        $features = $portal['features'] ?? [];
        abort_unless(($portal['id'] ?? null) === $id && ($portal['livemode'] ?? null) === (bool) $row->livemode
            && ($portal['active'] ?? null) === true
            && ($features['subscription_update']['enabled'] ?? null) === false
            && ($features['payment_method_update']['enabled'] ?? null) === true
            && empty($features['subscription_cancel']['retention'])
            && ($features['subscription_cancel']['enabled'] ?? null) === true
            && ($features['subscription_cancel']['mode'] ?? null) === 'at_period_end', 423, 'Review Maker Plus cancellation settings.');

        return $id;
    }

    public function verifyOffer(object $row, MakerPlusOffer $offer): PendingRequest
    {
        $client = $this->client($row);
        $price = $this->read($client->get('prices/'.$row->price_id, ['expand' => ['product']]));
        abort_unless(($price['product']['active'] ?? null) === true && ($price['active'] ?? null) === true
            && $this->price($row, $price, $offer->cents()), 423, 'Review the Maker Plus monthly price.');
        $this->portalConfig($client, $row);
        if ($row->livemode) {
            $tax = $this->read($client->get('tax/settings'));
            $registrations = $this->read($client->get('tax/registrations', ['status' => 'active', 'limit' => 1]));
            abort_unless(($tax['status'] ?? null) === 'active' && ($tax['livemode'] ?? null) === true
                && ($registrations['data'][0]['livemode'] ?? null) === true
                && ($registrations['data'][0]['status'] ?? null) === 'active', 423, 'Review Stripe Tax setup.');
        }

        return $client;
    }

    public function checkout(PendingRequest $client, object $row): array
    {
        $session = $this->read($row->session_id
            ? $client->get('checkout/sessions/'.$row->session_id)
            : $client->withHeaders(['Idempotency-Key' => 'maker-plus-'.$row->uuid])
                ->post('checkout/sessions', json_decode($row->checkout_request, true, 32, JSON_THROW_ON_ERROR)));
        $this->verifySession($row, $session);
        abort_unless(in_array($session['status'] ?? null, ['open', 'complete', 'expired'], true), 422);
        if ($session['status'] === 'open') {
            abort_unless(MakerPlusOffer::embedded($row)
                ? str_starts_with((string) ($session['client_secret'] ?? ''), $session['id'].'_secret_')
                : str_starts_with((string) ($session['url'] ?? ''), 'https://checkout.stripe.com/'), 422);
        }

        return $session;
    }

    public function expireEmbedded(PendingRequest $client, object $row): void
    {
        abort_unless(MakerPlusOffer::embedded($row) && ! $row->livemode
            && preg_match('/^cs_test_[a-zA-Z0-9]+$/D', $row->session_id ?? ''), 409);
        $path = 'checkout/sessions/'.$row->session_id;
        $session = $this->read($client->get($path));
        $this->verifySession($row, $session);
        if (($session['status'] ?? null) === 'open') {
            $session = $this->read($client->replaceHeaders(['Idempotency-Key' => 'maker-plus-expire-'.$row->uuid])->post($path.'/expire'));
            $this->verifySession($row, $session);
        }
        abort_unless(($session['status'] ?? null) === 'expired', 409, 'Check whether that checkout already completed.');
    }

    private function boundOffer(object $row, array $object): MakerPlusOffer
    {
        $offer = MakerPlusOffer::accepted($row);
        abort_unless($offer && ($object['livemode'] ?? null) === (bool) $row->livemode
            && ($object['metadata']['maker_plus_offer'] ?? null) === ($offer === MakerPlusOffer::Original ? null : $offer->value)
            && ($object['metadata']['maker_plus'] ?? null) === $row->uuid
            && ($object['metadata']['maker_id'] ?? null) === (string) $row->maker_id, 422);

        return $offer;
    }

    private function verifySession(object $row, array $session): MakerPlusOffer
    {
        $offer = $this->boundOffer($row, $session);
        $prefix = $row->livemode ? 'cs_live_' : 'cs_test_';
        abort_unless(($session['mode'] ?? null) === 'subscription'
            && preg_match('/^'.$prefix.'[a-zA-Z0-9]+$/D', $session['id'] ?? '')
            && (! $row->session_id || $row->session_id === $session['id'])
            && ($session['client_reference_id'] ?? null) === $row->uuid
            && (! MakerPlusOffer::embedded($row) || ($session['ui_mode'] ?? null) === 'embedded_page')
            && ($session['automatic_tax']['enabled'] ?? null) === true
            && ($session['amount_subtotal'] ?? null) === $offer->cents()
            && ($session['currency'] ?? null) === 'usd', 422);

        return $offer;
    }

    private function subscription(PendingRequest $client, object $row, string $subscription, string $customer): array
    {
        abort_unless(preg_match('/^sub_[a-zA-Z0-9]+$/D', $subscription) && preg_match('/^cus_[a-zA-Z0-9]+$/D', $customer)
            && (! $row->subscription_id || $subscription === $row->subscription_id)
            && (! $row->customer_id || $customer === $row->customer_id), 422);
        $sub = $this->read($client->get('subscriptions/'.$subscription, ['expand' => ['latest_invoice.payments', 'items.data.price.product']]));
        $this->boundOffer($row, $sub);
        abort_unless(($sub['id'] ?? null) === $subscription && ($sub['customer'] ?? null) === $customer, 422);

        return $sub;
    }

    public function portal(object $row, string $return): string
    {
        $client = $this->client($row);
        $this->subscription($client, $row, $row->subscription_id, $row->customer_id);
        $configuration = $this->portalConfig($client, $row);
        $portal = $this->read($client->post('billing_portal/sessions', [
            'customer' => $row->customer_id, 'configuration' => $configuration, 'return_url' => $return,
        ]));
        abort_unless(($portal['customer'] ?? null) === $row->customer_id && ($portal['configuration'] ?? null) === $configuration
            && ($portal['livemode'] ?? null) === (bool) $row->livemode
            && str_starts_with((string) ($portal['url'] ?? ''), 'https://billing.stripe.com/'), 422);

        return $portal['url'];
    }

    /** Events trigger fresh reads. Their delivery order and browser returns never determine the paid term. */
    public function reconcile(object $row, array $event): array
    {
        $client = $this->client($row);
        $sessionId = $row->session_id ?? $event['session'];
        abort_unless(is_string($sessionId) && preg_match('/^cs_(test|live)_[a-zA-Z0-9]+$/D', $sessionId), 409);
        $session = $this->read($client->get('checkout/sessions/'.$sessionId));
        $offer = $this->verifySession($row, $session);
        abort_unless($session['id'] === $sessionId && (! $event['session'] || $event['session'] === $sessionId), 422);
        if (($session['status'] ?? null) === 'expired' && ! $row->subscription_id) {
            return ['session_id' => $sessionId, 'status' => 'expired'];
        }
        abort_unless(($session['status'] ?? null) === 'complete'
            && (! $event['subscription'] || $event['subscription'] === ($session['subscription'] ?? null))
            && (! $event['customer'] || $event['customer'] === ($session['customer'] ?? null)), 409);

        $sub = $this->subscription($client, $row, $session['subscription'] ?? '', $session['customer'] ?? '');
        $changes = [
            'session_id' => $sessionId, 'subscription_id' => $sub['id'], 'customer_id' => $sub['customer'],
            'cancel_at_period_end' => ($sub['cancel_at_period_end'] ?? false) || ! empty($sub['cancel_at']),
            'paid_through' => null,
        ];
        $status = match ($sub['status'] ?? null) {
            'canceled', 'incomplete_expired' => 'canceled',
            'unpaid', 'past_due' => 'past_due',
            'incomplete' => 'pending',
            'active' => ($session['payment_status'] ?? null) === 'paid' ? 'active' : 'pending',
            default => 'review',
        };
        if ($status !== 'active') {
            return $changes + ['status' => $status];
        }

        return $this->paidPeriod($client, $row, $sub, $session, $offer) + $changes;
    }

    private function exclusiveTax(mixed $parts, int $base): ?int
    {
        if (! is_array($parts) || ! array_is_list($parts)) {
            return null;
        }
        $tax = 0;
        foreach ($parts as $part) {
            $amount = $part['amount'] ?? null;
            if (($part['tax_behavior'] ?? null) !== 'exclusive' || ! is_int($amount) || $amount < 0
                || $amount > PHP_INT_MAX - $base - $tax) {
                return null;
            }
            $tax += $amount;
        }

        return $tax;
    }

    /** Compare each renewal with its own invoice. Tax can change after the initial Checkout. */
    private function invoiceTotal(array $invoice, array $line, array $session, int $base): ?int
    {
        $tax = $this->exclusiveTax($invoice['total_taxes'] ?? null, $base);
        if ($tax === null || $tax !== $this->exclusiveTax($line['taxes'] ?? null, $base)
            || ($line['amount'] ?? null) !== $base || ($invoice['subtotal'] ?? null) !== $base
            || ($invoice['subtotal_excluding_tax'] ?? null) !== $base || ($invoice['total_excluding_tax'] ?? null) !== $base
            || ($invoice['automatic_tax']['enabled'] ?? null) !== true || ($invoice['automatic_tax']['status'] ?? null) !== 'complete'
            || ($invoice['total'] ?? null) !== $base + $tax) {
            return null;
        }
        if (($invoice['billing_reason'] ?? null) === 'subscription_create'
            && (($session['automatic_tax']['status'] ?? null) !== 'complete'
                || ($session['total_details']['amount_tax'] ?? null) !== $tax
                || ($session['total_details']['amount_discount'] ?? null) !== 0
                || ($session['total_details']['amount_shipping'] ?? 0) !== 0
                || ($session['amount_total'] ?? null) !== $base + $tax)) {
            return null;
        }

        return $base + $tax;
    }

    private function paidPeriod(PendingRequest $client, object $row, array $sub, array $session, MakerPlusOffer $offer): array
    {
        $invoice = $sub['latest_invoice'] ?? [];
        $item = $this->single($sub['items'] ?? []);
        $line = $this->single($invoice['lines'] ?? []);
        $start = $item['current_period_start'] ?? null;
        $end = $item['current_period_end'] ?? null;
        $base = $offer->cents();
        $amount = $this->invoiceTotal($invoice, $line, $session, $base);
        if ($amount === null || ($sub['automatic_tax']['enabled'] ?? null) !== true || ! empty($sub['trial_end'])
            || ! $this->price($row, $item['price'] ?? [], $base) || ($item['quantity'] ?? null) !== 1
            || ($sub['collection_method'] ?? null) !== 'charge_automatically' || ! empty($sub['pause_collection'])
            || ($invoice['livemode'] ?? null) !== (bool) $row->livemode || ($invoice['customer'] ?? null) !== $sub['customer']
            || ($invoice['parent']['subscription_details']['subscription'] ?? null) !== $sub['id']
            || ! in_array($invoice['billing_reason'] ?? null, ['subscription_create', 'subscription_cycle'], true)
            || ($invoice['currency'] ?? null) !== 'usd' || ($invoice['amount_due'] ?? null) !== $amount
            || ($invoice['status'] ?? null) !== 'paid' || ($invoice['amount_paid'] ?? null) !== $amount
            || ($invoice['amount_remaining'] ?? null) !== 0
            || ($line['livemode'] ?? null) !== (bool) $row->livemode || ($line['currency'] ?? null) !== 'usd'
            || ($line['quantity'] ?? null) !== 1
            || ($line['pricing']['price_details']['price'] ?? null) !== $row->price_id
            || ($line['pricing']['price_details']['product'] ?? null) !== $row->product_id
            || ($line['parent']['subscription_item_details']['subscription_item'] ?? null) !== ($item['id'] ?? '')
            || ($line['parent']['subscription_item_details']['proration'] ?? null) !== false
            || ! is_int($start) || ! is_int($end) || ($line['period']['start'] ?? null) !== $start || ($line['period']['end'] ?? null) !== $end
            || $start > now()->timestamp || $end <= now()->timestamp || $end - $start > 31 * 86400) {
            return ['status' => 'review'];
        }
        $payment = $this->single($invoice['payments'] ?? []);
        $intentId = $payment['payment']['payment_intent'] ?? '';
        if (! preg_match('/^in_[A-Za-z0-9]+$/D', $invoice['id'] ?? '') || ($payment['invoice'] ?? null) !== $invoice['id']
            || ($payment['livemode'] ?? null) !== (bool) $row->livemode || ($payment['currency'] ?? null) !== 'usd'
            || ($payment['status'] ?? null) !== 'paid' || ($payment['amount_paid'] ?? null) !== $amount
            || ($payment['payment']['type'] ?? null) !== 'payment_intent' || ! preg_match('/^pi_[A-Za-z0-9]+$/D', $intentId)) {
            return ['status' => 'review'];
        }
        $intent = $this->read($client->get('payment_intents/'.$intentId, ['expand' => ['latest_charge']]));
        $charge = $intent['latest_charge'] ?? [];
        if (($intent['id'] ?? null) !== $intentId || ($intent['livemode'] ?? null) !== (bool) $row->livemode
            || ($intent['status'] ?? null) !== 'succeeded' || ($intent['amount_received'] ?? null) !== $amount || ($intent['amount'] ?? null) !== $amount
            || ($intent['currency'] ?? null) !== 'usd' || ($intent['customer'] ?? null) !== $sub['customer']
            || ($charge['payment_intent'] ?? null) !== $intentId || ! preg_match('/^ch_[A-Za-z0-9]+$/D', $charge['id'] ?? '')
            || ($charge['customer'] ?? null) !== $sub['customer'] || ($charge['livemode'] ?? null) !== (bool) $row->livemode
            || ($charge['currency'] ?? null) !== 'usd' || ($charge['amount_captured'] ?? null) !== $amount || ($charge['amount'] ?? null) !== $amount
            || ($charge['paid'] ?? null) !== true || ($charge['captured'] ?? null) !== true) {
            return ['status' => 'review'];
        }
        $receipt = ['charge_id' => $charge['id'], 'invoice_id' => $invoice['id']];
        if (($charge['amount_refunded'] ?? null) !== 0 || ($charge['disputed'] ?? null) !== false) {
            return $receipt + ['status' => 'review'];
        }
        $warnings = $this->read($client->get('radar/early_fraud_warnings', ['charge' => $charge['id'], 'limit' => 1]));
        if (($warnings['data'] ?? null) !== [] || ($warnings['has_more'] ?? null) !== false) {
            return $receipt + ['status' => 'review'];
        }

        $until = min($end, $sub['cancel_at'] ?? $end);

        return $receipt + [
            'status' => 'active', 'paid_through' => Carbon::createFromTimestampUTC($until)->toDateTimeString(),
            'totals' => ['offer' => $offer->value, 'subtotal_cents' => $base, 'tax_cents' => $amount - $base, 'total_cents' => $amount],
        ];
    }

    private function single(array $list): array
    {
        return ($list['has_more'] ?? null) === false && count($list['data'] ?? []) === 1 ? $list['data'][0] : [];
    }
}
