<?php

namespace App\Services\Dashboard;

use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsiteProduct;
use App\Services\FieldService\CollinsClientAccessService;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\Onboarding\SelfServiceTrialService;
use App\Services\Tenancy\TenantExperienceProfileService;
use App\Services\Tenancy\TenantModuleAccessResolver;

/** Read-only Home shortcuts. Search uses the same decisions without running the counts. */
class SelfServiceHome
{
    public function __construct(
        private readonly TenantModuleAccessResolver $modules,
        private readonly TenantExperienceProfileService $experience,
        private readonly ManagedWebsiteService $websites,
        private readonly SelfServiceTrialService $trials,
        private readonly FieldServiceAccessService $field,
        private readonly CollinsClientAccessService $clients,
    ) {}

    public function build(Tenant $tenant, User $user, array $profile, bool $withCounts = true): array
    {
        $membership = $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->first();
        abort_unless($membership && $user->is_active && $user->hasVerifiedEmail(), 403);

        $tenantId = (int) $tenant->id;
        $url = fn (string $name, array $params = []): string => route($name, ['tenant' => $tenant->slug, ...$params]);
        $actions = [];
        $cards = [];
        $orderCount = 0;
        $add = function (string $label, string $description, string $href) use (&$actions): void {
            $actions[] = compact('label', 'description', 'href');
        };

        $context = $profile['company_context'];
        $store = data_get($tenant->accessProfile?->metadata, 'self_service_offer') === 'store';
        $products = $store || in_array($profile['self_service_home'], ['retail', 'mixed'], true);
        // Match EnsureManagedWebsiteEditorMembership, including its tenant role check for global admins.
        $canEditSite = in_array($membership->pivot->role, ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'], true)
            && $this->modules->canAccess($tenantId, 'managed_website')
            && $this->websites->editorEnabledFor($tenant);
        $site = $canEditSite ? TenantSite::query()->forTenant($tenant)->first() : null;

        if ($products && $site && ! $this->trials->unpaidTrialForTenant($tenant)) {
            $catalog = $url('managed-website.products.index', ['status' => 'all']);
            $orders = $url('managed-website.orders.index');
            $add('Manage products', 'Review prices, options and stock, including draft products.', $catalog);
            $add('Review website orders', 'Check payment and fulfillment status before packing.', $orders);
            if ($withCounts) {
                $cards[] = ['label' => 'Website products', 'detail' => 'All catalog statuses', 'href' => $catalog,
                    'value' => WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->count()];
                $orderCount = WebsiteOrder::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->withoutPosSimulation()->count();
                $cards[] = ['label' => 'Website orders', 'detail' => 'All payment statuses', 'href' => $orders, 'value' => $orderCount];
            }
        }
        if ($store && $canEditSite && ! $site) {
            $add('Add your first product', 'Save a private draft.', $url('managed-website.products.create'));
        } elseif ($products && $canEditSite && ! $site) {
            $add('Start a private website', 'Save a draft before adding products. Publishing is a separate step.', $url('managed-website.index'));
        }

        if ($this->clients->allows($user, $tenant)) {
            if ($user->canAccessMarketing() && $this->modules->canAccess($tenantId, 'customers')) {
                $customers = $url('marketing.customers');
                $add('Open customers', 'Find a customer or add someone new.', $customers);
                if ($withCounts) {
                    $cards[] = ['label' => 'Customers', 'detail' => 'Active customer profiles', 'href' => $customers,
                        'value' => MarketingProfile::query()->forTenant($tenant)->whereNull('archived_at')->count()];
                }
            }
            if ($profile['self_service_home'] === 'mixed' && $this->modules->canAccess($tenantId, 'field_service')
                && $this->field->canViewAllJobs($user, $tenant)
                && (($context['category'] ?? '') === 'field_service' || ($context['goal'] ?? '') === 'job' || $this->experience->hasFieldWork($tenant))) {
                $add('Open jobs', 'Review service work and assignments.', $url('field-service.index'));
            }
        }

        if ($this->modules->canAccess($tenantId, 'documents')) {
            $add('Open documents', 'Find and organize your business files.', $url('documents.index'));
        }
        if ($canEditSite && (! $products || $site)) {
            $add('Open website', 'Review your pages and website settings.', $url('managed-website.index'));
        }
        if ($store && $canEditSite && $membership->pivot->role === 'owner') {
            $readiness = app(\App\Services\ManagedWebsite\StoreReadiness::class)->forTenant($tenant);
            if (! $readiness['accepting']) {
                $add('Review and launch', $readiness['state'], $url('workspace.guide'));
            }
        } else {
            $add('Review setup', 'Check progress and choose your next task.', $url('workspace-settings.setup'));
        }

        return [
            'hero' => ['label' => $actions[0]['label'], 'value' => 'Open', 'supporting' => $actions[0]['description'], 'href' => $actions[0]['href']],
            'next_actions' => $actions,
            'summary_cards' => $cards,
            'has_website_orders' => $orderCount > 0,
        ];
    }
}
