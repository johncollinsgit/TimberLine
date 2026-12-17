<?php

namespace App\Services\Navigation;

use App\Http\Controllers\Onboarding\OpenWorkspaceController;
use App\Http\Middleware\EnforceSelfServiceTrial;
use App\Models\MappingException;
use App\Models\ShopifyImportRun;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\FieldService\FieldWorkspaceActions;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteDomainService;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\Onboarding\FirstLoginWorkspaceProvisioner;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Tenancy\AuthenticatedTenantContextResolver;
use App\Services\Tenancy\TenantBrandProfileService;
use App\Services\Tenancy\TenantExperienceProfileService;
use App\Services\Tenancy\TenantFinancialAccess;
use App\Services\Tenancy\TenantModuleAccessResolver;
use App\Support\Auth\LandlordOperatorAccess;
use App\Support\Birthdays\BirthdaySectionRegistry;
use App\Support\Marketing\MarketingSectionRegistry;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class UnifiedAppNavigationService
{
    public function __construct(
        protected AuthenticatedTenantContextResolver $tenantContextResolver,
        protected TenantExperienceProfileService $experienceProfileService,
        protected TenantModuleAccessResolver $moduleAccessResolver,
        protected TenantHostBuilder $tenantHostBuilder,
        protected ?TenantFinancialAccess $financialAccess = null,
        protected ?TenantBrandProfileService $brandProfileService = null,
        protected ?FieldServiceAccessService $fieldServiceAccess = null,
    ) {}

    /**
     * @return array<string,mixed>
     */
    public function build(Request $request, ?User $user = null): array
    {
        $user ??= $request->user();

        $isLandlordShell = $this->isLandlordShell($request);
        $shell = $isLandlordShell ? $this->buildLandlordShell($request) : $this->buildTenantShell($request, $user);
        $tenant = $shell['tenant'];
        $isOperator = $user && app(LandlordOperatorAccess::class)->allows($user);

        $shell['can_use_account_help'] = ! $isLandlordShell && $tenant && $user && $this->canUseAccountHelp($tenant, $user);
        if (! $shell['can_use_account_help']) {
            $shell['items'] = array_values(array_filter($shell['items'], fn (array $item): bool => $item['key'] !== 'account-help'));
        }

        // Some focused workspaces have their own tenant navigation and no account switcher.
        if (! $isOperator && ! isset($shell['console_switches'])) {
            $shell['console_switches'] = $this->consoleSwitches($user, $tenant, $isLandlordShell, false);
        }

        if (! $isLandlordShell) {
            // Memberships are account navigation. A trial can still leave its own workspace.
            if (! $isOperator && $tenant && $user) {
                $shell['member_workspaces'] = collect($shell['console_switches'] ?? [])
                    ->filter(fn ($entry) => isset($entry['open_workspace']))->values()->all();
                $shell['can_add_store'] = FirstLoginWorkspaceProvisioner::canAddStore($user);
            }
            $shell = $this->trialNavigation($shell, $tenant, $request);
            if ($tenant && $user) {
                $menu = app(BranchMenuPreferences::class);
                $shell['branch_destinations'] = $menu->destinations($shell['items']);
                $shell['items'] = $menu->visible($shell['items'], $user, $tenant);
            }
        }

        if ($isOperator) {
            $shell['console_switches'] = $this->consoleSwitches($user, $tenant, $isLandlordShell, true);
        }

        return $shell;
    }

    private function canUseAccountHelp(Tenant $tenant, User $user): bool
    {
        if ($user->is_active === false || ! Route::has('account-help.index')) {
            return false;
        }

        // The context resolver normally supplies the membership on the tenant.
        $membership = $tenant->pivot ?? $user->tenants()->whereKey($tenant->id)->first()?->pivot;
        if (! $membership?->membership_active) {
            return false;
        }

        // Match the account-help routes and EnsureUserRole's owner aliases,
        // legacy blank role and numeric tenant membership fallback.
        $allowed = ['admin', 'owner', 'tenant_owner', 'manager', 'marketing_manager', 'member'];
        $role = strtolower(trim((string) $user->role));

        return $role === '' || in_array($role, $allowed, true)
            || in_array(strtolower(trim((string) $membership->role)), $allowed, true);
    }

    private function hasWebsiteMembership(Tenant $tenant, User $user): bool
    {
        // Match EnsureManagedWebsiteEditorMembership even for global admins.
        return $user->is_active && $user->tenants()->whereKey($tenant->id)
            ->wherePivot('membership_active', true)
            ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'])
            ->exists();
    }

    protected function buildTenantShell(Request $request, ?User $user): array
    {
        $attributeTenant = $request->attributes->get('current_tenant');
        $tenant = $attributeTenant instanceof Tenant
            ? $attributeTenant
            : ($user ? $this->tenantContextResolver->resolveForRequest($request, $user) : null);
        $tenantId = $tenant ? (int) $tenant->id : null;
        $profile = $this->experienceProfileService->forTenant($tenantId, $user, $tenant);

        if (($profile['workspace_focus'] ?? null) === 'soccer' && $tenant && $user && app(\App\Services\Soccer\SoccerAccess::class)->enabled($tenant)) {
            $shell = app(\App\Services\Soccer\SoccerWorkspaceService::class)->navigation($request, $tenant, $user, $profile);
            if (app(\App\Services\AiBranch\AiBranchAccess::class)->visible($tenant, $user)) {
                $shell['items'][] = ['key' => 'ai-branch', 'icon' => 'sparkles', 'href' => app(\App\Services\AiBranch\AiWorkspacePage::class)->launcherUrl($request, $tenant), 'label' => 'AI Branch', 'current' => $request->routeIs('ai-branch.*')];
            }

            return $shell;
        }

        if (($profile['workspace_focus'] ?? null) === 'website_sales' && $tenant && $user) {
            return $this->buildWebsiteSalesShell($request, $tenant, $user, $profile);
        }

        $isAdmin = $user?->isAdmin() ?? true;
        $isManager = $user?->isManager() ?? false;
        $isPouring = $user?->isPouring() ?? false;
        $canAccessOps = $isAdmin || $isManager
            || ($user instanceof User && $tenant instanceof Tenant && ($this->fieldServiceAccess?->canManageJobs($user, $tenant) ?? false));
        $roleCanAccessMarketing = $user?->canAccessMarketing() ?? false;

        $moduleStates = $tenantId !== null
            ? (array) ($this->moduleAccessResolver->resolveForTenant($tenantId, ['birthdays', 'customers', 'campaigns', 'wishlist', 'reporting', 'rewards', 'reviews', 'field_service', 'fleet_tracking', 'class_scheduling', 'plant_inventory', 'messaging', 'email', 'workflow_automations', 'managed_website', 'accounting_command_center'])['modules'] ?? [])
            : [];
        $fieldServiceEnabled = $this->moduleStateEnabled($moduleStates['field_service'] ?? null);
        $fleetTrackingEnabled = $this->moduleStateEnabled($moduleStates['fleet_tracking'] ?? null);
        $classSchedulingEnabled = $this->moduleStateEnabled($moduleStates['class_scheduling'] ?? null);
        $plantInventoryEnabled = $this->moduleStateEnabled($moduleStates['plant_inventory'] ?? null);
        $customersEnabled = $this->moduleStateEnabled($moduleStates['customers'] ?? null);
        $messagingRelevant = $this->moduleStateRelevant($moduleStates['messaging'] ?? null);
        $emailEnabled = $this->moduleStateEnabled($moduleStates['email'] ?? null);
        $workflowAutomationsEnabled = $this->moduleStateEnabled($moduleStates['workflow_automations'] ?? null);
        $managedWebsiteEnabled = $this->moduleStateEnabled($moduleStates['managed_website'] ?? null);
        $accountingEnabled = $this->moduleStateEnabled($moduleStates['accounting_command_center'] ?? null);
        $isCollinsWorkspace = $tenant instanceof Tenant
            && in_array(strtolower(trim((string) $tenant->slug)), ['collins-electric', 'collins-upstate-electric'], true);
        $marketingHeavyEnabled = collect(['birthdays', 'campaigns', 'wishlist', 'rewards', 'reviews'])
            ->contains(fn (string $key): bool => $this->moduleStateEnabled($moduleStates[$key] ?? null));
        $isFlagshipTenant = $this->isFlagshipTenant($tenant);
        $canAccessMarketing = $roleCanAccessMarketing && (! $fieldServiceEnabled || $marketingHeavyEnabled || $isFlagshipTenant);

        $homeHref = $canAccessOps || $canAccessMarketing
            ? route('dashboard')
            : ($isPouring ? route('pouring.index') : route('wiki.index'));

        $items = [];
        $items[] = ['key' => 'home', 'icon' => 'home', 'href' => $homeHref, 'label' => 'Home', 'current' => request()->routeIs('dashboard')];

        if ($tenant && $user && config('rentals.enabled')) {
            try {
                app(\App\Services\Rentals\RentalAccess::class)->context($tenant, $user);
                $items[] = ['key' => 'property-rentals', 'icon' => 'home', 'href' => route('rentals.index', ['tenant' => $tenant->slug]),
                    'label' => 'Property workspace', 'standalone_app' => true, 'current' => $request->routeIs('rentals.*')];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
            }
        }

        if ($tenant && $user && config('team_work.enabled')) {
            try {
                $teamActor = app(\App\Services\Team\TeamWorkAccess::class)->context($user, $tenant);
                $items[] = ['key' => 'team-work', 'icon' => 'clipboard-document-list', 'href' => route('team.app', ['tenant' => $tenant->slug]),
                    'label' => app(\App\Services\Team\TeamAppPresentation::class)->name($tenant), 'standalone_app' => true, 'current' => request()->routeIs('team.*') && request()->query('app') !== 'events'];
                if (config('team_operations.enabled') && config('team_work.premium_enabled') && Schema::hasTable('team_areas')) {
                    foreach (\App\Models\TeamArea::where(['tenant_id' => $tenant->id, 'profile' => 'events'])->get() as $eventArea) {
                        try {
                            app(\App\Services\Team\Operations\OperationsAccess::class)->area($tenant, $user, $eventArea->id);
                            $items[] = ['key' => 'events-central', 'icon' => 'calendar-days', 'href' => route('team.installed', ['tenant' => $tenant->slug, 'app' => 'events', 'area' => $eventArea->id, 'area_view' => in_array($teamActor['role'], ['owner', 'admin'], true) ? 'performance' : 'events']),
                                'label' => 'Events', 'standalone_app' => true, 'current' => $request->routeIs('team.*') && $request->query('app') === 'events'];
                            break;
                        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                            if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                                throw $exception;
                            }
                        }
                    }
                }
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
            }
        }

        if ($tenant && $user && ($canAccessOps || $roleCanAccessMarketing)
            && $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->exists()
            && $tenant->clientProjects()->where('metadata->checklist_enabled', true)->exists()) {
            $items[] = ['key' => 'project-checklist', 'icon' => 'clipboard-document-check',
                'href' => route('client.projects.checklist', ['tenant' => $tenant->slug]),
                'label' => 'Launch checklist', 'current' => request()->routeIs('client.projects.checklist*')];
        }

        // Enabled branches are collected and rendered together near Settings.
        // Core work remains the first scanning destination in the sidebar.
        $branchChildren = [];
        if ($tenantId !== null && Route::has('subscriptions.workspace.index')
            && app(\App\Services\Subscriptions\SubscriptionAccessService::class)->canManage($tenantId, $user)) {
            $branchChildren[] = ['key' => 'branch-subscriptions', 'icon' => 'arrow-path',
                'href' => route('subscriptions.workspace.index', ['tenant' => $tenantId]), 'label' => 'Subscriptions',
                'current' => $request->routeIs('subscriptions.workspace.*', 'subscriptions.pilot.*', 'subscriptions.recharge.*')];
        }
        if ($emailEnabled && $tenantId !== null && Route::has('mail.index')) {
            $branchChildren[] = ['key' => 'branch-mail', 'icon' => 'envelope', 'href' => route('mail.index'), 'label' => 'Mail', 'current' => request()->routeIs('mail.*')];
        } elseif ($tenantId !== null && $isAdmin && Route::has('mail.setup')) {
            $branchChildren[] = ['key' => 'branch-mail-setup', 'icon' => 'envelope', 'href' => route('mail.setup'), 'label' => 'Set up Mail', 'current' => request()->routeIs('mail.setup*')];
        }
        $nativeStore = $tenant && app(StoreReadiness::class)->isStore($tenant);
        $websiteCommerceRoute = request()->routeIs(
            'managed-website.products.*',
            'managed-website.collections.*',
            'managed-website.customers.*',
            'managed-website.inbox.*',
            'managed-website.store-reviews.*',
            'managed-website.orders.*',
            'managed-website.commerce.*',
            'managed-website.shipments.*'
        );
        if ($managedWebsiteEnabled && $tenant && $user && Route::has('managed-website.index') && $this->hasWebsiteMembership($tenant, $user)) {
            $branchChildren[] = [
                'key' => 'branch-website',
                'icon' => 'globe-alt',
                'href' => route('managed-website.index', ['tenant' => $tenant->id]),
                'label' => 'Website',
                'current' => request()->routeIs('managed-website.*') && ! $websiteCommerceRoute,
            ];
            if (Route::has('managed-website.products.index') && ($site = TenantSite::query()->forTenant($tenant)->first(['id', 'tenant_id', 'settings']))) {
                $storeTools = $nativeStore && ! app(ConnectedWebsiteService::class)->connected($site)
                    ? $this->nativeStoreTools($request, $tenant, $user, $moduleStates) : [];
                foreach (['products' => ['Products', 'shopping-bag'], 'collections' => ['Collections', 'squares-2x2'], 'customers' => ['Customers', 'users'], 'orders' => ['Orders', 'clipboard-document-list']] as $entity => [$label, $icon]) {
                    $active = $request->routeIs('managed-website.'.$entity.'.*') && ! ($entity === 'products' && ($storeTools['wishlist']['current'] ?? false));
                    $storeCustomers = $nativeStore && $entity === 'customers' && $customersEnabled;
                    $branchChildren[] = ['key' => $storeCustomers ? 'branch-store-customers' : 'branch-website-'.$entity, 'icon' => $icon,
                        'href' => route('managed-website.'.$entity.'.index', ['tenant' => $storeCustomers ? $tenant->slug : $tenant->id]), 'label' => $label, 'current' => $active];
                }
                $branchChildren = array_merge($branchChildren, array_values($storeTools));
            }
        }

        if ($canAccessMarketing) {
            $birthdaysRelevant = $tenantId === null
                || $this->moduleStateRelevant($moduleStates['birthdays'] ?? null);

            $marketingChildren = $this->marketingNavigationChildren($tenantId !== null, $birthdaysRelevant, $tenantId !== null && Route::has('customer-loop.index'));
            if ($nativeStore) {
                // Store uses the website inbox, native review moderation and product saves.
                $marketingChildren = array_values(array_filter($marketingChildren, fn ($item) => ! in_array($item['key'], ['messages', 'reviews', 'wishlist'], true)));
            }
            if ($tenantId && app(\App\Services\Marketing\Desk\MarketingDeskAccess::class)->available($tenantId)) {
                array_unshift($marketingChildren, ['key' => 'marketing-desk', 'icon' => 'sparkles', 'label' => 'Marketing desk', 'href' => route('marketing.desk.index'), 'current' => request()->routeIs('marketing.desk.*')]);
            }
            $marketingCurrent = collect($marketingChildren)->contains(
                fn (array $child): bool => (bool) ($child['current'] ?? false)
            );

            $items[] = [
                'key' => 'marketing',
                'icon' => 'users',
                'href' => route('marketing.overview'),
                'label' => 'Marketing',
                'current' => $marketingCurrent,
                'children' => $marketingChildren,
            ];

        }

        if (($canAccessOps || $roleCanAccessMarketing) && $workflowAutomationsEnabled && Route::has('workflows.index')) {
            $branchChildren[] = [
                'key' => 'branch-workflow-automations',
                'icon' => 'bolt',
                'href' => route('workflows.index'),
                'label' => 'Automation studio',
                'current' => request()->routeIs('workflows.*'),
            ];
        }

        if ($canAccessOps) {
            $workItems = [];

            if ($classSchedulingEnabled && Route::has('class-scheduling.index')) {
                $workItems[] = [
                    'key' => 'class-scheduling',
                    'icon' => 'calendar-days',
                    'href' => route('class-scheduling.index'),
                    'label' => $this->isFrontYardFoodsTenant($tenant) ? 'Events & Classes' : 'Classes',
                    'current' => request()->routeIs('class-scheduling.*'),
                    'children' => [
                        ['key' => 'class-scheduling-calendar', 'icon' => 'calendar-days', 'href' => route('class-scheduling.index'), 'label' => 'Calendar', 'current' => request()->routeIs('class-scheduling.index')],
                        ['key' => 'class-scheduling-settings', 'icon' => 'cog-6-tooth', 'href' => route('class-scheduling.index').'#class-settings', 'label' => $this->isFrontYardFoodsTenant($tenant) ? 'Signup & publishing' : 'Signup settings', 'current' => false],
                    ],
                ];
            }

            if ($plantInventoryEnabled && Route::has('plant-inventory.index')) {
                $workItems[] = [
                    'key' => 'plant-inventory',
                    'icon' => 'archive-box',
                    'href' => route('plant-inventory.index'),
                    'label' => 'Plant Inventory',
                    'current' => request()->routeIs('plant-inventory.*'),
                ];
            }

            if ($fieldServiceEnabled && Route::has('field-service.index')) {
                $fieldServiceChildren = [
                    ['key' => 'field-service-jobs', 'icon' => 'briefcase', 'href' => route('field-service.index'), 'label' => 'Jobs', 'current' => request()->routeIs('field-service.index', 'field-service.jobs.*', 'field-service.work-candidates.*')],
                    ['key' => 'field-service-materials', 'icon' => 'archive-box', 'href' => route('field-service.resources').'#inventory', 'label' => 'Inventory', 'current' => false],
                    ['key' => 'field-service-vehicles', 'icon' => 'truck', 'href' => route('field-service.resources').'#vans', 'label' => 'Work vans', 'current' => false],
                ];
                if ($fleetTrackingEnabled && Route::has('field-service.fleet-tracking.index')) {
                    $fieldServiceChildren[] = ['key' => 'field-service-fleet-tracker', 'icon' => 'map-pin', 'href' => route('field-service.fleet-tracking.index'), 'label' => 'Fleet Tracker', 'current' => request()->routeIs('field-service.fleet-tracking.*')];
                }

                $workItems[] = [
                    'key' => 'field-service',
                    'icon' => 'briefcase',
                    'href' => route('field-service.index'),
                    'label' => 'Work',
                    'current' => request()->routeIs('field-service.*'),
                    'children' => $fieldServiceChildren,
                ];
            }

            if ($customersEnabled && Route::has('customers.directory')) {
                $workItems[] = [
                    'key' => 'customers',
                    'icon' => 'users',
                    'href' => route('customers.directory'),
                    'label' => 'Customers',
                    'current' => request()->routeIs('customers.directory', 'customers.profile', 'customers.square.*'),
                ];
            }

            if ($user && config('trajectory.enabled') && app(\App\Services\Trajectory\FinanceAccess::class)->spaces($user)->isNotEmpty()) {
                $workItems[] = ['key' => 'trajectory', 'icon' => 'chart-bar', 'href' => route('trajectory.index'), 'label' => 'Trajectory', 'current' => request()->routeIs('trajectory.*')];
            }

            if (! $isCollinsWorkspace && $accountingEnabled && $tenant && $user && $this->financialAccess()->allows($user, $tenant) && Route::has('accounting.index')) {
                $workItems[] = [
                    'key' => 'accounting-command-center',
                    'icon' => 'chart-bar',
                    'href' => route('accounting.index', ['tenant' => $tenant->slug]),
                    'label' => 'Accounting',
                    'current' => request()->routeIs('accounting.*'),
                ];
            }

            if ($isFlagshipTenant) {
                $productionChildren = [
                    ['key' => 'retail-plan', 'icon' => 'clipboard-document', 'href' => route('retail.plan'), 'label' => 'Pour Lists', 'current' => request()->routeIs('retail.plan')],
                    ['key' => 'events', 'icon' => 'calendar-days', 'href' => route('events.index'), 'label' => 'Events', 'current' => request()->routeIs('events.*')],
                    ['key' => 'shipping', 'icon' => 'truck', 'href' => route('shipping.orders'), 'label' => 'Shipping', 'current' => request()->routeIs('shipping.*')],
                    ['key' => 'pouring', 'icon' => 'beaker', 'href' => route('pouring.index'), 'label' => 'Pouring', 'current' => request()->routeIs('pouring.*')],
                    ['key' => 'markets', 'icon' => 'shopping-bag', 'href' => route('markets.browser.index'), 'label' => 'Markets', 'current' => request()->routeIs('markets.browser.*')],
                    ['key' => 'inventory', 'icon' => 'archive-box', 'href' => route('inventory.index'), 'label' => 'Inventory', 'current' => request()->routeIs('inventory.*')],
                ];
                $productionCurrent = collect($productionChildren)->contains(
                    fn (array $child): bool => (bool) ($child['current'] ?? false)
                );

                $workItems[] = ['key' => 'production', 'icon' => 'briefcase', 'href' => route('retail.plan'), 'label' => 'Work', 'current' => $productionCurrent, 'children' => $productionChildren];
                $workItems[] = ['key' => 'analytics', 'icon' => 'chart-bar', 'href' => route('analytics.index'), 'label' => 'Reports', 'current' => request()->routeIs('analytics.*')];
            }

            $opsItems = $workItems;

            if ($this->isFrontYardFoodsTenant($tenant)) {
                if ($messagingRelevant && Route::has('marketing.messages')) {
                    $opsItems[] = [
                        'key' => 'front-yard-messaging',
                        'icon' => 'chat-bubble-left-right',
                        'href' => route('marketing.messages'),
                        'label' => 'Messaging · pending',
                        'current' => request()->routeIs('marketing.messages*'),
                    ];
                }
            }

            $prioritizeGrowth = in_array($profile['use_case_profile'] ?? 'ops', ['marketing', 'crm', 'hybrid'], true);
            $primaryItemCount = 1;
            $items = $prioritizeGrowth
                ? array_merge($items, $opsItems)
                : array_merge(array_slice($items, 0, $primaryItemCount), $opsItems, array_slice($items, $primaryItemCount));
        } elseif ($isPouring) {
            $items[] = ['key' => 'pouring', 'icon' => 'beaker', 'href' => route('pouring.index'), 'label' => 'Pouring', 'current' => request()->routeIs('pouring.*')];
        }

        if ($tenantId !== null && Route::has('marketing.modules')) {
            $branchChildren[] = [
                'key' => 'branches-browse',
                'icon' => 'squares-plus',
                'href' => route('marketing.modules'),
                'label' => 'Browse branches',
                'current' => request()->routeIs('marketing.modules*'),
            ];
            $branchCurrent = collect($branchChildren)->contains(fn (array $item): bool => (bool) ($item['current'] ?? false));
            $items[] = [
                'key' => 'branches',
                'icon' => 'squares-2x2',
                'href' => route('marketing.modules'),
                'label' => 'Branches',
                'current' => $branchCurrent,
                'children' => $branchChildren,
            ];
        }

        if ($tenant && $user) {
            $items[] = ['key' => 'workspace-settings', 'icon' => 'cog-6-tooth', 'href' => route('workspace-settings.index', ['tenant' => $tenant->slug]), 'label' => 'Settings', 'current' => request()->routeIs('workspace-settings.*')];
        }
        if ($canAccessOps) {
            $items[] = ['key' => 'administration', 'icon' => 'adjustments-horizontal', 'href' => route('admin.index'), 'label' => 'Administration', 'current' => request()->routeIs('admin.*')];
            if ($tenantId !== null && Route::has('agreements.index')) {
                $items[] = ['key' => 'user-agreements', 'icon' => 'document-check', 'href' => route('agreements.index', ['tenant' => $tenant?->slug]), 'label' => 'User Agreements', 'current' => request()->routeIs('agreements.*')];
            }
        }

        if ($tenantId !== null && Route::has('account-help.index')) {
            $items[] = ['key' => 'account-help', 'icon' => 'lifebuoy', 'href' => route('account-help.index', ['tenant' => $tenantId], absolute: false), 'label' => 'Account Help', 'current' => request()->routeIs('account-help.*')];
        }

        if ($user && app(\App\Services\AiBranch\AiBranchAccess::class)->visible($tenant, $user)) {
            $items[] = ['key' => 'ai-branch', 'icon' => 'sparkles', 'href' => app(\App\Services\AiBranch\AiWorkspacePage::class)->launcherUrl($request, $tenant), 'label' => 'AI Branch', 'current' => request()->routeIs('ai-branch.*')];
        }

        if ($tenant && $user && app(\App\Services\Billing\TenantPaymentSetupAccess::class)->enabledForSetup($tenant)
            && app(\App\Services\Billing\TenantPaymentSetupAccess::class)->allows($tenant, $user)) {
            $items[] = ['key' => 'payments', 'icon' => 'credit-card', 'href' => route('tenant-payments.index', ['tenant' => $tenant->slug]), 'label' => 'Payments', 'current' => request()->routeIs('tenant-payments.*')];
        }
        if ($tenant && app(\App\Services\ManagedWebsite\ShopPayWalletConnectionService::class)->setupVisibleFor($tenant, $user)) {
            $items[] = ['key' => 'shop-pay', 'icon' => 'credit-card', 'href' => route('tenant-payments.shop-pay.index', ['tenant' => $tenant->slug]), 'label' => 'Shop Pay', 'current' => request()->routeIs('tenant-payments.shop-pay.*')];
        }

        $items = $this->normalizeNavigationItems($items);

        $prefs = is_array($user?->ui_preferences ?? null) ? $user->ui_preferences : [];
        $preferredSidebarOrder = is_array($prefs['sidebar_order'] ?? null) ? $prefs['sidebar_order'] : [];
        $items = $this->orderedItems($items, $preferredSidebarOrder);
        $items = $this->pinTenantSettingsLast($items);

        $canCustomizeWorkspace = $this->brandProfileService()->userCanCustomize($user, $tenant);
        $adminSubItems = $canAccessOps ? $this->adminSubItems($isAdmin, $tenant, $canCustomizeWorkspace) : [];
        $marketingSubGroups = $canAccessMarketing ? $this->marketingSubGroups() : [];
        $birthdaySubGroups = $canAccessMarketing ? $this->birthdaySubGroups() : [];

        return [
            'tenant' => $tenant,
            'tenant_id' => $tenantId,
            'experience_profile' => $profile,
            'items' => $items,
            'admin_sub_items' => $adminSubItems,
            'marketing_sub_groups' => $marketingSubGroups,
            'birthday_sub_groups' => $birthdaySubGroups,
            'wiki_sections' => $this->wikiSections($tenant),
            'quick_actions' => $this->quickActions($profile, $canAccessOps, $canAccessMarketing, $tenantId, $fieldServiceEnabled, $tenant, $user),
            'ops_attention' => $canAccessOps ? $this->opsAttention($tenantId) : ['unresolved_exceptions' => 0, 'latest_run' => null],
            'current_console' => $this->currentConsolePayload($tenant, $profile),
            'shell_context' => 'tenant',
        ];
    }

    /** Resolve a trial destination using the server read policy without dispatching it. */
    public function trialReadHref(string $href, Tenant $tenant, Request $request): ?string
    {
        $parts = parse_url($href);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? 'https', ['http', 'https'], true)
            || (isset($parts['host']) && ! in_array(strtolower($parts['host']), [strtolower($request->getHost()), strtolower((string) $this->tenantHostBuilder->canonicalLandlordHost())], true))) {
            return null;
        }
        if (($parts['path'] ?? '') === '') {
            return null;
        }
        try {
            $url = isset($parts['host']) ? $href : $request->getSchemeAndHttpHost().'/'.ltrim($href, '/');
            $name = (string) Route::getRoutes()->match(Request::create($url, 'GET'))->getName();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return null;
        }
        // Home redirects to the guide; the local Customers page is the
        // admitted alternative to the broader customer-directory surface.
        $target = match ($name) {
            'dashboard' => 'workspace.guide',
            'customers.directory' => 'marketing.customers',
            default => $name,
        };

        if (! EnforceSelfServiceTrial::allowsReadRoute($target)) {
            return null;
        }

        return $target === $name ? $href : route($target, ['tenant' => $tenant->slug]);
    }

    /** Keep trial links aligned with the same read admission as the server. */
    protected function trialNavigation(array $shell, ?Tenant $tenant, Request $request): array
    {
        if (! $tenant || ! app(SelfServiceTrialService::class)->unpaidTrialForTenant($tenant)) {
            return $shell;
        }

        $allowedHref = fn (string $href): ?string => $this->trialReadHref($href, $tenant, $request);
        $filter = function (array $items) use (&$filter, $allowedHref): array {
            $kept = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $firstChildHref = null;
                foreach (['children', 'items'] as $key) {
                    if (isset($item[$key]) && is_array($item[$key])) {
                        $item[$key] = $filter($item[$key]);
                        $firstChildHref ??= $item[$key][0]['href'] ?? null;
                    }
                }
                $href = is_string($item['href'] ?? null) ? $allowedHref($item['href']) : null;
                if ($href !== null || $firstChildHref !== null) {
                    $item['href'] = $href ?? $firstChildHref;
                    $kept[] = $item;
                }
            }

            return $kept;
        };
        foreach (['items', 'admin_sub_items', 'marketing_sub_groups', 'birthday_sub_groups', 'wiki_sections', 'quick_actions', 'console_switches'] as $key) {
            $shell[$key] = $filter((array) ($shell[$key] ?? []));
        }
        $converted = app(SelfServiceTrialService::class)->status($tenant)['state'] === 'converted';
        $shell['items'][] = ['key' => 'trial-plan', 'label' => $converted ? 'Manage billing' : 'Activate plan', 'icon' => 'credit-card',
            'href' => route('self-service.purchase', ['tenant' => $tenant->slug]), 'current' => $request->routeIs('self-service.purchase')];

        return $shell;
    }

    protected function buildWebsiteSalesShell(Request $request, Tenant $tenant, User $user, array $profile): array
    {
        $items = [];
        $add = function (string $key, string $label, string $route, string $icon) use (&$items, $tenant, $request): void {
            $items[] = ['key' => $key, 'label' => $label, 'icon' => $icon,
                'href' => route($route, ['tenant' => $tenant->slug]), 'current' => $request->routeIs($route)];
        };
        $canWork = $this->hasWebsiteMembership($tenant, $user)
            && ($user->isAdmin() || $user->isManager() || $user->canAccessMarketing() || \App\Support\Auth\HomeRedirect::isPlatformOperator($user));
        if ($canWork) {
            $add('home', 'Home', 'dashboard', 'home');
            if ($tenant->clientProjects()->where('metadata->checklist_enabled', true)->exists()) {
                $add('project-checklist', 'Launch checklist', 'client.projects.checklist', 'clipboard-document-check');
            }
            if ($this->moduleAccessResolver->canAccess((int) $tenant->id, 'managed_website')) {
                $add('website', 'Website', 'managed-website.index', 'globe-alt');
                if (TenantSite::query()->forTenant($tenant)->exists()) {
                    $add('website-products', 'Products', 'managed-website.products.index', 'shopping-bag');
                    $add('website-collections', 'Collections', 'managed-website.collections.index', 'squares-2x2');
                    $add('website-customers', 'Customers', 'managed-website.customers.index', 'users');
                    $add('website-orders', 'Orders', 'managed-website.orders.index', 'clipboard-document-list');
                }
                $add('website-leads', 'Inquiries', 'managed-website.leads.index', 'inbox');
                $add('sales-channels', 'Sales channels', 'sales-channels.index', 'chart-bar');
            }
            $add('user-agreements', 'User Agreements', 'agreements.index', 'document-check');
        }
        if (app(\App\Services\AiBranch\AiBranchAccess::class)->visible($tenant, $user)) {
            $items[] = ['key' => 'ai-branch', 'icon' => 'sparkles', 'href' => app(\App\Services\AiBranch\AiWorkspacePage::class)->launcherUrl($request, $tenant), 'label' => 'AI Branch', 'current' => $request->routeIs('ai-branch.*')];
        }
        if (Route::has('subscriptions.workspace.index')
            && app(\App\Services\Subscriptions\SubscriptionAccessService::class)->canManage((int) $tenant->id, $user)) {
            $add('subscriptions', 'Subscriptions', 'subscriptions.workspace.index', 'arrow-path');
        }
        if (app(\App\Services\Billing\TenantPaymentSetupAccess::class)->enabledForSetup($tenant)
            && app(\App\Services\Billing\TenantPaymentSetupAccess::class)->allows($tenant, $user)) {
            $add('payments', 'Payments', 'tenant-payments.index', 'credit-card');
        }
        if (app(\App\Services\ManagedWebsite\ShopPayWalletConnectionService::class)->setupVisibleFor($tenant, $user)) {
            $add('shop-pay', 'Shop Pay', 'tenant-payments.shop-pay.index', 'credit-card');
        }
        $items[] = ['key' => 'account-help', 'icon' => 'lifebuoy', 'href' => route('account-help.index', ['tenant' => $tenant->id], absolute: false), 'label' => 'Account Help', 'current' => $request->routeIs('account-help.*')];
        $add('workspace-settings', 'Settings', 'workspace-settings.index', 'cog-6-tooth');
        $quickActions = array_map(fn (array $item): array => [
            'label' => $item['label'], 'description' => 'Open '.$item['label'].'.', 'href' => $item['href'],
        ], array_values(array_filter($items, fn (array $item): bool => in_array($item['key'], ['project-checklist', 'website', 'website-products'], true))));

        return [
            'tenant' => $tenant, 'tenant_id' => $tenant->id, 'experience_profile' => $profile,
            'items' => $this->normalizeNavigationItems($items), 'admin_sub_items' => [],
            'marketing_sub_groups' => [], 'birthday_sub_groups' => [], 'wiki_sections' => [],
            'quick_actions' => $quickActions, 'ops_attention' => ['unresolved_exceptions' => 0, 'latest_run' => null],
            'current_console' => $this->currentConsolePayload($tenant, $profile),
            'shell_context' => 'tenant',
        ];
    }

    protected function financialAccess(): TenantFinancialAccess
    {
        return $this->financialAccess ??= app(TenantFinancialAccess::class);
    }

    /**
     * @return array<string,mixed>
     */
    protected function buildLandlordShell(Request $request): array
    {
        $homeItem = ['key' => 'home', 'icon' => 'home', 'href' => route('landlord.dashboard'), 'label' => 'Home', 'current' => $request->routeIs('landlord.dashboard')];

        $landlordItems = [
            ['key' => 'workspace-transactions', 'icon' => 'arrows-right-left', 'href' => route('landlord.transactions.index'), 'label' => 'Transactions', 'current' => $request->routeIs('landlord.transactions.*')],
            ['key' => 'access-requests', 'icon' => 'inbox', 'href' => route('landlord.onboarding.intake'), 'label' => 'Access Requests', 'current' => $request->routeIs('landlord.onboarding.intake')],
            ['key' => 'setup-reviews', 'icon' => 'clipboard-document-check', 'href' => route('landlord.onboarding.journey'), 'label' => 'Setup Reviews', 'current' => $request->routeIs('landlord.onboarding.journey') || $request->routeIs('landlord.onboarding.wizard')],
            ['key' => 'branches', 'icon' => 'squares-2x2', 'href' => route('landlord.branches.index'), 'label' => 'Branches', 'current' => $request->routeIs('landlord.branches.*')],
            ['key' => 'features', 'icon' => 'squares-plus', 'href' => route('landlord.commercial.index'), 'label' => 'Features', 'current' => $request->routeIs('landlord.commercial.*')],
            ['key' => 'custom-requests', 'icon' => 'chat-bubble-left-right', 'href' => route('landlord.custom-module-requests.index'), 'label' => 'Custom Requests', 'current' => $request->routeIs('landlord.custom-module-requests.*')],
            ['key' => 'tickets', 'icon' => 'lifebuoy', 'href' => route('landlord.support-tickets.index'), 'label' => 'Tickets', 'current' => $request->routeIs('landlord.support-tickets.*')],
            ['key' => 'plan-billing-readiness', 'icon' => 'credit-card', 'href' => route('landlord.commercial-intent.index'), 'label' => 'Plan / Billing Readiness', 'current' => $request->routeIs('landlord.commercial-intent.*')],
            ['key' => 'invoices', 'icon' => 'document-text', 'href' => route('landlord.invoices.index'), 'label' => 'Invoices', 'current' => $request->routeIs('landlord.invoices.*')],
            ['key' => 'agreements', 'icon' => 'document-check', 'href' => route('landlord.agreements.index'), 'label' => 'Agreements', 'current' => $request->routeIs('landlord.agreements.*')],
            ['key' => 'shopify-readiness', 'icon' => 'shopping-bag', 'href' => route('landlord.readiness').'#shopify-app-readiness', 'label' => 'Shopify Readiness', 'current' => false],
            ['key' => 'system-readiness', 'icon' => 'shield-check', 'href' => route('landlord.readiness'), 'label' => 'System Readiness', 'current' => $request->routeIs('landlord.readiness')],
            ['key' => 'developer', 'icon' => 'command-line', 'href' => route('landlord.developer'), 'label' => 'Developer', 'current' => $request->routeIs('landlord.developer')],
            ['key' => 'settings', 'icon' => 'cog-6-tooth', 'href' => route('landlord.dashboard'), 'label' => 'Settings', 'current' => false],
        ];
        // Operator work follows the same scanning order as tenant work:
        // live work first, branch/configuration tools next, settings last.
        // Do not alphabetize this list; it makes urgent setup work harder to find.
        $destinations = collect($landlordItems)->keyBy('key');
        $group = static function (string $key, string $label, string $icon, array $children): array {
            return ['key' => $key, 'label' => $label, 'icon' => $icon,
                'href' => $children[0]['href'],
                'current' => collect($children)->contains(fn (array $child): bool => (bool) ($child['current'] ?? false)),
                'children' => $children];
        };
        $items = [$homeItem,
            $group('clients', 'Clients', 'building-office-2', [
                ['key' => 'launch-partners', 'icon' => 'user-group', 'label' => 'Launch partners', 'href' => route('landlord.onboarding.prospects.index'), 'current' => $request->routeIs('landlord.onboarding.prospects.*')],
                $destinations['access-requests'], $destinations['setup-reviews'],
            ]),
            $group('money', 'Money', 'credit-card', [
                $destinations['invoices'], $destinations['agreements'],
                $destinations['workspace-transactions'], $destinations['plan-billing-readiness'],
            ]),
            $group('support', 'Support', 'lifebuoy', [
                $destinations['tickets'], $destinations['custom-requests'],
                ['key' => 'service-inquiries', 'icon' => 'chat-bubble-left-right', 'label' => 'Service inquiries', 'href' => route('landlord.service-inquiries.index'), 'current' => $request->routeIs('landlord.service-inquiries.*')],
            ]),
            $group('platform', 'Platform', 'cog-6-tooth', [
                $destinations['branches'], $destinations['features'],
                $destinations['system-readiness'], $destinations['developer'],
            ]),
        ];

        return [
            'tenant' => null,
            'tenant_id' => null,
            'experience_profile' => [
                'tenant_name' => 'Everbranch Admin',
                'account_mode' => 'landlord',
                'channel_type' => 'operator',
                'use_case_profile' => 'admin',
                'workspace' => [
                    'label' => 'Everbranch Admin',
                    'subtitle' => 'Operator controls for workspaces, setup, readiness, and safe launch decisions.',
                    'command_placeholder' => 'Search or ask what you want to do...',
                ],
            ],
            'items' => $this->orderedItems($this->normalizeNavigationItems($items), []),
            'admin_sub_items' => [],
            'marketing_sub_groups' => [],
            'birthday_sub_groups' => [],
            'wiki_sections' => [],
            'quick_actions' => [
                [
                    'label' => 'Create workspace',
                    'description' => 'Start a safe setup plan without billing or module activation.',
                    'href' => route('landlord.tenants.create'),
                ],
                [
                    'label' => 'Review setup',
                    'description' => 'Check intake, next steps, and readiness blockers.',
                    'href' => route('landlord.onboarding.journey'),
                ],
            ],
            'ops_attention' => ['unresolved_exceptions' => 0, 'latest_run' => null],
            'current_console' => [
                'label' => 'Everbranch Admin',
                'descriptor' => 'Operator console',
            ],
            'shell_context' => 'landlord',
        ];

    }

    /**
     * @param  array<string,mixed>  $profile
     * @return array{label:string,descriptor:string}
     */
    protected function currentConsolePayload(?Tenant $tenant, array $profile): array
    {
        $label = $tenant instanceof Tenant
            ? trim((string) $tenant->name)
            : trim((string) ($profile['tenant_name'] ?? 'Workspace'));

        if ($label === '') {
            $label = trim((string) data_get($profile, 'workspace.label', 'Workspace'));
        }

        return [
            'label' => $label !== '' ? $label : 'Workspace',
            'descriptor' => 'Tenant console',
        ];
    }

    /**
     * @return array<int,array{key:string,label:string,descriptor:string,href:string,active:bool}>
     */
    protected function consoleSwitches(?User $user, ?Tenant $currentTenant, bool $isLandlordShell, bool $isOperator): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $switches = [];

        if ($isOperator || $this->canAccessLandlordConsole($user)) {
            $switches[] = [
                'key' => 'landlord',
                'label' => 'Everbranch Admin',
                'descriptor' => 'Operator console',
                'href' => $this->landlordHref('landlord.dashboard'),
                'active' => $isLandlordShell,
            ];
        }

        if ($isOperator) {
            $switches[] = [
                'key' => 'workspace-directory', 'label' => 'All workspaces', 'descriptor' => 'Workspace directory',
                'href' => $this->landlordHref('landlord.tenants.index'), 'active' => false,
            ];
        }

        array_push($switches, ...$this->tenantConsoleSwitches($user, $currentTenant, $isOperator));

        $marketplacePreview = app(\App\Services\Marketplace\MarketplaceAccountPreview::class);
        if ($marketplacePreview->allows($user)) {
            $switches[] = [
                'key' => 'marketplace-preview',
                'label' => 'Markets & Makers',
                'descriptor' => 'Private account preview',
                'group' => $isOperator ? 'Other consoles' : 'Switch Console',
                'href' => $marketplacePreview->url(),
                'active' => request()->routeIs('marketplace.preview'),
            ];
        }

        return collect($switches)
            ->unique('key')
            ->values()
            ->all();
    }

    protected function tenantConsoleSwitches(User $user, ?Tenant $currentTenant, bool $isOperator): array
    {
        $memberships = $user->tenants()->wherePivot('membership_active', true);
        $groups = [];
        if ($isOperator) {
            $preferences = app(WorkspaceSwitcherPreferences::class);
            $recent = $preferences->recentIds($user);
            // The middleware persists this visit after a successful response. Reflect it on this page, too.
            if ($currentTenant) {
                array_unshift($recent, (int) $currentTenant->id);
            }
            $groups = array_fill_keys($preferences->pinnedIds($user), 'Pinned') + array_fill_keys($recent, 'Recent');
            if ($groups === []) {
                return [];
            }
            $memberships->whereIntegerInRaw('tenants.id', array_keys($groups));
        } else {
            $memberships->with('managedSite.domains:id,tenant_site_id,hostname,status,is_primary');
        }

        $tenants = $memberships
            ->with(['setupStatus:id,tenant_id,landlord_review_status', 'managedSite:id,tenant_id,status,public_enabled,subdomain'])
            ->orderBy('tenants.name')
            ->get(['tenants.id', 'tenants.name', 'tenants.slug'])
            ->keyBy('id');
        if ($isOperator) {
            $groups = array_intersect_key($groups, $tenants->all());
            $groups = array_slice($groups, 0, 5, true);
        } else {
            $recent = app(WorkspaceSwitcherPreferences::class)->recentIds($user);
            $groups = array_fill_keys(array_intersect($recent, $tenants->modelKeys()), 'Recent')
                + array_fill_keys($tenants->modelKeys(), 'Switch Console');
        }

        $consoleUrl = app(WorkspaceConsoleUrl::class);
        $section = request()->routeIs('managed-website.*') ? 'website' : null;
        foreach (OpenWorkspaceController::SECTIONS as $key) {
            if (request()->routeIs("managed-website.{$key}.*")) {
                $section = $key;
                break;
            }
        }
        $switches = [];
        foreach ($groups as $id => $group) {
            $tenant = $tenants->get($id);
            $switches[] = [
                'key' => 'tenant-'.$tenant->id,
                'label' => trim((string) $tenant->name) !== '' ? trim((string) $tenant->name) : 'Workspace',
                'descriptor' => 'Tenant console',
                'group' => $group,
                'photo' => \App\Support\Tenancy\WorkspacePhoto::path((string) $tenant->slug),
                'manage' => $isOperator ? $consoleUrl->manage($tenant) : null,
                'help' => $isOperator && $this->canUseAccountHelp($tenant, $user)
                    ? route('account-help.index', ['tenant' => $tenant->id], absolute: false) : null,
                'href' => $consoleUrl->forTenant($tenant),
                ...($isOperator ? [] : [
                    'open_workspace' => $consoleUrl->open($tenant, $section),
                    'address' => $tenant->managedSite
                        ? parse_url(app(ManagedWebsiteDomainService::class)->publicUrl($tenant->managedSite), PHP_URL_HOST)
                        : $this->tenantHostBuilder->hostForSlug($tenant->slug),
                    'published' => $tenant->managedSite?->status === 'published' && $tenant->managedSite->public_enabled,
                ]),
                'active' => $currentTenant && (int) $currentTenant->id === (int) $tenant->id,
            ];
        }

        return $switches;
    }

    protected function canAccessLandlordConsole(User $user): bool
    {
        return Gate::forUser($user)->allows('manage-landlord-commercial');
    }

    protected function landlordHref(string $route): string
    {
        $path = route($route, absolute: false);

        return $this->tenantHostBuilder->canonicalLandlordUrlForPath($path) ?? $path;
    }

    /**
     * @param  array<int,array<string,mixed>>  $items
     * @param  array<int,mixed>  $preferredOrder
     * @return array<int,array<string,mixed>>
     */
    protected function orderedItems(array $items, array $preferredOrder): array
    {
        $itemsByKey = collect($items)
            ->mapWithKeys(function (array $item): array {
                $key = $this->normalizeSidebarOrderKey((string) ($item['key'] ?? ''));
                if ($key === '') {
                    return [];
                }

                return [$key => $item];
            });
        $orderedKeys = [];

        foreach ($preferredOrder as $key) {
            if (! is_string($key)) {
                continue;
            }

            $normalizedKey = $this->normalizeSidebarOrderKey($key);
            if ($normalizedKey !== '' && $itemsByKey->has($normalizedKey) && ! in_array($normalizedKey, $orderedKeys, true)) {
                $orderedKeys[] = $normalizedKey;
            }
        }

        foreach ($items as $item) {
            $normalizedKey = $this->normalizeSidebarOrderKey((string) ($item['key'] ?? ''));
            if ($normalizedKey !== '' && ! in_array($normalizedKey, $orderedKeys, true)) {
                $orderedKeys[] = $normalizedKey;
            }
        }

        if (($homeIndex = array_search('home', $orderedKeys, true)) !== false) {
            unset($orderedKeys[$homeIndex]);
            array_unshift($orderedKeys, 'home');
            $orderedKeys = array_values($orderedKeys);
        }

        return collect($orderedKeys)
            ->map(fn (string $key): ?array => $itemsByKey->get($key))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int,array<string,mixed>>  $items
     * @return array<int,array<string,mixed>>
     */
    protected function normalizeNavigationItems(array $items): array
    {
        return collect($items)
            ->map(function (array $item): array {
                $children = collect((array) ($item['children'] ?? []))
                    ->filter(fn (mixed $child): bool => is_array($child))
                    ->map(function (array $child): array {
                        unset($child['children']);

                        return $child;
                    })
                    ->values()
                    ->all();

                if ($children === []) {
                    unset($item['children']);
                } else {
                    $item['children'] = $children;
                }

                return $item;
            })
            ->values()
            ->all();
    }

    /**
     * Workspace Guide is rendered after these items by the tenant shell. Keep
     * Settings immediately above it while preserving the preferred order of
     * every other tenant navigation item.
     *
     * @param  array<int,array<string,mixed>>  $items
     * @return array<int,array<string,mixed>>
     */
    protected function pinTenantSettingsLast(array $items): array
    {
        $settings = collect($items)->first(fn (array $item): bool => (string) ($item['key'] ?? '') === 'workspace-settings')
            ?? collect($items)->first(fn (array $item): bool => (string) ($item['key'] ?? '') === 'administration');

        if (! is_array($settings)) {
            return $items;
        }

        return collect($items)
            ->reject(fn (array $item): bool => (string) ($item['key'] ?? '') === (string) $settings['key'])
            ->push($settings)
            ->values()
            ->all();
    }

    /** @param array<int,array<string,mixed>> $items @return array<int,array<string,mixed>> */
    protected function pinWebsiteProductsBelowWebsite(array $items): array
    {
        $products = collect($items)->first(fn (array $item): bool => (string) ($item['key'] ?? '') === 'website-products');
        if (! is_array($products)) {
            return $items;
        }

        $withoutProducts = collect($items)->reject(fn (array $item): bool => (string) ($item['key'] ?? '') === 'website-products')->values()->all();
        $websiteIndex = collect($withoutProducts)->search(fn (array $item): bool => (string) ($item['key'] ?? '') === 'managed-website');
        if ($websiteIndex === false) {
            return $items;
        }
        array_splice($withoutProducts, ((int) $websiteIndex) + 1, 0, [$products]);

        return $withoutProducts;
    }

    protected function normalizeSidebarOrderKey(string $key): string
    {
        $normalized = strtolower(trim($key));
        if ($normalized === '') {
            return '';
        }

        $legacyMap = [
            'operations' => 'production',
            'shipping-room' => 'production',
            'pouring-room' => 'production',
            'retail-plan' => 'production',
            'pour-lists' => 'production',
            'events' => 'production',
            'markets' => 'production',
            'inventory' => 'production',
        ];

        return $legacyMap[$normalized] ?? $normalized;
    }

    protected function brandProfileService(): TenantBrandProfileService
    {
        return $this->brandProfileService ??= app(TenantBrandProfileService::class);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function adminSubItems(bool $isAdmin, ?Tenant $tenant = null, bool $canCustomizeWorkspace = false): array
    {
        $adminActive = request()->routeIs('admin.*', 'tenant.brand.*') || request()->is('admin*');
        $adminTab = is_string(request()->query('tab')) ? (string) request()->query('tab') : '';

        if (! $this->isFlagshipTenant($tenant)) {
            $items = $isAdmin ? [[
                'key' => 'users',
                'label' => 'Team Access',
                'href' => route('admin.users'),
                'current' => request()->routeIs('admin.users') || ($adminActive && $adminTab === 'users'),
            ]] : [];

            if ($canCustomizeWorkspace && Route::has('tenant.brand.edit')) {
                $items[] = [
                    'key' => 'customize-workspace',
                    'label' => 'Customize workspace',
                    'href' => route('tenant.brand.edit'),
                    'current' => request()->routeIs('tenant.brand.*'),
                ];
            }

            return $items;
        }

        $items = [
            [
                'key' => 'master-data',
                'label' => 'Data Manager',
                'href' => route('admin.index', ['tab' => 'master-data', 'resource' => (string) request()->query('resource', 'scents') ?: 'scents']),
                'current' => $adminActive && $adminTab === 'master-data',
            ],
            ...($isAdmin ? [[
                'key' => 'users',
                'label' => 'Team Access',
                'href' => route('admin.users'),
                'current' => request()->routeIs('admin.users') || ($adminActive && $adminTab === 'users'),
            ]] : []),
            [
                'key' => 'imports',
                'label' => 'Import Issues',
                'href' => route('admin.index', ['tab' => 'imports']),
                'current' => $adminActive && $adminTab === 'imports',
            ],
            [
                'key' => 'scent-intake',
                'label' => 'New Scent Requests',
                'href' => route('admin.index', ['tab' => 'scent-intake']),
                'current' => $adminActive && $adminTab === 'scent-intake',
            ],
            [
                'key' => 'catalog',
                'label' => 'Product Catalog',
                'href' => route('admin.index', ['tab' => 'catalog']),
                'current' => $adminActive && $adminTab === 'catalog',
            ],
        ];

        if ($canCustomizeWorkspace && Route::has('tenant.brand.edit')) {
            $items[] = [
                'key' => 'customize-workspace',
                'label' => 'Customize workspace',
                'href' => route('tenant.brand.edit'),
                'current' => request()->routeIs('tenant.brand.*'),
            ];
        }

        return $items;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function marketingSubGroups(): array
    {
        $items = collect(MarketingSectionRegistry::sections())
            ->except('orders')
            ->map(function (array $section, string $key): array {
                return [
                    'key' => $key,
                    'label' => $section['label'],
                    'href' => route($section['route']),
                    'current' => request()->routeIs($section['route']) || request()->routeIs($section['route'].'.*'),
                ];
            })
            ->values()
            ->all();

        return MarketingSectionRegistry::groupNavigationItems($items);
    }

    /**
     * @return array<int,array{key:string,label:string,href:string,current:bool}>
     */
    protected function marketingNavigationChildren(bool $includeFeatures, bool $includeBirthdays, bool $includeCustomerLoop = false): array
    {
        $items = collect(MarketingSectionRegistry::sections())
            ->except(['modules', 'orders'])
            ->map(function (array $section, string $key): array {
                return [
                    'key' => $key,
                    'label' => (string) $section['label'],
                    'href' => route($section['route']),
                    'current' => request()->routeIs($section['route']) || request()->routeIs($section['route'].'.*'),
                ];
            })
            ->values();

        if ($includeBirthdays) {
            $items->push([
                'key' => 'birthdays',
                'label' => 'Birthdays',
                'href' => route('birthdays.customers'),
                'current' => request()->routeIs('birthdays.*'),
            ]);
        }

        if ($includeCustomerLoop) {
            $items->push([
                'key' => 'customer-loop',
                'label' => 'Customer Loop',
                'href' => route('customer-loop.index'),
                'current' => request()->routeIs('customer-loop.*'),
            ]);
        }

        $preferredOrder = [
            'overview',
            'customer-loop',
            'customers',
            'birthdays',
            'modules',
            'providers-integrations',
            'messages',
            'groups',
            'segments',
            'campaigns',
            'automations',
            'message-templates',
            'recommendations',
            'candle-cash',
            'reviews',
            'wishlist',
            'suppression-consent',
            'identity-review',
            'settings',
        ];

        $orderLookup = array_flip($preferredOrder);

        return $items
            ->sortBy(function (array $item) use ($orderLookup): array {
                return [
                    $orderLookup[$item['key']] ?? 999,
                    strtolower((string) ($item['label'] ?? '')),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function birthdaySubGroups(): array
    {
        $items = collect(BirthdaySectionRegistry::sections())
            ->map(function (array $section, string $key): array {
                return [
                    'key' => $key,
                    'label' => $section['label'],
                    'href' => route($section['route']),
                    'current' => request()->routeIs($section['route']) || request()->routeIs($section['route'].'.*'),
                ];
            })
            ->values()
            ->all();

        return BirthdaySectionRegistry::groupNavigationItems($items);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function wikiSections(?Tenant $tenant): array
    {
        if (! $this->isFlagshipTenant($tenant)) {
            return [
                [
                    'key' => 'workspace-overview',
                    'icon' => 'book-open-text',
                    'label' => 'Workspace Overview',
                    'href' => route('wiki.article', ['slug' => 'workspace-overview']),
                    'current' => request()->routeIs('wiki.article') && request()->route('slug') === 'workspace-overview',
                ],
                [
                    'key' => 'customers-and-jobs',
                    'icon' => 'users',
                    'label' => 'Customers & Jobs',
                    'href' => route('wiki.article', ['slug' => 'customers-and-jobs']),
                    'current' => request()->routeIs('wiki.article') && request()->route('slug') === 'customers-and-jobs',
                ],
            ];
        }

        return [
            [
                'key' => 'wholesale-processes',
                'icon' => 'book-open-text',
                'label' => 'Wholesale Processes',
                'href' => route('wiki.wholesale-processes'),
                'current' => request()->routeIs('wiki.wholesale-processes') || request()->is('wiki/article/wholesale*'),
            ],
            [
                'key' => 'market-room-process',
                'icon' => 'map',
                'label' => 'Market Room Guide',
                'href' => route('wiki.article', ['slug' => 'market-room']),
                'current' => request()->routeIs('wiki.article') && request()->route('slug') === 'market-room',
            ],
        ];
    }

    /**
     * @return array<int,array<string,string>>
     */
    protected function quickActions(array $profile, bool $canAccessOps, bool $canAccessMarketing, ?int $tenantId, bool $fieldServiceEnabled = false, ?Tenant $tenant = null, ?User $user = null): array
    {
        $actions = [
            [
                'label' => 'Search everything',
                'description' => 'Open global search and jump straight to customers, orders, features, or actions.',
                'intent' => 'open-command',
            ],
        ];

        if (
            $tenantId !== null
            && ($canAccessOps || $canAccessMarketing)
            && Route::has('onboarding.wizard')
            && config('features.customer_electrician_tutorial', false)
        ) {
            $actions[] = [
                'label' => 'Setup plan',
                'description' => 'Create or continue a workspace setup plan.',
                'href' => route('onboarding.wizard'),
            ];
        }

        if ($canAccessMarketing) {
            $actions[] = [
                'label' => 'Find customer',
                'description' => 'Open the unified customer workspace.',
                'href' => route('marketing.customers'),
            ];
            if ($tenantId !== null) {
                $actions[] = [
                    'label' => 'Browse features',
                    'description' => 'Review active, available, and request-only features.',
                    'href' => route('marketing.modules'),
                ];
            }
        }

        if ($profile['self_service_home'] ?? null) {
            return $actions;
        }

        if ($canAccessOps && $fieldServiceEnabled && Route::has('field-service.index')) {
            $actions[] = [
                'label' => 'Create job',
                'description' => 'Add a customer, address, and job in one step.',
                'href' => route('field-service.index'),
            ];
            if ($tenant && $user) {
                array_push($actions, ...app(FieldWorkspaceActions::class)->forTenant($tenant, $user));
            }
        } elseif ($canAccessOps) {
            $actions[] = [
                'label' => 'Review analytics',
                'description' => 'Open operational metrics and drilldowns.',
                'href' => route('analytics.index'),
            ];
        }

        if (($profile['use_case_profile'] ?? 'ops') === 'marketing' && $canAccessMarketing) {
            $actions[] = [
                'label' => 'Open campaigns',
                'description' => 'Go straight to campaign execution and approvals.',
                'href' => route('marketing.campaigns'),
            ];
        }

        return $actions;
    }

    /**
     * @return array<string,mixed>
     */
    protected function opsAttention(?int $tenantId): array
    {
        $unresolvedExceptions = 0;
        $latestRun = null;

        if ($tenantId === null) {
            return [
                'unresolved_exceptions' => 0,
                'latest_run' => null,
            ];
        }

        try {
            if (Schema::hasTable('mapping_exceptions') && Schema::hasColumn('mapping_exceptions', 'tenant_id')) {
                $unresolvedExceptions = MappingException::query()
                    ->forTenantId($tenantId)
                    ->whereNull('resolved_at')
                    ->count();
            }

            if (Schema::hasTable('shopify_import_runs') && Schema::hasColumn('shopify_import_runs', 'tenant_id')) {
                $latestRun = ShopifyImportRun::query()
                    ->forTenantId($tenantId)
                    ->orderByDesc('id')
                    ->first();
            }
        } catch (\Throwable) {
            $unresolvedExceptions = 0;
            $latestRun = null;
        }

        return [
            'unresolved_exceptions' => $unresolvedExceptions,
            'latest_run' => $latestRun,
        ];
    }

    protected function moduleStateRelevant(mixed $state): bool
    {
        if (! is_array($state)) {
            return true;
        }

        return ! in_array((string) ($state['reason'] ?? ''), ['channel_not_supported', 'module_unavailable'], true);
    }

    private function nativeStoreTools(Request $request, Tenant $tenant, User $user, array $states): array
    {
        if (! app(ManagedWebsiteSelfServicePolicy::class)->eligible($tenant)) {
            return [];
        }

        $tools = [];
        $context = ['tenant' => $tenant->slug];
        if ($this->moduleStateEnabled($states['messaging'] ?? null) && Route::has('managed-website.inbox.index')) {
            $tools['messages'] = ['key' => 'messages', 'icon' => 'inbox', 'label' => 'Inbox',
                'href' => route('managed-website.inbox.index', $context), 'current' => $request->routeIs('managed-website.inbox.*')];
        }
        if ($this->moduleStateEnabled($states['wishlist'] ?? null) && config('managed_website.editor_enabled')
            && ($this->moduleAccessResolver->capability($tenant->id, 'wishlist.manage')['has_access'] ?? false)) {
            $tools['wishlist'] = ['key' => 'wishlist', 'icon' => 'heart', 'label' => 'Wishlist',
                'href' => route('managed-website.products.index', $context + ['sort' => 'saved']),
                'current' => $request->routeIs('managed-website.products.index') && $request->query('sort') === 'saved'];
        }
        if ($this->moduleStateEnabled($states['reviews'] ?? null) && Route::has('managed-website.store-reviews.index')
            && config('managed_website.editor_enabled') && Schema::hasTable('website_product_reviews')
            && $user->hasVerifiedEmail() && $user->tenants()->whereKey($tenant->id)->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists()) {
            $tools['reviews'] = ['key' => 'reviews', 'icon' => 'star', 'label' => 'Reviews',
                'href' => route('managed-website.store-reviews.index', $context), 'current' => $request->routeIs('managed-website.store-reviews.*')];
        }

        return $tools;
    }

    protected function moduleStateEnabled(mixed $state): bool
    {
        return is_array($state) && (bool) ($state['enabled'] ?? false);
    }

    protected function isFlagshipTenant(?Tenant $tenant): bool
    {
        if (! $tenant instanceof Tenant) {
            return false;
        }

        $slug = strtolower(trim((string) $tenant->slug));
        $name = strtolower(trim((string) $tenant->name));
        $alpha = (array) config('module_catalog.alpha_overrides.ai_assistant', []);

        return in_array($slug, array_map('strtolower', (array) ($alpha['tenant_slugs'] ?? [])), true)
            || in_array($name, array_map('strtolower', (array) ($alpha['tenant_names'] ?? [])), true);
    }

    protected function isFrontYardFoodsTenant(?Tenant $tenant): bool
    {
        return $tenant instanceof Tenant && strtolower(trim((string) $tenant->slug)) === 'front-yard-foods';
    }

    protected function isLandlordShell(Request $request): bool
    {
        return $request->routeIs('landlord.*');
    }
}
