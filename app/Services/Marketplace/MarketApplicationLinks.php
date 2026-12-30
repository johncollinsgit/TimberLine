<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MarketApplicationLinks
{
    public function __construct(private MarketApplications $applications, private ReviewedVendorGuides $guides) {}

    /** Only expose the public application options for dates on this guide. */
    public function forDates(Collection $dates): Collection
    {
        $upcoming = $dates->filter(fn (Market $date) => $date->exists && $date->status === 'published'
            && ! $date->superseded_by_market_id && $date->starts_at?->isFuture());
        if ($upcoming->isEmpty()) {
            return collect();
        }

        $calls = $this->applications->availableCalls($upcoming->pluck('id'));

        return $upcoming->toBase()->map(function (Market $date) use ($calls) {
            $call = $calls->get($date->id);
            $external = $call?->mode === 'external' ? self::externalUrl($call) : null;
            $state = match ($call?->mode) {
                'hosted' => $call->accepting($date) ? 'open' : 'closed',
                'invite' => 'invite',
                'external' => $external ? 'external' : null,
                default => null,
            };

            return $state ? compact('date', 'call', 'external', 'state') : null;
        })->filter()->values();
    }

    public static function externalUrl(MarketCall $call): ?string
    {
        $url = $call->details['url'] ?? null;

        return is_string($url) ? ShopImportWebsite::url($url, true) : null;
    }

    /** Use the application form's owner boundary. Never pick a shop from the public URL. */
    public function eventActions(Market $market, ?Identity $member): Collection
    {
        if (! $market->exists || $market->status !== 'published' || $market->superseded_by_market_id
            || $market->hasCancellationNotice || ! $market->starts_at?->isFuture()) {
            return collect();
        }
        $option = $this->forDates(collect([$market]))->first();
        $shops = $member ? Maker::whereIn('status', ['pending', 'approved'])
            ->whereIn('id', $member->memberships()->where('role', 'owner')->where('active', true)->select('maker_id'))
            ->orderBy('name')->get(['id', 'name', 'status']) : collect();
        if ($shops->isEmpty()) {
            return collect([$this->publicAction($market, $option) ?? $this->guides->listing($this->guides->action($market), false)])->filter();
        }

        $ids = $shops->pluck('id');
        $applications = MakerApplication::where('market_id', $market->id)->whereIn('maker_id', $ids)->pluck('status', 'maker_id');
        $roster = DB::table('marketplace_market_makers')->where('market_id', $market->id)->whereIn('maker_id', $ids)
            ->whereIn('status', ['applied', 'approved', 'invited'])->pluck('status', 'maker_id');
        $vendors = VendorAccount::where('market_id', $market->id)->whereIn('maker_id', $ids)
            ->whereIn('status', VendorAccount::ACTIVE)->pluck('status', 'maker_id');

        $actions = $shops->toBase()->map(function (Maker $shop) use ($market, $option, $applications, $roster, $vendors) {
            $status = $applications->get($shop->id);
            $vendor = $vendors->get($shop->id);
            $place = $roster->get($shop->id);
            $dashboard = route('marketplace.public.maker.dashboard', ['id' => $shop->id, 'tab' => 'markets']).'#market-'.$market->id;
            if ($vendor || $place) {
                $label = match (true) {
                    $vendor === 'invited' => 'Review booth offer',
                    $vendor === 'confirmed' => 'View booth details',
                    $place === 'invited' => 'Review invitation',
                    $place === 'approved' => 'Manage attendance',
                    default => 'View participation',
                };

                return ['title' => $shop->name, 'label' => $label, 'url' => $dashboard];
            }
            if ($status && ! ($status === 'withdrawn' && ($option['state'] ?? null) === 'open')) {
                $label = match (true) {
                    $status === 'revision' && $option => 'Update application',
                    $status === 'draft' && ($option['state'] ?? null) === 'open' => 'Continue draft',
                    $status === 'offered' => 'Review offer',
                    default => 'View application',
                };

                return ['title' => $shop->name, 'note' => MakerApplication::STATES[$status], 'label' => $label,
                    'url' => route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop->id])];
            }

            return $this->publicAction($market, $option, $shop);
        })->filter();

        // A third-party form is shared by all shops. Preserve existing participation and application actions.
        if ($actions->isNotEmpty() || ! ($reviewed = $this->guides->action($market))) {
            return $actions;
        }

        $plus = (bool) app(MakerPlusAccess::class)->activeIds($ids->all());
        if (! $plus && $shops->contains('status', 'pending') && CommunityPublishing::verified(request(), $member)) {
            $plus = app(MakerPlusBilling::class)->paid()->whereIn('maker_id', $shops->where('status', 'pending')->pluck('id'))->exists();
        }

        return collect([$this->guides->listing($reviewed, $plus)]);
    }

    private function publicAction(Market $market, ?array $option, ?Maker $shop = null): ?array
    {
        if (! $option) {
            return null;
        }
        $call = $option['call'];
        $title = $shop?->name ?? 'Sell at this market';
        if ($option['state'] === 'open') {
            return ['title' => $title, 'fee' => $call->details['fee'] ?? null, 'deadline' => $call->closes_at,
                'label' => $shop?->status === 'pending' ? 'Start a draft' : 'Apply as a maker',
                'url' => route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop?->id])];
        }
        if ($option['external']) {
            return ['title' => $title, 'external' => true, 'url' => $option['external'],
                'label' => 'Apply on '.parse_url($option['external'], PHP_URL_HOST)];
        }

        return ['title' => $title, 'note' => $option['state'] === 'closed' ? 'Applications closed' : 'By invitation only'];
    }
}
