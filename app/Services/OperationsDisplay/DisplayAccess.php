<?php

namespace App\Services\OperationsDisplay;

use App\Models\Tenant;
use Illuminate\Http\Request;

class DisplayAccess
{
    public const MANAGERS = ['owner', 'tenant_owner', 'admin', 'manager'];

    public const VIEWERS = [...self::MANAGERS, 'pouring'];

    public function tenant(Request $request, bool $manage = false): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user?->is_active, 403);

        $membership = $user->tenants()->whereKey($tenant->getKey())->wherePivot('membership_active', true)->first();
        abort_unless($membership && in_array($membership->pivot->role, $manage ? self::MANAGERS : self::VIEWERS, true), 403);

        return $tenant;
    }
}
