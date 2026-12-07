<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class MakerProfile
{
    public const FIELDS = [
        'location' => 'Based in', 'experience' => 'Time in business',
        'practice' => 'What we make', 'drive' => 'What drives the work', 'why' => 'Why we started',
    ];

    public function biography(Maker $maker): array
    {
        $editorial = config('marketplace-makers.'.$maker->slug, []);
        $stored = $maker->private_details['public_profile'] ?? [];

        return array_replace(['location' => $maker->city], Arr::only($editorial, array_keys(self::FIELDS)), Arr::only($stored, array_keys(self::FIELDS)));
    }

    public function businessChoices(int $ownerId, Maker $maker): Collection
    {
        return Maker::where('status', 'approved')->where('id', '!=', $maker->id)
            ->whereHas('memberships', fn ($query) => $query->where('identity_id', $ownerId)->where('active', true)->where('role', 'owner'))
            ->orderBy('name')->get();
    }

    public function markets(Maker $maker): Collection
    {
        return Market::where('status', 'published')->where('ends_at', '>=', now())
            ->whereHas('makers', fn ($query) => $query->where('marketplace_makers.id', $maker->id)
                ->where('marketplace_market_makers.status', 'approved'))
            ->orderBy('starts_at')->orderBy('id')->limit(6)->get();
    }

    public function linkedProfiles(Maker $business): Collection
    {
        $editorial = collect(config('marketplace-makers'))->filter(fn ($profile) => in_array($business->slug, $profile['businesses'] ?? [], true))->keys();
        $owners = Membership::where('maker_id', $business->id)->where('active', true)->where('role', 'owner')->select('identity_id');
        $candidates = Maker::where('status', 'approved')->where('id', '!=', $business->id)
            ->where(fn ($query) => $query->whereIn('slug', $editorial)->orWhereHas('memberships', fn ($members) => $members
                ->where('active', true)->where('role', 'owner')->whereIn('identity_id', $owners)))
            ->orderBy('name')->get();

        return $candidates->filter(fn ($candidate) => $this->businesses($candidate)->contains('id', $business->id))->values();
    }

    public function photos(Maker $maker): array
    {
        return $maker->private_details['public_profile']['photos'] ?? [];
    }

    public function businesses(Maker $maker): Collection
    {
        $profile = $maker->private_details['public_profile'] ?? [];
        if (! array_key_exists('business_ids', $profile)) {
            return Maker::where('status', 'approved')->whereIn('slug', config('marketplace-makers.'.$maker->slug.'.businesses', []))->orderBy('name')->get();
        }
        $ownerId = (int) ($profile['linked_by'] ?? 0);
        $stillOwner = $profile['business_ids'] && Membership::where(['maker_id' => $maker->id, 'identity_id' => $ownerId, 'active' => true, 'role' => 'owner'])
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))->exists();

        return $stillOwner ? $this->businessChoices($ownerId, $maker)->whereIn('id', $profile['business_ids'])->values() : collect();
    }
}
