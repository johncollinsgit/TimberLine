<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\MakerVideoTag;
use App\Models\Marketplace\VideoCatalogSource;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopifyVideoAttribution;
use Illuminate\Http\Request;

class TaggedProductController extends Controller
{
    public function selection(MakerVideo $video, MakerVideoTag $tag): ?ChannelVariant
    {
        if (! preg_match('/^shopify:([1-9][0-9]*):([1-9][0-9]*)$/D', $tag->product_key, $parts)) {
            return null;
        }
        $source = VideoCatalogSource::where('maker_id', $video->maker_id)->where('provider', 'shopify')->find($parts[1]);

        return $source ? ChannelVariant::publiclyVisible()->where('maker_id', $video->maker_id)->where('variant_id', $parts[2])->where('shop_domain', $source->reference)->first() : null;
    }

    public function show(Request $request, int $videoId, int $tagId, MakerVideoCatalog $catalog, MarketplaceAccess $access)
    {
        $video = MakerVideo::published()->with('maker')->findOrFail($videoId);
        $tag = $video->tags()->where('active', true)->findOrFail($tagId);
        $card = $catalog->resolve($video->maker, $tag->product_key);
        abort_unless($card && $card['available'] && $card['lane'] === 'maker_store', 410);
        if ($selection = $this->selection($video, $tag)) {
            ShopifyVideoAttribution::remember($request, $selection->id, $tag->id);

            return redirect()->route('marketplace.public.selected-catalog.visit', $selection->id);
        }
        $viewer = $access->identity($request);
        $saved = $viewer && app(CustomerFavorites::class)->savedTags($viewer)->whereKey($tag->id)->exists();

        return response()->view('marketplace.tag-preview', compact('video', 'tag', 'card', 'viewer', 'saved'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $videoId, int $tagId, MarketplaceAccess $access, MakerVideoCatalog $catalog)
    {
        $viewer = $access->identity($request);
        abort_unless($viewer, 403);
        $request->validate(['selected' => 'required|boolean']);
        $video = MakerVideo::published()->with('maker')->findOrFail($videoId);
        $tag = $video->tags()->where('active', true)->findOrFail($tagId);
        $card = $catalog->resolve($video->maker, $tag->product_key);
        abort_unless($card && $card['available'] && $card['lane'] === 'maker_store', 410);
        app(CustomerFavorites::class)->saveTag($viewer, $tag->id, $request->boolean('selected'));
        if ($request->expectsJson()) {
            return response()->json(['selected' => $request->boolean('selected')])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('marketplace.public.watch.preview', [$videoId, $tagId]);
    }
}
