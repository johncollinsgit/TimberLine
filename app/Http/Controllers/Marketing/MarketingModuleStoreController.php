<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\TenantModuleStoreActionRequest;
use App\Models\Tenant;
use App\Services\Billing\SelfServiceOffer;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Billing\TenantBillingNextStepResolver;
use App\Services\Integrations\ShopifyChannelAccess;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsitePurchaseRewards;
use App\Services\Marketing\AdvancedDiagnostics;
use App\Services\Navigation\BranchMenuPreferences;
use App\Services\Navigation\UnifiedAppNavigationService;
use App\Services\Operations\OperatorAlertService;
use App\Services\Tenancy\TenantFinancialAccess;
use App\Services\Tenancy\TenantModuleCatalogService;
use App\Services\Tenancy\TenantPremiumProductSummaryService;
use App\Support\Marketing\MarketingSectionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class MarketingModuleStoreController extends Controller
{
    public function index(Request $request, TenantModuleCatalogService $catalogService, TenantFinancialAccess $financialAccess, TenantBillingNextStepResolver $billingNextStepResolver, TenantPremiumProductSummaryService $premiumSummaryService): View
    {
        $tenantId = $this->requireTenantId($request);
        Gate::authorize('view-tenant-module-store', $tenantId);
        $sections = MarketingSectionRegistry::sections();
        $storePayload = $catalogService->tenantStorePayload($tenantId, 'marketing');
        $billingStep = $billingNextStepResolver->resolveForTenantId($tenantId, [
            'preferred_plan_key' => data_get($storePayload, 'current_plan.key'),
            'addons_interest' => [],
        ]);

        $canRequestSoftware = $request->user()->isAdmin() || $request->user()->isManager() || $request->user()->isMarketingManager();

        $premiumSummary = $premiumSummaryService->forTenant($tenantId, $request->user());
        $tenant = $request->attributes->get('current_tenant');
        $offer = SelfServiceOffer::forTenant($tenantId);
        $personal = $tenant instanceof Tenant && $request->user()->tenants()->whereKey($tenantId)->wherePivot('membership_active', true)->exists();
        $owner = $personal && $request->user()->tenants()->whereKey($tenantId)->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists();
        $eligibility = app(SelfServicePurchaseEligibility::class);
        $planLink = $offer && $owner ? route('self-service.purchase', ['tenant' => $tenant->slug]) : null;
        $billingPortal = null;
        if ($offer && $owner && $eligibility->hasVerifiedPurchase($tenantId)) {
            $billingPortal = route('self-service.purchase.portal', ['tenant' => $tenant->slug]);
        } elseif (! $offer && $personal && $canRequestSoftware && $financialAccess->allows($request->user(), $tenantId) && ($billingStep['mode'] ?? null) === 'billing_portal') {
            $billingPortal = route('billing.portal', ['tenant' => $tenant->slug]);
        }

        $hostedReady = (bool) data_get($billingStep, 'readiness.hosted_billing_enabled', false)
            && (bool) data_get($billingStep, 'readiness.stripe_secret_format_valid', false);
        $canViewAgreement = $financialAccess->allows($request->user(), $tenantId) && $canRequestSoftware;

        $branchTools = [];
        if ($personal) {
            $owned = collect($storePayload['modules'])->where('module_state.has_access', true)->pluck('module_key');
            $scope = ['tenant' => $tenant->slug];
            if (($offer['key'] ?? null) === 'store' && $owned->contains('rewards')) {
                // Store earning is an owner setting. General marketing access cannot enable it.
                $branchTools['rewards'] = null;
                if ($owner && $request->user()->is_active && $request->user()->hasVerifiedEmail()
                    && app(ManagedWebsiteService::class)->draftViewingEnabledFor($tenant)
                    && ($site = $tenant->managedSite) && ! app(ConnectedWebsiteService::class)->connected($site)) {
                    $settings = app(WebsitePurchaseRewards::class)->settings($site);
                    if ($settings['eligible'] || $settings['enabled']) {
                        $branchTools['rewards'] = ['kind' => 'link', 'label' => 'Store reward settings',
                            'paused' => ! $settings['rollout'],
                            'ready' => $settings['enabled'] && $settings['rollout'] && $settings['eligible'] && $settings['terms'],
                            'url' => route('managed-website.index', $scope).'#store-rewards'];
                    }
                }
            }
            if ($owned->contains('diagnostics_advanced') && app(AdvancedDiagnostics::class)->available($tenant, $request->user())) {
                $branchTools['diagnostics_advanced'] = ['kind' => 'link', 'label' => 'Review diagnostics',
                    'url' => route('marketing.diagnostics.index', $scope)];
            }
            if ($owned->contains('additional_channels') && app(ShopifyChannelAccess::class)->canManage($tenantId, $request->user())) {
                $branchTools['additional_channels'] = ['kind' => 'link', 'label' => 'Manage Shopify stores',
                    'url' => route('shopify-channels.index', $scope)];
            }
        }

        return view('marketing.modules', [
            'branchTools' => $branchTools,
            'branchTenant' => $tenant,
            'offerName' => $offer['name'] ?? null,
            'planLink' => $planLink,
            'billingPortal' => $billingPortal,
            'branchMenu' => $personal ? (app(UnifiedAppNavigationService::class)->build($request)['branch_destinations'] ?? []) : [],
            'hiddenBranches' => $personal ? app(BranchMenuPreferences::class)->hidden($request->user(), $tenant) : [],
            'currentSectionKey' => 'modules',
            'currentSection' => $sections['modules'],
            'sections' => $this->buildNavigation($sections),
            'moduleStorePayload' => $storePayload,
            'hostedBillingReady' => $hostedReady,
            'eligibleAddons' => $hostedReady && $canViewAgreement && $tenant instanceof Tenant
                ? $this->hostedAddonKeys($tenant)
                : [],
            'canManageBranches' => Gate::allows('mutate-tenant-module-store', $tenantId),
            'canRequestSoftware' => $canRequestSoftware,
            'canViewAgreement' => $canViewAgreement,
            'premiumProducts' => $premiumSummary['products'],
            'premiumSummaryKnown' => $premiumSummary['known'],
        ]);
    }

    /** @return list<string> */
    private function hostedAddonKeys(Tenant $tenant): array
    {
        // Match StripeHostedBillingService's persisted plan key. Display aliases can resolve to a different plan.
        $plan = strtolower(trim((string) $tenant->accessProfile()->value('plan_key')));
        if ($plan === '') {
            $plan = strtolower(trim((string) config('module_catalog.defaults.plan', 'starter')));
        }
        $eligible = collect(config('module_catalog.plans.'.$plan.'.eligible_addons', []))
            ->map(fn (string $key) => strtolower(trim($key)))
            ->filter(fn (string $key) => \App\Support\Tenancy\CatalogPurchasePolicy::recurringAddon($key)
                && filled(config('module_catalog.addons.'.$key.'.stripe.recurring_price_lookup_key')));

        return $eligible->diff($tenant->accessAddons()->where('enabled', true)->pluck('addon_key'))->values()->all();
    }

    public function menu(Request $request, string $moduleKey, BranchMenuPreferences $preferences, UnifiedAppNavigationService $navigation): RedirectResponse
    {
        $tenantId = $this->requireTenantId($request);
        Gate::authorize('view-tenant-module-store', $tenantId);
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && $tenant->id === $tenantId, 403);
        $input = $request->validate(['hide' => 'required|boolean']);
        $destinations = $navigation->build($request)['branch_destinations'] ?? [];
        abort_unless(isset($destinations[$moduleKey]), 404);
        $preferences->setHidden($request->user(), $tenant, $moduleKey, (bool) $input['hide']);

        return redirect()->route('marketing.modules', ['tenant' => $tenant->slug, 'tab' => 'branches', 'module' => $moduleKey])
            ->with('toast', ['style' => 'success', 'message' => $input['hide'] ? 'Hidden from your menu. Access and billing are unchanged.' : 'Restored to your menu.']);
    }

    public function activate(
        TenantModuleStoreActionRequest $request,
        string $moduleKey,
        TenantModuleCatalogService $catalogService
    ): RedirectResponse {
        $tenantId = $this->requireTenantId($request);
        Gate::authorize('mutate-tenant-module-store', $tenantId);
        $result = $catalogService->activateModuleForTenant(
            tenantId: $tenantId,
            moduleKey: (string) $request->validated('moduleKey', $moduleKey),
            actorId: $request->user()?->id,
            source: 'marketing_module_store'
        );

        return redirect()
            ->route('marketing.modules', [
                'module' => strtolower(trim((string) $request->validated('moduleKey', $moduleKey))),
                'tenant' => $request->has('tenant') ? $request->attributes->get('current_tenant')?->slug : null,
            ])
            ->with(($result['ok'] ?? false) ? 'toast' : 'toast', [
                'style' => ($result['ok'] ?? false) ? 'success' : 'warning',
                'message' => (string) ($result['message'] ?? 'Module action completed.'),
            ]);
    }

    public function requestAccess(
        TenantModuleStoreActionRequest $request,
        string $moduleKey,
        TenantModuleCatalogService $catalogService,
        OperatorAlertService $operatorAlerts
    ): RedirectResponse {
        $tenantId = $this->requireTenantId($request);
        Gate::authorize('mutate-tenant-module-store', $tenantId);
        $result = $catalogService->requestModuleAccessForTenant(
            tenantId: $tenantId,
            moduleKey: (string) $request->validated('moduleKey', $moduleKey),
            actorId: $request->user()?->id,
            source: 'marketing_module_store_request'
        );

        if (($result['ok'] ?? false) && is_numeric($result['request_id'] ?? null)) {
            $tenant = $request->attributes->get('current_tenant');
            $normalizedModuleKey = strtolower(trim((string) $request->validated('moduleKey', $moduleKey)));
            $moduleLabel = (string) config(
                'module_catalog.modules.'.$normalizedModuleKey.'.display_name',
                str($normalizedModuleKey)->headline()->toString()
            );
            $tenantName = $tenant instanceof Tenant ? (string) $tenant->name : 'A workspace';

            try {
                $operatorAlerts->notify(
                    'branch_access_request.created',
                    "Everbranch: {$tenantName} requested the {$moduleLabel} Branch.",
                    [
                        'dedupe_key' => 'branch-access-request:'.$result['request_id'],
                        'tenant_id' => $tenant instanceof Tenant ? (int) $tenant->id : $tenantId,
                        'target_type' => 'tenant_module_access_request',
                        'target_id' => (int) $result['request_id'],
                        'request_host' => $request->getHost(),
                        'request_email' => (string) ($request->user()?->email ?? ''),
                        'module_key' => $normalizedModuleKey,
                    ]
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect()
            ->route('marketing.modules', [
                'module' => strtolower(trim((string) $request->validated('moduleKey', $moduleKey))),
                'tenant' => $request->has('tenant') ? $request->attributes->get('current_tenant')?->slug : null,
            ])
            ->with('toast', [
                'style' => ($result['ok'] ?? false) ? 'success' : 'warning',
                'message' => (string) ($result['message'] ?? 'Module request completed.'),
            ]);
    }

    /**
     * @param  array<string,array{label:string,route:string,description:string,hint_title:string,hint_text:string,coming_next:array<int,string>,group:string}>  $sections
     * @return array<int,array{key:string,label:string,href:string,current:bool}>
     */
    protected function buildNavigation(array $sections): array
    {
        $items = [];
        foreach ($sections as $key => $section) {
            $items[] = [
                'key' => $key,
                'label' => $section['label'],
                'href' => route($section['route']),
                'current' => request()->routeIs($section['route']) || request()->routeIs($section['route'].'.*'),
            ];
        }

        return $items;
    }

    protected function requireTenantId(Request $request): int
    {
        $tenantId = $request->attributes->get('current_tenant_id');
        abort_unless(is_numeric($tenantId) && (int) $tenantId > 0, 403, 'Tenant context is required.');

        return (int) $tenantId;
    }
}
