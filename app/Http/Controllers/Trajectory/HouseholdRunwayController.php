<?php

namespace App\Http\Controllers\Trajectory;

use App\Http\Controllers\Controller;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Space;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\HouseholdRunwayService;
use App\Services\Trajectory\ProfitLossRefreshService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HouseholdRunwayController extends Controller
{
    public function refreshSales(Request $request, Space $space, FinanceAccess $access, HouseholdRunwayService $runway, ProfitLossRefreshService $reports)
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'household' && $space->owner_user_id === $request->user()->id, 403);
        $today = CarbonImmutable::today($space->timezone);
        $data = $request->validate(['year' => ['sometimes', 'integer', 'min:'.($today->year - 4), 'max:'.($today->year - 1)]]);
        $settings = $space->settings ?? [];
        $config = $settings['household_runway'] ?? [];
        $business = $runway->businesses($space, $request->user())->firstWhere('id', $config['business_space_id'] ?? null);
        abort_unless($business && ($config['use_report_income'] ?? false) && $business->currency === $space->currency, 422, 'Save a matching business and confirm the gross sales source first.');
        $basis = $config['revenue_basis'] ?? 'accrual';
        $window = isset($data['year']) ? ((int) $data['year'] + 1).'-01' : $today->format('Y-m');
        $report = $reports->forecast($request->user(), $business, $window, $basis, includeConnection: true);
        $rows = collect($report['months'])->whereNotNull('income')->mapWithKeys(function ($month) use ($today, $report) {
            $date = CarbonImmutable::parse($month['month'].'-01', $today->timezone);

            return [$month['month'] => ['connection' => $report['connection'], 'start' => $date->toDateString(),
                'end' => $date->endOfMonth()->toDateString(), 'amount_cents' => $month['income']]];
        })->all();
        abort_if($rows === [], 422, 'QuickBooks returned no supported sales amounts for this period.');

        DB::transaction(function () use ($space, $request, $access, $business, $basis, $report, $rows, $config) {
            $locked = Space::query()->lockForUpdate()->findOrFail($space->id);
            $access->authorize($request->user(), $locked);
            abort_unless($locked->owner_user_id === $request->user()->id, 403);
            $settings = $locked->settings ?? [];
            abort_unless(($settings['household_runway'] ?? []) === $config
                && app(HouseholdRunwayService::class)->businesses($locked, $request->user())->contains('id', $business->id), 409, 'The plan changed. Reload before importing.');
            $last = $settings['household_runway_sales'] ?? [];
            $sameSource = ($last['business_space_id'] ?? null) === $business->id
                && ($last['connection'] ?? null) === $report['connection'] && ($last['basis'] ?? null) === $basis;
            $saved = [...($sameSource ? ($last['rows'] ?? []) : []), ...$rows];
            ksort($saved);
            $settings['household_runway_sales'] = ['business_space_id' => $business->id, 'basis' => $basis, 'connection' => $report['connection'],
                'rows' => array_slice($saved, -48, null, true)];
            $locked->update(['settings' => $settings]);
        });

        return response()->json(['months_loaded' => count($rows), 'from' => $report['from'], 'through' => $report['through']])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Space $space, FinanceAccess $access, HouseholdRunwayService $runway)
    {
        $access->authorize($request->user(), $space);
        abort_unless($space->kind === 'household' && $space->owner_user_id === $request->user()->id, 403);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'business_space_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'share_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'pay_lag_months' => ['sometimes', 'integer', 'min:0', 'max:2'],
            'revenue_basis' => ['sometimes', Rule::in(['cash', 'accrual'])],
            'use_report_income' => ['sometimes', 'boolean'],
            'income_override_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'silver_reserve_ounces' => ['sometimes', 'numeric', 'min:0', 'max:1000000'],
            'excluded_loan_ids' => ['sometimes', 'array', 'max:25'],
            'excluded_loan_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'contributions' => ['sometimes', 'array', 'max:24'],
            'contributions.*' => ['required', 'array:date,amount_cents,business_space_id'],
            'contributions.*.date' => ['required', 'date_format:Y-m-d'],
            'contributions.*.amount_cents' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'contributions.*.business_space_id' => ['required', 'integer', 'min:1'],
        ]);
        $version = (int) $data['version'];
        unset($data['version']);
        $businesses = $runway->businesses($space, $request->user())->keyBy('id');
        foreach ([$data['business_space_id'] ?? null, ...array_column($data['contributions'] ?? [], 'business_space_id')] as $businessId) {
            if ($businessId !== null && ! $businesses->has((int) $businessId)) {
                throw ValidationException::withMessages(['business_space_id' => 'Choose a business linked to this household that you can access.']);
            }
        }
        if (isset($data['excluded_loan_ids'])) {
            $eligible = $runway->loanDraws($space, $businesses)->whereIn('id', $data['excluded_loan_ids'])->count();
            if ($eligible !== count($data['excluded_loan_ids'])) {
                throw ValidationException::withMessages(['excluded_loan_ids' => 'Choose posted loan proceeds you can access.']);
            }
            $data['excluded_loan_ids'] = array_map('intval', $data['excluded_loan_ids']);
        }
        foreach (['year', 'business_space_id', 'share_bps', 'pay_lag_months', 'income_override_cents'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }
        if (isset($data['use_report_income'])) {
            $data['use_report_income'] = (bool) $data['use_report_income'];
        }
        $saved = DB::transaction(function () use ($space, $request, $access, $data, $version) {
            $locked = Space::query()->lockForUpdate()->findOrFail($space->id);
            $access->authorize($request->user(), $locked);
            abort_unless($locked->owner_user_id === $request->user()->id, 403);
            $settings = $locked->settings ?? [];
            $current = $settings['household_runway'] ?? [];
            abort_unless(($current['version'] ?? 0) === $version, 409, 'The plan changed. Reload before saving.');
            $saved = [...$current, ...$data, 'version' => $version + 1];
            $locked->update(['settings' => [...$settings, 'household_runway' => $saved]]);
            Event::create(['space_id' => $space->id, 'actor_id' => $request->user()->id, 'action' => 'household_runway_settings']);

            return $saved;
        });
        $saved['excluded_loan_ids'] = $runway->loanDraws($space, $businesses)->whereIn('id', $saved['excluded_loan_ids'] ?? [])->pluck('id')->all();

        return response()->json(['config' => $runway->publicConfig($saved, $businesses)])->header('Cache-Control', 'private, no-store');
    }
}
