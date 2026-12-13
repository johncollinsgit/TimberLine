<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Eloquent\Collection;

class MakerWorkspaces
{
    /** Include pending shops so their owners can finish their profiles. */
    public function owned(Identity $identity): Collection
    {
        return Maker::whereHas('memberships', fn ($query) => $query
            ->where('identity_id', $identity->id)->where('active', true)->where('role', 'owner'))
            ->orderBy('name')->orderBy('id')->get();
    }

    /** A remembered ID is a hint, never proof of permission. */
    public function last(Identity $identity, Collection $shops): ?Maker
    {
        $key = $this->key($identity->id);
        $id = cache()->get($key);
        if ($id === null) {
            return null;
        }
        $shop = $shops->find($id);
        if (! $shop) {
            cache()->forget($key);
        }

        return $shop;
    }

    public function home(Identity $identity, Collection $shops, ?string $requested = null): string
    {
        $selected = $requested ? $shops->first(fn ($shop) => $shop->status === 'approved' && $shop->slug === $requested) : null;
        $selected ??= $this->last($identity, $shops) ?? ($shops->count() === 1 ? $shops->first() : null);

        return $selected ? route('marketplace.public.maker.dashboard', $selected->id)
            : route($shops->isEmpty() ? 'marketplace.public.sell' : 'marketplace.public.maker.switch');
    }

    public function remember(int $identityId, int $makerId): void
    {
        cache()->forever($this->key($identityId), $makerId);
    }

    private function key(int $identityId): string
    {
        return 'mm-last-shop:'.$identityId;
    }
}
