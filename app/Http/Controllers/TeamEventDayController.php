<?php

namespace App\Http\Controllers;

use App\Models\TeamOperationRecord;
use App\Models\Tenant;
use App\Services\Team\Operations\EventDay;
use App\Services\Team\Operations\OperationsAccess;
use App\Services\Team\Operations\OperationsWorkspace;
use App\Services\Team\Studio\EventCommerceReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TeamEventDayController extends Controller
{
    public function day(Request $request, EventDay $day)
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $input = $request->validate(['area' => 'required|uuid']);
        $event = TeamOperationRecord::where(['tenant_id' => $tenant->id, 'area_id' => $input['area'], 'kind' => 'event'])
            ->findOrFail($request->route('id'));
        if ($request->isMethod('post')) {
            abort_unless(filled($request->input('request_id')) && $request->header('Idempotency-Key') === $request->input('request_id'), 422, 'Please retry this change.');
            $result = $day->save($tenant, $request->user(), $event, $request->all());
        } else {
            $result = $day->read($tenant, $request->user(), $event);
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    /** Use the authorized collection for every page, including unlinked events.
     * Only matches need the independently authorized confirmed-sales summary. */
    public function booths(Request $request, OperationsAccess $access, OperationsWorkspace $workspace, EventCommerceReport $commerce)
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $user = $request->user();
        $access->financial($tenant, $user);
        $input = $request->validate([
            'area' => 'required|uuid', 'q' => 'nullable|string|max:160', 'cursor' => 'nullable|string|max:8192',
            'event_scope' => 'required|in:all,window',
            'calendar_from' => 'required_if:event_scope,window|date_format:Y-m-d',
            'calendar_to' => 'required_if:event_scope,window|date_format:Y-m-d|after_or_equal:calendar_from',
        ]);
        $area = $access->area($tenant, $user, $input['area']);
        abort_unless($area->profile === 'events', 404);
        $page = $workspace->records($tenant, $user, $area, ['kind' => 'event', 'calendar_recheck_sources' => ! empty($input['cursor']), ...$input]);
        $items = $page['items'];
        $links = [];
        if (count($items) && Schema::hasTable('commerce_stock_event_links')) {
            $events = TeamOperationRecord::where(['tenant_id' => $tenant->id, 'area_id' => $area->id, 'kind' => 'event'])
                ->whereIn('id', array_column($items, 'id'))->get();
            $links = $commerce->commerceIds($events);
        }
        $page['items'] = array_map(fn ($item) => [...$item, 'pay_linked' => isset($links[$item['id']])], $items);

        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }
}
