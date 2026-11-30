<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\LedgerChangeService;
use Illuminate\Http\Request;

class LedgerChangeController extends Controller
{
    public function cards(Request $request, Space $space, \App\Services\Trajectory\LiveCardCheckService $cards)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $input = $request->validate(['from' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01', 'through' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today', 'account_id' => 'nullable|integer|min:1']);

        return response()->json($cards->check($request->user(), $space, $input['from'], $input['through'], isset($input['account_id']) ? (int) $input['account_id'] : null))->header('Cache-Control', 'private, no-store');
    }

    public function pattern(Request $request, Space $space, \App\Models\Trajectory\Transaction $transaction, \App\Services\Trajectory\PaymentPatternService $patterns)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $input = $request->validate(['account_id' => 'nullable|integer|min:1']);

        return response()->json($patterns->preview($space, $transaction, isset($input['account_id']) ? (int) $input['account_id'] : null))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Space $space, LedgerChangeService $changes)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $input = $request->validate([
            'pattern' => 'sometimes|prohibited_if:operation,delete|array:id,account_id,proof,loan_payment', 'pattern.id' => 'required_with:pattern|integer|min:1', 'pattern.proof' => 'required_with:pattern|string|size:64', 'pattern.account_id' => 'nullable|integer|min:1', 'pattern.loan_payment' => 'sometimes|boolean',
            'operation' => 'required|in:category,delete', 'transactions' => 'required|array|min:1|max:100',
            'transactions.*.id' => 'required|integer|distinct|min:1', 'transactions.*.space_id' => 'required|integer|min:1',
            'transactions.*.version' => 'required|integer|min:1', 'category' => 'required_if:operation,category|prohibited_if:operation,delete|string|max:160',
        ]);
        abort_if($input['operation'] === 'delete' && count($input['transactions']) !== 1, 422);
        $receipt = $changes->apply($request->user(), $space, $input['transactions'], $input['category'] ?? null, $input['pattern'] ?? null);

        return response()->json(['undo_id' => $receipt->id, 'count' => count($input['transactions'])])->header('Cache-Control', 'private, no-store');
    }

    public function undo(Request $request, Space $space, Event $receipt, LedgerChangeService $changes)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $changes->undo($request->user(), $space, $receipt);

        return response()->json(['ok' => true])->header('Cache-Control', 'private, no-store');
    }
}
