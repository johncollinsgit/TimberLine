<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MakerPlusEntryController
{
    public function show(Request $request, MarketplaceAccess $access, MakerPlus $plus): Response
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $member = $access->identity($request);
        $shops = $member ? $plus->workspaceShops($member, includeBillingOnly: true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'city', 'status']) : collect();
        if ($shops->count() === 1) {
            return to_route('marketplace.public.plus.workspace', $shops->first()->id)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('marketplace.plus.entry', [
            'accepting' => $shops->isEmpty() && app(MakerPlusBilling::class)->acceptingNewShops(),
            'shops' => $shops, 'signedIn' => (bool) $member, 'policy' => PilotPolicy::current(),
            'pending' => $member && $shops->isEmpty() && $member->memberships()->where('active', true)->where('role', 'owner')
                ->whereHas('maker', fn ($query) => $query->where('status', 'pending'))->exists(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function signIn(Request $request, MarketplaceAccess $access): Response
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        if ($access->identity($request)) {
            return to_route('marketplace.public.plus.entry')->header('Cache-Control', 'private, no-store');
        }

        $request->session()->put(MemberSession::MAKER_PLUS_RETURN, now()->addMinutes(15)->timestamp);

        return to_route('marketplace.public.account', ['role' => 'maker'])
            ->header('Cache-Control', 'private, no-store');
    }
}
