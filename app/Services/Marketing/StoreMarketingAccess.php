<?php

namespace App\Services\Marketing;

use App\Services\Billing\SelfServiceOffer;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Tenancy\TenantModuleAccessResolver;

final class StoreMarketingAccess
{
    public function __construct(
        private TenantModuleAccessResolver $modules,
        private SelfServicePurchaseEligibility $purchases,
    ) {}

    /** @return array{store:bool,sms:bool,email:bool,campaigns:bool} */
    public function permissions(?int $tenantId): array
    {
        // Other agreements keep their existing role and tenant checks.
        if (! $tenantId || (SelfServiceOffer::forTenant($tenantId)['key'] ?? null) !== 'store') {
            return ['store' => false, 'sms' => true, 'email' => true, 'campaigns' => true];
        }

        $enabled = $this->purchases->paidForTenant($tenantId)
            ? $this->modules->resolveForTenant($tenantId, ['sms', 'bulk_email_marketing', 'campaigns'])['modules']
            : [];

        // Direct customer replies and a mailbox do not grant a marketing channel.
        return [
            'store' => true,
            'sms' => (bool) ($enabled['sms']['enabled'] ?? false),
            'email' => (bool) ($enabled['bulk_email_marketing']['enabled'] ?? false),
            'campaigns' => (bool) ($enabled['campaigns']['enabled'] ?? false),
        ];
    }
}
