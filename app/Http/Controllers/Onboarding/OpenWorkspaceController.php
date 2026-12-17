<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Middleware\EnforceSelfServiceTrial;
use App\Models\Tenant;
use App\Services\ManagedWebsite\WebsiteInbox;
use App\Services\Navigation\WorkspaceSwitcherPreferences;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class OpenWorkspaceController
{
    public const SECTIONS = ['products', 'collections', 'customers', 'orders', 'inbox'];

    public function __invoke(Request $request): RedirectResponse
    {
        $target = $request->attributes->get('current_tenant');
        abort_unless($target instanceof Tenant && $request->query('tenant_id') === (string) $target->id
            && $request->user()->is_active, 403);
        $section = $request->query('section');
        $route = match (true) {
            $section === 'website' => 'managed-website.index',
            in_array($section, self::SECTIONS, true) => "managed-website.{$section}.index",
            default => 'dashboard',
        };
        if ($route !== 'dashboard' && (! $request->user()->tenants()->whereKey($target->id)
            ->wherePivot('membership_active', true)
            ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'])->exists()
            || (app(SelfServiceTrialService::class)->unpaidTrialForTenant($target) && ! EnforceSelfServiceTrial::allowsReadRoute($route))
            || ! app(TenantModuleAccessResolver::class)->canAccess($target->id, 'managed_website')
            || ($section !== 'website' && ! $target->managedSite)
            || ($section === 'inbox' && ! app(WebsiteInbox::class)->enabled($target)))) {
            $route = 'dashboard';
        }

        if (! $request->prefetch()) {
            app(WorkspaceSwitcherPreferences::class)->recordVisit($request->user(), $target);
        }

        return redirect()->route($route, ['tenant_id' => $target->id])->with('switched_workspace_id', $target->id);
    }
}
