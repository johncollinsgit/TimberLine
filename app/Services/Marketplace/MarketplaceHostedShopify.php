<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketplaceHostedShopify
{
    public const PROVIDER = 'shopify_channel';

    public const FEE = 'hosted_store_commission';

    public const WALLET = 'query HostedWallet { shop { id myshopifyDomain paymentSettings { supportedDigitalWallets } } currentAppInstallation { app { id } } }';

    public const GRANT = 'query HostedGrant { shop { id myshopifyDomain currencyCode primaryDomain { host } plan { partnerDevelopment } } currentAppInstallation { app { id } accessScopes { handle } } }';

    public const CART = 'mutation HostedCart($input: CartInput!, $channelId: ID) @inContext(channelId: $channelId) { cartCreate(input: $input) { cart { id checkoutUrl lines(first:41) { nodes { quantity merchandise { ... on ProductVariant { id availableForSale price { amount currencyCode } } } } } } warnings { code } userErrors { field message } } }';

    public static function shopPayDomain(string $makerSlug): ?string
    {
        return config('marketplace.hosted_shop_pay_shops', [])[$makerSlug] ?? null;
    }

    public static function channelBinding(array $settings): ?string
    {
        return $settings['channel_binding'] ?? null;
    }

    public function supportsShopPay(string $domain, array $settings): bool
    {
        if (empty($settings['enabled']) || empty($settings['shop_gid']) || empty($settings['app_id'])) {
            return false;
        }
        $data = $this->graph($domain, $settings, self::WALLET);

        return data_get($data, 'shop.myshopifyDomain') === $domain
            && data_get($data, 'shop.id') === $settings['shop_gid']
            && data_get($data, 'currentAppInstallation.app.id') === $settings['app_id']
            && in_array('SHOPIFY_PAY', (array) data_get($data, 'shop.paymentSettings.supportedDigitalWallets', []), true);
    }

    public static function offersShopPay(ChannelVariant $row): bool
    {
        if (blank($row->shop_domain)) {
            return false;
        }
        $api = app(self::class);
        try {
            $settings = $api->settings($row->shop_domain);
            $selected = $settings['hosted_shop_pay'] ?? (self::shopPayDomain($row->maker->slug) === $row->shop_domain);
            if (! $selected || (int) ($settings['maker_id'] ?? 0) !== (int) $row->maker_id) {
                return false;
            }
            if (isset($settings['installation_id'])) {
                $matches = ($settings['direct'] ?? false)
                    ? ! $row->shopify_store_id && (int) $row->channel_installation_id === $settings['installation_id']
                    : ! $row->channel_installation_id && (int) $row->shopify_store_id === (int) ($settings['store_id'] ?? 0);
                if (! $matches) {
                    return false;
                }
            }

            // Share one wallet lookup across this shop's bag lines. Each new request checks again.
            $key = implode(':', ['mm_wallet', $row->maker_id, $row->shop_domain, self::channelBinding($settings), $settings['shop_gid'] ?? '', $settings['app_id'] ?? '']);
            $cache = request()->attributes;
            if (! $cache->has($key)) {
                $cache->set($key, false);
                $cache->set($key, $api->supportsShopPay($row->shop_domain, $settings));
            }

            return $cache->get($key);
        } catch (\Illuminate\Http\Client\ConnectionException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
    }

    public static function allowsReviewCheckout(array $settings): bool
    {
        $shop = config('evergrove_channel.review_shop_gid');

        return app()->environment('review')
            && config('database.default') === 'sqlite'
            && config('evergrove_channel.app_id') === '461063225345'
            && ! config('evergrove_channel.paid_enabled')
            && ($settings['direct'] ?? false) === true
            && ($settings['mode'] ?? null) === 'test'
            && is_string($shop) && preg_match('~^gid://shopify/Shop/[1-9][0-9]*$~D', $shop)
            && ($settings['shop_gid'] ?? null) === $shop;
    }

    public function settings(string $domain): array
    {
        $domain = app(MakerVideoShopify::class)->shopDomain($domain);
        $settings = app()->runningUnitTests() ? (config('marketplace.order_channels')[$domain] ?? null) : null;
        $settings ??= app(EvergroveChannelInstallation::class)->settings($domain);
        if (! $settings) {
            return [];
        }
        $settings['app_id'] = Str::start((string) $settings['app_id'], 'gid://shopify/App/');

        return $settings;
    }

    public function graph(string $domain, array $settings, string $query, array $variables = [], bool $storefront = false, ?string $buyerIp = null): array
    {
        $token = $settings[$storefront ? 'storefront_token' : 'admin_token'] ?? null;
        abort_unless(filled($token), 423, 'Reconnect the maker’s Markets & Makers channel.');
        $path = $storefront ? '/api/' : '/admin/api/';
        $header = $storefront ? 'X-Shopify-Storefront-Access-Token' : 'X-Shopify-Access-Token';
        $response = Http::withoutRedirecting()->acceptJson()->connectTimeout(4)->timeout(12)->withHeaders(array_filter([
            $header => $token, 'Shopify-Storefront-Buyer-IP' => $storefront ? $buyerIp : null,
        ]))->post('https://'.$domain.$path.config('marketplace.api_version').'/graphql.json', ['query' => $query, 'variables' => $variables ?: (object) []]);
        // Older sales-channel grants may read published products but not inventory.
        // Retry only these catalog queries, without the optional inventory selection.
        if ($response->successful() && ! $storefront &&
            in_array($query, [DirectShopifyCatalog::PAGE, DirectShopifyCatalog::OPTIONS, DirectShopifyCatalog::ONE], true) &&
            data_get($response->json(), 'errors.0.extensions.code') === 'ACCESS_DENIED') {
            return $this->graph($domain, $settings, str_replace(DirectShopifyCatalog::MEASUREMENTS, '', $query), $variables);
        }
        abort_unless($response->successful() && ! $response->json('errors') && is_array($response->json('data')), 503, 'Shopify could not confirm this request.');

        return $response->json('data');
    }

    public function verify(string $domain, int $maker): array
    {
        $settings = $this->settings($domain);
        abort_unless((int) ($settings['maker_id'] ?? 0) === $maker && ($settings['enabled'] ?? false), 423);
        $data = $this->graph($domain, $settings, self::GRANT);
        $scopes = collect(data_get($data, 'currentAppInstallation.accessScopes'))->pluck('handle');
        abort_unless(data_get($data, 'shop.myshopifyDomain') === $domain && data_get($data, 'shop.currencyCode') === 'USD'
            && data_get($data, 'currentAppInstallation.app.id') === $settings['app_id']
            && $scopes->intersect(['read_orders', 'write_orders'])->isNotEmpty()
            && $scopes->contains('unauthenticated_read_product_listings') && $scopes->contains('unauthenticated_write_checkouts'), 423, 'Verify the Markets & Makers installation and its checkout grants.');

        if (self::allowsReviewCheckout($settings)) {
            abort_unless(data_get($data, 'shop.id') === $settings['shop_gid'] && data_get($data, 'shop.plan.partnerDevelopment') === true,
                423, 'Test checkout requires the designated Shopify development store.');
        }

        return ['app_id' => $settings['app_id'], 'primary_host' => data_get($data, 'shop.primaryDomain.host'), 'mode' => $settings['mode']];
    }

    public function checkout(Request $request, int $selection, string $key, int $quantity, bool $shopPay = false): Checkout
    {
        return $this->checkoutItems($request, [$selection => $quantity], $key, shopPay: $shopPay);
    }

    public function checkoutItems(Request $request, array $items, string $key, ?string $group = null, bool $shopPay = false): Checkout
    {
        abort_unless($items && count($items) <= HostedShopBag::MAX_LINES, 422);
        ksort($items, SORT_NUMERIC);
        $rows = ChannelVariant::publiclyVisible()->with('maker')->whereIntegerInRaw('id', array_keys($items))->get()->keyBy('id');
        abort_unless($rows->count() === count($items), 409, 'An item has changed. Please review your bag.');
        $row = $rows->get(array_key_first($items));
        if ($shopPay && ! self::offersShopPay($row)) {
            $returnTo = $group === null
                ? route('marketplace.public.selected-catalog.visit', $row->id)
                : route('marketplace.public.cart');

            throw ValidationException::withMessages(['wallet' => 'Shop Pay is unavailable. Review your checkout options.'])
                ->redirectTo($returnTo);
        }
        $owner = app(MarketplaceCheckout::class)->owner($request);
        $policy = PilotPolicy::current();
        $terms = StoreOrderChannels::terms($policy);
        $lines = [];
        foreach ($items as $id => $quantity) {
            $item = $rows->get($id);
            abort_unless($quantity >= 1 && $quantity <= 99 && $item->maker_id === $row->maker_id
                && $item->shopify_store_id === $row->shopify_store_id && $item->channel_installation_id === $row->channel_installation_id
                && $item->shop_domain === $row->shop_domain, 422);
            abort_unless(app(StoreOrderChannels::class)->ready($item, $terms, quantity: $quantity), 423, 'This product is available to preview and save.');
            $lines[] = ['selection_id' => $item->id, 'title' => $item->title, 'option' => $item->snapshot['option'] ?? null, 'variant' => 'gid://shopify/ProductVariant/'.$item->variant_id,
                'unit_cents' => (int) $item->snapshot['price_cents'], 'quantity' => $quantity];
        }
        abort_unless($terms === StoreOrderChannels::terms(), 409, 'The seller terms changed. Review your bag.');
        abort_if($group !== null && $group !== app(HostedShopBag::class)->groupKey($row), 409);
        $settings = $this->settings($row->shop_domain);
        $first = $lines[0];
        $videoTag = count($lines) === 1 ? ShopifyVideoAttribution::tag($request, $row->id) : null;
        $checkout = Checkout::firstOrCreate(['uuid' => $key], ['provider' => self::PROVIDER, 'group_key' => 'shop:'.$row->maker_id, 'session_hash' => $owner,
            'status' => 'creating', 'identity_id' => app(MarketplaceAccess::class)->identity($request)?->id, 'expires_at' => now()->addDay(),
            'snapshot' => [...$first, 'lines' => $lines, 'title' => count($lines) === 1 ? $first['title'] : $row->maker->name.' shop order',
                'quantity' => array_sum($items), 'maker_id' => $row->maker_id, 'maker' => $row->maker->name, 'domain' => $row->shop_domain,
                'app_id' => $settings['app_id'], 'mode' => $settings['mode'], 'nonce' => Str::random(40), 'commission_bps' => $policy[$row->maker->hasRetailFeeBenefit() ? 'retail_bps' : 'standard_bps'],
                'shop_pay_requested' => $shopPay, 'channel_binding' => self::channelBinding($settings),
                'unit_fee' => 0, 'policy_version' => $policy['version'], 'commission_shop_gid' => $settings['shop_gid'] ?? null, 'terms' => $terms, 'video_tag_id' => $videoTag]]);
        if ($checkout->wasRecentlyCreated && count($lines) === 1) {
            ShopifyVideoAttribution::forget($request, $row->id);
        }

        $reopening = false;
        $checkout = DB::transaction(function () use ($checkout, $request, $owner, $items, $settings, $row, $shopPay, $lines, &$reopening) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            $snap = $checkout->snapshot;
            abort_unless($checkout->provider === self::PROVIDER && $checkout->session_hash === $owner && $checkout->expires_at->isFuture(), 409);
            abort_unless($snap['domain'] === $row->shop_domain && (int) $snap['maker_id'] === (int) $row->maker_id
                && ($snap['commission_shop_gid'] ?? null) === ($settings['shop_gid'] ?? null) && $snap['app_id'] === $settings['app_id'] && $snap['mode'] === $settings['mode'], 409);
            $current = $lines;
            $lines = $snap['lines'] ?? [$snap];
            abort_unless(array_column($lines, 'quantity', 'selection_id') === $items, 409, 'Your checkout items have changed.');
            abort_unless(count($lines) === count($items) && count(array_unique(array_column($lines, 'variant'))) === count($lines)
                && array_column($lines, 'variant') === array_column($current, 'variant')
                && array_column($lines, 'unit_cents') === array_column($current, 'unit_cents'), 409, 'Review your store options and prices.');
            abort_unless(($snap['shop_pay_requested'] ?? false) === $shopPay, 409, 'This checkout is already open. Continue with the original payment choice.');
            abort_if(isset($snap['channel_binding']) && $snap['channel_binding'] !== self::channelBinding($settings), 409, 'The maker’s store connection changed. Review your bag.');
            if ($checkout->status === 'ready') {
                $reopening = true;

                return $checkout;
            }
            abort_unless($checkout->status === 'creating', 409, 'This checkout already has a receipt.');
            $domain = $snap['domain'];
            $verified = $this->verify($domain, $snap['maker_id']);
            abort_unless($verified['mode'] === $snap['mode'] && $verified['app_id'] === $snap['app_id'], 409);
            $input = [
                'sourceName' => 'markets-and-makers', 'lines' => array_map(fn ($line) => ['quantity' => $line['quantity'], 'merchandiseId' => $line['variant']], $lines),
                'attributes' => [
                    ['key' => 'markets_makers_checkout', 'value' => $checkout->uuid], ['key' => 'markets_makers_reference', 'value' => $snap['nonce']],
                ],
            ];
            if ($shopPay) {
                $input['buyerIdentity'] = ['preferences' => ['wallet' => ['shop_pay']]];
            }
            $result = $this->graph($domain, $settings, self::CART, ['channelId' => $settings['channel_gid'] ?? null, 'input' => $input], true, $request->ip());
            $cart = data_get($result, 'cartCreate.cart');
            $returned = data_get($cart, 'lines.nodes', []);
            $warnings = collect(data_get($result, 'cartCreate.warnings', []))->pluck('code');
            abort_if($warnings->intersect(['MERCHANDISE_NOT_ENOUGH_STOCK', 'MERCHANDISE_OUT_OF_STOCK', 'PRODUCT_UNAVAILABLE_IN_BUYER_LOCATION'])->isNotEmpty(),
                409, 'The maker’s availability changed. Review your bag.');
            $byVariant = collect($returned)->keyBy('merchandise.id');
            $url = parse_url((string) ($cart['checkoutUrl'] ?? ''));
            abort_unless(empty(data_get($result, 'cartCreate.userErrors')) && count($returned) === count($lines)
                && ($url['scheme'] ?? '') === 'https' && ! isset($url['user']) && ! isset($url['port'])
                && in_array($url['host'] ?? '', [$domain, $verified['primary_host']], true) && filled($cart['id'] ?? null), 409, 'Review the items and try again.');
            foreach ($lines as $expected) {
                $actual = $byVariant->get($expected['variant']);
                abort_unless(data_get($actual, 'quantity') === $expected['quantity'] && data_get($actual, 'merchandise.availableForSale') === true
                    && data_get($actual, 'merchandise.price.currencyCode') === 'USD'
                    && MarketplaceShopify::cents(data_get($actual, 'merchandise.price.amount')) === $expected['unit_cents'], 409, 'The maker’s price or availability changed. Review your bag.');
            }
            $checkout->update(['status' => 'ready', 'provider_cart' => ['id' => $cart['id'], 'url' => $cart['checkoutUrl']]]);

            return $checkout;
        });
        if ($reopening) {
            $url = app(HostedCheckoutResume::class)->url($checkout, $request->ip());
            abort_unless($url, 409, 'This checkout has changed. Review your store receipt before trying again.');
            // Never save the refreshed URL over an incoming receipt.
            $checkout->provider_cart = [...$checkout->provider_cart, 'url' => $url];
        }

        return $checkout;
    }
}
