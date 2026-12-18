<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $tenant): void {
            if ($tenant->isDirty('slug') && filled($tenant->slug)
                && app(\App\Services\ManagedWebsite\WebsiteIncludedAddress::class)->reservedAlias(strtolower((string) $tenant->slug))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['slug' => 'That address belongs to an existing website. Choose another name.']);
            }
        });
    }

    protected $fillable = [
        'name',
        'slug',
    ];

    public function scopeMatchingWorkspace(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        $literal = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
        $prefix = $literal.'%';
        $contains = '%'.$literal.'%';

        return $query
            ->whereRaw("(tenants.name LIKE ? ESCAPE '!' OR tenants.slug LIKE ? ESCAPE '!')", [$contains, $contains])
            ->orderByRaw("CASE WHEN tenants.name LIKE ? ESCAPE '!' OR tenants.slug LIKE ? ESCAPE '!' THEN 0
                WHEN tenants.name LIKE ? ESCAPE '!' OR tenants.slug LIKE ? ESCAPE '!' THEN 1 ELSE 2 END",
                [$literal, $literal, $prefix, $prefix]);
    }

    public function scopeWithConsoleAccessFor(Builder $query, User $user): Builder
    {
        return $query->withExists(['users as has_console_access' => fn (Builder $users) => $users
            ->whereKey($user->getKey())->where('tenant_user.membership_active', true)]);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function shopifyStores(): HasMany
    {
        return $this->hasMany(ShopifyStore::class);
    }

    public function marketingProfiles(): HasMany
    {
        return $this->hasMany(MarketingProfile::class);
    }

    public function marketingProfileLinks(): HasMany
    {
        return $this->hasMany(MarketingProfileLink::class);
    }

    public function marketingConsentRequests(): HasMany
    {
        return $this->hasMany(MarketingConsentRequest::class);
    }

    public function marketingConsentEvents(): HasMany
    {
        return $this->hasMany(MarketingConsentEvent::class);
    }

    public function customerExternalProfiles(): HasMany
    {
        return $this->hasMany(CustomerExternalProfile::class);
    }

    public function marketingStorefrontEvents(): HasMany
    {
        return $this->hasMany(MarketingStorefrontEvent::class);
    }

    public function integrationHealthEvents(): HasMany
    {
        return $this->hasMany(IntegrationHealthEvent::class);
    }

    public function marketingAutomationEvents(): HasMany
    {
        return $this->hasMany(MarketingAutomationEvent::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')
            ->withPivot(['role', 'membership_active'])
            ->withTimestamps();
    }

    public function emailSetting(): HasOne
    {
        return $this->hasOne(TenantEmailSetting::class);
    }

    public function brandProfile(): HasOne
    {
        return $this->hasOne(TenantBrandProfile::class);
    }

    public function managedSite(): HasOne
    {
        return $this->hasOne(TenantSite::class);
    }

    public function managedSiteSetup(): HasOne
    {
        return $this->hasOne(TenantSiteSetup::class);
    }

    public function accessProfile(): HasOne
    {
        return $this->hasOne(TenantAccessProfile::class);
    }

    public function accessAddons(): HasMany
    {
        return $this->hasMany(TenantAccessAddon::class);
    }

    public function moduleStates(): HasMany
    {
        return $this->hasMany(TenantModuleState::class);
    }

    public function scheduledClasses(): HasMany
    {
        return $this->hasMany(ScheduledClass::class);
    }

    public function classSchedulingSetting(): HasOne
    {
        return $this->hasOne(ClassSchedulingSetting::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }

    public function subscriptionAuthorizations(): HasMany
    {
        return $this->hasMany(SubscriptionAuthorization::class);
    }

    public function billingReceipts(): HasMany
    {
        return $this->hasMany(TenantBillingReceipt::class);
    }

    public function billingOrders(): HasMany
    {
        return $this->hasMany(TenantBillingOrder::class);
    }

    public function directInvoices(): HasMany
    {
        return $this->hasMany(TenantDirectInvoice::class);
    }

    public function paymentAccount(): HasOne
    {
        return $this->hasOne(TenantPaymentAccount::class);
    }

    public function plantInventoryItems(): HasMany
    {
        return $this->hasMany(PlantInventoryItem::class);
    }

    public function moduleEntitlements(): HasMany
    {
        return $this->hasMany(TenantModuleEntitlement::class);
    }

    public function moduleAccessRequests(): HasMany
    {
        return $this->hasMany(TenantModuleAccessRequest::class);
    }

    public function customModuleRequests(): HasMany
    {
        return $this->hasMany(CustomModuleRequest::class);
    }

    public function clientProjects(): HasMany
    {
        return $this->hasMany(ClientProject::class);
    }

    public function clientProjectTickets(): HasMany
    {
        return $this->hasMany(ClientProjectTicket::class);
    }

    public function commercialOverride(): HasOne
    {
        return $this->hasOne(TenantCommercialOverride::class);
    }

    public function usageCounters(): HasMany
    {
        return $this->hasMany(TenantUsageCounter::class);
    }

    public function discoveryProfile(): HasOne
    {
        return $this->hasOne(TenantDiscoveryProfile::class);
    }

    public function discoveryPages(): HasMany
    {
        return $this->hasMany(TenantDiscoveryPage::class);
    }

    public function setupStatus(): HasOne
    {
        return $this->hasOne(TenantSetupStatus::class);
    }

    public function forms(): HasMany
    {
        return $this->hasMany(TenantForm::class);
    }

    public function formSubmissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function fieldServiceJobs(): HasMany
    {
        return $this->hasMany(FieldServiceJob::class);
    }

    public function fieldServiceMaterials(): HasMany
    {
        return $this->hasMany(FieldServiceMaterial::class);
    }

    public function fieldServiceReminderSetting(): HasOne
    {
        return $this->hasOne(FieldServiceReminderSetting::class);
    }

    public function fieldServiceVehicles(): HasMany
    {
        return $this->hasMany(FieldServiceVehicle::class);
    }
}
