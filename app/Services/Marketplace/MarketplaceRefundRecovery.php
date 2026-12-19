<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** A refund already creates a supplier debit. Only add a verified fee or credit for money returned by Stripe. */
class MarketplaceRefundRecovery
{
    public const KIND = 'mm_refund_recovery';

    private const REVERSAL = 'mm_reversal_check';

    public function __construct(private MarketplaceCancellationTerms $terms, private MarketplaceStripePlatform $platform) {}

    /** Called under the settings/order lock with a confirmed refund and the original net-earnings debit. */
    public function record(OrderLine $line, LedgerEntry $debit, string $refundId, ?Operation $refund = null): void
    {
        $order = $line->order;
        if ($order->provider !== 'stripe' || ($order->checkout?->snapshot['merchant']['stripe_platform'] ?? false) !== true) {
            return;
        }
        $consent = $refund ? $this->terms->agreedAtCheckout($line) : null;
        $credit = LedgerEntry::where('source_key', ($refund ? 'sale:' : 'shipping:').$line->id)
            ->where('maker_id', $line->maker_id)->where('order_line_id', $line->id)->first();
        $statement = $credit?->statement_id ? Statement::find($credit->statement_id) : null;
        $sent = $statement && in_array($statement->status, ['sending', 'transferred', 'paid', 'payout_failed'], true);
        if (! $sent && ! $consent) {
            return; // Ordinary untransferred refunds already net out in the existing ledger.
        }
        $itemAmount = $refund ? $refund->payload['expected_cents'] - $refund->payload['shipping_cents']
            - ($refund->payload['shipping_tax_cents'] ?? $order->shippingRefundTaxCents($refund->payload['shipping_cents'])) : 0;
        Operation::firstOrCreate([
            'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:refund:'.$debit->source_key)->toString(),
        ], [
            'kind' => self::KIND, 'subject_id' => $line->id, 'status' => 'review',
            'payload' => ['refund_id' => $refundId, 'refund_uuid' => $refund?->uuid, 'receipt' => $consent,
                'statement_id' => $sent ? $statement->id : null, 'maker_id' => $line->maker_id,
                'debit_id' => $debit->id, 'credit_id' => $credit?->id, 'item_cents' => $itemAmount,
                'refund_cents' => $refund?->payload['expected_cents'] ?? null,
                'live' => ! $order->test_mode, 'order_id' => $order->id],
        ]);
    }

    public function assertReady(int $makerId, bool $test): void
    {
        $lines = OrderLine::where('maker_id', $makerId)->whereHas('order', fn ($q) => $q->where('test_mode', $test));
        $review = Operation::where('kind', self::KIND)->whereIn('subject_id', $lines->select('id'))->where('status', '!=', 'completed');
        $reversals = Operation::where('kind', self::REVERSAL)->where('status', 'review')
            ->whereIn('subject_id', Statement::where('maker_id', $makerId)->select('id'));
        abort_if($review->exists() || $reversals->lazyById()->contains(fn ($op) => $op->payload['live'] === ! $test),
            409, 'Review this maker’s refunded orders and Stripe reversals before paying out.');
    }

    public function resolve(int $id, User $actor, string $cause, string $evidence): Operation
    {
        abort_unless(config('marketplace.checkout_provider') === 'everbranch'
            && app(MarketplaceAccess::class)->canConfirmOrganizer($actor), 403);
        abort_unless(in_array($cause, ['buyer', 'marketplace', 'unfulfilled', 'incorrect'], true) && mb_strlen(trim($evidence)) >= 12, 422);
        $case = Operation::where('kind', self::KIND)->findOrFail($id);
        if ($case->status === 'completed') {
            abort_unless($case->result['cause'] === $cause, 409);

            return $case;
        }
        $data = $case->payload;
        $line = OrderLine::where('maker_id', $data['maker_id'])->where('order_id', $data['order_id'])->findOrFail($case->subject_id);
        $order = $line->order;
        $merchant = $order->checkout->snapshot['merchant'];
        abort_unless($case->status === 'review' && $order->provider === 'stripe' && $order->status === 'paid'
            && ($merchant['stripe_platform'] ?? false) === true && $merchant['platform_fingerprint'] === $this->platform->fingerprint()
            && $data['live'] === ! $order->test_mode && $data['live'] === $this->platform->live()
            && ! isset($order->fulfillment_details['stripe_disputes']), 409);
        $transfer = $this->originalTransfer($case);
        if ($transfer) {
            $this->syncTransfer($transfer);
        }
        $proof = ['fee_cents' => 0];
        if (in_array($cause, ['unfulfilled', 'incorrect'], true)) {
            abort_unless($data['receipt'] && $data['receipt'] === $this->terms->agreedAtCheckout($line), 409, 'The original sale has no applicable cancellation agreement.');
            $proof = $this->feeEvidence($order, $case);
        }

        return DB::transaction(function () use ($case, $order, $actor, $cause, $evidence, $proof, $transfer) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Operation::lockForUpdate()->findOrFail($case->id);
            $current = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($locked->status === 'review' && $locked->payload === $case->payload && $transfer === $this->originalTransfer($locked)
                && ! isset($current->fulfillment_details['stripe_disputes']), 409);
            $debit = $this->debit($locked);
            if ($proof['fee_cents'] > 0) {
                LedgerEntry::create(['source_key' => 'cancel-fee:'.$locked->uuid, 'kind' => 'cancellation_fee',
                    'amount_cents' => -$proof['fee_cents'], 'order_line_id' => $debit->order_line_id, 'maker_id' => $debit->maker_id]);
            }
            $locked->update(['status' => 'completed', 'actor_user_id' => $actor->id,
                'result' => [...$proof, 'cause' => $cause, 'evidence' => trim($evidence), 'transfer' => $transfer]]);
            Audit::create(['actor_user_id' => $actor->id, 'action' => 'refund.recovery_reviewed', 'subject_id' => $current->id,
                'details' => ['review' => $locked->uuid, 'cause' => $cause, 'fee_cents' => $proof['fee_cents']]]);
            app(MarketplaceOrders::class)->releaseEarnings($current);

            return $locked;
        });
    }

    private function debit(Operation $case): LedgerEntry
    {
        return LedgerEntry::where('maker_id', $case->payload['maker_id'])->where('order_line_id', $case->subject_id)
            ->whereIn('kind', ['refund', 'shipping_refund'])->where('amount_cents', '<=', 0)->findOrFail($case->payload['debit_id']);
    }

    private function originalTransfer(Operation $case): ?string
    {
        if (! $id = $case->payload['statement_id']) {
            return null;
        }
        $statement = Statement::where('maker_id', $case->payload['maker_id'])->findOrFail($id);
        if ($statement->status === 'released') {
            return null;
        }
        abort_unless(in_array($statement->status, ['transferred', 'paid', 'payout_failed'], true)
            && $statement->entries()->whereKey($case->payload['credit_id'])->where('order_line_id', $case->subject_id)->exists()
            && filled($statement->bank_reference), 409, 'Reconcile the original payment before reviewing this refund.');

        return str_starts_with($statement->bank_reference, 'tr_') ? $statement->bank_reference : null;
    }

    private function feeEvidence(Order $order, Operation $case): array
    {
        $data = $case->payload;
        $checkout = $order->checkout;
        $client = $this->platform->forOrder($checkout->snapshot['merchant']);
        $intent = $checkout->provider_payment_ref;
        $id = $data['refund_id'];
        abort_unless($intent && $intent === ($checkout->provider_cart['payment_intent_id'] ?? null)
            && preg_match('/^re_[A-Za-z0-9]+$/D', $id) && $data['item_cents'] > 0
            && $data['item_cents'] <= $data['refund_cents'] && $data['refund_cents'] <= $order->total_cents, 409);
        $refund = $client->get(MarketplaceSupplierTransfers::API.'refunds/'.$id, ['expand' => ['balance_transaction']]);
        $chargeId = $refund->json('charge');
        abort_unless($refund->successful() && $refund->json('id') === $id && $refund->json('status') === 'succeeded'
            && $refund->json('currency') === 'usd' && $refund->json('payment_intent') === $intent
            && $refund->json('metadata.marketplace_refund') === $data['refund_uuid'] && $refund->json('metadata.marketplace_checkout') === $checkout->uuid
            && $refund->json('amount') === $data['refund_cents'] && preg_match('/^ch_[a-zA-Z0-9]+$/D', $chargeId ?? ''), 409);
        $charge = $client->get(MarketplaceSupplierTransfers::API.'charges/'.$chargeId, ['expand' => ['balance_transaction']]);
        abort_unless($charge->successful() && $charge->json('id') === $chargeId && $charge->json('payment_intent') === $intent
            && $charge->json('amount_captured') === $order->total_cents && $charge->json('currency') === 'usd'
            && $charge->json('livemode') === $data['live'] && $charge->json('payment_method_details.type') === 'card'
            && $charge->json('paid') === true && $charge->json('disputed') === false, 409);
        $paid = $charge->json('balance_transaction');
        $returned = $refund->json('balance_transaction');
        abort_unless(($paid['source'] ?? null) === $chargeId && ($returned['source'] ?? null) === $id
            && preg_match('/^txn_[a-zA-Z0-9]+$/D', $paid['id'] ?? '') && preg_match('/^txn_[a-zA-Z0-9]+$/D', $returned['id'] ?? '')
            && ($paid['currency'] ?? null) === 'usd' && ($returned['currency'] ?? null) === 'usd' && ($paid['amount'] ?? null) === $order->total_cents
            && ($returned['amount'] ?? null) === -$refund->json('amount') && is_int($paid['fee'] ?? null) && is_int($returned['fee'] ?? null)
            && is_array($paid['fee_details'] ?? null), 409, 'Wait for the original processing and refund costs from Stripe.');
        $fee = collect($paid['fee_details'])->whereStrict('type', 'stripe_fee')->whereStrict('currency', 'usd')->sum('amount');
        abort_unless(is_int($fee) && $fee >= 0 && $fee <= $paid['fee'] && $paid['fee'] <= $paid['amount']
            && array_sum(array_column($paid['fee_details'], 'amount')) === $paid['fee'], 409);
        // Round down. Keep fractional cents, shipping and non-card costs with the marketplace.
        $share = intdiv($fee * $data['item_cents'], $order->total_cents);

        return ['fee_cents' => max(0, $share + min(0, $returned['fee'])), 'charge_transaction' => $paid['id'],
            'refund_transaction' => $returned['id'], 'card_cost_cents' => $fee, 'refund_fee_cents' => $returned['fee']];
    }

    public function verifyBeforeTransfer(Order $order, ?int $makerId = null): void
    {
        $lines = $order->lines()->when($makerId, fn ($query) => $query->where('maker_id', $makerId));
        $cases = Operation::where('kind', self::KIND)->whereIn('subject_id', $lines->select('id'))->get();
        foreach ($cases->map(fn ($case) => $this->originalTransfer($case))->filter()->unique() as $transfer) {
            $this->syncTransfer($transfer);
        }
    }

    /** Signed transfer.reversed callbacks and payout preflight both re-read the original transfer. */
    public function syncTransfer(string $id): void
    {
        abort_unless(preg_match('/^tr_[a-zA-Z0-9]+$/D', $id), 422);
        $statement = Statement::where('bank_reference', $id)->first();
        if (! $statement || $statement->bank_reference !== $id) {
            return;
        }
        $transfer = Operation::where('subject_id', $statement->id)->whereIn('kind', [MarketplaceMakerSettlements::KIND, 'mm_supplier_transfer'])->firstOrFail();
        $request = $transfer->payload['request'];
        $live = $transfer->payload['live'] ?? true;
        abort_unless($live === $this->platform->live() && $transfer->payload['source'] === $this->platform->accountId()
            && $transfer->payload['maker_id'] === $statement->maker_id && $transfer->result['transfer_id'] === $id
            && $request['transfer_group'] === 'mm_statement_'.$statement->uuid && $request['amount'] === $statement->amount_cents, 409);

        // A failed or ambiguous lookup leaves a durable hold for this maker and payment mode.
        $check = DB::transaction(function () use ($statement, $id, $live) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();

            return Operation::updateOrCreate([
                'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:reversal:{$id}:".$this->platform->fingerprint())->toString(),
            ], ['kind' => self::REVERSAL, 'status' => 'review', 'subject_id' => $statement->id,
                'payload' => ['transfer' => $id, 'live' => $live, 'attempt' => (string) \Illuminate\Support\Str::uuid()]]);
        });
        $order = Order::where('provider', 'stripe')->where('test_mode', ! $live)
            ->whereHas('lines', fn ($q) => $q->whereIn('id', $statement->entries()->select('order_line_id')))
            ->with('checkout')->firstOrFail();
        $client = $this->platform->forOrder($order->checkout->snapshot['merchant']);
        $response = $client->get(MarketplaceSupplierTransfers::API.'transfers/'.$id);
        abort_unless($response->successful() && $response->json('id') === $id && $response->json('livemode') === $live
            && $response->json('currency') === 'usd' && $response->json('transfer_group') === $request['transfer_group']
            && $response->json('destination') === $request['destination'] && $response->json('amount') === $request['amount']
            && is_int($response->json('amount_reversed')) && $response->json('amount_reversed') <= $request['amount'], 409, 'Verify the original Stripe transfer.');
        $reversals = [];
        if ($response->json('amount_reversed') > 0) {
            $list = $client->get(MarketplaceSupplierTransfers::API.'transfers/'.$id.'/reversals', ['limit' => 100]);
            abort_unless($list->successful() && $list->json('has_more') === false && is_array($list->json('data')), 409);
            foreach ($list->json('data') as $row) {
                abort_unless(($row['transfer'] ?? null) === $id && ($row['currency'] ?? null) === 'usd'
                    && preg_match('/^trr_[A-Za-z0-9]+$/D', $row['id'] ?? '') && is_int($row['amount'] ?? null) && $row['amount'] > 0
                    && ! isset($reversals[$row['id']]) && \Illuminate\Support\Str::isUuid($row['metadata']['marketplace_recovery'] ?? ''), 409,
                    'Match each reversal to its original refund review in Stripe.');
                $reversals[$row['id']] = $row;
            }
        }
        abort_unless(array_sum(array_column($reversals, 'amount')) === $response->json('amount_reversed'), 409);
        DB::transaction(function () use ($statement, $check, $reversals, $id) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Operation::lockForUpdate()->findOrFail($check->id);
            abort_unless($locked->payload === $check->payload, 409);
            $known = $locked->result['matches'] ?? [];
            abort_if(array_diff_key($known, $reversals), 409, 'Review changes to the original transfer reversals.');
            $amounts = [];
            $matches = [];
            foreach ($reversals as $key => $row) {
                $uuid = $row['metadata']['marketplace_recovery'];
                $case = Operation::where('kind', self::KIND)->where('uuid', $uuid)->firstOrFail();
                $debit = $this->debit($case);
                $amounts[$uuid] = ($amounts[$uuid] ?? 0) + $row['amount'];
                abort_unless($case->payload['statement_id'] === $statement->id && $case->payload['maker_id'] === $statement->maker_id
                    && $this->originalTransfer($case) === $id && $amounts[$uuid] <= -$debit->amount_cents, 409);
                $matches[$key] = ['review' => $uuid, 'amount' => $row['amount']];
                abort_if(isset($known[$key]) && $known[$key] !== $matches[$key], 409);
                $entry = LedgerEntry::firstOrCreate(['source_key' => 'stripe-reversal:'.$key], [
                    'maker_id' => $statement->maker_id, 'order_line_id' => $case->subject_id, 'kind' => 'transfer_reversal',
                    'amount_cents' => $row['amount'], 'eligible_at' => now(),
                ]);
                abort_unless($entry->amount_cents === $row['amount'] && $entry->maker_id === $statement->maker_id && $entry->order_line_id === $case->subject_id, 409);
                if ($entry->wasRecentlyCreated) {
                    Audit::create(['action' => 'refund.transfer_reversed', 'subject_id' => $statement->id, 'details' => $matches[$key] + ['reversal' => $key]]);
                }
            }
            $locked->update(['status' => 'completed', 'result' => ['matches' => $matches]]);
        });
    }
}
