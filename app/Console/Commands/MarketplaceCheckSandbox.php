<?php

namespace App\Console\Commands;

use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MakerStripeRecipientV2;
use App\Services\Marketplace\MarketplaceStripePlatform;
use App\Services\Marketplace\MarketplaceSupplierTransfers;
use Illuminate\Console\Command;
use Throwable;

/** Isolated rehearsal diagnostics only. No account writes, onboarding updates or transfers. */
class MarketplaceCheckSandbox extends Command
{
    protected $signature = 'marketplace:check-sandbox {makers?* : Two local test maker IDs}';

    protected $description = 'Check dedicated test credentials, Stripe Tax and two US Express payout destinations';

    public function handle(MarketplaceStripePlatform $platform, MakerStripeOnboarding $onboarding, MakerStripeRecipientV2 $recipients): int
    {
        if (! app()->environment('local', 'testing') || $platform->live()) {
            $this->error('Use only an isolated local or testing environment in test mode.');

            return self::FAILURE;
        }
        $checks = [
            'Dedicated platform' => (bool) config('marketplace.stripe_platform.enabled'),
            'Test account' => str_starts_with($platform->accountId(), 'acct_'),
            'Test API key' => preg_match('/^[sr]k_test_\S+$/D', (string) config('marketplace.stripe_platform.secret')),
            'Test publishable key' => str_starts_with((string) config('marketplace.stripe_platform.publishable_key'), 'pk_test_'),
            'Distinct webhook signing secret' => filled($platform->webhookSecret()),
        ];
        foreach ($checks as $label => $ok) {
            $this->line($label.($ok ? ' configured' : ' missing or invalid'));
        }
        if (in_array(false, $checks, false)) {
            return self::FAILURE;
        }
        $stage = 'US marketplace store binding and test account access';
        try {
            $client = $platform->client();
            $stage = 'test balance access';
            $balance = $client->get(MarketplaceSupplierTransfers::API.'balance');
            abort_unless($balance->successful() && $balance->json('livemode') === false, 409);
            $stage = 'US Stripe Tax settings and default product tax code';
            $tax = $client->get(MarketplaceSupplierTransfers::API.'tax/settings');
            abort_unless($tax->successful() && $tax->json('livemode') === false && $tax->json('status') === 'active'
                && $tax->json('head_office.address.country') === 'US' && filled($tax->json('defaults.tax_code')), 409);
            $this->info('US sandbox, test balance and tax settings verified. Check the pilot tax jurisdiction separately.');
            $stage = 'two distinct test maker IDs';
            $ids = $this->argument('makers');
            abort_unless(count($ids) === 2 && ctype_digit($ids[0]) && ctype_digit($ids[1]) && (int) $ids[0] !== (int) $ids[1], 409);
            $seen = [];
            foreach ($ids as $id) {
                $stage = 'maker '.$id.' ownership and completed Express setup';
                $destination = $onboarding->destination((int) $id);
                abort_unless($destination && ! isset($seen[$destination]), 409);
                $seen[$destination] = true;
                $stage = 'maker '.$id.' Accounts v2 read access, transfer capability and daily bank payouts';
                $response = $platform->v2Client()->get(MakerStripeRecipientV2::API.'accounts/'.$destination, ['include' => MakerStripeRecipientV2::INCLUDE]);
                abort_unless($response->successful() && $response->json('id') === $destination
                    && $response->json('metadata.marketplace_maker_id') === (string) $id
                    && $response->json('metadata.marketplace_mode') === 'test'
                    && $response->json('metadata.marketplace_platform_id') === $platform->accountId()
                    && $recipients->status($response->json(), false) === 'ready', 409);
                $this->info('Verified maker '.$id.' in test mode.');
            }
        } catch (Throwable) {
            $this->error('Check '.$stage.'.');

            return self::FAILURE;
        }
        $this->info('Read-only checks passed. Signed delivery, actual test transfers and payout matching require a rehearsal.');

        return self::SUCCESS;
    }
}
