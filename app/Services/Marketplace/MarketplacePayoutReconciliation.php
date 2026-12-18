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
            $statement = Statement::where('maker_id', $locked->payload['maker_id'])->lockForUpdate()->findOrFail($locked->subject_id);
            if ($locked->status !== 'sending') {
                abort_unless(($locked->result['transfer_id'] ?? null) === $transfer['id'], 409);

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
        if (! in_array($attempt->status, ['transferred', 'deposited'], true)) {
            return;
        }
        $client = $this->platform->client($payload['request']['destination']);
        $result = $attempt->result;
        if (isset($result['payout_id'])) {
            $response = $client->get(MarketplaceSupplierTransfers::API.'payouts/'.$result['payout_id']);
            abort_unless($response->successful() && $response->json('id') === $result['payout_id'], 503);
            $payout = $response->json();
        } else {
            $payout = $this->findPayout($client, $result, $payload['request']['amount']);
            if (! $payout) {
                abort_if($attempt->created_at->lt(now()->subDays(14)), 409, 'Check the connected account for a delayed payout.');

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
        $this->recordPayout($attempt, $payout['id'], $status);
    }

    private function validPayout(array $payout): bool
    {
        return ($payout['object'] ?? null) === 'payout' && preg_match('/^po_[a-zA-Z0-9]+$/D', $payout['id'] ?? '')
            && ($payout['currency'] ?? null) === 'usd' && ($payout['type'] ?? null) === 'bank_account'
            && ($payout['livemode'] ?? null) === $this->platform->live() && ($payout['automatic'] ?? false) === true;
    }

    private function findPayout(PendingRequest $client, array $transfer, int $amount): ?array
    {
        foreach ($this->rows($client, 'payouts', ['created' => ['gte' => $transfer['created']]]) as $payout) {
            if (! $this->validPayout($payout) || ($payout['reconciliation_status'] ?? null) !== 'completed') {
                continue;
            }
            // Payouts can group multiple transfers. An amount or date alone is never a match.
            foreach ($this->rows($client, 'balance_transactions', ['payout' => $payout['id']]) as $entry) {
                if (($entry['source'] ?? null) === $transfer['destination_payment']) {
                    abort_unless(($entry['currency'] ?? null) === 'usd' && ($entry['amount'] ?? null) === $amount, 409);

                    return $payout;
                }
            }
        }

        return null;
    }

    private function rows(PendingRequest $client, string $endpoint, array $filters): \Generator
    {
        $filters['limit'] = 100;
        do {
            $response = $client->get(MarketplaceSupplierTransfers::API.$endpoint, $filters);
            $rows = $response->json('data');
            abort_unless($response->successful() && is_array($rows) && is_bool($response->json('has_more')), 503);
            yield from $rows;
            if (! $response->json('has_more')) {
                return;
            }
            $cursor = end($rows)['id'] ?? '';
            abort_unless($cursor && $cursor !== ($filters['starting_after'] ?? null), 503);
            $filters['starting_after'] = $cursor;
        } while (true);
    }

    private function recordPayout(Operation $attempt, string $payoutId, string $status): void
    {
        DB::transaction(function () use ($attempt, $payoutId, $status) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $locked = Operation::lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status !== $attempt->status || $locked->result !== $attempt->result) {
                return;
            }
            if ($locked->status === $status && isset($locked->result['payout_id'])) {
                return;
            }
            abort_if($locked->status === 'deposited' && $status === 'transferred', 409);
            $statement = Statement::lockForUpdate()->findOrFail($locked->subject_id);
            abort_unless($statement->maker_id === $locked->payload['maker_id']
                && $statement->amount_cents === $locked->payload['request']['amount']
                && $statement->bank_reference === $locked->result['transfer_id']
                && $statement->status === ($locked->status === 'deposited' ? 'paid' : 'transferred'), 409);
            $locked->update(['status' => $status, 'result' => [...$locked->result, 'payout_id' => $payoutId]]);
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
