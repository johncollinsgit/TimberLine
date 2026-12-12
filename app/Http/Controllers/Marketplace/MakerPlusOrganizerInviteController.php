<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\MakerPlusOrganizerInvites;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MakerPlusOrganizerInviteController
{
    public function __invoke(Request $request, MarketplaceAccess $access, MakerPlusOrganizerInvites $invites): RedirectResponse
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $request->validate(['market_id' => 'required|integer|min:1']);
        $invites->requestInvitation($member, $request->integer('market_id'));

        return redirect()->route('marketplace.public.organizer.dashboard')
            ->with('status', 'Maker Plus invitation requested for your market. No shop trial has started.');
    }
}
