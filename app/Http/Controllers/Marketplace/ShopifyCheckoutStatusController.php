<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Setting;
use App\Models\ShopifyStore;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\EvergroveChannelInstallation;
use App\Services\Marketplace\HostedShopPay;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopifyChannelCommission;
use App\Services\Marketplace\StoreOrderChannels;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

class ShopifyCheckoutStatusController extends Controller
{
    public function __invoke(Request $request, int $id, int $installation, MarketplaceAccess $access)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $access->maker($request, $id);
        $store = StoreOrderChannels::connections($maker)->firstWhere('id', $installation);
        abort_unless($store, 404);
        $data = $store->payload;
        $domain = $data['domain'] ?? '';
        abort_unless(preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $domain), 404);
        $connected = $maker->status === 'approved' && app(EvergroveChannelInstallation::class)->enabled()
            && (int) ($data['maker_id'] ?? 0) === $maker->id && filled($data['shop_gid'] ?? null)
            && (int) ($data['refresh_expires_at'] ?? 0) > now()->timestamp && ChannelAgreement::current($data)
            && ($store->kind === 'mm_direct_store_install' || ShopifyStore::forTenantId($maker->tenant_id)
                ->whereKey($store->subject_id)->where('shop_domain', $domain)->exists());
        $test = ($data['mode'] ?? null) === 'test';
        $paidEnabled = (bool) config('evergrove_channel.paid_enabled');
        $liveMode = ($data['mode'] ?? null) === 'live';
        $canCheck = $connected && $liveMode && $paidEnabled
            && ctype_digit((string) config('evergrove_channel.partner_id')) && filled(config('evergrove_channel.partner_token'));
        $selected = $connected && $liveMode && $paidEnabled
            && in_array($installation, Setting::find(1)?->readiness['live_shopify_installations'] ?? [], true);
        $key = 'shopify-billing-'.HostedShopPay::binding($store);

        if ($request->isMethod('POST')) {
            abort_unless($canCheck, 409);
            try {
                // Billing needs only the IDs verified at installation. Do not refresh the grant.
                $confirmed = app(ShopifyChannelCommission::class)->ready($domain, [
                    'app_id' => 'gid://shopify/App/'.config('evergrove_channel.app_id'),
                    'shop_gid' => $data['shop_gid'],
                ]);
                $result = $confirmed ? 'Billing verified' : 'Billing unconfirmed';
            } catch (ConnectionException) {
                $result = 'Shopify is unreachable';
            }

            return redirect()->route('marketplace.public.selected-catalog.checkout', [$id, $installation], 303)->with($key, $result);
        }

        $result = $canCheck ? $request->session()->get($key) : null;
        $variantCount = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->where('shop_domain', $domain)
            ->when($store->kind === 'mm_direct_store_install',
                fn ($query) => $query->where('channel_installation_id', $installation)->whereNull('shopify_store_id'),
                fn ($query) => $query->where('shopify_store_id', $store->subject_id)->whereNull('channel_installation_id'))->count();

        return response()->view('marketplace.shopify-checkout-status', compact(
            'maker', 'installation', 'domain', 'connected', 'test', 'paidEnabled', 'selected', 'canCheck', 'result', 'variantCount',
        ))->header('Cache-Control', 'private, no-store');
    }
}
