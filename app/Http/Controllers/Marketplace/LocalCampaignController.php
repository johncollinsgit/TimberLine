<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MarketMondays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LocalCampaignController extends Controller
{
    public function index(Request $request, MarketMondays $mondays)
    {
        $campaigns = LocalCampaign::with('market')->latest('id')->paginate(25);
        $markets = Market::with('pickupLocation')->where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now())->orderBy('starts_at')->get()->filter(fn ($market) => $mondays->state($market));
        $inquiries = DB::table('marketplace_ad_requests as ad')->join('marketplace_makers as maker', 'maker.id', '=', 'ad.maker_id')
            ->where('ad.placement', 'mondays')->where('ad.status', 'reviewing')->where('maker.status', 'approved')
            ->select('ad.id', 'ad.title', 'ad.budget_cents', 'maker.name')->get();
        $selected = $inquiries->firstWhere('id', $request->integer('request_id'));

        return view('marketplace.local-campaigns', compact('campaigns', 'markets', 'inquiries', 'selected'));
    }

    public function store(Request $request, MarketMondays $mondays)
    {
        // Never flash the private funding evidence back into the operator's session.
        $proof = $request->input('funding_reference');
        $request->request->remove('funding_reference');
        $request->query->remove('funding_reference');
        if ($request->isJson()) {
            $request->json()->remove('funding_reference');
        }
        $data = $request->validate([
            'kind' => 'required|in:editorial,sponsored,perk',
            'market_id' => 'required|integer|min:1',
            'title' => 'required|string|max:120', 'description' => 'required|string|max:500',
            'starts_at' => 'required|date_format:Y-m-d\TH:i', 'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
            'reviewed' => 'accepted',
            'sponsor' => 'exclude_if:kind,editorial|required|string|max:100',
            'placement_cents' => 'exclude_unless:kind,sponsored|required|integer|between:1,10000000',
            'request_id' => 'exclude_unless:kind,sponsored|nullable|integer|min:1',
            'cost_cents' => 'exclude_unless:kind,perk|required|integer|min:1|max:100000000',
            'funded_cents' => 'exclude_unless:kind,perk|required|integer|gte:cost_cents|max:100000000',
            'threshold' => 'exclude_unless:kind,perk|required|integer|min:1|max:10000',
        ]);
        $proof = is_string($proof) ? Str::squish($proof) : '';
        if ($data['kind'] === 'perk' && ($proof === '' || mb_strlen($proof) > 240)) {
            throw ValidationException::withMessages(['funding_reference' => 'Enter a verified funding reference up to 240 characters.']);
        }
        $start = Carbon::createFromFormat('Y-m-d\TH:i', $data['starts_at'], MarketMondays::ZONE)->utc();
        $end = Carbon::createFromFormat('Y-m-d\TH:i', $data['ends_at'], MarketMondays::ZONE)->utc();
        $actor = $request->user()->id;
        try {
            DB::transaction(function () use ($data, $proof, $actor, $start, $end, $mondays) {
                $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->lockForUpdate()->find($data['market_id']);
                if (! $market || ! $mondays->state($market) || $market->ends_at->isPast()) {
                    throw ValidationException::withMessages(['market_id' => 'Choose a published, upcoming market in Georgia or the Carolinas.']);
                }
                if ($end <= now() || $end <= $start || $end > $market->ends_at) {
                    throw ValidationException::withMessages(['ends_at' => 'End the placement after now and no later than the end of the event.']);
                }
                $quote = empty($data['request_id']) ? null : Audit::where('action', 'advertising.quoted')->where('subject_id', $data['request_id'])->first()?->details;
                if ($data['kind'] === 'sponsored' && (int) $data['placement_cents'] !== ($quote['price_cents'] ?? \App\Services\Marketplace\PilotPolicy::current()['monday_cents'])) {
                    throw ValidationException::withMessages(['placement_cents' => 'Use the quoted single-spot fee.']);
                }
                $reference = $data['kind'] === 'perk' ? 'perk:'.Str::lower($proof) : null;
                if (! empty($data['request_id'])) {
                    $ad = DB::table('marketplace_ad_requests')->where(['placement' => 'mondays', 'status' => 'reviewing'])
                        ->lockForUpdate()->find($data['request_id']);
                    $maker = $ad ? $market->makers()->where('marketplace_makers.status', 'approved')
                        ->wherePivot('status', 'approved')->find($ad->maker_id) : null;
                    if (! $maker || $ad->budget_cents < $data['placement_cents'] || $start->copy()->timezone(MarketMondays::ZONE)->toDateString() < $ad->desired_start) {
                        throw ValidationException::withMessages(['request_id' => 'Check the review status, maker attendance, start date and approved budget.']);
                    }
                    $data['sponsor'] = $maker->name;
                    $reference = 'ad:'.$ad->id;
                }
                $campaign = LocalCampaign::create([
                    'kind' => $data['kind'], 'market_id' => $market->id, 'actor_id' => $actor,
                    'title' => $data['title'], 'description' => $data['description'], 'sponsor' => $data['sponsor'] ?? null,
                    'placement_cents' => $data['placement_cents'] ?? 0, 'threshold' => $data['threshold'] ?? 1,
                    'cost_cents' => $data['cost_cents'] ?? 0, 'funded_cents' => $data['funded_cents'] ?? 0,
                    'funding_reference' => $data['kind'] === 'perk' ? $proof : null,
                    'reference_hash' => $reference ? hash_hmac('sha256', $reference, config('app.key')) : null,
                    'starts_at' => $start, 'ends_at' => $end,
                ]);
                Audit::create(['actor_user_id' => $actor, 'action' => 'local_campaign.created', 'subject_id' => $campaign->id,
                    'details' => ['market_id' => $market->id, 'kind' => $campaign->kind, 'request_id' => $data['request_id'] ?? null]]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['kind' => 'That funding reference or reviewed inquiry has already been used.']);
        }

        return redirect()->route('marketplace.operator.campaigns')->with('status', 'Placement saved. No payment was collected.');
    }

    public function state(Request $request, int $campaign)
    {
        $state = $request->validate(['state' => 'required|in:pause,resume'])['state'];
        DB::transaction(function () use ($request, $campaign, $state) {
            $item = LocalCampaign::lockForUpdate()->findOrFail($campaign);
            if (($item->paused_at === null) === ($state === 'resume')) {
                return;
            }
            $item->update(['paused_at' => $state === 'pause' ? now() : null]);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'local_campaign.'.$state,
                'subject_id' => $item->id, 'details' => ['market_id' => $item->market_id]]);
        });

        return back()->with('status', 'Placement updated.');
    }
}
