<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class VideoComments
{
    public function __construct(private MarketplaceAccess $access, private CommunityAuthors $authors) {}

    public static function visible(): \Illuminate\Database\Eloquent\Builder
    {
        $films = MakerVideo::published()->select('id')
            ->where(fn ($q) => $q->whereNull('studio_options->comments')->orWhere('studio_options->comments', true))
            ->where(fn ($q) => $q->whereNull('studio_options->children')->orWhere('studio_options->children', false));

        return CommunityEntry::published($films);
    }

    public static function discussionUrl(CommunityEntry $item): string
    {
        return route('marketplace.public.watch.show', [
            'videoId' => $item->video_id, 'comments' => $item->video_id, 'answer' => $item->id,
        ]).'#answer-'.$item->id;
    }

    public static function blocked(int $one, int $two): bool
    {
        return DB::table('marketplace_friendships')->where([
            'actor_kind' => 'person', 'low_id' => min($one, $two), 'high_id' => max($one, $two),
        ])->where(fn ($q) => $q->where('low_blocked', true)->orWhere('high_blocked', true))->exists();
    }

    public function panel(Request $request, MakerVideo $video): array
    {
        // A clip shelf can render several comment panels in the same request.
        if (! $request->attributes->has('video_comment_actor')) {
            $viewer = $this->access->identity($request);
            $request->attributes->set('video_comment_actor', [$viewer, $viewer ? $this->authors->choices($viewer) : collect()]);
        }
        [$viewer, $authors] = $request->attributes->get('video_comment_actor');
        $origin = null;
        if ($request->routeIs('marketplace.public.watch.clips')) {
            $origin = Crypt::encryptString(json_encode([$video->id, max(1, $request->integer('page', 1)), $request->filled('maker')], JSON_THROW_ON_ERROR));
        }
        $page = $request->integer('comments') === $video->id ? max(1, min(10000, $request->integer('comments_page'))) : 1;
        $visible = CommunityEntry::published($video->id)->forParticipant($viewer)->where('video_revision', $video->revision);
        $top = TopComment::video($video->id, $video->revision, $viewer);
        $focus = null;
        if ($request->integer('comments') === $video->id && $request->integer('answer') > 0) {
            $focus = (clone $visible)->find($request->integer('answer'));
            if ($focus && $focus->id === $top) {
                $page = 1;
            } elseif ($focus) {
                $newer = (clone $visible)->where(fn ($query) => $query->where('id', $top ?? 0)
                    ->orWhere('published_at', '>', $focus->published_at)
                    ->orWhere(fn ($same) => $same->where('published_at', $focus->published_at)->where('id', '>', $focus->id)))->count();
                $page = intdiv($newer, 10) + 1;
            }
        }
        $comments = $visible->select(['id', 'video_id', 'parent_id', 'body', 'identity_id', 'actor_kind', 'public_name', 'published_at', 'maker_id', 'market_id'])
            ->withAuthors($viewer)->with('parent:id,public_name,body')->withCount('likes')
            ->withExists(['likes as viewer_likes' => fn ($likes) => $likes->where('identity_id', $viewer?->id ?? 0)])
            ->when($top, fn ($q) => $q->orderByRaw('case when id = ? then 0 else 1 end', [$top]))
            ->latest('published_at')->latest('id')->simplePaginate(10, ['*'], 'comments_page', $page);
        // Group within the existing window. A reply split across pages keeps a parent link.
        $rows = $comments->getCollection();
        if (config('marketplace.return_study_members') && $viewer && $focus?->parent_id && $rows->contains('id', $focus->id)
            && $focus->identity_id !== $viewer->id && $focus->parent?->identity_id === $viewer->id
            && ! self::blocked($viewer->id, $focus->identity_id)) {
            $request->attributes->set('study_open_answer', $focus->id);
        }
        $byParent = $rows->whereNotNull('parent_id')->groupBy('parent_id');
        $ids = $rows->pluck('id')->flip();
        $comments->setCollection($rows->reject(fn ($row) => $ids->has($row->parent_id))
            ->flatMap(fn ($row) => [$row, ...$byParent->get($row->id, collect())->reverse()->all()]));
        $comments->appends(['comments' => $video->id])->fragment('video-comments-'.$video->id);
        if ($origin) {
            $comments->appends(array_filter(['page' => $request->integer('page') > 1 ? $request->integer('page') : null,
                'maker' => $request->filled('maker') ? $video->maker->slug : null]))->fragment('clip-'.$video->id);
        }

        return compact('viewer', 'authors', 'comments', 'origin', 'focus', 'top');
    }

    public function react(Identity $viewer, int $videoId, int $revision, int $entry, bool $liked): array
    {
        return DB::transaction(function () use ($viewer, $videoId, $revision, $entry, $liked) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $video = MakerVideo::published()->lockForUpdate()->findOrFail($videoId);
            abort_unless($video->commentsEnabled() && $video->isPlayable(), 404);
            abort_unless($video->revision === $revision, 409);
            $item = CommunityEntry::published($videoId)->where('video_revision', $revision)->lockForUpdate()->findOrFail($entry);
            abort_if($item->identity_id === $viewer->id || self::blocked($viewer->id, $item->identity_id), 403);
            abort_if($item->parent_id && self::blocked($viewer->id, $item->parent->identity_id), 403);

            $pair = ['entry_id' => $item->id, 'identity_id' => $viewer->id];
            $likes = DB::table('marketplace_community_likes');
            $liked ? $likes->insertOrIgnore($pair) : $likes->where($pair)->delete();

            return [$video, ['liked' => $item->likes()->where('identity_id', $viewer->id)->exists(),
                'likes' => $item->likes()->count(), 'top' => TopComment::video($videoId, $revision, $viewer)]];
        }, 3);
    }

    public function submit(Identity $viewer, MakerVideo $video, array $data, ?Request $request = null): CommunityEntry
    {
        return DB::transaction(function () use ($viewer, $video, $data, $request): CommunityEntry {
            $viewer = Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $current = MakerVideo::published()->lockForUpdate()->findOrFail($video->id);
            abort_unless($current->commentsEnabled(), 403);
            abort_unless($current->revision === (int) $data['video_revision'], 409, 'The video has changed. Review the new edition before commenting.');
            abort_unless($current->isPlayable(), 404);
            $actor = $this->authors->choices($viewer)->get($data['actor']);
            abort_unless($actor, 403);
            $parent = null;
            if (! empty($data['reply_to'])) {
                $parent = CommunityEntry::published($current->id)->whereNull('parent_id')
                    ->where('video_revision', $current->revision)->lockForUpdate()->findOrFail($data['reply_to']);
                abort_if(self::blocked($viewer->id, $parent->identity_id), 403);
            }
            $name = $actor['kind'] === 'customer' ? ($data['public_name'] ?? 'Market member') : $actor['name'];
            $entry = CommunityEntry::firstOrCreate(['identity_id' => $viewer->id, 'request_key' => $data['request_key']], [
                'video_id' => $current->id, 'video_revision' => $current->revision, 'parent_id' => $parent?->id,
                'actor_kind' => $actor['kind'], 'maker_id' => $actor['maker_id'], 'market_id' => $actor['market_id'],
                'public_name' => $name,
                'body' => $data['body'], 'status' => 'pending',
            ]);
            // A retry must represent the same message, author and public edition.
            abort_unless($entry->parent_id === $parent?->id && $entry->video_id === $current->id && $entry->video_revision === $current->revision
                && $entry->maker_id === $actor['maker_id'] && $entry->market_id === $actor['market_id']
                && $entry->actor_kind === $actor['kind'] && $entry->public_name === $name && $entry->body === $data['body']
                && in_array($entry->status, ['pending', 'published'], true), 409);
            if ($request) {
                app(CommunityPublishing::class)->consider($request, $viewer, $entry);
            }

            return $entry;
        }, 3);
    }

    public function returnUrl(Request $request, MakerVideo $video): string
    {
        $params = ['comments' => $video->id];
        if ($request->integer('comments_page') > 1) {
            $params['comments_page'] = min(10000, $request->integer('comments_page'));
        }
        $origin = $request->input('clip_origin');
        if (is_string($origin) && strlen($origin) < 1000 && $video->format === 'short') {
            try {
                $context = json_decode(Crypt::decryptString($origin), true);
                if (is_array($context) && ($context[0] ?? null) === $video->id && is_int($context[1] ?? null) && is_bool($context[2] ?? null)) {
                    $params += array_filter(['page' => $context[1] > 1 ? $context[1] : null,
                        'maker' => $context[2] ? $video->maker->slug : null]);

                    return route('marketplace.public.watch.clips', $params).'#clip-'.$video->id;
                }
            } catch (DecryptException) {
                // Untrusted or expired context always returns to this video.
            }
        }

        return route('marketplace.public.watch.show', ['videoId' => $video->id, ...$params]).'#video-comments-'.$video->id;
    }
}
