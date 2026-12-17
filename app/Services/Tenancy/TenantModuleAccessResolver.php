<?php

namespace App\Services\Tenancy;

use App\Models\ShopifyStore;
use App\Models\Tenant;
use App\Models\TenantAccessAddon;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Support\Schema\SchemaCapabilityMap;

class TenantModuleAccessResolver
{
    /**
     * @var array<string,array<string,mixed>>
     */
    protected array $moduleCatalog = [];

    /**
     * @var array<string,array<string,mixed>>
     */
    protected array $planCatalog = [];

    /**
     * @var array<string,array<string,mixed>>
     */
    protected array $addonCatalog = [];

    /**
     * @var array<string,array<string,mixed>>
     */
    protected array $capabilityCatalog = [];

    /**
     * @var array<int|string,array<string,mixed>>
     */
    protected array $profileCache = [];

    /**
     * @var array<int,array<int,array<string,mixed>>>
     */
    protected array $addonsCache = [];

    /**
     * @var array<int,array<string,array<string,mixed>>>
     */
    protected array $moduleStateCache = [];

    /**
     * @var array<int,array<string,array<string,mixed>>>
     */
    protected array $moduleEntitlementCache = [];

    /**
     * @var array<string,array<string,array<string,mixed>>>
     */
    protected array $capabilityResolutionCache = [];

    /**
     * @var array<int,?string>
     */
    protected array $tenantSlugCache = [];

    public function __construct(
        protected TenantResolver $tenantResolver,
        protected SchemaCapabilityMap $schemaCapabilities,
        protected ModernForestryAlphaBootstrapService $alphaBootstrapService
    ) {}

    /**
     * @param  array<int,string>|null  $moduleKeys
     * @return array{
     *   tenant_id:?int,
     *   operating_mode:string,
     *   plan_key:string,
     *   modules:array<string,array<string,mixed>>
     * }
     */
    public function resolveForTenant(?int $tenantId, ?array $moduleKeys = null): array
    {
        $profile = $this->profileForTenant($tenantId);
        $planKey = $this->canonicalPlanKey((string) ($profile['plan_key'] ?? $this->defaultPlanKey()));
        $operatingMode = (string) ($profile['operating_mode'] ?? $this->defaultOperatingMode());

        $planIncludes = $this->planIncludes($planKey);
        if (($profile['self_service_offer'] ?? null) === 'store') {
            // The provisioning base supplies workspace infrastructure only. Catalog tools
            // are granted by verified fulfillment or an independent commercial agreement.
            $planIncludes = array_intersect($planIncludes, ['work_core', 'uploads', 'onboarding', 'settings']);
        }
        $enabledAddons = $this->enabledAddonsForTenant($tenantId);
        $stateRows = $this->moduleStateRowsForTenant($tenantId);
        $entitlementRows = $this->moduleEntitlementRowsForTenant($tenantId);
        $requestedKeys = $this->requestedModuleKeys($moduleKeys);
        $keys = $this->expandModuleKeysWithDependencies($requestedKeys);
        $tenantSlug = $this->tenantSlugForId($tenantId);

        $rawModules = [];
        foreach ($keys as $moduleKey) {
            $definition = $this->moduleDefinition($moduleKey);

            $sources = [];
            $hasConfirmedAddon = false;
            $hasAccess = false;
            $source = 'flag';

            if (in_array($moduleKey, $planIncludes, true)) {
                $hasAccess = true;
                $source = 'plan';
                $sources[] = 'plan:'.$planKey;
            }

            foreach ($enabledAddons as $addon) {
                $addonKey = strtolower(trim((string) ($addon['addon_key'] ?? '')));
                if ($addonKey === '') {
                    continue;
                }

                if (in_array($moduleKey, $this->addonIncludes($addonKey), true)) {
                    $hasAccess = true;
                    $source = $source === 'plan' ? $source : 'addon';
                    $sources[] = 'addon:'.$addonKey;
                    $hasConfirmedAddon = $hasConfirmedAddon || in_array(
                        (string) ($addon['source'] ?? ''),
                        (array) ($definition['confirmed_addon_sources'] ?? []),
                        true
                    );
                }
            }

            $entitlementRow = $entitlementRows[$moduleKey] ?? null;
            if ($entitlementRow !== null) {
                $enabledStatus = strtolower(trim((string) ($entitlementRow['enabled_status'] ?? 'inherit')));
                if ($enabledStatus === 'enabled') {
                    $hasAccess = true;
                    $source = $this->normalizeDecisionSource((string) ($entitlementRow['entitlement_source'] ?? 'override'));
                    $sources[] = 'entitlement:'.($entitlementRow['entitlement_source'] ?? 'override');
                } elseif ($enabledStatus === 'disabled') {
                    $hasAccess = false;
                    $source = $this->normalizeDecisionSource((string) ($entitlementRow['entitlement_source'] ?? 'override'));
                    $sources[] = 'entitlement:'.($entitlementRow['entitlement_source'] ?? 'override');
                }
            }

            $stateRow = $stateRows[$moduleKey] ?? null;
            if ($stateRow !== null && array_key_exists('enabled_override', $stateRow) && $stateRow['enabled_override'] !== null) {
                $hasAccess = (bool) $stateRow['enabled_override'];
                $source = 'override';
                $sources[] = 'override:enabled';
            }

            $defaultSetup = strtolower(trim((string) ($definition['default_setup_status'] ?? 'not_started')));
            $setupStatus = $stateRow !== null
                ? $this->normalizeSetupStatus((string) ($stateRow['setup_status'] ?? $defaultSetup))
                : $this->normalizeSetupStatus($defaultSetup);

            $status = strtolower(trim((string) ($definition['status'] ?? 'disabled')));
            $comingSoon = in_array($status, ['placeholder', 'roadmap'], true);
            if ($stateRow !== null && array_key_exists('coming_soon_override', $stateRow) && $stateRow['coming_soon_override'] !== null) {
                $comingSoon = (bool) $stateRow['coming_soon_override'];
            }

            $supportsUpgradePrompt = (bool) ($definition['supports_upgrade_prompt'] ?? true);
            if ($stateRow !== null && array_key_exists('upgrade_prompt_override', $stateRow) && $stateRow['upgrade_prompt_override'] !== null) {
                $supportsUpgradePrompt = (bool) $stateRow['upgrade_prompt_override'];
            }

            $rawModules[$moduleKey] = [
                'module_key' => $moduleKey,
                'label' => (string) ($definition['label'] ?? $moduleKey),
                'description' => (string) ($definition['description'] ?? ''),
                'classification' => (string) ($definition['classification'] ?? 'shared-core'),
                'status' => $status,
                'channels' => $this->normalizedStringList((array) ($definition['channels'] ?? [])),
                'tenant_slugs' => $this->normalizedIdentifierList((array) ($definition['tenant_slugs'] ?? [])),
                'shopify_store_keys' => $this->normalizedIdentifierList((array) ($definition['shopify_store_keys'] ?? [])),
                'required_shopify_store_role' => strtolower(trim((string) ($definition['required_shopify_store_role'] ?? ''))),
                'tenant_allowed' => $this->tenantAllowedForDefinition($definition, $tenantSlug),
                'billing_mode' => strtolower(trim((string) ($definition['billing_mode'] ?? 'unavailable'))),
                'confirmed_billing_statuses' => $this->normalizedStringList((array) ($definition['confirmed_billing_statuses'] ?? [])),
                'has_confirmed_addon' => $hasConfirmedAddon,
                'dependencies' => $this->normalizedStringList((array) ($definition['dependencies'] ?? [])),
                'capabilities' => $this->normalizedCapabilityList((array) ($definition['capabilities'] ?? [])),
                'visibility' => is_array($definition['visibility'] ?? null) ? (array) $definition['visibility'] : [],
                'cta_routing' => strtolower(trim((string) ($definition['cta_routing'] ?? 'none'))),
                'market_state' => strtoupper(trim((string) ($definition['market_state'] ?? 'INTERNAL_ONLY'))),
                'default_enabled' => (bool) ($definition['default_enabled'] ?? false),
                'has_access_raw' => $hasAccess,
                'source_raw' => $source,
                'access_sources' => $sources !== [] ? array_values(array_unique($sources)) : ['none'],
                'setup_status' => $setupStatus,
                'coming_soon' => $comingSoon,
                'supports_upgrade_prompt' => $supportsUpgradePrompt,
                'billing_status' => $this->nullableString($entitlementRow['billing_status'] ?? null),
                'entitlement_source' => $this->nullableString($entitlementRow['entitlement_source'] ?? null),
                'price_source' => $this->nullableString($entitlementRow['price_source'] ?? null),
                'availability_status' => strtolower(trim((string) ($entitlementRow['availability_status'] ?? 'available'))),
                'enabled_status' => strtolower(trim((string) ($entitlementRow['enabled_status'] ?? 'inherit'))),
            ];
        }

        $modules = [];
        foreach ($requestedKeys as $moduleKey) {
            $rawModule = $rawModules[$moduleKey] ?? null;
            if (! is_array($rawModule)) {
                continue;
            }

            $decision = $this->decisionForModule(
                module: $rawModule,
                allModules: $rawModules,
                operatingMode: $operatingMode,
                planKey: $planKey
            );

            $uiState = $this->uiState(
                enabled: $decision['enabled'],
                setupStatus: (string) ($rawModule['setup_status'] ?? 'not_started'),
                comingSoon: (bool) ($rawModule['coming_soon'] ?? false),
                reason: (string) ($decision['reason'] ?? 'not_enabled')
            );

            $upgradePromptEligible = $this->upgradePromptEligible(
                enabled: (bool) ($decision['enabled'] ?? false),
                comingSoon: (bool) ($rawModule['coming_soon'] ?? false),
                supportsUpgradePrompt: (bool) ($rawModule['supports_upgrade_prompt'] ?? true),
                cta: (string) ($decision['cta'] ?? 'none')
            );

            $modules[$moduleKey] = [
                'module_key' => $moduleKey,
                'label' => (string) ($rawModule['label'] ?? $moduleKey),
                'description' => (string) ($rawModule['description'] ?? ''),
                'classification' => (string) ($rawModule['classification'] ?? 'shared-core'),
                'status' => (string) ($rawModule['status'] ?? 'disabled'),
                'channels' => (array) ($rawModule['channels'] ?? []),
                'tenant_slugs' => (array) ($rawModule['tenant_slugs'] ?? []),
                'shopify_store_keys' => (array) ($rawModule['shopify_store_keys'] ?? []),
                'required_shopify_store_role' => (string) ($rawModule['required_shopify_store_role'] ?? ''),
                'billing_mode' => (string) ($rawModule['billing_mode'] ?? 'unavailable'),
                'dependencies' => (array) ($rawModule['dependencies'] ?? []),
                'capabilities' => (array) ($rawModule['capabilities'] ?? []),
                'visibility' => (array) ($rawModule['visibility'] ?? []),
                'market_state' => (string) ($rawModule['market_state'] ?? 'INTERNAL_ONLY'),
                // Informational assignment only; canAccess() still uses the guarded enabled decision.
                'has_recorded_access' => (bool) ($rawModule['has_access_raw'] ?? false)
                    && ($rawModule['enabled_status'] ?? 'inherit') !== 'disabled',
                'has_access' => (bool) ($decision['enabled'] ?? false),
                'enabled' => (bool) ($decision['enabled'] ?? false),
                'access_sources' => (array) ($rawModule['access_sources'] ?? ['none']),
                'source' => (string) ($decision['source'] ?? 'flag'),
                'reason' => (string) ($decision['reason'] ?? 'not_enabled'),
                'cta' => (string) ($decision['cta'] ?? 'none'),
                'cta_routing' => (string) ($decision['cta_routing'] ?? 'none'),
                'setup_status' => (string) ($rawModule['setup_status'] ?? 'not_started'),
                'coming_soon' => (bool) ($rawModule['coming_soon'] ?? false),
                'ui_state' => $uiState,
                'upgrade_prompt_eligible' => $upgradePromptEligible,
                'billing_status' => $this->nullableString($rawModule['billing_status'] ?? null),
                'availability_status' => (string) ($rawModule['availability_status'] ?? 'available'),
                'entitlement_source' => $this->nullableString($rawModule['entitlement_source'] ?? null),
                'price_source' => $this->nullableString($rawModule['price_source'] ?? null),
            ];
        }

        if ($tenantId && app(\App\Services\Onboarding\SelfServiceTrialService::class)->unpaidTrialForTenant($tenantId)
            && ! app(\App\Services\Billing\SelfServicePurchaseEligibility::class)->hasVerifiedPurchase($tenantId)) {
            $trial = app(\App\Services\Onboarding\SelfServiceTrialService::class)->status($tenantId);
            // A private trial replaces plan/billing admission only. Resolve all
            // dependencies too, retaining tenant, channel and operator fences.
            $privateAccess = [];
            $privateReasons = [];
            $visiting = [];
            $canUsePrivate = function (string $key) use (&$canUsePrivate, &$privateAccess, &$privateReasons, &$visiting, $trial, $rawModules, $stateRows, $operatingMode): bool {
                if (array_key_exists($key, $privateAccess)) {
                    return $privateAccess[$key];
                }
                $raw = $rawModules[$key] ?? [];
                if (isset($visiting[$key]) || ! $trial['can_view_private']
                    || ! in_array($key, $trial['private_modules'] ?? [], true)
                    || ! ($raw['tenant_allowed'] ?? false)
                    || ! $this->operatingModeSupportsChannels($operatingMode, (array) ($raw['channels'] ?? []))
                    || ! in_array($raw['status'] ?? '', ['live', 'beta'], true) || ($raw['coming_soon'] ?? true)
                    || ($raw['enabled_status'] ?? '') === 'disabled'
                    || in_array($raw['availability_status'] ?? '', ['disabled', 'unavailable'], true)
                    || ($stateRows[$key]['enabled_override'] ?? null) === false) {
                    $privateReasons[$key] = match (true) {
                        ! ($raw['tenant_allowed'] ?? false) => 'tenant_not_supported',
                        ! $this->operatingModeSupportsChannels($operatingMode, (array) ($raw['channels'] ?? [])) => 'channel_not_supported',
                        ! in_array($raw['status'] ?? '', ['live', 'beta'], true), ($raw['coming_soon'] ?? true), in_array($raw['availability_status'] ?? '', ['disabled', 'unavailable'], true) => 'module_unavailable',
                        ($raw['enabled_status'] ?? '') === 'disabled' => 'disabled_by_entitlement',
                        ($stateRows[$key]['enabled_override'] ?? null) === false => 'disabled_by_override',
                        default => 'trial_restricted',
                    };

                    return $privateAccess[$key] = false;
                }
                $visiting[$key] = true;
                foreach ((array) ($raw['dependencies'] ?? []) as $dependency) {
                    if (! $canUsePrivate($dependency)) {
                        unset($visiting[$key]);
                        $privateReasons[$key] = 'dependency_not_enabled';

                        return $privateAccess[$key] = false;
                    }
                }
                unset($visiting[$key]);

                return $privateAccess[$key] = true;
            };
            foreach ($modules as $key => &$module) {
                $allowed = $canUsePrivate($key);
                $module = [...$module, 'has_access' => $allowed, 'enabled' => $allowed, 'source' => 'self_service_private_trial',
                    'reason' => $allowed ? 'private_trial' : (in_array($module['reason'], ['tenant_not_supported', 'channel_not_supported', 'module_unavailable', 'dependency_not_enabled', 'disabled_by_override', 'disabled_by_entitlement'], true) ? $module['reason'] : ($privateReasons[$key] ?? 'trial_restricted')), 'ui_state' => $allowed ? 'active' : 'locked',
                    'cta' => $allowed ? 'open' : 'none'];
            }
            unset($module);
        }

        return [
            'tenant_id' => $tenantId,
            'operating_mode' => $operatingMode,
            'plan_key' => $planKey,
            'modules' => $modules,
        ];
    }

    /**
     * @param  array<string,mixed>  $storeContext
     * @param  array<int,string>|null  $moduleKeys
     * @return array{
     *   tenant_id:?int,
     *   operating_mode:string,
     *   plan_key:string,
     *   modules:array<string,array<string,mixed>>
     * }
     */
    public function resolveForStoreContext(array $storeContext, ?array $moduleKeys = null): array
    {
        $tenantId = $this->tenantResolver->resolveTenantIdForStoreContext($storeContext);
        $resolved = $this->resolveForTenant($tenantId, $moduleKeys);
        $storeKey = strtolower(trim((string) ($storeContext['key'] ?? '')));
        $shopDomain = strtolower(trim((string) ($storeContext['shop'] ?? $storeContext['shop_domain'] ?? '')));
        $persistedStoreRole = $tenantId !== null && $shopDomain !== ''
            ? strtolower(trim((string) ShopifyStore::query()
                ->where('tenant_id', $tenantId)
                ->whereRaw('LOWER(shop_domain) = ?', [$shopDomain])
                ->value('store_role')))
            : '';

        foreach ((array) ($resolved['modules'] ?? []) as $moduleKey => $module) {
            $allowedStoreKeys = $this->normalizedIdentifierList((array) ($module['shopify_store_keys'] ?? []));
            $requiredStoreRole = strtolower(trim((string) ($module['required_shopify_store_role'] ?? '')));
            $storeKeyMatches = $allowedStoreKeys === [] || in_array($storeKey, $allowedStoreKeys, true);
            $storeRoleMatches = $requiredStoreRole === '' || $persistedStoreRole === $requiredStoreRole;
            if ($storeKeyMatches && $storeRoleMatches) {
                continue;
            }

            $resolved['modules'][$moduleKey] = array_merge($module, [
                'has_access' => false,
                'enabled' => false,
                'source' => 'flag',
                'reason' => $storeRoleMatches ? 'shopify_store_not_supported' : 'shopify_store_role_not_supported',
                'cta' => 'none',
                'ui_state' => 'locked',
                'upgrade_prompt_eligible' => false,
            ]);
        }

        return $resolved;
    }

    public function canAccess(?int $tenantId, string $moduleKey): bool
    {
        $module = $this->module($tenantId, $moduleKey);

        return (bool) ($module['enabled'] ?? false);
    }

    public function module(?int $tenantId, string $moduleKey): array
    {
        $resolved = $this->resolveForTenant($tenantId, [$moduleKey]);
        $canonicalKey = $this->canonicalModuleKey($moduleKey);

        return $resolved['modules'][$canonicalKey] ?? [
            'module_key' => $canonicalKey,
            'label' => $canonicalKey,
            'description' => '',
            'classification' => 'shared-core',
            'status' => 'disabled',
            'channels' => [],
            'billing_mode' => 'unavailable',
            'dependencies' => [],
            'capabilities' => [],
            'visibility' => [],
            'market_state' => 'INTERNAL_ONLY',
            'has_recorded_access' => false,
            'has_access' => false,
            'enabled' => false,
            'access_sources' => ['none'],
            'source' => 'flag',
            'reason' => 'not_enabled',
            'cta' => 'none',
            'cta_routing' => 'none',
            'setup_status' => 'not_started',
            'coming_soon' => false,
            'ui_state' => 'locked',
            'upgrade_prompt_eligible' => false,
            'billing_status' => null,
            'availability_status' => 'available',
            'entitlement_source' => null,
            'price_source' => null,
        ];
    }

    /**
     * @param  array<int,string>|null  $capabilityKeys
     * @return array<string,array<string,mixed>>
     */
    public function resolveCapabilitiesForTenant(?int $tenantId, ?array $capabilityKeys = null): array
    {
        $requestedKeys = $this->requestedCapabilityKeys($capabilityKeys);
        if ($requestedKeys === []) {
            return [];
        }

        $cacheKey = ($tenantId ?? 'none').'|'.implode('|', $requestedKeys);
        if (array_key_exists($cacheKey, $this->capabilityResolutionCache)) {
            return $this->capabilityResolutionCache[$cacheKey];
        }

        $profile = $this->profileForTenant($tenantId);
        $planKey = $this->canonicalPlanKey((string) ($profile['plan_key'] ?? $this->defaultPlanKey()));
        $planPosition = $this->planPosition($planKey);

        $capabilityDefinitions = [];
        $moduleKeys = [];
        foreach ($requestedKeys as $capabilityKey) {
            $definition = $this->capabilityDefinition($capabilityKey);
            if ($definition === []) {
                continue;
            }

            $capabilityDefinitions[$capabilityKey] = $definition;
            $moduleKey = strtolower(trim((string) ($definition['module_key'] ?? '')));
            if ($moduleKey !== '') {
                $moduleKeys[] = $moduleKey;
            }
        }

        $moduleStates = [];
        if ($moduleKeys !== []) {
            $resolved = $this->resolveForTenant($tenantId, array_values(array_unique($moduleKeys)));
            $moduleStates = is_array($resolved['modules'] ?? null)
                ? (array) $resolved['modules']
                : [];
        }

        $hasAiAlphaOverride = $this->alphaBootstrapService->hasAiAssistantAlphaOverride($tenantId);
        $capabilities = [];

        foreach ($requestedKeys as $capabilityKey) {
            $definition = is_array($capabilityDefinitions[$capabilityKey] ?? null)
                ? (array) $capabilityDefinitions[$capabilityKey]
                : [];
            if ($definition === []) {
                $capabilities[$capabilityKey] = $this->defaultCapabilityState($capabilityKey, $planKey);

                continue;
            }

            $moduleKey = strtolower(trim((string) ($definition['module_key'] ?? '')));
            $moduleState = is_array($moduleStates[$moduleKey] ?? null)
                ? (array) $moduleStates[$moduleKey]
                : $this->module($tenantId, $moduleKey);

            // The legacy fallback tier is Starter. Store is provisioned on Base, so an
            // included capability with no explicit tier must follow its fulfilled Branch.
            if (($profile['self_service_offer'] ?? null) === 'store'
                && ($moduleState['entitlement_source'] ?? null) === 'self_service_purchase'
                && ($moduleState['price_source'] ?? null) === 'store_offer'
                && ($moduleState['enabled'] ?? false) && ($definition['minimum_plan'] ?? '') === ''
                && in_array($moduleKey, config('module_catalog.offers.store.included_module_keys', []), true)) {
                $definition['minimum_plan'] = 'base';
            }

            $capabilities[$capabilityKey] = $this->decisionForCapability(
                definition: $definition,
                moduleState: $moduleState,
                planKey: $planKey,
                planPosition: $planPosition,
                hasAiAlphaOverride: $hasAiAlphaOverride
            );
        }

        $this->capabilityResolutionCache[$cacheKey] = $capabilities;

        return $capabilities;
    }

    /**
     * @return array<string,mixed>
     */
    public function capability(?int $tenantId, string $capabilityKey): array
    {
        $canonical = $this->canonicalCapabilityKey($capabilityKey);
        $resolved = $this->resolveCapabilitiesForTenant($tenantId, [$canonical]);

        return is_array($resolved[$canonical] ?? null)
            ? (array) $resolved[$canonical]
            : $this->defaultCapabilityState($canonical, $this->defaultPlanKey());
    }

    /**
     * @param  array<int,string>|null  $moduleKeys
     * @return array<int,string>
     */
    protected function requestedModuleKeys(?array $moduleKeys): array
    {
        $catalog = $this->moduleCatalog();
        if ($moduleKeys === null || $moduleKeys === []) {
            return array_keys($catalog);
        }

        $normalized = array_values(array_filter(array_map(
            fn ($value): string => $this->canonicalModuleKey((string) $value),
            $moduleKeys
        )));

        return array_values(array_filter(
            array_unique($normalized),
            fn (string $key): bool => array_key_exists($key, $catalog)
        ));
    }

    /**
     * @param  array<int,string>|null  $capabilityKeys
     * @return array<int,string>
     */
    protected function requestedCapabilityKeys(?array $capabilityKeys): array
    {
        $catalog = $this->capabilityCatalog();
        if ($capabilityKeys === null || $capabilityKeys === []) {
            return array_keys($catalog);
        }

        $normalized = array_values(array_filter(array_map(
            fn ($value): string => $this->canonicalCapabilityKey((string) $value),
            $capabilityKeys
        )));

        return array_values(array_filter(
            array_unique($normalized),
            fn (string $key): bool => array_key_exists($key, $catalog)
        ));
    }

    /**
     * @param  array<int,string>  $moduleKeys
     * @return array<int,string>
     */
    protected function expandModuleKeysWithDependencies(array $moduleKeys): array
    {
        $expanded = [];
        $pending = array_values($moduleKeys);

        while ($pending !== []) {
            $moduleKey = array_shift($pending);
            if (! is_string($moduleKey) || $moduleKey === '' || isset($expanded[$moduleKey])) {
                continue;
            }

            $expanded[$moduleKey] = $moduleKey;
            foreach ((array) ($this->moduleDefinition($moduleKey)['dependencies'] ?? []) as $dependencyKey) {
                $canonicalDependency = $this->canonicalModuleKey((string) $dependencyKey);
                if ($canonicalDependency !== '' && ! isset($expanded[$canonicalDependency])) {
                    $pending[] = $canonicalDependency;
                }
            }
        }

        return array_values($expanded);
    }

    /**
     * @return array<string,mixed>
     */
    protected function profileForTenant(?int $tenantId): array
    {
        $cacheKey = $tenantId ?? 'none';
        if (array_key_exists($cacheKey, $this->profileCache)) {
            return $this->profileCache[$cacheKey];
        }

        $default = [
            'tenant_id' => $tenantId,
            'plan_key' => $this->defaultPlanKey(),
            'operating_mode' => $this->defaultOperatingMode(),
            'source' => 'config_default',
        ];

        if ($tenantId === null || ! $this->hasTable('tenant_access_profiles')) {
            return $this->profileCache[$cacheKey] = $default;
        }

        $row = TenantAccessProfile::query()
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $row) {
            return $this->profileCache[$cacheKey] = $default;
        }

        return $this->profileCache[$cacheKey] = [
            'tenant_id' => (int) $row->tenant_id,
            'plan_key' => $this->canonicalPlanKey((string) $row->plan_key),
            'operating_mode' => strtolower(trim((string) ($row->operating_mode ?? ''))) ?: $this->defaultOperatingMode(),
            'source' => strtolower(trim((string) ($row->source ?? 'manual'))) ?: 'manual',
            'self_service_offer' => ($row->metadata['self_service_registration'] ?? false) === true
                ? ($row->metadata['self_service_offer'] ?? 'standard') : null,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function enabledAddonsForTenant(?int $tenantId): array
    {
        if ($tenantId === null || ! $this->hasTable('tenant_access_addons')) {
            return [];
        }

        if (array_key_exists($tenantId, $this->addonsCache)) {
            return $this->addonsCache[$tenantId];
        }

        $rows = TenantAccessAddon::query()
            ->forTenantId($tenantId)
            ->where('enabled', true)
            ->where(function ($query): void {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            })
            ->get(['addon_key', 'enabled', 'source', 'starts_at', 'ends_at'])
            ->map(fn (TenantAccessAddon $row): array => [
                'addon_key' => strtolower(trim((string) $row->addon_key)),
                'enabled' => (bool) $row->enabled,
                'source' => (string) $row->source,
                'starts_at' => optional($row->starts_at)->toIso8601String(),
                'ends_at' => optional($row->ends_at)->toIso8601String(),
            ])
            ->values()
            ->all();

        $this->addonsCache[$tenantId] = $rows;

        return $rows;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function moduleStateRowsForTenant(?int $tenantId): array
    {
        if ($tenantId === null || ! $this->hasTable('tenant_module_states')) {
            return [];
        }

        if (array_key_exists($tenantId, $this->moduleStateCache)) {
            return $this->moduleStateCache[$tenantId];
        }

        $rows = TenantModuleState::query()
            ->forTenantId($tenantId)
            ->get(['module_key', 'enabled_override', 'setup_status', 'coming_soon_override', 'upgrade_prompt_override'])
            ->mapWithKeys(function (TenantModuleState $row): array {
                $moduleKey = $this->canonicalModuleKey((string) $row->module_key);
                if ($moduleKey === '') {
                    return [];
                }

                return [
                    $moduleKey => [
                        'enabled_override' => $row->getRawOriginal('enabled_override') === null
                            ? null
                            : (bool) $row->enabled_override,
                        'setup_status' => (string) ($row->setup_status ?? ''),
                        'coming_soon_override' => $row->getRawOriginal('coming_soon_override') === null
                            ? null
                            : (bool) $row->coming_soon_override,
                        'upgrade_prompt_override' => $row->getRawOriginal('upgrade_prompt_override') === null
                            ? null
                            : (bool) $row->upgrade_prompt_override,
                    ],
                ];
            })
            ->all();

        $this->moduleStateCache[$tenantId] = $rows;

        return $rows;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function moduleEntitlementRowsForTenant(?int $tenantId): array
    {
        if ($tenantId === null || ! $this->hasTable('tenant_module_entitlements')) {
            return [];
        }

        if (array_key_exists($tenantId, $this->moduleEntitlementCache)) {
            return $this->moduleEntitlementCache[$tenantId];
        }

        $rows = TenantModuleEntitlement::query()
            ->forTenantId($tenantId)
            ->where(function ($query): void {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            })
            ->get([
                'module_key',
                'availability_status',
                'enabled_status',
                'billing_status',
                'entitlement_source',
                'price_source',
            ])
            ->mapWithKeys(function (TenantModuleEntitlement $row): array {
                $moduleKey = $this->canonicalModuleKey((string) $row->module_key);
                if ($moduleKey === '') {
                    return [];
                }

                return [
                    $moduleKey => [
                        'availability_status' => strtolower(trim((string) ($row->availability_status ?? 'available'))),
                        'enabled_status' => strtolower(trim((string) ($row->enabled_status ?? 'inherit'))),
                        'billing_status' => $this->nullableString($row->billing_status),
                        'entitlement_source' => $this->nullableString($row->entitlement_source),
                        'price_source' => $this->nullableString($row->price_source),
                    ],
                ];
            })
            ->all();

        $this->moduleEntitlementCache[$tenantId] = $rows;

        return $rows;
    }

    /**
     * @param  array<string,mixed>  $module
     * @param  array<string,array<string,mixed>>  $allModules
     * @return array{enabled:bool,reason:string,source:string,cta:string,cta_routing:string}
     */
    protected function decisionForModule(array $module, array $allModules, string $operatingMode, string $planKey): array
    {
        $status = strtolower(trim((string) ($module['status'] ?? 'disabled')));
        $ctaRouting = strtolower(trim((string) ($module['cta_routing'] ?? 'none')));
        $source = $this->normalizeDecisionSource((string) ($module['source_raw'] ?? 'flag'));
        $enabled = (bool) ($module['has_access_raw'] ?? false);
        $reason = $enabled ? 'enabled' : 'not_enabled';

        if (! (bool) ($module['tenant_allowed'] ?? true)) {
            return [
                'enabled' => false,
                'reason' => 'tenant_not_supported',
                'source' => 'flag',
                'cta' => 'none',
                'cta_routing' => $ctaRouting,
            ];
        }

        $channels = $this->normalizedStringList((array) ($module['channels'] ?? []));
        if (! $this->operatingModeSupportsChannels($operatingMode, $channels)) {
            return [
                'enabled' => false,
                'reason' => 'channel_not_supported',
                'source' => 'flag',
                'cta' => 'none',
                'cta_routing' => $ctaRouting,
            ];
        }

        $availabilityStatus = strtolower(trim((string) ($module['availability_status'] ?? 'available')));
        if (in_array($availabilityStatus, ['unavailable', 'disabled'], true) || $status === 'disabled') {
            return [
                'enabled' => false,
                'reason' => 'module_unavailable',
                'source' => 'flag',
                'cta' => 'none',
                'cta_routing' => $ctaRouting,
            ];
        }

        if ($enabled) {
            // Priced modules can require an explicit, currently valid commercial
            // grant. Self-service activation's pending_billing is never payment.
            $confirmedBilling = (array) ($module['confirmed_billing_statuses'] ?? []);
            if ($confirmedBilling !== [] && ! (bool) ($module['has_confirmed_addon'] ?? false)
                && ! in_array(strtolower((string) ($module['billing_status'] ?? '')), $confirmedBilling, true)) {
                $purchaseEnabled = \App\Support\Tenancy\CatalogPurchasePolicy::moduleEnabled((string) $module['module_key']);

                return [
                    'enabled' => false,
                    'reason' => $purchaseEnabled ? 'add_on_required' : 'rollout_pending',
                    'source' => 'flag',
                    'cta' => $purchaseEnabled ? 'add' : 'request',
                    'cta_routing' => $purchaseEnabled ? $ctaRouting : 'request_access',
                ];
            }
            foreach ((array) ($module['dependencies'] ?? []) as $dependencyKey) {
                $dependency = is_array($allModules[$dependencyKey] ?? null) ? $allModules[$dependencyKey] : null;
                if ($dependency === null || ! (bool) ($dependency['has_access_raw'] ?? false)) {
                    return [
                        'enabled' => false,
                        'reason' => 'dependency_not_enabled',
                        'source' => 'flag',
                        'cta' => $this->dependencyCta($dependencyKey, $allModules, $planKey),
                        'cta_routing' => $ctaRouting,
                    ];
                }
            }
        }

        if ($enabled) {
            if (($module['enabled_status'] ?? 'inherit') === 'disabled') {
                $reason = 'disabled_by_entitlement';
                $enabled = false;
                $source = 'override';
            } elseif (in_array((string) ($module['setup_status'] ?? 'not_started'), ['not_started', 'in_progress', 'blocked'], true)) {
                $reason = 'setup_required';
            }
        }

        if (! $enabled) {
            if (! \App\Support\Tenancy\CatalogPurchasePolicy::moduleEnabled((string) $module['module_key'])) {
                return ['enabled' => false, 'reason' => 'rollout_pending', 'source' => $source, 'cta' => 'request', 'cta_routing' => 'request_access'];
            }
            if ($source === 'override' || ($module['enabled_status'] ?? 'inherit') === 'disabled') {
                $reason = 'disabled_by_override';
            } elseif (($module['billing_mode'] ?? 'unavailable') === 'add_on') {
                $reason = 'add_on_required';
            } elseif (($module['billing_mode'] ?? 'unavailable') === 'custom') {
                $reason = 'contact_sales_required';
            } elseif ($this->moduleHasFutureStatus($status)) {
                $reason = 'rollout_pending';
            } else {
                $reason = 'plan_upgrade_required';
            }
        }

        return [
            'enabled' => $enabled,
            'reason' => $reason,
            'source' => $source,
            'cta' => $enabled ? 'none' : $this->ctaForReason($reason, $ctaRouting),
            'cta_routing' => $enabled ? 'none' : $ctaRouting,
        ];
    }

    /**
     * @param  array<string,mixed>  $definition
     * @param  array<string,mixed>  $moduleState
     * @return array<string,mixed>
     */
    protected function decisionForCapability(
        array $definition,
        array $moduleState,
        string $planKey,
        int $planPosition,
        bool $hasAiAlphaOverride
    ): array {
        $capabilityKey = strtolower(trim((string) ($definition['capability_key'] ?? '')));
        $moduleKey = strtolower(trim((string) ($definition['module_key'] ?? '')));
        $label = trim((string) ($definition['display_name'] ?? $capabilityKey));
        $description = trim((string) ($definition['description'] ?? ''));
        $requiresModuleAccess = (bool) ($definition['requires_module_access'] ?? true);
        $minimumPlan = $this->canonicalPlanKey((string) ($definition['minimum_plan'] ?? ''));
        $capabilityStatus = strtolower(trim((string) ($definition['status'] ?? 'live')));
        $minimumPlanPosition = $minimumPlan !== '' ? $this->planPosition($minimumPlan) : 0;
        $moduleSource = strtolower(trim((string) ($moduleState['source'] ?? 'flag')));
        $moduleReason = strtolower(trim((string) ($moduleState['reason'] ?? 'not_enabled')));
        $moduleCta = strtolower(trim((string) ($moduleState['cta'] ?? 'none')));
        $moduleUiState = strtolower(trim((string) ($moduleState['ui_state'] ?? 'locked')));
        $moduleSetupStatus = strtolower(trim((string) ($moduleState['setup_status'] ?? 'not_started')));
        $moduleAccess = (bool) ($moduleState['enabled'] ?? $moduleState['has_access'] ?? false);
        $isAiCapability = str_starts_with($capabilityKey, 'ai.');
        $bypassPlanRestrictions = $isAiCapability && ($hasAiAlphaOverride || $moduleSource === 'override');

        $comingSoon = $this->moduleHasFutureStatus($capabilityStatus);
        if (! $comingSoon) {
            $comingSoon = (bool) ($moduleState['coming_soon'] ?? false)
                && in_array($moduleUiState, ['coming_soon'], true);
        }

        if ($comingSoon && ! $bypassPlanRestrictions) {
            return [
                'capability_key' => $capabilityKey,
                'module_key' => $moduleKey,
                'label' => $label !== '' ? $label : $capabilityKey,
                'description' => $description,
                'status' => $capabilityStatus !== '' ? $capabilityStatus : 'roadmap',
                'minimum_plan' => $minimumPlan !== '' ? $minimumPlan : null,
                'plan_key' => $planKey,
                'has_access' => false,
                'enabled' => false,
                'ui_state' => 'coming_soon',
                'setup_status' => $moduleSetupStatus,
                'reason' => 'rollout_pending',
                'cta' => 'none',
                'source' => $moduleSource !== '' ? $moduleSource : 'flag',
                'access_sources' => array_values((array) ($moduleState['access_sources'] ?? [])),
                'tier_message' => 'Coming Soon',
                'alpha_override' => $hasAiAlphaOverride && $isAiCapability,
            ];
        }

        if ($requiresModuleAccess && ! $moduleAccess) {
            return [
                'capability_key' => $capabilityKey,
                'module_key' => $moduleKey,
                'label' => $label !== '' ? $label : $capabilityKey,
                'description' => $description,
                'status' => $capabilityStatus !== '' ? $capabilityStatus : 'live',
                'minimum_plan' => $minimumPlan !== '' ? $minimumPlan : null,
                'plan_key' => $planKey,
                'has_access' => false,
                'enabled' => false,
                'ui_state' => $moduleUiState !== '' ? $moduleUiState : 'locked',
                'setup_status' => $moduleSetupStatus,
                'reason' => $moduleReason !== '' ? $moduleReason : 'not_enabled',
                'cta' => $moduleCta !== '' ? $moduleCta : 'none',
                'source' => $moduleSource !== '' ? $moduleSource : 'flag',
                'access_sources' => array_values((array) ($moduleState['access_sources'] ?? [])),
                'tier_message' => $this->tierMessageForCapability(false, $moduleUiState, $moduleCta, $moduleReason),
                'alpha_override' => $hasAiAlphaOverride && $isAiCapability,
            ];
        }

        if (
            $minimumPlan !== ''
            && ! $bypassPlanRestrictions
            && $minimumPlanPosition > 0
            && $planPosition > 0
            && $planPosition < $minimumPlanPosition
        ) {
            return [
                'capability_key' => $capabilityKey,
                'module_key' => $moduleKey,
                'label' => $label !== '' ? $label : $capabilityKey,
                'description' => $description,
                'status' => $capabilityStatus !== '' ? $capabilityStatus : 'live',
                'minimum_plan' => $minimumPlan,
                'plan_key' => $planKey,
                'has_access' => false,
                'enabled' => false,
                'ui_state' => 'locked',
                'setup_status' => $moduleSetupStatus,
                'reason' => 'plan_upgrade_required',
                'cta' => 'upgrade',
                'source' => $moduleSource !== '' ? $moduleSource : 'flag',
                'access_sources' => array_values((array) ($moduleState['access_sources'] ?? [])),
                'tier_message' => 'Available with upgrade',
                'alpha_override' => $hasAiAlphaOverride && $isAiCapability,
            ];
        }

        $resolvedUiState = in_array($moduleUiState, ['setup_needed', 'active'], true)
            ? $moduleUiState
            : ($moduleSetupStatus === 'configured' ? 'active' : 'setup_needed');
        $reason = $resolvedUiState === 'setup_needed' ? 'setup_required' : 'enabled';

        return [
            'capability_key' => $capabilityKey,
            'module_key' => $moduleKey,
            'label' => $label !== '' ? $label : $capabilityKey,
            'description' => $description,
            'status' => $capabilityStatus !== '' ? $capabilityStatus : 'live',
            'minimum_plan' => $minimumPlan !== '' ? $minimumPlan : null,
            'plan_key' => $planKey,
            'has_access' => true,
            'enabled' => true,
            'ui_state' => $resolvedUiState,
            'setup_status' => $moduleSetupStatus,
            'reason' => $reason,
            'cta' => 'none',
            'source' => $moduleSource !== '' ? $moduleSource : 'flag',
            'access_sources' => array_values((array) ($moduleState['access_sources'] ?? [])),
            'tier_message' => 'Included in your plan',
            'alpha_override' => $hasAiAlphaOverride && $isAiCapability,
        ];
    }

    protected function tierMessageForCapability(bool $hasAccess, string $uiState, string $cta, string $reason): string
    {
        if ($hasAccess) {
            return 'Included in your plan';
        }

        if ($uiState === 'coming_soon' || $reason === 'rollout_pending') {
            return 'Coming Soon';
        }

        return match (strtolower(trim($cta))) {
            'upgrade' => 'Available with upgrade',
            'add' => 'Available as an add-on',
            'request' => 'Contact sales',
            default => in_array(strtolower(trim($reason)), ['contact_sales_required', 'module_unavailable', 'disabled_by_override', 'disabled_by_entitlement'], true)
                ? 'Contact sales'
                : 'Available with upgrade',
        };
    }

    protected function dependencyCta(string $dependencyKey, array $allModules, string $planKey): string
    {
        $dependency = is_array($allModules[$dependencyKey] ?? null) ? $allModules[$dependencyKey] : null;
        if ($dependency === null) {
            return 'none';
        }

        $billingMode = strtolower(trim((string) ($dependency['billing_mode'] ?? 'unavailable')));
        if ($billingMode === 'add_on') {
            return 'add';
        }

        return 'upgrade';
    }

    protected function ctaForReason(string $reason, string $ctaRouting): string
    {
        return match ($reason) {
            'add_on_required' => 'add',
            'contact_sales_required' => 'request',
            'rollout_pending' => $this->normalizeCta($ctaRouting),
            'channel_not_supported',
            'module_unavailable',
            'dependency_not_enabled' => $this->normalizeCta($ctaRouting),
            default => $this->normalizeCta($ctaRouting),
        };
    }

    protected function normalizeCta(string $ctaRouting): string
    {
        return match (strtolower(trim($ctaRouting))) {
            'upgrade_plan' => 'upgrade',
            'add_module' => 'add',
            'request_access', 'contact_sales' => 'request',
            default => 'none',
        };
    }

    protected function uiState(bool $enabled, string $setupStatus, bool $comingSoon, string $reason): string
    {
        if ($comingSoon || $reason === 'rollout_pending') {
            return 'coming_soon';
        }

        if (! $enabled) {
            return 'locked';
        }

        return $setupStatus === 'configured'
            ? 'active'
            : 'setup_needed';
    }

    protected function upgradePromptEligible(bool $enabled, bool $comingSoon, bool $supportsUpgradePrompt, string $cta): bool
    {
        if ($enabled || $comingSoon || ! $supportsUpgradePrompt) {
            return false;
        }

        return in_array($cta, ['upgrade', 'add'], true);
    }

    protected function moduleHasFutureStatus(string $status): bool
    {
        return in_array($status, ['placeholder', 'roadmap'], true);
    }

    protected function normalizeSetupStatus(string $status): string
    {
        $status = strtolower(trim($status));
        $allowed = (array) config('entitlements.setup_statuses', ['not_started', 'in_progress', 'configured', 'blocked']);

        return in_array($status, $allowed, true) ? $status : 'not_started';
    }

    protected function tenantSlugForId(?int $tenantId): ?string
    {
        if ($tenantId === null || $tenantId <= 0) {
            return null;
        }

        if (array_key_exists($tenantId, $this->tenantSlugCache)) {
            return $this->tenantSlugCache[$tenantId];
        }

        $slug = Tenant::query()->whereKey($tenantId)->value('slug');
        $normalized = strtolower(trim((string) $slug));

        return $this->tenantSlugCache[$tenantId] = $normalized !== '' ? $normalized : null;
    }

    /**
     * @param  array<string,mixed>  $definition
     */
    protected function tenantAllowedForDefinition(array $definition, ?string $tenantSlug): bool
    {
        $allowedTenantSlugs = $this->normalizedIdentifierList((array) ($definition['tenant_slugs'] ?? []));
        if ($allowedTenantSlugs === []) {
            return true;
        }

        return $tenantSlug !== null && in_array($tenantSlug, $allowedTenantSlugs, true);
    }

    protected function defaultPlanKey(): string
    {
        return strtolower(trim((string) config('entitlements.default_plan', 'starter')));
    }

    protected function canonicalPlanKey(string $planKey): string
    {
        $normalized = strtolower(trim($planKey));
        if ($normalized === '') {
            return $this->defaultPlanKey();
        }

        $alias = config('commercial.legacy_plan_aliases.'.$normalized);
        if (is_string($alias) && trim($alias) !== '') {
            return strtolower(trim($alias));
        }

        return $normalized;
    }

    protected function canonicalModuleKey(string $moduleKey): string
    {
        $normalized = strtolower(trim($moduleKey));
        if ($normalized === '') {
            return '';
        }

        $alias = config('module_catalog.legacy.module_aliases.'.$normalized);
        if (is_string($alias) && trim($alias) !== '') {
            return strtolower(trim($alias));
        }

        return $normalized;
    }

    protected function canonicalCapabilityKey(string $capabilityKey): string
    {
        return strtolower(trim($capabilityKey));
    }

    /**
     * @return array<string,mixed>
     */
    protected function defaultCapabilityState(string $capabilityKey, string $planKey): array
    {
        return [
            'capability_key' => $capabilityKey,
            'module_key' => '',
            'label' => $capabilityKey,
            'description' => '',
            'status' => 'disabled',
            'minimum_plan' => null,
            'plan_key' => $planKey,
            'has_access' => false,
            'enabled' => false,
            'ui_state' => 'locked',
            'setup_status' => 'not_started',
            'reason' => 'not_enabled',
            'cta' => 'none',
            'source' => 'flag',
            'access_sources' => ['none'],
            'tier_message' => 'Available with upgrade',
            'alpha_override' => false,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    protected function capabilityDefinition(string $capabilityKey): array
    {
        $catalog = $this->capabilityCatalog();
        $definition = is_array($catalog[$capabilityKey] ?? null)
            ? (array) $catalog[$capabilityKey]
            : [];
        if ($definition === []) {
            return [];
        }

        $moduleHint = explode('.', $capabilityKey)[0] ?? '';
        $moduleKey = $this->canonicalModuleKey((string) ($definition['module_key'] ?? $moduleHint));
        if ($moduleKey === '') {
            return [];
        }

        $status = strtolower(trim((string) ($definition['status'] ?? data_get(config('module_catalog.modules'), $moduleKey.'.status', 'live'))));
        $minimumPlan = strtolower(trim((string) ($definition['minimum_plan'] ?? '')));
        if ($minimumPlan !== '') {
            $minimumPlan = $this->canonicalPlanKey($minimumPlan);
        }

        return [
            'capability_key' => $capabilityKey,
            'module_key' => $moduleKey,
            'display_name' => trim((string) ($definition['display_name'] ?? $capabilityKey)),
            'description' => trim((string) ($definition['description'] ?? '')),
            'status' => $status !== '' ? $status : 'live',
            'minimum_plan' => $minimumPlan,
            'requires_module_access' => (bool) ($definition['requires_module_access'] ?? true),
        ];
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function capabilityCatalog(): array
    {
        if ($this->capabilityCatalog !== []) {
            return $this->capabilityCatalog;
        }

        $configured = (array) config('module_catalog.capabilities', []);
        $normalized = [];
        foreach ($configured as $key => $value) {
            $normalizedKey = $this->canonicalCapabilityKey((string) $key);
            if ($normalizedKey === '' || ! is_array($value)) {
                continue;
            }

            $normalized[$normalizedKey] = (array) $value;
        }

        $this->capabilityCatalog = $normalized;

        return $this->capabilityCatalog;
    }

    protected function planPosition(string $planKey): int
    {
        $canonical = $this->canonicalPlanKey($planKey);
        $position = (int) data_get(config('module_catalog.plans'), $canonical.'.position', 0);

        return $position > 0 ? $position : 0;
    }

    protected function defaultOperatingMode(): string
    {
        return strtolower(trim((string) config('entitlements.default_operating_mode', 'shopify')));
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function moduleCatalog(): array
    {
        if ($this->moduleCatalog !== []) {
            return $this->moduleCatalog;
        }

        $configured = (array) config('entitlements.modules', []);
        $normalized = [];
        foreach ($configured as $key => $value) {
            $normalizedKey = $this->canonicalModuleKey((string) $key);
            if ($normalizedKey === '' || ! is_array($value)) {
                continue;
            }
            $normalized[$normalizedKey] = $value;
        }

        $this->moduleCatalog = $normalized;

        return $this->moduleCatalog;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function planCatalog(): array
    {
        if ($this->planCatalog !== []) {
            return $this->planCatalog;
        }

        $configured = (array) config('entitlements.plans', []);
        $normalized = [];
        foreach ($configured as $key => $value) {
            $normalizedKey = strtolower(trim((string) $key));
            if ($normalizedKey === '' || ! is_array($value)) {
                continue;
            }
            $normalized[$normalizedKey] = $value;
        }

        $this->planCatalog = $normalized;

        return $this->planCatalog;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    protected function addonCatalog(): array
    {
        if ($this->addonCatalog !== []) {
            return $this->addonCatalog;
        }

        $configured = (array) config('entitlements.addons', []);
        $normalized = [];
        foreach ($configured as $key => $value) {
            $normalizedKey = strtolower(trim((string) $key));
            if ($normalizedKey === '' || ! is_array($value)) {
                continue;
            }
            $normalized[$normalizedKey] = $value;
        }

        $this->addonCatalog = $normalized;

        return $this->addonCatalog;
    }

    /**
     * @return array<string,mixed>
     */
    protected function moduleDefinition(string $moduleKey): array
    {
        $catalog = $this->moduleCatalog();
        $definition = is_array($catalog[$moduleKey] ?? null) ? (array) $catalog[$moduleKey] : [];
        $canonical = is_array(config('module_catalog.modules.'.$moduleKey))
            ? (array) config('module_catalog.modules.'.$moduleKey)
            : [];

        $canonicalString = static function (string $key, ?string $fallback = null) use ($canonical, $definition): string {
            if (array_key_exists($key, $canonical)) {
                return (string) $canonical[$key];
            }

            if (array_key_exists($key, $definition)) {
                return (string) $definition[$key];
            }

            return (string) ($fallback ?? '');
        };

        $canonicalArray = static function (string $key, array $fallback = []) use ($canonical, $definition): array {
            if (array_key_exists($key, $canonical) && is_array($canonical[$key])) {
                return (array) $canonical[$key];
            }

            if (array_key_exists($key, $definition) && is_array($definition[$key])) {
                return (array) $definition[$key];
            }

            return $fallback;
        };

        $canonicalBool = static function (string $key, bool $fallback = false) use ($canonical, $definition): bool {
            if (array_key_exists($key, $canonical)) {
                return (bool) $canonical[$key];
            }

            if (array_key_exists($key, $definition)) {
                return (bool) $definition[$key];
            }

            return $fallback;
        };

        return [
            'label' => (string) ($definition['label'] ?? $canonical['display_name'] ?? $moduleKey),
            'description' => $canonicalString('description'),
            'classification' => (string) ($definition['classification'] ?? $canonical['classification'] ?? 'shared-core'),
            'default_setup_status' => (string) ($definition['default_setup_status'] ?? $canonical['default_setup_status'] ?? 'not_started'),
            'coming_soon' => (bool) ($definition['coming_soon'] ?? false),
            'supports_upgrade_prompt' => (bool) ($definition['supports_upgrade_prompt'] ?? true),
            'status' => $canonicalString('status', 'disabled'),
            'channels' => $canonicalArray('channels'),
            'tenant_slugs' => $canonicalArray('tenant_slugs'),
            'shopify_store_keys' => $canonicalArray('shopify_store_keys'),
            'shopify_embedded_surfaces' => $canonicalArray('shopify_embedded_surfaces'),
            'required_shopify_store_role' => $canonicalString('required_shopify_store_role'),
            'billing_mode' => $canonicalString('billing_mode', 'unavailable'),
            'confirmed_billing_statuses' => $canonicalArray('confirmed_billing_statuses'),
            'confirmed_addon_sources' => $canonicalArray('confirmed_addon_sources'),
            'dependencies' => $canonicalArray('dependencies'),
            'capabilities' => $canonicalArray('capabilities'),
            'visibility' => $canonicalArray('visibility'),
            'cta_routing' => $canonicalString('cta_routing', 'none'),
            'market_state' => $canonicalString('market_state', 'INTERNAL_ONLY'),
            'default_enabled' => $canonicalBool('default_enabled'),
        ];
    }

    /**
     * @return array<int,string>
     */
    protected function planIncludes(string $planKey): array
    {
        $plans = $this->planCatalog();
        $resolvedKey = array_key_exists($planKey, $plans) ? $planKey : $this->defaultPlanKey();
        $plan = $plans[$resolvedKey] ?? [];
        $includes = is_array($plan['includes'] ?? null) ? $plan['includes'] : [];

        return $this->normalizedStringList($includes);
    }

    /**
     * @return array<int,string>
     */
    protected function addonIncludes(string $addonKey): array
    {
        $addons = $this->addonCatalog();
        $addon = $addons[$addonKey] ?? [];
        $includes = is_array($addon['includes'] ?? null) ? $addon['includes'] : [];

        return $this->normalizedStringList($includes);
    }

    /**
     * @param  array<int,mixed>  $values
     * @return array<int,string>
     */
    protected function normalizedStringList(array $values): array
    {
        return array_values(array_filter(array_map(function ($value): string {
            $normalized = strtolower(trim((string) $value));

            return $this->canonicalModuleKey($normalized);
        }, $values)));
    }

    /**
     * @param  array<int,mixed>  $values
     * @return array<int,string>
     */
    protected function normalizedIdentifierList(array $values): array
    {
        return array_values(array_filter(array_unique(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            $values
        ))));
    }

    /**
     * @param  array<int,mixed>  $values
     * @return array<int,string>
     */
    protected function normalizedCapabilityList(array $values): array
    {
        return array_values(array_filter(array_unique(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            $values
        ))));
    }

    /**
     * @param  array<int,string>  $channels
     */
    protected function operatingModeSupportsChannels(string $operatingMode, array $channels): bool
    {
        if ($channels === [] || in_array('both', $channels, true)) {
            return true;
        }

        $normalizedMode = strtolower(trim($operatingMode));

        if ($normalizedMode === 'shopify') {
            return in_array('shopify', $channels, true);
        }

        return in_array('backstage', $channels, true);
    }

    protected function normalizeDecisionSource(string $source): string
    {
        return match (strtolower(trim($source))) {
            'plan', 'addon', 'override', 'flag' => strtolower(trim($source)),
            'manual', 'landlord_console', 'entitlement', 'contract', 'purchase', 'modern_forestry_default' => 'override',
            default => 'flag',
        };
    }

    protected function nullableString(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    protected function hasTable(string $table): bool
    {
        return $this->schemaCapabilities->hasTable($table);
    }
}
