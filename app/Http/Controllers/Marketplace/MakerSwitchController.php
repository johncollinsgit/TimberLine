<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberHome;
use Illuminate\Http\Request;

class MakerSwitchController extends Controller
{
    public function __invoke(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity && ! $request->attributes->has('studio_maker') && ! $request->boolean('visitor'), 403);
        $memberHome = new MemberHome($request, $identity, withPhotos: true);

        if ($request->routeIs('marketplace.public.maker.switch') && $memberHome->shops->isEmpty()) {
            return redirect()->route('marketplace.public.sell');
        }

        if ($request->routeIs('marketplace.public.account.home') && $request->boolean('first') && ! $memberHome->needsChoice) {
            // A cached tab may still have the first-visit link after another tab saved a preference.
            return redirect()->to($memberHome->url)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('marketplace.maker-switch', [
            'shops' => $memberHome->shops, 'memberHome' => $memberHome,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        $home = MemberHome::current();
        $purpose = strtolower($request->header('Sec-Purpose').' '.$request->header('Purpose'));
        abort_unless($home && ! $request->has('preview') && ! $request->prefetch() && ! str_contains($purpose, 'prefetch'), 403);
        $data = $request->validate([
            'role' => 'required|string|in:maker,market,customer,setup',
            'maker_id' => 'required_if:role,maker|prohibited_unless:role,maker|integer|min:1',
        ]);

        return $home->switchTo($request, $data['role'], isset($data['maker_id']) ? (int) $data['maker_id'] : null);
    }
}
