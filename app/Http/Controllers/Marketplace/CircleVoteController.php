<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\CirclePolls;
use App\Services\Marketplace\CommunityPublishing;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

final class CircleVoteController
{
    public function __invoke(Request $request, int $entry, MarketplaceAccess $access, CirclePolls $polls)
    {
        $viewer = $access->identity($request);
        abort_unless($viewer && CommunityPublishing::verified($request, $viewer), 403);
        $data = $request->validate(['choice' => ['required', 'integer', 'min:0', 'max:4']]);
        $post = $polls->vote($viewer, $entry, (int) $data['choice']);
        if ($request->wantsJson()) {
            $poll = $post->getRelation('circlePoll');

            return response()->json(['counts' => $poll['counts'], 'total' => $poll['total'], 'choice' => $poll['choice']])
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('marketplace.public.community.show', $entry)->withFragment('poll-'.$entry);
    }
}
