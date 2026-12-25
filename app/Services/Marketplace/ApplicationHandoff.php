<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Http\Request;

/** A bookmark for one owner's shop setup. It never applies, accepts terms or reserves a booth. */
final class ApplicationHandoff
{
    public const SESSION = 'mm_market_setup';

    public function __construct(private MarketApplications $applications, private MarketNotices $notices) {}

    public function begin(Request $request, Identity $owner, Market $market): void
    {
        $request->session()->forget(self::SESSION);
        if ($this->open($market)) {
            $request->session()->put(self::SESSION, [
                'market' => $market->id, 'owner' => $owner->id, 'expires' => now()->addMinutes(20)->timestamp,
            ]);
        }
    }

    private function open(Market $market): bool
    {
        return MarketApplications::previewEnabled()
            && $this->applications->availableCalls(collect([$market->id]))->get($market->id)?->accepting($market)
            && ! $this->notices->cancelled($market);
    }

    public function duringSetup(Request $request, Identity $owner): ?Market
    {
        $context = $request->session()->get(self::SESSION);
        if (($context['owner'] ?? null) !== $owner->id || $context['expires'] <= now()->timestamp) {
            return null;
        }
        $market = Market::find($context['market']);

        return $market && $this->open($market) ? $market : null;
    }

    public function resume(Request $request, Maker $maker): ?array
    {
        $bookmark = $maker->private_details['market_application'] ?? null;
        if (! $bookmark || ! in_array($maker->status, ['pending', 'approved'], true) || $request->attributes->has('studio_maker')) {
            return null;
        }
        $owner = app(MarketplaceAccess::class)->identity($request);
        if ($owner?->id !== $bookmark['owner'] || ! $maker->memberships()->where('identity_id', $owner->id)
            ->where('role', 'owner')->where('active', true)->exists()) {
            return null;
        }
        $market = Market::find($bookmark['market']);
        if (! $market || ! $this->open($market)
            || $market->makers()->whereKey($maker->id)->wherePivotIn('status', ['approved', 'applied', 'invited'])->exists()
            || VendorAccount::where('market_id', $market->id)->where('maker_id', $maker->id)->whereIn('status', VendorAccount::ACTIVE)->exists()
            || MakerApplication::whereKey(MakerApplication::keyFor($market->id, $maker->id))->where('status', '!=', 'draft')->exists()) {
            return null;
        }

        return [
            'label' => $market->name.' · '.$market->starts_at->timezone($market->timezone)->format('D, M j'),
            'url' => route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]),
        ];
    }
}
