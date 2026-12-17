<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Connection;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Setting;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceLaunch
{
    public function selection(Setting $settings): array
    {
        $ids = $settings->readiness['live_shopify_installations'] ?? [];
        $selection = array_map(fn ($id) => 'shopify:'.$id, $ids);
        if ($settings->checkout_enabled) {
            $selection[] = 'marketplace';
        }
        sort($selection);

        return $selection;
    }

    public function revision(Setting $settings): string
    {
        return hash('sha256', json_encode([$this->selection($settings), $settings->readiness['launch_version'] ?? 0]));
    }

    public function options(): array
    {
        $native = config('marketplace.checkout_provider') === 'everbranch';
        $blockers = app(MarketplaceCheckout::class)->blockers(beforeLaunch: true);
        if (! config('marketplace.checkout_enabled')) {
            $blockers = array_diff($blockers, ['Checkout is not enabled for the launch yet.']);
            $blockers[] = 'Enable marketplace checkout in the deployment configuration.';
        }
        if (app()->isProduction() && ($native ? ! app(WebsiteStripeService::class)->live()
            : Connection::find(app(MarketplaceAccess::class)->settings()->connection_id)?->test_mode)) {
            $blockers[] = 'Connect the production merchant account. The current payment connection is in test mode.';
        }
        $choices = ['marketplace' => ['name' => 'Marketplace checkout', 'description' => 'The marketplace takes payment for its listings. The bag groups items by shipping or pickup location.',
            'blockers' => array_values($blockers), 'setup' => route('marketplace.operator.index', ['tab' => 'payments']), 'action' => 'Review payments and policies']];

        $installs = Operation::whereIn('kind', StoreOrderChannels::INSTALLS)->where('status', 'connected')->orderBy('id')->get();
        $makers = Maker::whereKey($installs->map(fn ($install) => StoreOrderChannels::makerId($install)))->get()->keyBy('id');
        foreach ($installs as $install) {
            $domain = $install->payload['domain'] ?? null;
            if (! is_string($domain) || $domain === '') {
                continue;
            }
            $makerId = StoreOrderChannels::makerId($install);
            $maker = $makers->get($makerId);
            $issues = [];
            if ($maker?->status !== 'approved') {
                $issues[] = 'Approve the maker profile.';
            }
            if (app()->isProduction() && ($install->payload['mode'] ?? null) !== 'live') {
                $issues[] = 'This is a Shopify development store. Connect a live merchant store to accept payments.';
            }
            if (! config('evergrove_channel.paid_enabled') || ! filled(config('evergrove_channel.partner_id')) || ! filled(config('evergrove_channel.partner_token'))) {
                $issues[] = 'Configure the Shopify Partner billing connection for the marketplace.';
            }
            $variants = ChannelVariant::publiclyVisible()->where('maker_id', $makerId)->where('shop_domain', $domain);
            if ($install->kind === 'mm_direct_store_install') {
                $variants->where('channel_installation_id', $install->id);
            } else {
                $variants->whereNull('channel_installation_id')->where('shopify_store_id', $install->subject_id);
            }
            if (! (clone $variants)->exists()) {
                $issues[] = 'Publish a product to the Markets & Makers sales channel in Shopify.';
            } elseif ($issues === []) {
                $qualified = false;
                $channels = app(StoreOrderChannels::class);
                // Only variants with an accepted fee agreement can open checkout.
                $accepted = Operation::where('kind', 'hosted_store_terms')->where('subject_id', $makerId)->where('status', 'accepted')->cursor();
                foreach ($accepted as $agreement) {
                    if (($agreement->payload['domain'] ?? null) !== $domain) {
                        continue;
                    }
                    $row = (clone $variants)->find($agreement->payload['selection'] ?? 0);
                    if ($row && $channels->configured($row)) {
                        $qualified = true;
                        break;
                    }
                }
                if (! $qualified) {
                    $issues[] = 'Verify an available published item, the maker’s fee agreement and the active Shopify commission plan.';
                }
            }
            $choices['shopify:'.$install->id] = ['name' => $maker?->name ?? $domain,
                'description' => $domain.' takes its own payment and fulfills its own orders.', 'blockers' => $issues,
                'setup' => route('marketplace.operator.channel-commissions'), 'action' => 'Review store commissions'];
        }

        return $choices;
    }

    public function apply(array $requested, string $revision, int $actor): void
    {
        sort($requested);
        if ($requested !== []) {
            $options = $this->options();
            foreach ($requested as $key) {
                if (! isset($options[$key]) || $options[$key]['blockers'] !== []) {
                    throw ValidationException::withMessages(['channels' => 'A selected checkout still needs setup. Review its current checks below.']);
                }
            }
        }
        DB::transaction(function () use ($requested, $revision, $actor) {
            $settings = Setting::lockForUpdate()->findOrFail(1);
            $current = $this->selection($settings);
            if ($requested === $current) {
                return;
            }
            abort_unless(hash_equals($this->revision($settings), $revision), 409, 'Launch settings changed. Reload the launch page and review the current selection.');
            if (in_array('marketplace', $requested, true) && app(MarketplaceCheckout::class)->blockers(beforeLaunch: true) !== []) {
                throw ValidationException::withMessages(['channels' => 'Marketplace checkout readiness changed. Review the latest checks.']);
            }
            $ids = [];
            foreach ($requested as $key) {
                if ($key !== 'marketplace') {
                    $id = (int) substr($key, strlen('shopify:'));
                    abort_unless(Operation::whereIn('kind', StoreOrderChannels::INSTALLS)->where('status', 'connected')->lockForUpdate()->find($id), 409);
                    $ids[] = $id;
                }
            }
            $readiness = $settings->readiness ?? [];
            $settings->update(['checkout_enabled' => in_array('marketplace', $requested, true), 'readiness' => [...$readiness,
                'live_shopify_installations' => $ids, 'launch_version' => 1 + ($readiness['launch_version'] ?? 0)]]);
            Audit::create(['actor_user_id' => $actor, 'action' => $requested ? 'launch.activated' : 'launch.paused', 'subject_id' => 1,
                'details' => ['before' => $current, 'after' => $requested]]);
        });
    }
}
