<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Eloquent\Collection;

class MakerWorkspaces
{
    /** Include pending shops so their owners can finish their profiles. */
    public function owned(Identity $identity, bool $withPhotos = false): Collection
    {
        return Maker::whereHas('memberships', fn ($query) => $query
            ->where('identity_id', $identity->id)->where('active', true)->where('role', 'owner'))
            ->orderBy('name')->orderBy('id')
            ->get($withPhotos ? ['*'] : ['id', 'name', 'slug', 'status']);
    }

    public function home(Collection $shops, ?Maker $shop, ?string $requested = null): string
    {
        $selected = $requested ? $shops->first(fn ($shop) => $shop->status === 'approved' && $shop->slug === $requested) : null;
        $selected ??= $shop;

        return $selected ? route('marketplace.public.maker.dashboard', $selected->id)
            : route($shops->isEmpty() ? 'marketplace.public.sell' : 'marketplace.public.maker.switch');
    }
}
