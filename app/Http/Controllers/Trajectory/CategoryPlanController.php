<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\CardActivityService;
use App\Services\Trajectory\CategoryCashPlanner;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\LenderInterestYtdService;
use App\Services\Trajectory\PlannerInterestReport;
use App\Services\Trajectory\WorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryPlanController extends Controller
{
    public function page(Request $request, Space $space, CategoryCashPlanner $planner)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $bookedInterest = app(PlannerInterestReport::class)->months($space, $request->user());
        $history = $planner->history($space, $bookedInterest);
        $draft = $space->settings['category_cash_plan'] ?? [];
        $context = $this->context($draft, $history);
        if ($request->wantsJson()) {
            return response()->json(compact('context'))->header('Cache-Control', 'private, no-store');
        }
        $lenders = app(LenderInterestYtdService::class)->build($space,
            Account::where('space_id', $space->id)->where('currency', $space->currency)->get(),
            Record::where('space_id', $space->id)->where('kind', 'lender_interest_ytd')->where('active', true)->get(),
            substr($history['today'], 0, 4).'-01-01', $history['today'], $request->user());
        $lenderRows = collect($lenders['years'][0]['rows'] ?? [])->whereNotNull('interest_charged_cents');
        $cardYears = [];
        if ($space->kind === 'household') {
            $today = now($space->timezone);
            $cards = Account::where('space_id', $space->id)->where('kind', 'credit')->get();
            foreach ([$today->year, $today->year - 1] as $year) {
                $cardYears[$year] = app(CardActivityService::class)->personalSummary($space, $cards, $year.'-01-01', $year.'-12-31', $request->user());
            }
        }
        $plan = $planner->project($history, $draft['growth'] ?? 0, $draft['shares'] ?? []);
        cache()->put('category-preview:'.$space->id.':'.$context, $history, now()->addMinutes(10));
        $canEdit = $space->kind === 'business' || $space->owner_user_id === $request->user()->id;

        return response()->view('trajectory.category-cash-plan', compact('space', 'history', 'draft', 'context', 'canEdit', 'plan', 'lenderRows', 'cardYears'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, Space $space, CategoryCashPlanner $planner)
    {
        app(WorkspaceService::class)->manage($request->user(), $space);
        $input = $request->validate(['action' => 'required|in:preview,save,publish', 'context' => 'required|string|size:64',
            'growth' => 'required|integer|between:-10000,100000', 'shares' => 'present|array', 'shares.*' => 'integer|between:0,10000']);
        $bookedInterest = app(PlannerInterestReport::class)->months($space, $request->user());
        if ($input['action'] === 'preview') {
            $history = cache()->get('category-preview:'.$space->id.':'.$input['context']) ?? $planner->history($space, $bookedInterest);
            abort_if(array_diff_key($input['shares'], $history['categories']), 409, 'History changed. Reload to see the current categories.');

            return response()->json($planner->project($history, (int) $input['growth'], $input['shares']));
        }

        return DB::transaction(function () use ($space, $planner, $input, $request, $bookedInterest) {
            $space = Space::lockForUpdate()->findOrFail($space->id);
            app(WorkspaceService::class)->manage($request->user(), $space);
            $history = $planner->history($space, $bookedInterest);
            $old = $space->settings['category_cash_plan'] ?? [];
            abort_unless(hash_equals($this->context($old, $history), $input['context']), 409, 'Bank history or the plan changed. Reload to review the current forecast.');
            abort_if(array_diff_key($input['shares'], $history['categories']), 422, 'A category changed. Reload the plan.');
            $draft = ['growth' => (int) $input['growth'], 'shares' => array_map('intval', $input['shares']), 'version' => ($old['version'] ?? 0) + 1];
            $plan = $planner->project($history, $draft['growth'], $draft['shares']);
            if ($input['action'] === 'publish') {
                abort_if(! $plan['rows'] || $plan['annual'] <= 0, 422, 'Publishing requires recorded spending and an income estimate.');
                abort_if(array_sum(array_column($plan['rows'], 'share')) > 10000, 422, 'Reduce the category shares to 100% or less before publishing.');
                foreach ($plan['targets'] as $month => $targets) {
                    $attributes = ['space_id' => $space->id, 'kind' => 'annual_cash_budget', 'active' => true, 'name' => 'Annual cash budget '.$month];
                    $record = Record::firstOrNew($attributes);
                    $data = ['month' => $month, 'currency' => $space->currency, 'accounts' => [['name' => 'Spending categories', 'targets' => $targets]]];
                    if ($record->data !== $data) {
                        $record->fill(['data' => $data, 'version' => ($record->version ?? 0) + 1])->save();
                    }
                }
                Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'annual_cash_budget_published', 'after' => ['months' => $history['months']]]);
            }
            $space->update(['settings' => [...($space->settings ?? []), 'category_cash_plan' => $draft]]);

            return response()->json(['context' => $this->context($draft, $history)]);
        });
    }

    private function context(array $draft, array $history): string
    {
        return hash('sha256', json_encode([$draft, $history], JSON_THROW_ON_ERROR));
    }
}
