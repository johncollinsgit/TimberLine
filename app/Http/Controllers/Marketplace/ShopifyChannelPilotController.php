<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopifyChannelPilot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ShopifyChannelPilotController extends Controller
{
    public function show(Request $request, int $id, MarketplaceAccess $access, ShopifyChannelPilot $pilot)
    {
        $maker = $access->maker($request, $id);
        $store = $pilot->store($maker);
        $import = $pilot->imported($maker, $store);
        $receipt = $pilot->receipt($maker, $store);
        $variant = null;
        $catalogUnavailable = false;
        if ($import) {
            try {
                $variant = $pilot->catalog($store);
            } catch (ConnectionException|HttpExceptionInterface $e) {
                $catalogUnavailable = true;
            }
        }
        $shipping = $pilot->shippingImported($maker, $store, $receipt);

        return response()->view('marketplace.shopify-channel-pilot', compact('maker', 'store', 'import', 'variant', 'catalogUnavailable', 'receipt', 'shipping'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $request, int $id, MarketplaceAccess $access, ShopifyChannelPilot $pilot)
    {
        $maker = $access->maker($request, $id);
        $pilot->import($maker, $pilot->store($maker), $access->identity($request)->id);

        return redirect()->route('marketplace.public.channel-pilot', $id)->with('status', 'Private variant imported.');
    }

    public function handoff(Request $request, int $id, MarketplaceAccess $access, ShopifyChannelPilot $pilot)
    {
        $maker = $access->maker($request, $id);
        $pilot->handoff($maker, $access->identity($request)->id);

        return redirect()->route('marketplace.public.channel-pilot', $id)->with('status', 'Shopify confirmed the test order.');
    }
}
