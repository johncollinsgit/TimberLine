<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\AnalysisService;
use App\Services\Trajectory\BudgetEnvelopeService;
use App\Services\Trajectory\CashForecastHistoryService;
use App\Services\Trajectory\DashboardService;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\SeasonalSpendingService;
use App\Services\Trajectory\VisualContextService;
use Illuminate\Http\Request;

class AnalysisController extends Controller
{
    public function context(Request $request, Space $space, VisualContextService $context)
    {
        $data = $request->validate(['account_id' => 'sometimes|nullable|integer|min:1', 'month' => 'sometimes|date_format:Y-m|after_or_equal:1900-01|before:2200-01']);

        return response()->json($context->build($request->user(), $space, isset($data['account_id']) ? (int) $data['account_id'] : null, $data['month'] ?? null))->header('Cache-Control', 'private, no-store');
    }

    public function cashForecastHistory(Request $request, Space $space, CashForecastHistoryService $history, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'business', 404);
        $data = $request->validate(['start' => 'required|date_format:Y-m|after_or_equal:1901-01|before:2200-01']);

        return response()->json($history->priorYear($space, $data['start']))->header('Cache-Control', 'private, no-store');
    }

    public function futureCash(Request $request, Space $space, DashboardService $dashboard, FinanceAccess $access)
    {
        $access->authorize($request->user(), $space);
        $data = $request->validate(['month' => 'required|date_format:Y-m|after_or_equal:1900-01|before:2200-01',
            'account_id' => 'nullable|integer|min:1', 'scenario_id' => 'nullable|integer|min:1', 'seasonal' => 'sometimes|boolean']);

        return response()->json($dashboard->build($space, viewer: $request->user(), accountId: isset($data['account_id']) ? (int) $data['account_id'] : null,
            scenarioId: isset($data['scenario_id']) ? (int) $data['scenario_id'] : null, seasonal: $request->boolean('seasonal'), forecastMonth: $data['month']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Space $space, AnalysisService $analysis)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $data = $request->validate(['year' => 'sometimes|integer|between:1902,2199', 'comparison_year' => 'sometimes|integer|between:1900,2199',
            'grain' => 'sometimes|in:year,month,week', 'basis' => 'sometimes|in:spending,cash',
            'range' => 'sometimes|in:day,week,month,quarter,year,all',
            'from' => 'sometimes|required_with:through|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01',
            'through' => 'sometimes|required_with:from|date_format:Y-m-d|after_or_equal:from|before:2200-01-01',
            'account_id' => 'sometimes|nullable|integer|min:1', 'program_id' => 'sometimes|nullable|integer|min:1']);
        abort_if(isset($data['through']) && $data['through'] > now($space->timezone)->toDateString(), 422, 'Actual analysis cannot include future dates.');
        abort_if(isset($data['range']) && (isset($data['from']) || isset($data['through'])), 422, 'Choose a calendar period or explicit dates.');

        return response()->json($analysis->build($request->user(), $space, $data))->header('Cache-Control', 'private, no-store');
    }

    public function seasonal(Request $request, Space $space, SeasonalSpendingService $seasonal)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $data = $request->validate(['month' => 'required|date_format:Y-m|after_or_equal:1900-01|before:2200-01', 'category' => 'required|in:edisto,christmas',
            'account_id' => 'sometimes|nullable|integer|min:1', 'program_id' => 'sometimes|nullable|integer|min:1']);

        return response()->json($seasonal->detail($space, $data['month'], $data['category'],
            isset($data['account_id']) ? (int) $data['account_id'] : null, isset($data['program_id']) ? (int) $data['program_id'] : null))
            ->header('Cache-Control', 'private, no-store');
    }

    public function budget(Request $request, Space $space, BudgetEnvelopeService $budgets)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $data = $request->validate(['month' => 'sometimes|date_format:Y-m|after_or_equal:1900-01|before:2200-01', 'comparisons' => 'sometimes|boolean', 'account_id' => 'sometimes|nullable|integer|min:1', 'program_id' => 'sometimes|nullable|integer|min:1']);

        $budget = $budgets->build($space, $data['month'] ?? now($space->timezone)->format('Y-m'), isset($data['program_id']) ? (int) $data['program_id'] : null, $request->boolean('comparisons'), isset($data['account_id']) ? (int) $data['account_id'] : null);
        if (empty($data['account_id']) && empty($data['program_id'])) {
            $budget['debt_activity'] += app(\App\Services\Trajectory\PlannerInterestReport::class)->period(
                $space, $request->user(), $budget['range']['from'], $budget['range']['through']);
        }

        return response()->json($budget)->header('Cache-Control', 'private, no-store');
    }
}
