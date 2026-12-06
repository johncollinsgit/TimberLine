<?php

namespace App\Http\Controllers\Landlord;

use App\Models\Tenant;
use App\Services\Navigation\WorkspaceSwitcherPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LandlordWorkspacePinController
{
    public function __invoke(Request $request, Tenant $tenant, WorkspaceSwitcherPreferences $preferences): RedirectResponse
    {
        $pinned = $request->isMethod('PUT');
        $preferences->setPinned($request->user(), $tenant, $pinned);

        return back()->with('status', $pinned ? 'Workspace pinned.' : 'Workspace unpinned.');
    }
}
