<?php

namespace App\Services\Billing;

use App\Models\Tenant;
use App\Models\TenantPaymentAccount;

/**
 * Safety boundary for the customer-to-tenant Stripe Connect lane.
 *
 * This never authorizes the platform's direct-invoice lane. A tenant must pass
 * every gate below before Connect onboarding or customer collection is exposed.
 */
class TenantPaymentsReadinessService
{
    /** @return array{ready:bool, blockers:array<int,string>, account:?TenantPaymentAccount} */
    public function readinessFor(Tenant $tenant, bool $requireConnectedAccount = true, bool $requireVerifiedLiveWebhooks = true, bool $requireVerifiedDirectWebhooks = true): array
    {
        return $this->readiness($tenant, $requireConnectedAccount, $requireVerifiedLiveWebhooks, false, requireVerifiedDirectWebhooks: $requireVerifiedDirectWebhooks);
    }

    /** Only the native Website storefront may use the separately gated paid cohort. */
    public function readinessForWebsite(Tenant $tenant): array
    {
        return $this->readiness($tenant, true, true, false, true);
    }

    private function readiness(Tenant $tenant, bool $requireConnectedAccount, bool $requireVerifiedLiveWebhooks, bool $setupOnly, bool $websiteCollection = false, bool $requireVerifiedDirectWebhooks = true): array
    {
        $blockers = [];
        if (app(\App\Services\Onboarding\SelfServiceTrialService::class)->unpaidTrialForTenant($tenant)) {
            $blockers[] = 'Activate your Everbranch plan before enabling customer payment collection.';
        }
        $settings = (array) config('commercial.billing_readiness.tenant_payments', []);

        if (! (bool) ($settings['enabled'] ?? false)) {
            $blockers[] = 'Everbranch Billing is locked globally.';
        }

        $allowed = array_values(array_filter(array_map('strval', (array) ($settings['tenant_slugs'] ?? []))));
        if (! in_array('*', $allowed, true) && ! in_array((string) $tenant->slug, $allowed, true)
            && ! ($setupOnly && app(TenantPaymentSetupAccess::class)->selfServiceSetupEnabledFor($tenant))
            && ! ($websiteCollection && app(SelfServiceWebsiteCollectionAccess::class)->allows($tenant))) {
            $blockers[] = 'Everbranch Billing is not approved for this workspace.';
        }

        $secret = trim((string) config('services.stripe.secret'));
        if (! str_starts_with($secret, 'sk_test_') && ! str_starts_with($secret, 'sk_live_')) {
            $blockers[] = 'Stripe is not configured.';
        }
        if ($requireVerifiedLiveWebhooks && str_starts_with($secret, 'sk_live_') && ! (bool) ($settings['connect_webhooks_verified'] ?? false)) {
            $blockers[] = 'Stripe Connect webhooks have not been verified.';
        }
        if ((bool) ($settings['automatic_tax_enabled'] ?? false) && ! (bool) ($settings['tax_decision_confirmed'] ?? false)) {
            $blockers[] = 'The tenant-payment tax decision has not been confirmed.';
        }

        // Do not rely on a relationship cached before hosted onboarding or a
        // webhook update; collection readiness must see the current database row.
        $account = $tenant->paymentAccount()->first();
        if ($requireVerifiedLiveWebhooks && $requireVerifiedDirectWebhooks && str_starts_with($secret, 'sk_live_') && $account?->routingMode() === 'direct'
            && ! config('tenant_payments.stripe_direct_webhooks_verified')) {
            $blockers[] = 'Business-account payment callbacks have not been verified.';
        }
        if ($requireConnectedAccount && ! $account?->isReady()) {
            $blockers[] = 'The tenant has not completed verified Stripe Connect onboarding and payouts.';
        }

        return ['ready' => $blockers === [], 'blockers' => $blockers, 'account' => $account];
    }

    public function canStartOnboarding(Tenant $tenant): bool
    {
        // An account must exist before a live payment/refund can verify webhooks.
        // Keep collection gated separately by the full readiness check.
        return $this->readiness($tenant, requireConnectedAccount: false, requireVerifiedLiveWebhooks: false, setupOnly: true)['ready'];
    }

    public function canCollectCustomerPayments(Tenant $tenant): bool
    {
        return $this->readinessFor($tenant)['ready'];
    }
}
