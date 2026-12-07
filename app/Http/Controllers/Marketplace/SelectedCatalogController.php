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
    public function visit(int $selection, ShopifySelectedCatalog $catalog)
    {
        $row = ChannelVariant::publiclyVisible()->findOrFail($selection);
        $catalog->refresh($row->id);
        $row = ChannelVariant::publiclyVisible()->findOrFail($row->id);
        abort_unless($row->snapshot['available'], 410, 'This variant is sold out at the maker’s store.');

        return redirect()->away($row->snapshot['url'])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $cursor = $request->validate(['after' => 'nullable|string|max:2000'])['after'] ?? null;
        $selected = ChannelVariant::where('maker_id', $maker->id)->orderBy('title')->paginate(24, ['*'], 'selected');
        $page = null;
        $state = null;
        try {
            $page = $catalog->browse($catalog->store($maker), $cursor);
        } catch (ConnectionException|HttpExceptionInterface $e) {
            $state = 'Connect an installed USD retail Shopify store with product and inventory read access to browse variants.';
        }

        return response()->view('marketplace.selected-catalog', compact('maker', 'page', 'state', 'selected'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function select(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['variant' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'], 'share' => 'accepted']);
        $catalog->select($maker, $data['variant']);

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Variant shared on Markets & Makers.');
    }

    public function remove(Request $request, int $id, int $selection, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        ChannelVariant::where('maker_id', $maker->id)->findOrFail($selection)->delete();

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
