<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Services\Marketplace\MakerPlusFilms;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAdvertising;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdvertisingController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access, MakerPlusFilms $library)
    {
        $identity = $access->identity($request);
        $memberships = $identity?->memberships()->where('active', true)->where('role', 'owner')
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))->with('maker')->get() ?? collect();
        $maker = $memberships->firstWhere('maker_id', $request->integer('maker'))?->maker;
        if (! $request->has('maker') && $memberships->count() === 1) {
            $maker = $memberships->first()->maker;
        }

        $campaigns = $maker ? DB::table('marketplace_ad_requests')->where('maker_id', $maker->id)->latest('id')->paginate(10)->withQueryString() : null;

        $rates = PilotPolicy::current();

        return response()->view('marketplace.advertising', [
            'memberships' => $memberships, 'maker' => $maker, 'prices' => MarketplaceAdvertising::prices($rates), 'rateVersion' => $rates['version'],
            'hasFilms' => $memberships->isNotEmpty() && $library->catalog(),
            'campaigns' => $campaigns, ...$this->pilotReports($campaigns?->pluck('id') ?? []),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function requestPlacement(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);
        $data = $request->validate([
            'placement' => ['required', Rule::in(array_keys(MarketplaceAdvertising::PLACEMENTS))],
            'title' => 'required|string|max:120', 'brief' => 'required|string|max:2000',
            'budget' => 'required_unless:use_listed_price,1|nullable|numeric|decimal:0,2|min:0|max:100000',
            'use_listed_price' => 'sometimes|in:1', 'version' => 'required_if:use_listed_price,1|nullable|integer',
            'desired_start' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);
        $rates = PilotPolicy::current();
        abort_if(isset($data['version']) && (int) $data['version'] !== $rates['version'], 409, 'Prices changed. Review the new offer.');
        $price = MarketplaceAdvertising::prices($rates)[$data['placement']];
        // A one-placement inquiry can use the displayed quote. Never infer a higher spend.
        $budget = isset($data['budget']) ? (int) round($data['budget'] * 100) : $price;
        if ($budget < $price || ($data['placement'] === 'mondays' && $budget !== $price)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['budget' => 'A single '.MarketplaceAdvertising::PLACEMENTS[$data['placement']].' placement costs $'.number_format($price / 100, 2).'.']);
        }
        DB::transaction(function () use ($id, $data, $budget, $price, $rates, $request, $access) {
            $ad = DB::table('marketplace_ad_requests')->insertGetId([
                'maker_id' => $id, 'title' => $data['title'], 'placement' => $data['placement'], 'brief' => $data['brief'],
                'budget_cents' => $budget, 'desired_start' => $data['desired_start'],
                'status' => 'requested', 'created_at' => now(), 'updated_at' => now(),
            ]);

            Audit::create(['identity_id' => $access->identity($request)?->id, 'action' => 'advertising.quoted', 'subject_id' => $ad, 'details' => ['placement' => $data['placement'], 'version' => $rates['version'], 'price_cents' => $price, 'max_cents' => $budget]]);
        });

        return redirect()->route('marketplace.public.advertising', ['maker' => $id])->with('status', 'Your advertising inquiry is with the market team.');
    }

    public function inbox()
    {
        $requests = DB::table('marketplace_ad_requests as ads')->join('marketplace_makers as makers', 'makers.id', '=', 'ads.maker_id')
            ->select('ads.*', 'makers.name as maker_name')->orderByDesc('ads.updated_at')->orderByDesc('ads.id')->paginate(20);

        $listings = \App\Models\Marketplace\Listing::publiclyVisible()->whereIn('maker_id', $requests->pluck('maker_id'))->orderBy('title')->get(['id', 'maker_id', 'title'])->groupBy('maker_id');

        $rates = PilotPolicy::current();

        return response()->view('marketplace.advertising-inbox', [...compact('requests', 'listings'),
            'prices' => MarketplaceAdvertising::prices($rates), 'rateVersion' => $rates['version'],
            ...$this->pilotReports($requests->pluck('id'))])->header('Cache-Control', 'private, no-store');
    }

    public function rehearse(Request $request)
    {
        $data = $request->validate([
            'placement' => ['required', Rule::in(array_keys(MarketplaceAdvertising::PLACEMENTS))],
            'promised' => 'required|integer|min:1|max:1000000000', 'delivered' => 'required|integer|min:0|max:1000000000',
            'elapsed' => 'required|integer|min:1|max:366|lte:duration', 'duration' => 'required|integer|min:1|max:366',
            'version' => 'required|integer',
        ]);
        $policy = PilotPolicy::current();
        abort_unless((int) $data['version'] === $policy['version'], 409, 'Refresh to review the current rates.');

        return redirect()->route('marketplace.operator.advertising')
            ->with('ad_preview', MarketplaceAdvertising::rehearse($data, $policy));
    }

    private function pilotReports($ids): array
    {
        return ['balances' => MarketplaceAdvertising::balances($ids), 'pilots' => \App\Models\Marketplace\LocalAd::with('listing', 'maker')->whereIn('request_id', $ids)->get()->keyBy('request_id'),
            'delivery' => DB::table('marketplace_local_ad_days')->whereIn('request_id', $ids)->select('request_id')
                ->selectRaw('SUM(views) AS views, SUM(clicks) AS clicks')->groupBy('request_id')->get()->keyBy('request_id')];
    }

    public function review(Request $request, int $campaign)
    {
        $data = $request->validate([
            'status' => 'required|in:reviewing,declined,closed', 'response' => 'required|string|max:1500',
        ]);
        DB::transaction(function () use ($request, $campaign, $data): void {
            $record = DB::table('marketplace_ad_requests')->where('id', $campaign)->lockForUpdate()->first();
            abort_unless($record, 404);
            DB::table('marketplace_ad_requests')->where('id', $campaign)->update($data + ['reviewer_id' => $request->user()->id, 'updated_at' => now()]);
            if ($data['status'] !== 'reviewing') {
                \App\Models\Marketplace\LocalAd::whereKey($campaign)->whereIn('status', ['proposed', 'approved'])->update(['status' => 'withdrawn']);
            }
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'advertising.reviewed', 'subject_id' => $campaign, 'details' => ['before' => $record->status, 'after' => $data['status']]]);
        });

        return back()->with('status', 'Response saved to the maker’s advertising page.');
    }

    public function report(Request $request, int $campaign)
    {
        $data = $request->validate([
            'report_date' => 'required|date_format:Y-m-d|before_or_equal:today', 'evidence' => 'required|string|max:240',
            'impressions' => 'nullable|integer|min:0|max:1000000000', 'clicks' => 'nullable|integer|min:0|max:1000000000',
            'spend_cents' => 'nullable|integer|min:0|max:10000000', 'attributed_sales_cents' => 'nullable|integer|min:0|max:1000000000',
        ]);
        abort_unless(collect($data)->except(['evidence', 'report_date'])->contains(fn ($value) => $value !== null), 422);
        DB::transaction(function () use ($request, $campaign, $data): void {
            $record = DB::table('marketplace_ad_requests')->where('id', $campaign)->lockForUpdate()->first();
            abort_unless($record && in_array($record->status, ['reviewing', 'closed'], true), 409);
            abort_if($data['report_date'] < $record->desired_start, 422, 'Report dates must be on or after the requested start.');
            $key = ['request_id' => $campaign, 'report_date' => $data['report_date']];
            $prior = DB::table('marketplace_ad_reports')->where($key)->first();
            $values = MarketplaceAdvertising::dailyValues($record, $data, $prior);
            DB::table('marketplace_ad_reports')->upsert([array_merge($key, $values, ['evidence' => $data['evidence'],
                'reviewer_id' => $request->user()->id, 'updated_at' => now(), 'created_at' => $prior?->created_at ?? now()])],
                ['request_id', 'report_date'], [...array_keys($values), 'evidence', 'reviewer_id', 'updated_at']);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'advertising.reported', 'subject_id' => $campaign,
                'details' => ['day' => $data['report_date'], 'previous' => $prior, 'reported' => $values, 'evidence' => $data['evidence']]]);
        });

        return back()->with('status', 'Verified daily results saved.');
    }
}
