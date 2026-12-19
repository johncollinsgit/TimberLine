<?php

namespace App\Services\Marketplace;

use App\Services\Billing\TenantStripeConnectionService;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Native marketplace charges and seller transfers originate on the same US account.
 * Historical direct charges continue through their original Connect platform.
 */
class MarketplaceStripePlatform
{
    public function accountId(): string
    {
        return (string) config('marketplace.stripe_platform.account_id');
    }

    public function live(): bool
    {
        return (bool) config('marketplace.stripe_platform.live');
    }

    private function credentialsMatchMode(): bool
    {
        $key = (string) config('marketplace.stripe_platform.secret');
        if (! preg_match('/^acct_[a-zA-Z0-9]+$/D', $this->accountId())
            || $this->accountId() === config('services.stripe.account_id')
            || $key === config('services.stripe.secret')) {
            return false;
        }

        return $this->live()
            ? app()->environment('production') && app(WebsiteStripeService::class)->live()
                && preg_match('/^[sr]k_live_\S+$/D', $key)
            : app()->environment('local', 'testing') && ! app(WebsiteStripeService::class)->live()
                && preg_match('/^[sr]k_test_\S+$/D', $key);
    }

    public function enabled(): bool
    {
        if (! config('marketplace.enabled') || ! config('marketplace.stripe_platform.enabled')
            || config('marketplace.checkout_provider') !== 'everbranch' || ! $this->credentialsMatchMode()) {
            return false;
        }

        $store = app(MarketplaceAccess::class)->store();
        $account = $store?->tenant?->paymentAccount()->first();

        return $store?->tenant?->slug === 'markets-and-makers'
            && $account?->isReady() && $account->routingMode() === 'direct'
            && $account->provider_account_id === $this->accountId();
    }

    public function webhookSecret(): ?string
    {
        $secret = (string) config('marketplace.stripe_platform.webhook_secret');
        if (! str_starts_with($secret, 'whsec_') || in_array($secret, [
            config('marketplace.stripe_webhook_secret'), config('marketplace.stripe_sandbox.webhook_secret'),
            config('services.stripe.webhook_secret'),
        ], true)) {
            return null;
        }

        return $secret;
    }

    public function fingerprint(): string
    {
        return hash('sha256', 'marketplace|'.$this->accountId().'|'.($this->live() ? 'live' : 'test'));
    }

    public function paymentVerified(): bool
    {
        if (! $this->live()) {
            return app()->environment('local', 'testing');
        }
        $test = app(MarketplaceStripeSandbox::class)->verified(app(MarketplaceAccess::class)->store());

        return ($test?->payload['binding']['own_account'] ?? false) === true
            && ($test->payload['binding']['live_account_id'] ?? null) === $this->accountId();
    }

    public function v2Client(): PendingRequest
    {
        return $this->client()->asJson()->replaceHeaders([
            'Stripe-Version' => TenantStripeConnectionService::ACCOUNTS_V2_VERSION,
        ]);
    }

    public function client(?string $recipient = null): PendingRequest
    {
        abort_unless($this->enabled(), 423, 'Check the marketplace payment account.');

        return $this->verifiedClient($recipient);
    }

    public function forOrder(array $merchant): PendingRequest
    {
        // Stopping new onboarding or sales must not prevent refunds and reconciliation.
        abort_unless($this->credentialsMatchMode() && ($merchant['account_id'] ?? null) === $this->accountId()
            && ($merchant['livemode'] ?? null) === $this->live()
            && ($merchant['platform_fingerprint'] ?? null) === $this->fingerprint()
            && is_string($merchant['api_version'] ?? null), 423, 'Restore the original marketplace payment account.');

        return $this->verifiedClient(null, $merchant['api_version']);
    }

    private function verifiedClient(?string $recipient, string $version = WebsiteStripeService::API_VERSION): PendingRequest
    {
        $client = Http::asForm()->acceptJson()->withoutRedirecting()
            ->withToken((string) config('marketplace.stripe_platform.secret'))
            ->withHeaders(['Stripe-Version' => $version])->connectTimeout(4)->timeout(20);
        $account = $client->get('https://api.stripe.com/v1/account');
        abort_unless($account->successful() && $account->json('id') === $this->accountId()
            && $account->json('country') === 'US', 423, 'Verify the original US marketplace account.');
        if ($recipient !== null) {
            abort_unless($recipient !== $this->accountId() && preg_match('/^acct_[A-Za-z0-9]+$/D', $recipient), 422);
            $client->withHeaders(['Stripe-Account' => $recipient]);
        }

        return $client;
    }
}
