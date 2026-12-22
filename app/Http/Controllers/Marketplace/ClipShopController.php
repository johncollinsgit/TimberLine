<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\TaggedStoreOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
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
                if (empty($card['preview_url']) && (empty($card['available']) || empty($card['href']))) {
                    return null;
                }

                return ['tag' => $tag, 'card' => $card];
            })->filter();

        $selections = TaggedStoreOptions::forTags($products->pluck('tag'));
        $viewer = app(MarketplaceAccess::class)->identity(request());
        $saveActions = [];
        if ($viewer) {
            $bookmarks = $selections->isEmpty() ? collect() : app(CustomerFavorites::class)->savedSelections($viewer)
                ->whereKey($selections->values()->all())->pluck('id');
            $slugs = Listing::publiclyVisible()->where('maker_id', $video->maker_id)
                ->whereIn('id', $products->pluck('card.listing_id')->filter())->pluck('slug', 'id');
            $saved = DB::table('marketplace_product_preferences')->where('identity_id', $viewer->id)
                ->whereIn('listing_id', $slugs->keys()->concat($products->pluck('tag.id')))
                ->whereIn('kind', ['saved', 'video_tag'])->get(['kind', 'listing_id'])->groupBy('kind');
            foreach ($products as ['tag' => $tag, 'card' => $card]) {
                // A public, in-stock preview can be bookmarked while checkout is disabled.
                if ($card['lane'] === 'marketplace' && $slugs->has($card['listing_id'])) {
                    $key = $card['listing_id'];
                    $kind = 'saved';
                    $url = route('marketplace.public.product.preference', [$slugs[$key], $kind]);
                } elseif ($card['lane'] === 'maker_store' && $card['available']) {
                    $key = $tag->id;
                    $kind = 'video_tag';
                    $url = route('marketplace.public.watch.preview-save', [$video->id, $key]);
                } else {
                    continue;
                }
                $active = $selections->has($tag->id) ? $bookmarks->contains($selections->get($tag->id))
                    : $saved->get($kind, collect())->contains('listing_id', $key);
                $saveActions[$tag->id] = compact('url', 'active');
            }
        }

        return response()->json([
            'html' => view('marketplace.videos.clip-shop-items', compact('video', 'products', 'markets', 'saveActions', 'selections'))->render(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
