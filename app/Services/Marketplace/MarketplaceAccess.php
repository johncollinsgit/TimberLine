<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;

class MarketplaceAccess
{
    public function publicHost(string $host): bool
    {
        $verified = strtolower(trim((string) config('marketplace.host')));

        if (! config('marketplace.enabled') || $verified === '' || ! hash_equals($verified, strtolower($host))) {
            return false;
        }

        return config('marketplace.checkout_provider') !== 'everbranch' || Store::where('host', $verified)->whereNotNull('verified_at')->exists();
    }

    public function identity(Request $request): ?Identity
    {
        $id = $request->session()->get('marketplace_identity');
        if (! $id) {
            return null;
        }
        $identity = Identity::query()->leftJoin('marketplace_identity_factors as factor', 'factor.identity_id', '=', 'marketplace_identities.id')
            ->whereKey($id)->where('active', true)->select('marketplace_identities.*', 'factor.version as factor_version')->first();
        if (! $identity || (int) $identity->factor_version !== (int) $request->session()->get('marketplace_factor_version', 0)) {
            app(MemberSession::class)->clear($request);

            return null;
        }

        return $identity;
    }

    public function canUseOrganizerApp(Request $request): bool
    {
        $identity = $this->identity($request);

        return $identity && MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')->exists();
    }

    public function canPlanMarketDates(Request $request, Maker $maker): bool
    {
        return in_array($maker->status, ['pending', 'approved'], true)
            && ! $request->attributes->has('studio_maker')
            && ($identity = $this->identity($request))
            && $maker->memberships()->where('identity_id', $identity->id)->where('active', true)->where('role', 'owner')->exists();
    }

    public function maker(Request $request, int $id): Maker
    {
        $studioMaker = $request->attributes->get('studio_maker');
        if ($studioMaker instanceof Maker) {
            abort_unless((int) $studioMaker->id === $id, 403);

            return $studioMaker;
        }
        $identity = $this->identity($request);
        abort_unless($identity && Membership::query()->where('identity_id', $identity->id)->where('maker_id', $id)->where('active', true)->where('role', 'owner')->exists(), 403);

        return Maker::query()->findOrFail($id);
    }

    public function operator(?User $user): bool
    {
        if (! $user || ! $user->is_active || ! $user->email_verified_at) {
            return false;
        }
        if (config('marketplace.checkout_provider') === 'everbranch') {
            $store = $this->store();

            return $store && $user->tenants()->whereKey($store->tenant_id)->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->exists();
        }

        return in_array((int) $user->id, array_map('intval', config('marketplace.operator_user_ids', [])), true);
    }

    public function canConfirmOrganizer(?User $user): bool
    {
        if (! $this->operator($user)) {
            return false;
        }
        // Legacy installations use their explicit operator allowlist. Everbranch requires the host store owner.
        if (config('marketplace.checkout_provider') !== 'everbranch') {
            return true;
        }
        $store = $this->store();

        return $store && $user->tenants()->whereKey($store->tenant_id)->wherePivot('membership_active', true)
            ->wherePivotIn('role', ['owner', 'tenant_owner'])->exists();
    }

    public function store(): ?Store
    {
        return Store::query()->where('host', strtolower((string) config('marketplace.host')))->whereNotNull('verified_at')->with('tenant')->first();
    }

    public function assertWorkspaceManager(User $user, int $tenantId): Tenant
    {
        abort_unless($user->is_active && $user->email_verified_at, 403);

        return $user->tenants()->where('tenants.id', $tenantId)->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->firstOrFail();
    }

    public function supportTenant(User $user): int
    {
        $store = $this->store();
        abort_unless($store, 404);

        return (int) $this->assertWorkspaceManager($user, (int) $store->tenant_id)->id;
    }

    public function settings(): Setting
    {
        return Setting::query()->firstOrCreate(['id' => 1], ['checkout_enabled' => false, 'readiness' => []]);
    }
}
