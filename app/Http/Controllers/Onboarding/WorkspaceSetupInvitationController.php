<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Onboarding\WorkspaceSetupInvitation;
use App\Support\Auth\HomeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class WorkspaceSetupInvitationController extends Controller
{
    public function __invoke(Request $request, WorkspaceSetupInvitation $invitation): RedirectResponse
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $submittedTenant = $request->input('tenant_id');
        abort_if($request->has('tenant_id') && (! is_scalar($submittedTenant) || (string) $submittedTenant !== (string) $tenant->id), 403);
        $choice = $request->validate(['choice' => ['required', 'in:start,skip']])['choice'];
        $actor = $request->user();
        $invitation->respond($tenant, $actor, $choice);
        $actor->refresh();

        if ($choice === 'start') {
            return redirect()->route('workspace-settings.setup', ['tenant' => $tenant->slug]);
        }
        $home = HomeRedirect::pathFor($actor, $tenant);
        $url = str_contains($home, 'tenant=') ? $home : $home.(str_contains($home, '?') ? '&' : '?').http_build_query(['tenant' => $tenant->slug]);

        return redirect()->to($url);
    }
}
