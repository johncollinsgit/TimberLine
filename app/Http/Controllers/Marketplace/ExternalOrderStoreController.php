<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\ExternalOrderStores;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class ExternalOrderStoreController extends Controller
{
    public function index(Request $request, int $id, MarketplaceAccess $access, ExternalOrderStores $stores)
    {
        $maker = $access->maker($request, $id);
        $connections = $maker->tenant_id ? $stores->verifiedConnections($maker) : collect();
        $bindings = Operation::where('kind', ExternalOrderStores::BINDING)->where('subject_id', $maker->id)->get();
        $listings = $maker->listings()->where('status', 'approved')->orderBy('title')->get(['id', 'title']);

        return response()->view('marketplace.external-orders', compact('maker', 'connections', 'bindings', 'listings'))->header('Cache-Control', 'private, no-store');
    }

    public function bind(Request $request, int $id, MarketplaceAccess $access, ExternalOrderStores $stores)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['connection' => 'required|integer', 'listing' => 'required|integer', 'product' => 'required|alpha_dash:ascii|max:100',
            'variant' => 'required|alpha_dash:ascii|max:100', 'accept' => 'accepted']);
        $listing = $maker->listings()->findOrFail($data['listing']);
        $stores->bind($maker, $listing, (int) $data['connection'], $data['product'], $data['variant'], $access->identity($request)->id);

        return back()->with('status', 'Order delivery connected for '.$listing->title.'.');
    }

    public function pause(Request $request, int $id, string $uuid, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        Operation::where('kind', ExternalOrderStores::BINDING)->where('subject_id', $maker->id)->where('uuid', $uuid)->firstOrFail()->update(['status' => 'paused']);

        return back()->with('status', 'New orders for this listing are paused.');
    }
}
