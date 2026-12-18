<?php

namespace App\Services\Integrations;

use App\Models\IntegrationConnection;
use App\Models\ShopifyStore;
use App\Models\TenantCommercialOverride;
use App\Models\User;
use App\Services\Automation\AutomationWorkflowException;
use App\Services\Tenancy\TenantModuleAccessResolver;

final class ShopifyChannelAccess
{
    /** Implicit workflow choices can never drift onto a newly added account. */
    public static function implicitConnection(int $tenantId): ?IntegrationConnection
    {
        return IntegrationConnection::query()->forTenantId($tenantId)
            ->where('provider', 'shopify')->where('status', IntegrationConnection::STATUS_CONNECTED)
            ->whereNull('metadata->additional_shopify_channel')->latest('connected_at')->latest('id')->first();
    }

    public function canManage(int $tenantId, User $user): bool
    {
        return $tenantId > 0 && $user->is_active && $user->hasVerifiedEmail()
            && $user->tenants()->whereKey($tenantId)->wherePivot('membership_active', true)
                ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->exists()
            && (bool) app(TenantModuleAccessResolver::class)->capability($tenantId, 'channels.additional')['has_access'];
    }

    /**
     * One shop may have both a legacy installation and an automation connection.
     * Count each domain once. A connection with an error still holds its slot.
     */
    public function overview(int $tenantId): array
    {
        $installed = ShopifyStore::query()->forTenantId($tenantId)
            ->whereNotNull('installed_at')->whereNotNull('access_token')
            ->pluck('shop_domain')->map(fn ($domain) => strtolower(trim((string) $domain)))
            ->filter()->unique()->values();
        $connections = IntegrationConnection::query()->forTenantId($tenantId)
            ->where('provider', 'shopify')->where('status', '!=', IntegrationConnection::STATUS_DISCONNECTED)
            ->orderBy('id')->get(['id', 'external_account_label', 'metadata', 'status', 'last_synced_at']);
        $domains = $connections->map(fn ($connection) => strtolower(trim((string) data_get($connection->metadata, 'shop_domain'))) ?: 'connection-'.$connection->id);
        $shops = $installed->merge($domains)->unique()->values();
        $base = max(0, (int) config('commercial.stripe_mapping.store_channels.starter_included', 1));
        $override = TenantCommercialOverride::query()->forTenantId($tenantId)->value('store_channel_allowance');
        $entitled = (bool) app(TenantModuleAccessResolver::class)->capability($tenantId, 'channels.additional')['has_access'];
        $allowance = max(0, (int) ($override ?? ($base + (int) $entitled)));

        return compact('installed', 'connections', 'shops', 'base', 'allowance');
    }

    /** Return whether this admission consumes a new additional slot. */
    public function authorizeShop(int $tenantId, User $user, string $domain, bool $channelSetup): bool
    {
        $state = $this->overview($tenantId);
        $known = $state['shops']->containsStrict($domain);
        $extra = ! $known && $state['shops']->count() >= $state['base'];
        $restricted = $state['connections']->contains(fn ($connection) => data_get($connection->metadata, 'shop_domain') === $domain
            && data_get($connection->metadata, 'additional_shopify_channel'));
        if (($channelSetup || $extra || $restricted) && ! $this->canManage($tenantId, $user)) {
            throw new AutomationWorkflowException('An owner or admin with Additional Channels must approve another Shopify store.');
        }
        // A reconnect never consumes a slot, even above a reduced allowance.
        if (! $known && $state['shops']->count() >= $state['allowance']) {
            throw new AutomationWorkflowException('Shopify store limit reached. Disconnect a store or ask your administrator to review the allowance.');
        }

        return $extra;
    }
}
