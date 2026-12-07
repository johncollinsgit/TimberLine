<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Shopify\ShopifyHmacVerifier;
use Illuminate\Http\Request;

class EvergroveChannelController extends Controller
{
    public function home(Request $request, EvergroveChannelInstallation $install, ShopifyHmacVerifier $hmac)
    {
        abort_unless($install->enabled() && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $shop = (string) $request->query('shop', '');
        abort_unless($hmac->verifyQuery($request->query(), config('evergrove_channel.client_secret'))
            && abs(now()->timestamp - (int) $request->query('timestamp')) <= 300 && preg_match('/^[a-z0-9][a-z0-9-]{0,62}\.myshopify\.com$/D', $shop), 403);

        return response()->view('marketplace.evergrove-channel', ['clientId' => config('evergrove_channel.client_id')])
            ->header('Content-Security-Policy', 'frame-ancestors https://admin.shopify.com https://'.$shop."; base-uri 'none'; object-src 'none'")
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $install->connect((string) $request->bearerToken());

        return response()->json(['connected' => true])->header('Cache-Control', 'private, no-store');
    }

    public function webhook(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($install->enabled() && $request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);
        $raw = $request->getContent();
        abort_unless($raw !== '' && strlen($raw) <= 2000000 && hash_equals(base64_encode(hash_hmac('sha256', $raw, config('evergrove_channel.client_secret'), true)), (string) $request->header('X-Shopify-Hmac-Sha256')), 401);
        $topic = (string) $request->header('X-Shopify-Topic');
        abort_unless(in_array($topic, ['customers/data_request', 'customers/redact', 'shop/redact', 'app/uninstalled'], true), 400);
        $domain = (string) $request->header('X-Shopify-Shop-Domain');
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

        // This private channel stores no Shopify customer records. No customer information is retained by this receiver.
        return response()->noContent();
    }
}
