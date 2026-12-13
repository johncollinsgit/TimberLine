<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\CarolinaBarrelReferrals;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class CarolinaBarrelReferralsController extends Controller
{
    public function __invoke(Request $request, MarketplaceAccess $access, CarolinaBarrelReferrals $referrals)
    {
        $access->supportTenant($request->user());

        return response()->view('marketplace.carolina-barrel-referrals', [
            'leads' => $referrals->report(), 'unitRate' => $referrals->rate(),
            'confirmed' => $referrals->agreementConfirmed(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
