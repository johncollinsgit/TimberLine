<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use Illuminate\Support\Collection;

final class CirclePeople
{
    /** Only badges the person still holds and has chosen to show may leave the profile. */
    public static function profiles(iterable $identityIds, ?Identity $viewer): Collection
    {
        $ids = collect($identityIds)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }
        $people = app(MakerCommunity::class)->discoverablePeople($viewer)->whereIn('p.identity_id', $ids)
            ->get(['p.identity_id', 'p.public_name', 'p.public_portrait', 'p.showcase'])->keyBy('identity_id');
        $roles = ShopperShowcase::enabled() && $people->isNotEmpty()
            ? ShopperShowcase::verifiedRoles($people->keys()->all(), $viewer) : collect();

        return $people->map(function ($person) use ($roles) {
            $selected = ShopperShowcase::choices($person)['affiliations'] ?? [];
            $person->roles = $roles->get($person->identity_id, collect())->only($selected);
            unset($person->showcase);

            return $person;
        });
    }
}
