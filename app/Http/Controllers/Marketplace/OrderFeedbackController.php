<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\OrderFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderFeedbackController extends Controller
{
    public function __invoke(Request $request, int $orderId, int $makerId, MarketplaceAccess $access, OrderFeedback $feedback): RedirectResponse
    {
        $buyer = $access->identity($request);
        abort_unless($buyer, 403);

        $answer = null;
        if (! $request->isMethod('delete')) {
            $answer = $request->post('answer');
            abort_unless(in_array($answer, ['yes', 'no'], true), 422, 'Choose Yes or No.');
        }
        $feedback->save($buyer, $orderId, $makerId, $answer);

        return redirect()->route('marketplace.public.account.order', $orderId)
            ->withFragment('feedback-'.$makerId)->with('feedback_updated', $makerId);
    }
}
