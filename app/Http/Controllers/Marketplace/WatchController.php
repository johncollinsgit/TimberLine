<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\MakerLiveStream;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\WatchMarkets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class WatchController extends Controller
{
    public function index(Request $request, MakerVideoCatalog $catalog)
    {
        $filters = $request->validate(['format' => 'nullable|in:short,long', 'theme' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(MakerVideo::THEMES))], 'maker' => 'nullable|string|max:160']);
        $maker = isset($filters['maker']) ? Maker::where('status', 'approved')->where('slug', $filters['maker'])->firstOrFail() : null;
        if (($filters['format'] ?? '') === 'short') {
            return $this->shorts($catalog, $filters, $maker);
        }
        $videos = MakerVideo::published()->with('maker')->when($filters['format'] ?? null, fn ($q, $format) => $q->where('format', $format))
            ->when($filters['theme'] ?? null, fn ($q, $theme) => $q->where('theme', $theme))
            ->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
            ->orderByDesc('publish_at')->orderByDesc('id')->paginate(12)->withQueryString();

        return response()->view('marketplace.videos.watch', compact('videos', 'filters', 'maker'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function shorts(MakerVideoCatalog $catalog, array $filters, ?Maker $maker = null, ?MakerVideo $first = null)
    {
        $query = MakerVideo::published()->where('format', 'short')
            ->when($first, fn ($q) => $q->whereKeyNot($first->id))
            ->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
            ->when($filters['theme'] ?? null, fn ($q, $theme) => $q->where('theme', $theme))
            ->orderByDesc('publish_at')->orderByDesc('id');
        $videos = $query->cursorPaginate(6)->appends($filters);
        $items = $videos->getCollection();
        // Preserve the selected short as a deep link, but never replay it on the next page.
        if ($first && ! $videos->cursor()) {
            $items->prepend($first);
        }
        $items->loadMissing(['maker', 'tags' => fn ($q) => $q->where('active', true)->orderBy('start_seconds')->orderBy('id')]);
        $resolved = [];
        $cardsByVideo = [];
        foreach ($items as $item) {
            $cardsByVideo[$item->id] = $item->tags->map(function ($tag) use ($catalog, $item, &$resolved) {
                $key = $item->maker_id.':'.$tag->product_key;
                if (! array_key_exists($key, $resolved)) {
                    $resolved[$key] = $catalog->resolve($item->maker, $tag->product_key, deferShopify: true);
                }

                return ['tag' => $tag, 'card' => $resolved[$key]];
            });
        }
        $marketsByVideo = WatchMarkets::forVideos($items);

        return response()->view('marketplace.videos.shorts', compact('videos', 'cardsByVideo', 'marketsByVideo', 'filters', 'maker'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function live(MakerLiveStream $stream)
    {
        $liveShows = $stream->visible();
        $recording = $liveShows->isEmpty() ? MakerVideo::published()->with('maker')->latest('publish_at')->latest('id')->first() : null;

        return view('marketplace.videos.watch-live', compact('liveShows', 'recording'));
    }

    public function show(Request $request, int $videoId, MakerVideoCatalog $catalog)
    {
        $video = MakerVideo::published()->with('maker')->findOrFail($videoId);
        if ($video->format === 'short') {
            // Keep a filtered grid's scope without letting a mismatched query
            // silently insert another maker's film into that maker's feed.
            $filters = ['format' => 'short'];
            $maker = null;
            if ($request->query('maker') === $video->maker->slug) {
                $maker = $video->maker;
                $filters['maker'] = $maker->slug;
            }
            if ($video->theme && $request->query('theme') === $video->theme) {
                $filters['theme'] = $video->theme;
            }

            return $this->shorts($catalog, $filters, $maker, $video);
        }
        $featuredMarkets = WatchMarkets::forVideos(collect([$video]))->get($video->id);
        $cards = $video->tags()->where('active', true)->orderBy('start_seconds')->orderBy('id')->get()
            ->map(fn ($tag) => ['tag' => $tag, 'card' => $catalog->resolve($video->maker, $tag->product_key)]);

        $next = MakerVideo::published()->where('format', 'long')->with('maker')->whereKeyNot($videoId)
            ->orderByRaw('case when maker_id = ? then 0 when theme = ? then 1 else 2 end', [$video->maker_id, $video->theme])
            ->orderByDesc('publish_at')->orderByDesc('id')->limit(18)->get()
            ->filter(fn ($item) => $item->source_type === MakerVideo::YOUTUBE
                ? $item->youtubeFilm() !== null
                : Storage::disk('marketplace_video')->exists($item->render_path))->take(4)->values();
        $response = response()->view('marketplace.videos.player', compact('video', 'cards', 'next', 'featuredMarkets'))
            ->header('Cache-Control', 'private, no-store');
        if ($video->source_type === MakerVideo::YOUTUBE) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }

    public function file(int $videoId)
    {
        $video = MakerVideo::published()->whereNotNull('render_path')->where('source_type', '!=', MakerVideo::YOUTUBE)->findOrFail($videoId);

        return response()->file(Storage::disk('marketplace_video')->path($video->render_path), ['Content-Type' => 'video/mp4']);
    }

    public function poster(int $videoId)
    {
        $video = MakerVideo::published()->findOrFail($videoId);
        if ($film = $video->youtubeFilm()) {
            return response()->file(public_path($film['poster']), ['Content-Type' => 'image/webp']);
        }

        return response()->file(Storage::disk('marketplace_video')->path($video->render_path.'.jpg'), ['Content-Type' => 'image/jpeg']);
    }

    public function captions(int $videoId)
    {
        $video = MakerVideo::published()->whereNotNull('captions')->findOrFail($videoId);

        return response($video->captions, 200, ['Content-Type' => 'text/vtt; charset=UTF-8']);
    }

    public function viewed(Request $request, int $videoId)
    {
        $video = MakerVideo::published()->findOrFail($videoId);
        $key = 'mm:video:play:'.$video->id.':'.hash('sha256', $request->session()->getId());
        if (Cache::add($key, true, now()->addDay())) {
            $video->increment('views');
        }

        return response()->noContent();
    }

    public function shop(Request $request, int $videoId, int $tagId, MakerVideoCatalog $catalog)
    {
        $video = MakerVideo::published()->with('maker')->findOrFail($videoId);
        $tag = $video->tags()->where('active', true)->findOrFail($tagId);
        $card = $catalog->resolve($video->maker, $tag->product_key);
        if (! $card || ! $card['available'] || ! $card['href']) {
            return redirect()->route('marketplace.public.watch.show', $video->id)->with('status', 'This product is currently unavailable.');
        }
        if ($card['lane'] === 'marketplace') {
            $request->session()->put('marketplace.video_tags.'.$card['listing_id'], $tag->id);
        }
        $tag->increment('clicks');

        if ($card['lane'] === 'maker_store') {
            return redirect()->route('marketplace.public.watch.preview', [$video->id, $tag->id], 303);
        }

        return redirect()->away($card['href'], 303);
    }
}
