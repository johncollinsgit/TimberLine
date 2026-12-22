<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PaymentEvent;
use App\Services\Marketplace\HostedCheckoutResume;
use App\Services\Marketplace\HostedOrderReceipt;
use App\Services\Marketplace\HostedShopBag;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\ShopifyCommissionReport;
use App\Services\Marketplace\ShopifyFeeEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ChannelCheckoutController extends Controller
{
    public function checkout(Request $request, int $selection, MarketplaceHostedShopify $api)
    {
        $data = $request->validate(['key' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:99', 'wallet' => 'sometimes|required|in:shop_pay']);
        $checkout = $api->checkout($request, $selection, $data['key'], (int) $data['quantity'], isset($data['wallet']));

        return redirect()->away($checkout->provider_cart['url'], 303)->header('Cache-Control', 'private, no-store');
    }

    public function addToBag(Request $request, int $selection, HostedShopBag $bag)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:1|max:99']);
        $bag->add($request, $selection, (int) $data['quantity']);

        return redirect('/cart')->with('status', 'Added to your bag.');
    }

    public function removeFromBag(Request $request, HostedShopBag $bag)
    {
        $data = $request->validate(['group' => 'required|string|max:60', 'selection' => 'required|integer|min:1']);
        $bag->remove($request, $data['group'], (int) $data['selection']);

        return redirect('/cart');
    }

    public function checkoutBag(Request $request, HostedShopBag $bag)
    {
        $data = $request->validate(['group' => 'required|string|max:60', 'key' => 'required|uuid', 'wallet' => 'sometimes|required|in:shop_pay']);
        $checkout = $bag->checkout($request, $data['group'], $data['key'], isset($data['wallet']));

        return redirect()->away($checkout->provider_cart['url'], 303)->header('Cache-Control', 'private, no-store');
    }

    public function moveToReceipts(Request $request, HostedShopBag $bag)
    {
        $data = $request->validate(['group' => 'required|string|max:60', 'key' => 'required|uuid']);
        $bag->moveToReceipts($request, $data['group'], $data['key']);

        return redirect('/cart')->with('status', 'The open checkout is in your store receipts.');
    }

    private function ownedCheckout(Request $request, string $uuid, MarketplaceAccess $access): Checkout
    {
        $checkout = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('uuid', $uuid)->firstOrFail();
        $identity = $access->identity($request);
        abort_unless(($checkout->identity_id && $identity?->id === (int) $checkout->identity_id)
            || (! $checkout->identity_id && hash_equals($checkout->session_hash, app(MarketplaceCheckout::class)->owner($request))), 404);

        return $checkout;
    }

    public function receipt(Request $request, string $uuid, MarketplaceAccess $access, HostedCheckoutResume $resume)
    {
        $checkout = $this->ownedCheckout($request, $uuid, $access);
        $canResume = $resume->available($checkout);

        $makerId = (int) ($checkout->snapshot['maker_id'] ?? 0);
        $maker = $checkout->group_key === 'shop:'.$makerId
            ? Maker::where('status', 'approved')->find($makerId) : null;

        return response()->view('marketplace.channel-receipt', compact('checkout', 'canResume', 'maker'))->header('Cache-Control', 'private, no-store');
    }

    public function resume(Request $request, string $uuid, MarketplaceAccess $access, HostedCheckoutResume $resume)
    {
        $checkout = $this->ownedCheckout($request, $uuid, $access);
        $url = $resume->url($checkout, $request->ip());
        if (! $url) {
            return redirect()->route('marketplace.public.channel.receipt', $uuid, 303)
                ->withErrors(['checkout' => 'We couldn’t reopen this checkout. Check your order confirmation before trying again.'])
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->away($url, 303)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function receipts(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        $query = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER);
        if ($identity) {
            $query->where('identity_id', $identity->id);
        } else {
            $query->whereNull('identity_id')->where('session_hash', app(MarketplaceCheckout::class)->owner($request));
        }
        $receipts = $query->latest('id')->paginate(20);

        return response()->view('marketplace.channel-receipts', ['receipts' => $receipts, 'signedIn' => (bool) $identity])->header('Cache-Control', 'private, no-store');
    }

    public function maker(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $receipts = Operation::where('kind', MarketplaceHostedShopify::FEE)->where('subject_id', $maker->id)->latest('id')->paginate(25);

        return response()->view('marketplace.channel-statement', compact('maker', 'receipts'))->header('Cache-Control', 'private, no-store');
    }

    public function operations(Request $request, ShopifyCommissionReport $report)
    {
        $filters = $request->validate(['state' => ['nullable', Rule::in(array_keys(ShopifyCommissionReport::FILTERS))],
            'maker' => 'nullable|integer|min:1']);
        $policy = PilotPolicy::current();
        $labels = MarketplaceRates::labels($policy);
        $examples = [];
        foreach (['standard' => 'Standard', 'retail' => 'Everbranch Retail'] as $key => $label) {
            // A read-only $100 illustration. Actual receipt amounts always use the accepted terms.
            $fee = $policy[$key.'_bps'];
            $remaining = intdiv(6000 * $fee + 5000, 10000);
            $examples[] = ['label' => $label, 'rate' => $labels[$key], 'fee' => $fee, 'credit' => $fee - $remaining, 'remaining' => $remaining];
        }

        return response()->view('marketplace.channel-operations', $report->page($filters) + compact('examples'))->header('Cache-Control', 'private, no-store');
    }

    public function matchFee(Request $request, int $receipt, ShopifyFeeEvidence $evidence)
    {
        $data = $request->validate(['stage' => 'required|in:billed,collected', 'amount' => ['required', 'string', 'regex:/^-?\d{1,7}(?:\.\d{1,2})?$/D'],
            'reference' => 'required|string|min:5|max:120', 'verified' => 'required|accepted', 'fingerprint' => 'required|string|size:64']);
        $cents = \App\Services\Marketplace\MarketplaceShopify::cents(ltrim($data['amount'], '-'));
        $evidence->record($receipt, $data['stage'], str_starts_with($data['amount'], '-') ? -$cents : $cents, $data['reference'], $request->user()->id, $data['fingerprint']);

        return back()->with('status', 'Partner statement evidence recorded.');
    }

    public function webhook(Request $request, MarketplaceHostedShopify $api)
    {
        $raw = $request->getContent();
        $domain = (string) $request->header('X-Shopify-Shop-Domain');
        $topic = (string) $request->header('X-Shopify-Topic');
        $id = (string) $request->header('X-Shopify-Event-Id');
        abort_unless(strlen($raw) <= 2000000 && Str::isUuid($id) && preg_match('/^[a-z0-9][a-z0-9-]{0,62}\.myshopify\.com$/D', $domain)
            && in_array($topic, ['orders/paid', 'orders/updated', 'orders/cancelled', 'refunds/create'], true), 400);
        $settings = $api->settings($domain);
        $secret = $settings['webhook_secret'] ?? null;
        abort_unless(filled($secret) && hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), (string) $request->header('X-Shopify-Hmac-Sha256')), 401);
        $data = json_decode($raw, true, 96, JSON_BIGINT_AS_STRING);
        $orderId = $data[$topic === 'refunds/create' ? 'order_id' : 'id'] ?? '';
        abort_unless(preg_match('/^[1-9][0-9]{0,19}$/D', (string) $orderId), 400);
        $gid = 'gid://shopify/Order/'.$orderId;
        // A store can send notifications for orders from other channels. Only retain a
        // reference for our own checkouts, including when a refund arrives before payment.
        $checkouts = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('group_key', 'shop:'.$settings['maker_id']);
        if (! (clone $checkouts)->whereIn('provider_order_gid', \App\Services\Marketplace\ChannelPrivacy::orderReferences($gid))->exists()) {
            $checkouts->whereNull('provider_order_gid');
            if ($topic === 'refunds/create') {
                if (! $checkouts->exists()) {
                    return response()->noContent();
                }
                $origin = $api->graph($domain, $settings, HostedOrderReceipt::ORIGIN, ['id' => $gid]);
                abort_unless(data_get($origin, 'shop.myshopifyDomain') === $domain && data_get($origin, 'order.id') === $gid, 503);
                if (data_get($origin, 'order.app.id') !== $settings['app_id']) {
                    return response()->noContent();
                }
            } else {
                $key = data_get(collect($data['note_attributes'] ?? [])->firstWhere('name', 'markets_makers_checkout'), 'value');
                if (! is_string($key) || ! Str::isUuid($key) || ! $checkouts->where('uuid', $key)->exists()) {
                    return response()->noContent();
                }
            }
        }
        $event = PaymentEvent::firstOrCreate(['provider' => MarketplaceHostedShopify::PROVIDER, 'merchant_key' => $domain, 'event_id' => $id], [
            'payload_hash' => hash('sha256', $raw), 'payload' => ['gid' => $gid, 'topic' => $topic], 'status' => 'pending',
        ]);
        abort_unless(hash_equals($event->payload_hash, hash('sha256', $raw)), 409);
        $this->process($event);

        return response()->noContent();
    }

    public function process(PaymentEvent $event): void
    {
        if ($event->provider !== MarketplaceHostedShopify::PROVIDER || $event->status === 'processed') {
            return;
        }
        try {
            app(HostedOrderReceipt::class)->reconcile($event->merchant_key, $event->payload['gid']);
            $event->update(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null]);
        } catch (Throwable) {
            $event->update(['status' => 'failed', 'failure_code' => 'hosted_order_read_required']);
        }
    }
}
