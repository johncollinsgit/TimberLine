<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

final class MonthlyAdPayments
{
    public function __construct(private MarketplaceStripePlatform $platform) {}

    public function binding(): array
    {
        return ['account_id' => $this->platform->accountId(), 'livemode' => $this->platform->live(),
            'platform_fingerprint' => $this->platform->fingerprint(), 'api_version' => '2026-12-16.endive'];
    }

    private function client(Operation $period): PendingRequest
    {
        abort_unless(MonthlyAdPilot::enabled(), 423);

        return $this->platform->forOrder($period->payload['binding'])->baseUrl('https://api.stripe.com/v1');
    }

    private function read(Response $response): array
    {
        abort_if($response->status() === 402, 402, 'Payment needs attention.');
        abort_unless($response->successful() && is_array($response->json()), 503, 'Stripe is temporarily unavailable.');

        return $response->json();
    }

    private function metadata(Operation $period): array
    {
        return ['marketplace_monthly_ad' => $period->uuid, 'maker_id' => (string) $period->payload['maker_id']];
    }

    private function sessionId(string $id): bool
    {
        $prefix = $this->platform->live() ? 'live' : 'test';

        return preg_match('/^cs_'.$prefix.'_[a-zA-Z0-9]+$/D', $id) === 1;
    }

    public function checkout(Operation $period, string $returnUrl): array
    {
        $client = $this->client($period);
        $existing = $period->result['session_id'] ?? null;
        $metadata = $this->metadata($period);
        $session = $this->read($existing
            ? $client->get('checkout/sessions/'.$existing)
            : $client->withHeaders(['Idempotency-Key' => 'mm-ad-checkout-'.$period->uuid])->post('checkout/sessions', [
                'mode' => 'payment', 'customer_creation' => 'always', 'billing_address_collection' => 'required',
                'allowed_payment_method_types' => ['card'],
                'line_items' => [['price_data' => ['currency' => 'usd', 'unit_amount' => $period->payload['cents'],
                    'product_data' => ['name' => 'Markets & Makers monthly spotlight'.($this->platform->live() ? '' : ' (sandbox)')]], 'quantity' => 1]],
                'client_reference_id' => $period->uuid, 'metadata' => $metadata,
                'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => $metadata],
                'success_url' => $returnUrl, 'cancel_url' => $returnUrl,
                'adaptive_pricing' => ['enabled' => 'false'], 'integration_identifier' => 'mm_monthly_ads_'.$period->payload['integration_suffix'],
            ]));
        abort_unless(($session['livemode'] ?? null) === $this->platform->live() && ($session['status'] ?? null) === 'open'
            && $this->sessionId($session['id'] ?? '')
            && ($session['client_reference_id'] ?? null) === $period->uuid
            && ($session['metadata'] ?? null) == $metadata
            && preg_match('~\Ahttps://checkout\.stripe\.com/[^[:space:]]+\z~D', $session['url'] ?? ''), 409, 'Check your existing checkout.');

        return ['session_id' => $session['id'], 'url' => $session['url']];
    }

    public function verifyCheckout(Operation $period, string $id): array
    {
        abort_unless($id === ($period->result['session_id'] ?? null)
            && $this->sessionId($id), 409);
        $client = $this->client($period);
        $session = $this->read($client->get('checkout/sessions/'.$id));
        $amount = $period->payload['cents'];
        abort_unless(($session['id'] ?? null) === $id && ($session['mode'] ?? null) === 'payment'
            && ($session['livemode'] ?? null) === $this->platform->live() && ($session['status'] ?? null) === 'complete'
            && ($session['payment_status'] ?? null) === 'paid' && ($session['metadata'] ?? null) == $this->metadata($period)
            && ($session['client_reference_id'] ?? null) === $period->uuid && ($session['currency'] ?? null) === 'usd'
            && ($session['amount_subtotal'] ?? null) === $amount && ($session['amount_total'] ?? null) === $amount
            && preg_match('/^pi_[a-zA-Z0-9]+$/D', $session['payment_intent'] ?? '')
            && preg_match('/^cus_[a-zA-Z0-9]+$/D', $session['customer'] ?? ''), 409, 'Stripe has yet to confirm this payment.');

        return $this->paid($client, $period, $session['payment_intent'], $session['customer']);
    }

    public function closeCheckout(Operation $period): bool
    {
        $id = $period->result['session_id'] ?? '';
        abort_unless($this->sessionId($id), 409, 'We need to confirm the earlier checkout before closing it.');
        $client = $this->client($period);
        $session = $this->read($client->get('checkout/sessions/'.$id));
        abort_unless(($session['id'] ?? null) === $id && ($session['livemode'] ?? null) === $this->platform->live()
            && ($session['metadata'] ?? null) == $this->metadata($period), 409, 'Check this checkout with support.');
        if (($session['status'] ?? null) === 'open') {
            $session = $this->read($client->withHeaders(['Idempotency-Key' => 'mm-ad-close-'.$period->uuid])
                ->post('checkout/sessions/'.$id.'/expire'));
        }

        return ($session['id'] ?? null) === $id && ($session['status'] ?? null) === 'expired';
    }

    public function renew(Operation $period, array $saved, Closure $eligible): ?array
    {
        $client = $this->client($period);
        abort_unless(preg_match('/^cus_[a-zA-Z0-9]+$/D', $saved['customer'] ?? '')
            && preg_match('/^pm_[a-zA-Z0-9]+$/D', $saved['method'] ?? ''), 409);
        $intent = $this->read($client->withHeaders(['Idempotency-Key' => 'mm-ad-renew-'.$period->uuid])
            ->post('payment_intents', [
                'amount' => $period->payload['cents'], 'currency' => 'usd', 'customer' => $saved['customer'],
                'payment_method' => $saved['method'], 'confirm' => 'true', 'off_session' => 'true',
                'capture_method' => 'manual', 'automatic_payment_methods' => ['enabled' => 'true', 'allow_redirects' => 'never'],
                'metadata' => $this->metadata($period),
            ]));
        $id = $intent['id'] ?? '';
        abort_unless(preg_match('/^pi_[a-zA-Z0-9]+$/D', $id), 503);
        $latest = $this->read($client->get('payment_intents/'.$id));
        $this->assertIntent($period, $latest, $id, $saved['customer']);

        if (($latest['status'] ?? null) === 'requires_capture') {
            if (! $eligible()) {
                $this->read($client->replaceHeaders(['Idempotency-Key' => 'mm-ad-void-'.$period->uuid])
                    ->post('payment_intents/'.$id.'/cancel'));

                return null;
            }
            $this->read($client->replaceHeaders(['Idempotency-Key' => 'mm-ad-capture-'.$period->uuid])
                ->post('payment_intents/'.$id.'/capture'));
        }

        return $this->paid($client, $period, $id, $saved['customer']);
    }

    private function assertIntent(Operation $period, array $intent, string $id, string $customer): void
    {
        abort_unless(($intent['id'] ?? null) === $id && ($intent['livemode'] ?? null) === $this->platform->live()
            && ($intent['metadata'] ?? null) == $this->metadata($period)
            && ($intent['customer'] ?? null) === $customer && ($intent['currency'] ?? null) === 'usd'
            && ($intent['amount'] ?? null) === $period->payload['cents'], 409, 'Check this payment.');
    }

    private function paid(PendingRequest $client, Operation $period, string $id, string $customer): array
    {
        $intent = $this->read($client->get('payment_intents/'.$id, ['expand' => ['latest_charge']]));
        $this->assertIntent($period, $intent, $id, $customer);
        $amount = $period->payload['cents'];
        $charge = $intent['latest_charge'] ?? null;
        abort_unless(is_array($charge) && ($intent['status'] ?? null) === 'succeeded'
            && ($intent['amount_received'] ?? null) === $amount
            && preg_match('/^pm_[a-zA-Z0-9]+$/D', $intent['payment_method'] ?? '')
            && preg_match('/^ch_[a-zA-Z0-9]+$/D', $charge['id'] ?? '')
            && ($charge['livemode'] ?? null) === $this->platform->live() && ($charge['payment_intent'] ?? null) === $id
            && ($charge['customer'] ?? null) === $customer && ($charge['currency'] ?? null) === 'usd'
            && ($charge['captured'] ?? null) === true && ($charge['paid'] ?? null) === true
            && ($charge['amount_captured'] ?? null) === $amount
            && ($charge['amount_refunded'] ?? null) === 0, 409, 'Only a verified captured payment opens a placement.');

        return ['intent' => $id, 'customer' => $customer, 'method' => $intent['payment_method'],
            'charge' => $charge['id'], 'paid_cents' => $amount, 'credit_cents' => 0];
    }

    public function credit(Operation $period): ?int
    {
        $receipt = $period->result ?? [];
        $ref = $receipt['charge'] ?? '';
        if (! preg_match('/^ch_[a-zA-Z0-9]+$/D', $ref)) {
            return null;
        }
        $charge = $this->read($this->client($period)->get('charges/'.$ref));
        abort_unless(($charge['id'] ?? null) === $ref && ($charge['livemode'] ?? null) === $this->platform->live()
            && ($charge['amount_captured'] ?? null) === ($receipt['paid_cents'] ?? 0)
            && ($charge['payment_intent'] ?? null) === ($receipt['intent'] ?? ''), 409);
        $credit = $charge['amount_refunded'] ?? null;

        return is_int($credit) && $credit >= 0 && $credit <= $receipt['paid_cents'] ? $credit : null;
    }

    public function refundUndelivered(Operation $period): bool
    {
        $receipt = $period->result;
        $credit = $this->credit($period);
        $client = $this->client($period);
        $reference = $receipt['refund'] ?? null;
        if ($reference) {
            abort_unless(preg_match('/^re_[a-zA-Z0-9]+$/D', $reference), 409);
            $refund = $this->read($client->get('refunds/'.$reference));
        } elseif ($credit === $receipt['paid_cents']) {
            // A prior attempt may have completed before its reference was saved.
            $refunds = $this->read($client->get('refunds', ['charge' => $receipt['charge'], 'limit' => 10]));
            $refund = collect($refunds['data'] ?? [])->first(fn ($item) => ($item['amount'] ?? null) === $receipt['paid_cents']
                && in_array($item['status'] ?? null, ['succeeded', 'pending', 'requires_action'], true));
            abort_unless($refund, 409, 'Review the existing sandbox refund.');
        } else {
            abort_unless($credit === 0, 409, 'Review the existing sandbox refund.');
            $refund = $this->read($client->withHeaders(['Idempotency-Key' => 'mm-ad-unavailable-'.$period->uuid])->post('refunds', [
                'charge' => $receipt['charge'], 'metadata' => $this->metadata($period),
            ]));
        }
        $id = $refund['id'] ?? '';
        // Stripe's Refund object has no mode field. The original charge and account are verified above.
        abort_unless(preg_match('/^re_[a-zA-Z0-9]+$/D', $id) && (! $reference || $id === $reference)
            && ($refund['charge'] ?? null) === $receipt['charge'] && ($refund['payment_intent'] ?? null) === $receipt['intent']
            && ($refund['currency'] ?? null) === 'usd' && ($refund['amount'] ?? null) === $receipt['paid_cents'], 409);
        if (! $reference) {
            $period->update(['result' => [...$receipt, 'refund' => $id]]);
        }

        return ($refund['status'] ?? null) === 'succeeded';
    }
}
