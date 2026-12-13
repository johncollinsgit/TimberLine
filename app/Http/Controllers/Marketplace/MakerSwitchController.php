<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MakerWorkspaces;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class MakerSwitchController extends Controller
{
    public function __invoke(Request $request, MarketplaceAccess $access, MakerWorkspaces $workspaces)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $shops = $workspaces->owned($identity);

        if ($shops->isEmpty()) {
            return redirect()->route('marketplace.public.sell');
        }

        return response()->view('marketplace.maker-switch', [
            'shops' => $shops, 'lastShop' => $workspaces->last($identity, $shops),
        ])->header('Cache-Control', 'private, no-store');
    }
}
