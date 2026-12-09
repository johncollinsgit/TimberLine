<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\AnnualCashPlanner;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\WorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnnualCashPlanController extends Controller
{
    public function page(Request $request, Space $space, AnnualCashPlanner $planner)
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        $draft = $space->settings['annual_cash_plan'] ?? [];
        $sheet = $planner->sheet($space, $draft['edits'] ?? []);
        if ($request->wantsJson()) {
            return response()->json(['context' => $this->context($sheet), 'version' => $draft['version'] ?? 0])->header('Cache-Control', 'private, no-store');
        }

        return response()->view('trajectory.annual-cash-plan', ['space' => $space, 'sheet' => $sheet,
            'version' => $draft['version'] ?? 0, 'context' => $this->context($sheet),
            'canEdit' => $space->kind === 'business' || $request->user()->id === $space->owner_user_id])
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, Space $space, AnnualCashPlanner $planner)
    {
        app(WorkspaceService::class)->manage($request->user(), $space);
        $input = $request->validate(['version' => 'required|integer|min:0', 'context' => 'required|string|size:64',
            'action' => 'required|in:preview,save,publish', 'changes' => 'present|array|max:12000',
            'scenario' => 'sometimes|array:growth,split,shares', 'scenario.growth' => 'required_with:scenario|integer|between:-10000,100000',
            'scenario.split' => 'required_with:scenario|boolean', 'scenario.shares' => 'present_with:scenario|array',
            'scenario.shares.*' => 'integer|between:0,10000',
            'changes.*' => 'array:month,field,value', 'changes.*.month' => 'required|date_format:Y-m',
            'changes.*.field' => 'required|string|max:255', 'changes.*.value' => 'present|nullable|integer|between:-99999999999,99999999999']);

        return DB::transaction(function () use ($space, $request, $input, $planner) {
            $space = Space::lockForUpdate()->findOrFail($space->id);
            app(WorkspaceService::class)->manage($request->user(), $space);
            $draft = $space->settings['annual_cash_plan'] ?? [];
            $sheet = $planner->sheet($space, $draft['edits'] ?? []);
            abort_unless(($draft['version'] ?? 0) === (int) $input['version'] && hash_equals($this->context($sheet), $input['context']), 409, 'Balances or plan inputs changed. Reload and review the latest figures.');
            $edits = array_intersect_key($draft['edits'] ?? [], array_flip($sheet['months']));
            $scenario = $input['scenario'] ?? $sheet['scenario'];
            $accountIds = array_column($sheet['accounts'], 'id');
            abort_if(array_diff(array_keys($scenario['shares']), $accountIds) || array_sum($scenario['shares']) > 10000, 422, 'Use shares for accounts in this plan totaling at most 100%.');
            foreach ($input['changes'] as $change) {
                $month = $change['month'];
                $field = $change['field'];
                abort_unless(in_array($month, $sheet['months'], true) && isset($sheet['fields'][$field]), 422, 'Unknown month or category.');
                if ($change['value'] === null) {
                    unset($edits[$month][$field]);
                } else {
                    $edits[$month][$field] = (int) $change['value'];
                }
            }
            if ($input['action'] === 'preview') {
                $space->settings = [...($space->settings ?? []), 'annual_cash_plan' => ['scenario' => $scenario]];
                $preview = $planner->sheet($space, $edits);

                return response()->view('trajectory.annual-cash-plan', ['space' => $space, 'sheet' => $preview, 'version' => $draft['version'] ?? 0,
                    'context' => $input['context'], 'canEdit' => true])->header('Cache-Control', 'private, no-store');
            }
            if ($input['action'] === 'publish') {
                abort_unless(empty($input['changes']), 422, 'Save and review before publishing.');
                abort_unless($scenario == $sheet['scenario'], 422, 'Recalculate your percentages before publishing.');
                abort_unless($sheet['accounts'] && ! $sheet['excluded_currency'], 422, 'Review account coverage before publishing.');
                foreach ($sheet['accounts'] as $account) {
                    abort_if(in_array(null, $account['closing'], true), 422, 'Enter estimates for the blank cells and confirm opening balances before publishing.');
                }
                $existing = Record::where('space_id', $space->id)->where('kind', 'annual_cash_budget')->where('active', true)->get()->keyBy(fn ($r) => $r->data['month']);
                foreach ($sheet['targets'] as $month => $accounts) {
                    $data = ['month' => $month, 'accounts' => $accounts, 'currency' => $space->currency];
                    $record = $existing->get($month);
                    if (! $record) {
                        Record::create(['space_id' => $space->id, 'kind' => 'annual_cash_budget', 'active' => true, 'name' => 'Annual cash budget '.$month, 'version' => 1, 'data' => $data]);
                    } elseif ($record->data !== $data) {
                        $record->update(['data' => $data, 'version' => $record->version + 1]);
                    }
                }
                Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'annual_cash_budget_published', 'after' => ['months' => $sheet['months']]]);
            }
            $space->update(['settings' => [...($space->settings ?? []), 'annual_cash_plan' => ['version' => ($draft['version'] ?? 0) + 1, 'edits' => $edits, 'scenario' => $scenario]]]);

            return response()->json(['saved' => true]);
        });
    }

    private function context(array $sheet): string
    {
        return hash('sha256', json_encode($sheet, JSON_THROW_ON_ERROR));
    }
}
