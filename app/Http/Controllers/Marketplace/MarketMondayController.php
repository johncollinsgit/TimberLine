<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\MarketMondays;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MarketMondayController extends Controller
{
    public function index(Request $request, MarketMondays $mondays, MarketCovers $covers)
    {
        $values = $request->validate(['area' => ['sometimes', Rule::in(array_keys(MarketMondays::AREAS))]]);
        $edition = $mondays->edition($values['area'] ?? 'ALL', true);
        $covers->attach($edition['markets']);

        return view('marketplace.mondays', [...$edition, 'areas' => MarketMondays::AREAS]);
    }

    public function unsubscribe(Request $request, int $member)
    {
        $done = $request->isMethod('post');
        if ($done) {
            DB::table('marketplace_market_preferences')->where('identity_id', $member)
                ->whereNotNull('mondays_at')->update(['mondays_at' => null, 'updated_at' => now()]);
        }

        return response()->view('marketplace.mondays-unsubscribe', compact('done'))
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex');
    }
}
