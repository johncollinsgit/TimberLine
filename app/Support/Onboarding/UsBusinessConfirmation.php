<?php

namespace App\Support\Onboarding;

final class UsBusinessConfirmation
{
    public const MESSAGES = ['us_business.accepted' => 'Confirm that your business is based in the United States to continue.'];

    /** Record the owner's declaration, independently of any payment or tax checks. */
    public static function metadata(): array
    {
        return [
            'business_country' => 'US',
            'business_country_confirmed_at' => now()->toIso8601String(),
        ];
    }
}
