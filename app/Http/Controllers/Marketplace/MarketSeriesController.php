<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\BoothCancellation;
use App\Services\Marketplace\CoordinatorAccess;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketSeries;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MarketSeriesController extends Controller
{
    public function team(Request $request, CoordinatorAccess $access)
    {
        $admin = $request->user();
        $access->admin($admin);
        if ($request->isMethod('post')) {
            $action = $request->validate(['action' => 'required|in:organization,series,attach,grant,revoke,permission'])['action'];
            switch ($action) {
                case 'organization':
                case 'series':
                    $fields = $request->validate(['name' => 'required|string|max:100',
                        'organization' => $action === 'series' ? 'required|integer|min:1' : 'prohibited']);
                    $access->group($admin, $fields['name'], $fields['organization'] ?? null);
                    $message = $action === 'series' ? 'Series saved. Choose the dates to include.' : 'Organization saved. Add a series.';
                    break;
                case 'attach':
                    $fields = $request->validate(['series' => 'required|integer|min:1', 'dates' => 'required|array|min:1|max:100',
                        'dates.*' => 'required|integer|min:1|distinct']);
                    $access->attach($admin, $fields['series'], $fields['dates']);
                    $message = 'Dates added. Coordinator access and defaults are in place.';
                    break;
                case 'grant':
                    $fields = $request->validate(['email' => 'required|string|email|max:255', 'scope' => ['required', 'string', 'regex:/^(organization|series|date):[1-9][0-9]{0,17}$/D'],
                        'cancel' => 'sometimes|boolean']);
                    $member = Identity::where('active', true)->where('email', strtolower($fields['email']))->first();
                    if (! $member) {
                        throw ValidationException::withMessages(['email' => 'Use the email of an active marketplace account.']);
                    }
                    $access->assign($admin, $member->id, $fields['scope'], $request->boolean('cancel'));
                    $message = 'Coordinator access saved.';
                    break;
                default:
                    $fields = $request->validate(['grant' => 'required|integer|min:1', 'cancel' => 'sometimes|boolean']);
                    $grant = Operation::where('kind', CoordinatorAccess::GRANT)->where('status', 'active')->findOrFail($fields['grant']);
                    $access->assign($admin, $grant->subject_id, $grant->payload['scope'], $request->boolean('cancel'), $action === 'revoke');
                    $message = $action === 'revoke' ? 'Scope removed. Other approvals still apply.' : 'Cancellation permission updated.';
            }

            return redirect()->route('marketplace.operator.series')->with('status', $message);
        }
        $organizations = Operation::where('kind', CoordinatorAccess::ORGANIZATION)->get()->pluck('payload.name', 'id')->sort();
        $series = $access->seriesNames();
        $linked = Operation::where('kind', CoordinatorAccess::DATE)->where('subject_id', '>', 0)->get()->pluck('subject_id', 'payload.market');
        $grants = Operation::where('kind', CoordinatorAccess::GRANT)->where('status', 'active')->latest('id')->get();
        $members = Identity::whereKey($grants->pluck('subject_id'))->get()->keyBy('id');
        $events = Market::whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])->where('starts_at', '>', now())
            ->orderBy('starts_at')->get(['id', 'name', 'starts_at', 'ends_at', 'timezone'])->keyBy('id');
        $dates = $events->map(fn ($event) => $event->name.' · '.$event->dateLabel());
        $labels = ['organization' => $organizations, 'series' => $series, 'date' => $dates];

        return response()->view('marketplace.series.team', compact('organizations', 'series', 'linked', 'labels', 'grants', 'members', 'dates'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function policies(Request $request, int $marketId, MarketplaceAccess $access, MarketApplications $applications, MarketSeries $service)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $market = $applications->managed($marketId, $identity);
        abort_unless($market->starts_at->isFuture() && in_array($market->status, ['draft', 'published'], true), 409);
        $fields = $request->validate(['field' => ['sometimes', Rule::in(array_keys(MarketSeries::FIELDS))], 'scope' => 'sometimes|in:date,series']);
        $field = $fields['field'] ?? 'weather';
        $defaults = ($fields['scope'] ?? 'date') === 'series';
        $templates = BoothCancellation::TEMPLATES;
        if ($request->isMethod('post')) {
            $input = $request->validate(['field' => 'required|string', 'scope' => 'required|string', 'version' => 'required|string|size:64',
                'value' => 'nullable|string|max:4000', 'action' => 'required|in:save,inherit']);
            $value = $input['value'] ?? null;
            if ($field === 'booth_policy' && $request->filled('template') && $input['action'] !== 'inherit') {
                $template = $request->validate(['template' => ['required', Rule::in(['custom', ...array_keys($templates)])]])['template'];
                if ($template === 'custom') {
                    $request->validate(['value' => 'required|string|max:4000']);
                } else {
                    $value = $templates[$template];
                }
            }
            $service->save($identity, $marketId, $defaults, $field, $value, $input['action'] === 'inherit', $input['version']);

            return redirect()->route('marketplace.public.organizer.policies', ['marketId' => $marketId, ...$fields])
                ->with('status', $defaults ? 'Upcoming dates updated. Overrides kept.' : 'Date settings saved.');
        }
        $state = $service->editor($identity, $market, $defaults);

        return response()->view('marketplace.series.policies', [...$state, 'fields' => MarketSeries::FIELDS, 'market' => $market, 'field' => $field, 'templates' => $templates])
            ->header('Cache-Control', 'private, no-store');
    }
}
