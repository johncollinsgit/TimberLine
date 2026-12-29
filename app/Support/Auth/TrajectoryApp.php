<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\Request;

class TrajectoryApp
{
    public const CUSTOMER_ROLE = 'trajectory_customer';

    public const REGISTRATION_SOURCE = 'trajectory_registration';

    public static function onHost(Request $request): bool
    {
        $host = strtolower(trim((string) config('trajectory.standalone.host')));

        return $host !== '' && $host === strtolower($request->getHost());
    }

    public static function customerOnly(User $user): bool
    {
        return $user->role === self::CUSTOMER_ROLE && $user->requested_via === self::REGISTRATION_SOURCE;
    }

    public static function signupOpen(): bool
    {
        return config('trajectory.enabled') && config('trajectory.standalone.signup_enabled');
    }
}
