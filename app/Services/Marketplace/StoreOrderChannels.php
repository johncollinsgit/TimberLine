<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Ramsey\Uuid\Uuid;

class StoreOrderChannels
{
    public const INSTALLS = ['mm_direct_store_install', 'mm_hosted_store_install'];

    // Workspace installations point to a Retail store. Direct installations point to a maker.
    public static function makerId(Operation $install): int
    {
        return (int) ($install->kind === 'mm_direct_store_install' ? $install->subject_id : ($install->payload['maker_id'] ?? 0));
    }

    public static function connections(Maker $maker): \Illuminate\Support\Collection
    {
        return Operation::where('status', 'connected')->where(function ($query) use ($maker) {
            $query->where(fn ($direct) => $direct->where('kind', 'mm_direct_store_install')->where('subject_id', $maker->id));
            if ($maker->tenant_id) {
                $query->orWhere(fn ($workspace) => $workspace->where('kind', 'mm_hosted_store_install')
                    ->whereIn('subject_id', \App\Models\ShopifyStore::forTenantId($maker->tenant_id)->where('store_role', 'retail')->whereNotNull('installed_at')->select('id')));
            }
        })->orderBy('id')->get()->filter(fn ($install) => self::makerId($install) === (int) $maker->id
            && ($install->kind === 'mm_direct_store_install' || (int) ($install->payload['tenant_id'] ?? 0) === (int) $maker->tenant_id))->values();
    }

    public static function matches(ChannelVariant $row, Operation $install): bool
    {
        return self::makerId($install) === (int) $row->maker_id && ($install->payload['domain'] ?? null) === $row->shop_domain
            && ($install->kind === 'mm_direct_store_install'
                ? ! $row->shopify_store_id && (int) $row->channel_installation_id === $install->id
                : ! $row->channel_installation_id && (int) $row->shopify_store_id === (int) $install->subject_id);
    }

    public static function installationId(ChannelVariant $row): ?int
    {
        return $row->channel_installation_id ?: self::connections($row->maker)->first(fn ($install) => self::matches($row, $install))?->id;
    }

    public static function terms(?array $policy = null): string
    {
        $policy ??= PilotPolicy::current();

        return 'shopify-hosted-v2-'.$policy['standard_bps'].'-'.$policy['retail_bps'];
    }

    public function editorialCheckout(Maker $maker, array $item): ?string
    {
        if ($item['purchase_mode'] === 'quote') {
            return null;
        }
        if ($slug = $item['native_listing_slug'] ?? null) {
            $listing = $maker->listings()->publiclyVisible()->where('slug', $slug)->where('stock_quantity', '>', 0)->first();
            if ($listing && app(MarketplaceRates::class)->accepted($listing) && app(MarketplaceCheckout::class)->blockers() === [] && app(ExternalOrderStores::class)->available($listing)) {
                return route('marketplace.public.product', $listing->slug);
            }
        }
        $row = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->where('snapshot->url', $item['product_url'])->first();

        return $row && $this->ready($row) ? route('marketplace.public.selected-catalog.visit', $row->id) : null;
    }

    public function receiptKey(ChannelVariant $row, ?string $terms = null): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:hosted-sale:'.$row->maker_id.':'.$row->id.':'.$row->shop_domain.':'.$row->channel_installation_id.':'.($terms ?? self::terms()))->toString();
    }

    public function accept(ChannelVariant $row, int $identityId, string $terms): void
    {
        $policy = PilotPolicy::current();
        if ($terms !== self::terms($policy)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['terms' => 'The Shopify terms changed. Review them again before accepting.']);
        }
        $shop = app(MarketplaceHostedShopify::class)->verify($row->shop_domain, $row->maker_id);
        abort_unless($terms === self::terms(), 409, 'The seller terms changed. Refresh the page to review the new terms.');
        Operation::firstOrCreate(['uuid' => $this->receiptKey($row, $terms)], ['subject_id' => $row->maker_id, 'kind' => 'hosted_store_terms', 'status' => 'accepted',
            'payload' => ['selection' => $row->id, 'terms' => $terms, 'policy_version' => $policy['version'], 'identity' => $identityId, 'domain' => $row->shop_domain,
                'app_id' => $shop['app_id'], 'accepted_at' => now()->toIso8601String()]]);
    }

    public function ready(ChannelVariant $row, ?string $terms = null): bool
    {
        return app(SellerLaunch::class)->hosted($row) && $this->configured($row, $terms, true);
    }

    public function configured(ChannelVariant $row, ?string $version = null, bool $requireLaunch = false): bool
    {
        $version ??= self::terms();
        $terms = Operation::where('kind', 'hosted_store_terms')->where('subject_id', $row->maker_id)->where('uuid', $this->receiptKey($row, $version))->where('status', 'accepted')->first()?->payload;

        if (($terms['terms'] ?? null) !== $version) {
            return false;
        }
        try {
            $settings = app(MarketplaceHostedShopify::class)->settings($row->shop_domain);
            $id = (int) ($settings['installation_id'] ?? 0);
            if ($id) {
                $direct = $settings['direct'] ?? false;
                $matches = $direct
                    ? ! $row->shopify_store_id && (int) $row->channel_installation_id === $id
                    : ! $row->channel_installation_id && $row->shopify_store_id && (int) $row->shopify_store_id === (int) ($settings['store_id'] ?? 0);
                if (! $matches || ! ($settings['enabled'] ?? false) || (int) ($settings['maker_id'] ?? 0) !== (int) $row->maker_id
                    || ($requireLaunch && ! in_array($id, app(MarketplaceAccess::class)->settings()->readiness['live_shopify_installations'] ?? [], true))
                    || ! app(ShopifyChannelCommission::class)->ready($row->shop_domain, $settings)) {
                    return false;
                }
            } elseif ($row->channel_installation_id || ! app()->runningUnitTests()) {
                return false;
            }
        } catch (\Illuminate\Http\Client\ConnectionException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
        if (! ($row->snapshot['available'] ?? false) || (int) ($settings['maker_id'] ?? 0) !== (int) $row->maker_id
            || ! filled($settings['storefront_token'] ?? null) || ! filled($settings['app_id'] ?? null) || ! filled($settings['webhook_secret'] ?? null)
            || (($settings['mode'] ?? null) === 'test' && app()->environment('production'))
            || ! ($settings['enabled'] ?? false) || ! in_array($settings['mode'] ?? '', ['test', 'live'], true)) {
            return false;
        }

        return $terms['domain'] === $row->shop_domain && $terms['app_id'] === $settings['app_id'];
    }
}
