<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\BoothInvoices;
use App\Services\Marketplace\MarketFollows;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\TravelersRest;
use App\Services\Marketplace\VendorDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class TravelersRestController extends Controller
{
    public function __construct(private TravelersRest $tr, private MarketplaceAccess $access) {}

    public function index(Request $request, MarketFollows $follows)
    {
        $planner = $this->access->identity($request);
        $venue = TravelersRest::VENUE;
        $following = $planner && $follows->following($planner, $venue);
        $dates = $this->tr->dates()->with('source')->where('ends_at', '>', now())->orderBy('starts_at')->get();
        $attending = $planner ? DB::table('marketplace_market_rsvps')->where('identity_id', $planner->id)
            ->whereIn('market_id', $dates->modelKeys())->pluck('market_id')->all() : [];
        $makers = $this->tr->roster();

        return response()->view('marketplace.tr.directory', compact('makers', 'venue', 'planner', 'following', 'dates', 'attending'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function claim(Request $request, int $maker)
    {
        $business = $this->tr->available($maker);
        $member = $this->access->identity($request);
        if ($request->isMethod('post')) {
            abort_unless($member, 403);
            $data = $request->validate(['evidence' => 'required|string|min:15|max:1500', 'website' => ['nullable', 'url:https', 'max:500', 'not_regex:/@/']]);
            $this->tr->request($maker, $member, $data);

            return redirect()->route('marketplace.public.tr')->with('status', 'Your claim is awaiting admin review.');
        }

        return view('marketplace.tr.claim', compact('business', 'member'));
    }

    public function review(Request $request)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        if ($request->isMethod('post')) {
            $data = $request->validate(['decision' => 'required|in:approved,declined', 'claim' => 'required|integer', 'verified' => 'required_if:decision,approved|in:1']);
            $this->tr->decide($data['claim'], $request->user(), $data['decision']);

            return back()->with('status', 'Claim reviewed.');
        }
        $claims = Operation::where(['kind' => TravelersRest::CLAIM, 'status' => 'requested'])->orderBy('id')->paginate(25);
        $names = Maker::whereKey($claims->pluck('subject_id')->all())->pluck('name', 'id');

        return response()->view('marketplace.tr.review', ['claims' => $claims, 'names' => $names, 'count' => $this->tr->entries()->count()])->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $request)
    {
        $operator = $request->user();
        abort_unless($this->access->canConfirmOrganizer($operator), 403);
        $request->validate(['confirmed' => 'accepted']);
        $file = resource_path('data/marketplace/modern-forestry-2026.json');
        DB::transaction(function () use ($file, $operator) {
            $this->tr->seed($operator);
            $code = Artisan::call('marketplace:import-market-events', ['--file' => $file, '--operator' => $operator->id, '--apply' => true]);
            if ($code !== 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['import' => 'Import rolled back. '.\Illuminate\Support\Str::limit(trim(collect(explode("\n", trim(Artisan::output())))->last()), 250)]);
            }
        }, 3);

        return back()->with('status', 'Directory and market dates imported. Existing memberships and bookings retained.');
    }

    public function desk(Request $request, VendorDesk $desk, BoothInvoices $invoices)
    {
        $member = $this->access->identity($request);
        $dates = $this->tr->dates()->where('ends_at', '>=', now())->orderBy('starts_at')->get();
        $owned = $member ? $this->tr->dates()->whereHas('organizers', fn ($q) => $q->where('identity_id', $member->id)->where('status', 'approved'))->orderByDesc('starts_at')->get() : collect();
        $market = $request->has('date') ? ($owned->firstWhere('id', $request->integer('date')) ?? abort(403)) : ($owned->reverse()->first(fn ($date) => $date->ends_at->isFuture()) ?? $owned->first());
        $vendors = $market ? VendorAccount::where('market_id', $market->id)->orderBy('name')->get() : collect();
        $settings = $market ? $desk->settings($market->id) : [];
        $canInvoice = $market && $invoices->enabled() && $invoices->binding($market->id);

        return view('marketplace.tr.desk', compact('market', 'member', 'dates', 'owned', 'vendors', 'settings', 'canInvoice'));
    }

    public function media(Request $request)
    {
        $data = $request->validate(['market' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:100']);
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')->with('source')->orderByDesc('starts_at')->get();
        $selected = empty($data['market']) ? null : ($markets->firstWhere('id', (int) $data['market']) ?? abort(404));
        $ids = $selected ? [$selected->id] : $markets->filter(fn ($m) => $m->source?->venue_slug === TravelersRest::VENUE)->modelKeys();
        $videos = MakerVideo::published()->with('maker')->whereIn('studio_options->market_id', $ids)
            ->where(fn ($q) => $q->whereNull('studio_options->visibility')->orWhere('studio_options->visibility', 'public'))
            ->when($data['q'] ?? null, function ($query, $term) {
                $s = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('title', 'like', $s)->orWhere('description', 'like', $s)->orWhereHas('maker', fn ($m) => $m->where('name', 'like', $s)));
            })->latest('publish_at')->paginate(12)->withQueryString();
        $member = $this->access->identity($request);
        $studios = $member ? Maker::where('status', 'approved')->whereHas('memberships', fn ($q) => $q->where('identity_id', $member->id)->where('role', 'owner')->where('active', true))->get() : collect();

        return view('marketplace.tr.media', compact('markets', 'selected', 'videos', 'studios'));
    }
}
