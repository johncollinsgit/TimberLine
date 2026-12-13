<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MakerMarketPlanController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketApplications $applications) {}

    public function show(Request $request, int $id)
    {
        return $this->wizard($request, $this->access->maker($request, $id));
    }

    public function submit(Request $request, int $id)
    {
        $maker = $this->access->maker($request, $id);
        $data = $request->validate([
            'action' => 'required|in:review,edit,save',
            'revision' => 'required|string|size:64',
            'choices' => 'sometimes|array|list|max:365',
            'choices.*' => ['string', 'distinct', 'regex:/\A[1-9][0-9]{0,18}:[0-9a-f]{64}\z/'],
            'receipt' => 'required_if:action,save,edit|string|size:64',
        ]);
        if ($data['action'] !== 'save') {
            return $this->wizard($request, $maker, $data);
        }

        return DB::transaction(function () use ($request, $id, $data) {
            $locked = Maker::lockForUpdate()->findOrFail($id);
            abort_unless($locked->memberships()->where('identity_id', $request->session()->get('marketplace_identity'))
                ->where('active', true)->where('role', 'owner')->lockForUpdate()->first(), 403);

            return $this->wizard($request, $locked, $data);
        }, 3);
    }

    private function wizard(Request $request, Maker $maker, array $data = [])
    {
        abort_unless(in_array($maker->status, ['pending', 'approved'], true), 403);
        $action = $data['action'] ?? 'select';
        $save = $action === 'save';
        $plan = $maker->private_details['market_plan'] ?? [];
        $version = $plan['version'] ?? 0;
        $revision = $this->stamp('plan', [$maker->id, $request->session()->get('marketplace_identity'), $version]);
        if ($data && ! hash_equals($revision, $data['revision'])) {
            throw ValidationException::withMessages(['revision' => 'Your market plan changed. Review the saved dates and try again.']);
        }

        // Only lock the dates being committed, never the whole public calendar.
        $submitted = $data['choices'] ?? [];
        $ids = array_map('intval', $submitted);
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('starts_at', '>', now())->whereColumn('ends_at', '>', 'starts_at')
            ->when($save, fn ($query) => $query->whereKey($ids)->lockForUpdate())
            ->orderBy('starts_at')->orderBy('id')->get();
        $roster = DB::table('marketplace_market_makers')->where('maker_id', $maker->id)
            ->whereIn('market_id', $markets->modelKeys())->when($save, fn ($query) => $query->lockForUpdate())
            ->get(['market_id', 'status', 'booth']);
        $participation = $roster->pluck('status', 'market_id');
        $confirmed = $roster->where('status', 'approved')->pluck('booth', 'market_id');

        $choices = $dates = $selected = $changed = [];
        foreach ($markets as $market) {
            $id = $market->id;
            $dates[$id] = $this->stamp('date', [$id, $market->name, $this->applications->eventVersion($market)]);
            $choices[$id] = $id.':'.$this->stamp('choice', [$revision, $dates[$id], $participation->get($id)]);
            if ($confirmed->has($id)) {
                continue;
            }
            $saved = $plan['dates'][$id] ?? null;
            if ($saved && $saved !== $dates[$id]) {
                $changed[] = $id;
            }
            if ($data ? in_array($choices[$id], $submitted, true) : $saved === $dates[$id]) {
                $selected[] = $id;
            }
        }
        if ($data && count($selected) !== count($submitted)) {
            throw ValidationException::withMessages(['choices' => 'A market changed or is no longer available. Check the dates again.']);
        }

        // Bind the review to this owner, shop and exact set of dated choices.
        $receipt = $this->stamp('review', [$revision, array_intersect_key($choices, array_flip($selected))]);
        if (isset($data['receipt']) && ! hash_equals($receipt, $data['receipt'])) {
            throw ValidationException::withMessages(['receipt' => 'Review your chosen dates again before saving.']);
        }
        if ($save) {
            // A private plan cannot apply, accept an offer, or change an official roster.
            $maker->update(['private_details' => array_replace($maker->private_details ?? [], [
                'market_plan' => ['version' => $version + 1, 'dates' => array_intersect_key($dates, array_flip($selected))],
            ])]);

            return redirect()->route('marketplace.public.maker.market-plan', $maker->id)
                ->with('plan_saved', true)->with('status', 'Your market plan was saved privately.');
        }

        $review = $action === 'review';
        if (! $review) {
            $receipt = null;
        }

        app(MarketCovers::class)->attach($markets);

        return response()->view('marketplace.maker-market-plan', compact(
            'maker', 'markets', 'participation', 'confirmed', 'selected', 'choices', 'changed', 'revision', 'review', 'receipt'
        ))->header('Cache-Control', 'private, no-store');
    }

    private function stamp(string $purpose, array $data): string
    {
        return hash_hmac('sha256', 'maker-plan:'.$purpose.':'.json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
