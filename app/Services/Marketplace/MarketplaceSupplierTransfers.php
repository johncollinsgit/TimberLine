<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Statement;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

class MarketplaceSupplierTransfers
{
    private const KIND = 'mm_supplier_transfer';

    private const API = 'https://api.stripe.com/v1/';

    public static function destination(Statement $statement): ?string
    {
        $id = config('marketplace.supplier_transfers.accounts.'.$statement->maker_id);

        return config('marketplace.supplier_transfers.enabled') && is_string($id) && preg_match('/^acct_[a-zA-Z0-9]+$/D', $id) ? $id : null;
    }

    public static function attempt(Statement $statement): ?Operation
    {
        return Operation::where('kind', self::KIND)->where('subject_id', $statement->id)->first();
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
            abort_unless($order->provider === 'stripe' && ! $order->test_mode && ($source['livemode'] ?? false) === true
                && ($source['account_id'] ?? null) === $account->provider_account_id && ($source['store_id'] ?? null) === $store->id
                && ($source['tenant_id'] ?? null) === $store->tenant_id, 409, 'Only live Stripe orders from this merchant can use Connect transfers.');
        }

        return $account->provider_account_id;
    }

    private function client(string $source, string $destination, int $makerId): PendingRequest
    {
        $key = (string) config('marketplace.supplier_transfers.secret');
        abort_unless(preg_match('/^[rs]k_live_/', $key) && $source !== $destination && $source !== config('services.stripe.account_id'), 423);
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
        try {
            if ($attempt->wasRecentlyCreated) {
                $response = $client->withHeaders(['Idempotency-Key' => $attempt->uuid])->post(self::API.'transfers', $params);
                $transfer = $response->successful() ? $response->json() : null;
            } else {
                $response = $client->get(self::API.'transfers', ['transfer_group' => $group, 'limit' => 2]);
                $transfer = $response->successful() && $response->json('has_more') === false && count($response->json('data') ?? []) === 1 ? $response->json('data.0') : null;
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
            abort(409, 'Stripe did not confirm the transfer. Check the original transfer before making another payment.');
        }
        $id = $transfer['id'] ?? '';
        abort_unless(is_string($id) && preg_match('/^tr_[a-zA-Z0-9]+$/D', $id) && ($transfer['livemode'] ?? false) === true
            && ($transfer['amount_reversed'] ?? null) === 0 && ($transfer['reversed'] ?? null) === false
            && ($transfer['amount'] ?? null) === $expected && ($transfer['destination'] ?? null) === $destination
            && ($transfer['transfer_group'] ?? null) === $group && ($transfer['currency'] ?? null) === 'usd',
            409, 'Transfer unconfirmed. Check Stripe before any further payment. Checking again will only look up the original transfer.');

        DB::transaction(function () use ($statement, $expected, $id, $actor, $attempt) {
            $locked = app(MarketplaceOrders::class)->lockForTransfer($statement, $expected);
            app(MarketplaceOrders::class)->assertUnusedTransfer($id);
            $attempt->update(['status' => 'confirmed', 'result' => ['transfer_id' => $id]]);
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'bank_reference' => $id]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'statement.stripe_transferred', 'subject_id' => $locked->id,
                'details' => ['amount_cents' => $expected, 'transfer_id' => $id]]);
        });
    }
}
