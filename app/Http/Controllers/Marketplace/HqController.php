<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceHq;
use Illuminate\Http\Request;

class HqController extends Controller
{
    public function __invoke(Request $request, MarketplaceHq $hq)
    {
        $days = $request->validate(['days' => 'sometimes|integer|in:7,30,90,365'])['days'] ?? 30;

        return response()->view('marketplace.hq', $hq->dashboard((int) $days))->header('Cache-Control', 'private, no-store');
    }
}
