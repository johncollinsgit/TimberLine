<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCancellationTerms;
use App\Services\Marketplace\MarketplaceRefundRecovery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RefundRecoveryController extends Controller
{
    public function accept(Request $request, int $id, MarketplaceAccess $access, MarketplaceCancellationTerms $terms): RedirectResponse
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $access->maker($request, $id);
        $data = $request->validate(['accepted' => 'required|accepted', 'digest' => 'required|string|size:64']);
        $terms->accept($maker, $access->identity($request), $data['digest']);

        return back()->with('status', 'Cancellation terms accepted for new orders.');
    }

    public function resolve(Request $request, int $id, MarketplaceRefundRecovery $recovery): RedirectResponse
    {
        $data = $request->validate([
            'cause' => 'required|in:buyer,marketplace,unfulfilled,incorrect',
            'evidence' => 'required|string|min:12|max:600',
        ]);
        $case = $recovery->resolve($id, $request->user(), $data['cause'], $data['evidence']);
        $fee = number_format($case->result['fee_cents'] / 100, 2);

        return back()->with('status', "Refund reviewed. Maker card fee $$fee.");
    }
}
