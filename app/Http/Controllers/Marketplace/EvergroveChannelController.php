<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\ShopifyPrivacyWebhookEvent;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use App\Services\Shopify\ShopifyHmacVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class EvergroveChannelController extends Controller
{
    public function agreement(Request $request)
    {
        if ($request->boolean('download')) {
            return response(ChannelAgreement::document(), 200, [
                'Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => 'attachment; filename="merchant-data-agreement.md"',
            ]);
        }

        return view('marketplace.channel-agreement', ['document' => ChannelAgreement::document()]);
    }

    public function renew(Request $request, int $id, int $installation, MarketplaceAccess $access, EvergroveChannelInstallation $install)
    {
        $maker = $access->maker($request, $id);
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $install->renewAgreement($maker, $identity->id, $installation, $request->only(['data_agreement', 'agreement_store', 'agreement_digest']));

        return redirect()->route('marketplace.public.selected-catalog', $maker->id)->with('status', 'Merchant data agreement accepted. Your receipt is in Shopify settings.');
    }

    public function receipt(Request $request, int $id, string $reference, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $identity = $access->identity($request);
        abort_unless($identity && $maker->memberships()->where('identity_id', $identity->id)->where('active', true)->where('role', 'owner')->exists(), 403);
        $receipt = ChannelAgreement::receipts($maker->id)->where('uuid', $reference)->firstOrFail();

        return response(ChannelAgreement::copy($receipt), 200, [
            'Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="merchant-receipt-'.$receipt->uuid.'.txt"',
        ]);
    }

    public function prepare(Request $request, int $id, MarketplaceAccess $access, EvergroveChannelInstallation $install)
    {
        $request->validate(['connect' => 'accepted']);
        $maker = $access->maker($request, $id);
        $identity = $access->identity($request);
        abort_unless($identity, 403);

        return redirect()->away($install->prepare($maker, $identity->id, $request->only(['data_agreement', 'agreement_store', 'agreement_digest'])));
    }

    public function beginSignIn(Request $request, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        abort_if($access->identity($request), 403);
        $data = $request->validate(['entry' => 'required|in:signup,signin', 'market' => 'nullable|integer|min:1']);
        if ($install->canStartInstall()) {
            $request->session()->forget(['mm_shopify_link', 'marketplace_link_provider']);
            $request->session()->put('mm_shopify_signin', [...$data, 'expires' => now()->addMinutes(30)->timestamp]);
        }

        return $this->openShopify($install);
    }

    /** Called inside Shopify Admin with a fresh App Bridge ID token. */
    public function signIn(Request $request, EvergroveChannelInstallation $install)
    {
        abort_unless($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST) && config('marketplace.enabled'), 404);
        try {
            $login = $install->ownerLogin((string) $request->bearerToken());
        } catch (ConnectionException) {
            abort(503, 'Shopify is unavailable. Try again shortly.');
        }

        // The one-use proof stays out of server request URLs, logs and referrers.
        return response()->json(['url' => route('marketplace.public.channel.link', $login['handle']).'#'.$login['proof']])
            ->header('Cache-Control', 'private, no-store');
    }

    public function finishSignIn(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access, MemberSession $sessions, AccountController $accounts)
    {
        abort_if($access->identity($request), 403);
        $intent = $request->session()->get('mm_shopify_signin');
        if (($intent['expires'] ?? 0) <= now()->timestamp || $request->session()->get('mm_shopify_link') !== $handle
            || ! is_string($request->input('proof')) || ! ($login = $install->consumeLogin($handle, $request->input('proof')))) {
            return redirect()->route('marketplace.public.account', ['role' => 'maker'])
                ->withErrors(['store' => 'Shopify sign-in expired. Open the app in Shopify again, or sign in below.']);
        }
        $request->session()->forget('mm_shopify_signin');
        $binding = ['provider' => 'shopify', 'subject' => $login['subject']];
        $id = DB::table('marketplace_social_logins')->where($binding)->value('identity_id');
        if ($id) {
            $identity = Identity::where('active', true)->where('email', $login['email'])->find($id);
            abort_unless($identity, 403);

            return $sessions->afterPrimary($request, $identity, null, [
                'role' => 'maker', 'maker' => null, 'follow_id' => null, 'security' => false,
                'remember_workspace' => $intent['entry'] === 'signup', ...MemberSession::marketIntent($intent),
            ]);
        }

        // First use must prove the mailbox in this same browser before a login can be bound.
        $request->replace(['role' => 'maker', 'entry' => $intent['entry'], ...MemberSession::marketIntent($intent)]);

        return $accounts->sendLink($request, $login['email'], $binding);
    }

    public function signup(Request $request, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        abort_unless($access->identity($request), 403);

        return $this->openShopify($install);
    }

    private function openShopify(EvergroveChannelInstallation $install)
    {
        if (! $install->canStartInstall()) {
            return back()->withErrors(['store' => 'Shopify setup is paused. You can connect later.']);
        }

        // Shopify selects the store. Only the verified handoff can identify it to us.
        return redirect()->away('https://admin.shopify.com/oauth/install?client_id='.rawurlencode(config('evergrove_channel.client_id')));
    }

    public function setup(Request $request, int $id, EvergroveChannelInstallation $install, MarketplaceAccess $access, \App\Services\Marketplace\DirectShopifyCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $owner = $access->identity($request);
        abort_unless($owner && in_array($maker->status, ['pending', 'approved'], true), 403);
        if ($request->isMethod('post')) {
            return $this->openShopify($install);
        }
        $stores = $catalog->connections($maker, $owner->id)->get();
        $enabled = $install->canStartInstall();

        return response()->view('marketplace.shopify-setup', compact('maker', 'stores', 'enabled'))
            ->header('Cache-Control', 'private, no-store');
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
        if ($identity && ($url = $install->picker($domain, $identity->id))) {
            $request->session()->forget('mm_shopify_link');

            return redirect()->to($url)->header('Referrer-Policy', 'no-referrer');
        }
        $shops = $identity?->memberships()->where('active', true)->where('role', 'owner')->with('maker')->get()->pluck('maker')->filter() ?? collect();

        if ($identity && $shops->isEmpty()) {
            return redirect()->route('marketplace.public.sell')->header('Referrer-Policy', 'no-referrer');
        }

        return response()->view('marketplace.shopify-link', compact('domain', 'identity', 'shops', 'handle'))
            ->header('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'none'")
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function authorizeLink(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        $data = $request->validate(['maker_id' => 'required|integer|min:1', 'accept' => 'accepted']);
        $maker = $access->maker($request, $data['maker_id']);
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $destination = $install->prepareDirect($handle, $maker, $identity->id, $request->only(['data_agreement', 'agreement_store', 'agreement_digest']));
        $request->session()->forget('mm_shopify_link');

        return redirect()->away($destination);
    }

    public function confirmDisconnect(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        $intent = $install->disconnectIntent($handle);
        $identity = $access->identity($request);
        if (! $identity) {
            $request->session()->put('mm_shopify_disconnect', $handle);

            return redirect()->route('marketplace.public.account', ['role' => 'maker'])->header('Referrer-Policy', 'no-referrer');
        }
        $maker = $access->maker($request, $intent['maker_id']);
        $request->session()->put('mm_disconnect_confirmation', [$handle, $identity->id]);

        return response()->view('marketplace.shopify-disconnect', ['maker' => $maker, 'handle' => $handle, 'domain' => $intent['domain'],
            'direct' => $intent['kind'] === 'mm_direct_store_install'])->header('Referrer-Policy', 'no-referrer')
            ->header('Content-Security-Policy', "frame-ancestors 'none'");
    }

    public function disconnect(Request $request, string $handle, EvergroveChannelInstallation $install, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity && $request->session()->get('mm_disconnect_confirmation') === [$handle, $identity->id], 403);
        $request->validate(['disconnect' => 'accepted']);
        $maker = $access->maker($request, $install->disconnectIntent($handle)['maker_id']);
        try {
            $install->disconnect($handle, $maker, $identity->id);
        } catch (ConnectionException|HttpExceptionInterface $e) {
            if ($e instanceof HttpExceptionInterface && ! in_array($e->getStatusCode(), [502, 503], true)) {
                throw $e;
            }

            return redirect()->route('marketplace.public.channel.disconnect', $handle)
                ->with('status', 'Shopify could not confirm the disconnect. Review the details and try again.');
        }
        $request->session()->forget('mm_disconnect_confirmation');

        return redirect()->route('marketplace.public.maker.dashboard', $maker->id)
            ->with('status', 'Shop disconnected. Markets & Makers is still installed in Shopify.');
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

        $data = $request->validate(['after' => ['nullable', 'string', 'max:4096']]);

        return response()->json($install->publicationCount((string) $request->bearerToken(), $data['after'] ?? null))->header('Cache-Control', 'private, no-store');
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
            $lookup = [];
            if (str_starts_with($topic, 'customers/')) {
                $customerId = data_get($data, 'customer.id');
                if ($customerId === null) {
                    // Shopify can send an email alone. Keep the manual lookup sealed
                    // and omit the address entirely when a customer ID is available.
                    $email = data_get($data, 'customer.email');
                    abort_unless(is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL), 400);
                    $lookup['customer_email_encrypted'] = Crypt::encryptString($email);
                } else {
                    abort_unless((is_int($customerId) || is_string($customerId)) && ctype_digit((string) $customerId), 400);
                    $lookup['customer_id'] = $customerId;
                }
            }
            $orders = $data['orders_to_redact'] ?? $data['orders_requested'] ?? [];
            abort_unless(is_array($orders), 400);
            ShopifyPrivacyWebhookEvent::firstOrCreate(['topic' => $topic, 'payload_hash' => hash('sha256', $raw)], [
                'shop_domain' => $domain, 'status' => ShopifyPrivacyWebhookEvent::STATUS_MANUAL_REVIEW_REQUIRED,
                'action_required' => true, 'handled_at' => now(), 'notes' => 'Verify Markets & Makers channel records and respond to the merchant.',
                'payload_summary' => ['app' => 'markets-and-makers', 'shop_id' => (string) $data['shop_id'],
                    ...$lookup, 'order_ids' => array_values(array_filter($orders, fn ($id) => is_scalar($id) && ctype_digit((string) $id)))],
            ]);
        }

        return response()->noContent();
    }
}
