<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketBanners;
use App\Services\Marketplace\MarketBranding;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

final class MarketBannerController extends Controller
{
    public function __invoke(Request $request, string $id, MarketplaceAccess $access, MarketBranding $branding)
    {
        $operator = $request->routeIs('marketplace.operator.banner');
        abort_if($operator && ! $access->canConfirmOrganizer($request->user()), 403);
        $photo = Operation::where('kind', MarketBanners::KIND)->where('status', 'saved')->where('uuid', $id)->firstOrFail();
        $marketId = (int) $photo->subject_id;
        if ($marketId) {
            $market = Market::whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])->findOrFail($marketId);
            if ($market->status === 'draft' && ! $operator) {
                $identity = $access->identity($request);
                abort_unless($identity && $market->ends_at->isFuture() && $market->organizers()->where('status', 'approved')
                    ->where('identity_id', $identity->id)->exists(), 404);
            }
        }
        $payload = $photo->payload;
        $key = $payload['key'];
        abort_unless($marketId ? $key === 'market:'.$marketId :
            str_starts_with($key, 'venue:') && isset(config('marketplace_venues')[substr($key, 6)]), 404);
        abort_unless(in_array($id, array_column($branding->get($key)['banners'], 'id'), true), 404);

        return response(base64_decode($payload['jpeg'], true), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }
}
