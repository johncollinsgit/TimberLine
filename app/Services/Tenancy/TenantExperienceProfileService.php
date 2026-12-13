<?php

namespace App\Services\Tenancy;

use App\Models\FieldServiceJob;
use App\Models\FieldServiceMaterial;
use App\Models\FieldServiceVehicle;
use App\Models\MarketingImportRun;
use App\Models\MarketingProfile;
use App\Models\Order;
use App\Models\ShopifyStore;
use App\Models\SquareCustomer;
use App\Models\SquareOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Schema\SchemaCapabilityMap;
use Illuminate\Http\Request;

class TenantExperienceProfileService
{
    /**
     * @var array<string,array<string,mixed>>
     */
    protected array $cache = [];

    public function __construct(
        protected AuthenticatedTenantContextResolver $tenantContextResolver,
        protected TenantModuleAccessResolver $moduleAccessResolver,
        protected SchemaCapabilityMap $schemaCapabilities
    ) {}

    /**
     * @return array<string,mixed>
     */
    public function forRequest(Request $request, ?User $user = null): array
    {
        $user ??= $request->user();
        $tenant = $request->attributes->get('current_tenant');
        if (! $tenant instanceof Tenant && $user instanceof User) {
            $tenant = $this->tenantContextResolver->resolveForRequest($request, $user);
        }

        $tenantId = $tenant instanceof Tenant ? (int) $tenant->id : null;

        return $this->forTenant($tenantId, $user, $tenant instanceof Tenant ? $tenant : null);
    }

    /**
     * @return array<string,mixed>
     */
    public function forTenant(?int $tenantId, ?User $user = null, ?Tenant $tenant = null): array
    {
        $cacheKey = implode(':', [
            (string) ($tenantId ?? 0),
            (string) ($user?->id ?? 0),
        ]);

        if ($tenantId !== null && ! $tenant instanceof Tenant) {
            $tenant = Tenant::query()
                ->with(['accessProfile', 'shopifyStores'])
                ->find($tenantId);
        }

        $tenantId = $tenant instanceof Tenant ? (int) $tenant->id : $tenantId;
        $operatingMode = strtolower(trim((string) ($tenant?->accessProfile?->operating_mode ?? config('module_catalog.defaults.operating_mode', 'shopify'))));
        if ($operatingMode === '') {
            $operatingMode = 'shopify';
        }
        $accountMode = strtolower(trim((string) data_get($tenant?->accessProfile?->metadata, 'account_mode', 'production')));
        if ($accountMode === '') {
            $accountMode = 'production';
        }

        $hasShopifyConnection = $this->hasShopifyConnection($tenantId, $tenant);
        $hasDirectSignals = $this->hasDirectSignals($tenantId, $operatingMode);
        $channelType = $this->deriveChannelType($operatingMode, $hasShopifyConnection, $hasDirectSignals);

        $moduleStates = $this->moduleAccessResolver->resolveForTenant($tenantId, [
            'customers',
            'campaigns',
            'rewards',
            'reviews',
            'birthdays',
            'wishlist',
            'bulk_email_marketing',
            'diagnostics_advanced',
            'reporting',
            'field_service',
        ]);
        $resolvedModules = is_array($moduleStates['modules'] ?? null) ? (array) $moduleStates['modules'] : [];

        $hasCustomerSignals = $this->tenantHasRows(MarketingProfile::class, $tenantId);
        $hasOrderSignals = $this->tenantHasRows(Order::class, $tenantId);
        $hasImportSignals = $this->tenantHasRows(MarketingImportRun::class, $tenantId);
        $useCaseProfile = $this->deriveUseCaseProfile(
            channelType: $channelType,
            resolvedModules: $resolvedModules,
            hasCustomerSignals: $hasCustomerSignals,
            hasOrderSignals: $hasOrderSignals
        );

        $workspaceFocus = $this->workspaceFocusForTenant($tenantId);
        $companyContext = app(TenantBlueprintProfileService::class)->companyContext($tenant ?? new Tenant);
        // Field Service is included by default. Availability alone does not
        // describe the work a new business chose to do.
        $selfServiceHome = $tenant && ! $workspaceFocus && $channelType === 'direct'
            && $operatingMode === 'direct' && ! $hasOrderSignals
            ? $this->selfServiceHome($tenant, $companyContext, $resolvedModules)
            : null;
        if ($selfServiceHome !== null) {
            $useCaseProfile = $selfServiceHome === 'retail' ? 'retail' : 'crm';
        }

        $powerUserMode = $this->powerUserMode($user);
        $workspace = $this->workspacePresentation($channelType, $useCaseProfile, $powerUserMode);

        if (filled($companyContext['confirmed_at'] ?? null)) {
            $workspace['subtitle'] = 'Tools and next steps for '.(($companyContext['specialty'] ?? '') ?: config('workspace_setup.categories.'.($companyContext['category'] ?? ''), 'your organization')).'.';
        }

        if ($workspaceFocus === 'website_sales') {
            $workspace['label'] = 'Website & sales workspace';
            $workspace['subtitle'] = 'Your website, products, customers, and launch checklist.';
        }

        return $this->cache[$cacheKey] = [
            'company_context' => array_intersect_key($companyContext, array_flip(['category', 'specialty', 'model', 'channels', 'customer_types', 'goal', 'confirmed_at'])),
            'workspace_focus' => $workspaceFocus,
            'self_service_home' => $selfServiceHome,
            'tenant_id' => $tenantId,
            'tenant_name' => $tenant instanceof Tenant ? (string) $tenant->name : null,
            'operating_mode' => $operatingMode,
            'account_mode' => $accountMode,
            'channel_type' => $channelType,
            'use_case_profile' => $useCaseProfile,
            'power_user_mode' => $powerUserMode,
            'data_availability' => [
                'customers' => $hasCustomerSignals,
                'orders' => $hasOrderSignals,
                'imports' => $hasImportSignals,
                'shopify' => $hasShopifyConnection,
                'direct' => $hasDirectSignals,
            ],
            'workspace' => $workspace,
            'modules' => [
                'customers_enabled' => $this->moduleEnabled($resolvedModules, 'customers'),
                'campaigns_enabled' => $this->moduleEnabled($resolvedModules, 'campaigns'),
                'rewards_enabled' => $this->moduleEnabled($resolvedModules, 'rewards'),
                'birthdays_enabled' => $this->moduleEnabled($resolvedModules, 'birthdays'),
                'wishlist_enabled' => $this->moduleEnabled($resolvedModules, 'wishlist'),
                'field_service_enabled' => $this->moduleEnabled($resolvedModules, 'field_service'),
                'reporting_enabled' => $this->moduleEnabled($resolvedModules, 'reporting')
                    || $this->moduleEnabled($resolvedModules, 'diagnostics_advanced'),
            ],
        ];
    }

    /** A presentation hint only. Never assign a focus, grant access or change the tenant blueprint. */
    private function selfServiceHome(Tenant $tenant, array $context, array $modules): ?string
    {
        $metadata = (array) $tenant->accessProfile?->metadata;
        if (($metadata['self_service_registration'] ?? false) !== true
            && $tenant->accessProfile?->source !== 'self_serve_first_login') {
            return null;
        }

        $fieldEnabled = $this->moduleEnabled($modules, 'field_service');
        $confirmed = filled($context['confirmed_at'] ?? null);
        $template = data_get($metadata, 'tenant_blueprint.business_template');
        $category = $confirmed ? ($context['category'] ?? null) : match ($template) {
            'landscaping', 'electrician' => 'field_service',
            'apparel', 'candle_maker' => 'retail',
            default => null,
        };

        // Preserve explicit operator choices and established operations. The
        // standard purchase sets enabled_override with setup still not_started.
        $configuredField = data_get($modules, 'field_service.setup_status') === 'configured'
            && in_array('override:enabled', data_get($modules, 'field_service.access_sources', []), true);
        if ($fieldEnabled && (data_get($metadata, 'workspace_presentation.template') === 'field' || $configuredField)) {
            return null;
        }

        if ($confirmed && ($context['model'] ?? null) === 'both') {
            return 'mixed';
        }

        if ($fieldEnabled && ($category === 'field_service' || ($confirmed && ($context['goal'] ?? null) === 'job')
            || $this->hasFieldWork($tenant))) {
            return null;
        }

        return $category === 'retail' ? 'retail' : 'customers';
    }

    public function hasFieldWork(Tenant $tenant): bool
    {
        return ($this->hasTable('field_service_jobs') && FieldServiceJob::query()->forTenant($tenant)
            ->notGeneratedQuickBooksInvoice()->whereNull('archived_at')->exists())
            || $this->tenantHasRows(FieldServiceMaterial::class, $tenant->id)
            || $this->tenantHasRows(FieldServiceVehicle::class, $tenant->id);
    }

    public function workspaceFocusForTenant(?int $tenantId): ?string
    {
        if (! $tenantId) {
            return null;
        }
        $metadata = \App\Models\TenantAccessProfile::query()->where('tenant_id', $tenantId)->value('metadata');

        return in_array(data_get($metadata, 'workspace_focus'), ['website_sales', 'soccer'], true) ? data_get($metadata, 'workspace_focus') : null;
    }

    protected function hasShopifyConnection(?int $tenantId, ?Tenant $tenant = null): bool
    {
        if ($tenant instanceof Tenant && $tenant->relationLoaded('shopifyStores')) {
            return $tenant->shopifyStores->isNotEmpty();
        }

        if ($tenantId === null || ! $this->hasTable('shopify_stores')) {
            return false;
        }

        return ShopifyStore::query()
            ->forTenantId($tenantId)
            ->exists();
    }

    protected function hasDirectSignals(?int $tenantId, string $operatingMode): bool
    {
        if ($operatingMode === 'direct') {
            return true;
        }

        if ($tenantId === null) {
            return false;
        }

        if ($this->hasTable('square_customers') && SquareCustomer::query()->forTenantId($tenantId)->exists()) {
            return true;
        }

        if ($this->hasTable('square_orders') && SquareOrder::query()->forTenantId($tenantId)->exists()) {
            return true;
        }

        return false;
    }

    protected function deriveChannelType(string $operatingMode, bool $hasShopifyConnection, bool $hasDirectSignals): string
    {
        if ($hasShopifyConnection && $hasDirectSignals) {
            return 'hybrid';
        }

        if ($hasShopifyConnection || $operatingMode === 'shopify') {
            return 'shopify';
        }

        return 'direct';
    }

    /**
     * @param  array<string,array<string,mixed>>  $resolvedModules
     */
    protected function deriveUseCaseProfile(
        string $channelType,
        array $resolvedModules,
        bool $hasCustomerSignals,
        bool $hasOrderSignals
    ): string {
        if ($channelType === 'hybrid') {
            return 'hybrid';
        }

        $marketingHeavy = $this->moduleEnabled($resolvedModules, 'campaigns')
            || $this->moduleEnabled($resolvedModules, 'rewards')
            || $this->moduleEnabled($resolvedModules, 'reviews')
            || $this->moduleEnabled($resolvedModules, 'wishlist')
            || $this->moduleEnabled($resolvedModules, 'birthdays');

        if ($channelType === 'shopify' && ($marketingHeavy || $hasOrderSignals)) {
            return 'marketing';
        }

        if ($this->moduleEnabled($resolvedModules, 'field_service')) {
            return 'field_service';
        }

        if ($hasCustomerSignals || $this->moduleEnabled($resolvedModules, 'customers') || $this->moduleEnabled($resolvedModules, 'bulk_email_marketing')) {
            return 'crm';
        }

        return 'ops';
    }

    /**
     * @return array<string,string>
     */
    protected function workspacePresentation(string $channelType, string $useCaseProfile, bool $powerUserMode): array
    {
        $label = match ($channelType) {
            'shopify' => 'Commerce workspace',
            'hybrid' => 'Unified workspace',
            default => 'Customer workspace',
        };

        $subtitle = match ($useCaseProfile) {
            'retail' => 'Products, orders and customers in one place.',
            'marketing' => 'Shopify-aware customer growth and retention workflows.',
            'field_service' => 'Customers, jobs, materials, and field work in one place.',
            'crm' => 'Customer operations, follow-up, and module-driven workflows.',
            'hybrid' => 'Customers, commerce, and operations in one working surface.',
            default => 'Operational tools, data, and next actions in one place.',
        };

        if ($useCaseProfile === 'retail') {
            $label = 'Retail workspace';
        } elseif ($useCaseProfile === 'field_service') {
            $label = 'Field service workspace';
        }

        return [
            'label' => $label,
            'subtitle' => $subtitle,
            'command_placeholder' => $powerUserMode
                ? 'Search customers, orders, modules, and actions'
                : 'Search the workspace or jump to a task',
        ];
    }

    protected function powerUserMode(?User $user): bool
    {
        $prefs = is_array($user?->ui_preferences ?? null) ? $user->ui_preferences : [];

        return ! empty($prefs['compact_tables'])
            || ! empty($prefs['wide_layout'])
            || ! empty($prefs['sidebar_order'])
            || (($prefs['theme'] ?? null) === 'get-shit-done');
    }

    protected function tenantHasRows(string $modelClass, ?int $tenantId): bool
    {
        if ($tenantId === null) {
            return false;
        }

        $table = app($modelClass)->getTable();
        if (! $this->hasTable($table)) {
            return false;
        }

        return $modelClass::query()->forTenantId($tenantId)->exists();
    }

    /**
     * @param  array<string,array<string,mixed>>  $resolvedModules
     */
    protected function moduleEnabled(array $resolvedModules, string $moduleKey): bool
    {
        return (bool) data_get($resolvedModules, $moduleKey.'.enabled', false);
    }

    protected function hasTable(string $table): bool
    {
        return $this->schemaCapabilities->hasTable($table);
    }
}
