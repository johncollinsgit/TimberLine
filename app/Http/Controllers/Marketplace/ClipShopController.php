<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MakerVideoCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class ClipShopController extends Controller
{
    public function __invoke(int $videoId, MakerProfile $profile, MakerVideoCatalog $catalog): JsonResponse
    {
        $video = MakerVideo::published()->where('format', 'short')->where('source_type', '!=', MakerVideo::YOUTUBE)
            ->with('maker')->findOrFail($videoId);
        abort_unless(Storage::disk('marketplace_video')->exists($video->render_path), 404);

        $markets = $profile->markets($video->maker)->take(3);
        // Only resolve a connected store on demand. The normal shop action checks each tag again.
        $products = $video->tags()->where('active', true)->orderBy('start_seconds')->orderBy('id')
            ->get()->unique('product_key')->map(function ($tag) use ($video, $catalog) {
                $card = $catalog->resolve($video->maker, $tag->product_key);
                if (empty($card['available']) || empty($card['href'])) {
                    return null;
                }

                return ['tag' => $tag, 'card' => $card];
            })->filter();
        $listings = $video->maker->listings()->publiclyVisible()
            ->whereKey($products->pluck('card.listing_id')->filter()->values()->all())->get()->keyBy('id');

        return response()->json([
            'html' => view('marketplace.videos.clip-shop-items', compact('video', 'products', 'listings', 'markets'))->render(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
