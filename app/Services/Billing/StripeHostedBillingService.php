<?php

namespace App\Services\Billing;

use App\Models\Tenant;
use App\Models\TenantAccessAddon;
use App\Models\TenantAccessProfile;
use App\Models\User;
use App\Services\Tenancy\LandlordCommercialConfigService;
use App\Services\Tenancy\LandlordOperatorActionAuditService;
use App\Services\Tenancy\TenantFinancialAccess;
use App\Support\Tenancy\CatalogPurchasePolicy;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class StripeHostedBillingService
{
    public function __construct(
        protected LandlordCommercialConfigService $commercialConfigService,
        protected LandlordOperatorActionAuditService $auditService,
        protected TenantHostBuilder $hostBuilder,
    ) {}

    /**
     * @param  array{
     *   preferred_plan_key:?string,
     *   addons_interest:array<int,string>,
     *   source:?string,
     *   captured_at:?string,
     *   access_request_id:?int
     * }  $billingInterest
     * @return array{ok:bool,url:?string,session_id:?string,message:?string}
     */
    public function createCheckoutSession(Tenant $tenant, User $actor, array $billingInterest): array
    {
        if (SelfServiceOffer::forTenant($tenant) !== []) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Use Your plan to review this workspace’s subscription.'];
        }
        if (! $this->hostedBillingEnabled()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Hosted billing is not enabled.'];
        }

        if (! $this->stripeConfigured()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe is not configured.'];
        }

        $tenantId = (int) $tenant->id;
        $preferredPlanKey = strtolower(trim((string) ($billingInterest['preferred_plan_key'] ?? '')));
        if ($preferredPlanKey === '' || ! array_key_exists($preferredPlanKey, (array) config('module_catalog.plans', []))) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'A valid preferred tier is required to start checkout.'];
        }

        $addonsInterest = array_values(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            (array) ($billingInterest['addons_interest'] ?? [])
        ), static fn (string $value): bool => $value !== ''));

        foreach ($addonsInterest as $interest) {
            $candidate = str_starts_with($interest, 'addon.') ? substr($interest, 6) : $interest;
            if (is_array(config('module_catalog.addons.'.$candidate))
                && ! \App\Support\Tenancy\CatalogPurchasePolicy::addonEnabled($candidate)) {
                return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Purchasing this add-on is paused until servicing and billing are ready.'];
            }
        }

        $addonsInterest = array_values(array_unique(array_map(
            static fn (string $key): string => str_starts_with($key, 'addon.') ? substr($key, 6) : $key, $addonsInterest
        )));
        if ($denied = $this->addonReview($tenant, $actor, $addonsInterest)) {
            return $denied;
        }
        if (array_diff($addonsInterest, $this->eligibleAddonsForPlan($preferredPlanKey))) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Review the selected Branches for this plan before checkout.'];
        }
        $billingInterest['addons_interest'] = $addonsInterest;

        $stripeMapping = (array) config('commercial.stripe_mapping', []);
        $tierMap = is_array($stripeMapping['tiers'] ?? null) ? (array) $stripeMapping['tiers'] : [];
        $addonMap = is_array($stripeMapping['addons'] ?? null) ? (array) $stripeMapping['addons'] : [];

        $tierRow = is_array($tierMap[$preferredPlanKey] ?? null) ? (array) $tierMap[$preferredPlanKey] : [];
        $tierLookupKey = trim((string) ($tierRow['recurring_price_lookup_key'] ?? ''));
        if ($tierLookupKey === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe mapping missing for the selected tier.'];
        }

        $lookupKeys = [$tierLookupKey];
        $addonPrices = [];
        foreach ($addonsInterest as $addonKey) {
            $addonRow = is_array($addonMap[$addonKey] ?? null) ? (array) $addonMap[$addonKey] : [];
            $addonLookupKey = trim((string) ($addonRow['recurring_price_lookup_key'] ?? ''));
            if ($addonLookupKey === '') {
                return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe mapping missing for add-on: '.$addonKey];
            }
            if (in_array(strtolower($addonLookupKey), array_map('strtolower', $lookupKeys), true)) {
                return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Review the duplicate price mapping before checkout.'];
            }
            $lookupKeys[] = $addonLookupKey;
            $addonPrices[strtolower($addonLookupKey)] = config('module_catalog.addons.'.$addonKey.'.pricing.recurring_price_cents');
        }

        $resolved = $this->resolvePriceIdsByLookupKey($lookupKeys, $addonPrices);
        if (! ($resolved['ok'] ?? false)) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => (string) ($resolved['message'] ?? 'Stripe price lookup failed.')];
        }

        $priceIdsByLookupKey = is_array($resolved['price_ids_by_lookup_key'] ?? null) ? (array) $resolved['price_ids_by_lookup_key'] : [];
        $tierPriceId = trim((string) ($priceIdsByLookupKey[strtolower($tierLookupKey)] ?? ''));
        if ($tierPriceId === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe price resolution failed for the selected tier.'];
        }

        $lineItems = [
            ['price_id' => $tierPriceId, 'quantity' => 1],
        ];
        foreach ($addonsInterest as $addonKey) {
            $addonRow = is_array($addonMap[$addonKey] ?? null) ? (array) $addonMap[$addonKey] : [];
            $addonLookupKey = strtolower(trim((string) ($addonRow['recurring_price_lookup_key'] ?? '')));
            $addonPriceId = trim((string) ($priceIdsByLookupKey[$addonLookupKey] ?? ''));
            if ($addonLookupKey !== '' && $addonPriceId !== '') {
                $lineItems[] = ['price_id' => $addonPriceId, 'quantity' => 1];
            }
        }

        $successUrl = $this->tenantReturnUrl($tenant, 'success');
        $cancelUrl = $this->tenantReturnUrl($tenant, 'cancel');
        $successSessionSeparator = str_contains($successUrl, '?') ? '&' : '?';

        $commercialProfile = $this->commercialConfigService->tenantCommercialProfile($tenantId);
        $billingMapping = is_array($commercialProfile['billing_mapping'] ?? null)
            ? (array) $commercialProfile['billing_mapping']
            : [];
        $stripeCustomerReference = trim((string) data_get($billingMapping, 'stripe.customer_reference', ''));

        $metadata = $this->stripeMetadata($tenant, $actor, $billingInterest, [
            'checkout_plan_key' => $preferredPlanKey,
            'checkout_addons_interest' => $addonsInterest,
        ]);

        $payload = [
            'mode' => 'subscription',
            'success_url' => $successUrl.$successSessionSeparator.'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'client_reference_id' => 'tenant-'.$tenantId,
        ];

        if ($stripeCustomerReference !== '') {
            $payload['customer'] = $stripeCustomerReference;
        } else {
            $payload['customer_email'] = (string) ($actor->email ?? '');
        }

        foreach ($metadata as $key => $value) {
            $payload['metadata['.$key.']'] = $value;
            $payload['subscription_data[metadata]['.$key.']'] = $value;
        }

        foreach ($lineItems as $index => $item) {
            $payload['line_items['.$index.'][price]'] = (string) $item['price_id'];
            $payload['line_items['.$index.'][quantity]'] = (int) $item['quantity'];
        }

        $idempotencyKey = $this->checkoutIdempotencyKey($tenantId, $billingInterest);
        $response = $this->stripeRequest()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post($this->stripeApiBaseUrl().'/v1/checkout/sessions', $payload);

        $json = is_array($response->json()) ? $response->json() : [];
        if ($response->failed()) {
            $this->auditService->record(
                tenantId: $tenantId,
                actorUserId: (int) $actor->id,
                actionType: 'tenant_billing.hosted_checkout_session',
                status: 'failed',
                targetType: 'tenant',
                targetId: $tenantId,
                context: [
                    'stripe_status' => $response->status(),
                    'stripe_error' => trim((string) data_get($json, 'error.message', '')),
                ],
                beforeState: null,
                afterState: null,
            );

            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => $this->stripeErrorMessage($json, $response->status())];
        }

        $sessionId = trim((string) ($json['id'] ?? ''));
        $url = trim((string) ($json['url'] ?? ''));

        $this->auditService->record(
            tenantId: $tenantId,
            actorUserId: (int) $actor->id,
            actionType: 'tenant_billing.hosted_checkout_session',
            status: 'success',
            targetType: 'tenant',
            targetId: $tenantId,
            context: [
                'stripe_session_id' => $sessionId,
                'preferred_plan_key' => $preferredPlanKey,
                'addons_interest' => $addonsInterest,
            ],
            beforeState: null,
            afterState: null,
        );

        if ($sessionId === '' || $url === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe checkout session returned no redirect URL.'];
        }

        return ['ok' => true, 'url' => $url, 'session_id' => $sessionId, 'message' => null];
    }

    /**
     * Create a server-priced Stripe Checkout session for one canonical add-on.
     * Client-provided prices and line items are intentionally ignored.
     *
     * @return array{ok:bool,url:?string,session_id:?string,message:?string}
     */
    public function createAddonCheckoutSession(Tenant $tenant, User $actor, string $addonKey): array
    {
        $offer = SelfServiceOffer::forTenant($tenant);
        $modules = (array) config('module_catalog.addons.'.strtolower(trim($addonKey)).'.modules', []);
        if (\App\Support\Tenancy\CatalogPurchasePolicy::conflictsWithOffer($offer, addonKey: $addonKey)) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Review this Branch in Your plan before changing your subscription.'];
        }
        if (! $this->hostedBillingEnabled()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Hosted billing is not enabled.'];
        }

        if (! $this->stripeConfigured()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe is not configured.'];
        }

        $tenantId = (int) $tenant->id;
        $addonKey = strtolower(trim($addonKey));
        $addon = is_array(config('module_catalog.addons.'.$addonKey))
            ? (array) config('module_catalog.addons.'.$addonKey)
            : [];
        if ($addon === [] || strtolower(trim((string) ($addon['billing_mode'] ?? ''))) !== 'add_on') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'This add-on is not available for self-serve checkout.'];
        }
        if (! \App\Support\Tenancy\CatalogPurchasePolicy::addonEnabled($addonKey)) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Purchasing this add-on is paused until servicing and billing are ready.'];
        }

        if ($denied = $this->addonReview($tenant, $actor, [$addonKey])) {
            return $denied;
        }

        $planKey = strtolower(trim((string) TenantAccessProfile::query()
            ->where('tenant_id', $tenantId)
            ->value('plan_key')));
        if ($planKey === '') {
            $planKey = strtolower(trim((string) config('module_catalog.defaults.plan', 'starter')));
        }
        if (! in_array($addonKey, $this->eligibleAddonsForPlan($planKey), true)) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'This add-on is not available for the current plan.'];
        }

        // An enabled plan or individually granted branch can exist without a legacy addon row.
        $primary = in_array($addonKey, $modules, true) ? [$addonKey] : $modules;
        if ($primary !== []) {
            $states = app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->resolveForTenant($tenantId, $primary)['modules'];
            if (collect($primary)->every(fn ($key) => ! empty($states[$key]['enabled'])
                || (! empty($states[$key]['has_recorded_access']) && ($states[$key]['billing_status'] ?? null) !== 'pending_billing'))) {
                return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'This workspace already has access. Review your agreement before changing billing.'];
            }
        }

        $lookupKey = strtolower(trim((string) data_get($addon, 'stripe.recurring_price_lookup_key', '')));
        if ($lookupKey === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe mapping is missing for this add-on.'];
        }

        $resolved = $this->resolvePriceIdsByLookupKey([$lookupKey], [$lookupKey => data_get($addon, 'pricing.recurring_price_cents')]);
        $priceId = trim((string) data_get($resolved, 'price_ids_by_lookup_key.'.$lookupKey, ''));
        if (! ($resolved['ok'] ?? false) || $priceId === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => (string) ($resolved['message'] ?? 'Stripe price lookup failed.')];
        }

        $commercialProfile = $this->commercialConfigService->tenantCommercialProfile($tenantId);
        $stripeCustomerReference = trim((string) data_get($commercialProfile, 'billing_mapping.stripe.customer_reference', ''));
        $successUrl = $this->tenantReturnUrl($tenant, 'success');
        $cancelUrl = $this->tenantReturnUrl($tenant, 'cancel');
        $separator = str_contains($successUrl, '?') ? '&' : '?';
        $billingInterest = [
            'preferred_plan_key' => $planKey,
            'addons_interest' => [$addonKey],
            'source' => 'tenant_module_store',
            'access_request_id' => null,
        ];
        $metadata = $this->stripeMetadata($tenant, $actor, $billingInterest, [
            'purpose' => 'addon_checkout',
            'checkout_plan_key' => $planKey,
            'checkout_addons_interest' => $addonKey,
        ]);

        $payload = [
            'mode' => 'subscription',
            'success_url' => $successUrl.$separator.'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'client_reference_id' => 'tenant-'.$tenantId,
            'line_items[0][price]' => $priceId,
            'line_items[0][quantity]' => 1,
        ];
        if ($stripeCustomerReference !== '') {
            $payload['customer'] = $stripeCustomerReference;
        } else {
            $payload['customer_email'] = (string) ($actor->email ?? '');
        }
        foreach ($metadata as $key => $value) {
            $payload['metadata['.$key.']'] = $value;
            $payload['subscription_data[metadata]['.$key.']'] = $value;
        }

        $response = $this->stripeRequest()
            ->withHeaders(['Idempotency-Key' => sprintf('tenant-%d-addon-%s-checkout-v1', $tenantId, $addonKey)])
            ->post($this->stripeApiBaseUrl().'/v1/checkout/sessions', $payload);
        $json = is_array($response->json()) ? $response->json() : [];
        $sessionId = trim((string) ($json['id'] ?? ''));
        $url = trim((string) ($json['url'] ?? ''));

        $this->auditService->record(
            tenantId: $tenantId,
            actorUserId: (int) $actor->id,
            actionType: 'tenant_billing.addon_checkout_session',
            status: $response->successful() && $sessionId !== '' && $url !== '' ? 'success' : 'failed',
            targetType: 'tenant',
            targetId: $tenantId,
            context: [
                'stripe_status' => $response->status(),
                'stripe_session_id' => $sessionId,
                'addon_key' => $addonKey,
                'plan_key' => $planKey,
            ],
            beforeState: null,
            afterState: null,
        );

        if ($response->failed()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => $this->stripeErrorMessage($json, $response->status())];
        }
        if ($sessionId === '' || $url === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe checkout session returned no redirect URL.'];
        }

        return ['ok' => true, 'url' => $url, 'session_id' => $sessionId, 'message' => null];
    }

    /**
     * @return array{ok:bool,url:?string,session_id:?string,message:?string}
     */
    public function createBillingPortalSession(Tenant $tenant, User $actor): array
    {
        if (! $this->hostedBillingEnabled()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Hosted billing is not enabled.'];
        }

        if (! $this->stripeConfigured()) {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe is not configured.'];
        }

        $tenantId = (int) $tenant->id;
        $commercialProfile = $this->commercialConfigService->tenantCommercialProfile($tenantId);
        $billingMapping = is_array($commercialProfile['billing_mapping'] ?? null)
            ? (array) $commercialProfile['billing_mapping']
            : [];
        $stripeCustomerReference = trim((string) data_get($billingMapping, 'stripe.customer_reference', ''));

        if ($stripeCustomerReference === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'No Stripe customer reference is available for this tenant yet.'];
        }

        $returnUrl = $this->tenantReturnUrl($tenant, 'return');
        $payload = [
            'customer' => $stripeCustomerReference,
            'return_url' => $returnUrl,
        ];

        $idempotencyKey = sprintf('tenant-%d-portal-v1', $tenantId);
        $response = $this->stripeRequest()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post($this->stripeApiBaseUrl().'/v1/billing_portal/sessions', $payload);

        $json = is_array($response->json()) ? $response->json() : [];
        if ($response->failed()) {
            $this->auditService->record(
                tenantId: $tenantId,
                actorUserId: (int) $actor->id,
                actionType: 'tenant_billing.portal_session',
                status: 'failed',
                targetType: 'tenant',
                targetId: $tenantId,
                context: [
                    'stripe_status' => $response->status(),
                    'stripe_error' => trim((string) data_get($json, 'error.message', '')),
                ],
                beforeState: null,
                afterState: null,
            );

            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => $this->stripeErrorMessage($json, $response->status())];
        }

        $sessionId = trim((string) ($json['id'] ?? ''));
        $url = trim((string) ($json['url'] ?? ''));

        $this->auditService->record(
            tenantId: $tenantId,
            actorUserId: (int) $actor->id,
            actionType: 'tenant_billing.portal_session',
            status: 'success',
            targetType: 'tenant',
            targetId: $tenantId,
            context: [
                'stripe_session_id' => $sessionId,
                'stripe_customer_reference' => $stripeCustomerReference,
            ],
            beforeState: null,
            afterState: null,
        );

        if ($sessionId === '' || $url === '') {
            return ['ok' => false, 'url' => null, 'session_id' => null, 'message' => 'Stripe billing portal session returned no redirect URL.'];
        }

        return ['ok' => true, 'url' => $url, 'session_id' => $sessionId, 'message' => null];
    }

    /** Both Branch checkout paths offer one monthly line per add-on and cannot collect setup fees. */
    private function addonReview(Tenant $tenant, User $actor, array $keys): ?array
    {
        if ($keys === []) {
            return null;
        }
        $blocked = ['ok' => false, 'url' => null, 'session_id' => null];
        if (! $actor->is_active || ! $actor->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->exists()
            || ! app(TenantFinancialAccess::class)->allows($actor, $tenant)) {
            return $blocked + ['message' => 'Ask the account owner to review this purchase.'];
        }
        if (TenantAccessAddon::query()->where('tenant_id', $tenant->id)->whereIn('addon_key', $keys)->where('enabled', true)->exists()) {
            return $blocked + ['message' => 'This add-on is already active.'];
        }
        foreach ($keys as $key) {
            if (! CatalogPurchasePolicy::recurringAddon($key)) {
                return $blocked + ['message' => 'Request a Branch review to confirm setup and pricing before checkout.'];
            }
        }

        return null;
    }

    protected function hostedBillingEnabled(): bool
    {
        return (bool) config('commercial.billing_readiness.checkout_active', false)
            || (bool) config('commercial.billing_readiness.lifecycle_mutations_enabled', false);
    }

    protected function stripeConfigured(): bool
    {
        $secret = trim((string) config('services.stripe.secret', ''));

        return $secret !== '' && str_starts_with($secret, 'sk_');
    }

    protected function stripeApiBaseUrl(): string
    {
        return rtrim(trim((string) config('services.stripe.api_base', 'https://api.stripe.com')), '/');
    }

    protected function stripeRequest(): PendingRequest
    {
        $timeout = max(5, (int) config('services.stripe.timeout', 20));
        $secret = trim((string) config('services.stripe.secret', ''));

        return Http::asForm()
            ->acceptJson()
            ->timeout($timeout)
            ->retry(1, 250, throw: false)
            ->withBasicAuth($secret, '');
    }

    /**
     * @param  array<int,string>  $lookupKeys
     * @param  array<string,int>  $addonPrices
     * @return array{ok:bool,message:?string,price_ids_by_lookup_key:array<string,string>}
     */
    protected function resolvePriceIdsByLookupKey(array $lookupKeys, array $addonPrices = []): array
    {
        $normalized = array_values(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            $lookupKeys
        ), static fn (string $value): bool => $value !== ''));

        $normalized = array_values(array_unique($normalized));
        if ($normalized === []) {
            return [
                'ok' => false,
                'message' => 'No Stripe lookup keys were available for checkout.',
                'price_ids_by_lookup_key' => [],
            ];
        }

        $query = [
            'active' => 'true',
            'limit' => 100,
        ];
        foreach ($normalized as $index => $lookupKey) {
            $query['lookup_keys['.$index.']'] = $lookupKey;
        }

        $response = $this->stripeRequest()->get($this->stripeApiBaseUrl().'/v1/prices', $query);
        $json = is_array($response->json()) ? $response->json() : [];

        if ($response->failed()) {
            return [
                'ok' => false,
                'message' => $this->stripeErrorMessage($json, $response->status()),
                'price_ids_by_lookup_key' => [],
            ];
        }

        $priceRows = is_array($json['data'] ?? null) ? (array) $json['data'] : [];
        $resolved = [];
        foreach ($priceRows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lookupKey = strtolower(trim((string) ($row['lookup_key'] ?? '')));
            $id = trim((string) ($row['id'] ?? ''));
            if ($lookupKey === '' || $id === '') {
                continue;
            }
            if (isset($addonPrices[$lookupKey]) && (isset($resolved[$lookupKey])
                || ($row['active'] ?? null) !== true || ($row['currency'] ?? null) !== 'usd'
                || ($row['livemode'] ?? null) !== str_starts_with(trim((string) config('services.stripe.secret')), 'sk_live_')
                || ($row['unit_amount'] ?? null) !== $addonPrices[$lookupKey]
                || data_get($row, 'recurring.interval') !== 'month' || data_get($row, 'recurring.interval_count') !== 1)) {
                return ['ok' => false, 'price_ids_by_lookup_key' => [], 'message' => 'The Branch price could not be verified. Review billing before continuing.'];
            }
            $resolved[$lookupKey] = $id;
        }

        foreach ($normalized as $lookupKey) {
            if (! array_key_exists($lookupKey, $resolved)) {
                return [
                    'ok' => false,
                    'message' => 'Missing Stripe price lookup key: '.$lookupKey,
                    'price_ids_by_lookup_key' => $resolved,
                ];
            }
        }

        return [
            'ok' => true,
            'message' => null,
            'price_ids_by_lookup_key' => $resolved,
        ];
    }

    protected function tenantReturnUrl(Tenant $tenant, string $mode): string
    {
        $modeToken = strtolower(trim($mode));
        $modeToken = in_array($modeToken, ['success', 'cancel', 'return'], true) ? $modeToken : 'return';

        $host = filled($tenant->slug ?? null) ? $this->hostBuilder->hostForSlug((string) $tenant->slug) : null;

        $path = route('app.start', [
            'billing' => $modeToken,
        ], false);

        $scheme = $this->hostBuilder->canonicalScheme();

        if ($host === null) {
            $defaultHost = $this->hostBuilder->canonicalLandlordHost();
            if ($defaultHost === null) {
                $defaultHost = trim((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
                $defaultHost = $defaultHost !== '' ? $defaultHost : trim((string) config('tenancy.landlord.primary_host', ''));
            }
            if ($defaultHost !== '') {
                return $scheme.'://'.$defaultHost.$path;
            }

            return url($path);
        }

        return $scheme.'://'.$host.$path;
    }

    /**
     * @param  array<string,mixed>  $extra
     * @return array<string,string>
     */
    protected function stripeMetadata(Tenant $tenant, User $actor, array $billingInterest, array $extra = []): array
    {
        $addonsInterest = array_values(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            (array) ($billingInterest['addons_interest'] ?? [])
        ), static fn (string $value): bool => $value !== ''));

        $metadata = [
            'tenant_id' => (string) ((int) $tenant->id),
            'tenant_slug' => (string) ($tenant->slug ?? ''),
            'actor_user_id' => (string) ((int) $actor->id),
            'preferred_plan_key' => (string) ($billingInterest['preferred_plan_key'] ?? ''),
            'addons_interest' => $addonsInterest !== [] ? implode(',', $addonsInterest) : '',
            'interest_source' => (string) ($billingInterest['source'] ?? ''),
            'access_request_id' => (string) ((int) ($billingInterest['access_request_id'] ?? 0)),
        ];

        foreach ($extra as $key => $value) {
            $token = strtolower(trim((string) $key));
            if ($token === '') {
                continue;
            }
            $metadata[$token] = is_scalar($value) ? (string) $value : json_encode($value);
        }

        return array_filter($metadata, static fn (string $value): bool => $value !== '');
    }

    protected function checkoutIdempotencyKey(int $tenantId, array $billingInterest): string
    {
        $raw = json_encode([
            'tenant_id' => $tenantId,
            'preferred_plan_key' => (string) ($billingInterest['preferred_plan_key'] ?? ''),
            'addons_interest' => (array) ($billingInterest['addons_interest'] ?? []),
        ]);

        return sprintf('tenant-%d-checkout-%s-v1', $tenantId, substr(hash('sha256', (string) $raw), 0, 24));
    }

    protected function stripeErrorMessage(array $json, int $status): string
    {
        $message = trim((string) data_get($json, 'error.message', ''));
        if ($message === '') {
            $message = 'Stripe API request failed with status '.$status.'.';
        }

        return $message;
    }

    /**
     * @return array<int,string>
     */
    protected function eligibleAddonsForPlan(string $planKey): array
    {
        $plan = is_array(config('module_catalog.plans.'.strtolower(trim($planKey))))
            ? (array) config('module_catalog.plans.'.strtolower(trim($planKey)))
            : [];

        return array_values(array_filter(array_map(
            static fn (mixed $value): string => strtolower(trim((string) $value)),
            (array) ($plan['eligible_addons'] ?? [])
        ), static fn (string $value): bool => $value !== ''));
    }
}
