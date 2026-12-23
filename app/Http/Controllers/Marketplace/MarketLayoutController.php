<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketLayout;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class MarketLayoutController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketApplications $applications, private MarketLayout $layout) {}

    private function identity(Request $request): Identity
    {
        $member = $this->access->identity($request);
        abort_unless($member, 403);

        return $member;
    }

    public function index(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $market = $this->applications->managed($marketId, $identity);
        $call = $this->applications->settings($marketId);
        $roster = $this->layout->roster($market);
        $cells = $this->layout->plan($call, $roster);
        $occupied = $roster->filter(fn ($row) => filled($row['booth']))->keyBy(fn ($row) => mb_strtolower(trim($row['booth'])));
        $available = array_filter($call->booths(), fn ($label) => ! $occupied->has(mb_strtolower($label)));
        $editable = ! app(MarketNotices::class)->cancelled($market) && $market->ends_at->isFuture() && in_array($market->status, ['draft', 'published'], true);
        $templates = $editable ? Market::whereNull('superseded_by_market_id')->whereKeyNot($marketId)
            ->whereIn('id', MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')->select('market_id'))
            ->whereIn('id', Operation::where('kind', MarketLayout::MAP)->select('subject_id'))
            ->latest('starts_at')->limit(25)->get(['id', 'name', 'starts_at', 'timezone']) : collect();
        $preview = null;
        if ($request->filled('copy')) {
            $source = $templates->firstWhere('id', $request->integer('copy'));
            abort_unless($source, 404);
            $preview = $this->layout->plan($this->applications->settings($source->id), collect());
        }

        return response()->view('marketplace.organizer-layout', compact('market', 'call', 'roster', 'cells', 'available',
            'editable', 'templates', 'preview'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $this->layout->save($marketId, $identity, $request->validate([
            'revision' => 'required|integer|min:0', 'cells' => 'required|array|list|min:1|max:1000',
            'cells.*' => 'required|array:x,y,label,kind', 'cells.*.x' => 'required|integer|between:0,59',
            'cells.*.y' => 'required|integer|between:0,99', 'cells.*.kind' => 'required|in:booth,landmark',
            'cells.*.label' => 'required|string|max:100',
        ]));

        return $request->expectsJson() ? response()->json(['saved' => true])
            : redirect()->route('marketplace.public.organizer.layout', $marketId)->with('status', 'Booth map saved.');
    }

    public function assign(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $this->layout->assign($marketId, $identity, $request->validate([
            'key' => ['required', 'string', 'regex:/^[mv][1-9][0-9]*$/D'], 'revision' => 'required|integer|min:0',
            'vendor_revision' => 'nullable|integer|min:1', 'booth' => 'nullable|string|max:100',
            'previous' => 'nullable|string|max:100',
        ]));

        return redirect()->route('marketplace.public.organizer.layout', $marketId)->withFragment('vendor-'.$request->input('key'))
            ->with('status', 'Booth updated.');
    }

    public function checkIn(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $this->layout->checkIn($marketId, $identity, $request->validate([
            'key' => ['required', 'string', 'regex:/^[mv][1-9][0-9]*$/D'], 'version' => 'required|integer|min:0',
            'admission' => 'required|string|size:64', 'present' => 'required|boolean',
        ]));

        return redirect()->route('marketplace.public.organizer.layout', $marketId)->withFragment('vendor-'.$request->input('key'))
            ->with('status', $request->boolean('present') ? 'Vendor checked in.' : 'Check-in undone.');
    }
}
