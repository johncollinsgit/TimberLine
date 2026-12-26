<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\CommunityPeople;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFeed;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\Request;

final class CommunityPeopleController
{
    public function __invoke(Request $request, MarketplaceAccess $access, CommunityPeople $people, MarketplaceFeed $feed)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return MemberSession::orderSignIn('people');
        }

        $filters = $request->validate(CommunityPeople::filters());

        return response()->view('marketplace.social.people', $people->directory($identity, $filters) + [
            'identity' => $identity, 'makers' => $feed->sidebarMakers($identity),
        ])->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
