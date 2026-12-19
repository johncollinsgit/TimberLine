<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\User;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MarketplaceStripeSandbox
{
    private const KIND = 'stripe_sandbox_checkout';

    public function configured(?Store $store): bool
    {
        $secret = (string) config('marketplace.stripe_sandbox.webhook_secret');
        if (config('marketplace.stripe_sandbox.own_account') && (
            $secret === config('marketplace.stripe_platform.webhook_secret') || $secret === config('services.stripe.webhook_secret')
            || config('marketplace.stripe_sandbox.key') === config('services.stripe.secret')
            || config('marketplace.stripe_sandbox.account_id') === config('services.stripe.account_id')
            || $store?->tenant?->slug !== 'markets-and-makers'
        )) {
            return false;
        }

        return $store && config('marketplace.checkout_provider') === 'everbranch'
            && (int) config('marketplace.stripe_sandbox.store_id') === (int) $store->id
            && preg_match('/^acct_[A-Za-z0-9]+$/D', (string) config('marketplace.stripe_sandbox.account_id'))
            && preg_match('/^(sk|rk)_test_[A-Za-z0-9]+$/D', (string) config('marketplace.stripe_sandbox.key'))
            && preg_match('/^whsec_[A-Za-z0-9]+$/D', $secret) && $secret !== config('marketplace.stripe_webhook_secret');
    }

    private function binding(Store $store): array
    {
        $account = $store->tenant->paymentAccount()->first();
        $own = config('marketplace.stripe_sandbox.own_account');
        $platform = (string) config($own ? 'marketplace.stripe_platform.account_id' : 'services.stripe.account_id');
        $mapped = (string) config('marketplace.stripe_sandbox.live_account_id');
        $hasLiveBinding = app(WebsiteStripeService::class)->live() && preg_match('/^acct_[A-Za-z0-9]+$/D', $platform)
            && (! $own || ($platform === $mapped && $platform !== config('services.stripe.account_id')
                && $platform !== config('marketplace.stripe_sandbox.account_id')))
            && $mapped !== '' && $account?->provider === 'stripe_connect' && $account->routingMode() === 'direct'
            && $account->provider_account_id === $mapped;

        return [
            'store_id' => (int) $store->id,
            'tenant_id' => (int) $store->tenant_id,
            'test_account_id' => (string) config('marketplace.stripe_sandbox.account_id'),
            'live_account_id' => $hasLiveBinding ? $mapped : null,
            'live_platform_id' => $hasLiveBinding ? $platform : null,
            ...($own ? ['own_account' => true] : []),
        ];
    }

    public function verified(?Store $store): ?Operation
    {
        if (! $this->configured($store)) {
            return null;
        }

        $verification = Operation::where('kind', self::KIND)->where('subject_id', $store->id)
            ->where('status', 'verified')->latest('id')->first();

        return $verification && $verification->payload['binding'] === $this->binding($store) ? $verification : null;
    }

    public function requestId(Store $store, User $actor): string
    {
        $pending = Operation::where('kind', self::KIND)->where('subject_id', $store->id)->where('actor_user_id', $actor->id)
            ->whereIn('status', ['prepared', 'awaiting_callback'])->where('created_at', '>', now()->subHours(23))->latest('id')->first();

        return $pending && $pending->payload['binding'] === $this->binding($store) ? $pending->uuid : (string) Str::uuid();
    }

    private function client(string $account): PendingRequest
    {
        $client = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(15)
            ->withBasicAuth(config('marketplace.stripe_sandbox.key'), '')
            ->withHeaders(['Stripe-Version' => WebsiteStripeService::API_VERSION]);
        if (! config('marketplace.stripe_sandbox.own_account')) {
            return $client->withHeaders(['Stripe-Account' => $account]);
        }
        $source = $client->get('https://api.stripe.com/v1/account');
        abort_unless($source->successful() && $source->json('id') === $account && $source->json('country') === 'US', 423);

        return $client;
    }

    private function metadata(Operation $op): array
    {
        return ['marketplace_sandbox_check' => $op->uuid, 'marketplace_nonce' => $op->payload['nonce'], 'marketplace_store' => (string) $op->subject_id];
    }

    public function start(User $actor, string $uuid): string
    {
        $access = app(MarketplaceAccess::class);
        $store = $access->store();
        abort_unless($this->configured($store) && $access->operator($actor), 403);
        $binding = $this->binding($store);
        $op = Operation::firstOrCreate(['uuid' => $uuid], [
            'kind' => self::KIND, 'subject_id' => $store->id, 'actor_user_id' => $actor->id,
            'status' => 'prepared', 'payload' => ['binding' => $binding, 'nonce' => Str::random(40),
                'return_url' => rtrim(config('app.url'), '/').'/marketplace/operations?tab=payments'],
        ]);
        abort_unless($op->kind === self::KIND && (int) $op->actor_user_id === (int) $actor->id && $op->payload['binding'] === $binding, 409);
        abort_if($op->status === 'verified' || $op->created_at->lt(now()->subHours(23)), 409, 'Start a fresh sandbox check.');
        $metadata = $this->metadata($op);
        $response = $this->client($binding['test_account_id'])->withHeaders(['Idempotency-Key' => self::KIND.'-'.$uuid])
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment', 'payment_method_types' => ['card'],
                'success_url' => $op->payload['return_url'], 'cancel_url' => $op->payload['return_url'],
                'metadata' => $metadata, 'payment_intent_data' => ['metadata' => $metadata],
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'usd', 'unit_amount' => 100,
                    'product_data' => ['name' => 'Markets & Makers sandbox callback check']]]],
            ]);
        $id = (string) $response->json('id');
        $url = (string) $response->json('url');
        abort_unless($response->successful() && $response->json('livemode') === false && preg_match('/^cs_test_[A-Za-z0-9]+$/D', $id)
            && str_starts_with($url, 'https://checkout.stripe.com/'), 502, 'Stripe could not open this sandbox Checkout. Retry this request.');
        DB::transaction(function () use ($op, $id) {
            $locked = Operation::lockForUpdate()->findOrFail($op->id);
            abort_unless(($locked->result['session_id'] ?? $id) === $id, 409);
            if ($locked->status !== 'verified') {
                $locked->update(['status' => 'awaiting_callback', 'result' => ['session_id' => $id]]);
            }
        });

        return $url;
    }

    public function receive(array $event): void
    {
        $store = app(MarketplaceAccess::class)->store();
        abort_unless($this->configured($store) && ($event['livemode'] ?? null) === false, 422);
        $object = $event['data']['object'] ?? [];
        $uuid = $object['metadata']['marketplace_sandbox_check'] ?? null;
        if ($event['account'] !== config('marketplace.stripe_sandbox.account_id') || ($event['type'] ?? null) !== 'checkout.session.completed' || ! $uuid) {
            return;
        }
        abort_unless(is_string($uuid) && Str::isUuid($uuid), 422);
        $op = Operation::where('kind', self::KIND)->where('subject_id', $store->id)->where('uuid', $uuid)->firstOrFail();
        abort_unless(($op->payload['binding']['own_account'] ?? false) === (bool) config('marketplace.stripe_sandbox.own_account'), 422);
        $meta = $this->metadata($op);
        $id = $object['id'] ?? '';
        abort_unless($op->payload['binding']['test_account_id'] === $event['account'] && $op->payload['binding']['tenant_id'] === (int) $store->tenant_id
            && is_string($id) && preg_match('/^cs_test_[A-Za-z0-9]+$/D', $id) && ($op->result['session_id'] ?? $id) === $id
            && ($object['livemode'] ?? null) === false && $this->matches($object['metadata'] ?? [], $meta), 422);
        if ($op->status === 'verified') {
            return;
        }
        $response = $this->client($event['account'])->get('https://api.stripe.com/v1/checkout/sessions/'.$id, ['expand' => ['payment_intent']]);
        abort_unless($response->successful(), 503, 'Sandbox payment verification is waiting for Stripe.');
        $paid = $response->json();
        $intent = $paid['payment_intent'] ?? [];
        abort_unless(($paid['id'] ?? null) === $id && ($paid['mode'] ?? null) === 'payment' && ($paid['status'] ?? null) === 'complete'
            && ($paid['payment_status'] ?? null) === 'paid' && ($paid['livemode'] ?? null) === false && ($paid['currency'] ?? null) === 'usd'
            && ($paid['amount_total'] ?? null) === 100 && $this->matches($paid['metadata'] ?? [], $meta)
            && is_array($intent) && preg_match('/^pi_[A-Za-z0-9]+$/D', $intent['id'] ?? '')
            && ($object['payment_intent'] ?? null) === $intent['id'] && ($intent['status'] ?? null) === 'succeeded'
            && ($intent['livemode'] ?? null) === false && ($intent['currency'] ?? null) === 'usd'
            && ($intent['amount_received'] ?? null) === 100 && $this->matches($intent['metadata'] ?? [], $meta), 422);
        DB::transaction(function () use ($op, $id, $event, $intent) {
            $locked = Operation::lockForUpdate()->findOrFail($op->id);
            abort_unless(($locked->result['session_id'] ?? $id) === $id, 409);
            if ($locked->status !== 'verified') {
                $locked->update(['status' => 'verified', 'result' => ['event_id' => $event['id'], 'session_id' => $id,
                    'payment_intent' => $intent['id'], 'amount_cents' => 100, 'verified_at' => now()->toIso8601String()]]);
            }
        });
    }

    private function matches(mixed $actual, array $expected): bool
    {
        if (! is_array($actual)) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (($actual[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }
}
