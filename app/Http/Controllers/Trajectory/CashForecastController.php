<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trajectory\CashForecastRequest;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\CashForecast;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\CashBalanceSourceService;
use App\Services\Trajectory\CashForecastFunding;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\ProfitLossRefreshService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashForecastController extends Controller
{
    public function page(Request $request, Space $space)
    {
        $this->authorizeBusiness($request, $space);

        return view('trajectory.cash-forecast', ['space' => $space, 'canEdit' => true]);
    }

    public function index(Request $request, Space $space)
    {
        $this->authorizeBusiness($request, $space);
        $accounts = Account::where('space_id', $space->id)->where('kind', 'cash')->where('currency', $space->currency)->orderBy('name')->get();
        $liabilities = Account::where('space_id', $space->id)->whereIn('kind', ['credit', 'loan'])->where('currency', $space->currency)->get()->keyBy('id');
        $debt = Record::where('space_id', $space->id)->where('kind', 'debt')->where('active', true)->orderBy('id')->get();

        return response()->json([...$this->links($space), 'currency' => $space->currency,
            'quickbooks_available' => ProfitLossRefreshService::available($space),
            'accounts' => app(CashBalanceSourceService::class)->accountPayload($space, $accounts),
            'debts' => $debt->map(function (Record $record) use ($liabilities) {
                $data = $record->data;
                $account = $liabilities->get($data['account_id'] ?? null);
                if (isset($data['account_id']) && ! $account) {
                    return null;
                }

                return ['id' => $record->id, 'name' => $record->name,
                    'balance_cents' => $account ? $account->balance_cents : ($data['balance_cents'] ?? null),
                    'rate_millis' => $data['rate_millis'] ?? (isset($data['apr_bps']) ? $data['apr_bps'] * 10 : null),
                    'payment_cents' => $data['payment_cents'] ?? null, 'payment_cadence' => $data['payment_cadence'] ?? null,
                    'confirmed' => $data['confirmed'] ?? false, 'observed_at' => $account?->observed_at ?? ($data['observed_on'] ?? null)];
            })->filter()->values(),
            'scenarios' => CashForecast::where('space_id', $space->id)->latest('updated_at')->orderByDesc('id')->get(['id', 'name', 'version', 'updated_at'])]);
    }

    public function show(Request $request, Space $space, int $scenario)
    {
        $this->authorizeBusiness($request, $space);

        return response()->json([...$this->links($space), 'scenario' => $this->find($space, $scenario)->payload()]);
    }

    public function save(CashForecastRequest $request, Space $space, ?int $scenario = null)
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $space, $data, $scenario) {
            $space = Space::lockForUpdate()->findOrFail($space->id);
            $this->authorizeBusiness($request, $space);
            if ($scenario === null) {
                CashForecast::assertMappings($space, $data['inputs']);
                $forecast = CashForecast::create(['space_id' => $space->id, 'name' => $data['name'], 'inputs' => $data['inputs'], 'version' => 1]);
            } else {
                $forecast = $this->find($space, $scenario);
                abort_unless($forecast->version === (int) $data['version'], 409, 'This forecast changed. Reload it before saving.');
                CashForecast::assertMappings($space, $data['inputs']);
                $forecast->update(['name' => $data['name'], 'inputs' => $data['inputs'], 'version' => $forecast->version + 1]);
            }
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'cash_forecast_saved',
                'after' => ['scenario_id' => $forecast->id, 'version' => $forecast->version]]);

            return response()->json([...$this->links($space), 'scenario' => $forecast->payload()], $scenario === null ? 201 : 200);
        });
    }

    public function apply(Request $request, Space $space, int $scenario, CashForecastFunding $funding)
    {
        $this->authorizeBusiness($request, $space);
        $data = $request->validate(['version' => 'required|integer|min:1', 'budget_context' => 'required|string|size:64']);

        return DB::transaction(function () use ($request, $space, $scenario, $funding, $data) {
            $space = Space::lockForUpdate()->findOrFail($space->id);
            $this->authorizeBusiness($request, $space);
            $forecast = $this->find($space, $scenario);
            abort_unless($forecast->version === (int) $data['version'] && hash_equals($funding->context($space), $data['budget_context']), 409, 'The forecast or budget changed. Reload before applying.');
            CashForecast::assertMappings($space, $forecast->inputs);
            $months = $funding->apply($space, $forecast);
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'cash_forecast_budget_applied',
                'after' => ['scenario_id' => $scenario, 'version' => $forecast->version, 'budget_ids' => $months]]);

            return response()->json([...$this->links($space), 'scenario' => $forecast->payload(), 'applied_months' => array_keys($months)]);
        });
    }

    private function find(Space $space, int $scenario): CashForecast
    {
        return CashForecast::where('space_id', $space->id)->findOrFail($scenario);
    }

    private function authorizeBusiness(Request $request, Space $space): void
    {
        app(FinanceAccess::class)->authorize($request->user(), $space);
        abort_unless($space->kind === 'business', 403);
    }

    private function links(Space $space): array
    {
        return ['budget_context' => app(CashForecastFunding::class)->context($space), 'budget_url' => route('trajectory.index', ['space' => $space->id, 'tab' => 'budget'])];
    }
}
