<?php

namespace App\Services\Onboarding;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\LandlordCommercialConfigService;
use App\Services\Tenancy\TenantBlueprintProfileService;
use App\Services\Tenancy\TenantBrandProfileService;
use App\Services\Tenancy\TenantModuleCatalogService;
use App\Support\Onboarding\UsBusinessConfirmation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Creates a brand-new self-serve workspace (tenant) for a first-login user and
 * personalizes it from their onboarding answers.
 *
 * Doctrine: the module picks and blueprint are INTENT/RECOMMENDATION ONLY. This
 * provisioner records the picks as `setup_status.module_interests` and never
 * enables modules, grants entitlements, runs imports, or starts billing. The
 * workspace is created on the free `base` plan (whatever it enables by default).
 */
class FirstLoginWorkspaceProvisioner
{
    public function __construct(
        private readonly TenantBlueprintProfileService $blueprintService,
        private readonly LandlordCommercialConfigService $commercialService,
        private readonly TenantSetupStatusService $setupStatusService,
        private readonly TenantOnboardingBlueprintStore $blueprintStore,
        private readonly TenantModuleCatalogService $moduleCatalogService,
        private readonly TenantBrandProfileService $brandProfileService,
    ) {}

    /**
     * @param  array<int,string>  $selectedModuleKeys  module picks, recorded as interests only
     * @param  array<string,mixed>  $guideAnswers
     * @return array{tenant_id:int,tenant_slug:string}
     */
    public function provision(
        User $user,
        string $workspaceName,
        string $templateKey,
        array $selectedModuleKeys,
        array $guideAnswers
    ): array {
        $tenantId = null;
        $tenantSlug = null;

        DB::transaction(function () use (
            $user,
            $workspaceName,
            $templateKey,
            $selectedModuleKeys,
            $guideAnswers,
            &$tenantId,
            &$tenantSlug
        ): void {
            // Serialize repeated submissions for the same account before creating anything.
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (in_array((string) $user->requested_via, ['self_service_registration', 'google'], true) && (! $user->is_active || ! $user->hasVerifiedEmail())) {
                throw ValidationException::withMessages(['email' => 'Verify your email before creating a workspace.']);
            }
            $existing = $user->tenants()->orderBy('tenants.id')->first();
            if ($existing) {
                $tenantId = (int) $existing->id;
                $tenantSlug = (string) $existing->slug;

                return;
            }
            $selfService = config('self_service.registration_enabled')
                && in_array((string) $user->requested_via, ['self_service_registration', 'google'], true);
            if ($selfService && ($guideAnswers['us_business'] ?? false) !== true) {
                throw ValidationException::withMessages(['us_business' => UsBusinessConfirmation::MESSAGES['us_business.accepted']]);
            }
            if (! in_array((string) $user->role, ['admin', 'manager', 'marketing_manager', 'platform_admin'], true)) {
                $user->forceFill([
                    'role' => 'admin',
                    'is_active' => true,
                    'approved_at' => $user->approved_at ?? now(),
                ])->save();
            }

            if (Schema::hasColumn('users', 'onboarding_guide_answers')) {
                $user->forceFill(['onboarding_guide_answers' => $guideAnswers])->save();
            }

            $tenant = Tenant::query()->create([
                'name' => $workspaceName,
                'slug' => $this->uniqueTenantSlug($workspaceName),
            ]);
            $tenantId = (int) $tenant->id;
            $tenantSlug = (string) $tenant->slug;

            $tenant->users()->syncWithoutDetaching([
                (int) $user->id => [
                    'role' => 'admin',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            $this->brandProfileService->ensureForTenant($tenant, $user);

            $profile = $this->commercialService->assignTenantPlan(
                tenantId: $tenantId,
                planKey: 'base',
                operatingMode: 'direct',
                source: 'self_serve_first_login',
                actorId: (int) $user->id
            );

            $normalizedTemplate = $this->blueprintService->blueprintFromInput([
                'business_template' => $templateKey,
            ])['business_template'] ?? $templateKey;

            $blueprint = $this->blueprintService->blueprintFromInput([
                'business_template' => $normalizedTemplate,
                'operating_mode' => 'direct',
                'data_source_preference' => 'manual',
            ]);
            $blueprint['blueprint_review_status'] = 'reviewed';
            $blueprint['blueprint_review_status_label'] = 'Reviewed';
            $blueprint['blueprint_reviewed_by'] = (int) $user->id;
            $blueprint['blueprint_reviewed_at'] = now()->toIso8601String();

            $setupStatus = $this->setupStatusService->forTenant($tenant);
            $this->blueprintService->applyBlueprint($tenant, $profile->refresh(), $setupStatus, $blueprint, 'production', true);

            // Only this fresh-workspace path can enroll a new self-service buyer.
            // Existing workspaces and signed agreements never acquire this marker.
            if ($selfService) {
                $tenant->users()->updateExistingPivot((int) $user->id, ['role' => 'owner']);
                $profile->refresh()->forceFill(['metadata' => [
                    ...(array) $profile->metadata,
                    'self_service_registration' => true,
                    ...UsBusinessConfirmation::metadata(),
                    ...(($guideAnswers['store_start'] ?? false) === true ? ['self_service_offer' => 'store'] : []),
                    'self_service_owner_id' => (int) $user->id,
                    'self_service_registered_at' => now()->toIso8601String(),
                ]])->save();
                app(\App\Services\Tenancy\LandlordOperatorActionAuditService::class)->record(
                    (int) $tenant->id, (int) $user->id, 'self_service.workspace_created',
                    targetType: 'tenant_access_profile', targetId: $profile->id,
                    afterState: ['plan_key' => 'base', 'self_service_registration' => true]
                );
                app(SelfServiceTrialService::class)->startForFreshWorkspace($tenant, $user);
            }

            // Module picks are INTENT ONLY — recorded as interests, never enabled.
            if ($selectedModuleKeys !== []) {
                $setupStatus->refresh();
                $setupStatus->module_interests = array_values(array_unique($selectedModuleKeys));
                $setupStatus->save();
            }

            $finalPayload = $this->finalBlueprintPayload($tenant, $normalizedTemplate, $blueprint, $guideAnswers, $selectedModuleKeys);
            $this->blueprintStore->finalize($tenantId, $finalPayload, (int) $user->id, [
                'source' => 'self_serve_first_login',
            ]);
        });

        if (! is_int($tenantId) || $tenantId <= 0 || ! is_string($tenantSlug)) {
            throw new RuntimeException('Workspace creation did not complete.');
        }

        return ['tenant_id' => $tenantId, 'tenant_slug' => $tenantSlug];
    }

    public function uniqueTenantSlug(string $name): string
    {
        // Keep an included address within DNS label limits and away from the
        // platform's own hosts before creating a customer's workspace.
        $base = rtrim(Str::limit(Str::slug($name), 48, ''), '-');
        $base = $base !== '' ? $base : 'workspace';
        $hosts = app(\App\Support\Tenancy\TenantHostBuilder::class);
        $platformHosts = array_filter([
            $hosts->canonicalLandlordHost(), $hosts->canonicalPublicHost(),
            (string) config('managed_website.custom_domain_target', ''),
            ...(array) config('tenancy.landlord.hosts', []),
            ...(array) config('tenancy.domains.legacy.public_hosts', []),
            ...(array) config('tenancy.domains.legacy.landlord_hosts', []),
            ...array_keys((array) config('tenancy.auth.host_map', [])),
        ]);
        $reserved = ['www', 'app', 'admin', 'landlord', 'backstage', 'sites'];
        foreach ($platformHosts as $host) {
            $host = strtolower(rtrim(trim((string) $host), '.'));
            $suffix = '.'.$hosts->baseDomain();
            if (str_ends_with($host, $suffix)) {
                $label = substr($host, 0, -strlen($suffix));
                if ($label !== '' && ! str_contains($label, '.')) {
                    $reserved[] = $label;
                }
            }
        }
        $slug = $base;
        $index = 2;

        while (in_array($slug, $reserved, true) || Tenant::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$index;
            $index++;
        }

        return $slug;
    }

    /**
     * @param  array<string,mixed>  $blueprint
     * @param  array<string,mixed>  $guideAnswers
     * @param  array<int,string>  $selectedModuleKeys
     * @return array<string,mixed>
     */
    protected function finalBlueprintPayload(Tenant $tenant, string $templateKey, array $blueprint, array $guideAnswers, array $selectedModuleKeys): array
    {
        $selectedModules = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            (array) ($blueprint['starter_modules'] ?? [])
        ))));
        $selectedModules = array_values(array_unique(array_merge($selectedModules, $selectedModuleKeys)));
        $selectedModules = array_values(array_intersect($selectedModules, [
            'customers', 'field_service', 'reporting', 'messaging', 'lead_capture',
            'email', 'sms', 'integrations', 'uploads', 'shopify', 'quickbooks',
            'square', 'workflow_automations', 'ai', 'notifications', 'campaigns',
            'settings', 'mobile_connection',
        ]));
        $selectedModules = array_values(array_intersect($selectedModules, $this->safePublicModuleKeys()));
        $selectedModules = array_values(array_diff($selectedModules, $this->setupInterestOnlyModuleKeys()));

        return [
            'rail' => 'direct',
            'account_mode' => 'production',
            // Final snapshots retain their established commercial template keys;
            // the selected business preset remains in the first-login answers.
            'template_key' => match ($templateKey) {
                'candle_maker' => 'candle',
                'custom' => 'generic',
                default => $templateKey,
            },
            'desired_outcome_first' => (string) ($blueprint['primary_outcome'] ?? 'Launch the workspace'),
            'selected_modules' => $selectedModules,
            'data_source' => 'manual',
            'setup_preferences' => [
                'label_overrides' => [],
                'client_brand' => [
                    'display_name' => (string) $tenant->name,
                    'logo_alt' => (string) $tenant->name,
                ],
            ],
            'mobile_intent' => [
                'needs_mobile_access' => true,
                'mobile_roles_needed' => ['field_staff'],
                'mobile_jobs_requested' => ['prioritize_work', 'update_production_progress', 'photos_uploads', 'quick_notes'],
                'mobile_priority' => 'high',
            ],
            'first_login_guide' => $guideAnswers,
        ];
    }

    /**
     * Final onboarding blueprints can only reference modules visible on the
     * safe public catalog. Roadmap connector requests remain in the user's guide
     * answers and setup interests for concierge follow-up.
     *
     * @return array<int,string>
     */
    protected function safePublicModuleKeys(): array
    {
        $payload = $this->moduleCatalogService->publicCatalogPayload();

        return collect((array) ($payload['modules'] ?? []))
            ->map(fn (mixed $module): string => is_array($module) ? strtolower(trim((string) ($module['key'] ?? ''))) : '')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Connector choices collect setup intent but require a separate owner/admin
     * entitlement and provider authorization after the workspace exists.
     *
     * @return array<int,string>
     */
    protected function setupInterestOnlyModuleKeys(): array
    {
        return ['quickbooks'];
    }
}
