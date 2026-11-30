<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Services\Trajectory\HomeReviewService;
use Illuminate\Http\Request;

class HomeReviewController extends Controller
{
    public function confirm(Request $request, Space $space, Transaction $transaction, HomeReviewService $service)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1',
            'kind' => 'required|in:face_punch,spending_opportunity,refund,plan_payment,subscription,bill,manual_bill',
            'through' => 'required_unless:kind,manual_bill|date_format:Y-m-d',
            'fingerprint' => 'required_unless:kind,manual_bill|string|size:64',
            'name' => 'sometimes|nullable|string|max:120',
            'schedule' => 'required_if:kind,manual_bill|array:cadence,next_due_on,category,amount_cents,expense_type',
            'schedule.cadence' => 'required_with:schedule|in:weekly,biweekly,monthly,quarterly,yearly',
            'schedule.next_due_on' => 'required_with:schedule|date_format:Y-m-d',
            'schedule.category' => 'required_with:schedule|string',
            'schedule.amount_cents' => 'required_with:schedule|integer|lt:0',
            'schedule.expense_type' => 'required_with:schedule|in:fixed,essential_variable,discretionary',
        ]);

        return response()->json($service->confirm($request->user(), $space, $transaction, $data))->header('Cache-Control', 'private, no-store');
    }
}
