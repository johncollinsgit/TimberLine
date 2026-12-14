<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\WholesalePartnership;
use Illuminate\Http\Request;

class WholesaleController
{
    public function maker(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        abort_unless($maker->status === 'approved' && ! $request->attributes->has('studio_maker'), 403);

        return response()->view('marketplace.wholesale', ['maker' => $maker, 'hq' => false, 'deal' => WholesalePartnership::forMaker($id)->first()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function supplier(Request $request, int $id, MarketplaceAccess $access, WholesalePartnership $service)
    {
        $maker = $access->maker($request, $id);
        abort_unless($maker->status === 'approved' && ! $request->attributes->has('studio_maker'), 403);
        $service->update($maker, $request->all(), null, $access->identity($request)->id);

        return redirect()->route('marketplace.public.maker.wholesale', $id);
    }

    public function hq(Request $request)
    {
        $selected = $request->validate(['maker' => 'nullable|integer|min:1']);
        $maker = isset($selected['maker']) ? Maker::where('status', 'approved')->findOrFail($selected['maker']) : null;
        $deals = WholesalePartnership::queue()->orderByDesc('updated_at')->paginate(20);
        $makers = Maker::where('status', 'approved')->orderBy('name')->pluck('name', 'id');

        return response()->view('marketplace.wholesale', ['maker' => $maker, 'hq' => true, 'deals' => $deals, 'makers' => $makers,
            'policy' => PilotPolicy::current(), 'deal' => $maker ? WholesalePartnership::forMaker($maker->id)->first() : null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function operator(Request $request, int $id, WholesalePartnership $service)
    {
        $service->update(Maker::findOrFail($id), $request->all(), $request->user()->id, null);

        return redirect()->route('marketplace.operator.wholesale', ['maker' => $id]);
    }
}
