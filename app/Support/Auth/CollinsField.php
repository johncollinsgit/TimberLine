<?php

namespace App\Support\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Http\Request;

/** Additional restrictions for the dedicated installation. Normal mobile authorization still applies. */
final class CollinsField
{
    public const SLUG = 'collins-electric';

    public const PATH = '/field-collins/';

    public const REDIRECT = 'https://app.theeverbranch.com'.self::PATH;

    public const COOKIE = 'everbranch_collins_field_session';

    public static function requested(Request $request): bool
    {
        return $request->header('X-Everbranch-Field-Web') === self::SLUG;
    }

    public static function assertMember(User $user): void
    {
        abort_unless(self::allows($user), 403, 'An active Collins Field account is required.');
    }

    public static function allows(User $user): bool
    {
        $tenant = $user->tenants()->wherePivot('membership_active', true)->where('tenants.slug', self::SLUG)->first();

        return $user->is_active && $user->hasVerifiedEmail() && $tenant instanceof Tenant && filled($tenant->pivot->role)
            && app(TenantModuleAccessResolver::class)->canAccess((int) $tenant->id, 'field_service');
    }

    public static function dashboardUrl(Tenant $tenant): string
    {
        return $tenant->slug === self::SLUG ? url(self::PATH).'/' : url('/field/');
    }
}
