<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Http\Client\PendingRequest;

/** Recipient-only Express accounts receive transfers from the marketplace, never buyer charges. */
class MakerStripeRecipientV2
{
    public const API = 'https://api.stripe.com/v2/core/';

    public const INCLUDE = ['defaults', 'configuration.recipient', 'identity', 'requirements'];

    // Account Links added account_dashboard after the version pinned for account creation and retries.
    private const DASHBOARD_LINK_VERSION = '2026-11-18.endive';

    public function __construct(private MarketplaceStripePlatform $platform) {}

    public function request(Maker $maker, Identity $owner, array $metadata): array
    {
        return [
            'contact_email' => $owner->email,
            'display_name' => $maker->name,
            'dashboard' => 'express',
            'defaults' => [
                'currency' => 'usd',
                'responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application'],
            ],
            'identity' => ['country' => 'us'],
            'configuration' => [
                'recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]],
            ],
            'metadata' => $metadata,
            'include' => self::INCLUDE,
        ];
    }

    public function status(array $account, bool $setup, bool $initialSetup = false): string
    {
        $responsibilities = $account['defaults']['responsibilities'] ?? [];
        abort_unless(($account['object'] ?? null) === 'v2.core.account'
            && ($account['livemode'] ?? null) === $this->platform->live()
            && ($account['dashboard'] ?? null) === 'express'
            && ($account['applied_configurations'] ?? null) === ['recipient']
            && strtoupper((string) data_get($account, 'identity.country')) === 'US'
            && data_get($account, 'defaults.currency') === 'usd'
            && ($responsibilities['fees_collector'] ?? null) === 'application'
            && ($responsibilities['losses_collector'] ?? null) === 'application'
            && ($responsibilities['requirements_collector'] ?? null) === 'stripe', 502);

        $balance = data_get($account, 'configuration.recipient.capabilities.stripe_balance');
        $statuses = collect([$balance['stripe_transfers'] ?? [], $balance['payouts'] ?? []]);
        $resolutions = $statuses->pluck('status_details')->flatten(1)->pluck('resolution');
        if ($statuses->pluck('status')->intersect(['rejected', 'unsupported'])->isNotEmpty() || $resolutions->contains('contact_stripe')) {
            return 'support';
        }

        $due = collect(data_get($account, 'requirements.entries'))
            ->whereIn('minimum_deadline.status', ['currently_due', 'past_due']);
        if ($due->contains(fn ($entry) => ($entry['awaiting_action_from'] ?? null) !== 'stripe') || $resolutions->contains('provide_info')) {
            return 'incomplete';
        }

        if ($due->isNotEmpty() || ! $statuses->every(fn ($item) => ($item['status'] ?? null) === 'active')) {
            return 'verifying';
        }

        return $this->schedule($account['id'], $setup, $initialSetup);
    }

    private function schedule(string $id, bool $setup, bool $initialSetup): string
    {
        // The platform's v1 client uses Basil, whose Balance Settings object has top-level payouts.
        $client = $this->platform->client($id);
        $endpoint = MarketplaceSupplierTransfers::API.'balance_settings';
        $settings = $client->get($endpoint);
        if (! $settings->successful()) {
            throw new MakerPayoutProviderFailure('retrieve_payout_schedule', $settings);
        }
        abort_unless($settings->json('object') === 'balance_settings', 502);
        $canSetDaily = in_array($settings->json('payouts.schedule.interval'), ['manual', 'weekly', 'monthly'], true)
            && $settings->json('payouts.status') === 'enabled';
        if ($initialSetup && $canSetDaily && ! $setup) {
            // Stripe can finish review after the owner closes the onboarding window.
            return 'bank_schedule';
        }
        if ($setup && $canSetDaily) {
            $settings = $client->withHeaders(['Idempotency-Key' => 'mm-daily-'.$id])
                ->post($endpoint, ['payouts' => ['schedule' => ['interval' => 'daily']]]);
            if (! $settings->successful()) {
                throw new MakerPayoutProviderFailure('save_payout_schedule', $settings);
            }
            abort_unless($settings->json('object') === 'balance_settings', 502);
        }

        return $settings->json('payouts.schedule.interval') === 'daily' && $settings->json('payouts.status') === 'enabled'
            ? 'ready' : 'support';
    }

    public function link(PendingRequest $client, string $id, bool $dashboard, string $callback): string
    {
        $type = $dashboard ? 'account_dashboard' : 'account_onboarding';
        $details = ['refresh_url' => str_replace('{action}', 'refresh', $callback)];
        if ($dashboard) {
            $client = (clone $client)->replaceHeaders(['Stripe-Version' => self::DASHBOARD_LINK_VERSION]);
        } else {
            $details['return_url'] = str_replace('{action}', 'return', $callback);
        }

        $link = $client->post(self::API.'account_links', [
            'account' => $id,
            'use_case' => ['type' => $type, $type => $details],
        ]);
        if (! $link->successful()) {
            throw new MakerPayoutProviderFailure('create_account_link', $link);
        }
        $url = $link->json('url');
        $path = $dashboard ? 'express' : 'setup';
        abort_unless($link->json('object') === 'v2.core.account_link'
            && $link->json('account') === $id && $link->json('livemode') === $this->platform->live()
            && $link->json('use_case.type') === $type && is_string($url)
            && preg_match('~\Ahttps://(?:accounts\.stripe\.com/r/'.$id.'#|connect\.stripe\.com/'.$path.'/)[^\s\\\\]+\z~D', $url), 502);

        return $url;
    }
}
