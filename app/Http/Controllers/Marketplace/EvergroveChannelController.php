<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\ShopifyPrivacyWebhookEvent;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Shopify\ShopifyHmacVerifier;
use Illuminate\Http\Request;

class EvergroveChannelController extends Controller
{
    public function prepare(Request $request, int $id, MarketplaceAccess $access, EvergroveChannelInstallation $install)
    {
        $request->validate(['connect' => 'accepted']);
        $maker = $access->maker($request, $id);
        $identity = $access->identity($request);
        abort_unless($identity, 403);

        return redirect()->away($install->prepare($maker, $identity->id));
    }

    public function start(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $handle = $install->startFromShopify((string) $request->bearerToken());

        return response()->json(['url' => route('marketplace.public.channel.link', $handle)])->header('Cache-Control', 'private, no-store');
    }

    public function link(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        $domain = $install->handoff($handle)['domain'];
        $request->session()->put('mm_shopify_link', $handle);
        $identity = $access->identity($request);
        $shops = $identity?->memberships()->where('active', true)->where('role', 'owner')->with('maker')->get()->pluck('maker')->filter() ?? collect();

        return response()->view('marketplace.shopify-link', compact('domain', 'identity', 'shops', 'handle'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function authorizeLink(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        $data = $request->validate(['maker_id' => 'required|integer|min:1', 'accept' => 'accepted']);
        $maker = $access->maker($request, $data['maker_id']);
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $destination = $install->prepareDirect($handle, $maker, $identity->id);
        $request->session()->forget('mm_shopify_link');

        return redirect()->away($destination);
    }

    public function home(Request $request, EvergroveChannelInstallation $install, ShopifyHmacVerifier $hmac)
    {
        abort_unless($install->enabled() && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $shop = (string) $request->query('shop', '');
        abort_unless($hmac->verifyQuery($request->query(), config('evergrove_channel.client_secret'))
            && abs(now()->timestamp - (int) $request->query('timestamp')) <= 300 && preg_match('/^[a-z0-9][a-z0-9-]{0,62}\.myshopify\.com$/D', $shop), 403);

        return response()->view('marketplace.evergrove-channel', ['clientId' => config('evergrove_channel.client_id'), ...$install->panel($shop)])
            ->header('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com https://'.$shop."; base-uri 'none'; object-src 'none'")
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $install->connect((string) $request->bearerToken());

        $panel = $install->panel($install->signedShop((string) $request->bearerToken()));

        return response()->json(['connected' => true, 'panel' => view('marketplace.partials.channel-panel', $panel)->render()])->header('Cache-Control', 'private, no-store');
    }

    public function publication(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);

        return response()->json($install->publicationCount((string) $request->bearerToken()))->header('Cache-Control', 'private, no-store');
    }

    public function webhook(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($install->enabled() && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $raw = $request->getContent();
        abort_unless($raw !== '' && strlen($raw) <= 2000000 && hash_equals(base64_encode(hash_hmac('sha256', $raw, config('evergrove_channel.client_secret'), true)), (string) $request->header('X-Shopify-Hmac-Sha256')), 401);
        $topic = (string) $request->header('X-Shopify-Topic');
        $domain = (string) $request->header('X-Shopify-Shop-Domain');
        if (in_array($topic, ['products/update', 'products/delete', 'product_listings/add', 'product_listings/update', 'product_listings/remove'], true)) {
            $install->catalogChanged($domain);

            return response()->noContent();
        }
        abort_unless(in_array($topic, ['customers/data_request', 'customers/redact', 'shop/redact', 'app/uninstalled'], true), 400);
        $data = json_decode($raw, true, 128, JSON_BIGINT_AS_STRING);
        abort_unless(is_array($data) && ($data[$topic === 'app/uninstalled' ? 'myshopify_domain' : 'shop_domain'] ?? null) === $domain, 400);
        abort_if($topic === 'shop/redact' && isset($data['customer']), 400);
        if (in_array($topic, ['app/uninstalled', 'shop/redact'], true)) {
            $stamp = strtotime((string) $request->header('X-Shopify-Triggered-At'));
            abort_unless($stamp !== false, 400);
            $shopId = (string) ($data[$topic === 'app/uninstalled' ? 'id' : 'shop_id'] ?? '');
            abort_unless(ctype_digit($shopId), 400);
            $install->revoke($domain, $shopId, $stamp, $topic === 'shop/redact');
        }

        if ($topic !== 'app/uninstalled') {
            abort_unless(ctype_digit((string) ($data['shop_id'] ?? '')), 400);
            abort_if(str_starts_with($topic, 'customers/') && ! ctype_digit((string) data_get($data, 'customer.id')), 400);
            $orders = $data['orders_to_redact'] ?? $data['orders_requested'] ?? [];
            abort_unless(is_array($orders), 400);
            ShopifyPrivacyWebhookEvent::firstOrCreate(['topic' => $topic, 'payload_hash' => hash('sha256', $raw)], [
                'shop_domain' => $domain, 'status' => ShopifyPrivacyWebhookEvent::STATUS_MANUAL_REVIEW_REQUIRED,
                'action_required' => true, 'handled_at' => now(), 'notes' => 'Verify Markets & Makers channel records and respond to the merchant.',
                'payload_summary' => ['app' => 'markets-and-makers', 'shop_id' => (string) $data['shop_id'],
                    'customer_id' => data_get($data, 'customer.id'), 'order_ids' => array_values(array_filter($orders, fn ($id) => is_scalar($id) && ctype_digit((string) $id)))],
            ]);
        }

        return response()->noContent();
    }
}
