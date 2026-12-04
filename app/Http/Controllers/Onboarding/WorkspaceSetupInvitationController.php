<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Mobile\TenantMobileSupportService;
use App\Services\Onboarding\WorkspaceSetupGuide;
use App\Services\Tenancy\WorkspaceAppearance;
use App\Services\Tenancy\WorkspaceSettingsService;
use App\Services\Onboarding\WorkspaceSetupInvitation;
use App\Support\Auth\HomeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class WorkspaceSetupInvitationController extends Controller
{
    public function __invoke(Request $request, WorkspaceSetupInvitation $invitation): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $choice = $request->validate(['choice' => ['required', 'in:start,skip']])['choice'];
        $actor = $request->user();
        $invitation->respond($tenant, $actor, $choice);
        $actor->refresh();

        if ($choice === 'start') {
            $ownerUrl = app(WorkspaceSetupGuide::class)->ownerStartUrl($tenant, $actor);

            return $ownerUrl ? redirect()->to($ownerUrl) : redirect()->route('workspace-settings.personal', ['tenant' => $tenant->slug]);
        }
        return $this->home($actor, $tenant);
    }

    public function personal(Request $request): View
    {
        $tenant = $this->tenant($request);
        $actor = $request->user();
        $guidance = (array) data_get($actor->onboarding_guide_answers, 'workspace_guidance.'.$tenant->id, []);

        return view('workspace-settings.personal', [
            'tenant' => $tenant, 'active' => WorkspaceAppearance::personal((array) $actor->ui_preferences),
            'hideReminder' => (bool) ($guidance['hidden'] ?? false), 'hasWorkspaceAdmin' => $this->hasWorkspaceAdmin($tenant),
            'canUseAccountHelp' => $this->canUseAccountHelp($actor),
            'savedAt' => $guidance['personal_setup_saved_at'] ?? null,
        ]);
    }

    public function savePersonal(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $input = $request->validate([
            'theme' => ['required', 'string', Rule::in([WorkspaceAppearance::INHERIT, ...array_keys(config('workspace_appearance'))])],
            'show_reminder' => ['required', 'boolean'],
        ]);
        $actor = $request->user();
        DB::transaction(function () use ($actor, $tenant, $input): void {
            $member = User::query()->lockForUpdate()->findOrFail($actor->id);
            app(WorkspaceSettingsService::class)->authorize($tenant, $member);
            WorkspaceAppearance::savePersonal($member, $input['theme'], true);
            $answers = (array) $member->onboarding_guide_answers;
            $path = 'workspace_guidance.'.$tenant->id;
            data_set($answers, $path.'.hidden', ! (bool) $input['show_reminder']);
            data_set($answers, $path.'.invitation', 'start');
            data_set($answers, $path.'.personal_setup_saved_at', now()->toIso8601String());
            $member->update(['onboarding_guide_answers' => $answers]);
        });

        return $this->home($actor->refresh(), $tenant)->with('personal_setup_saved', 'Your theme and setup reminder have been saved.');
    }

    public function requestSetupSupport(Request $request, TenantMobileSupportService $support): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $actor = $request->user();
        abort_if($this->canUseAccountHelp($actor), 403);
        abort_if($this->hasWorkspaceAdmin($tenant), 409, 'This workspace now has an administrator. Reload your setup preferences.');
        $input = $request->validate(['setup_message' => ['required', 'string', 'max:8000']]);
        $support->create($tenant, $actor, [
            'subject' => 'Workspace setup access review',
            'body' => $input['setup_message'],
            'category' => 'account',
            'priority' => 'normal',
            'source_type' => 'workspace_setup',
            'dedupe_key' => 'setup:'.$tenant->id.':'.$actor->id.':'.hash('sha256', $input['setup_message']),
        ]);

        return redirect()->route('workspace-settings.personal', ['tenant' => $tenant->slug])
            ->withFragment('setup-support-confirmation')->with('setup_support_saved', true);
    }

    private function hasWorkspaceAdmin(Tenant $tenant): bool
    {
        return $tenant->users()->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])
            ->where('users.is_active', true)->exists();
    }

    private function canUseAccountHelp(User $user): bool
    {
        // The standard Account Help route checks these roles when addressed by tenant slug.
        return in_array($user->role ?? 'admin', ['admin', 'manager', 'marketing_manager', 'member'], true);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $submittedTenant = $request->input('tenant_id');
        abort_if($request->has('tenant_id') && (! is_scalar($submittedTenant) || (string) $submittedTenant !== (string) $tenant->id), 403);
        app(WorkspaceSettingsService::class)->authorize($tenant, $request->user());

        return $tenant;
    }

    private function home(User $actor, Tenant $tenant): RedirectResponse
    {
        $home = HomeRedirect::pathFor($actor, $tenant);
        $url = str_contains($home, 'tenant=') ? $home : $home.(str_contains($home, '?') ? '&' : '?').http_build_query(['tenant' => $tenant->slug]);

        return redirect()->to($url);
    }
}
