<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Jobs\RenderMarketplaceVideo;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\MakerStudioKit;
use App\Services\Marketplace\MakerVideoCaptions;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MakerVideoQualities;
use App\Services\Marketplace\MakerVideoSales;
use App\Services\Marketplace\MakerVideoUploads;
use App\Services\Marketplace\MakerYouTubeLibrary;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\VideoStudioOptions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class MakerVideoController extends Controller
{
    public function index(Request $request, int $id, MarketplaceAccess $access, MakerYouTubeLibrary $youtube)
    {
        $maker = $access->maker($request, $id);
        $invited = $maker->status === 'approved' && MakerVideo::invited($id);
        $filters = $request->validate(['q' => 'nullable|string|max:160', 'kind' => 'nullable|in:short,long,draft,scheduled,review,unlisted,changes,approved']);
        $all = MakerVideo::where('maker_id', $id);
        $counts = (clone $all)->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as drafts, SUM(views) as views")->first();
        $kind = $filters['kind'] ?? null;
        $videos = $all->with('maker')->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($search) => $search->where('title', 'like', '%'.$term.'%')
            ->orWhere('studio_options->keywords', 'like', '%'.$term.'%')->orWhere('studio_options->playlist', 'like', '%'.$term.'%')))
            ->when($kind, fn ($q) => match ($kind) {
                'short', 'long' => $q->where('format', $kind),
                'scheduled' => $q->whereIn('status', ['approved', 'unlisted'])->where('publish_at', '>', now()),
                'approved', 'unlisted' => $q->where('status', $kind)->where('publish_at', '<=', now()),
                default => $q->where('status', $kind),
            })->latest('updated_at')->latest('id')->paginate(20)->withQueryString();
        $channel = $invited ? $youtube->channel($maker) : null;

        $kit = $invited && ! $kind && empty($filters['q']) ? MakerStudioKit::forOwner($request, $maker) : null;

        return response()->view('marketplace.videos.studio', compact('maker', 'invited', 'videos', 'counts', 'channel', 'kind', 'kit'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function openKit(Request $request, int $id, string $target, MarketplaceAccess $access)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        if (! $access->identity($request)) {
            $maker = Maker::where('status', 'approved')->findOrFail($id);
            $request->session()->put('mm_studio_kit', ['maker' => $id, 'target' => $target, 'expires' => now()->addMinutes(30)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker', 'maker' => $maker->slug])
                ->header('Cache-Control', 'private, no-store');
        }
        $maker = $access->maker($request, $id);
        abort_unless(MakerStudioKit::forOwner($request, $maker), 404);
        $response = match ($target) {
            'intro' => redirect()->route('marketplace.public.maker.update', ['id' => $id, 'welcome' => 1]),
            'features' => redirect()->route('marketplace.public.maker.videos', $id)->withFragment('features'),
            'products' => redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'products']),
            'import' => redirect()->route('marketplace.public.bring', $id),
            'dates' => redirect()->route('marketplace.public.maker.market-plan', $id),
            default => redirect()->route('marketplace.public.maker.videos', $id)->withFragment($target),
        };

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function kitFile(Request $request, int $id, string $name, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $kit = MakerStudioKit::forOwner($request, $maker) ?? abort(404);
        $file = $kit->asset($name);
        $type = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'mp4' => 'video/mp4', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'vtt' => 'text/vtt',
        };
        $response = response()->file($file, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin', 'X-Robots-Tag' => 'noindex']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response->setContentDisposition($request->boolean('download') ? 'attachment' : 'inline', 'market-'.$name);
    }

    public function keepClip(Request $request, int $id, int $slot, MarketplaceAccess $access, MakerVideoCatalog $catalog, MakerVideoCaptions $captions)
    {
        $maker = $access->maker($request, $id);
        $kit = MakerStudioKit::forOwner($request, $maker) ?? abort(404);
        $clip = $kit->clips[$slot] ?? abort(404);
        abort_unless($request->input('version') === $clip['sha256'], 409);

        return DB::transaction(function () use ($maker, $slot, $kit, $clip, $catalog, $captions) {
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            abort_unless($maker->status === 'approved' && MakerVideo::invited($maker->id), 403);
            $saved = MakerVideo::where('maker_id', $maker->id)->where('studio_options->kit_sha256', $clip['sha256'])->first();
            if ($saved) {
                return redirect()->route('marketplace.public.maker.videos.edit', [$maker->id, $saved->id]);
            }
            // Do not forward user fields, including action, rights, or scheduling.
            $draft = Request::create('/', 'POST', [
                'action' => 'draft', 'format' => 'short', 'revision' => 0, 'title' => $clip['title'],
                'theme' => $clip['theme'], 'description' => $clip['description'], 'source_sha256' => $clip['sha256'],
                'captions' => file_get_contents($kit->asset("clip-$slot.vtt")),
            ]);
            $file = new UploadedFile($kit->asset("clip-$slot.mp4"), "clip-$slot.mp4", 'video/mp4', null, true);
            [$response] = $this->saveDraft($draft, $maker, null, $catalog, $captions, $file, null, $clip['sha256']);

            return $response;
        });
    }

    public function youtube(Request $request, int $id, MarketplaceAccess $access, MakerYouTubeLibrary $youtube)
    {
        $maker = $access->maker($request, $id);
        abort_unless($maker->status === 'approved' && MakerVideo::invited($id), 403);
        if ($request->isMethod('get')) {
            try {
                $films = $youtube->available($maker);
            } catch (ValidationException $error) {
                return redirect()->route('marketplace.public.maker.videos', $id)->withErrors($error->errors());
            }

            return response()->view('marketplace.videos.youtube-import', compact('maker', 'films'))->header('Cache-Control', 'private, no-store');
        }
        $ids = $request->validate(['films' => 'required|array|list|min:1|max:50', 'films.*' => ['required', 'distinct:strict', 'string', 'regex:/^[\w-]{11}$/D']]);
        $count = $youtube->import($maker, $ids['films']);

        return redirect()->route('marketplace.public.maker.videos', [$id, 'kind' => 'draft'])
            ->with('status', $count ? $count.' private '.str('draft')->plural($count).' added. Attach each original video to finish.' : 'No new public videos were available.');
    }

    public function requestAccess(Request $request, int $id, MarketplaceAccess $access)
    {
        $access->maker($request, $id);
        DB::transaction(function () use ($id) {
            $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            if (! MakerVideo::invited($id)) {
                $details = $maker->private_details ?? [];
                $details['video_access_requested'] = true;
                $maker->update(['private_details' => $details]);
            }
        });

        return back()->with('status', 'Your video access request has been received.');
    }

    public function edit(Request $request, int $id, MarketplaceAccess $access, MakerVideoCatalog $catalog, MakerVideoSales $sales, ?int $videoId = null)
    {
        $identity = $access->identity($request);
        $format = $request->query('format') === 'long' ? 'long' : 'short';
        if (! $identity) {
            $shop = Maker::where('status', 'approved')->find($id) ?? abort(403);
            $request->session()->put('mm_video_editor', [
                'maker' => $id, 'video' => $videoId, 'format' => $format, 'expires' => now()->addMinutes(30)->timestamp,
            ]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker', 'maker' => $shop->slug]);
        }
        $maker = $access->maker($request, $id);
        $video = $videoId ? $this->ownedVideo($maker, $videoId) : new MakerVideo([
            'format' => $format, 'theme' => 'maker-showcases', 'revision' => 0,
        ]);
        $invited = $maker->status === 'approved' && MakerVideo::invited($id);
        abort_unless($video->exists || $invited, 403);
        $draftScope = $this->draftScope($identity->id, $id, $videoId, (int) $video->revision);
        $receipt = $request->session()->get('mm_video_draft_saved');
        if (! $video->exists && ($receipt['scope'] ?? null) === $draftScope) {
            return redirect()->to($receipt['target'])->with('mm_video_draft_saved', $receipt)
                ->with('status', $request->session()->get('status'));
        }
        $tags = $video->exists ? $video->tags()->orderBy('id')->get() : collect();
        $tagIds = $tags->pluck('id')->all();
        $options = $invited ? $catalog->options($maker) : [];
        $byTag = $sales->forTags($maker, $tagIds);
        $lanes = array_column($options, 'lane', 'key');
        foreach ($tags as $tag) {
            if (str_starts_with($tag->product_key, 'marketplace:') || ($lanes[$tag->product_key] ?? null) === 'marketplace') {
                $byTag[$tag->id] ??= ['orders' => 0, 'net_merchandise_cents' => 0];
            }
        }

        return view('marketplace.videos.editor', [
            'maker' => $maker, 'video' => $video, 'invited' => $invited, 'options' => $options,
            'markets' => app(VideoStudioOptions::class)->taggableMarkets(),
            'draftScope' => $draftScope, 'confirmedDraft' => ($receipt['target'] ?? null) === $request->url() ? $receipt['scope'] : null,
            'related' => MakerVideo::published()->where('maker_id', $id)->whereKeyNot((int) $videoId)->latest('publish_at')->get(['id', 'title']),
            'playlists' => MakerVideo::where('maker_id', $id)->whereNotNull('studio_options')->get(['studio_options'])
                ->pluck('studio_options.playlist')->filter()->unique()->sort(),
            'tags' => $tags, 'sales' => $byTag, 'summary' => $sales->summary($maker, $tagIds),
        ]);
    }

    public function save(Request $request, int $id, MarketplaceAccess $access, MakerVideoCatalog $catalog, MakerVideoCaptions $captions, ?int $videoId = null)
    {
        $maker = $access->maker($request, $id);
        abort_unless(MakerVideo::invited($id) && $maker->status === 'approved', 403);
        if ($videoId !== null) {
            $this->ownedVideo($maker, $videoId);
        }
        if ($request->filled('source_upload_id')) {
            $request->validate(['source_upload_id' => 'required|uuid', 'source' => 'prohibited', 'revision' => 'required|integer|min:0']);

            $response = app(MakerVideoUploads::class)->save($id, strtolower($request->string('source_upload_id')->toString()), $videoId, (int) $request->input('revision'),
                fn (UploadedFile $file, string $name) => $this->saveDraft($request, $maker, $videoId, $catalog, $captions, $file, $name));
        } else {
            [$response] = $this->saveDraft($request, $maker, $videoId, $catalog, $captions);
        }
        if ($identity = $access->identity($request)) {
            $response->with('mm_video_draft_saved', [
                'scope' => $this->draftScope($identity->id, $id, $videoId, $request->integer('revision')),
                'target' => $response->getTargetUrl(),
            ]);
        }

        return $response;
    }

    private function draftScope(int $identity, int $maker, ?int $video, int $revision): string
    {
        return implode(':', [$identity, $maker, $video ?? 'new', $revision]);
    }

    private function saveDraft(Request $request, Maker $maker, ?int $videoId, MakerVideoCatalog $catalog, MakerVideoCaptions $captions,
        ?UploadedFile $staged = null, ?string $stagedName = null, ?string $kitHash = null): array
    {
        $id = $maker->id;
        $maxKb = config('marketplace.video_upload_mb') * 1024;
        $input = $request->all();
        if ($staged !== null) {
            $input['source'] = $staged;
        }
        $data = validator($input, [
            'title' => 'required|string|max:160', 'description' => 'nullable|string|max:5000', 'format' => 'required|in:short,long',
            'theme' => ['required', \Illuminate\Validation\Rule::in(array_keys(MakerVideo::THEMES))],
            'source' => [($videoId ? 'nullable' : 'required'), 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:'.$maxKb],
            'source_post_url' => ['nullable', 'string', 'max:1024'],
            'source_sha256' => ['nullable', 'regex:/^[a-f0-9]{64}$/iD'],
            'revision' => 'required|integer|min:0', 'action' => 'required|in:draft,submit,publish',
            'trim_start' => 'nullable|integer|min:0|max:14399', 'trim_end' => 'nullable|integer|min:1|max:14400',
            'captions' => 'nullable|string|max:1000000', 'tags' => 'nullable|array|max:12',
            'tags.*.key' => 'nullable|string|max:145', 'tags.*.start' => 'nullable|integer|min:0|max:14399',
            'tags.*.end' => 'nullable|integer|min:1|max:14400',
        ])->validate();
        $submit = $data['action'] !== 'draft';
        if ($submit && app(\App\Services\Marketplace\SellerLaunch::class)->enforced()) {
            $request->validate(['rights' => 'required|accepted'], ['rights.required' => 'Confirm you have permission to publish this video.']);
        }
        $studio = app(VideoStudioOptions::class);
        $options = $studio->read($request, $maker, $submit);
        if ($kitHash) {
            $options['kit_sha256'] = $kitHash;
        }
        if ($submit && $request->boolean('rights')) {
            $options['rights_confirmed_at'] = now()->toISOString();
        }
        $trust = $data['action'] === 'publish' ? $maker->videoTrustVersion() : null;
        abort_if($data['action'] === 'publish' && ! $trust, 403);
        $sourceUrl = ! empty($data['source_post_url']) ? \App\Services\Marketplace\MakerSocialImport::postUrl($data['source_post_url']) : null;
        if (! empty($data['source_post_url']) && ! $sourceUrl) {
            throw ValidationException::withMessages(['source_post_url' => 'Use an Instagram, Facebook or YouTube video link.']);
        }
        $start = (int) ($data['trim_start'] ?? 0);
        $end = isset($data['trim_end']) ? (int) $data['trim_end'] : null;
        if ($end !== null && $end <= $start) {
            throw ValidationException::withMessages(['trim_end' => 'End the clip after the start time.']);
        }
        $length = $end === null ? null : $end - $start;
        $vtt = $captions->normalize($data['captions'] ?? null, $length);
        $tags = [];
        foreach ($data['tags'] ?? [] as $row) {
            $key = $row['key'] ?? null;
            if (! $key) {
                continue;
            }
            $card = $catalog->resolve($maker, $key);
            if (! $card || isset($tags[$key])) {
                throw ValidationException::withMessages(['tags' => 'Choose each product once from your connected catalog.']);
            }
            $from = isset($row['start']) ? (int) $row['start'] : null;
            $to = isset($row['end']) ? (int) $row['end'] : null;
            if (($to !== null && $to <= ($from ?? 0)) || ($length !== null && (($from ?? 0) >= $length || $to > $length))) {
                throw ValidationException::withMessages(['tags' => 'Product times must fall in order within the edited video.']);
            }
            $tags[$key] = ['label' => mb_substr(trim($card['label'].' '.($card['variant'] ?? '')), 0, 255), 'start_seconds' => $from, 'end_seconds' => $to, 'active' => true];
        }
        $file = $staged ?? $request->file('source');
        if (! empty($data['source_sha256']) && (! $file || ! hash_equals(strtolower($data['source_sha256']), hash_file('sha256', $file->getRealPath())))) {
            throw ValidationException::withMessages(['source' => 'The uploaded video differs from the verified Studio export.']);
        }
        $disk = Storage::disk('marketplace_video');
        $path = $file ? ($stagedName ? $file->storeAs('sources/'.$id, $stagedName, 'marketplace_video') : $file->store('sources/'.$id, 'marketplace_video')) : null;
        if ($file && (! is_string($path) || $path === '')) {
            throw new \RuntimeException('The private source video could not be stored.');
        }
        $obsolete = [];
        $cover = null;
        try {
            $cover = $studio->thumbnail($request, $maker);
            $removeCover = $request->boolean('remove_cover');
            $video = DB::transaction(function () use ($maker, $videoId, $data, $path, $file, $tags, $vtt, $start, $end, $submit, $sourceUrl, $options, $cover, $removeCover, &$obsolete) {
                $video = $videoId ? MakerVideo::where('maker_id', $maker->id)->editable()->lockForUpdate()->findOrFail($videoId) : new MakerVideo(['maker_id' => $maker->id]);
                abort_if((int) $video->revision !== (int) $data['revision'], 409, 'This draft changed. Reload before saving.');
                $import = $video->source_type === MakerVideo::YOUTUBE;
                if ($import && ($submit || $video->status !== 'draft') && ! $path) {
                    throw ValidationException::withMessages(['source' => 'Attach the original video before submitting this YouTube draft.']);
                }
                $original = $video->youtubePublishedAt();
                if (isset($video->studio_options['kit_sha256'])) {
                    $options['kit_sha256'] = $video->studio_options['kit_sha256'];
                }
                $priorCover = $video->studio_options['cover'] ?? null;
                if ($cover || $removeCover) {
                    $obsolete[] = $priorCover;
                }
                $options['cover'] = $cover ?? ($removeCover ? null : $priorCover);
                if ($path) {
                    if (! $import) {
                        $obsolete[] = $video->source_path;
                    }
                    $video->source_path = $path;
                    $video->source_type = $file->getMimeType();
                }
                // Attaching the native file keeps the verified channel date. A
                // different source must never inherit it from the previous film.
                if (! $import && (array_key_exists('source_post_url', $data) || ($path && ! $original))) {
                    if ($video->source_post_url !== $sourceUrl) {
                        $original = null;
                    }
                    $video->source_post_url = $sourceUrl;
                }
                if ($original) {
                    $options['youtube_published_at'] = $original->utc()->toIso8601ZuluString();
                }
                if ($video->render_path) {
                    array_push($obsolete, ...MakerVideoQualities::files($video->render_path, (int) $video->revision));
                }
                $video->fill([
                    'title' => $data['title'], 'description' => $data['description'] ?? null, 'format' => $data['format'], 'theme' => $data['theme'],
                    'trim_start' => $start, 'trim_end' => $end, 'captions' => $vtt, 'revision' => (int) $video->revision + 1,
                    'first_submitted_at' => $video->first_submitted_at ?? ($submit ? now() : null),
                    'status' => $submit ? 'processing' : 'draft', 'duration' => $import && ! $path ? $video->duration : null,
                    'studio_options' => $options, 'publish_at' => $submit ? $options['scheduled_at'] : null,
                    'render_path' => null, 'review_note' => null, 'reviewer_user_id' => null,
                ])->save();
                $video->tags()->whereNotIn('product_key', array_keys($tags))->update(['active' => false]);
                foreach ($tags as $key => $tag) {
                    $video->tags()->updateOrCreate(['product_key' => $key], $tag);
                }

                return $video;
            });
        } catch (Throwable $error) {
            if ($cover) {
                $disk->delete($cover);
            }
            if ($path) {
                $disk->delete($path);
            }
            throw $error;
        }
        if ($submit) {
            try {
                RenderMarketplaceVideo::dispatch($video->id, $video->revision, $trust);
            } catch (Throwable $error) {
                report($error);
                MakerVideo::whereKey($video->id)->where('revision', $video->revision)->where('status', 'processing')
                    ->update(['status' => 'changes', 'review_note' => 'Processing could not start. Submit the draft again.']);
            }
        }
        foreach (array_filter($obsolete) as $oldPath) {
            $disk->delete($oldPath);
        }

        return [redirect()->route('marketplace.public.maker.videos.edit', [$id, $video->id])->with('status', $submit ? 'Submission saved. Check the processing and review status below.' : 'Draft saved.'), $video->id];
    }

    public function source(Request $request, int $id, int $videoId, MarketplaceAccess $access)
    {
        $video = $this->ownedVideo($access->maker($request, $id), $videoId);

        abort_if($video->source_type === MakerVideo::YOUTUBE, 404);

        return response()->file(Storage::disk('marketplace_video')->path($video->source_path), ['Content-Type' => $video->source_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cover(Request $request, int $id, int $videoId, MarketplaceAccess $access)
    {
        $video = $this->ownedVideo($access->maker($request, $id), $videoId);
        $path = $video->studio_options['cover'] ?? ($video->render_path ? $video->render_path.'.jpg' : null);
        abort_unless($path && Storage::disk('marketplace_video')->exists($path), 404);

        return response()->file(Storage::disk('marketplace_video')->path($path), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    private function ownedVideo(Maker $maker, int $videoId): MakerVideo
    {
        return MakerVideo::where('maker_id', $maker->id)->editable()->findOrFail($videoId);
    }
}
