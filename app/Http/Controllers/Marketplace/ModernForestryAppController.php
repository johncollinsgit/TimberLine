<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ModernForestryAppController extends Controller
{
    public function __invoke(Request $request, MarketplaceAccess $access): Response
    {
        $maker = Maker::where('slug', 'modern-forestry-nmeiji')->where('status', 'approved')
            ->firstOrFail(['id', 'slug', 'name', 'city']);
        $identity = $access->identity($request);
        $signedIn = $identity !== null;
        $owner = $signedIn && $identity->memberships()->where('maker_id', $maker->id)
            ->where('role', 'owner')->where('active', true)->exists();

        return response()->view('marketplace.modern-forestry-app', compact('maker', 'signedIn', 'owner'))
            ->header('Cache-Control', 'private, no-store');
    }
}
