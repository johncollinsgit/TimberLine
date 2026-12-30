<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MakerLiveStream;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MakerVideoQualities;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\TaggedStoreOptions;
use App\Services\Marketplace\VideoComments;
use App\Services\Marketplace\VideoEngagement;
use App\Services\Marketplace\WatchDiscovery;
use App\Services\Marketplace\WatchMarkets;
use App\Services\Marketplace\WatchTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WatchController extends Controller
{
    private function audience(?Identity $identity, Collection $videos): array
    {
        $scope = $identity ? hash_hmac('sha256', 'watch:'.$identity->id, config('app.key')) : 'guest';

        return [$scope, app(VideoEngagement::class)->summary($videos, $identity)];
    }

    // Only public metadata is returned. The browser never sends playback positions.
    public function library(Request $request, MarketplaceAccess $access)
    {
        $data = $request->validate(['ids' => 'required|array|list|min:1|max:48', 'ids.*' => 'required|integer|distinct|min:1']);
        $ids = array_map('intval', $data['ids']);
        $videos = MakerVideo::published()->with('maker')->whereIn('id', $ids)->get()
            ->filter(fn ($video) => $video->isPlayable())->keyBy('id');
        $unavailable = array_values(array_diff($ids, $videos->modelKeys()));
        if ($viewer = $access->identity($request)) {
            $visible = MakerVideo::query()->withoutBlockedShops($viewer)->whereKey($videos->modelKeys())->pluck('id')->flip();
            $videos = $videos->intersectByKeys($visible);
        }
        $items = collect($ids)->map(fn ($id) => $videos->get($id))->filter()
            ->map(fn ($video) => [
                'id' => $video->id, 'revision' => $video->revision, 'title' => WatchTitle::display($video), 'maker' => $video->maker->name,
                'external' => $video->source_type === MakerVideo::YOUTUBE,
                'url' => route('marketplace.public.watch.show', $video->id), 'poster' => route('marketplace.public.watch.poster', $video->id),
            ])->values();

        return response()->json(['videos' => $items, 'unavailable' => $unavailable])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, MakerVideoCatalog $catalog, MarketplaceAccess $access)
    {
        $filters = array_filter($request->validate([
            'format' => 'nullable|in:short,long',
            'theme' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(MakerVideo::THEMES))],
            'maker' => 'nullable|string|max:160', 'playlist' => 'nullable|string|max:80', 'q' => 'nullable|string|max:120',
        ]), fn ($value) => filled($value));
        $maker = isset($filters['maker']) ? Maker::where('status', 'approved')->where('slug', $filters['maker'])->firstOrFail() : null;
        if (! $maker) {
            unset($filters['playlist']);
        }
        if ($request->routeIs('marketplace.public.watch.clips')) {
            $filters['format'] = 'short';
            unset($filters['q']);
        }
        $search = $filters['q'] ?? null;
        $format = $filters['format'] ?? null;
        $viewer = $access->identity($request);
        if ($format === 'short' && $search === null) {
            return $this->shorts($request, $catalog, $filters, $viewer, $maker);
        }

        $collection = MakerVideo::published()->withoutBlockedShops($viewer)->with('maker')
            ->when($filters['playlist'] ?? null, fn ($q, $list) => $q->where('studio_options->playlist', $list))
            ->when($filters['theme'] ?? null, fn ($q, $theme) => $q->where('theme', $theme))
            ->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
            ->orderByDesc('publish_at')->orderByDesc('id');
        if ($search !== null) {
            $collection->where(fn ($q) => $q->whereLike('title', '%'.$search.'%')
                ->orWhereHas('maker', fn ($m) => $m->whereLike('name', '%'.$search.'%'))
                ->orWhere(fn ($archive) => WatchTitle::match($archive, $search)));
        }
        // Keep the full-length library paginated independently of the Clips shelves.
        $videos = (clone $collection)->when($format || $search === null, fn ($q) => $q->where('format', $format ?? 'long'))
            ->paginate(12)->withQueryString();
        $videos->setCollection($videos->getCollection()->filter(fn ($video) => $video->isPlayable())->values());
        $shorts = collect();
        if (! $format && $search === null && $videos->onFirstPage()) {
            $shorts = (clone $collection)->where('format', 'short')->limit(16)->get()
                ->filter(fn ($video) => $video->isPlayable())->values();
        }
        // The lead can be a native clip when there is no playable full-length upload.
        $candidates = $videos->getCollection()->concat($shorts);
        [$scope, $reactions] = $this->audience($viewer, $candidates);
        $personalized = false;
        if (! $filters && $videos->onFirstPage() && $candidates->isNotEmpty()) {
            $discovery = new WatchDiscovery($viewer, $candidates, $reactions);
            $videos->setCollection($discovery->rank($videos->getCollection()));
            $shorts = $discovery->rank($shorts);
            $personalized = $discovery->personalized();
        }

        $followed = $viewer ? DB::table('marketplace_maker_follows')->where('identity_id', $viewer->id)
            ->whereIn('maker_id', $candidates->pluck('maker_id'))->pluck('maker_id')->flip() : collect();

        return response()->view('marketplace.videos.watch', compact('viewer', 'followed', 'videos', 'filters', 'maker', 'scope', 'reactions', 'shorts', 'personalized'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function shorts(Request $request, MakerVideoCatalog $catalog, array $filters, ?Identity $clipViewer, ?Maker $maker = null, ?MakerVideo $first = null)
    {
        $query = MakerVideo::published()->withoutBlockedShops($clipViewer)->where('format', 'short')
            ->when($filters['playlist'] ?? null, fn ($q, $list) => $q->where('studio_options->playlist', $list))
            ->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
            ->when($filters['theme'] ?? null, fn ($q, $theme) => $q->where('theme', $theme))
            ->orderByDesc('publish_at')->orderByDesc('id');
        // Comment returns and older clip links can target a film beyond the first page.
        // Resolve it within the same public, filtered collection as the rest of the feed.
        $selection = $request->integer('comments') ?: $request->integer('first');
        if (! $first && $selection > 0) {
            $selected = (clone $query)->with('maker')->find($selection);
            if ($selected && $selected->isPlayable()) {
                $first = $selected;
                $filters['first'] = $first->id;
            }
        }
        if ($first) {
            $query->whereKeyNot($first->id);
        }
        // A removed render must not produce a broken player or strand the feed
        // on an empty page when an older batch still has playable shorts.
        $cursor = null;
        do {
            $videos = (clone $query)->cursorPaginate(6, cursor: $cursor)->appends($filters);
            $cursor = $videos->nextCursor();
            $items = $videos->getCollection()->loadMissing('maker')
                ->filter(fn ($item) => $item->isPlayable())->values();
        } while ($items->isEmpty() && $cursor);
        $videos->setCollection($items);
        // Preserve the selected short as a deep link, but never replay it on the next page.
        if ($first && ! $request->filled('cursor')) {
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
        $selections = TaggedStoreOptions::forTags($items->flatMap(fn ($item) => $item->tags));
        $marketsByVideo = WatchMarkets::forVideos($items);
        [$scope, $reactions] = $this->audience($clipViewer, $items);
        $followers = app(MakerFollows::class)->counts($items->pluck('maker_id')->unique()->all());
        $followedMakers = $clipViewer ? DB::table('marketplace_maker_follows')->where('identity_id', $clipViewer->id)
            ->whereIn('maker_id', $items->pluck('maker_id'))->pluck('maker_id')->all() : [];

        $noticeBack = $first ? $this->noticeBack($request, $first->id) : null;

        return response()->view('marketplace.videos.clips', compact('noticeBack', 'clipViewer', 'followers', 'followedMakers', 'videos', 'cardsByVideo', 'selections', 'marketsByVideo', 'filters', 'maker', 'scope', 'reactions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function live(Request $request, MakerLiveStream $stream, MarketplaceAccess $access)
    {
        $liveShows = $stream->visible();
        $viewer = $access->identity($request);
        $recording = $liveShows->isEmpty() ? MakerVideo::published()->withoutBlockedShops($viewer)->with('maker')->latest('publish_at')->latest('id')
            ->limit(12)->get()->first(fn ($video) => $video->isPlayable()) : null;

        [$scope, $reactions] = $this->audience($viewer, collect($recording ? [$recording] : []));

        return response()->view('marketplace.videos.watch-live', compact('liveShows', 'recording', 'reactions', 'scope'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $videoId, MakerVideoCatalog $catalog, MarketplaceAccess $access)
    {
        $viewer = $access->identity($request);
        $sheet = $request->header('X-Story-Discussion') === '1';
        $video = MakerVideo::published()->when($sheet, fn ($q) => $q->withoutBlockedShops($viewer))->with('maker')->findOrFail($videoId);
        $available = $video->isPlayable();
        if ($request->has('story_revision')) {
            abort_unless($available && (string) $video->revision === $request->input('story_revision'), 404);
        }
        if ($sheet) {
            abort_unless($available && $video->commentsEnabled() && $request->has('story_revision'), 404);
            $panel = app(VideoComments::class)->panel($request, $video);
            abort_if($request->has('answer') && (! $panel['focus'] || $panel['focus']->parent_id), 404);

            return response()->view('marketplace.partials.story-replies', [
                ...$panel, 'video' => $video, 'question' => $panel['focus'],
            ])->header('Cache-Control', 'private, no-store')->header('Vary', 'X-Story-Discussion');
        }
        if ($available && $video->format === 'short') {
            // Keep a filtered grid's scope without letting a mismatched query
            // silently insert another maker's film into that maker's feed.
            $filters = ['format' => 'short'];
            $maker = null;
            if ($request->query('maker') === $video->maker->slug) {
                $maker = $video->maker;
                $filters['maker'] = $maker->slug;
                $list = $video->studio_options['playlist'] ?? null;
                if ($list && $request->query('playlist') === $list) {
                    $filters['playlist'] = $list;
                }
            }
            if ($video->theme && $request->query('theme') === $video->theme) {
                $filters['theme'] = $video->theme;
            }

            return $this->shorts($request, $catalog, $filters, $viewer, $maker, $video);
        }
        $featuredMarkets = WatchMarkets::forVideos(collect([$video]))->get($video->id);
        $cards = $video->tags()->where('active', true)->orderBy('start_seconds')->orderBy('id')->get()
            ->map(fn ($tag) => ['tag' => $tag, 'card' => $catalog->resolve($video->maker, $tag->product_key, deferShopify: true)]);

        $discoverable = MakerVideo::published()->withoutBlockedShops($viewer);
        $next = (clone $discoverable)->with('maker')->whereKeyNot($videoId)
            ->where(fn ($q) => $q->where('format', $video->format)
                ->orWhere(fn ($linked) => $linked->where('maker_id', $video->maker_id)->whereKey($video->studio_options['related'] ?? 0)))
            ->orderByRaw('case when maker_id = ? and id = ? then 0 else 1 end', [$video->maker_id, $video->studio_options['related'] ?? 0])
            ->when($video->studio_options['playlist'] ?? null, fn ($q, $list) => $q->orderByRaw("case when maker_id = ? and json_extract(studio_options, '$.playlist') = ? then 0 else 1 end", [$video->maker_id, $list]))
            ->orderByRaw('case when maker_id = ? then 0 when theme = ? then 1 else 2 end', [$video->maker_id, $video->theme])
            ->orderByDesc('publish_at')->orderByDesc('id')->limit(18)->get()
            ->filter(fn ($item) => $item->isPlayable())->take(4)->values();
        // Fill an otherwise empty rail without mixing clips into long-form autoplay.
        $makerClips = collect();
        if ($available && $video->format === 'long' && $next->isEmpty() && $cards->isEmpty() && blank($featuredMarkets)) {
            $makerClips = $discoverable->where('maker_id', $video->maker_id)->where('format', 'short')
                ->where('source_type', '!=', MakerVideo::YOUTUBE)
                ->orderByDesc('publish_at')->orderByDesc('id')->limit(6)->get()
                ->filter(fn ($clip) => $clip->isPlayable())->take(3)->values();
        }
        [$scope, $reactions] = $this->audience($viewer, collect([$video])->concat($next));
        $noticeBack = $this->noticeBack($request, $video->id);
        $response = response()->view('marketplace.videos.player', compact('noticeBack', 'video', 'cards', 'next', 'scope', 'reactions', 'available', 'featuredMarkets', 'makerClips'))
            ->header('Cache-Control', 'private, no-store');
        if ($video->source_type === MakerVideo::YOUTUBE) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }

    private function noticeBack(Request $request, int $video): ?string
    {
        $opened = $request->session()->get('opened_video_notice');
        if (! $opened || $opened['video'] !== $video || $request->integer('answer') !== $opened['entry']) {
            return null;
        }

        return route('marketplace.public.account.notifications', $opened['page'] > 1 ? ['page' => $opened['page']] : [])
            .'#video-notice-'.$opened['entry'];
    }

    public function file(Request $request, int $videoId)
    {
        $video = MakerVideo::published()->whereNotNull('render_path')->where('source_type', '!=', MakerVideo::YOUTUBE)->findOrFail($videoId);
        abort_if($request->query->has('story_revision') && $request->query('story_revision') !== (string) $video->revision, 404);
        $path = $video->render_path;
        if ($request->query->has('quality')) {
            $query = $request->query();
            $quality = $query['quality'];
            abort_unless(is_string($quality) && isset(MakerVideoQualities::BITRATES[$quality])
                && ($query['revision'] ?? null) === (string) $video->revision, 404);
            $path = MakerVideoQualities::availablePath($video, (int) $quality);
            abort_unless($path, 404);
        }
        $absolute = Storage::disk('marketplace_video')->path($path);
        abort_unless(is_file($absolute), 404);

        return response()->file($absolute, ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function poster(Request $request, int $videoId)
    {
        $video = MakerVideo::published()->findOrFail($videoId);
        if ($request->has('story_revision')) {
            abort_unless((string) $video->revision === $request->input('story_revision'), 404);
        }
        if ($film = $video->youtubeFilm()) {
            return response()->file(public_path($film['poster']), ['Content-Type' => 'image/webp']);
        }

        $poster = Storage::disk('marketplace_video')->path($video->render_path.'.jpg');
        abort_unless(is_file($poster), 404);

        return response()->file($poster, ['Content-Type' => 'image/jpeg']);
    }

    public function captions(Request $request, int $videoId)
    {
        $video = MakerVideo::published()->whereNotNull('captions')->findOrFail($videoId);
        abort_if($request->query->has('story_revision') && $request->query('story_revision') !== (string) $video->revision, 404);

        return response($video->captions, 200, ['Content-Type' => 'text/vtt; charset=UTF-8']);
    }

    public function like(Request $request, int $videoId, MarketplaceAccess $access)
    {
        $viewer = $access->identity($request);
        abort_unless($viewer, 403);
        $data = $request->validate(['video_revision' => 'required|integer|min:1', 'liked' => 'required|boolean']);
        $state = DB::transaction(function () use ($viewer, $data, $videoId) {
            $member = Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $video = MakerVideo::published()->lockForUpdate()->findOrFail($videoId);
            abort_unless($video->isPlayable(), 404);
            abort_unless($video->revision === (int) $data['video_revision'], 409);
            $edition = DB::table('marketplace_video_likes')->where(['video_id' => $video->id, 'video_revision' => $video->revision]);
            $mine = (clone $edition)->where('identity_id', $member->id);
            if (! $data['liked']) {
                $mine->delete();
            } elseif (! $mine->exists()) {
                DB::table('marketplace_video_likes')->insert([
                    'identity_id' => $member->id, 'video_id' => $video->id,
                    'video_revision' => $video->revision, 'created_at' => now(),
                ]);
            }

            return [
                'liked' => (bool) $data['liked'],
                'likes' => $edition->whereIn('identity_id', Identity::where('active', true)->select('id'))->count(),
            ];
        }, 3);

        return response()->json($state)->header('Cache-Control', 'private, no-store');
    }

    public function viewed(Request $request, int $videoId)
    {
        $video = MakerVideo::published()->where('source_type', '!=', MakerVideo::YOUTUBE)->findOrFail($videoId);
        abort_if($request->query->has('story_revision') && $request->query('story_revision') !== (string) $video->revision, 404);
        abort_unless($video->isPlayable(), 404);
        $key = 'mm:video:play:'.$video->id.':'.hash('sha256', $request->session()->getId());
        if (Cache::add($key, true, now()->addDay())) {
            $video->increment('views');
        }

        return response()->noContent()->header('X-Video-Views', (string) $video->views)
            ->header('Cache-Control', 'private, no-store');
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
