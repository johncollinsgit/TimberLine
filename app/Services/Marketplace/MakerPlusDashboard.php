<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;

class MakerPlusDashboard
{
    public function __construct(
        private MakerPlusFilms $library,
        private MakerPlus $plus,
        private MakerPlusOrganizerInvites $organizers,
    ) {}

    public function maker(?Identity $member, Maker $shop): ?array
    {
        if (! $member || ! $this->plus->ownedShops($member)->whereKey($shop->id)->exists()) {
            return null;
        }
        $films = $this->playlist();
        if (! $films) {
            return null;
        }
        $status = $this->plus->invitationStatus([$shop->id]);

        return [
            'films' => $films, 'shop' => $shop,
            'pending' => $status['requested']->has($shop->id),
            'plusActive' => app(MakerPlusAccess::class)->active($shop->id),
        ];
    }

    public function organizer(Identity $member): ?array
    {
        $markets = $this->organizers->markets($member);
        if ($markets->isEmpty()) {
            return null;
        }
        $films = $this->playlist();
        if (! $films) {
            return null;
        }

        return ['films' => $films, 'markets' => $markets];
    }

    private function playlist(): array
    {
        $films = array_values($this->library->catalog());
        if (! $films) {
            return [];
        }
        // Different lead film each day, even without JavaScript or browser storage.
        $start = intdiv(now()->getTimestamp(), 86400) % count($films);

        return array_map(static function (array $film) {
            $id = $film['id'];

            return [
                'title' => $film['title'],
                'video' => route('marketplace.public.plus.asset', [$id, 'video']),
                'poster' => route('marketplace.public.plus.asset', [$id, 'poster']),
                'captions' => route('marketplace.public.plus.asset', [$id, 'captions']),
                'discover' => route('marketplace.public.plus.films', ['start' => $id]),
            ];
        }, [...array_slice($films, $start), ...array_slice($films, 0, $start)]);
    }
}
