<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MarketplaceHq;
use App\Services\Marketplace\ReturnReport;
use App\Services\Marketplace\ReturnStudy;
use Illuminate\Http\Request;

class HqController extends Controller
{
    public function returns(ReturnStudy $study, ReturnReport $report)
    {
        abort_unless($study->invited(), 404);

        return response()->view('marketplace.return-report', $report->summary())->header('Cache-Control', 'private, no-store');
    }

    public function __invoke(Request $request, MarketplaceHq $hq)
    {
        $days = $request->validate(['days' => 'sometimes|integer|in:7,30,90,365'])['days'] ?? 30;

        $messageReports = collect();
        if (app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer($request->user())) {
            $messageReports = \App\Models\Marketplace\Operation::whereIn('id', \App\Models\Marketplace\Audit::where('action', 'market.message_reported')->select('subject_id'))
                ->oldest('id')->limit(20)->get()->filter(fn ($entry) => str_starts_with($entry->kind, 'mm_room_'));
        }

        return response()->view('marketplace.hq', $hq->dashboard((int) $days) + compact('messageReports'))->header('Cache-Control', 'private, no-store');
    }
}
