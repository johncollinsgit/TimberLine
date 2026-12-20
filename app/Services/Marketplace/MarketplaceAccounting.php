<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\OrganizerPickupStatement;
use App\Models\Marketplace\Statement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only USD projection of captured platform orders. Holds, shipping credits,
 * tax and label costs stay out of platform margin. No available balance, merchant
 * receipts, authorization holds or estimated processing fees enter this ledger.
 */
final class MarketplaceAccounting
{
    private const AMOUNTS = [
        'captured_cents', 'refunded_cents', 'net_cents', 'tax_cents', 'shipping_cents',
        'maker_cents', 'pending_cents', 'eligible_cents', 'transferred_cents', 'deposited_cents',
        'reversed_cents', 'receivable_cents', 'organizer_cents', 'postage_cents',
        'platform_cents', 'protected_cents',
    ];

    public function __construct(private MarketplaceStripePlatform $platform, private MarketplaceOrders $orders) {}

    /** Consumers must stop on !ok. A partial ledger is never evidence of available funds. */
    public function report(): array
    {
        $report = ['live' => $this->platform->live(), 'currency' => 'USD', 'orders' => 0,
            'ok' => false, 'issues' => [], 'rows' => [], 'totals' => array_fill_keys(self::AMOUNTS, 0)];
        if (! $this->platform->enabled() || ! ($store = app(MarketplaceAccess::class)->store())) {
            $report['issues'][] = 'Verify the Markets & Makers payment account and site.';

            return $report;
        }

        return DB::transaction(function () use ($report, $store) {
            $seen = $balances = $statements = [];
            if (Order::where('provider', 'stripe')->where('status', 'paid')->where('test_mode', ! $report['live'])
                ->whereDoesntHave('checkout', fn ($q) => $q->where('provider', 'stripe'))->exists()) {
                $report['issues'][] = 'Find the original checkout for each paid marketplace order.';
            }
            $payments = Checkout::where('provider', 'stripe')->where(fn ($q) => $q->where('status', 'paid')
                ->orWhereHas('order', fn ($q) => $q->where('provider', 'stripe')->where('status', 'paid')))
                ->with(['order.lines.eventPickup', 'order.lines.returns'])->lazyByIdDesc(100);
            foreach ($payments as $checkout) {
                $source = $checkout->snapshot['merchant'] ?? [];
                if (($source['livemode'] ?? null) === ! $report['live']
                    || (isset($source['account_id']) && $source['account_id'] !== $this->platform->accountId())) {
                    continue;
                }
                // Historical direct Connect orders belong to their original integration.
                if (empty($source['stripe_platform']) && ! empty($source['platform_fingerprint'])
                    && $source['platform_fingerprint'] !== $this->platform->fingerprint()) {
                    continue;
                }
                $order = $checkout->order;
                if (($source['stripe_platform'] ?? null) !== true || ($source['account_id'] ?? null) !== $this->platform->accountId()
                    || ($source['store_id'] ?? null) !== $store->id || ($source['tenant_id'] ?? null) !== $store->tenant_id
                    || ($source['platform_fingerprint'] ?? null) !== $this->platform->fingerprint()
                    || ($source['livemode'] ?? null) !== $report['live'] || ! $order || $order->test_mode !== ! $report['live']
                    || $order->provider !== 'stripe' || $order->status !== 'paid' || $order->currency !== 'USD'
                    || $checkout->status !== 'paid' || ! $checkout->paid_at || ! filled($checkout->provider_payment_ref)
                    || $checkout->provider_payment_ref !== ($checkout->provider_cart['payment_intent_id'] ?? null)
                    || isset($seen[$checkout->provider_payment_ref])) {
                    $report['issues'][] = 'Match each captured payment to one verified marketplace order.';

                    continue;
                }
                $seen[$checkout->provider_payment_ref] = true;
                $order->setRelation('checkout', $checkout);
                $row = $this->project($order, $balances, $statements);
                if ($row['review']) {
                    $report['issues'][] = 'Review order #'.$order->id.' before moving funds.';
                }
                $report['rows'][] = $row;
                $report['orders']++;
                foreach (self::AMOUNTS as $key) {
                    $report['totals'][$key] += $row[$key];
                }
            }
            foreach ($statements as $proof) {
                if ($proof['remaining'] !== 0 || $proof['matches']) {
                    $report['issues'][] = 'Match the full maker statement to this marketplace.';
                }
            }
            $report['issues'] = array_values(array_unique($report['issues']));
            $report['ok'] = ! $report['issues'];

            return $report;
        });
    }

    private function project(Order $order, array &$balances, array &$statements): array
    {
        $checkout = $order->checkout;
        $row = ['order_id' => $order->id, 'checkout_id' => $checkout->id, 'number' => $order->number,
            'binding' => hash('sha256', json_encode([$checkout->uuid, $checkout->provider_payment_ref,
                $checkout->provider_cart['charge_id'] ?? null, $checkout->snapshot['nonce'] ?? null], JSON_THROW_ON_ERROR)),
            'paid_at' => $checkout->paid_at->toIso8601String(), 'processing_cost_cents' => $order->processing_cost_cents,
            'review' => $this->orders->financialReviewPending($order), ...array_fill_keys(self::AMOUNTS, 0)];
        $row['captured_cents'] = $order->total_cents;
        $row['shipping_cents'] = $order->remainingShippingCents();
        $lines = $order->lines;
        $gross = $lines->sum(fn ($line) => $line->quantity * $line->unit_price_cents);
        $snapshot = $checkout->snapshot;
        $cart = $checkout->provider_cart;
        $settled = $cart['settled_lines'] ?? [];
        if ($lines->isEmpty() || $gross !== $order->merchandise_cents || $lines->sum('discount_cents') !== $order->discount_cents
            || $order->total_cents <= 0 || $order->processing_cost_cents > $order->total_cents
            || $gross - $order->discount_cents + $order->shipping_cents + $order->tax_cents !== $order->total_cents
            || $row['shipping_cents'] < 0 || $order->processing_cost_cents < 0
            || ($snapshot['shipping_cents'] ?? $order->shipping_cents) !== $order->shipping_cents
            || ($snapshot['shipping_subsidy_cents'] ?? $order->shipping_subsidy_cents) !== $order->shipping_subsidy_cents
            || ($checkout->provider_order_gid && $checkout->provider_order_gid !== $order->provider_order_gid)
            || ($checkout->provider_session_ref && $checkout->provider_session_ref !== $order->provider_order_gid)
            || (isset($snapshot['lines']) && count($snapshot['lines']) !== $lines->count())
            || $lines->sum('shipping_credit_cents') !== $order->shipping_cents + $order->shipping_subsidy_cents
            || ($settled && (count($settled) !== $lines->count()
                || array_sum(array_column($settled, 'amount_total')) + $order->shipping_cents + ($cart['shipping_tax_cents'] ?? 0) !== $order->total_cents))
            || (($snapshot['manual_card'] ?? false) && ($checkout->provider_session_ref !== $checkout->provider_payment_ref
                || $order->provider_order_gid !== $checkout->provider_payment_ref || ! preg_match('/^tax_[A-Za-z0-9]+$/D', $cart['tax_record']['id'] ?? '')
                || ($cart['tax_record']['total'] ?? null) !== $order->total_cents || ($cart['tax_record']['tax'] ?? null) !== $order->tax_cents))) {
            $row['review'] = true;
        }

        $entries = LedgerEntry::whereIn('order_line_id', $lines->modelKeys())->get()->groupBy('order_line_id');
        $ops = Operation::whereIn('subject_id', $lines->modelKeys())->whereIn('kind', ['native_refund', MarketplaceRefundRecovery::KIND])
            ->get()->groupBy('subject_id');
        $refundedShipping = $retained = 0;
        $shippingTax = $order->shipping_cents ? intdiv(($cart['shipping_tax_cents'] ?? 0) * ($order->shipping_cents - $row['shipping_cents']), $order->shipping_cents) : 0;
        if ($ops->flatten(1)->where('kind', 'native_refund')->where('result.status', 'succeeded')->sum('payload.shipping_tax_cents') !== $shippingTax) {
            $row['review'] = true;
        }
        $items = collect($snapshot['lines'] ?? [])->keyBy('listing_id');
        foreach ($lines as $line) {
            if ($line->quantity <= 0 || $line->refunded_quantity < 0 || $line->refunded_quantity > $line->quantity) {
                $row['review'] = true;

                continue;
            }
            $item = $items->get($line->listing_id);
            if (($items->isNotEmpty() && (! $item || ($item['maker_id'] ?? null) !== $line->maker_id || ($item['quantity'] ?? null) !== $line->quantity
                || ($item['price_cents'] ?? null) !== $line->unit_price_cents || ($item['maker_total_cents'] ?? ($item['maker_cents'] ?? -1) * $line->quantity) !== $line->makerTotalCents()
                || $line->discount_cents !== ($item['discount_unit_cents'] ?? -1) * $line->quantity
                || isset($item['pickup_terms']) !== (bool) $line->eventPickup))
                || ($settled && ($settled[$line->listing_id]['id'] ?? null) !== $line->provider_line_gid)
                || $line->returns->contains(fn ($return) => $return->status !== 'declined' && ! $return->refundConfirmed())) {
                $row['review'] = true;
            }
            $retained += $line->netMerchandiseCents();
            if ($line->eventPickup) {
                $this->organizer($line, $row);
            }
            $ledger = $entries->get($line->id, collect());
            $operations = $ops->get($line->id, collect());
            $refundedShipping += $this->refunds($order, $line, $ledger, $operations, $row);
            $balances[$line->maker_id] ??= app(MarketplaceMakerSettlements::class)->balance($line->maker_id, $order->test_mode);
            $this->allocate($order, $line, $ledger, $operations, $balances[$line->maker_id], $statements, $row);
        }

        $row['net_cents'] = $order->total_cents - $row['refunded_cents'];
        $row['tax_cents'] = $row['net_cents'] - $retained - $row['shipping_cents'];
        $row['platform_cents'] = $row['net_cents'] - $row['maker_cents'] - $row['tax_cents'] - $row['organizer_cents'] - $row['postage_cents'];
        if ($refundedShipping !== $order->shipping_cents - $row['shipping_cents'] || $row['net_cents'] < 0
            || $row['tax_cents'] < 0 || $row['tax_cents'] > $order->tax_cents || $row['postage_cents'] < 0
            || $row['maker_cents'] !== $row['pending_cents'] + $row['eligible_cents'] + $row['transferred_cents']
                + $row['deposited_cents'] - $row['receivable_cents']) {
            $row['review'] = true;
        }
        $row['protected_cents'] += max(0, $row['tax_cents']) + max(0, $row['postage_cents']);
        if ($row['review']) {
            $row['protected_cents'] = max($row['protected_cents'], $order->total_cents);
            $row['pending_cents'] += $row['eligible_cents'];
            $row['eligible_cents'] = 0;
        }

        return $row;
    }

    /** Earmark the organizer share up front. Only a recorded payment reduces the liability. */
    private function organizer(OrderLine $line, array &$row): void
    {
        $pickup = $line->eventPickup;
        $share = $pickup->terms['organizer_total_cents'] ?? null;
        if (! is_int($share) || $share < 0) {
            $row['review'] = true;

            return;
        }
        $earned = max($pickup->organizer_accrued_cents, $share - intdiv($share * $line->refunded_quantity, $line->quantity));
        $row['organizer_cents'] += $earned;
        $entries = DB::table('marketplace_pickup_organizer_entries')->where('order_line_id', $line->id)->get();
        if ($entries->sum('amount_cents') !== $pickup->organizer_accrued_cents
            || $entries->contains(fn ($entry) => $entry->identity_id !== $pickup->organizer_identity_id)) {
            $row['review'] = true;
        }
        $paid = 0;
        foreach ($entries->whereNotNull('statement_id')->groupBy('statement_id') as $id => $credits) {
            $statement = OrganizerPickupStatement::find($id);
            if (! $statement || $statement->identity_id !== $pickup->organizer_identity_id) {
                $row['review'] = true;
            } elseif ($statement->status === 'paid') {
                $total = DB::table('marketplace_pickup_organizer_entries')->where('statement_id', $id)->sum('amount_cents');
                if (! $statement->paid_at || ! $statement->paid_by || ! filled($statement->payment_reference) || (int) $total !== $statement->amount_cents) {
                    $row['review'] = true;
                } else {
                    $paid += $credits->sum('amount_cents');
                }
            }
        }
        $row['protected_cents'] += max(0, $earned - $paid);
    }

    /** Prove the buyer refund independently of the maker debit, including rounding on partial refunds. */
    private function refunds(Order $order, OrderLine $line, Collection $entries, Collection $ops, array &$row): int
    {
        $shipping = $units = $itemRefund = 0;
        $checkout = $order->checkout;
        $amount = $checkout->provider_cart['settled_lines'][$line->listing_id]['amount_total'] ?? null;
        $debits = $entries->where('kind', 'refund')->keyBy('source_key');
        foreach ($ops->where('kind', 'native_refund') as $op) {
            $result = $op->result;
            $data = $op->payload;
            if ($op->status === 'completed' && in_array($result['status'] ?? null, ['failed', 'canceled'], true)) {
                continue;
            }
            $id = $result['id'] ?? null;
            $qty = $data['quantity'] ?? null;
            $ship = $data['shipping_cents'] ?? null;
            if ($op->status !== 'completed' || ($result['status'] ?? null) !== 'succeeded' || ! is_string($id) || ! $id
                || ($result['currency'] ?? null) !== 'usd' || ! is_int($result['amount'] ?? null) || $result['amount'] <= 0
                || $result['amount'] !== ($data['expected_cents'] ?? null)
                || ($result['payment_intent'] ?? null) !== $checkout->provider_payment_ref
                || ($data['payment_intent'] ?? null) !== $checkout->provider_payment_ref
                || ($result['metadata']['marketplace_checkout'] ?? null) !== $checkout->uuid
                || ($result['metadata']['marketplace_refund'] ?? null) !== $op->uuid
                || ! is_int($qty) || $qty < 0 || ! is_int($ship) || $ship < 0
                || ($ship && ($order->shipping_refunds[$id]['amount_cents'] ?? null) !== $ship)
                || ($qty && ! $debits->pull('native-refund:'.$id.':'.$line->id))) {
                $row['review'] = true;

                continue;
            }
            $row['refunded_cents'] += $result['amount'];
            $units += $qty;
            $shipping += $ship;
            $itemRefund += $result['amount'] - $ship - ($data['shipping_tax_cents'] ?? 0);
        }
        if ($debits->isNotEmpty() || $units !== $line->refunded_quantity
            || ($units && ! is_int($amount)) || $itemRefund !== intdiv(($amount ?? 0) * $units, $line->quantity)) {
            $row['review'] = true;
        }

        return $shipping;
    }

    /** Keep each line's debt separate. A debit on one sale cannot spend another maker's earnings. */
    private function allocate(Order $order, OrderLine $line, Collection $entries, Collection $ops, array &$balance, array &$statements, array &$row): void
    {
        $sale = $entries->firstWhere('source_key', 'sale:'.$line->id);
        $shipping = $entries->where('kind', 'shipping');
        $shippingDebits = $entries->where('kind', 'shipping_refund')->keyBy('source_key');
        foreach ($order->shipping_refunds ?? [] as $id => $refund) {
            $credit = $refund['credits'][$line->id] ?? 0;
            if (array_sum($refund['credits'] ?? []) + ($refund['platform_cost_cents'] ?? 0) !== $refund['amount_cents']
                || ($credit && $shippingDebits->pull('shiprefund:'.$id.':'.$line->id)?->amount_cents !== -$credit)) {
                $row['review'] = true;
            }
        }

        $cases = $ops->where('kind', MarketplaceRefundRecovery::KIND)->keyBy('uuid');
        if ($sale?->kind !== 'merchandise' || $sale->amount_cents !== $line->makerTotalCents()
            || $entries->where('kind', 'merchandise')->count() !== 1
            || $sale->amount_cents + $entries->where('kind', 'refund')->sum('amount_cents') !== $line->retainedMakerCents()
            || $shipping->sum('amount_cents') !== $line->shipping_credit_cents || $shippingDebits->isNotEmpty()
            || $cases->contains(fn ($op) => $op->status !== 'completed'
                || ($op->payload['order_id'] ?? null) !== $line->order_id || ($op->payload['maker_id'] ?? null) !== $line->maker_id
                || ($op->payload['live'] ?? null) !== $this->platform->live())) {
            $row['review'] = true;
        }
        $outstanding = $eligible = 0;
        foreach ($entries as $entry) {
            $amount = $entry->amount_cents;
            if ($entry->maker_id !== $line->maker_id || ! match ($entry->kind) {
                'merchandise' => $amount >= 0,
                'shipping' => $amount > 0 && $entry->source_key === 'shipping:'.$line->id,
                'refund', 'shipping_refund' => $amount <= 0,
                'postage' => $amount < 0,
                'postage_void', 'transfer_reversal' => $amount > 0,
                'postage_adjustment' => $amount !== 0,
                'cancellation_fee' => $amount < 0 && ($cases->get(substr($entry->source_key, strlen('cancel-fee:')))?->result['fee_cents'] ?? null) === -$amount,
                default => false,
            }) {
                $row['review'] = true;
            }
            if (str_starts_with($entry->kind, 'postage')) {
                $row['postage_cents'] -= $amount;
            }
            if ($entry->kind !== 'transfer_reversal') {
                $row['maker_cents'] += $amount;
            }
            if ($entry->statement_id) {
                $proof = $statements[$entry->statement_id] ??= $this->statement($entry->statement_id);
                $statements[$entry->statement_id]['remaining'] -= $amount;
                if ($proof['maker'] !== $line->maker_id || $proof['review']) {
                    $row['review'] = true;
                }
                if ($proof['bucket']) {
                    $row[$proof['bucket']] += $amount;

                    continue;
                }
            } elseif ($entry->eligible_at?->lte(now())) {
                $eligible += $amount;
            }
            $outstanding += $amount;
        }

        // A verified Stripe reversal settles the existing maker refund debit once.
        // Reverse the original transfer bucket, never book a second sale or fee.
        foreach ($entries->where('kind', 'transfer_reversal') as $entry) {
            $key = substr($entry->source_key, strlen('stripe-reversal:'));
            $original = $cases->first(function ($case) use ($statements, $key, $entry) {
                $match = $statements[$case->payload['statement_id'] ?? 0]['matches'][$key] ?? null;

                return ($match['review'] ?? null) === $case->uuid && ($match['amount'] ?? null) === $entry->amount_cents;
            });
            $bucket = $statements[$original?->payload['statement_id'] ?? 0]['bucket'] ?? null;
            if (! $bucket) {
                $row['review'] = true;

                continue;
            }
            unset($statements[$original->payload['statement_id']]['matches'][$key]);
            $row[$bucket] -= $entry->amount_cents;
            $row['reversed_cents'] += $entry->amount_cents;
        }

        $hold = $balance['initial_hold'] ? app(MarketplaceMakerSettlements::class)->initialHoldDays() : 0;
        $paid = $order->checkout->paid_at;
        // Weekly deployments use the original per-sale hold until the business-day scheduler ships.
        $release = class_exists(MarketplacePayoutCalendar::class)
            ? MarketplacePayoutCalendar::eligibleAt($paid, $hold)
            : $paid->copy()->addDays($hold);
        $ready = ! $balance['paused'] && $line->fulfilled_at && $line->fulfillment_status === 'fulfilled'
            && $release->lte(now());
        // Prior refund debt limits a maker's release but cannot reduce protected funds.
        $available = $ready ? max(0, min($outstanding, $eligible, $balance['eligible'])) : 0;
        $balance['eligible'] -= $available;
        $row['receivable_cents'] += max(0, -$outstanding);
        $row['protected_cents'] += max(0, $outstanding);
        $row['eligible_cents'] += $available;
        $row['pending_cents'] += max(0, $outstanding) - $available;
    }

    /** An assigned or sending statement still encumbers platform cash. Verify both records before releasing it. */
    private function statement(int $id): array
    {
        $statement = Statement::find($id);
        $proof = ['remaining' => $statement?->amount_cents, 'maker' => $statement?->maker_id,
            'bucket' => null, 'review' => true, 'matches' => []];
        if (! $statement) {
            return $proof;
        }
        $ops = Operation::where('subject_id', $id)->whereIn('kind', [MarketplaceMakerSettlements::KIND, 'mm_reversal_check'])->get();
        $sends = $ops->where('kind', MarketplaceMakerSettlements::KIND);
        $send = $sends->first();
        $request = $send?->payload['request'] ?? [];
        if ($sends->count() !== 1 || ($send->payload['source'] ?? null) !== $this->platform->accountId()
            || ($send->payload['live'] ?? null) !== $this->platform->live() || ($send->payload['maker_id'] ?? null) !== $statement->maker_id
            || ($request['amount'] ?? null) !== $statement->amount_cents || $statement->amount_cents <= 0
            || ($request['currency'] ?? null) !== 'usd' || ! preg_match('/^acct_[a-zA-Z0-9]+$/D', $request['destination'] ?? '')
            || ($request['transfer_group'] ?? null) !== 'mm_statement_'.$statement->uuid) {
            return $proof;
        }
        if ($statement->status === 'sending' && $send->status === 'sending') {
            $proof['review'] = false;

            return $proof;
        }
        $transfer = $send->result['transfer_id'] ?? null;
        $check = $ops->firstWhere('kind', 'mm_reversal_check');
        if (! MarketplacePayoutReconciliation::matchesStatement($send, $statement)
            || ($check && ($check->status !== 'completed' || ($check->payload['transfer'] ?? null) !== $transfer
                || ($check->payload['live'] ?? null) !== $this->platform->live()))) {
            return $proof;
        }
        $proof['matches'] = $check?->result['matches'] ?? [];
        if ($statement->status === 'paid' && $statement->paid_at && $send->status === 'deposited'
            && preg_match('/^po_[a-zA-Z0-9]+$/D', $send->result['payout_id'] ?? '')
            && ! in_array($send->result['payout_id'], $send->result['failed_payout_ids'] ?? [], true)) {
            $proof['bucket'] = 'deposited_cents';
            $proof['review'] = false;
        } elseif ($statement->status === 'transferred' && $send->status === 'transferred') {
            $proof['bucket'] = 'transferred_cents';
            $proof['review'] = false;
        }

        return $proof;
    }
}
