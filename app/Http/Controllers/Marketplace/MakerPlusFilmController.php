<?php

namespace App\Http\Controllers\Marketplace;

use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusFilms;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MakerPlusFilmController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function __invoke(Request $request, MarketplaceAccess $access, MakerPlus $plus, MakerPlusFilms $library, ?int $film = null, ?string $asset = null): Response
    {
        // A Studio key or application operator session alone never represents a marketplace member.
        $member = $access->identity($request);
        if (! $member) {
            return response('', 404, self::HEADERS);
        }
        $shops = $plus->ownedShops($member)->orderBy('name')->get(['id', 'name']);
        $organizes = $library->organizes($member);
        if ($shops->isEmpty() && ! $organizes) {
            return response('', 404, self::HEADERS);
        }
        $films = $library->catalog();
        if (! $films || ($film !== null && (! isset($films[$film]) || ! isset(MakerPlusFilms::TYPES[$asset])))) {
            return response('', 404, self::HEADERS);
        }

        if ($film !== null) {
            [$extension, $type] = MakerPlusFilms::TYPES[$asset];

            return response()->file($library->path($film.'.'.$extension), self::HEADERS + ['Content-Type' => $type])->setPrivate();
        }

        // Dashboard links start on the selected film without skipping the rest.
        $start = array_search($request->integer('start'), array_keys($films), true);
        if ($start !== false && $start > 0) {
            $films = [...array_slice($films, $start), ...array_slice($films, 0, $start)];
        }

        return response()->view('marketplace.plus.films', [
            'digestReady' => $plus->digestReady(),
            'films' => array_values($films), 'shops' => $shops, 'organizes' => $organizes,
            'activeIds' => app(MakerPlusAccess::class)->activeIds($shops->modelKeys()),
            ...$plus->invitationStatus($shops->modelKeys()),
        ], 200, self::HEADERS);
    }
}
