<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\VendorAccount;

final class MakerEventFinder
{
    public function __construct(
        private MarketCovers $covers,
        private MarketNotices $notices,
        private MarketApplications $applications,
        private CommunityPhotography $photos,
        private MakerPlanStamps $stamps,
        private MarketplaceAccess $access,
        private ReviewedVendorGuides $guides,
    ) {}

    public function upcoming(Maker $maker, ?int $marketId = null): array
    {
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->when($marketId !== null, fn ($query) => $query->whereKey($marketId))
            ->withExists(['organizers as has_organizer' => fn ($query) => $query->where('status', 'approved')])
            ->with(['pickupLocation', 'makers' => fn ($query) => $query->where('marketplace_makers.id', $maker->id)])
            ->orderBy('starts_at')->orderBy('id')->get();
        $this->covers->attach($markets);
        $this->notices->attach($markets);
        $ids = $markets->pluck('id');
        $calls = $this->applications->availableCalls($ids);
        $vendors = VendorAccount::where('maker_id', $maker->id)->whereIn('market_id', $ids)
            ->whereIn('status', ['invited', 'confirmed'])->get()->keyBy('market_id');
        $applications = MakerApplication::where('maker_id', $maker->id)->whereIn('market_id', $ids)->pluck('status', 'market_id');

        $saved = request()->hasSession() && $this->access->canPlanMarketDates(request(), $maker)
            ? ($maker->private_details['market_plan']['dates'] ?? []) : [];

        $events = $markets->map(function (Market $market) use ($calls, $applications, $vendors, $saved) {
            $participation = $market->makers->first()?->pivot;
            $vendor = $vendors->get($market->id);
            $application = $applications->get($market->id);
            $call = $calls->get($market->id);
            $mine = $vendor || $application || in_array($participation?->status, ['invited', 'applied', 'approved'], true);
            // A private plan never substitutes for an application or a confirmed spot.
            $stamp = $saved[$market->id] ?? null;
            $planned = is_string($stamp) && $market->starts_at->isFuture() && $market->ends_at->gt($market->starts_at)
                && hash_equals($this->stamps->date($market), $stamp);
            $cancelled = $market->hasCancellationNotice;
            $guide = ! $mine && ! $call ? $this->guides->action($market) : null;
            $cover = $this->picture($market);
            // Never collapse an offer, application, notice or pickup instruction behind another date.
            $series = ! $participation && ! $mine && ! $planned && ! $call && ! $cancelled && ! $market->pickup_location_id
                ? hash('sha256', json_encode([$market->name, $market->address, $market->timezone, $cover['src'],
                    parse_url($market->source?->source_url ?? '', PHP_URL_HOST), $guide], JSON_THROW_ON_ERROR))
                : null;

            return compact('market', 'participation', 'vendor', 'application', 'call', 'mine', 'planned', 'cancelled', 'cover', 'series', 'guide');
        });

        return ['events' => $events, 'credits' => $events->filter(fn ($event) => filled($event['cover']['credit'] ?? null))
            ->unique(fn ($event) => $event['market']->name.'|'.$event['cover']['src'])];
    }

    public function forDashboard(Maker $maker): array
    {
        $listing = $this->upcoming($maker);
        $owner = $this->access->canPlanMarketDates(request(), $maker)
            && in_array($maker->status, MakerPlusAccess::workspaceStatuses(request(), $this->access->identity(request())), true);
        $plus = $owner && app(MakerPlusAccess::class)->planningActive($maker);
        $listing['events'] = $listing['events']->map(function ($row) use ($plus) {
            $row['guide'] = $this->guides->listing($row['guide'], $plus);

            return $row;
        });

        $notes = app(MakerMarketNotes::class);
        $member = $owner ? $this->access->identity(request()) : null;

        return $listing + [
            'plusOwner' => $owner, 'plusActive' => $plus,
            'noteDates' => $member ? $notes->links($member, $listing['events']->pluck('market'), $plus) : [],
            'canContribute' => $maker->status === 'approved' && $member && $notes->past($maker, $member)->exists(),
        ];
    }

    public function picture(Market $market): array
    {
        $cover = $this->covers->display($market, 'card');
        if ($cover['scope'] !== 'artwork') {
            return $cover;
        }

        // Category photos illustrate the craft. They never stand in for a photo of the venue.
        $subject = match (true) {
            (bool) preg_match('/\b(art|arts|prints?|printmaking)\b/i', $market->name) => 'art-prints',
            (bool) preg_match('/\b(holiday|christmas|christkindlmarkt)\b/i', $market->name) => 'holiday',
            (bool) preg_match('/\b(garden|flowers?|spring|bloom)\b/i', $market->name) => 'flowers',
            (bool) preg_match('/\b(growers?|farmers?|farm|produce|harvest)\b/i', $market->name) => 'vegetables',
            (bool) preg_match('/\b(candles?|winter|night)\b/i', $market->name) => 'candles',
            (bool) preg_match('/\b(weaving|baskets?|makers?|crafts?|textiles?)\b/i', $market->name) => 'handwoven',
            (bool) preg_match('/\b(pottery|ceramics?)\b/i', $market->name) => 'ceramics',
            (bool) preg_match('/\b(market|fair|bazaar)\b/i', $market->name) => 'houses',
            default => null,
        };
        if (! $subject) {
            return $cover;
        }
        $photo = $this->photos->craft($subject);

        return ['src' => $photo['src'], 'alt' => $photo['alt'], 'scope' => 'craft', 'credit' => $photo['credit'], 'source' => $photo['url']];
    }
}
