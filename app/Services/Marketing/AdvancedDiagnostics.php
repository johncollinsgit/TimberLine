<?php

namespace App\Services\Marketing;

use App\Models\MarketingEmailDelivery;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Carbon\CarbonImmutable;
use Generator;

/** Read stored delivery evidence only. Never query a provider or expose its raw response. */
final class AdvancedDiagnostics
{
    public const FILTERS = [
        'issues' => 'Needs review',
        'all' => 'All attempts',
        'failed' => 'Failed',
        'bounced' => 'Bounced',
        'unsupported' => 'Unsupported',
        'unknown' => 'Unconfirmed',
    ];

    public function __construct(
        private TenantModuleAccessResolver $modules,
        private SelfServiceTrialService $trials,
        private BirthdayEmailDeliveryStatusNormalizer $statuses,
        private MarketingEmailDeliveryProviderContext $providers,
    ) {}

    public function available(Tenant $tenant, User $user): bool
    {
        if (! $user->is_active || ! $user->email_verified_at
            || ! in_array($user->role, ['admin', 'manager', 'marketing_manager'], true)
            || ! $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)
                ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'])->exists()
            || $this->trials->unpaidTrialForTenant($tenant)) {
            return false;
        }
        $access = $this->modules->resolveCapabilitiesForTenant($tenant->id, ['reporting.analytics', 'diagnostics.advanced']);
        foreach (['reporting.analytics', 'diagnostics.advanced'] as $capability) {
            if (empty($access[$capability]['enabled']) || ($access[$capability]['setup_status'] ?? '') === 'blocked') {
                return false;
            }
        }

        return true;
    }

    public function canFilterCustomers(Tenant $tenant): bool
    {
        return $this->modules->canAccess($tenant->id, 'customers');
    }

    /** @return Generator<int, array{reference:string, attempted:string, outcome:string, setup:string, action:string}> */
    public function rows(Tenant $tenant, array $filters): Generator
    {
        $tenantId = $tenant->id;
        $deliveries = MarketingEmailDelivery::query()->forTenantId($tenantId)
            ->where('created_at', '>=', CarbonImmutable::parse($filters['from'], 'UTC'))
            ->where('created_at', '<', CarbonImmutable::parse($filters['to'], 'UTC')->addDay())
            ->where(fn ($q) => $q->whereNull('marketing_profile_id')
                ->orWhereHas('profile', fn ($profiles) => $profiles->where('tenant_id', $tenantId)))
            ->where(fn ($q) => $q->whereNull('marketing_campaign_recipient_id')
                ->orWhereHas('recipient', fn ($recipients) => $recipients
                    ->whereHas('campaign', fn ($campaigns) => $campaigns->where('tenant_id', $tenantId))
                    ->whereHas('profile', fn ($profiles) => $profiles->where('tenant_id', $tenantId))))
            ->when($filters['customer'] ?? null, fn ($q, $customer) => $q->where('marketing_profile_id', $customer))
            ->select(['id', 'created_at', 'status', 'provider', 'sent_at', 'delivered_at', 'opened_at',
                'clicked_at', 'failed_at', 'raw_payload', 'metadata']);

        foreach ($deliveries->lazyByIdDesc(200) as $delivery) {
            if (data_get($delivery->raw_payload, 'dry_run') || data_get($delivery->raw_payload, 'provider_result.dry_run')) {
                continue;
            }
            $outcome = $this->statuses->normalize($delivery)['normalized_status'];
            if ($outcome === 'attempted' && $delivery->status === 'unknown') {
                $outcome = 'unknown';
            }
            $filter = $filters['status'];
            if ($filter === 'issues' ? ! isset(self::FILTERS[$outcome]) : ($filter !== 'all' && $outcome !== $filter)) {
                continue;
            }

            $context = $this->providers->resolveFromDelivery($delivery);
            // Keep this allowlist identical on screen and in the support CSV. Addresses,
            // subjects, secrets, provider IDs, raw payloads and free text stay private.
            yield [
                'reference' => 'DEL-'.(int) $delivery->id,
                'attempted' => $delivery->created_at->utc()->format('Y-m-d H:i:s'),
                'outcome' => self::FILTERS[$outcome] ?? ucfirst($outcome),
                'setup' => $context['provider_readiness_status_label'],
                'action' => match (true) {
                    $outcome === 'unknown' => 'Confirm delivery with support before retrying.',
                    $outcome === 'bounced' => 'Check the address and suppression history.',
                    $outcome === 'unsupported' => 'Check which email actions your provider supports.',
                    $outcome === 'failed' && in_array($context['provider_readiness_status'], ['error', 'incomplete', 'not_configured'], true) => 'Check the sender setup and domain verification.',
                    $outcome === 'failed' => 'Share the delivery reference with support.',
                    in_array($outcome, ['sent', 'attempted'], true) => 'Check for a later delivery update.',
                    default => 'No action needed.',
                },
            ];
        }
    }
}
