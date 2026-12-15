<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketPerks;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketProgramHq;
use Illuminate\Http\Request;

class ProgramHqController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketProgramHq $programs) {}

    public function index(Request $request)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        if ($request->boolean('perks')) {
            return response()->view('marketplace.perks-hq', app(MarketPerks::class)->review())
                ->header('Cache-Control', 'private, no-store');
        }
        $input = $request->validate(['market_id' => 'nullable|integer|min:1', 'maker_id' => 'nullable|integer|min:1', 'search' => 'nullable|string|max:120']);
        $search = trim($input['search'] ?? '');
        $published = Market::where('status', 'published')->whereNull('superseded_by_market_id');
        $markets = (clone $published)->whereHas('makers', fn ($q) => $q->where('marketplace_market_makers.status', 'approved')
            ->where('marketplace_makers.status', 'approved')->whereNotNull('marketplace_makers.tenant_id'))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->latest('starts_at')->latest('id')->paginate(15, ['*'], 'dates')->withQueryString();
        $market = isset($input['market_id']) ? $published->findOrFail($input['market_id']) : null;
        $makers = $market ? $market->makers()->wherePivot('status', 'approved')->where('marketplace_makers.status', 'approved')
            ->whereNotNull('marketplace_makers.tenant_id')->orderBy('marketplace_makers.name')
            ->get(['marketplace_makers.id', 'marketplace_makers.name', 'marketplace_makers.tenant_id']) : collect();
        $maker = isset($input['maker_id']) ? $makers->firstWhere('id', (int) $input['maker_id']) : null;
        abort_if(isset($input['maker_id']) && ! $maker, 404);
        $events = $maker ? $this->programs->events($market, $maker) : [];
        $connections = Operation::where('kind', MarketProgramHq::LINK)->where('status', 'approved')
            ->latest('id')->paginate(25, ['*'], 'links')->withQueryString();
        $names = Maker::whereIn('id', $connections->map(fn ($link) => $link->payload['maker_id']))->pluck('name', 'id');
        $dates = Market::whereIn('id', $connections->pluck('subject_id'))->get(['id', 'name', 'starts_at', 'ends_at', 'timezone'])->keyBy('id');

        return response()->view('marketplace.programs-hq', compact('search', 'markets', 'market', 'makers', 'maker', 'events', 'connections', 'names', 'dates'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function link(Request $request)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        $input = $request->validate(['market_id' => 'required|integer|min:1', 'maker_id' => 'required|integer|min:1',
            'tenant_id' => 'required|integer|min:1', 'event_id' => 'required|integer|min:1', 'confirmed' => 'accepted']);
        $this->programs->link($request->user()->id, (int) $input['market_id'], (int) $input['maker_id'], (int) $input['tenant_id'], (int) $input['event_id']);

        return redirect()->route('marketplace.operator.programs')->with('status', 'Pay event linked. No sales or rewards were created.');
    }

    public function revoke(Request $request, int $id)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        $request->validate(['confirmed' => 'accepted']);
        $this->programs->revoke($request->user()->id, $id);

        return redirect()->route('marketplace.operator.programs')->with('status', 'Link removed. New receipt checks can no longer use it.');
    }
}
