<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;

/** Match each destination payment to its automatic bank payout on the connected account. */
class MarketplacePayoutReconciliation
{
    public function __construct(private MarketplaceStripePlatform $platform) {}

    public function recordTransfer(Operation $attempt, array $transfer): Statement
    {
        $payment = $transfer['destination_payment'] ?? '';
        abort_unless(is_string($payment) && preg_match('/^py_[a-zA-Z0-9]+$/D', $payment) && is_int($transfer['created'] ?? null), 409);

        return DB::transaction(function () use ($attempt, $transfer, $payment) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Operation::where('kind', MarketplaceMakerSettlements::KIND)->lockForUpdate()->findOrFail($attempt->id);
            // Bind the provider response to the same reservation even if the row changed in flight.
            $payload = $locked->payload;
            abort_unless($locked->subject_id === $attempt->subject_id && $payload === $attempt->payload
                && $payload['source'] === $this->platform->accountId() && $payload['live'] === $this->platform->live()
                && $payload['request']['destination'] === $transfer['destination']
                && $payload['request']['amount'] === $transfer['amount']
                && $payload['request']['transfer_group'] === $transfer['transfer_group']
                && $payload['request']['currency'] === 'usd' && $transfer['currency'] === 'usd'
                && $transfer['livemode'] === $payload['live'] && $transfer['reversed'] === false && $transfer['amount_reversed'] === 0, 409);
            $statement = Statement::where('maker_id', $locked->payload['maker_id'])->lockForUpdate()->findOrFail($locked->subject_id);
            if ($locked->status !== 'sending') {
                abort_unless(($locked->result['transfer_id'] ?? null) === $transfer['id']
                    && ($locked->result['destination_payment'] ?? null) === $payment, 409);

                return $statement;
            }
            abort_unless($statement->status === 'sending' && $statement->amount_cents === $transfer['amount']
                && 'mm_statement_'.$statement->uuid === $transfer['transfer_group'], 409);
            app(MarketplaceOrders::class)->assertUnusedTransfer($transfer['id']);
            $locked->update(['status' => 'transferred', 'result' => [
                'transfer_id' => $transfer['id'], 'destination_payment' => $payment, 'created' => $transfer['created'],
            ]]);
            $statement->update(['status' => 'transferred', 'bank_reference' => $transfer['id']]);
            Audit::create(['action' => 'statement.automatic_transfer_confirmed', 'subject_id' => $statement->id,
                'details' => ['operation' => $locked->uuid, 'transfer_id' => $transfer['id']]]);

            return $statement;
        });
    }

    /** The scheduler and bank reconciliation must recognize exactly the same maker credit. */
    public static function matchesStatement(Operation $attempt, Statement $statement): bool
    {
        $payload = $attempt->payload;
        $result = $attempt->result;

        return $statement->id === $attempt->subject_id && $statement->maker_id === ($payload['maker_id'] ?? null)
            && ($payload['request']['currency'] ?? null) === 'usd' && $statement->amount_cents > 0
            && $statement->amount_cents === ($payload['request']['amount'] ?? null)
            && ($payload['request']['transfer_group'] ?? null) === 'mm_statement_'.$statement->uuid
            && preg_match('/^tr_[a-zA-Z0-9]+$/D', $result['transfer_id'] ?? '')
            && $statement->bank_reference === $result['transfer_id']
            && preg_match('/^py_[a-zA-Z0-9]+$/D', $result['destination_payment'] ?? '')
            && is_int($result['created'] ?? null) && $result['created'] > 0;
    }

    public function reconcile(Operation $attempt): void
    {
        // Reload the persisted reservation. A read-only reconciliation never inherits dispatch authority.
        $attempt = Operation::where('kind', MarketplaceMakerSettlements::KIND)->findOrFail($attempt->id);
        $payload = $attempt->payload;
        abort_unless($this->platform->enabled() && $payload['live'] === $this->platform->live()
            && $payload['source'] === $this->platform->accountId(), 409);
        if ($attempt->status === 'sending') {
            $transfer = app(MarketplaceSupplierTransfers::class)->confirmTransfer(
                $this->platform->client(), $attempt, $this->platform->live());
            $this->recordTransfer($attempt, $transfer);
            $attempt->refresh();
        }
        if (! in_array($attempt->status, ['transferred', 'deposited', 'failed'], true)) {
            return;
        }
        $destination = $payload['request']['destination'] ?? null;
        $result = $attempt->result;
        // A missing Stripe-Account would query the platform's own bank payouts.
        abort_unless($destination && self::matchesStatement($attempt, Statement::findOrFail($attempt->subject_id)), 409);
        abort_if($attempt->status === 'deposited' && ! isset($result['payout_id']), 409);
        if (isset($result['payout_id'])) {
            abort_unless(preg_match('/^po_[a-zA-Z0-9]+$/D', $result['payout_id'])
                && ! in_array($result['payout_id'], $result['failed_payout_ids'] ?? [], true), 409);
        }
        $failedPayouts = [];
        if ($attempt->status === 'failed') {
            // The transfer succeeded. Only a new deposit of its exact destination payment can clear the hold.
            abort_unless(isset($result['payout_id'])
                && $destination === app(MakerStripeOnboarding::class)->destination($payload['maker_id']), 409);
            $failedPayouts = [...($result['failed_payout_ids'] ?? []), $result['payout_id']];
        }
        $client = $this->platform->client($destination);
        if (! $failedPayouts && isset($result['payout_id'])) {
            $response = $client->get(MarketplaceSupplierTransfers::API.'payouts/'.$result['payout_id']);
            abort_unless($response->successful() && $response->json('id') === $result['payout_id'], 503);
            $payout = $response->json();
        } else {
            $payout = $this->findPayout($client, $result, $payload['request']['amount'], $failedPayouts);
            if (! $payout) {
                abort_if(! $failedPayouts && $attempt->created_at->lt(now()->subDays(14)), 409, 'Check the connected account for a delayed payout.');

                return;
            }
        }
        abort_unless($this->validPayout($payout), 409);
        $status = match ($payout['status']) {
            'paid' => empty($payout['reversed_by']) ? 'deposited' : 'failed',
            'failed', 'canceled' => 'failed',
            'pending', 'in_transit' => 'transferred',
            default => abort(409),
        };
        if ($status === 'deposited') {
            abort_unless(($payout['reconciliation_status'] ?? null) === 'completed', 409);
            // A pending batch is only a hint. Prove the exact payment still occurs once
            // across the final batches before shortening the maker's first-sale hold.
            if ($attempt->status === 'transferred' && isset($result['payout_id'])) {
                $final = $this->findPayout($client, $result, $payload['request']['amount'], []);
                abort_unless(($final['id'] ?? null) === $payout['id'] && $final['status'] === 'paid'
                    && empty($final['reversed_by']), 409);
            }
        }
        $this->recordPayout($attempt, $payout['id'], $status);
    }

    private function validPayout(array $payout): bool
    {
        return ($payout['object'] ?? null) === 'payout' && preg_match('/^po_[a-zA-Z0-9]+$/D', $payout['id'] ?? '')
            && ($payout['currency'] ?? null) === 'usd' && ($payout['type'] ?? null) === 'bank_account'
            && empty($payout['original_payout'])
            && ($payout['livemode'] ?? null) === $this->platform->live() && ($payout['automatic'] ?? false) === true;
    }

    private function findPayout(PendingRequest $client, array $transfer, int $amount, array $failedPayouts): ?array
    {
        $match = null;
        foreach ($this->rows($client, 'payouts', ['created' => ['gte' => $transfer['created']]]) as $payout) {
            if (! $this->validPayout($payout) || ($payout['reconciliation_status'] ?? null) !== 'completed') {
                continue;
            }
            if ($failedPayouts && (in_array($payout['id'], $failedPayouts, true)
                || ! is_int($payout['created'] ?? null) || $payout['created'] < $transfer['created']
                || ($payout['status'] ?? null) !== 'paid' || ! empty($payout['reversed_by']))) {
                continue;
            }
            // Payouts can group multiple transfers. An amount or date alone is never a match.
            foreach ($this->rows($client, 'balance_transactions', ['payout' => $payout['id']]) as $entry) {
                if (($entry['source'] ?? null) === $transfer['destination_payment']) {
                    abort_unless(($entry['currency'] ?? null) === 'usd' && ($entry['amount'] ?? null) === $amount, 409);

                    // Do not unlock newer sales on an ambiguous first deposit.
                    // Check every page before accepting the original or a replacement.
                    abort_if($match !== null, 409, 'Review ambiguous bank payouts.');
                    $match = $payout;
                }
            }
        }

        return $match;
    }

    private function rows(PendingRequest $client, string $endpoint, array $filters): \Generator
    {
        $filters['limit'] = 100;
        $seen = [];
        do {
            $response = $client->get(MarketplaceSupplierTransfers::API.$endpoint, $filters);
            $rows = $response->json('data');
            abort_unless($response->successful() && is_array($rows) && is_bool($response->json('has_more')), 503);
            yield from $rows;
            if (! $response->json('has_more')) {
                return;
            }
            $cursor = end($rows)['id'] ?? '';
            abort_unless(is_string($cursor) && $cursor !== '' && ! isset($seen[$cursor]), 503);
            $seen[$cursor] = true;
            $filters['starting_after'] = $cursor;
        } while (true);
    }

    private function recordPayout(Operation $attempt, string $payoutId, string $status): void
    {
        DB::transaction(function () use ($attempt, $payoutId, $status) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Operation::lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status !== $attempt->status || $locked->result !== $attempt->result || $locked->payload !== $attempt->payload) {
                return;
            }
            abort_unless($locked->kind === $attempt->kind && $locked->subject_id === $attempt->subject_id, 409);
            if ($locked->status === $status && isset($locked->result['payout_id'])) {
                return;
            }
            abort_if($locked->status === 'deposited' && $status === 'transferred', 409);
            $statement = Statement::lockForUpdate()->findOrFail($locked->subject_id);
            abort_unless(self::matchesStatement($locked, $statement)
                && $statement->status === match ($locked->status) {
                    'deposited' => 'paid',
                    'failed' => 'payout_failed',
                    default => 'transferred',
                }, 409);
            $result = $locked->result;
            if ($locked->status === 'failed') {
                abort_unless($status === 'deposited'
                    && app(MakerStripeOnboarding::class)->destination($statement->maker_id) === $locked->payload['request']['destination'], 409);
                $result['failed_payout_ids'][] = $result['payout_id'];
            }
            $locked->update(['status' => $status, 'result' => [...$result, 'payout_id' => $payoutId]]);
            // A bank may return a payout after Stripe first marks it paid. Preserve the transfer.
            if ($status === 'deposited') {
                $statement->update(['status' => 'paid', 'paid_at' => now()]);
            } elseif ($status === 'failed') {
                $statement->update(['status' => 'payout_failed', 'paid_at' => null]);
            }
            Audit::create(['action' => 'statement.payout_'.$status, 'subject_id' => $statement->id,
                'details' => ['operation' => $locked->uuid, 'payout_id' => $payoutId]]);
        });
    }
}
