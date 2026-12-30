<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusCalendar;
use App\Services\Marketplace\MakerPlusPlanner;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class MakerPlusPlannerController
{
    public function __construct(
        private MarketplaceAccess $access,
        private MakerPlusAccess $plus,
        private MakerPlusPlanner $planner,
    ) {}

    private function owner(Request $request, int $id, bool $writing = false): array
    {
        $member = $this->access->identity($request);
        abort_unless($member && ! $request->attributes->has('studio_maker'), 403);
        $shop = Maker::whereIn('status', MakerPlusAccess::workspaceStatuses($request, $member))->when($writing, fn ($query) => $query->lockForUpdate())->findOrFail($id);
        abort_unless($shop->memberships()->where('identity_id', $member->id)->where('role', 'owner')->where('active', true)
            ->when($writing, fn ($query) => $query->lockForUpdate())->first() && $this->plus->planningActive($shop), 403);

        return [$shop, $member->id];
    }

    public function preferences(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            [$maker, $owner] = $this->owner($request, $id, true);
            $this->planner->preferences($maker, $owner, $request->validate([
                'revision' => 'required|string|size:64',
                'zip' => ['nullable', 'required_with:radius', 'string', 'regex:/^[0-9]{5}$/D'],
                'radius' => ['nullable', 'integer', Rule::in(MakerPlusPlanner::RADII)],
                'category' => 'nullable|string|max:500',
            ], ['zip.required_with' => 'Add a starting ZIP code to filter by distance.']));
        }, 3);

        return redirect()->route('marketplace.public.plus.workspace', $id)->withFragment('opportunities')
            ->with('status', 'Your market preferences were saved.');
    }

    public function track(Request $request, int $id, int $market): RedirectResponse
    {
        DB::transaction(function () use ($request, $id, $market) {
            // Use the application workflow’s lock order. Rebuild the opportunity before writing private details.
            Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('starts_at', '>', now())
                ->lockForUpdate()->findOrFail($market);
            [$maker, $owner] = $this->owner($request, $id, true);
            $this->planner->track($maker, $owner, $market, $request->validate([
                'revision' => 'required|string|size:64',
                'stage' => ['required', 'string', Rule::in([...array_keys(MakerPlusPlanner::STAGES), 'remove'])],
            ]));
        }, 3);

        $removed = $request->input('stage') === 'remove';

        return redirect()->route('marketplace.public.plus.workspace', ['id' => $id, 'tool' => 'tracker'])
            ->withFragment($removed ? 'opportunities' : 'opportunity-'.$market)
            ->with('planner_updated', $removed ? null : $market)
            ->with('planner_removed', $removed);
    }

    public function calendar(Request $request, int $id, int $market, MakerPlusCalendar $calendar): Response
    {
        [$maker, $owner] = $this->owner($request, $id);
        $row = $this->planner->find($maker, $owner, $market);
        abort_unless($row['dates'] && $request->query('revision', $row['revision']) === $row['revision'], 404);

        return response($calendar->render($row), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="applications-'.$market.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
