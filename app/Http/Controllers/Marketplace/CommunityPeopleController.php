<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\CommunityPeople;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFeed;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\Request;

final class CommunityPeopleController
{
    public function follow(Request $request, int $target, MarketplaceAccess $access, CommunityPeople $people)
    {
        $viewer = $access->identity($request) ?? abort(401);
        $request->validate(['following' => 'required|boolean']);
        $following = $request->boolean('following');
        $people->setFollowing($viewer, $target, $following);

        return $request->expectsJson()
            ? response()->json(['selected' => $following])->header('Cache-Control', 'private, no-store')
            : back()->with('status', $following ? 'Following.' : 'Unfollowed.');
    }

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
