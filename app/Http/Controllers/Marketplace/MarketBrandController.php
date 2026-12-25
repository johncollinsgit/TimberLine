<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketBranding;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketPages;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketBrandController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketBranding $branding, private MarketPages $pages) {}

    public function organizer(Request $request, int $marketId, MarketApplications $applications)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($request, $identity, $applications, $marketId) {
                $market = $applications->managed($marketId, $identity, true);
                $this->branding->save('market:'.$market->id, $market->id, $request->all(), $identity->id);
            }, 3);

            return $this->saved($request);
        }

        return $this->dateEditor($applications->managed($marketId, $identity), false);
    }

    public function operator(Request $request, int $marketId)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($request, $marketId) {
                $market = Market::whereNull('superseded_by_market_id')->whereIn('status', ['published', 'draft'])
                    ->lockForUpdate()->findOrFail($marketId);
                $this->branding->save('market:'.$market->id, $market->id, $request->all(), null, $request->user()->id);
            }, 3);

            return $this->saved($request);
        }

        return $this->dateEditor(Market::whereNull('superseded_by_market_id')->findOrFail($marketId), true);
    }

    public function travelersRest(Request $request, \App\Services\Marketplace\TravelersRestManagers $managers)
    {
        $member = $this->access->identity($request);
        abort_unless($managers->allowed($member), 403);
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($request, $member, $managers) {
                abort_unless($managers->allowed($member, true), 403);
                $this->branding->save('venue:'.TravelersRest::VENUE, 0, $request->all(), $member->id);
            }, 3);

            return $this->saved($request);
        }

        return $this->venueEditor(TravelersRest::VENUE, route('marketplace.public.tr.admin'), false);
    }

    public function venue(Request $request, string $venue)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        abort_unless(isset(config('marketplace_venues')[$venue]), 404);
        if ($request->isMethod('post')) {
            $this->branding->save('venue:'.$venue, 0, $request->all(), null, $request->user()->id);

            return $this->saved($request);
        }

        return $this->venueEditor($venue, route('marketplace.operator.index', ['tab' => 'markets']).'#market-dates', true);
    }

    private function venueEditor(string $venue, string $back, bool $operator)
    {
        $profile = config('marketplace_venues')[$venue];
        $noticeDates = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereHas('source', fn ($q) => $q->where('venue_slug', $venue))->where('ends_at', '>', now())->orderBy('starts_at')->orderBy('id')->get(['id', 'name', 'starts_at', 'ends_at', 'timezone', 'address', 'cover_photo', 'image_url', 'slug', 'status']);
        $upcoming = $noticeDates->take(3);
        $market = $upcoming->first();
        $tr = $venue === TravelersRest::VENUE;

        return $this->editor([
            'noticeKey' => 'venue:'.$venue, 'noticeDates' => $noticeDates,
            'brand' => $this->pages->venueBrand($venue), 'name' => $profile['name'], 'place' => $profile['place'],
            'cover' => $tr ? ['src' => '/images/marketplace/tr/pavilion.webp'] : $this->pages->cover($market, $profile['address']),
            'back' => $back, 'operator' => $operator, 'address' => $profile['address'],
            'upcoming' => $upcoming, 'customDates' => $this->branding->customDates($upcoming->modelKeys()),
            'location' => $profile['official_url'] ?? null,
            'public' => $tr ? route('marketplace.public.tr') : route('marketplace.public.markets.venue', $venue),
            'scope' => 'Default design for this market and its dates.', 'market' => $market, 'isVenue' => true,
        ]);
    }

    private function dateEditor(Market $market, bool $operator)
    {
        abort_unless(in_array($market->status, ['published', 'draft'], true) && ($operator || $market->ends_at->isFuture()), 409);

        return $this->editor([
            'noticeKey' => 'market:'.$market->id, 'noticeDates' => collect(),
            'brand' => $this->pages->dateBrand($market), 'name' => $market->name, 'place' => $market->address,
            'cover' => $this->pages->cover($market, $market->address),
            'back' => $operator ? route('marketplace.operator.index', ['tab' => 'markets']).'#market-dates' : route('marketplace.public.organizer.dashboard', ['date' => $market->id]),
            'public' => $market->status === 'published' ? route('marketplace.public.markets.show', $market->slug) : null,
            'address' => $market->address, 'operator' => $operator,
            'location' => $market->source?->external() ? $market->source->source_url : null,
            'upcoming' => collect([$market]), 'customDates' => [],
            'scope' => 'This date only · '.$market->dateLabel(), 'market' => $market, 'isVenue' => false,
        ]);
    }

    private function saved(Request $request)
    {
        return redirect()->to($request->url())->with('design_status', $request->boolean('reset') ? 'Default design restored.' : 'Market design saved.');
    }

    private function editor(array $data)
    {
        $notices = app(MarketNotices::class);
        $notice = $notices->editable($data['noticeKey']);
        if ($data['isVenue'] && ! empty($notice['target']) && ! $data['noticeDates']->contains('id', $notice['target'])) {
            $notice = null;
        }
        $data['notice'] = $notice;
        $data['canCancelNotice'] = $data['operator'] || (! $data['isVenue'] &&
            ($identity = $this->access->identity(request())) && app(\App\Services\Marketplace\MarketSeries::class)->canCancel($identity, $data['market']));
        $data['noticeZone'] = $notices->zone($data['isVenue'] ? null : $data['market']);

        return response()->view('marketplace.market-design', $data)->header('Cache-Control', 'private, no-store');
    }
}
