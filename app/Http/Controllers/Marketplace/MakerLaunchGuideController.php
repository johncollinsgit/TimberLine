<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerFeatures;
use App\Services\Marketplace\MakerLaunchGuide;
use App\Services\Marketplace\MakerSetupReminder;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopWindow;
use Illuminate\Http\Request;

class MakerLaunchGuideController extends Controller
{
    private function shop(Request $request, int $id, MarketplaceAccess $access): Maker
    {
        $maker = $access->maker($request, $id);
        abort_unless($access->canPlanMarketDates($request, $maker), 403);

        return $maker;
    }

    public function show(Request $request, int $id, MarketplaceAccess $access, MakerLaunchGuide $guide, ShopWindow $window)
    {
        if (! $access->identity($request) && ! $request->attributes->has('studio_maker')) {
            $request->session()->put('mm_import_review', ['maker' => $id, 'guide' => true, 'expires' => now()->addMinutes(15)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker'])
                ->header('Cache-Control', 'private, no-store');
        }
        $maker = $this->shop($request, $id, $access);
        $owner = $access->identity($request);
        $frame = $window->preview($maker);
        $photos = $maker->listings()->whereIn('status', ['pending', 'approved', 'draft'])
            ->whereNotNull('images')->oldest('id')->limit(60)->get()
            ->filter(fn ($item) => ! empty($item->images[0]))
            ->unique(fn ($item) => $item->variant_family_id ?: $item->id)
            ->unique(fn ($item) => $item->images[0])->take(3)->values()
            ->map(fn ($item) => ['title' => $item->title, 'src' => $item->editorImages()[0], 'preview' => route('marketplace.public.maker.product-preview', [$maker->id, $item->id])]);
        $features = MakerFeatures::visible($maker, $owner);
        $report = $guide->report($maker, $owner);
        $reminder = MakerSetupReminder::pending($maker, $owner);

        return response()->view('marketplace.maker-start', compact('maker', 'frame', 'photos', 'features', 'report', 'reminder'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function remind(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $this->shop($request, $id, $access);
        $data = $request->validate(['remind' => 'required|boolean']);
        $enable = (bool) $data['remind'];
        abort_if($enable && ! MakerSetupReminder::available(), 409);
        MakerSetupReminder::change($maker, $access->identity($request), $enable);

        return redirect()->route('marketplace.public.maker.guide', $id)
            ->with('status', $enable ? 'Reminder set for tomorrow.' : 'Reminder canceled.');
    }
}
