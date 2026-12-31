<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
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

    public function markets(Maker $maker, bool $full = false): Collection
    {
        $now = now();
        $confirmed = Market::where('status', 'published')->whereNull('superseded_by_market_id')->with('source')
            ->addSelect(['appearance_booth' => \Illuminate\Support\Facades\DB::table('marketplace_market_makers')
                ->select('booth')->whereColumn('market_id', 'marketplace_markets.id')
                ->where('maker_id', $maker->id)->where('status', 'approved')->limit(1)])
            ->whereHas('makers', fn ($query) => $query->where('marketplace_makers.id', $maker->id)
                ->where('marketplace_market_makers.status', 'approved'));
        $upcoming = (clone $confirmed)->where('ends_at', '>', $now)->orderBy('starts_at')->orderBy('id');
        $notices = app(MarketNotices::class);
        if ($full) {
            $events = $upcoming->limit(36)->get()->merge($confirmed->where('ends_at', '<=', $now)
                ->orderByDesc('ends_at')->orderByDesc('id')->limit(6)->get());
            $notices->attach($events);
        } else {
            $events = (new Market)->newCollection();
            $upcoming->chunk(12, function ($batch) use ($events, $notices): bool {
                $notices->attach($batch);
                $events->push(...$batch->reject(fn (Market $date) => $date->hasCancellationNotice)->values()->all());

                return $events->count() < 6;
            });
            $events = $events->take(6);
        }
        app(MarketCovers::class)->attach($events);

        return $events;
    }

    public function linkedProfiles(Maker $business, ?Identity $viewer): Collection
    {
        $people = app(MakerCommunity::class)->affiliatedPeople($business, $viewer)
            ->map(fn ($name, $id) => ['name' => $name, 'city' => null, 'photo' => null, 'community' => true,
                'url' => route('marketplace.public.social.profile', ['person', $id])]);

        return $this->attachedProfiles($business, $viewer)->concat($people);
    }

    private function attachedProfiles(Maker $business, ?Identity $viewer): Collection
    {
        $link = $this->personAttachment($business, $viewer);
        if (! $link) {
            return collect();
        }
        if ($link['kind'] === 'card') {
            $params = [$business->slug, $link['key']];

            return collect([['name' => $link['name'], 'city' => null, 'url' => route('marketplace.public.person', $params),
                'photo' => ! empty($link['photo']) ? route('marketplace.public.person.photo', $params) : null]]);
        }
        $page = $this->businessChoices($link['owner_id'], $business)->find($link['page_id']);
        if (! $page) {
            return collect();
        }

        return collect([['name' => $page->name, 'city' => $page->city, 'url' => route('marketplace.public.maker', $page->slug),
            'photo' => $page->channelArt() ? $page->channelArt().'-avatar.webp' : $page->image_url]]);
    }

    public function personAttachment(Maker $business, ?Identity $viewer = null): ?array
    {
        $link = $business->private_details['public_profile']['person_attachment'] ?? [];
        if ($business->status !== 'approved' || ! in_array($link['kind'] ?? '', ['page', 'card'], true) || empty($link['owner_id'])) {
            return null;
        }
        $active = Membership::where(['maker_id' => $business->id, 'identity_id' => $link['owner_id'], 'role' => 'owner', 'active' => true])
            ->when($viewer && $link['kind'] === 'card', fn ($q) => $q->whereNotIn('identity_id', app(MakerCommunity::class)->blockedPeople($viewer)))
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))->exists();

        return $active ? $link : null;
    }

    /** The directory and the shop use the same public artwork, in the same order. */
    public function shopBanner(Maker $maker, bool $hasFeatures, ?string $productPhoto = null): ?string
    {
        return $this->coverImage($maker)
            ?: ($hasFeatures ? MakerFeatures::artwork($maker, 'banner.webp') : $productPhoto);
    }

    public function directoryIntro(Maker $maker): string
    {
        $profile = $maker->private_details['public_profile'] ?? [];
        $editorial = config('marketplace-makers.'.$maker->slug, []);
        $practice = array_key_exists('practice', $profile)
            ? $profile['practice']
            : ($editorial['directory_intro'] ?? $editorial['practice'] ?? null);
        foreach ([$practice, $maker->story] as $text) {
            $copy = str((string) $text)->squish()->toString();
            $first = preg_split('/(?<=[.!?])\s+/u', $copy, 2)[0];
            if ($first !== '' && mb_strlen($first) <= 85) {
                return $first;
            }
        }

        // Don't chop a biography mid-sentence. Only use public goods from the directory query.
        $example = $maker->listings->first();
        if ($example && filled($example->title) && mb_strlen($example->title) <= 62) {
            return 'From the shop · '.$example->title;
        }

        return filled($maker->city) ? 'Meet the maker behind '.$maker->name.'.' : 'Meet '.$maker->name.'.';
    }

    public function coverPhotoId(Maker $maker): ?string
    {
        $photos = $this->photos($maker);
        $chosen = $maker->private_details['public_profile']['banner']['photo'] ?? null;

        return $chosen && isset($photos[$chosen]) ? $chosen : array_key_first($photos);
    }

    public function coverImage(Maker $maker): ?string
    {
        $photo = $this->coverPhotoId($maker);
        if ($photo !== null) {
            return route('marketplace.public.maker.photo', [$maker->slug, $photo]);
        }
        $art = $maker->channelArt();

        return config('marketplace-makers.'.$maker->slug.'.cover_image') ?? ($art ? $art.'-cover.webp' : $maker->image_url);
    }

    public function photos(Maker $maker): array
    {
        return $maker->private_details['public_profile']['photos'] ?? [];
    }

    public function businesses(Maker $maker): Collection
    {
        $owners = Membership::where(['maker_id' => $maker->id, 'active' => true, 'role' => 'owner'])
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))->pluck('identity_id');
        $attached = $owners->isEmpty() ? collect() : Maker::where('status', 'approved')->where('id', '!=', $maker->id)
            ->whereHas('memberships', fn ($q) => $q->whereIn('identity_id', $owners)->where('active', true)->where('role', 'owner'))
            ->get()->filter(function ($business) use ($maker, $owners) {
                $link = $business->private_details['public_profile']['person_attachment'] ?? [];

                return ($link['kind'] ?? '') === 'page' && ($link['page_id'] ?? 0) === $maker->id && $owners->contains($link['owner_id'])
                    && $this->personAttachment($business) !== null;
            });

        return $this->featuredBusinesses($maker)->concat($attached)->unique('id')->sortBy('name')->values();
    }

    public function featuredBusinesses(Maker $maker): Collection
    {
        $profile = $maker->private_details['public_profile'] ?? [];
        if (! array_key_exists('business_ids', $profile)) {
            return collect();
        }
        $ownerId = (int) ($profile['linked_by'] ?? 0);
        $stillOwner = $profile['business_ids'] && Membership::where(['maker_id' => $maker->id, 'identity_id' => $ownerId, 'active' => true, 'role' => 'owner'])
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))->exists();

        return $stillOwner ? $this->businessChoices($ownerId, $maker)->whereIn('id', $profile['business_ids'])->values() : collect();
    }
}
