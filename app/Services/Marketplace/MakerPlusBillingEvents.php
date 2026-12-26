<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\PaymentEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Only the dedicated platform signature may admit an event. Existing recovery jobs replay reads only. */
final class MakerPlusBillingEvents
{
    public const PROVIDER = 'maker_plus';

    public function __construct(private MakerPlusStripe $stripe) {}

    public function receive(array $payload, string $raw): ?PaymentEvent
    {
        $object = $payload['data']['object'] ?? [];
        $id = $object['id'] ?? null;
        if (! is_string($id) || isset($object['metadata']['marketplace_checkout'])) {
            return null;
        }
        $session = $subscription = $charge = null;
        $metadata = $object['metadata'] ?? [];
        switch ($payload['type'] ?? null) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
            case 'checkout.session.async_payment_failed':
            case 'checkout.session.expired':
                if (($object['mode'] ?? null) !== 'subscription') {
                    return null;
                }
                $session = $id;
                $subscription = $object['subscription'] ?? null;
                break;
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
            case 'customer.subscription.paused':
            case 'customer.subscription.resumed':
                $subscription = $id;
                break;
            case 'invoice.paid':
            case 'invoice.payment_failed':
            case 'invoice.payment_action_required':
            case 'invoice.voided':
            case 'invoice.marked_uncollectible':
                $parent = $object['parent']['subscription_details'] ?? [];
                $subscription = $parent['subscription'] ?? null;
                $metadata = $parent['metadata'] ?? [];
                break;
            case 'charge.refunded':
                $charge = $id;
                break;
            case 'charge.dispute.created':
            case 'charge.dispute.closed':
            case 'radar.early_fraud_warning.created':
                $charge = $object['charge'] ?? null;
                break;
            default:
                return null;
        }

        [$column, $reference] = $session ? ['session_id', $session] : ($subscription ? ['subscription_id', $subscription] : ['charge_id', $charge]);
        if (! is_string($reference) || $reference === '') {
            return null;
        }
        $query = DB::table(MakerPlusBilling::TABLE)->where('account_id', $payload['account'])->where('livemode', $payload['livemode']);
        $row = (clone $query)->where($column, $reference)->first();
        // An invoice may arrive before Checkout completion. The UUID only identifies a candidate:
        // a fresh read of the original Checkout must still prove both the Customer and Subscription.
        if (! $row && ! $charge && Str::isUuid($metadata['maker_plus'] ?? null)) {
            $row = $query->whereNull($column)->where('uuid', $metadata['maker_plus'])->first();
        }
        if (! $row) {
            return null;
        }
        abort_unless(($object['livemode'] ?? null) === (bool) $row->livemode
            && (! isset($metadata['maker_plus']) || $metadata['maker_plus'] === $row->uuid)
            && (! isset($metadata['maker_id']) || $metadata['maker_id'] === (string) $row->maker_id)
            && (! $row->{$column} || $row->{$column} === $reference)
            && (! $subscription || ! $row->subscription_id || $subscription === $row->subscription_id)
            && (! isset($object['customer']) || ! $row->customer_id || $object['customer'] === $row->customer_id), 422);

        $hash = hash('sha256', $raw);
        $event = PaymentEvent::firstOrCreate([
            'provider' => self::PROVIDER, 'merchant_key' => $row->account_id, 'event_id' => $payload['id'],
        ], [
            'payload_hash' => $hash,
            'payload' => [
                'attempt' => $row->uuid, 'type' => $payload['type'], 'livemode' => $payload['livemode'],
                'session' => $session, 'subscription' => $subscription, 'customer' => $object['customer'] ?? null,
            ],
        ]);
        abort_unless(hash_equals($event->payload_hash, $hash), 409);
        $this->process($event);

        return $event->fresh();
    }

    public function process(PaymentEvent $event): void
    {
        if ($event->status === 'processed' || $event->provider !== self::PROVIDER) {
            return;
        }
        try {
            $payload = $event->payload;
            $row = DB::table(MakerPlusBilling::TABLE)->where('uuid', $payload['attempt'])->firstOrFail();
            abort_unless($event->merchant_key === $row->account_id && $payload['livemode'] === (bool) $row->livemode, 422);
            $changes = $this->stripe->reconcile($row, $payload);
            DB::transaction(function () use ($event, $row, $changes) {
                $locked = PaymentEvent::lockForUpdate()->findOrFail($event->id);
                if ($locked->status === 'processed') {
                    return;
                }
                // If a concurrent worker committed after our read, retry against Stripe again.
                $current = DB::table(MakerPlusBilling::TABLE)->lockForUpdate()->find($row->id);
                abort_unless($current->revision === $row->revision, 409);
                abort_if($current->session_id && $current->session_id !== $changes['session_id'], 409);
                abort_if(in_array($current->status, ['expired', 'canceled'], true) && $changes['status'] !== $current->status, 409);
                $totals = $changes['totals'] ?? [];
                unset($changes['totals']);
                DB::table(MakerPlusBilling::TABLE)->where('id', $row->id)->update([
                    ...$changes, 'revision' => $row->revision + 1, 'updated_at' => now(),
                ]);
                Audit::create(['action' => 'maker_plus.reconciled', 'subject_id' => $row->maker_id, 'details' => [
                    'attempt' => $row->uuid, 'event' => $event->event_id, 'previous' => $row->status,
                    'previous_paid_through' => $row->paid_through, 'status' => $changes['status'],
                    'paid_through' => $changes['paid_through'] ?? null, 'invoice' => $changes['invoice_id'] ?? null,
                    'charge' => $changes['charge_id'] ?? null, 'cancel_at_period_end' => $changes['cancel_at_period_end'] ?? false,
                    ...$totals,
                ]]);
                $locked->update(['status' => 'processed', 'processed_at' => now(),
                    'failure_code' => $changes['status'] === 'review' ? 'maker_plus_payment_review' : null]);
            }, 3);
        } catch (\Throwable) {
            PaymentEvent::whereKey($event->id)->where('status', '!=', 'processed')
                ->update(['status' => 'failed', 'failure_code' => 'maker_plus_reconciliation_required']);
        }
    }
}
