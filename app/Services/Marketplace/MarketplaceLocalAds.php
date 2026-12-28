<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\LocalAd;
use App\Models\Marketplace\Membership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceLocalAds
{
    public function day(): string
    {
        return now(config('marketplace.timezone'))->toDateString();
    }

    private function active(?string $placement = null): Builder
    {
        return LocalAd::with('maker', 'listing')->where('status', 'approved')->where('starts_on', '<=', $this->day())->where('ends_on', '>=', $this->day())
            ->whereHas('listing', fn ($q) => $q->publiclyVisible()->whereColumn('marketplace_listings.maker_id', 'marketplace_local_ads.maker_id'))
            ->where(function (Builder $ads) {
                $ads->whereNotExists(fn ($paid) => $paid->selectRaw('1')->from('marketplace_operations')
                    ->where('kind', MonthlyAdPilot::DELIVERY)->whereColumn('subject_id', 'marketplace_local_ads.request_id'));
                if (MonthlyAdPilot::enabled()) {
                    $ads->orWhereHas('listing', fn ($q) => $q->inStock());
                }
            })
            ->whereIn('request_id', DB::table('marketplace_ad_requests')->select('id')->where('status', 'reviewing')
                ->whereColumn('marketplace_ad_requests.maker_id', 'marketplace_local_ads.maker_id')
                ->whereIn('placement', array_keys(MarketplaceAdvertising::LOCAL_DESTINATIONS))
                ->when($placement !== null, fn ($q) => $q->where('placement', $placement)))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('marketplace_memberships')->join('marketplace_identities', 'marketplace_identities.id', '=', 'marketplace_memberships.identity_id')
                ->whereColumn('marketplace_memberships.maker_id', 'marketplace_local_ads.maker_id')->whereColumn('marketplace_memberships.identity_id', 'marketplace_local_ads.approved_by')
                ->where('marketplace_memberships.role', 'owner')->where('marketplace_memberships.active', true)->where('marketplace_identities.active', true));
    }

    private function viewerKey(Request $request, LocalAd $ad): string
    {
        return hash_hmac('sha256', implode('|', ['local-ad', $this->day(), $ad->request_id, $request->session()->getId()]), config('app.key'));
    }

    private function token(Request $request, LocalAd $ad, int $issued): string
    {
        return hash_hmac('sha256', $this->viewerKey($request, $ad).'|'.$ad->revision.'|'.$issued, config('app.key'));
    }

    private function isEligibleViewer(Request $request, LocalAd $ad): bool
    {
        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match('/bot|crawler|spider|preview|headless|monitor|curl|wget|facebookexternalhit|scanner/i', $agent)
            || preg_match('/prefetch|preview/i', $request->header('Purpose', '').' '.$request->header('Sec-Purpose', ''))) {
            return false;
        }
        $identity = app(MarketplaceAccess::class)->identity($request);

        return ! app(MarketplaceAccess::class)->operator($request->user()) && ! ($identity && Membership::where('maker_id', $ad->maker_id)->where('identity_id', $identity->id)->where('active', true)->exists());
    }

    private function matchesCreative(LocalAd $ad): bool
    {
        return ! $ad->photo_url || in_array($ad->photo_url, $ad->listing->images ?? [], true);
    }

    public function placement(Request $request, string $placement = 'maker_feed'): ?array
    {
        $ad = $this->active($placement)->orderBy('request_id')->first();
        if (! $ad || ! $this->matchesCreative($ad) || ! $this->isEligibleViewer($request, $ad)) {
            return null;
        }
        $seen = DB::table('marketplace_local_ad_visits')->where(['request_id' => $ad->request_id, 'day' => $this->day(), 'viewer_key' => $this->viewerKey($request, $ad)])->exists();
        if ($seen) {
            return null;
        }
        $issued = now()->timestamp;

        return ['ad' => $ad, 'issued' => $issued, 'token' => $this->token($request, $ad, $issued)];
    }

    public function measure(Request $request, int $id, string $kind, int $issued, string $token): void
    {
        DB::transaction(function () use ($request, $id, $kind, $issued, $token): void {
            $ad = $this->active()->lockForUpdate()->find($id);
            $age = now()->timestamp - $issued;
            if (! $ad || ! $this->matchesCreative($ad) || ! $this->isEligibleViewer($request, $ad) || $age < 1 || $age > 1800 || ! hash_equals($this->token($request, $ad, $issued), $token)) {
                return;
            }
            $key = ['request_id' => $ad->request_id, 'day' => $this->day()];
            $viewKey = [...$key, 'viewer_key' => $this->viewerKey($request, $ad)];
            $visits = DB::table('marketplace_local_ad_visits');
            if ($kind === 'view') {
                $changed = $visits->insertOrIgnore($viewKey);
            } else {
                // Only an explicit navigation after a qualified view can increment this count.
                $changed = $visits->where($viewKey)->whereNull('clicked_at')->update(['clicked_at' => now()]);
            }
            if ($changed) {
                $days = DB::table('marketplace_local_ad_days');
                $days->insertOrIgnore($key);
                $days->where($key)->increment($kind === 'view' ? 'views' : 'clicks');
            }
        }, 3);
    }
}
