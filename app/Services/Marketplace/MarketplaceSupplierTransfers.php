<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class MarketplaceSupplierTransfers
{
    private const KIND = 'mm_supplier_transfer';

    public const API = 'https://api.stripe.com/v1/';

    private const STOP_REASONS = [
        'insufficient_capabilities_for_transfer' => 'Stripe rejected the transfer. Check the maker’s transfer capability and outstanding requirements in Stripe Connect.',
        'balance_insufficient' => 'Stripe rejected the transfer. Check the marketplace’s available USD balance in Stripe.',
    ];

    public static function depositStatus(Statement $statement): string
    {
        return match ($statement->status) {
            'sending' => 'pending',
            'transferred' => 'processing',
            'payout_failed' => 'failed',
            // Older reviewed transfers only proved the Stripe balance credit.
            'paid' => self::paidStatus($statement),
            default => 'review',
        };
    }

    private static function paidStatus(Statement $statement): string
    {
        if (! str_starts_with((string) $statement->bank_reference, 'tr_')) {
            return 'paid';
        }
        $transfer = Operation::where('subject_id', $statement->id)->whereIn('kind', [self::KIND, MarketplaceMakerSettlements::KIND])->first();
        if (! $transfer) {
            return 'paid';
        }

        return $transfer->status === 'deposited' ? 'deposited' : 'processing';
    }

    public static function destination(Statement $statement): ?string
    {
        $id = config('marketplace.supplier_transfers.accounts.'.$statement->maker_id);

        return config('marketplace.supplier_transfers.enabled') && is_string($id) && preg_match('/^acct_[a-zA-Z0-9]+$/D', $id) ? $id : null;
    }

    public static function attempt(Statement $statement): ?Operation
    {
        return Operation::where('kind', self::KIND)->where('subject_id', $statement->id)->first();
    }

    private static function rejected(Statement $statement): ?Operation
    {
        return Operation::whereIn('kind', [self::KIND, MarketplaceMakerSettlements::KIND])
            ->where('subject_id', $statement->id)->where('status', 'rejected')->first();
    }

    public static function stopReason(Statement $statement): string
    {
        $code = self::rejected($statement)?->result['code'] ?? '';

        return self::STOP_REASONS[$code] ?? 'Review the original transfer with Stripe before paying this maker.';
    }

    private function merchant(Statement $statement): string
    {
        $store = app(MarketplaceAccess::class)->store();
        $account = $store?->tenant->paymentAccount()->first();
        abort_unless(config('marketplace.checkout_provider') === 'everbranch' && config('marketplace.stripe_live_verified')
            && $account?->isReady() && $account->routingMode() === 'direct' && $statement->maker->status === 'approved', 423);
        $orders = Order::whereHas('lines', fn ($q) => $q->whereIn('id', $statement->entries()->select('order_line_id')))->with('checkout')->get();
        abort_if($orders->isEmpty(), 409);
        foreach ($orders as $order) {
            $source = $order->checkout?->snapshot['merchant'] ?? [];
            // Preserve lookup and rejection recovery for an existing claim. Never create a new legacy transfer for a platform sale.
            abort_if(($source['stripe_platform'] ?? false) === true && ! self::attempt($statement),
                409, 'Use the marketplace payout schedule for platform orders.');
            abort_unless($order->provider === 'stripe' && ! $order->test_mode && ($source['livemode'] ?? false) === true
                && ($source['account_id'] ?? null) === $account->provider_account_id && ($source['store_id'] ?? null) === $store->id
                && ($source['tenant_id'] ?? null) === $store->tenant_id, 409, 'Only live Stripe orders from this merchant can use Connect transfers.');
        }

        return $account->provider_account_id;
    }

    private function client(string $source, string $destination, int $makerId): PendingRequest
    {
        $key = (string) config('marketplace.supplier_transfers.secret');
        abort_unless(preg_match('/^[rs]k_live_/', $key) && $key !== config('services.stripe.secret') && $source !== $destination
            && ! in_array(config('services.stripe.account_id'), [$source, $destination], true), 423);
        $client = Http::asForm()->withoutRedirecting()->acceptJson()->withToken($key)
            ->withHeaders(['Stripe-Version' => WebsiteStripeService::API_VERSION])->timeout(10)->connectTimeout(4);
        $account = $client->get(self::API.'account');
        abort_unless($account->successful() && $account->json('id') === $source && $account->json('country') === 'US', 423, 'Check the dedicated merchant account.');
        $recipient = $client->get(self::API.'accounts/'.$destination);
        abort_unless($recipient->successful() && $recipient->json('id') === $destination && $recipient->json('country') === 'US'
            && $recipient->json('capabilities.transfers') === 'active' && $recipient->json('payouts_enabled') === true
            && $recipient->json('metadata.marketplace_maker_id') === (string) $makerId, 423, 'Verify the maker’s payout account with Stripe.');

        return $client;
    }

    public function send(Statement $statement, int $actor, int $expected, string $destination, bool $lookupOnly = false): void
    {
        abort_unless($destination === self::destination($statement) && $statement->status === 'approved'
            && $statement->amount_cents === $expected && $expected > 0, 409);
        $source = $this->merchant($statement);
        $client = $this->client($source, $destination, $statement->maker_id);
        app(MarketplaceCardDisputes::class)->refreshStatement($statement);
        $group = 'mm_statement_'.$statement->uuid;
        $params = ['amount' => $expected, 'currency' => 'usd', 'destination' => $destination, 'transfer_group' => $group];
        $payload = ['source' => $source, 'maker_id' => $statement->maker_id, 'request' => $params];

        // Commit the reservation before contacting Stripe. A second request can only look up this transfer.
        $attempt = DB::transaction(function () use ($statement, $expected, $actor, $payload, $group, $lookupOnly) {
            $locked = app(MarketplaceOrders::class)->lockForTransfer($statement, $expected);
            abort_unless($this->merchant($locked) === $payload['source'] && $locked->maker_id === $payload['maker_id'], 409);
            if ($prior = self::attempt($locked)) {
                abort_unless($prior->payload === $payload, 409, 'Reconcile the original transfer first.');

                return $prior;
            }
            abort_if($lookupOnly, 409, 'No original transfer was found.');
            $op = Operation::create(['kind' => self::KIND, 'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, $group)->toString(),
                'subject_id' => $locked->id, 'status' => 'pending', 'payload' => $payload]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'statement.transfer_requested', 'subject_id' => $locked->id,
                'details' => ['amount_cents' => $expected, 'operation' => $op->uuid]]);

            return $op;
        });
        $transfer = $this->confirmTransfer($client, $attempt, true);
        $id = $transfer['id'];
        DB::transaction(function () use ($statement, $expected, $id, $actor, $attempt) {
            $locked = app(MarketplaceOrders::class)->lockForTransfer($statement, $expected);
            app(MarketplaceOrders::class)->assertUnusedTransfer($id);
            $attempt->update(['status' => 'confirmed', 'result' => ['transfer_id' => $id]]);
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'bank_reference' => $id]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'statement.stripe_transferred', 'subject_id' => $locked->id,
                'details' => ['amount_cents' => $expected, 'transfer_id' => $id]]);
        });
    }

    // Persist only known validation failures. Timeouts and ambiguous responses remain lookup-only.
    private function reject(Operation $attempt, string $code): void
    {
        DB::transaction(function () use ($attempt, $code) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $operation = Operation::lockForUpdate()->findOrFail($attempt->id);
            $automatic = $operation->kind === MarketplaceMakerSettlements::KIND;
            $statement = Statement::where('maker_id', $operation->payload['maker_id'])->lockForUpdate()->findOrFail($operation->subject_id);
            abort_unless(($automatic || $operation->kind === self::KIND)
                && $operation->status === ($automatic ? 'sending' : 'pending')
                && $statement->status === ($automatic ? 'sending' : 'approved')
                && $statement->amount_cents === $operation->payload['request']['amount'], 409);
            $operation->update(['status' => 'rejected', 'result' => ['code' => $code]]);
            $statement->update(['status' => 'stopped']);
            Audit::create(['action' => 'statement.transfer_rejected', 'subject_id' => $statement->id,
                'details' => ['operation' => $operation->uuid, 'code' => $code]]);
        });
    }

    /** Confirm an empty transfer group before returning earnings. This never sends or retries a payment. */
    public function releaseRejected(Statement $statement, User $actor, int $expected): void
    {
        abort_unless(app(MarketplaceAccess::class)->canConfirmOrganizer($actor), 403);
        $attempt = self::rejected($statement);
        abort_unless($statement->status === 'stopped' && $statement->amount_cents === $expected && $attempt
            && isset(self::STOP_REASONS[$attempt->result['code'] ?? '']), 409);
        $payload = $attempt->payload;
        $request = $payload['request'];
        $destination = $request['destination'];
        abort_unless($request['amount'] === $expected && $request['transfer_group'] === 'mm_statement_'.$statement->uuid
            && $payload['maker_id'] === $statement->maker_id && $request['currency'] === 'usd', 409);
        if ($attempt->kind === MarketplaceMakerSettlements::KIND) {
            $platform = app(MarketplaceStripePlatform::class);
            abort_unless($payload['source'] === $platform->accountId() && $payload['live'] === $platform->live(), 409);
            $client = $platform->client();
            app(MakerStripeOnboarding::class)->verifyDestination($client, $statement->maker_id, $destination);
        } else {
            abort_unless($payload['source'] === $this->merchant($statement) && self::destination($statement) === $destination, 409);
            $client = $this->client($payload['source'], $destination, $statement->maker_id);
        }
        $response = $client->get(self::API.'transfers', ['transfer_group' => $request['transfer_group'], 'limit' => 2]);
        abort_unless($response->successful() && $response->json('has_more') === false && $response->json('data') === [],
            409, 'Stripe could not confirm an empty transfer group. Keep these earnings on hold.');
        DB::transaction(function () use ($actor, $statement, $attempt, $expected) {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $operation = Operation::lockForUpdate()->findOrFail($attempt->id);
            $locked = Statement::lockForUpdate()->findOrFail($statement->id);
            abort_unless($operation->status === 'rejected' && $operation->payload === $attempt->payload
                && $locked->status === 'stopped' && ! $locked->bank_reference && ! $locked->paid_at
                && $locked->amount_cents === $expected && $locked->maker_id === $attempt->payload['maker_id'], 409);
            $entries = $locked->entries()->lockForUpdate()->get();
            abort_unless((int) $entries->sum('amount_cents') === $expected
                && $entries->every(fn ($entry) => $entry->maker_id === $locked->maker_id), 409);
            $operation->update(['status' => 'released', 'result' => [...$operation->result, 'entry_ids' => $entries->modelKeys()]]);
            $locked->update(['status' => 'released']);
            LedgerEntry::whereKey($entries->modelKeys())->update(['statement_id' => null]);
            Audit::create(['actor_user_id' => $actor->id, 'action' => 'statement.earnings_released', 'subject_id' => $locked->id,
                'details' => ['operation' => $attempt->uuid, 'amount_cents' => $expected]]);
        });
    }

    /** Only the process that committed the original claim may POST. Recovery is read-only. */
    public function confirmTransfer(PendingRequest $client, Operation $attempt, bool $live): array
    {
        $params = $attempt->payload['request'];
        $group = $params['transfer_group'];
        try {
            if ($attempt->wasRecentlyCreated) {
                $response = $client->withHeaders(['Idempotency-Key' => $attempt->uuid])->post(self::API.'transfers', $params);
                $code = $response->json('error.code');
                if ($response->status() === 400 && $response->json('error.type') === 'invalid_request_error'
                    && is_string($code) && isset(self::STOP_REASONS[$code]) && ! $response->json('id')) {
                    $this->reject($attempt, $code);
                    abort(409, self::STOP_REASONS[$code]);
                }
                $transfer = $response->successful() ? $response->json() : null;
            } else {
                $response = $client->get(self::API.'transfers', ['transfer_group' => $group, 'limit' => 2]);
                $transfer = $response->successful() && $response->json('has_more') === false && count($response->json('data') ?? []) === 1 ? $response->json('data.0') : null;
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
            abort(409, 'Stripe did not confirm the transfer. Check the original transfer before making another payment.');
        }
        $id = $transfer['id'] ?? '';
        abort_unless(is_string($id) && preg_match('/^tr_[a-zA-Z0-9]+$/D', $id) && ($transfer['livemode'] ?? null) === $live
            && ($transfer['amount_reversed'] ?? null) === 0 && ($transfer['reversed'] ?? null) === false
            && ($transfer['amount'] ?? null) === $params['amount'] && ($transfer['destination'] ?? null) === $params['destination']
            && ($transfer['transfer_group'] ?? null) === $group && ($transfer['currency'] ?? null) === 'usd',
            409, 'Transfer unconfirmed. Check Stripe before any further payment. Checking again will only look up the original transfer.');

        return $transfer;
    }
}
