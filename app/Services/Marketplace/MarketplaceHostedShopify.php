<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MarketplaceHostedShopify
{
    public const PROVIDER = 'shopify_channel';

    public const FEE = 'hosted_store_commission';

    public const GRANT = 'query HostedGrant { shop { myshopifyDomain currencyCode primaryDomain { host } } currentAppInstallation { app { id } accessScopes { handle } } }';

    public const CART = 'mutation HostedCart($input: CartInput!, $channelId: ID) @inContext(channelId: $channelId) { cartCreate(input: $input) { cart { id checkoutUrl lines(first:2) { nodes { quantity merchandise { ... on ProductVariant { id price { amount currencyCode } } } } } } userErrors { field message } } }';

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

        return ['app_id' => $settings['app_id'], 'primary_host' => data_get($data, 'shop.primaryDomain.host'), 'mode' => $settings['mode']];
    }

    public function checkout(Request $request, int $selection, string $key, int $quantity): Checkout
    {
        $owner = app(MarketplaceCheckout::class)->owner($request);
        $row = ChannelVariant::publiclyVisible()->with('maker')->findOrFail($selection);
        abort_unless(app(StoreOrderChannels::class)->ready($row), 423, 'This product is available to preview and save.');
        $settings = $this->settings($row->shop_domain);
        $attribution = $request->session()->pull('marketplace.channel_video_tags.'.$row->id, []);
        $checkout = Checkout::firstOrCreate(['uuid' => $key], ['provider' => self::PROVIDER, 'group_key' => 'shop:'.$row->maker_id, 'session_hash' => $owner,
            'status' => 'creating', 'identity_id' => app(MarketplaceAccess::class)->identity($request)?->id, 'expires_at' => now()->addDay(),
            'snapshot' => ['selection_id' => $row->id, 'maker_id' => $row->maker_id, 'maker' => $row->maker->name, 'domain' => $row->shop_domain,
                'app_id' => $settings['app_id'], 'variant' => 'gid://shopify/ProductVariant/'.$row->variant_id,
                'mode' => $settings['mode'], 'title' => $row->title, 'unit_cents' => $row->snapshot['price_cents'], 'quantity' => $quantity,
                'nonce' => Str::random(40), 'commission_bps' => $row->maker->hasRetailFeeBenefit() ? 500 : 650, 'unit_fee' => 20, 'commission_shop_gid' => $row->channel_installation_id ? $settings['shop_gid'] : null,
                'terms' => StoreOrderChannels::TERMS, 'video_tag_id' => (($attribution['expires'] ?? 0) > now()->timestamp ? $attribution['tag'] : null)]]);

        return DB::transaction(function () use ($checkout, $request, $owner, $row, $quantity, $settings) {
            $checkout = Checkout::lockForUpdate()->findOrFail($checkout->id);
            $snap = $checkout->snapshot;
            abort_unless($checkout->provider === self::PROVIDER && $checkout->session_hash === $owner && $snap['selection_id'] === $row->id
                && $snap['quantity'] === $quantity && $checkout->expires_at->isFuture(), 409, 'Open this product again to start a new checkout.');
            if ($checkout->status === 'ready') {
                return $checkout;
            }
            abort_unless($checkout->status === 'creating', 409, 'This checkout already has a receipt.');
            $domain = $snap['domain'];
            $verified = $this->verify($domain, $snap['maker_id']);
            abort_unless($verified['mode'] === $snap['mode'] && $verified['app_id'] === $snap['app_id'], 409);
            $result = $this->graph($domain, $settings, self::CART, ['channelId' => $settings['channel_gid'] ?? null, 'input' => [
                'sourceName' => 'markets-and-makers', 'lines' => [['quantity' => $quantity, 'merchandiseId' => $snap['variant']]], 'attributes' => [
                    ['key' => 'markets_makers_checkout', 'value' => $checkout->uuid], ['key' => 'markets_makers_reference', 'value' => $snap['nonce']],
                ],
            ]], true, $request->ip());
            $cart = data_get($result, 'cartCreate.cart');
            $line = data_get($cart, 'lines.nodes.0');
            $url = parse_url((string) ($cart['checkoutUrl'] ?? ''));
            abort_unless(empty(data_get($result, 'cartCreate.userErrors')) && count(data_get($cart, 'lines.nodes', [])) === 1
                && data_get($line, 'merchandise.id') === $snap['variant'] && data_get($line, 'quantity') === $quantity
                && data_get($line, 'merchandise.price.currencyCode') === 'USD' && MarketplaceShopify::cents(data_get($line, 'merchandise.price.amount')) === $snap['unit_cents']
                && ($url['scheme'] ?? '') === 'https' && ! isset($url['user']) && ! isset($url['port'])
                && in_array($url['host'] ?? '', [$domain, $verified['primary_host']], true) && filled($cart['id'] ?? null), 409, 'The maker’s price or availability changed. Open the product again.');
            $checkout->update(['status' => 'ready', 'provider_cart' => ['id' => $cart['id'], 'url' => $cart['checkoutUrl']]]);

            return $checkout;
        });
    }
}
