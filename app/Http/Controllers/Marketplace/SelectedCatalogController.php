<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopifySelectedCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SelectedCatalogController extends Controller
{
    public function visit(Request $request, int $selection, ShopifySelectedCatalog $catalog)
    {
        $row = ChannelVariant::publiclyVisible()->findOrFail($selection);
        $catalog->refresh($row->id);
        $row = ChannelVariant::publiclyVisible()->findOrFail($row->id);
        abort_unless($row->snapshot['available'], 410, 'This variant is sold out at the maker’s store.');

        $canBuy = app(\App\Services\Marketplace\StoreOrderChannels::class)->ready($row);
        $viewer = app(MarketplaceAccess::class)->identity($request);
        $saved = $viewer && app(\App\Services\Marketplace\CustomerFavorites::class)->savedSelections($viewer)->whereKey($row->id)->exists();

        return response()->view('marketplace.store-preview', compact('row', 'viewer', 'saved', 'canBuy'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $selection, MarketplaceAccess $access)
    {
        $viewer = $access->identity($request);
        abort_unless($viewer, 403);
        $request->validate(['selected' => 'required|boolean']);
        $row = ChannelVariant::publiclyVisible()->findOrFail($selection);
        app(\App\Services\Marketplace\CustomerFavorites::class)->saveSelection($viewer, $row->id, $request->boolean('selected'));

        return redirect()->route('marketplace.public.selected-catalog.visit', $selection);
    }

    public function enableOrders(Request $request, int $id, int $selection, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['accept' => 'accepted', 'terms' => 'required|string|max:80']);
        $row = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->findOrFail($selection);
        app(\App\Services\Marketplace\StoreOrderChannels::class)->accept($row, $access->identity($request)->id, $data['terms']);

        return redirect()->route('marketplace.public.selected-catalog', $maker->id)->with('status', 'Commission terms saved. Check seller setup for checkout availability.');
    }

    public function show(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $cursor = $request->validate(['after' => 'nullable|string|max:2000'])['after'] ?? null;
        $selected = ChannelVariant::where('maker_id', $maker->id)->orderBy('title')->paginate(24, ['*'], 'selected');
        $direct = \App\Models\Marketplace\Operation::where('kind', 'mm_direct_store_install')->where('subject_id', $maker->id)->where('status', 'connected')->get();
        $page = null;
        $state = null;
        $channel = null;
        $domain = null;
        $shared = [];

        try {
            if ($direct->isEmpty() || $maker->tenant_id) {
                $store = $catalog->store($maker);
                $domain = $store->shop_domain;
                $channel = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->makerStatus($maker, $store);
                $page = $catalog->browse($store, $cursor);
                $shared = ChannelVariant::where('maker_id', $maker->id)->where('shopify_store_id', $store->id)
                    ->where('shop_domain', $domain)->whereIn('variant_id', $page['variants']->pluck('legacyResourceId'))
                    ->pluck('variant_id')->map(fn ($id) => (string) $id)->all();
            }
        } catch (ConnectionException|HttpExceptionInterface $e) {
            $state = 'Connect an installed USD retail Shopify store with product and inventory read access to browse variants.';
        }

        $enabledShops = [];
        foreach ($selected->pluck('shop_domain')->unique() as $selectedDomain) {
            try {
                $installed = app(\App\Services\Marketplace\MarketplaceHostedShopify::class)->settings($selectedDomain);
                if (($installed['enabled'] ?? false) && (int) $installed['maker_id'] === $maker->id) {
                    $enabledShops[] = $selectedDomain;
                }
            } catch (ConnectionException|HttpExceptionInterface) {
                continue;
            }
        }

        $terms = \App\Services\Marketplace\StoreOrderChannels::terms();
        $channels = app(\App\Services\Marketplace\StoreOrderChannels::class);
        $receipts = \App\Models\Marketplace\Operation::where('kind', 'hosted_store_terms')->where('subject_id', $maker->id)
            ->where('status', 'accepted')->whereIn('uuid', $selected->getCollection()->map(fn ($row) => $channels->receiptKey($row, $terms)))->pluck('uuid')->all();

        return response()->view('marketplace.selected-catalog', compact('maker', 'page', 'state', 'selected', 'enabledShops', 'direct', 'channel', 'domain', 'shared', 'receipts', 'channels'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function select(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        if ($request->has('catalog_page')) {
            $checked = $request->validate([
                'catalog_page' => 'required|string|max:255',
                'share' => 'accepted',
                'variants' => 'required|array|list|min:1|max:24',
                'variants.*' => ['string', 'distinct:strict', 'regex:/^[1-9][0-9]{0,19}$/D'],
                'after' => 'nullable|string|max:2000',
            ], ['variants.required' => 'Check at least one product to share.']);
            $catalog->shareChecked($maker, $checked['catalog_page'], $checked['variants']);

            return redirect()->route('marketplace.public.selected-catalog', ['id' => $id, 'after' => $checked['after'] ?? null])
                ->with('status', 'Your checked products are shared on Markets & Makers.');
        }
        $data = $request->validate(['variant' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'], 'share' => 'accepted']);
        $catalog->select($maker, $data['variant']);

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Variant shared on Markets & Makers.');
    }

    public function remove(Request $request, int $id, int $selection, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        ChannelVariant::where('maker_id', $maker->id)->whereNull('channel_installation_id')->findOrFail($selection)->delete();

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Variant removed from Markets & Makers.');
    }

    public function updates(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $request->validate(['updates' => 'accepted']);
        $catalog->enableUpdates($maker);

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Shopify confirmed the product and inventory subscriptions.');
    }
}
