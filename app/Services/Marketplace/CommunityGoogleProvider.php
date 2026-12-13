<?php

namespace App\Services\Marketplace;

use Laravel\Socialite\Two\GoogleProvider;

class CommunityGoogleProvider extends GoogleProvider
{
    public const STATE_PREFIX = 'mm.';

    protected function getState(): string
    {
        return self::STATE_PREFIX.parent::getState();
    }
}
