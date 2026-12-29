<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LocalAd;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Setting;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAdvertising;
use App\Services\Marketplace\MarketplaceLocalAds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LocalAdController extends Controller
{
    public function propose(Request $request, int $campaign, MarketplaceLocalAds $ads)
    {
        $data = $request->validate(['listing_id' => 'required|integer', 'headline' => 'required|string|max:100', 'copy' => 'required|string|max:260',
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on']);
        abort_if($data['starts_on'] < $ads->day(), 422, 'Choose a current or future start date.');
        DB::transaction(function () use ($request, $campaign, $data): void {
            $record = DB::table('marketplace_ad_requests')->where('id', $campaign)->lockForUpdate()->first();
            abort_unless($record && isset(MarketplaceAdvertising::LOCAL_DESTINATIONS[$record->placement]) && $record->status === 'reviewing', 409, 'Review a Home, Shop or Maker Feed inquiry first.');
            abort_if(DB::table('marketplace_ad_reports')->where('request_id', $campaign)->where('spend_cents', '>', 0)->exists(),
                409, 'A paid campaign cannot become a no-charge placement. Start a separate inquiry.');
            $listing = Listing::publiclyVisible()->where('maker_id', $record->maker_id)->findOrFail($data['listing_id']);
            $ad = LocalAd::updateOrCreate(['request_id' => $campaign], [...$data, 'maker_id' => $record->maker_id, 'revision' => (string) Str::uuid(),
                'status' => 'proposed', 'photo_url' => $listing->images[0] ?? null, 'approved_by' => null, 'approved_at' => null, 'reviewer_id' => $request->user()->id]);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'local_ad.proposed', 'subject_id' => $campaign, 'details' => ['revision' => $ad->revision, 'listing' => $listing->id, 'maker' => $ad->maker_id, 'placement' => $record->placement,
                'headline' => $ad->headline, 'copy' => $ad->copy, 'photo' => $ad->photo_url, 'starts' => $ad->starts_on, 'ends' => $ad->ends_on, 'maximum_charge_cents' => 0]]);
        }, 3);

        return back()->with('status', 'Local Ad proposal sent to the maker for approval.');
    }

    public function decide(Request $request, int $id, int $campaign, MarketplaceAccess $access, MarketplaceLocalAds $ads)
    {
        $maker = $access->maker($request, $id);
        $viewer = $access->identity($request);
        abort_unless($maker->status === 'approved' && $viewer && Membership::where('maker_id', $id)->where('identity_id', $viewer->id)->where('role', 'owner')->where('active', true)->exists(), 403);
        $data = $request->validate(['revision' => 'required|uuid', 'decision' => 'required|in:approve,withdraw', 'consent' => 'accepted_if:decision,approve']);
        DB::transaction(function () use ($maker, $viewer, $campaign, $data, $ads, $access): void {
            $access->settings();
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $record = DB::table('marketplace_ad_requests')->where('maker_id', $maker->id)->where('id', $campaign)->lockForUpdate()->first();
            $ad = LocalAd::where('maker_id', $maker->id)->lockForUpdate()->findOrFail($campaign);
            abort_unless($record && hash_equals($ad->revision, $data['revision']), 409, 'Review the current version.');
            if ($data['decision'] === 'approve') {
                abort_unless(isset(MarketplaceAdvertising::LOCAL_DESTINATIONS[$record->placement]) && $record->status === 'reviewing' && $ad->status === 'proposed' && $ad->ends_on >= $ads->day(), 409);
                $listing = Listing::publiclyVisible()->where('maker_id', $maker->id)->findOrFail($ad->listing_id);
                abort_if($ad->photo_url && ! in_array($ad->photo_url, $listing->images ?? [], true), 409, 'The product image changed. Ask for an updated proposal.');
                $overlap = LocalAd::where('status', 'approved')->where('request_id', '!=', $ad->request_id)->where('starts_on', '<=', $ad->ends_on)->where('ends_on', '>=', $ad->starts_on)
                    ->whereIn('request_id', DB::table('marketplace_ad_requests')->select('id')->where('status', 'reviewing')->where('placement', $record->placement))->exists();
                abort_if($overlap, 409, 'Another Local Ad holds that placement for those dates. Ask the marketplace team to adjust the dates.');
                $ad->update(['status' => 'approved', 'approved_by' => $viewer->id, 'approved_at' => now()]);
            } else {
                $ad->update(['status' => 'withdrawn']);
            }
            Audit::create(['identity_id' => $viewer->id, 'action' => 'local_ad.'.$ad->status, 'subject_id' => $campaign, 'details' => ['revision' => $ad->revision, 'placement' => $record->placement]]);
        }, 3);

        return back()->with('status', $data['decision'] === 'approve' ? 'Your Local Ad is approved for the proposed dates.' : 'Your Local Ad has been withdrawn.');
    }

    public function visit(Request $request, int $campaign, MarketplaceLocalAds $ads)
    {
        $data = $request->validate(['listing_id' => 'required|integer', 'issued' => 'required|integer', 'token' => 'required|string|size:64']);
        $ad = LocalAd::findOrFail($campaign);
        $listing = Listing::publiclyVisible()->where('maker_id', $ad->maker_id)->findOrFail($data['listing_id']);
        if ($ad->listing_id === $listing->id) {
            $ads->measure($request, $campaign, 'click', (int) $data['issued'], $data['token']);
        }

        return redirect()->route('marketplace.public.product', $listing->slug);
    }

    public function measure(Request $request, int $campaign, MarketplaceLocalAds $ads)
    {
        $data = $request->validate(['kind' => 'required|in:view', 'issued' => 'required|integer', 'token' => 'required|string|size:64']);
        $ads->measure($request, $campaign, $data['kind'], (int) $data['issued'], $data['token']);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
